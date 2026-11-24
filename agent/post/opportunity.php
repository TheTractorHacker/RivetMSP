<?php

/*
 * ITFlow - GET/POST request handler for CRM Sales Opportunities
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['add_opportunity'])) {

    validateCSRFToken($_POST['csrf_token']);
    enforceUserPermission('module_sales', 2);

    $opportunity_name = sanitizeInput($_POST['name']);
    $client_id = intval($_POST['client_id'] ?? 0);
    $contact_id = intval($_POST['contact_id'] ?? 0);
    $stage = sanitizeInput($_POST['stage'] ?? 'Qualification');
    $amount = floatval($_POST['amount'] ?? 0);
    $probability = intval($_POST['probability'] ?? 0);
    $close_date = sanitizeInput($_POST['close_date'] ?? '');
    $owner = staffUserIdOrZero($mysqli, intval($_POST['owner'] ?? 0));
    $notes = sanitizeInput($_POST['notes'] ?? '');

    // Only enforce client access when the opportunity is tied to a client
    if ($client_id) {
        enforceClientAccess();
    }

    // MSP-TENANT-3: the contact must belong to the opportunity's client (a restricted tech could otherwise link another client's contact, and with no
    // client at all no access check ran). With no client the opportunity carries no contact.
    require_once dirname(__DIR__, 2) . '/includes/same_client.php';
    if ($contact_id > 0) {
        if ($client_id > 0) {
            if (!childBelongsToClient($mysqli, 'contact', $contact_id, $client_id)) {
                flash_alert("That contact does not belong to the opportunity's client.", 'error');
                redirect();
                exit;
            }
        } else {
            flash_alert("Pick a client before choosing a contact. Nothing was saved.", 'error');
            redirect();
            exit;
        }
    }

    // Validate stage against the known set; fall back to Qualification
    $stages = getOpportunityStages();
    if (!isset($stages[$stage])) {
        $stage = 'Qualification';
    }
    $status = opportunityStatusForStage($stage);

    // Clamp probability to 0-100
    if ($probability < 0) { $probability = 0; }
    if ($probability > 100) { $probability = 100; }

    $client_id_sql = $client_id ? $client_id : "NULL";
    $contact_id_sql = $contact_id ? $contact_id : "NULL";
    $owner_sql = $owner ? $owner : "NULL";
    $close_date_sql = !empty($close_date) ? "'$close_date'" : "NULL";

    mysqli_query(
        $mysqli,
        "INSERT INTO opportunities SET
            opportunity_name = '$opportunity_name',
            opportunity_client_id = $client_id_sql,
            opportunity_contact_id = $contact_id_sql,
            opportunity_stage = '$stage',
            opportunity_amount = $amount,
            opportunity_probability = $probability,
            opportunity_close_date = $close_date_sql,
            opportunity_status = '$status',
            opportunity_owner = $owner_sql,
            opportunity_notes = '$notes'"
    );

    $opportunity_id = mysqli_insert_id($mysqli);

    logAction("Opportunity", "Create", "$session_name created opportunity $opportunity_name", $client_id, $opportunity_id);

    flash_alert("Opportunity <strong>$opportunity_name</strong> created");

    redirect();
}

if (isset($_POST['edit_opportunity'])) {

    validateCSRFToken($_POST['csrf_token']);
    enforceUserPermission('module_sales', 2);

    $opportunity_id = intval($_POST['opportunity_id']);

    // Confirm access to the opportunity's current client before allowing any
    // edit - checking only the newly-submitted client_id (below) can be
    // bypassed by submitting client_id=0/omitting it.
    $existing_opportunity_client_id = intval(getFieldById('opportunities', $opportunity_id, 'opportunity_client_id'));
    if ($existing_opportunity_client_id) {
        enforceClientAccess($existing_opportunity_client_id);
    }

    $opportunity_name = sanitizeInput($_POST['name']);
    $client_id = intval($_POST['client_id'] ?? 0);
    $contact_id = intval($_POST['contact_id'] ?? 0);
    $stage = sanitizeInput($_POST['stage'] ?? 'Qualification');
    $amount = floatval($_POST['amount'] ?? 0);
    $probability = intval($_POST['probability'] ?? 0);
    $close_date = sanitizeInput($_POST['close_date'] ?? '');
    $owner = staffUserIdOrZero($mysqli, intval($_POST['owner'] ?? 0));
    $notes = sanitizeInput($_POST['notes'] ?? '');

    if ($client_id) {
        enforceClientAccess();
    }

    // MSP-TENANT-3: the contact must belong to the opportunity's client (a restricted tech could otherwise link another client's contact, and with no
    // client at all no access check ran). With no client the opportunity carries no contact.
    require_once dirname(__DIR__, 2) . '/includes/same_client.php';
    if ($contact_id > 0) {
        if ($client_id > 0) {
            if (!childBelongsToClient($mysqli, 'contact', $contact_id, $client_id)) {
                flash_alert("That contact does not belong to the opportunity's client.", 'error');
                redirect();
                exit;
            }
        } elseif ($contact_id === intval(getFieldById('opportunities', $opportunity_id, 'opportunity_contact_id'))) {
            // Older data: a contact but no client. The pop-up keeps that contact selected, so refusing it would make the opportunity impossible to save
            // (even a rename). Drop the orphan contact, save everything else, and say so.
            $contact_id = 0;
            $contact_cleared = true;   // RT1121-R4: said in the final flash (flash_alert keeps one message, so a second call here was overwritten)
        } else {
            flash_alert("Pick a client before choosing a contact. Nothing was saved.", 'error');
            redirect();
            exit;
        }
    }

    $stages = getOpportunityStages();
    if (!isset($stages[$stage])) {
        $stage = 'Qualification';
    }
    $status = opportunityStatusForStage($stage);

    if ($probability < 0) { $probability = 0; }
    if ($probability > 100) { $probability = 100; }

    $client_id_sql = $client_id ? $client_id : "NULL";
    $contact_id_sql = $contact_id ? $contact_id : "NULL";
    $owner_sql = $owner ? $owner : "NULL";
    $close_date_sql = !empty($close_date) ? "'$close_date'" : "NULL";

    mysqli_query(
        $mysqli,
        "UPDATE opportunities SET
            opportunity_name = '$opportunity_name',
            opportunity_client_id = $client_id_sql,
            opportunity_contact_id = $contact_id_sql,
            opportunity_stage = '$stage',
            opportunity_amount = $amount,
            opportunity_probability = $probability,
            opportunity_close_date = $close_date_sql,
            opportunity_status = '$status',
            opportunity_owner = $owner_sql,
            opportunity_notes = '$notes',
            opportunity_updated_at = NOW()
        WHERE opportunity_id = $opportunity_id"
    );

    logAction("Opportunity", "Edit", "$session_name edited opportunity $opportunity_name", $client_id, $opportunity_id);

    if (!empty($contact_cleared)) {
        flash_alert("Opportunity <strong>$opportunity_name</strong> updated. It has no client, so its contact was cleared. Pick a client to attach a contact.", 'warning');
    } else {
        flash_alert("Opportunity <strong>$opportunity_name</strong> updated");
    }

    redirect();
}

if (isset($_GET['delete_opportunity'])) {

    validateCSRFToken($_GET['csrf_token']);
    enforceUserPermission('module_sales', 3);

    $opportunity_id = intval($_GET['delete_opportunity']);

    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT opportunity_name, opportunity_client_id FROM opportunities WHERE opportunity_id = $opportunity_id"));
    $opportunity_name = sanitizeInput($row['opportunity_name'] ?? '');
    $client_id = intval($row['opportunity_client_id'] ?? 0);

    if ($client_id) {
        enforceClientAccess($client_id);
    }

    mysqli_query($mysqli, "DELETE FROM opportunities WHERE opportunity_id = $opportunity_id");

    logAction("Opportunity", "Delete", "$session_name deleted opportunity $opportunity_name", $client_id, $opportunity_id);

    flash_alert("Opportunity <strong>$opportunity_name</strong> deleted");

    redirect();
}
