<?php
/*
 * Client Portal
 * Process GET/POST requests
 */

require_once '../config.php';
require_once '../functions.php';
require_once '../includes/load_global_settings.php';
require_once 'includes/check_login.php';
require_once 'functions.php';
require_once '../includes/redis_functions.php';
require_once '../includes/security_policy.php';   // secPasswordHash(), secPasswordPolicyError() (MSP-AUTH-4 / -7)

if (isset($_POST['add_ticket'])) {

    validateCSRFToken($_POST['csrf_token']);

    $subject = sanitizeInput($_POST['subject']);
    $details = mysqli_real_escape_string($mysqli, ($_POST['details']));
    // Subject and Details are marked required, but the Details editor is TinyMCE (the browser cannot validate it)
    if (trim($subject) === '' || trim(strip_tags($_POST['details'] ?? '', '<img>')) === '') {
        flash_alert("Please enter a subject and describe the problem in Details", 'danger');
        redirect();
    }
    $category = intval($_POST['category']);
    if (!$category) {
        $category = getDefaultClientTicketCategoryId($mysqli);
    }
    $asset = intval($_POST['asset'] ?? 0);
    // MSP-DS-90: only an active asset of this portal user's own client can be attached to the ticket (anything else is dropped, as for 'no asset')
    if ($asset > 0 && !mysqli_fetch_row(mysqli_query($mysqli, "SELECT 1 FROM assets WHERE asset_id = $asset AND asset_client_id = " . intval($session_client_id) . " AND asset_archived_at IS NULL LIMIT 1"))) {
        $asset = 0;
    }
    // Roadmap #6 (Service Catalog): re-read the active item server-side - only its own requires_approval flag at
    // the moment of submission decides whether to hold the ticket, never anything the client posted about it.
    $catalog_item_id = intval($_POST['catalog_item_id'] ?? 0);
    $catalog_item = null;
    if ($catalog_item_id > 0) {
        $catalog_item = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT catalog_item_id, requires_approval FROM service_catalog_items WHERE catalog_item_id = $catalog_item_id AND is_active = 1 LIMIT 1"));
    }
    $catalog_item_sql = $catalog_item ? intval($catalog_item['catalog_item_id']) : 'NULL';

    // Get settings from load_global_settings.php
    $config_ticket_prefix = sanitizeInput($config_ticket_prefix);
    $config_ticket_from_name = sanitizeInput($config_ticket_from_name);
    $config_ticket_from_email = sanitizeInput($config_ticket_from_email);
    $config_base_url = sanitizeInput($config_base_url);
    $config_ticket_new_ticket_notification_email = filter_var($config_ticket_new_ticket_notification_email, FILTER_VALIDATE_EMAIL);

    //Generate a unique URL key for clients to access
    $url_key = randomString(32);

    // Ensure priority is low/med/high (as can be user defined)
    if ($_POST['priority'] !== "Low" && $_POST['priority'] !== "Medium" && $_POST['priority'] !== "High") {
        $priority = "Low";
    } else {
        $priority = sanitizeInput($_POST['priority']);
    }

    // Atomically increment and get the new ticket number
    mysqli_query($mysqli, "
        UPDATE settings
        SET
            config_ticket_next_number = LAST_INSERT_ID(config_ticket_next_number),
            config_ticket_next_number = config_ticket_next_number + 1
        WHERE company_id = 1
    ");

    $ticket_number = mysqli_insert_id($mysqli);

    $resolved_assigned_to = resolveTicketAssignee(0, intval($session_client_id));
    $ticket_status = $resolved_assigned_to > 0 ? 2 : 1;

    $delivery_method = getTicketDeliveryMethodForCategory($mysqli, $category);
    $delivery_method_sql = $delivery_method !== null ? "'" . mysqli_real_escape_string($mysqli, $delivery_method) . "'" : 'NULL';

    // Per-category Non-billable (DB 2.6.126): forces 0 regardless of config_ticket_default_billable.
    require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ticket_category_rules.php';
    $billable = ticketCategoryBillableForNewTicket($mysqli, $category, intval($config_ticket_default_billable));

    mysqli_query($mysqli, "INSERT INTO tickets SET ticket_prefix = '$config_ticket_prefix', ticket_number = $ticket_number, ticket_source = 'Portal', ticket_category = $category, ticket_subject = '$subject', ticket_details = '$details', ticket_priority = '$priority', ticket_status = $ticket_status, ticket_billable = $billable, ticket_created_by = $session_user_id, ticket_contact_id = $session_contact_id, ticket_asset_id = $asset, ticket_url_key = '$url_key', ticket_client_id = $session_client_id, ticket_assigned_to = $resolved_assigned_to, ticket_delivery_method = $delivery_method_sql, ticket_catalog_item_id = $catalog_item_sql");
    $ticket_id = mysqli_insert_id($mysqli);
    // Per-category SLA-exempt (DB 2.6.126): no policy/due dates for a ticket in an SLA-exempt category.
    ticketCategoryApplyOnCreate($mysqli, $ticket_id, $category);

    // Roadmap #6 (Service Catalog): hold the ticket if the item requires approval.
    if ($catalog_item && intval($catalog_item['requires_approval'])) {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/sla_functions.php';
        serviceCatalogHoldTicket($mysqli, $ticket_id);
    }

    // Broadcast to active agents so the mobile app gets a push for it too,
    // even when the default-technician setting (Admin > Settings > Tickets)
    // assigned it - that setting only sets the fallback assignee, it doesn't
    // change who gets notified about new tickets.
    appNotify("Ticket", "$session_contact_name raised a new ticket $config_ticket_prefix$ticket_number - $subject", "/agent/ticket.php?ticket_id=$ticket_id&client_id=$session_client_id", $session_client_id, $ticket_id);

    // Notify agent DL of the new ticket, if populated with a valid email
    if ($config_ticket_new_ticket_notification_email) {

        $client_name = sanitizeInput($session_client_name);
        $details = removeEmoji($details);

        $email_subject = "RivetMSP - New Ticket - $client_name: $subject";
        // MSP-DS-149: the portal user's text is plain text in this email (no links, forms or images of their own)
        $subject_safe = nullable_htmlentities(trim($_POST['subject'] ?? ''));
        $details_safe = nl2br(nullable_htmlentities(removeEmoji(trim(strip_tags($_POST['details'] ?? '')))));
        $email_body = "Hello, <br><br>This is a notification that a new ticket has been raised in RivetMSP. <br>Client: $client_name<br>Priority: $priority<br>Link: https://$config_base_url/agent/ticket.php?ticket_id=$ticket_id&client_id=$session_client_id <br><br><b>$subject_safe</b><br>$details_safe";

        // Queue Mail
        $data = [
            [
                'from' => $config_ticket_from_email,
                'from_name' => $config_ticket_from_name,
                'recipient' => $config_ticket_new_ticket_notification_email,
                'recipient_name' => $config_ticket_from_name,
                'subject' => $email_subject,
                'ticket_id' => intval($ticket_id),   // per-ticket "Send email notifications" switch (enforced in addToMailQueue)
                'body' => $email_body,
            ]
        ];
        addToMailQueue($data);
        }

    // Custom action/notif handler
    customAction('ticket_create', $ticket_id);

    logAction("Ticket", "Create", "$session_contact_name created ticket $config_ticket_prefix$ticket_number - $subject from the client portal", $session_client_id, $ticket_id);

    redirect("ticket.php?id=" . $ticket_id);

}

if (isset($_POST['add_ticket_comment'])) {

    validateCSRFToken($_POST['csrf_token']);

    $ticket_id = intval($_POST['ticket_id']);
    $comment = mysqli_real_escape_string($mysqli, $_POST['comment']);

    // After stripping bad HTML, check the comment isn't just empty
    if (empty($comment)) {
        flash_alert("You must enter a comment", 'danger');
        redirect();
    }

    // Verify the contact has access to the provided ticket ID
    if (verifyContactTicketAccess($ticket_id, "Open")) {

        // Add the comment
        mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = '$comment', ticket_reply_type = 'Client', ticket_reply_by = $session_contact_id, ticket_reply_ticket_id = $ticket_id");

        $ticket_reply_id = mysqli_insert_id($mysqli);

        publishTicketEvent($ticket_id, 'reply', ['reply_id' => $ticket_reply_id, 'reply_type' => 'Client', 'by' => $session_contact_name, 'by_type' => 'contact']);

        // Update Ticket Last Response Field & set ticket to open as client has replied
        mysqli_query($mysqli, "UPDATE tickets SET ticket_status = 2 WHERE ticket_id = $ticket_id AND ticket_client_id = $session_client_id LIMIT 1");
        require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/sla_functions.php'; slaSyncPause($mysqli, $ticket_id); // a customer reply ends any waiting-on-customer pause

        $reply_status_info = getTicketStatusInfo($mysqli, 2);
        publishTicketEvent($ticket_id, 'status', ['status_id' => $reply_status_info['id'], 'status_name' => $reply_status_info['name'], 'status_color' => $reply_status_info['color'], 'by' => $session_contact_name]);


        // Get ticket details &  Notify the assigned tech (if any)
        $ticket_details = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM tickets LEFT JOIN clients ON ticket_client_id = client_id WHERE ticket_id = $ticket_id LIMIT 1"));

        $ticket_number = intval($ticket_details['ticket_number']);
        $ticket_assigned_to = intval($ticket_details['ticket_assigned_to']);
        $ticket_subject = sanitizeInput($ticket_details['ticket_subject']);
        $client_name = sanitizeInput($ticket_details['client_name']);

        if ($ticket_details && $ticket_assigned_to !== 0) {

            // In-app + push notification for the assigned tech
            notifyUser($ticket_assigned_to, 'Ticket', "$session_contact_name replied to Ticket $config_ticket_prefix$ticket_number - $ticket_subject", "/agent/ticket.php?ticket_id=$ticket_id&client_id=$session_client_id", $session_client_id, $ticket_id);

            // Get tech details
            $tech_details = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_email, user_name FROM users WHERE user_id = $ticket_assigned_to LIMIT 1"));
            $tech_email = sanitizeInput($tech_details['user_email']);
            $tech_name = sanitizeInput($tech_details['user_name']);

            $subject = "$config_app_name Ticket updated - [$config_ticket_prefix$ticket_number] $ticket_subject";
            $body    = "Hello $tech_name,<br><br>A new reply has been added to the below ticket, check RivetMSP for full details.<br><br>Client: $client_name<br>Ticket: $config_ticket_prefix$ticket_number<br>Subject: $ticket_subject<br><br>https://$config_base_url/agent/ticket.php?ticket_id=$ticket_id&client_id=$session_client_id";

            $data = [
                [
                    'from' => $config_ticket_from_email,
                    'from_name' => $config_ticket_from_name,
                    'recipient' => $tech_email,
                    'recipient_name' => $tech_name,
                    'subject' => $subject,
                    'ticket_id' => intval($ticket_id),   // per-ticket "Send email notifications" switch (enforced in addToMailQueue)
                    'body' => $body
                ]
            ];

            addToMailQueue($data);

        }

        // Store any attached any files
        if (!empty($_FILES)) {

            // Define & create directories, as required
            mkdirMissing('../uploads/tickets/');
            $upload_file_dir = "../uploads/tickets/" . $ticket_id . "/";
            mkdirMissing($upload_file_dir);

            for ($i = 0; $i < count($_FILES['file']['name']); $i++) {
                // Extract file details for this iteration
                $single_file = [
                    'name' => $_FILES['file']['name'][$i],
                    'type' => $_FILES['file']['type'][$i],
                    'tmp_name' => $_FILES['file']['tmp_name'][$i],
                    'error' => $_FILES['file']['error'][$i],
                    'size' => $_FILES['file']['size'][$i]
                ];

                if ($ticket_attachment_ref_name = checkFileUpload($single_file, array('jpg', 'jpeg', 'gif', 'png', 'webp', 'pdf', 'txt', 'md', 'doc', 'docx', 'odt', 'csv', 'xls', 'xlsx', 'ods', 'pptx', 'odp', 'zip', 'tar', 'gz', 'xml', 'msg', 'json', 'wav', 'mp3', 'ogg', 'mov', 'mp4', 'av1', 'ovpn'))) {

                    $file_tmp_path = $_FILES['file']['tmp_name'][$i];

                    $file_name = sanitizeInput($_FILES['file']['name'][$i]);
                    $extarr = explode('.', $_FILES['file']['name'][$i]);
                    $file_extension = sanitizeInput(strtolower(end($extarr)));

                    // Define destination file path
                    $dest_path = $upload_file_dir . $ticket_attachment_ref_name;

                    move_uploaded_file($file_tmp_path, $dest_path);

                    mysqli_query($mysqli, "INSERT INTO ticket_attachments SET ticket_attachment_name = '$file_name', ticket_attachment_reference_name = '$ticket_attachment_ref_name', ticket_attachment_reply_id = $ticket_reply_id, ticket_attachment_ticket_id = $ticket_id");
                }

            }
        }

        // Custom action/notif handler
        customAction('ticket_reply_client', $ticket_id);

        // Redirect back to original page
        redirect();

    } else {
        // The client does not have access to this ticket
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }
}

if (isset($_POST['add_ticket_chat_message'])) {

    validateCSRFToken($_POST['csrf_token']);

    $ticket_id = intval($_POST['ticket_id']);
    $message = trim($_POST['message'] ?? '');

    if (!$config_module_enable_live_chat || $message === '' || !verifyContactTicketAccess($ticket_id, "Open")) {
        echo json_encode(['ok' => false]);
        exit;
    }

    $message_escaped = mysqli_real_escape_string($mysqli, $message);

    mysqli_query($mysqli, "INSERT INTO ticket_chat_messages SET ticket_id = $ticket_id, sender_type = 'contact', sender_id = $session_contact_id, message = '$message_escaped'");

    $chat_id = mysqli_insert_id($mysqli);

    publishTicketEvent($ticket_id, 'chat', [
        'chat_id' => $chat_id,
        'message' => $message,
        'sender_type' => 'contact',
        'sender_id' => $session_contact_id,
        'sender_name' => $session_contact_name,
        'created_at' => date('Y-m-d H:i:s'),
    ]);

    // Push/notify the assigned agent - chat messages otherwise never reach
    // the mobile app, unlike ticket replies.
    $ticket_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT ticket_prefix, ticket_number, ticket_subject, ticket_assigned_to FROM tickets WHERE ticket_id = $ticket_id LIMIT 1"));
    if ($ticket_row && intval($ticket_row['ticket_assigned_to'])) {
        notifyUser(
            intval($ticket_row['ticket_assigned_to']),
            'Ticket',
            "$session_contact_name sent a chat message on Ticket {$ticket_row['ticket_prefix']}{$ticket_row['ticket_number']} - {$ticket_row['ticket_subject']}",
            "/agent/ticket.php?ticket_id=$ticket_id",
            $session_client_id,
            $ticket_id
        );
    }

    echo json_encode(['ok' => true, 'id' => $chat_id]);
    exit;
}

if (isset($_GET['approve_ticket_task'])) {

    validateCSRFToken($_GET['csrf_token']);

    $task_id = intval($_GET['approve_ticket_task']);
    $approval_id = intval($_GET['approval_id']);
    $url_key = sanitizeInput($_GET['approval_url_key']);

    $approval_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM task_approvals LEFT JOIN tasks on task_id = approval_task_id WHERE approval_id = $approval_id AND approval_task_id = $task_id AND approval_url_key = BINARY '$url_key' AND approval_status = 'pending' AND approval_scope = 'client'"));

    $task_name = nullable_htmlentities($approval_row['task_name']);
    $scope = nullable_htmlentities($approval_row['approval_scope']);
    $type = nullable_htmlentities($approval_row['approval_type']);
    $required_user = intval($approval_row['approval_required_user_id']);
    $created_by = intval($approval_row['approval_created_by']);
    $ticket_id = intval($approval_row['task_ticket_id']);

    if (!$approval_row) {
        flash_alert("Cannot find/approve that task", 'warning');
        redirect();
        exit;
    }

    // Approve
    mysqli_query($mysqli, "UPDATE task_approvals SET approval_status = 'approved', approval_approved_by = $session_user_id WHERE approval_id = $approval_id AND approval_task_id = $task_id AND approval_url_key = BINARY '$url_key' AND approval_status = 'pending' AND approval_scope = 'client'");


    // Notify tech
    if (inapp_notification_allowed_for_user($created_by, 'Ticket')) {
        // $task_name is HTML-escaped only; SQL-escape it too ($session_contact_email is already escaped by check_login.php).
        $task_name_sql = mysqli_real_escape_string($mysqli, $task_name);
        mysqli_query($mysqli, "INSERT INTO notifications SET notification_type = 'Ticket', notification = '$session_contact_email approved ticket task $task_name_sql', notification_action = 'ticket.php?ticket_id=$ticket_id&client_id=$session_client_id', notification_client_id = $session_client_id, notification_user_id = $created_by");
    }
    // TODO: Email agent

    // Logging
    logAction("Task", "Edit", "Contact $session_contact_email approved task $task_name (approval $approval_id)", $session_client_id, $task_id);

    flash_alert("Task Approved");
    redirect();

}

if (isset($_POST['add_ticket_feedback'])) {

    validateCSRFToken($_POST['csrf_token']);

    if (empty($config_ticket_csat_enable)) {
        redirect();
    }

    $ticket_id = intval($_POST['ticket_id']);
    $rating = intval($_POST['csat_rating'] ?? 0);
    $comment_raw = csatCommentInput($_POST['csat_comment'] ?? '');
    $comment = sanitizeInputRaw($comment_raw);

    if ($rating < 1 || $rating > 5) {
        flash_alert("Please select a rating.", "danger");
        redirect();
    }

    // Verify the contact has access to the provided ticket ID
    if (verifyContactTicketAccess($ticket_id, "Closed")) {

        applyCsatRating($mysqli, $ticket_id, $rating, $comment, $session_contact_name, $config_ticket_csat_low_rating_threshold);

        // Custom action/notif handler
        customAction('ticket_feedback', $ticket_id);

        // Redirect
        redirect();
    } else {
        // The client does not have access to this ticket
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

}

if (isset($_GET['resolve_ticket'])) {

    validateCSRFToken($_GET['csrf_token']);

    $ticket_id = intval($_GET['resolve_ticket']);

    // Get ticket details for logging
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM tickets WHERE ticket_id = $ticket_id LIMIT 1"));

    $ticket_prefix = sanitizeInput($row['ticket_prefix']);
    $ticket_number = intval($row['ticket_number']);

    // Verify the contact has access to the provided ticket ID
    if (verifyContactTicketAccess($ticket_id, "Open")) {

        // Resolved is an immediate alias for Closed everywhere else in this app -
        // match that here too instead of leaving the ticket stuck at status 4
        // relying on the slow cron-based auto-close.
        $resolved_status_id = resolveTicketStatusId(4);
        mysqli_query($mysqli, "UPDATE tickets SET ticket_status = $resolved_status_id, ticket_resolved_at = NOW(), ticket_closed_at = NOW() WHERE ticket_id = $ticket_id AND ticket_client_id = $session_client_id");

        $resolve_status_info = getTicketStatusInfo($mysqli, $resolved_status_id);
        publishTicketEvent($ticket_id, 'status', ['status_id' => $resolve_status_info['id'], 'status_name' => $resolve_status_info['name'], 'status_color' => $resolve_status_info['color'], 'by' => $session_contact_name]);

        // Add reply
        mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Ticket resolved by $session_contact_name.', ticket_reply_type = 'Client', ticket_reply_by = $session_contact_id, ticket_reply_ticket_id = $ticket_id");

        publishTicketEvent($ticket_id, 'reply', ['reply_id' => mysqli_insert_id($mysqli), 'reply_type' => 'Client', 'by' => $session_contact_name, 'by_type' => 'contact']);

        logAction("Ticket", "Edit", "$session_contact_name marked ticket $ticket_prefix$ticket_number as resolved in the client portal", $session_client_id, $ticket_id);

        // Custom action/notif handler
        customAction('ticket_resolve', $ticket_id);

        redirect("ticket.php?id=" . $ticket_id);

    } else {
        // The client does not have access to this ticket - send them home
        redirect("index.php");
    }

}

if (isset($_GET['reopen_ticket'])) {

    validateCSRFToken($_GET['csrf_token']);

    $ticket_id = intval($_GET['reopen_ticket']);

    // Get ticket details for logging
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM tickets WHERE ticket_id = $ticket_id LIMIT 1"));

    $ticket_prefix = sanitizeInput($row['ticket_prefix']);
    $ticket_number = intval($row['ticket_number']);

    // Verify the contact has access to the provided ticket ID
    if (verifyContactTicketAccess($ticket_id, "Open")) {

        // Re-open ticket
        mysqli_query($mysqli, "UPDATE tickets SET " . ticketReopenSql() . "ticket_status = 2, ticket_resolved_at = NULL WHERE ticket_id = $ticket_id AND ticket_client_id = $session_client_id");

        $reopen_status_info = getTicketStatusInfo($mysqli, 2);
        publishTicketEvent($ticket_id, 'status', ['status_id' => $reopen_status_info['id'], 'status_name' => $reopen_status_info['name'], 'status_color' => $reopen_status_info['color'], 'by' => $session_contact_name]);

        // Add reply
        mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Ticket reopened by $session_contact_name.', ticket_reply_type = 'Client', ticket_reply_by = $session_contact_id, ticket_reply_ticket_id = $ticket_id");

        publishTicketEvent($ticket_id, 'reply', ['reply_id' => mysqli_insert_id($mysqli), 'reply_type' => 'Client', 'by' => $session_contact_name, 'by_type' => 'contact']);

        logAction("Ticket", "Edit", "$session_contact_name reopend ticket $ticket_prefix$ticket_number in the client portal", $session_client_id, $ticket_id);

        // Custom action/notif handler
        customAction('ticket_update', $ticket_id);

        redirect("ticket.php?id=" . $ticket_id);

    } else {
        // The client does not have access to this ticket - send them home
        redirect("index.php");
    }

}

if (isset($_GET['close_ticket'])) {

    validateCSRFToken($_GET['csrf_token']);

    $ticket_id = intval($_GET['close_ticket']);

    // Get ticket details for logging
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM tickets WHERE ticket_id = $ticket_id LIMIT 1"));

    $ticket_prefix = sanitizeInput($row['ticket_prefix']);
    $ticket_number = intval($row['ticket_number']);

    // Verify the contact has access to the provided ticket ID
    if (verifyContactTicketAccess($ticket_id, "Open")) {

        // Fully close ticket
        mysqli_query($mysqli, "UPDATE tickets SET ticket_status = 5, ticket_closed_at = NOW() WHERE ticket_id = $ticket_id AND ticket_client_id = $session_client_id");

        $close_status_info = getTicketStatusInfo($mysqli, 5);
        publishTicketEvent($ticket_id, 'status', ['status_id' => $close_status_info['id'], 'status_name' => $close_status_info['name'], 'status_color' => $close_status_info['color'], 'by' => $session_contact_name]);

        // Add reply
        mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Ticket closed by $session_contact_name.', ticket_reply_type = 'Client', ticket_reply_by = $session_contact_id, ticket_reply_ticket_id = $ticket_id");

        publishTicketEvent($ticket_id, 'reply', ['reply_id' => mysqli_insert_id($mysqli), 'reply_type' => 'Client', 'by' => $session_contact_name, 'by_type' => 'contact']);

        logAction("Ticket", "Edit", "$session_contact_name closed ticket $ticket_prefix$ticket_number in the client portal", $session_client_id, $ticket_id);

        // Custom action/notif handler
        customAction('ticket_close', $ticket_id);

        redirect("ticket.php?id=" . $ticket_id);

    } else {
        // The client does not have access to this ticket - send them home
        redirect("index.php");
    }
}

if (isset($_GET['logout']) || isset($_POST['logout'])) {

    // MSP-AUTH-14: needs the session's CSRF token (see secLogoutAuthorized); a bare GET shows a confirm page
    require_once '../includes/security_sessions.php';
    if (!secLogoutAuthorized()) {
        secLogoutConfirmPage();
    }

    setcookie("PHPSESSID", '', time() - 3600, "/");
    unset($_COOKIE['PHPSESSID']);

    session_unset();
    session_destroy();

    redirect('/login.php');

}

if (isset($_POST['edit_profile'])) {

    validateCSRFToken($_POST['csrf_token']);

    $new_password = $_POST['new_password'];

    if (!empty($new_password)) {
        // MSP-DS-150: a changed portal password needs the current one (same as the agent profile)
        // MSP-DS-150 (complete): the check is counted and limited (5 wrong guesses per 5 minutes per account, atomic), so a stolen portal cookie cannot guess the password here
        require_once __DIR__ . '/../includes/security_policy.php';
        if (!secReauthPassword($mysqli, (int) $session_user_id, (string) ($_POST['current_password'] ?? ''), 2)) {
            logAction("Contact", "Edit", "Client contact $session_contact_name entered a wrong current password when changing their portal password", $session_client_id, $session_contact_id);
            flash_alert("Current password is incorrect", 'danger');
            redirect('profile.php');
        }
        // MSP-AUTH-4: the same password policy as staff; the current password was already checked, so a refusal here costs no attempt
        $new_password_error = !is_string($new_password) ? 'Invalid password.' : secPasswordPolicyError($new_password, ['email' => (string) ($session_contact_email ?? ''), 'name' => (string) ($session_contact_name ?? '')], $mysqli);
        if ($new_password_error !== null) {
            flash_alert($new_password_error, 'danger');
            redirect('profile.php');
        }
        $password_hash = mysqli_real_escape_string($mysqli, secPasswordHash($new_password));   // MSP-AUTH-7: Argon2id, like staff
        mysqli_query($mysqli, "UPDATE users SET user_password = '$password_hash' WHERE user_id = $session_user_id");
        $_SESSION['portal_sv'] = secPortalSessionsRevoke($mysqli, (int) $session_user_id);   // MSP-DS-145: every other portal session of this account ends, this browser stays
        $_SESSION['portal_pw_fp'] = hash('sha256', (string) mysqli_fetch_row(mysqli_query($mysqli, "SELECT user_password FROM users WHERE user_id = $session_user_id"))[0]);   // MSP-DS-145: this browser stays signed in, the others do not

        // Logging
        logAction("Contact", "Edit", "Client contact $session_contact_name edited their profile/password in the client portal", $session_client_id, $session_contact_id);
    }

    redirect('index.php');

}

if (isset($_POST['add_contact'])) {

    validateCSRFToken($_POST['csrf_token']);

    if ($session_contact_primary == 0 && !$session_contact_is_technical_contact) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

    $contact_name = sanitizeInput($_POST['contact_name']);
    $contact_email = sanitizeInput($_POST['contact_email']);
    $contact_email_raw = trim(strip_tags((string) ($_POST['contact_email'] ?? '')));   // unescaped, for helpers that escape for themselves (review R33)
    $contact_technical = intval($_POST['contact_technical'] ?? 0);
    $contact_billing = intval($_POST['contact_billing'] ?? 0);
    $contact_auth_method = sanitizeInput($_POST['contact_auth_method'] ?? '');

    // Auth method is a fixed set; only the primary contact may grant technical/billing roles
    if (!in_array($contact_auth_method, ['', 'local', 'azure'], true)) {
        flash_alert("Invalid authentication method", 'danger');
        redirect('contact_add.php');
    }
    if ($session_contact_primary != 1) {
        $contact_technical = 0;
        $contact_billing = 0;
        $contact_auth_method = '';   // only the primary contact may create a portal login
    }

    // MSP-DS-91: every refusal below is logged, and a portal client that collects 5 refusals in an hour is refused outright (with the same
    // generic message), so the form cannot be used to probe which addresses exist as staff logins or other clients' contacts.
    require_once dirname(__DIR__) . '/includes/inbound_routing.php';
    if (portalContactProbeLimited($mysqli, intval($session_client_id))) {
        flash_alert("This email address cannot be used for a portal contact. Please contact support if you need help.", 'danger');
        redirect('contact_add.php');
    }

    // Check the email isn't already in use
    $sql = mysqli_query($mysqli, "SELECT user_id FROM users WHERE user_email = '$contact_email'");
    if ($sql && mysqli_num_rows($sql) > 0) {
        logAction('Client Portal', 'Contact Address Refused', 'A portal contact tried to add an address that is already a login', $session_client_id, 0);
        flash_alert("This email address cannot be used for a portal contact. Please contact support if you need help.", 'danger');   // MSP-DS-16/91 (review R32): one answer for every refusal reason, so this form is no existence oracle
        redirect('contact_add.php');
    }

    // An address that belongs to another client (a contact of theirs, or on a domain they list) cannot be claimed here: inbound
    // support mail from it would be filed under this client (MSP-DS-16)
    require_once dirname(__DIR__) . '/includes/inbound_routing.php';
    if ($contact_email !== '' && portalContactEmailConflict($mysqli, $contact_email_raw, $session_client_id) !== '') {
        logAction('Client Portal', 'Contact Address Refused', 'A portal contact tried to add an address that belongs to another client', $session_client_id, 0);
        flash_alert("This email address cannot be used for a portal contact. Please contact support if you need help.", 'danger');   // MSP-DS-16/91 (review R32): one answer for every refusal reason, so this form is no existence oracle
        redirect('contact_add.php');
    }

    // Create user account with rand password for the contact
    $contact_user_id = 0;
    if ($contact_name && $contact_email && $contact_auth_method) {

        $password_hash = secPasswordHash(randomString());

        mysqli_query($mysqli, "INSERT INTO users SET user_name = '$contact_name', user_email = '$contact_email', user_password = '$password_hash', user_auth_method = '$contact_auth_method', user_type = 2");

        $contact_user_id = mysqli_insert_id($mysqli);

    }

    // Create contact record
    mysqli_query($mysqli, "INSERT INTO contacts SET contact_name = '$contact_name', contact_email = '$contact_email', contact_billing = $contact_billing, contact_technical = $contact_technical, contact_client_id = $session_client_id, contact_user_id = $contact_user_id");

    $contact_id = mysqli_insert_id($mysqli);

    // Logging
    logAction("Contact", "Create", "Client contact $session_contact_name created contact $contact_name in the client portal", $session_client_id, $contact_id);

    customAction('contact_create', $contact_id);

    flash_alert("Contact $contact_name created");

    redirect('contacts.php');

}

if (isset($_POST['edit_contact'])) {

    validateCSRFToken($_POST['csrf_token']);

    if ($session_contact_primary == 0 && !$session_contact_is_technical_contact) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

    $contact_id = intval($_POST['contact_id']);
    $contact_name = sanitizeInput($_POST['contact_name']);
    $contact_email = sanitizeInput($_POST['contact_email']);
    $contact_email_raw = trim(strip_tags((string) ($_POST['contact_email'] ?? '')));   // unescaped, for helpers that escape for themselves (review R33)
    $contact_technical = intval($_POST['contact_technical'] ?? 0);
    $contact_billing = intval($_POST['contact_billing'] ?? 0);
    $contact_auth_method = sanitizeInput($_POST['contact_auth_method'] ?? '');

    // Get the existing contact_user_id - we look it up ourselves so the user can't just overwrite random users.
    // The primary contact (and archived contacts) can never be edited from here: the users row
    // carries the login email/auth method, so changing it would be an account takeover.
    $sql = mysqli_query($mysqli,"SELECT contact_user_id, contact_technical, contact_billing, contact_email, user_auth_method FROM contacts LEFT JOIN users ON user_id = contact_user_id WHERE contact_id = $contact_id AND contact_client_id = $session_client_id AND contact_primary = 0 AND contact_archived_at IS NULL");
    $row = mysqli_fetch_assoc($sql);
    if (!$row) {
        flash_alert("Contact cannot be edited", 'danger');
        redirect('contacts.php');
    }
    // A non-primary technical contact must not be able to take over a contact that holds technical or billing rights by
    // re-pointing its login email (password reset) - that would hand out the roles only the primary contact may grant.
    if ($session_contact_primary != 1 && $contact_id !== $session_contact_id && (intval($row['contact_technical']) === 1 || intval($row['contact_billing']) === 1)) {
        flash_alert("Only the primary contact can edit a contact with technical or billing rights", 'danger');
        redirect('contacts.php');
    }
    $contact_user_id = intval($row['contact_user_id']);

    if (!in_array($contact_auth_method, ['', 'local', 'azure'], true)) {
        flash_alert("Invalid authentication method", 'danger');
        redirect('contact_edit.php?id=' . $contact_id);
    }

    // A non-primary technical contact must not rewrite the login of a contact that holds technical or billing
    // rights (a password reset on the new email would hand over that role). Only the primary contact may, or
    // the contact may edit its own record (nightly MSP-3).
    if ($session_contact_primary != 1 && ($row['contact_technical'] == 1 || $row['contact_billing'] == 1) && $contact_id != intval($session_contact_id)) {
        flash_alert("Only the primary contact can edit a contact with technical or billing rights", 'danger');
        redirect('contacts.php');
    }

    // Only the primary contact may change technical/billing roles
    if ($session_contact_primary != 1) {
        $contact_technical = intval($row['contact_technical']);
        $contact_billing = intval($row['contact_billing']);
    }

    // Login identity (email, auth method, the login row itself) is account-takeover material: a new login email can pull a password reset.
    // Only the primary contact may change another contact's, or create a login; a contact editing its own record still may. For anyone else
    // both stay exactly as stored, whatever was posted, and the users row is not written.
    $can_edit_login = ($session_contact_primary == 1 || $contact_id === $session_contact_id);
    if (!$can_edit_login) {
        $contact_email = mysqli_real_escape_string($mysqli, (string) $row['contact_email']);
        $contact_auth_method = mysqli_real_escape_string($mysqli, (string) $row['user_auth_method']);
    }

    if ($can_edit_login) {
        // MSP-DS-91: refusals are logged and rate-limited (see add_contact)
        require_once dirname(__DIR__) . '/includes/inbound_routing.php';
        if (portalContactProbeLimited($mysqli, intval($session_client_id))) {
            flash_alert("This email address cannot be used for a portal contact. Please contact support if you need help.", 'danger');
            redirect('contact_edit.php?id=' . $contact_id);
        }

        // Check the email isn't already in use
        $sql = mysqli_query($mysqli, "SELECT user_id FROM users WHERE user_email = '$contact_email' AND user_id != $contact_user_id");
        if ($sql && mysqli_num_rows($sql) > 0) {
            logAction('Client Portal', 'Contact Address Refused', 'A portal contact tried to set an address that is already a login', $session_client_id, 0);
            flash_alert("This email address cannot be used for a portal contact. Please contact support if you need help.", 'danger');   // MSP-DS-16/91 (review R32): one answer for every refusal reason
            redirect('contact_edit.php?id=' . $contact_id);
        }

        // Same claim check as add_contact (MSP-DS-16)
        require_once dirname(__DIR__) . '/includes/inbound_routing.php';
        if ($contact_email !== '' && portalContactEmailConflict($mysqli, $contact_email_raw, $session_client_id, $contact_id) !== '') {
            logAction('Client Portal', 'Contact Address Refused', 'A portal contact tried to set an address that belongs to another client', $session_client_id, 0);
            flash_alert("This email address cannot be used for a portal contact. Please contact support if you need help.", 'danger');   // MSP-DS-16/91 (review R32): one answer for every refusal reason
            redirect('contact_edit.php?id=' . $contact_id);
        }
    }

    // Update Existing User
    if (!$can_edit_login) {
        // No write to the users table (see above).
    } elseif ($contact_user_id > 0) {
        // MSP-DS-145 (re-review MRR-11): decided in SQL, with the same escaped values the UPDATE writes, before the row changes
        $contact_login_changed = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT (user_email <> '$contact_email' OR user_auth_method <> '$contact_auth_method') AS changed, (user_email <> '$contact_email') AS email_changed FROM users WHERE user_id = $contact_user_id AND user_type = 2 LIMIT 1"));
        // The reset token is cleared first (SET is evaluated left to right) when the login identity changes, so a link issued for the old one dies
        mysqli_query($mysqli, "UPDATE users SET user_password_reset_token = IF(user_email <> '$contact_email' OR user_auth_method <> '$contact_auth_method', NULL, user_password_reset_token), user_name = '$contact_name', user_email = '$contact_email', user_auth_method = '$contact_auth_method' WHERE user_id = $contact_user_id AND user_type = 2");
        // A changed sign-in email or login method ends that contact's open portal sessions (same rule as agent/post/contact.php)
        if ($contact_login_changed && !empty($contact_login_changed['changed'])) {
            require_once dirname(__DIR__) . '/includes/security_sessions.php';
            $new_sv = secPortalSessionsRevoke($mysqli, $contact_user_id);
            require_once dirname(__DIR__) . '/includes/security_policy.php';
            secPortalEntraUnbind($mysqli, $contact_user_id, (string) $contact_auth_method, !empty($contact_login_changed['email_changed']));   // MSP-AUTH-12: same rule as agent/post/contact.php: a new e-mail or sign-in method starts a new Entra binding
            if ($contact_user_id === (int) $session_user_id) {
                $_SESSION['portal_sv'] = $new_sv;   // a contact editing their own record keeps this browser
            }
        }

    // Else, create New User
    } elseif ($contact_user_id == 0 && $contact_name && $contact_email && $contact_auth_method) {
        $password_hash = secPasswordHash(randomString());
        mysqli_query($mysqli, "INSERT INTO users SET user_name = '$contact_name', user_email = '$contact_email', user_password = '$password_hash', user_auth_method = '$contact_auth_method', user_type = 2");

        $contact_user_id = mysqli_insert_id($mysqli);
    }

    // Update contact
    mysqli_query($mysqli, "UPDATE contacts SET contact_name = '$contact_name', contact_email = '$contact_email', contact_billing = $contact_billing, contact_technical = $contact_technical, contact_user_id = $contact_user_id WHERE contact_id = $contact_id AND contact_client_id = $session_client_id AND contact_archived_at IS NULL AND contact_primary = 0");

    logAction("Contact", "Edit", "Client contact $session_contact_name edited contact $contact_name in the client portal", $session_client_id, $contact_id);

    flash_alert("Contact $contact_name updated");

    redirect('contacts.php');

    customAction('contact_update', $contact_id);

}

if (isset($_GET['add_payment_by_provider'])) {

    validateCSRFToken($_GET['csrf_token']);

    // Charging the saved card is a billing action: primary or billing contacts only
    if ($session_contact_primary != 1 && !$session_contact_is_billing_contact) {
        flash_alert("You do not have permission to make payments", 'danger');
        redirect();
    }

    $invoice_id = intval($_GET['invoice_id']);
    $saved_payment_id = intval($_GET['add_payment_by_provider']);

    // Get invoice details
    $sql = mysqli_query($mysqli,"SELECT * FROM invoices
            LEFT JOIN clients ON invoice_client_id = client_id
            LEFT JOIN contacts ON client_id = contact_client_id AND contact_primary = 1
            WHERE invoice_id = $invoice_id AND client_id = $session_client_id"
    );
    $row = mysqli_fetch_assoc($sql);
    $invoice_number = intval($row['invoice_number']);
    $invoice_status = sanitizeInput($row['invoice_status']);
    $invoice_amount = floatval($row['invoice_amount']);
    $invoice_prefix = sanitizeInput($row['invoice_prefix']);
    $invoice_number = intval($row['invoice_number']);
    $invoice_url_key = sanitizeInput($row['invoice_url_key']);
    $invoice_currency_code = sanitizeInput($row['invoice_currency_code']);
    $client_id = intval($row['client_id']);
    $client_name = sanitizeInput($row['client_name']);
    $contact_name = sanitizeInput($row['contact_name']);
    $contact_email = sanitizeInput($row['contact_email']);
    $contact_phone = sanitizeInput(formatPhoneNumber($row['contact_phone'], $row['contact_phone_country_code']));
    $contact_extension = preg_replace("/[^0-9]/", '',$row['contact_extension']);
    $contact_mobile = sanitizeInput(formatPhoneNumber($row['contact_mobile'], $row['contact_mobile_country_code']));

    // Check to make sure saved payment method belongs to logged in client
    if ($client_id !== $session_client_id) {
        flash_alert("Saved Payment method does not belong to you!", 'danger');
        redirect();
    }

    // Get ITFlow company details
    $sql = mysqli_query($mysqli,"SELECT * FROM companies WHERE company_id = 1");
    $row = mysqli_fetch_assoc($sql);
    $company_name = sanitizeInput($row['company_name']);
    $company_country = sanitizeInput($row['company_country']);
    $company_address = sanitizeInput($row['company_address']);
    $company_city = sanitizeInput($row['company_city']);
    $company_state = sanitizeInput($row['company_state']);
    $company_zip = sanitizeInput($row['company_zip']);
    $company_phone = sanitizeInput(formatPhoneNumber($row['company_phone'], $row['company_phone_country_code']));
    $company_email = sanitizeInput($row['company_email']);
    $company_website = sanitizeInput($row['company_website']);

    // Sanitize Config vars from get_settings.php
    $config_invoice_from_name = sanitizeInput($config_invoice_from_name);
    $config_invoice_from_email = sanitizeInput($config_invoice_from_email);

    // Get Client Payment Details
    $sql = mysqli_query($mysqli, "SELECT * FROM client_saved_payment_methods LEFT JOIN payment_providers ON saved_payment_provider_id = payment_provider_id LEFT JOIN client_payment_provider ON client_payment_provider.client_id = saved_payment_client_id AND client_payment_provider.payment_provider_id = saved_payment_provider_id WHERE saved_payment_id = $saved_payment_id AND saved_payment_client_id = $session_client_id LIMIT 1");
    $row = mysqli_fetch_assoc($sql);

    $public_key = sanitizeInput($row['payment_provider_public_key']);
    $private_key = sanitizeInput(decryptSetting($row['payment_provider_private_key'] ?? ''));
    $account_id = intval($row['payment_provider_account']);
    $expense_category_id = intval($row['payment_provider_expense_category']);
    $expense_vendor_id = intval($row['payment_provider_expense_vendor']);
    $expense_percentage_fee = floatval($row['payment_provider_expense_percentage_fee']);
    $expense_flat_fee = floatval($row['payment_provider_expense_flat_fee']);
    $payment_provider_client = sanitizeInput($row['payment_provider_client']);
    $saved_payment_method = sanitizeInput($row['saved_payment_provider_method']);
    $saved_payment_description = sanitizeInput($row['saved_payment_description']);
    $payment_client_id = intval($row['saved_payment_client_id']);

    // Sanity checks
    if ($payment_client_id !== $session_client_id) {
        flash_alert("Saved Payment method does not belong to you!", 'danger');
        redirect();
    } elseif (!$payment_provider_client || !$saved_payment_method) {
        flash_alert("Stripe not enabled or no client card saved", 'error');
        redirect();
    } elseif ($invoice_status !== 'Sent' && $invoice_status !== 'Viewed') {
        flash_alert("Invalid invoice state (draft/partial/paid/not billable)", 'error');
        redirect();
    } elseif ($invoice_amount == 0) {
        flash_alert("Invalid invoice amount", 'error');
        redirect();
    } elseif (!cardPaymentAllowedForInvoice($mysqli, $invoice_amount, intval($row['payment_provider_id'] ?? 0))) {   // MSP-DS-102
        flash_alert("This invoice cannot be paid by card", 'error');
        redirect();
    }

    // Initialize Stripe
    require_once __DIR__ . '/../plugins/stripe-php/init.php';
    $stripe = new \Stripe\StripeClient($private_key);

    // MSP-DS-166 / MSP-DS-32: claim the charge (row-locked invoice, balance read under the lock, one shared idempotency key) BEFORE Stripe is called
    $charge_claim = chargeAttemptClaim($mysqli, $invoice_id, 'portal', $saved_payment_id, chargeAttemptStripeLookup($stripe));
    if (!$charge_claim['ok']) {
        flash_alert($charge_claim['message'], $charge_claim['reason'] === 'nothing_due' ? 'error' : 'warning');
        redirect();
    }
    $balance_to_pay = $charge_claim['balance'];   // MSP-INJ-26(a): the balance, not the invoice total
    $charge_attempt_id = $charge_claim['attempt_id'];
    $pi_description = "RivetMSP: $client_name payment of $invoice_currency_code $balance_to_pay for $invoice_prefix$invoice_number";

    // Create a payment intent
    try {
        $payment_intent = chargeAttemptSend(fn (array $charge_params) => $stripe->paymentIntents->create($charge_params, ['idempotency_key' => $charge_claim['key']]), [   // M5-7
            'amount' => stripeAmountToMinor($balance_to_pay, $invoice_currency_code), // MSP-DS-161: the currency's minor unit (JPY x1, KWD x1000), same helper as the agent/guest/cron sites
            'currency' => $invoice_currency_code,
            'customer' => $payment_provider_client,
            'payment_method' => $saved_payment_method,
            'off_session' => true,
            'confirm' => true,
            'description' => $pi_description,
            'metadata' => [
                'itflow_client_id' => $client_id,
                'itflow_client_name' => $client_name,
                'itflow_invoice_number' => $invoice_prefix . $invoice_number,
                'itflow_invoice_id' => $invoice_id,
                'itflow_install' => stripeInstallMarker(),
                'rivet_attempt_key' => $charge_claim['key'],
            ]
        ], !empty($charge_claim['reused']));

        // Get details from PI
        $pi_id = sanitizeInput($payment_intent->id);
        $pi_date = date('Y-m-d', $payment_intent->created);
        $pi_amount_paid = stripeAmountFromMinor($payment_intent->amount_received, $payment_intent->currency);
        $pi_currency = strtoupper(sanitizeInput($payment_intent->currency));
        $pi_livemode = $payment_intent->livemode;
        chargeAttemptStoreResult($mysqli, $charge_attempt_id, $payment_intent->status, $pi_id);   // MSP-DS-166: pending (ACH) / failed / succeeded-not-yet-recorded

    } catch (Exception $e) {
        $payment_intent = null;
        chargeAttemptStoreException($mysqli, $charge_attempt_id, $e);   // a timeout keeps the attempt (and its key) claimed
        $error = $e->getMessage();
        error_log("Stripe payment error - encountered exception during payment intent for invoice ID $invoice_id / $invoice_prefix$invoice_number: $error");
        logApp("Stripe", "error", "Exception during PI for invoice ID $invoice_id: $error");
    }

    if ($payment_intent && $payment_intent->status == "succeeded" && stripeAmountToMinor($balance_to_pay, $invoice_currency_code) === intval($payment_intent->amount_received)) {

        // Record the payment first, exactly once per PaymentIntent (the webhook may have recorded it already)
        try {
            $stripe_payment_recorded = insertStripePaymentOnce($mysqli, $pi_date, $pi_amount_paid, $pi_currency, $account_id, 'Stripe', $pi_id, $invoice_id);
            chargeAttemptFinish($mysqli, $charge_attempt_id, 'succeeded');
        } catch (\Throwable $e) {
            // R2 MONEY: the card WAS charged but the invoice lock timed out: the webhook records the payment; leave the attempt claimed and say so
            error_log("Stripe payment $pi_id for invoice $invoice_id taken but not recorded now: " . $e->getMessage());
            logApp("Stripe", "error", "Payment $pi_id for invoice ID $invoice_id was taken at Stripe but could not be recorded now (" . $e->getMessage() . "); the webhook will record it");
            flash_alert("Your card was charged, but the invoice was busy and the payment could not be recorded yet. It will be recorded automatically in a moment; please do not pay again.", 'warning');
            redirect();
        }
        if (!$stripe_payment_recorded) {
            flash_alert("Payment already recorded", 'info');
            redirect();
        }

        // Update Invoice Status
        $stripe_final_status = stripePaymentFinalStatus($mysqli, $invoice_id, $pi_id);
        $payment_needs_review = stripePaymentNeedsReview();   // R5: money on an invoice that is no longer payable is recorded and billing was told: no receipt, 'Invoice Paid' notice or event
        mysqli_query($mysqli, "INSERT INTO history SET history_status = '$stripe_final_status', history_description = 'Online Payment added (agent)', history_invoice_id = $invoice_id");

        // Email receipt
        if (!empty($config_smtp_host) && !$payment_needs_review) {
            $subject = "Payment Received - Invoice $invoice_prefix$invoice_number";
            $body = "Hello $contact_name,<br><br>We have received online payment for the amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " for invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a>. Please keep this email as a receipt for your records.<br><br>Amount Paid: " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . "<br><br>Thank you for your business!<br><br><br>--<br>$company_name - Billing Department<br>$config_invoice_from_email<br>$company_phone";

            // Queue Mail
            $data = [
                [
                    'from' => $config_invoice_from_email,
                    'from_name' => $config_invoice_from_name,
                    'recipient' => $contact_email,
                    'recipient_name' => $contact_name,
                    'subject' => $subject,
                    'body' => $body,
                ]
            ];

            // Email the internal notification address too
            if (!empty($config_invoice_paid_notification_email)) {
                $subject = "Payment Received - $client_name - Invoice $invoice_prefix$invoice_number";
                $body = "Hello, <br><br>This is a notification that an invoice has been paid in RivetMSP. Below is a copy of the receipt sent to the client:-<br><br>--------<br><br>Hello $contact_name,<br><br>We have received online payment for the amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " for invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a>. Please keep this email as a receipt for your records.<br><br>Amount Paid: " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . "<br><br>Thank you for your business!<br><br><br>--<br>$company_name - Billing Department<br>$config_invoice_from_email<br>$company_phone";

                $data[] = [
                    'from' => $config_invoice_from_email,
                    'from_name' => $config_invoice_from_name,
                    'recipient' => $config_invoice_paid_notification_email,
                    'recipient_name' => $contact_name,
                    'subject' => $subject,
                    'body' => $body,
                ];
            }

            $mail = addToMailQueue($data);

            // Email Logging
            $email_id = mysqli_insert_id($mysqli);
            mysqli_query($mysqli,"INSERT INTO history SET history_status = 'Sent', history_description = 'Payment Receipt sent to mail queue ID: $email_id!', history_invoice_id = $invoice_id");
            logAction("Invoice", "Payment", "Payment receipt for invoice $invoice_prefix$invoice_number queued to $contact_email Email ID: $email_id", $client_id, $invoice_id);
        }

        // Log info
        $extended_log_desc = '';
        if (!$pi_livemode) {
            $extended_log_desc = '(DEV MODE)';
        }

        // Create Stripe payment gateway fee as an expense (if configured)
        if ($expense_vendor_id > 0 && $expense_category_id > 0) {
            $gateway_fee = round($invoice_amount * $expense_percentage_fee + $expense_flat_fee, 2);
            mysqli_query($mysqli,"INSERT INTO expenses SET expense_date = '$pi_date', expense_amount = $gateway_fee, expense_currency_code = '$invoice_currency_code', expense_account_id = $account_id, expense_vendor_id = $expense_vendor_id, expense_client_id = $client_id, expense_category_id = $expense_category_id, expense_description = 'Stripe Transaction for Invoice $invoice_prefix$invoice_number In the Amount of $balance_to_pay', expense_reference = 'Stripe - $pi_id $extended_log_desc'");
        }

        // Notify/log
        if (!$payment_needs_review) { appNotify("Invoice Paid", "Invoice $invoice_prefix$invoice_number automatically paid", "/agent/invoice.php?invoice_id=$invoice_id", $client_id); }
        logAction("Invoice", "Payment", "$session_name initiated Stripe payment amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " added to invoice $invoice_prefix$invoice_number - $pi_id $extended_log_desc", $client_id, $invoice_id);
        if (!$payment_needs_review) { customAction('invoice_pay', $invoice_id); }

        flash_alert("The amount " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " paid Invoice $invoice_prefix$invoice_number");

        redirect();

    } elseif ($payment_intent && $payment_intent->status == 'processing') {
        // MSP-DS-32: a bank (ACH) debit is accepted and settles days later: not a failure, and the attempt stays 'pending' so nobody charges it again;
        // the webhook records the payment (or fails the attempt) when Stripe reports the result.
        mysqli_query($mysqli, "INSERT INTO history SET history_status = 'Payment pending', history_description = 'Bank payment submitted and processing (not yet settled). Stripe PaymentIntent $pi_id', history_invoice_id = $invoice_id");
        logAction("Invoice", "Payment", "Bank payment for invoice $invoice_prefix$invoice_number submitted and processing - $pi_id", $client_id, $invoice_id);
        flash_alert("Bank payment submitted. It is processing and will be recorded when it clears; do not pay this invoice again", 'info');

        redirect();

    } else {
        if ($payment_intent && $payment_intent->status == 'succeeded') {
            // money was taken but the amount differs from the balance claimed: keep the attempt closed (no second charge) and flag it
            chargeAttemptFinish($mysqli, $charge_attempt_id, 'succeeded', 'amount received differs from the balance charged');
            appNotify("Invoice Payment Needs Review", "Stripe took a payment for invoice $invoice_prefix$invoice_number ($pi_id) whose amount differs from the balance; it was not recorded. Check it in Stripe.", "/agent/invoice.php?invoice_id=$invoice_id", $client_id);
        }
        mysqli_query($mysqli, "INSERT INTO history SET history_status = 'Payment failed', history_description = 'Stripe pay failed due to payment error', history_invoice_id = $invoice_id");

        logAction("Invoice", "Payment", "Failed online payment amount of invoice $invoice_prefix$invoice_number due to Stripe payment error", $client_id, $invoice_id);
        flash_alert("Payment failed", 'error');

        redirect();
    }

}

if (isset($_POST['create_stripe_customer'])) {

    validateCSRFToken($_POST['csrf_token']);

    if ($session_contact_primary == 0 && !$session_contact_is_billing_contact) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

    // Get Stripe provider
    $stripe_provider_result = mysqli_query($mysqli, "
        SELECT * FROM payment_providers
        WHERE payment_provider_name = 'Stripe'
        AND payment_provider_active = 1
        LIMIT 1
    ");

    $stripe_provider = mysqli_fetch_assoc($stripe_provider_result);
    if (!$stripe_provider) {
        flash_alert("Stripe provider is not configured in the system.", 'danger');
        redirect("saved_payment_methods.php");
    }

    $stripe_provider_id = intval($stripe_provider['payment_provider_id']);
    $stripe_secret_key = nullable_htmlentities(decryptSetting($stripe_provider['payment_provider_private_key'] ?? ''));

    if (empty($stripe_secret_key)) {
        flash_alert("Stripe credentials missing. Please contact support.", 'danger');
        redirect("saved_payment_methods.php");
    }

    // Check if client already has a Stripe customer
    $existing_customer = mysqli_fetch_assoc(mysqli_query($mysqli, "
        SELECT payment_provider_client
        FROM client_payment_provider
        WHERE client_id = $session_client_id
        AND payment_provider_id = $stripe_provider_id
        LIMIT 1
    "));

    if (!$existing_customer) {
        try {
            // Initialize Stripe
            require_once '../plugins/stripe-php/init.php';
            $stripe = new \Stripe\StripeClient($stripe_secret_key);

            // Create new customer in Stripe
            $customer = $stripe->customers->create([
                'name' => $session_client_name,
                'email' => $session_contact_email,
                'metadata' => [
                    'itflow_client_id' => $session_client_id,
                    'consent_by' => $session_contact_name
                ]
            ]);

            $stripe_customer_id = sanitizeInput($customer->id);

            // Insert customer into client_payment_provider
            mysqli_query($mysqli, "
                INSERT INTO client_payment_provider
                SET client_id = $session_client_id,
                    payment_provider_id = $stripe_provider_id,
                    payment_provider_client = '$stripe_customer_id',
                    client_payment_provider_created_at = NOW()
            ");

            logAction("Stripe", "Create", "$session_contact_name created Stripe customer for $session_client_name as $stripe_customer_id and authorized future automatic payments", $session_client_id, $session_client_id);

            flash_alert("Stripe customer created. Thank you for your consent.");

        } catch (Exception $e) {
            $error = $e->getMessage();

            error_log("Stripe error while creating customer for $session_client_name: $error");

            logApp("Stripe", "error", "Failed to create Stripe customer for $session_client_name: $error");

            flash_alert("An error occurred while creating your Stripe customer. Please try again.", 'danger');

        }

    } else {
        flash_alert("Stripe customer already exists for your account.", 'danger');
    }

    redirect('saved_payment_methods.php');
}

if (isset($_GET['create_stripe_checkout'])) {

    // This page is called by autopay_setup_stripe.js, returns a Checkout Session client_secret.
    // MSP-TENANT-6: POST only, with the portal CSRF token (a cross-site page could otherwise make a signed-in billing contact create Stripe setup sessions).
    // Answers in JSON like the rest of this endpoint; validateCSRFToken() redirects, which a fetch() caller cannot use.
    header('Content-Type: application/json');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        echo json_encode(['error' => 'POST required']);
        exit();
    }
    $csrf_sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!is_string($csrf_sent) || empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrf_sent)) {
        http_response_code(403);
        echo json_encode(['error' => 'CSRF token verification failed. Reload the page and try again.']);
        exit();
    }

    if ($session_contact_primary == 0 && !$session_contact_is_billing_contact) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

    // Fetch Stripe provider info
    $stripe_provider_result = mysqli_query($mysqli, "
        SELECT * FROM payment_providers
        WHERE payment_provider_name = 'Stripe'
        AND payment_provider_active = 1
        LIMIT 1
    ");

    $stripe_provider = mysqli_fetch_assoc($stripe_provider_result);
    if (!$stripe_provider) {
        http_response_code(400);
        echo json_encode(['error' => 'Stripe provider not configured']);
        exit();
    }

    $stripe_provider_id = intval($stripe_provider['payment_provider_id']);
    $stripe_secret_key = nullable_htmlentities(decryptSetting($stripe_provider['payment_provider_private_key'] ?? ''));

    if (empty($stripe_secret_key)) {
        http_response_code(400);
        echo json_encode(['error' => 'Stripe secret key missing']);
        exit();
    }

    // Get client currency
    $client_currency_result = mysqli_query($mysqli, "
        SELECT client_currency_code
        FROM clients
        WHERE client_id = $session_client_id
        LIMIT 1
    ");
    $client_currency_row = mysqli_fetch_assoc($client_currency_result);
    $client_currency = $client_currency_row['client_currency_code'] ?? 'usd';

    // Get client's Stripe customer ID - the session must be bound to it at
    // creation, or stripe_save_card below would attach whatever payment method
    // this checkout produces to the CURRENT logged-in client regardless of
    // which customer Stripe actually associates with the session.
    $client_provider_query = mysqli_query($mysqli, "
        SELECT payment_provider_client
        FROM client_payment_provider
        WHERE client_id = $session_client_id
        AND payment_provider_id = $stripe_provider_id
        LIMIT 1
    ");
    $client_provider = mysqli_fetch_assoc($client_provider_query);
    $stripe_customer_id = sanitizeInput($client_provider['payment_provider_client'] ?? '');

    if (empty($stripe_customer_id)) {
        http_response_code(400);
        echo json_encode(['error' => 'Stripe customer not found for client']);
        exit();
    }

    // Return URL when checkout finishes. Stripe sends the browser back with a plain GET (no way to attach the CSRF token), so the URL carries a one-time
    // value that only this session was given (MSP-TENANT-6); stripe_save_card refuses anything else. A few are kept so a second open tab still works.
    $setup_state = bin2hex(random_bytes(16));
    $_SESSION['stripe_setup_states'] = array_slice(array_merge($_SESSION['stripe_setup_states'] ?? [], [$setup_state]), -5);
    $return_url = "https://$config_base_url/client/post.php?stripe_save_card&state=$setup_state&session_id={CHECKOUT_SESSION_ID}";

    try {
        require_once '../plugins/stripe-php/init.php';
        $stripe = new \Stripe\StripeClient($stripe_secret_key);

        // Create checkout session
        $checkout_session = $stripe->checkout->sessions->create([
            'customer' => $stripe_customer_id,
            'currency' => $client_currency,
            'mode' => 'setup',
            'ui_mode' => 'embedded',
            'return_url' => $return_url,
        ]);

        echo json_encode(['clientSecret' => $checkout_session->client_secret]);

    } catch (Exception $e) {
        $error = $e->getMessage();
        error_log("Stripe error creating checkout session: $error");
        logApp("Stripe", "error", "Exception creating checkout session: $error");
        http_response_code(500);
        echo json_encode(['error' => 'Stripe Checkout session failed']);
    }

    exit;
}

if (isset($_GET['stripe_save_card'])) {

    // MSP-TENANT-6: Stripe's return redirect cannot carry the CSRF token (that is why the old check was removed), so the return URL created by
    // create_stripe_checkout carries a one-time state value bound to this session. Anything without a matching, unused value is refused before Stripe is contacted.
    $return_state = (string) ($_GET['state'] ?? '');
    $known_states = (array) ($_SESSION['stripe_setup_states'] ?? []);
    $state_ok = false;
    foreach ($known_states as $i => $known) {
        if ($return_state !== '' && hash_equals((string) $known, $return_state)) {
            $state_ok = true;
            unset($known_states[$i]);
        }
    }
    $_SESSION['stripe_setup_states'] = array_values($known_states);
    if (!$state_ok) {
        flash_alert("That card setup link is not valid any more. Please add your card again.", 'danger');
        redirect("saved_payment_methods.php");
    }

    if ($session_contact_primary == 0 && !$session_contact_is_billing_contact) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

    // Get Stripe provider
    $stripe_provider_result = mysqli_query($mysqli, "
        SELECT * FROM payment_providers
        WHERE payment_provider_name = 'Stripe'
        AND payment_provider_active = 1
        LIMIT 1
    ");

    $stripe_provider = mysqli_fetch_assoc($stripe_provider_result);
    if (!$stripe_provider) {
        flash_alert("Stripe provider not configured.", 'danger');
        redirect("saved_payment_methods.php");
    }

    $stripe_provider_id = intval($stripe_provider['payment_provider_id']);
    $stripe_secret_key = nullable_htmlentities(decryptSetting($stripe_provider['payment_provider_private_key'] ?? ''));

    if (empty($stripe_secret_key)) {
        flash_alert("Stripe credentials missing.", 'danger');
        redirect("saved_payment_methods.php");
    }

    // Get client's Stripe customer ID
    $client_provider_query = mysqli_query($mysqli, "
        SELECT payment_provider_client
        FROM client_payment_provider
        WHERE client_id = $session_client_id
        AND payment_provider_id = $stripe_provider_id
        LIMIT 1
    ");
    $client_provider = mysqli_fetch_assoc($client_provider_query);
    $stripe_customer_id = sanitizeInput($client_provider['payment_provider_client'] ?? '');

    if (empty($stripe_customer_id)) {
        flash_alert("Stripe customer ID not found for client.", 'danger');
        redirect("saved_payment_methods.php");
    }

    // Get session ID from URL
    $checkout_session_id = sanitizeInput($_GET['session_id']);

    try {
        require_once '../plugins/stripe-php/init.php';
        $stripe = new \Stripe\StripeClient($stripe_secret_key);

        // Retrieve checkout session & setup intent
        $checkout_session = $stripe->checkout->sessions->retrieve($checkout_session_id, []);

        // The session_id travels via a GET return-URL, so it isn't treated as a
        // secret - verify Stripe's own record of which customer this session
        // belongs to matches the currently logged-in client before attaching
        // anything, or a leaked/replayed session_id from a different client's
        // checkout could let this account attach that client's payment method.
        if (empty($checkout_session->customer) || (string) $checkout_session->customer !== $stripe_customer_id) {
            logApp("Stripe", "error", "Checkout session customer mismatch for client $session_client_id: session belongs to " . ($checkout_session->customer ?? '(none)'));
            flash_alert("This checkout session does not belong to your account.", 'danger');
            redirect("saved_payment_methods.php");
        }

        $setup_intent_id = $checkout_session->setup_intent;
        $setup_intent = $stripe->setupIntents->retrieve($setup_intent_id, []);
        $payment_method_id = sanitizeInput($setup_intent->payment_method);

        // Attach the payment method to the Stripe customer
        $stripe->paymentMethods->attach($payment_method_id, ['customer' => $stripe_customer_id]);

        // Retrieve PM details for logging and UI
        $payment_method_details = $stripe->paymentMethods->retrieve($payment_method_id, []);
        $card_brand = sanitizeInput($payment_method_details->card->brand);
        $last4 = sanitizeInput($payment_method_details->card->last4);
        $exp_month = sanitizeInput($payment_method_details->card->exp_month);
        $exp_year = sanitizeInput($payment_method_details->card->exp_year);

        $saved_payment_description = "$card_brand - $last4 | Exp $exp_month/$exp_year";

        // Insert into client_saved_payment_methods
        mysqli_query($mysqli, "
            INSERT INTO client_saved_payment_methods
            SET
                saved_payment_provider_method = '$payment_method_id',
                saved_payment_description = '$saved_payment_description',
                saved_payment_client_id = $session_client_id,
                saved_payment_provider_id = $stripe_provider_id,
                saved_payment_created_at = NOW()
        ");

    } catch (Exception $e) {
        $error = $e->getMessage();
        error_log("Stripe error while saving payment method: $error");
        logApp("Stripe", "error", "Exception saving payment method: $error");

        flash_alert("An error occurred while saving your payment method.", 'danger');
        redirect("saved_payment_methods.php");
    }

    // Email Confirmation
    $sql_settings = mysqli_query($mysqli, "
        SELECT * FROM companies, settings
        WHERE companies.company_id = settings.company_id
        AND companies.company_id = 1
    ");
    $row = mysqli_fetch_assoc($sql_settings);

    $company_name = sanitizeInput($row['company_name']);
    $company_phone = sanitizeInput(formatPhoneNumber($row['company_phone'], $row['company_phone_country_code']));
    $config_invoice_from_email = sanitizeInput($row['config_invoice_from_email']);
    $config_invoice_from_name = sanitizeInput($row['config_invoice_from_name']);

    if (!empty($row['config_smtp_host'])) {
        $subject = "Payment method saved";
        $body = "Hello $session_contact_name<br><br>
        Were writing to confirm that your payment details have been securely stored with Stripe our trusted payment processor.<br><br>
        You authorized us to automatically bill your card ($saved_payment_description) for future invoices.<br><br>
        You may update or remove your payment method at any time via the client portal.<br><br>
        Thank you for your business!<br><br>
        --<br>$company_name - Billing Department<br>$config_invoice_from_email<br>$company_phone";

        $data = [[
            'from' => $config_invoice_from_email,
            'from_name' => $config_invoice_from_name,
            'recipient' => $session_contact_email,
            'recipient_name' => $session_contact_name,
            'subject' => $subject,
            'body' => $body
        ]];

        $mail = addToMailQueue($data);
    }

    logAction("Stripe", "Update", "$session_contact_name saved payment method ($saved_payment_description) (PM: $payment_method_id)", $session_client_id);

    flash_alert("Payment method saved – thank you.");
    redirect("saved_payment_methods.php");
}

if (isset($_GET['delete_saved_payment'])) {

    validateCSRFToken($_GET['csrf_token']);

    if ($session_contact_primary == 0 && !$session_contact_is_billing_contact) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

    $saved_payment_id = intval($_GET['delete_saved_payment']);

    // Get Stripe provider info
    $stripe_provider_result = mysqli_query($mysqli, "
        SELECT * FROM payment_providers
        WHERE payment_provider_name = 'Stripe'
        AND payment_provider_active = 1
        LIMIT 1
    ");
    $stripe_provider = mysqli_fetch_assoc($stripe_provider_result);

    if (!$stripe_provider) {
        flash_alert("Stripe provider is not configured.", 'danger');
        redirect("saved_payment_methods.php");
    }

    $stripe_provider_id = intval($stripe_provider['payment_provider_id']);
    $stripe_secret_key = nullable_htmlentities(decryptSetting($stripe_provider['payment_provider_private_key'] ?? ''));

    if (empty($stripe_secret_key)) {
        flash_alert("Stripe credentials are missing.", 'danger');
        redirect("saved_payment_methods.php");
    }

    $saved_payment_result = mysqli_query($mysqli, "
        SELECT saved_payment_id, saved_payment_description, saved_payment_provider_method
        FROM client_saved_payment_methods
        WHERE saved_payment_id = $saved_payment_id
        AND saved_payment_client_id = $session_client_id
        AND saved_payment_provider_id = $stripe_provider_id
        LIMIT 1
    ");

    $saved_payment = mysqli_fetch_assoc($saved_payment_result);

    if (!$saved_payment) {
        flash_alert("Payment method not found or does not belong to you.", 'danger');
        redirect("saved_payment_methods.php");
    }

    $payment_method_id = sanitizeInput($saved_payment['saved_payment_provider_method']);

    $saved_payment_id = intval($saved_payment['saved_payment_id']);
    $saved_payment_description = nullable_htmlentities($saved_payment['saved_payment_description']);

    try {
        // Initialize Stripe
        require_once '../plugins/stripe-php/init.php';
        $stripe = new \Stripe\StripeClient($stripe_secret_key);

        // Detach the payment method from Stripe
        $stripe->paymentMethods->detach($payment_method_id, []);

    } catch (Exception $e) {
        $error = $e->getMessage();

        error_log("Stripe error while removing payment method $payment_method_id: $error");

        logApp("Stripe", "error", "Exception removing payment method $payment_method_id: $error");

        flash_alert("An error occurred while removing your payment method.", 'danger');

        redirect("saved_payment_methods.php");

    }

    // Remove saved payment method from local DB
    mysqli_query($mysqli, "
        DELETE FROM client_saved_payment_methods
        WHERE saved_payment_id = $saved_payment_id
    ");

    // Remove any auto-pay records using this payment method
    $recurring_invoices = mysqli_query($mysqli, "
        SELECT recurring_invoice_id
        FROM recurring_invoices
        WHERE recurring_invoice_client_id = $session_client_id
    ");

    while ($row = mysqli_fetch_assoc($recurring_invoices)) {
        $recurring_invoice_id = intval($row['recurring_invoice_id']);

        mysqli_query($mysqli, "
            DELETE FROM recurring_payments
            WHERE recurring_payment_recurring_invoice_id = $recurring_invoice_id
            AND recurring_payment_saved_payment_id = $saved_payment_id
        ");
    }

    logAction("Stripe", "Update", "$session_contact_name deleted Stripe payment method $saved_payment_description (PM: $payment_method_id)", $session_client_id);

    flash_alert("Payment method $saved_payment_description removed.");

    redirect("saved_payment_methods.php");
}

if (isset($_POST['set_recurring_payment'])) {

    validateCSRFToken($_POST['csrf_token']);

    // Switching autopay on or off is a billing action: primary or billing contacts only (as the other billing handlers, MSP-DS-17)
    if ($session_contact_primary != 1 && !$session_contact_is_billing_contact) {
        flash_alert("You do not have permission to change automatic payments", 'danger');
        redirect();
    }

    $recurring_invoice_id = intval($_POST['recurring_invoice_id']);
    $saved_payment_id = intval($_POST['saved_payment_id']);

    // Get Recurring Invoice Info for logging and alerting
    $sql = mysqli_query($mysqli, "SELECT * FROM recurring_invoices WHERE recurring_invoice_id = $recurring_invoice_id AND recurring_invoice_client_id = $session_client_id");
    $row = mysqli_fetch_assoc($sql);

    // Ownership check: reject outright instead of falling through to the DELETE/INSERT
    // below with an attacker-supplied recurring_invoice_id belonging to another client.
    if (!$row) {
        flash_alert("Recurring Invoice not found", 'error');
        redirect();
    }

    $recurring_invoice_prefix = sanitizeInput($row['recurring_invoice_prefix']);
    $recurring_invoice_number = intval($row['recurring_invoice_number']);
    $recurring_invoice_currency_code = sanitizeInput($row['recurring_invoice_currency_code']);
    $recurring_invoice_amount = floatval($row['recurring_invoice_amount']);

    if ($saved_payment_id) {

        // Get Payment provider and method
        $sql = mysqli_query($mysqli, "
            SELECT * FROM payment_providers
            LEFT JOIN client_saved_payment_methods ON saved_payment_provider_id = payment_provider_id
            WHERE saved_payment_id = $saved_payment_id
            AND saved_payment_client_id = $session_client_id
            AND payment_provider_active = 1
        ");

        $row = mysqli_fetch_assoc($sql);

        // The saved card must be this client's own, on an active provider: no row, no autopay (MSP-DS-17)
        if (!$row) {
            flash_alert("Saved payment method not found", 'error');
            redirect();
        }

        $provider_id = intval($row['payment_provider_id']);
        $provider_name = sanitizeInput($row['payment_provider_name']);
        $account_id = intval($row['payment_provider_account']);
        $saved_payment_description = sanitizeInput($row['saved_payment_description']);

        mysqli_query($mysqli, "DELETE FROM recurring_payments WHERE recurring_payment_recurring_invoice_id = $recurring_invoice_id");
        mysqli_query($mysqli,"INSERT INTO recurring_payments SET recurring_payment_currency_code = '$recurring_invoice_currency_code', recurring_payment_account_id = $account_id, recurring_payment_method = 'Credit Card', recurring_payment_recurring_invoice_id = $recurring_invoice_id, recurring_payment_saved_payment_id = $saved_payment_id");
        // Get Payment ID for reference
        $recurring_payment_id = mysqli_insert_id($mysqli);

        logAction("Recurring Invoice", "Auto Payment", "$session_name created Auto Pay for Recurring Invoice $recurring_invoice_prefix$recurring_invoice_number in the amount of " . numfmt_format_currency($currency_format, $recurring_invoice_amount, $recurring_invoice_currency_code), $session_client_id, $recurring_invoice_id);

        flash_alert("Automatic Payment $saved_payment_description enabled for Recurring Invoice $recurring_invoice_prefix$recurring_invoice_number");
    } else {
        // Delete
        mysqli_query($mysqli, "DELETE FROM recurring_payments WHERE recurring_payment_recurring_invoice_id = $recurring_invoice_id");

        logAction("Recurring Invoice", "Auto Payment", "$session_name removed Auto Pay for Recurring Invoice $recurring_invoice_prefix$recurring_invoice_number in the amount of " . numfmt_format_currency($currency_format, $recurring_invoice_amount, $recurring_invoice_currency_code), $session_client_id, $recurring_invoice_id);

        flash_alert("Automatic Payment Disabled for Recurring Invoice $recurring_invoice_prefix$recurring_invoice_number");
    }

    redirect();

}

if (isset($_POST['client_add_document'])) {

    validateCSRFToken($_POST['csrf_token']);

    // Permission check - only primary or technical contacts can create documents
    if ($session_contact_primary == 0 && !$session_contact_is_technical_contact) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

    $document_name = sanitizeInput($_POST['document_name']);
    $document_description = sanitizeInput($_POST['document_description']);
    $document_content_raw = sanitizeInput($document_name . " " . strip_tags($_POST['document_content']));

    // Create document
    mysqli_query($mysqli, "INSERT INTO documents SET
        document_name = '$document_name',
        document_description = '$document_description',
        document_content = '',
        document_content_raw = '$document_content_raw',
        document_client_visible = 1,
        document_client_id = $session_client_id,
        document_created_by = $session_contact_id");

    $document_id = mysqli_insert_id($mysqli);

    $processed_content = mysqli_escape_string(
        $mysqli,
        // Store what the contact wrote (data: images become local files). The PDF allow-list rivetPdfSafeHtml() is applied at RENDER time
        // (agent/post/document.php export_document) and the portal/guest pages render through HTMLPurifier, so saving does not strip legitimate
        // structure (dl/dt/dd, del, caption/col, ids, /uploads links) for good (review RR9).
        saveBase64Images(
            $_POST['document_content'],
            $_SERVER['DOCUMENT_ROOT'] . "/uploads/documents/",
            "uploads/documents/",
            $document_id
        )
    );

    // Document update content
    mysqli_query($mysqli,"UPDATE documents SET document_content = '$processed_content' WHERE document_id = $document_id");

    logAction("Document", "Create", "Client contact $session_contact_name created document $document_name", $session_client_id, $document_id);

    flash_alert("Document \"$document_name\" created successfully");

    redirect('documents.php');

}

if (isset($_POST['client_upload_document'])) {

    validateCSRFToken($_POST['csrf_token']);

    // Permission check - only primary or technical contacts can upload documents
    if ($session_contact_primary == 0 && !$session_contact_is_technical_contact) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    }

    $document_name = sanitizeInput($_POST['document_name']);
    $document_description = sanitizeInput($_POST['document_description']);
    $client_dir = "../uploads/clients/$session_client_id";

    // Create client directory if it doesn't exist
    if (!is_dir($client_dir)) {
        mkdir($client_dir, 0755, true);
    }

    // Allowed file extensions for documents
    $allowedExtensions = ['pdf', 'doc', 'docx', 'txt', 'md', 'odt', 'rtf'];

    // Check if file was uploaded
    if (isset($_FILES['document_file']) && $_FILES['document_file']['error'] == 0) {

        // Validate and get a safe file reference name
        if ($file_reference_name = checkFileUpload($_FILES['document_file'], $allowedExtensions)) {

            $file_tmp_path = $_FILES['document_file']['tmp_name'];
            $file_name = sanitizeInput($_FILES['document_file']['name']);
            $extParts = explode('.', $file_name);
            $file_extension = strtolower(end($extParts));
            $file_mime_type = sanitizeInput($_FILES['document_file']['type']);
            $file_size = intval($_FILES['document_file']['size']);

            // Define destination path and move the uploaded file
            $dest_path = $client_dir . "/" . $file_reference_name;

            if (move_uploaded_file($file_tmp_path, $dest_path)) {

                // Create document entry
                $document_content = "<p>Uploaded file: <strong>$file_name</strong></p><p>$document_description</p>";
                $document_content_raw = "$document_name $file_name $document_description";

                mysqli_query($mysqli, "INSERT INTO documents SET
                    document_name = '$document_name',
                    document_description = '$document_description',
                    document_content = '$document_content',
                    document_content_raw = '$document_content_raw',
                    document_client_visible = 1,
                    document_client_id = $session_client_id,
                    document_created_by = $session_contact_id");

                $document_id = mysqli_insert_id($mysqli);

                // Create file entry
                mysqli_query($mysqli, "INSERT INTO files SET
                    file_reference_name = '$file_reference_name',
                    file_name = '$file_name',
                    file_description = 'Attached to document: $document_name',
                    file_ext = '$file_extension',
                    file_mime_type = '$file_mime_type',
                    file_size = $file_size,
                    file_created_by = $session_contact_id,
                    file_client_id = $session_client_id");

                $file_id = mysqli_insert_id($mysqli);

                // Link file to document
                mysqli_query($mysqli, "INSERT INTO document_files SET document_id = $document_id, file_id = $file_id");

                logAction("Document", "Upload", "Client contact $session_contact_name uploaded document $document_name with file $file_name", $session_client_id, $document_id);

                flash_alert("Document \"$document_name\" uploaded successfully");

            } else {
                flash_alert('Error uploading file. Please try again.', 'error');
            }

        } else {
            flash_alert('Invalid file type. Please upload PDF, Word documents, or text files only.', 'error');
        }

    } else {
        flash_alert('Please select a file to upload.', 'error');
    }

    redirect('documents.php');
}

if (isset($_GET['client_serve_contract_doc'])) {
    validateCSRFToken($_GET['csrf_token']);
    $doc_id = intval($_GET['client_serve_contract_doc']);
    $doc = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT d.*, c.contract_client_id FROM contract_documents d
         JOIN contracts c ON d.doc_contract_id = c.contract_id
         WHERE d.doc_id = $doc_id AND c.contract_archived_at IS NULL LIMIT 1"
    ));
    // MSP-DS-152: same gate as the contracts page (primary or technical contact), no archived contracts
    if ($session_contact_primary == 0 && !$session_contact_is_technical_contact) {
        http_response_code(403); exit('Access denied');
    }
    if (!$doc || intval($doc['contract_client_id']) !== intval($session_client_id)) {
        http_response_code(403); exit('Access denied');
    }
    $path = $_SERVER['DOCUMENT_ROOT'] . "/uploads/contracts/{$doc['doc_contract_id']}/{$doc['doc_filename']}";
    if (!is_file($path)) { http_response_code(404); exit('File not found'); }
    $safe = preg_replace('/[^\w.\-]/', '_', $doc['doc_original_name']);
    header('Content-Type: ' . $doc['doc_mime_type']);
    header('Content-Disposition: inline; filename="' . $safe . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private');
    readfile($path);
    exit;
}

