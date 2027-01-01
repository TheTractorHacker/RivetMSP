<?php

/*
 * ITFlow - GET/POST request handler for account(s) (accounting related)
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['add_account'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $name = sanitizeInput($_POST['name']);
    $opening_balance = floatval($_POST['opening_balance']);
    $currency_code = sanitizeInput($_POST['currency_code']);
    $notes = sanitizeInput($_POST['notes']);

    mysqli_query($mysqli,"INSERT INTO accounts SET account_name = '$name', opening_balance = $opening_balance, account_currency_code = '$currency_code', account_notes = '$notes'");

    logAction("Account", "Create", "$session_name created account $name");

    flash_alert("Account <strong>$name</strong> created");

    redirect();

}

if (isset($_POST['edit_account'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $account_id = intval($_POST['account_id']);
    $name = sanitizeInput($_POST['name']);
    $notes = sanitizeInput($_POST['notes']);

    mysqli_query($mysqli,"UPDATE accounts SET account_name = '$name', account_notes = '$notes' WHERE account_id = $account_id");

    logAction("Account", "Edit", "$session_name edited account $name");

    flash_alert("Account <strong>$name</strong> edited");

    redirect();

}

if (isset($_GET['archive_account'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $account_id = intval($_GET['archive_account']);

    $account_name = sanitizeInput(getFieldById('accounts', $account_id, 'account_name'));

    // an account an online payment provider deposits into cannot be archived (the list hides the action; a posted link must be refused too)
    if (mysqli_num_rows(mysqli_query($mysqli, "SELECT 1 FROM payment_providers WHERE payment_provider_account = $account_id LIMIT 1")) > 0) {
        flash_alert("This account is used by an online payment provider and cannot be archived", 'error');
        redirect();
    }

    // the list offers Archive only at a zero balance; a posted link must be refused too (same sum as agent/accounts.php)
    $balance_row = mysqli_fetch_row(mysqli_query($mysqli, "SELECT opening_balance
        + (SELECT IFNULL(SUM(payment_amount), 0) FROM payments WHERE payment_account_id = $account_id)
        + (SELECT IFNULL(SUM(revenue_amount), 0) FROM revenues WHERE revenue_account_id = $account_id)
        - (SELECT IFNULL(SUM(expense_amount), 0) FROM expenses WHERE expense_account_id = $account_id)
        FROM accounts WHERE account_id = $account_id"));
    if (round(floatval($balance_row[0] ?? 0), 2) != 0) {
        flash_alert("This account still has a balance and cannot be archived", 'error');
        redirect();
    }

    mysqli_query($mysqli,"UPDATE accounts SET account_archived_at = NOW() WHERE account_id = $account_id");

    logAction("Account", "Archive", "$session_name archived account $account_name");

    flash_alert("Account <strong>$account_name</strong> archived", 'error');

    redirect();

}

// Not used anywhere?
if (isset($_GET['delete_account'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_financial', 3);

    $account_id = intval($_GET['delete_account']);

    $account_name = sanitizeInput(getFieldById('accounts', $account_id, 'account_name'));

    // an account an online payment provider deposits into cannot be deleted (the list hides the action; a posted link must be refused too)
    if (mysqli_num_rows(mysqli_query($mysqli, "SELECT 1 FROM payment_providers WHERE payment_provider_account = $account_id LIMIT 1")) > 0) {
        flash_alert("This account is used by an online payment provider and cannot be deleted", 'error');
        redirect();
    }

    mysqli_query($mysqli,"DELETE FROM accounts WHERE account_id = $account_id");

    logAction("Account", "Delete", "$session_name deleted account $account_name");

    flash_alert("Account <strong>$account_name</strong> deleted", 'error');

    redirect();

}
