<?php

/*
 * ITFlow - GET/POST request handler for tasks
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['add_task'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 2);

    $ticket_id = intval($_POST['ticket_id']);
    $task_name = sanitizeInput($_POST['name']);

    // Get Client ID from tickets using the ticket_id
    $client_id = intval(getFieldById('tickets', $ticket_id, 'ticket_client_id'));
    enforceClientAccess($client_id);

    mysqli_query($mysqli, "INSERT INTO tasks SET task_name = '$task_name', task_ticket_id = $ticket_id");

    $task_id = mysqli_insert_id($mysqli);

    logAction("Task", "Create", "$session_name created task $task_name", $client_id, $task_id);

    flash_alert("You created Task <strong>$task_name</strong>");

    redirect();

}

if (isset($_POST['add_project_task'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 2);

    $project_id = intval($_POST['project_id']);
    $task_name = sanitizeInput($_POST['name']);
    $milestone_id = intval($_POST['milestone_id'] ?? 0);
    $assigned_to = staffUserIdOrZero($mysqli, intval($_POST['assigned_to'] ?? 0));
    $task_start = sanitizeInput($_POST['start'] ?? '');
    $task_due = sanitizeInput($_POST['due'] ?? '');
    $task_completion_estimate = intval($_POST['completion_estimate'] ?? 0);
    $task_progress = intval($_POST['progress'] ?? 0);
    if ($task_progress < 0) { $task_progress = 0; }
    if ($task_progress > 100) { $task_progress = 100; }

    if ($task_start && $task_due && $task_start > $task_due) {
        flash_alert("Task start date can't be after its due date", 'error');
        redirect();
    }

    // Resolve client from the project for access checks/logging
    $client_id = intval(getFieldById('projects', $project_id, 'project_client_id'));
    if ($client_id) {
        enforceClientAccess($client_id);
    }

    $milestone_id_sql = $milestone_id ? $milestone_id : "NULL";
    $assigned_to_sql = $assigned_to ? $assigned_to : "NULL";
    $task_start_sql = $task_start ? "'$task_start'" : "NULL";
    $task_due_sql = $task_due ? "'$task_due'" : "NULL";

    mysqli_query($mysqli, "INSERT INTO tasks SET task_name = '$task_name', task_project_id = $project_id, task_milestone_id = $milestone_id_sql, task_assigned_to = $assigned_to_sql, task_start = $task_start_sql, task_due = $task_due_sql, task_completion_estimate = $task_completion_estimate, task_progress = $task_progress");

    $task_id = mysqli_insert_id($mysqli);

    logAction("Task", "Create", "$session_name created task $task_name", $client_id, $task_id);

    flash_alert("You created Task <strong>$task_name</strong>");

    redirect();

}

if (isset($_POST['edit_project_task'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 2);

    $task_id = intval($_POST['task_id']);
    $task_name = sanitizeInput($_POST['name']);
    $milestone_id = intval($_POST['milestone_id'] ?? 0);
    $assigned_to = staffUserIdOrZero($mysqli, intval($_POST['assigned_to'] ?? 0));
    $task_start = sanitizeInput($_POST['start'] ?? '');
    $task_due = sanitizeInput($_POST['due'] ?? '');
    $task_completion_estimate = intval($_POST['completion_estimate'] ?? 0);
    $task_progress = intval($_POST['progress'] ?? 0);
    if ($task_progress < 0) { $task_progress = 0; }
    if ($task_progress > 100) { $task_progress = 100; }

    if ($task_start && $task_due && $task_start > $task_due) {
        flash_alert("Task start date can't be after its due date", 'error');
        redirect();
    }

    // Resolve client from the task's project (or its ticket) for access checks/logging
    $sql = mysqli_query($mysqli, "SELECT * FROM tasks LEFT JOIN tickets ON ticket_id = task_ticket_id WHERE task_id = $task_id");
    $row = mysqli_fetch_assoc($sql);
    $task_project_id = intval($row['task_project_id']);
    if ($task_project_id) {
        $client_id = intval(getFieldById('projects', $task_project_id, 'project_client_id'));
    } else {
        $client_id = intval($row['ticket_client_id']);
    }
    if ($client_id) {
        enforceClientAccess($client_id);
    }

    $milestone_id_sql = $milestone_id ? $milestone_id : "NULL";
    $assigned_to_sql = $assigned_to ? $assigned_to : "NULL";
    $task_start_sql = $task_start ? "'$task_start'" : "NULL";
    $task_due_sql = $task_due ? "'$task_due'" : "NULL";

    mysqli_query($mysqli, "UPDATE tasks SET task_name = '$task_name', task_milestone_id = $milestone_id_sql, task_assigned_to = $assigned_to_sql, task_start = $task_start_sql, task_due = $task_due_sql, task_completion_estimate = $task_completion_estimate, task_progress = $task_progress WHERE task_id = $task_id");

    logAction("Task", "Edit", "$session_name edited task $task_name", $client_id, $task_id);

    flash_alert("Task <strong>$task_name</strong> edited");

    redirect();

}

if (isset($_POST['edit_ticket_task'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 2);

    $task_id = intval($_POST['task_id']);
    $task_name = sanitizeInput($_POST['name']);
    $task_order = intval($_POST['order']);
    $task_completion_estimate = intval($_POST['completion_estimate']);

    // Get Client ID
    $sql = mysqli_query($mysqli, "SELECT * FROM tasks LEFT JOIN tickets ON ticket_id = task_ticket_id WHERE task_id = $task_id");
    $row = mysqli_fetch_assoc($sql);
    $client_id = intval($row['ticket_client_id']);
    enforceClientAccess($client_id);

    mysqli_query($mysqli, "UPDATE tasks SET task_name = '$task_name', task_order = $task_order, task_completion_estimate = $task_completion_estimate WHERE task_id = $task_id");

    logAction("Task", "Edit", "$session_name edited task $task_name", $client_id, $task_id);

    flash_alert("Task <strong>$task_name</strong> edited");

    redirect();

}

if (isset($_POST['edit_ticket_template_task'])) {

    validateCSRFToken($_POST['csrf_token']);

    // MSP-DS-67: template tasks are admin-managed (created, deleted and normally edited in Admin > Ticket Templates), so a support-level technician may not edit them here
    enforceAdminPermission();

    $task_template_id = intval($_POST['task_template_id']);
    $task_name = sanitizeInput($_POST['name']);
    $task_order = intval($_POST['order']);
    $task_completion_estimate = intval($_POST['completion_estimate']);

    mysqli_query($mysqli, "UPDATE task_templates SET task_template_name = '$task_name', task_template_order = $task_order, task_template_completion_estimate = $task_completion_estimate WHERE task_template_id = $task_template_id");

    logAction("Task", "Edit", "$session_name edited task $task_name", 0, $task_template_id);

    flash_alert("Task <strong>$task_name</strong> edited");

    redirect();

}

if (isset($_GET['delete_task'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 3);

    $task_id = intval($_GET['delete_task']);

    // Get Client ID, task name from tasks and tickets using the task_id
    $sql = mysqli_query($mysqli, "SELECT * FROM tasks LEFT JOIN tickets ON ticket_id = task_ticket_id WHERE task_id = $task_id");
    $row = mysqli_fetch_assoc($sql);
    $client_id = intval($row['ticket_client_id']);
    enforceClientAccess($client_id);
    $task_name = sanitizeInput($row['task_name']);

    mysqli_query($mysqli, "DELETE FROM tasks WHERE task_id = $task_id");

    logAction("Task", "Delete", "$session_name deleted task $task_name", $client_id, $task_id);

    flash_alert("Task <strong>$task_name</strong> deleted", 'error');

    redirect();

}

if (isset($_GET['complete_task'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 2);

    $task_id = intval($_GET['complete_task']);

    // Task may be ticket-linked or project-only (no ticket)
    $sql = mysqli_query($mysqli, "SELECT * FROM tasks LEFT JOIN tickets ON ticket_id = task_ticket_id WHERE task_id = $task_id");
    $row = mysqli_fetch_assoc($sql);
    $task_name = sanitizeInput($row['task_name']);
    $task_completion_estimate = intval($row['task_completion_estimate']);
    $ticket_id = intval($row['task_ticket_id']);
    $task_project_id = intval($row['task_project_id']);

    // Resolve client: from the ticket when present, otherwise from the project
    if ($ticket_id) {
        $client_id = intval($row['ticket_client_id']);
    } else {
        $client_id = intval(getFieldById('projects', $task_project_id, 'project_client_id'));
    }
    if ($client_id) {
        enforceClientAccess($client_id);
    }

    if (taskApprovalBlocksCompletion($task_id)) {
        flash_alert("This task has an approval that is pending or declined - it cannot be completed yet.", 'error');
        redirect();
    }

    mysqli_query($mysqli, "UPDATE tasks SET task_completed_at = NOW(), task_completed_by = $session_user_id, task_progress = 100 WHERE task_id = $task_id");

    // Only log a time entry against a ticket for ticket-linked tasks.
    // Project-only tasks have no ticket, so we must NOT insert an orphan ticket_replies row.
    if ($ticket_id) {
        // Convert task completion estimate from minutes to TIME format
        $time_worked = gmdate("H:i:s", $task_completion_estimate * 60); // Convert minutes to HH:MM:SS

        // Add reply
        mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Completed Task - $task_name', ticket_reply_time_worked = '$time_worked', ticket_reply_type = 'System', ticket_reply_by = $session_user_id, ticket_reply_ticket_id = $ticket_id");

        $ticket_reply_id = mysqli_insert_id($mysqli);
    }

    logAction("Task", "Edit", "$session_name completed task $task_name", $client_id, $task_id);

    flash_alert("Task <strong>$task_name</strong> Completed");

    redirect();

}

if (isset($_GET['undo_complete_task'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 2);

    $task_id = intval($_GET['undo_complete_task']);

    // Task may be ticket-linked or project-only (no ticket)
    $sql = mysqli_query($mysqli, "SELECT * FROM tasks LEFT JOIN tickets ON ticket_id = task_ticket_id WHERE task_id = $task_id");
    $row = mysqli_fetch_assoc($sql);
    $task_name = sanitizeInput($row['task_name']);
    $ticket_id = intval($row['task_ticket_id']);
    $task_project_id = intval($row['task_project_id']);

    // Resolve client: from the ticket when present, otherwise from the project
    if ($ticket_id) {
        $client_id = intval($row['ticket_client_id']);
    } else {
        $client_id = intval(getFieldById('projects', $task_project_id, 'project_client_id'));
    }
    if ($client_id) {
        enforceClientAccess($client_id);
    }

    mysqli_query($mysqli, "UPDATE tasks SET task_completed_at = NULL, task_completed_by = NULL, task_progress = 0 WHERE task_id = $task_id");

    // Only log a time entry against a ticket for ticket-linked tasks (project-only tasks have no ticket)
    if ($ticket_id) {
        mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Undo Completed Task - $task_name', ticket_reply_time_worked = '00:01:00', ticket_reply_type = 'System', ticket_reply_by = $session_user_id, ticket_reply_ticket_id = $ticket_id");

        $ticket_reply_id = mysqli_insert_id($mysqli);
    }

    logAction("Task", "Edit", "$session_name marked task $task_name as incomplete", $client_id, $task_id);

    flash_alert("Task <strong>$task_name</strong> marked as incomplete", 'error');

    redirect();

}

if (isset($_POST['add_ticket_task_approver'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 2);

    $task_id = intval($_POST['task_id']);
    // MSP-DS-64: scope and type are whitelisted (they used to be stored as typed, and 'Any'/'xyz' skipped the self-approval rule)
    $scope = strtolower((string) ($_POST['approval_scope'] ?? ''));
    $type = strtolower((string) ($_POST['approval_type'] ?? ''));
    if (!in_array($scope, ['internal', 'client'], true) || !in_array($type, ['any', 'technical', 'billing', 'specific'], true)) {
        flash_alert("Invalid approval scope or type", 'error');
        redirect();
    }
    $approval_url_key = randomString(32);

    $required_user_id = "NULL";
    if ($type == 'specific') {
        $required_user_id = staffUserIdOrZero($mysqli, intval($_POST['approval_required_user_id']));   // round 4: active staff only
        if ($required_user_id <= 0 || $required_user_id === intval($session_user_id)) {
            flash_alert("Pick another technician as the specific approver", 'error');
            redirect();
        }
    }

    // Task/Ticket Info
    $tt_row = mysqli_fetch_assoc(mysqli_query($mysqli, "
        SELECT * FROM tasks
        LEFT JOIN tickets ON ticket_id = task_ticket_id
        LEFT JOIN ticket_statuses ON ticket_status = ticket_status_id
        WHERE task_id = $task_id LIMIT 1
        ")
    );
    $task_name = sanitizeInput($tt_row['task_name']);
    $ticket_id = intval($tt_row['task_ticket_id']);
    $ticket_prefix = sanitizeInput($tt_row['ticket_prefix']);
    $ticket_number = intval($tt_row['ticket_number']);
    $ticket_subject = sanitizeInput($tt_row['ticket_subject']);
    $ticket_status = sanitizeInput($tt_row['ticket_status_name']);
    $ticket_url_key = sanitizeInput($tt_row['ticket_url_key']);
    $ticket_contact_id = intval($tt_row['ticket_contact_id']);
    $client_id = intval($tt_row['ticket_client_id']);
    enforceClientAccess($client_id);

    mysqli_query($mysqli, "INSERT INTO task_approvals SET approval_scope = '$scope', approval_type = '$type', approval_required_user_id = $required_user_id, approval_status = 'pending', approval_created_by = $session_user_id, approval_url_key = '$approval_url_key', approval_task_id = $task_id");

    $approval_id = mysqli_insert_id($mysqli);

    // --Notifications--

    // Sanitize Config vars from get_settings.php
    $config_ticket_from_name = sanitizeInput($config_ticket_from_name);
    $config_ticket_from_email = sanitizeInput($config_ticket_from_email);
    $config_base_url = sanitizeInput($config_base_url);

    $ticket_from = resolveTicketFromIdentity($ticket_id);

    // Get Company Info
    $crow = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT company_name, company_phone, company_phone_country_code FROM companies WHERE company_id = 1"));
    $company_name = sanitizeInput($crow['company_name']);
    $company_phone = sanitizeInput(formatPhoneNumber($crow['company_phone'], $crow['company_phone_country_code']));

    // Email contents
    // Internal-scope approvals must be actioned via the authenticated agent
    // portal (login + module_support permission + specific-approver/no-self-approval
    // checks in the approve_ticket_task handler above) - unlike client-scope
    // approvals, they must never link to the unauthenticated guest approve flow,
    // which has no way to enforce those identity checks.
    $subject = "Ticket task approval required - [$ticket_prefix$ticket_number] - $ticket_subject";
    if ($scope == 'internal') {
        $action_html = "To approve this task, please <a href='https://$config_base_url/agent/ticket.php?ticket_id=$ticket_id'>log in and view the ticket</a>.";
    } else {
        $action_html = "To approve this task, please click <a href='https://$config_base_url/guest/guest_approve_ticket_task.php?task_approval_id=$approval_id&url_key=$approval_url_key'>here</a>.";
    }
    $body = "<i style='color: #808080'>##- Please type your reply above this line -##</i><br><br>Hello,<br><br>A ticket regarding $ticket_subject has a task requiring your approval:- <br>Task name: $task_name<br>Scope/Type: $scope - $type <br><br>$action_html<br>If you require further information, please reply to this e-mail.<br><br>Ticket: $ticket_prefix$ticket_number<br>Subject: $ticket_subject<br>Status: $ticket_status<br>Portal: <a href='https://$config_base_url/guest/guest_view_ticket.php?ticket_id=$ticket_id&url_key=$ticket_url_key'>View ticket</a><br><br>--<br>$company_name - Support<br>$config_ticket_from_email<br>$company_phone";

    if ($scope == 'internal' && $type == 'specific' && $session_user_id !== $required_user_id) {
        if (inapp_notification_allowed_for_user($required_user_id, 'Ticket')) {
            mysqli_query($mysqli, "INSERT INTO notifications SET notification_type = 'Ticket', notification = '$session_name needs your approval for ticket $ticket_prefix$ticket_number task $task_name', notification_action = 'ticket.php?ticket_id=$ticket_id', notification_client_id = 0, notification_user_id = $required_user_id");
        }

        if (!empty($config_smtp_host)) {
            $agent_contact = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_name, user_email FROM users WHERE user_id = $required_user_id AND user_archived_at IS NULL"));
            $name = sanitizeInput($agent_contact['user_name']);
            $email = sanitizeInput($agent_contact['user_email']);

            // Only add contact to email queue if email is valid
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $data[] = [
                    'from' => $ticket_from['email'],
                    'from_name' => $ticket_from['name'],
                    'recipient' => $email,
                    'recipient_name' => $name,
                    'subject' => $subject,
                    'ticket_id' => intval($ticket_id),   // per-ticket "Send email notifications" switch (enforced in addToMailQueue)
                    'body' => $body
                ];

                addToMailQueue($data);
            }

        }
    }

    if (!empty($config_smtp_host) && $scope == 'client' && $type == 'any') {

        $contact_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT contact_name, contact_email FROM contacts WHERE contact_id = $ticket_contact_id LIMIT 1"));
        $contact_name = sanitizeInput($contact_row['contact_name']);
        $contact_email = sanitizeInput($contact_row['contact_email']);

        $data = [];

        if (filter_var($contact_email, FILTER_VALIDATE_EMAIL)) {
            $data[] = [
                'from' => $ticket_from['email'],
                'from_name' => $ticket_from['name'],
                'recipient' => $contact_email,
                'recipient_name' => $contact_name,
                'subject' => $subject,
                'ticket_id' => intval($ticket_id),   // per-ticket "Send email notifications" switch (enforced in addToMailQueue)
                'body' => $body
            ];
            addToMailQueue($data);
        }

    }

    if (!empty($config_smtp_host) && $scope == 'client' && $type == 'technical') {

        $sql_technical_contacts = mysqli_query(
            $mysqli,
            "SELECT contact_name, contact_email FROM contacts
            WHERE contact_technical = 1
            AND contact_email != ''
            AND contact_client_id = $client_id"
        );

        $data = [];

        while ($technical_contact = mysqli_fetch_assoc($sql_technical_contacts)) {
            $technical_contact_name = sanitizeInput($technical_contact['contact_name']);
            $technical_contact_email = sanitizeInput($technical_contact['contact_email']);

            if (filter_var($technical_contact_email, FILTER_VALIDATE_EMAIL)) {
                $data[] = [
                    'from' => $ticket_from['email'],
                    'from_name' => $ticket_from['name'],
                    'recipient' => $technical_contact_email,
                    'recipient_name' => $technical_contact_name,
                    'subject' => $subject,
                    'ticket_id' => intval($ticket_id),   // per-ticket "Send email notifications" switch (enforced in addToMailQueue)
                    'body' => $body
                ];
            }

        }

        addToMailQueue($data);

    }

    if (!empty($config_smtp_host) && $scope == 'client' && $type == 'billing') {

        $sql_billing_contacts = mysqli_query(
            $mysqli,
            "SELECT contact_name, contact_email FROM contacts
            WHERE contact_billing = 1
            AND contact_email != ''
            AND contact_client_id = $client_id"
        );

        $data = [];

        while ($billing_contact = mysqli_fetch_assoc($sql_billing_contacts)) {
            $billing_contact_name = sanitizeInput($billing_contact['contact_name']);
            $billing_contact_email = sanitizeInput($billing_contact['contact_email']);

            if (filter_var($billing_contact_email, FILTER_VALIDATE_EMAIL)) {
                $data[] = [
                        'from' => $ticket_from['email'],
                        'from_name' => $ticket_from['name'],
                        'recipient' => $billing_contact_email,
                        'recipient_name' => $billing_contact_name,
                        'subject' => $subject,
                        'ticket_id' => intval($ticket_id),   // per-ticket "Send email notifications" switch (enforced in addToMailQueue)
                        'body' => $body
                ];
            }

        }

        addToMailQueue($data);

    }

    // Logging
    logAction("Task", "Edit", "$session_name added task approver for $task_name", $client_id, $task_id);

    flash_alert("Added approver");
    redirect();
}

if (isset($_GET['approve_ticket_task'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 2);

    $task_id = intval($_GET['approve_ticket_task']);
    $approval_id = intval($_GET['approval_id']);

    $approval_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM task_approvals LEFT JOIN tasks on task_id = approval_task_id WHERE approval_id = $approval_id AND approval_task_id = $task_id AND approval_scope = 'internal'"));

    if (!$approval_row) {
        flash_alert("Cannot find/approve that task", 'error');
        redirect();
        exit;
    }

    $task_name = nullable_htmlentities($approval_row['task_name']);
    $scope = nullable_htmlentities($approval_row['approval_scope']);
    $type = nullable_htmlentities($approval_row['approval_type']);
    $required_user = intval($approval_row['approval_required_user_id']);
    $created_by = intval($approval_row['approval_created_by']);
    $ticket_id = intval($approval_row['task_ticket_id']);

    // MSP-DS-64: the approver needs access to the task's client (ticket, else project)
    if ($ticket_id) {
        $approval_client_id = intval(getFieldById('tickets', $ticket_id, 'ticket_client_id'));
    } else {
        $approval_client_id = intval(getFieldById('projects', intval($approval_row['task_project_id']), 'project_client_id'));
    }
    if ($approval_client_id) {
        enforceClientAccess($approval_client_id);
    }

    // Only a pending request can be approved (a declined one is not flipped back)
    if ($approval_row['approval_status'] !== 'pending') {
        flash_alert("That approval request is no longer pending", 'error');
        redirect();
        exit;
    }

    // Validate approver (deny)
    if ($required_user > 0 && $required_user !== $session_user_id) {
        flash_alert("You cannot approve that task", 'error');
        redirect();
        exit;
    }
    // Nobody approves the request they created, whatever its type
    if ($created_by == $session_user_id) {
        flash_alert("You cannot approve your own task", 'error');
        redirect();
        exit;
    }

    // Approve (the status condition makes a concurrent double click or a stale request a no-op)
    mysqli_query($mysqli, "UPDATE task_approvals SET approval_status = 'approved', approval_approved_by = $session_user_id WHERE approval_id = $approval_id AND approval_task_id = $task_id AND approval_scope = 'internal' AND approval_status = 'pending'");
    if (mysqli_affected_rows($mysqli) !== 1) {
        flash_alert("That approval request is no longer pending", 'error');
        redirect();
        exit;
    }

    // Notify
    if (inapp_notification_allowed_for_user($created_by, 'Ticket')) {
        // $task_name is HTML-escaped only; SQL-escape it too ($session_name is already escaped by load_user_session.php).
        $task_name_sql = mysqli_real_escape_string($mysqli, $task_name);
        mysqli_query($mysqli, "INSERT INTO notifications SET notification_type = 'Ticket', notification = '$session_name approved ticket task $task_name_sql', notification_action = 'ticket.php?ticket_id=$ticket_id', notification_client_id = 0, notification_user_id = $created_by");
    }
    // TODO: Email agent

    // Logging
    logAction("Task", "Edit", "$session_name approved task $task_name (approval $approval_id)", 0, $task_id);

    flash_alert("Approved");
    redirect();

}

if (isset($_GET['delete_ticket_task_approver'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 3);

    $approval_id = intval($_GET['delete_ticket_task_approver']);

    // MSP-DS-64: client access to the approval's task (ticket, else project) before anything is deleted
    $del_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT task_ticket_id, task_project_id FROM task_approvals LEFT JOIN tasks ON task_id = approval_task_id WHERE approval_id = $approval_id"));
    if (!$del_row) {
        flash_alert("Approval request not found", 'error');
        redirect();
    }
    if (intval($del_row['task_ticket_id'])) {
        $del_client_id = intval(getFieldById('tickets', intval($del_row['task_ticket_id']), 'ticket_client_id'));
    } else {
        $del_client_id = intval(getFieldById('projects', intval($del_row['task_project_id']), 'project_client_id'));
    }
    if ($del_client_id) {
        enforceClientAccess($del_client_id);
    }

    mysqli_query($mysqli, "DELETE FROM task_approvals WHERE approval_id = $approval_id");

    logAction("Task", "Delete", "$session_name deleted task approval request ($approval_id)", 0, 0);

    flash_alert("Approval request deleted", 'error');

    redirect();

}

if (isset($_GET['complete_all_tasks'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 2);

    $ticket_id = intval($_GET['complete_all_tasks']);

    // Get Client ID
    $client_id = intval(getFieldById('tickets', $ticket_id, 'ticket_client_id'));
    enforceClientAccess($client_id);

    mysqli_query($mysqli, "UPDATE tasks SET task_completed_at = NOW(), task_completed_by = $session_user_id WHERE task_ticket_id = $ticket_id AND task_completed_at IS NULL AND NOT EXISTS (SELECT 1 FROM task_approvals WHERE approval_task_id = tasks.task_id AND approval_status IN ('pending','declined'))");

    // Add reply
    mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Marked all tasks complete', ticket_reply_type = 'System', ticket_reply_by = $session_user_id, ticket_reply_ticket_id = $ticket_id");

    $ticket_reply_id = mysqli_insert_id($mysqli);

    logAction("Ticket", "Edit", "$session_name marked all tasks complete for ticket", $client_id, $ticket_id);

    flash_alert("Marked all tasks Complete");

    redirect();

}

if (isset($_GET['undo_complete_all_tasks'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 2);

    $ticket_id = intval($_GET['undo_complete_all_tasks']);

    // Get Client ID
    $client_id = intval(getFieldById('tickets', $ticket_id, 'ticket_client_id'));
    enforceClientAccess($client_id);

    mysqli_query($mysqli, "UPDATE tasks SET task_completed_at = NULL, task_completed_by = NULL WHERE task_ticket_id = $ticket_id AND task_completed_at IS NOT NULL");

    // Add reply
    mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Marked all tasks incomplete', ticket_reply_type = 'System', ticket_reply_by = $session_user_id, ticket_reply_ticket_id = $ticket_id");

    $ticket_reply_id = mysqli_insert_id($mysqli);

    logAction("Ticket", "Edit", "$session_name marked all tasks as incomplete for ticket", $client_id, $ticket_id);

    flash_alert("Marked all tasks Incomplete", 'error');

    redirect();

}
