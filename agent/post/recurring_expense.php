<?php

/*
 * ITFlow - GET/POST request handler for recurring expenses
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['create_recurring_expense'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $frequency = intval($_POST['frequency']);
    // MSP-DS-92: only monthly (1) and yearly (2) exist; anything else would be re-booked on every cron run
    if (!in_array($frequency, [1, 2], true)) {
        flash_alert('Choose a valid frequency (monthly or yearly)', 'error');
        redirect();
    }
    $day = intval($_POST['day']);
    $month = intval($_POST['month']);
    // MSP-MONEY-8: a finite number greater than zero (a recurring entry is never a refund)
    $amount = parsePositiveMoney(str_replace(',', '', trim((string) ($_POST['amount'] ?? ''))));
    if ($amount === null) {
        flash_alert("Expense amount must be a number greater than zero", 'error');
        redirect();
    }
    $account = intval($_POST['account']);
    $vendor = intval($_POST['vendor']);
    $client_id = intval($_POST['client_id']);
    $category = intval($_POST['category']);
    $description = sanitizeInput($_POST['description']);
    $reference = sanitizeInput($_POST['reference']);

    if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

    $year = date('Y');
    if (strtotime("$year-$month-$day") < time()) {
        $year++;
    }
    $start_date = "$year-$month-$day";

    // Company currency / document prefixes are admin-entered settings loaded raw from the database: escape before use in SQL.
    $company_currency_sql = mysqli_real_escape_string($mysqli, (string) $session_company_currency);
    mysqli_query($mysqli,"INSERT INTO recurring_expenses SET recurring_expense_frequency = $frequency, recurring_expense_day = $day, recurring_expense_month = $month, recurring_expense_next_date = '$start_date', recurring_expense_description = '$description', recurring_expense_reference = '$reference', recurring_expense_amount = $amount, recurring_expense_currency_code = '$company_currency_sql', recurring_expense_vendor_id = $vendor, recurring_expense_client_id = $client_id, recurring_expense_category_id = $category, recurring_expense_account_id = $account");

    $recurring_expense_id = mysqli_insert_id($mysqli);

    logAction("Recurring Expense", "Create", "$session_name created recurring expense $description", $client_id, $recurring_expense_id);

    flash_alert("Recurring Expense created");

    redirect();

}

if (isset($_POST['edit_recurring_expense'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $recurring_expense_id = intval($_POST['recurring_expense_id']);

    // Confirm access to the recurring expense's current client before allowing any edit
    $current_re_client_id = intval(getFieldById('recurring_expenses', $recurring_expense_id, 'recurring_expense_client_id'));
    if ($current_re_client_id) { enforceClientAccess($current_re_client_id); } // MSP-DS-55

    $frequency = intval($_POST['frequency']);
    // MSP-DS-92: only monthly (1) and yearly (2) exist; anything else would be re-booked on every cron run
    if (!in_array($frequency, [1, 2], true)) {
        flash_alert('Choose a valid frequency (monthly or yearly)', 'error');
        redirect();
    }
    $day = intval($_POST['day']);
    $month = intval($_POST['month']);
    // MSP-MONEY-8: a finite number greater than zero (a recurring entry is never a refund)
    $amount = parsePositiveMoney(str_replace(',', '', trim((string) ($_POST['amount'] ?? ''))));
    if ($amount === null) {
        flash_alert("Expense amount must be a number greater than zero", 'error');
        redirect();
    }
    $account = intval($_POST['account']);
    $vendor = intval($_POST['vendor']);
    $client_id = intval($_POST['client_id'] ?? 0);
    $category = intval($_POST['category']);
    $description = sanitizeInput($_POST['description']);
    $reference = sanitizeInput($_POST['reference']);

    // The form may also reassign the rule to a different client - confirm access
    // to that destination client too.
    if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

    $year = date('Y');
    if (strtotime("$year-$month-$day") < time()) {
        $year++;
    }
    $start_date = "$year-$month-$day";

    // Company currency / document prefixes are admin-entered settings loaded raw from the database: escape before use in SQL.
    $company_currency_sql = mysqli_real_escape_string($mysqli, (string) $session_company_currency);
    mysqli_query($mysqli,"UPDATE recurring_expenses SET recurring_expense_frequency = $frequency, recurring_expense_day = $day, recurring_expense_month = $month, recurring_expense_next_date = '$start_date', recurring_expense_description = '$description', recurring_expense_reference = '$reference', recurring_expense_amount = $amount, recurring_expense_currency_code = '$company_currency_sql', recurring_expense_vendor_id = $vendor, recurring_expense_client_id = $client_id, recurring_expense_category_id = $category, recurring_expense_account_id = $account WHERE recurring_expense_id = $recurring_expense_id");

    logAction("Recurring Expense", "Edit", "$session_name edited recurring expense $description", $client_id, $recurring_expense_id);

    flash_alert("Recurring Expense edited");

    redirect();

}

if (isset($_GET['delete_recurring_expense'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $recurring_expense_id = intval($_GET['delete_recurring_expense']);

    // Get Recurring Expense Details for Logging
    $sql = mysqli_query($mysqli,"SELECT recurring_expense_description, recurring_expense_client_id FROM recurring_expenses WHERE recurring_expense_id = $recurring_expense_id");
    $row = mysqli_fetch_assoc($sql);
    $recurring_expense_description = sanitizeInput($row['recurring_expense_description']);
    $client_id = intval($row['recurring_expense_client_id']);

    if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

    mysqli_query($mysqli,"DELETE FROM recurring_expenses WHERE recurring_expense_id = $recurring_expense_id");

    logAction("Recurring Expense", "Delete", "$session_name deleted recurring expense $recurring_expense_description", $client_id);

    flash_alert("Recurring Expense deleted", 'error');

    redirect();

}
