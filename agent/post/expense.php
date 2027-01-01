<?php

/*
 * ITFlow - GET/POST request handler for expenses
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['add_expense'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    require_once 'expense_model.php';

    // R2 MONEY-8: a refund names the expense it refunds; its account, vendor, category and client are copied from that expense (not trusted from the form),
    // and it cannot exceed what is left of the original. R3 M3: the original is locked while the cap is checked and the refund inserted (one transaction),
    // so two refunds of the same expense cannot both pass the cap.
    $refund_marker = '';
    $refund_tx = false;
    $refund_currency = '';
    if ($expense_is_refund) {
        beginMoneyTransaction($mysqli);
        $refund_tx = true;
        $refund_binding = expenseRefundBinding($mysqli, intval($_POST['refund_of'] ?? 0), $expense_amount_value, 0, true);
        if (isset($refund_binding['error'])) {
            mysqli_rollback($mysqli);
            flash_alert($refund_binding['error'], 'error');   // generic for unknown and out-of-scope ids alike
            redirect();
        }
        $refund_orig = $refund_binding['original'];
        $account = intval($refund_orig['expense_account_id']);
        $vendor = intval($refund_orig['expense_vendor_id']);
        $category = intval($refund_orig['expense_category_id']);
        $client_id = intval($refund_orig['expense_client_id']);
        $refund_marker = $refund_binding['marker'];
        $refund_currency = (string) ($refund_orig['expense_currency_code'] ?? '');   // R4: a refund is booked in the currency of the expense it refunds (the cap compares like with like)
        $description = trim($description . ' ' . $refund_marker);   // the description is TEXT: no cap (R3: it used to be cut to ~376 bytes)
    }

    if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

    // Company currency / document prefixes are admin-entered settings loaded raw from the database: escape before use in SQL.
    $company_currency_sql = mysqli_real_escape_string($mysqli, $refund_currency !== '' ? $refund_currency : (string) $session_company_currency);
    mysqli_query($mysqli,"INSERT INTO expenses SET expense_date = '$date', expense_amount = $amount, expense_currency_code = '$company_currency_sql', expense_account_id = $account, expense_vendor_id = $vendor, expense_client_id = $client_id, expense_category_id = $category, expense_description = '$description', expense_reference = '$reference'");

    $expense_id = mysqli_insert_id($mysqli);
    if ($refund_tx) {
        mysqli_commit($mysqli);
    }

    // Check for and process attachment
    $extended_alert_description = '';

    if (isset($_FILES['file']['tmp_name'])) {

        if ($new_file_name = checkImageUpload($_FILES['file'], array('jpg', 'jpeg', 'gif', 'png', 'webp', 'pdf'))) {

            $file_tmp_path = $_FILES['file']['tmp_name'];

            // directory in which the uploaded file will be moved
            $upload_file_dir = "../uploads/expenses/";
            $dest_path = $upload_file_dir . $new_file_name;
            move_uploaded_file($file_tmp_path, $dest_path);

            mysqli_query($mysqli,"UPDATE expenses SET expense_receipt = '$new_file_name' WHERE expense_id = $expense_id");
            $extended_alert_description = '. File successfully uploaded.';
        }
    }

    logAction("Expense", "Create", "$session_name created expense $description", $client_id, $expense_id);

    flash_alert("Expense added" . $extended_alert_description);

    redirect();

}

if (isset($_POST['edit_expense'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $expense_id = intval($_POST['expense_id']);

    // Confirm access to the expense's current client before allowing any edit
    $client_id = intval(getFieldById('expenses', $expense_id, 'expense_client_id'));
    if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

    // R3 M3: a row that is stored as a refund (negative) STAYS a bound refund whatever the form says (the flag is forced before the model reads the amount):
    // it can no longer be edited into a normal expense, which freed its share of the original's cap.
    $stored_row_pre = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT expense_amount FROM expenses WHERE expense_id = ' . $expense_id));
    if ($stored_row_pre && moneyToCents($stored_row_pre['expense_amount']) < 0) {
        $_POST['is_refund'] = '1';
    }

    require_once 'expense_model.php';

    // The form may also reassign the expense to a different client - confirm
    // access to that destination client too.
    if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

    // R2 MONEY-8: the refund flag is only valid on a row that already IS a refund (editing cannot turn a normal expense into a negative one).
    $stored_expense_amount = floatval(getFieldById('expenses', $expense_id, 'expense_amount'));
    if ($expense_is_refund && $stored_expense_amount >= 0) {
        flash_alert("An expense can only be saved as a refund when it already is one; use the Refund action on the expense", 'error');
        redirect();
    }

    // R3 M3: everything below runs under the row locks of ONE transaction: this row first, then (for a refund) the original it refunds, so refunds of the same
    // expense and an edit of the original are serialised (no two refunds both passing the cap; the original cannot be lowered below its booked refunds).
    // R5: ONE lock order everywhere: the original first, then the refund (an edit of the original locks it and then cascades to its refunds). The marker is read without
    // a lock to find the original, and re-checked once the row is locked.
    $pre_lock = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT expense_amount, expense_description FROM expenses WHERE expense_id = ' . $expense_id));
    $pre_refund_of = ($pre_lock && moneyToCents($pre_lock['expense_amount']) < 0) ? expenseRefundMarkerId((string) $pre_lock['expense_description']) : 0;
    beginMoneyTransaction($mysqli);
    if ($pre_refund_of > 0) {
        mysqli_query($mysqli, 'SELECT expense_id FROM expenses WHERE expense_id = ' . $pre_refund_of . ' FOR UPDATE');
    }
    $lock_res = mysqli_query($mysqli, 'SELECT expense_amount, expense_description, expense_account_id, expense_vendor_id, expense_category_id, expense_client_id FROM expenses WHERE expense_id = ' . $expense_id . ' FOR UPDATE');
    $stored_row = $lock_res ? mysqli_fetch_assoc($lock_res) : null;
    if (!$stored_row) {
        mysqli_rollback($mysqli);
        flash_alert("Expense not found", 'error');
        redirect();
    }
    if ((moneyToCents($stored_row['expense_amount']) < 0 ? expenseRefundMarkerId((string) $stored_row['expense_description']) : 0) !== $pre_refund_of) {
        mysqli_rollback($mysqli);
        flash_alert("The expense was changed by someone else while you were editing it; please open it again", 'error');
        redirect();
    }
    if (moneyToCents($stored_row['expense_amount']) < 0) {
        // A stored refund: bound to the expense its (server-written) marker names; account, vendor, category and client stay what they were (copied from the original).
        $refund_of = expenseRefundMarkerId((string) $stored_row['expense_description']);
        $refund_binding = $refund_of > 0 ? expenseRefundBinding($mysqli, $refund_of, $expense_amount_value, $expense_id, true) : ['error' => 'Expense not found'];
        if (isset($refund_binding['original'])) {
            $refund_marker = $refund_binding['marker'];
        } elseif ($refund_of > 0 && !in_array($refund_binding['error'] ?? '', ['Expense not found', 'Only a normal (positive) expense can be refunded'], true)) {   // R5: a refund booked before R4 against a transfer row is edited like an unbound legacy one (lowered or kept, marker kept)
            mysqli_rollback($mysqli);
            flash_alert($refund_binding['error'], 'error');
            redirect();
        } else {
            // Legacy refund (no marker) or one whose original is gone or out of the user's scope: it can only be lowered or kept, never raised.
            $refund_marker = $refund_of > 0 ? '[refund of expense #' . $refund_of . ']' : '';
            if (moneyToCents($expense_amount_value) > moneyToCents(-floatval($stored_row['expense_amount']))) {
                mysqli_rollback($mysqli);
                flash_alert("A refund that is not bound to an expense can only be lowered, not raised", 'error');
                redirect();
            }
        }
        $account = intval($stored_row['expense_account_id']);
        $vendor = intval($stored_row['expense_vendor_id']);
        $category = intval($stored_row['expense_category_id']);
        $client_id = intval($stored_row['expense_client_id']);
        $description = trim($description . ($refund_marker !== '' ? ' ' . $refund_marker : ''));
    } else {
        // A normal expense: it cannot be lowered below what has been refunded against it.
        $booked = expenseRefundedSoFar($mysqli, $expense_id);
        if ($booked > 0 && moneyToCents($amount) < moneyToCents($booked)) {
            mysqli_rollback($mysqli);
            flash_alert("The amount cannot be lower than the refunds already booked against this expense (" . number_format($booked, 2, '.', '') . ")", 'error');
            redirect();
        }
    }

    mysqli_query($mysqli,"UPDATE expenses SET expense_date = '$date', expense_amount = $amount, expense_account_id = $account, expense_vendor_id = $vendor, expense_client_id = $client_id, expense_category_id = $category, expense_description = '$description', expense_reference = '$reference' WHERE expense_id = $expense_id");
    if (!empty($booked)) {
        // R4: the refunds booked against this expense keep its account, vendor, category and client
        expenseCascadeToRefunds($mysqli, $expense_id, ['expense_account_id' => $account, 'expense_vendor_id' => $vendor, 'expense_category_id' => $category, 'expense_client_id' => $client_id]);
    }
    mysqli_commit($mysqli);

    // R4: the receipt file is replaced only AFTER the row is saved and committed: a refused save (bad date, lock timeout, deadlock) rolls back and must not have
    // deleted the old file or left a new one nobody points at. The old file goes last, once the row names the new one.
    $extended_alert_description = '';
    if (isset($_FILES['file']['tmp_name'])) {
        if ($new_file_name = checkImageUpload($_FILES['file'], array('jpg', 'jpeg', 'gif', 'png', 'webp', 'pdf'))) {

            $existing_file_name = sanitizeInput(getFieldById('expenses', $expense_id, 'expense_receipt'));
            $file_tmp_path = $_FILES['file']['tmp_name'];

            // directory in which the uploaded file will be moved
            $upload_file_dir = "../uploads/expenses/";
            $dest_path = $upload_file_dir . $new_file_name;
            if (move_uploaded_file($file_tmp_path, $dest_path)) {
                mysqli_query($mysqli,"UPDATE expenses SET expense_receipt = '$new_file_name' WHERE expense_id = $expense_id");
                if ($existing_file_name !== '' && $existing_file_name !== $new_file_name && is_file("../uploads/expenses/$existing_file_name")) {
                    unlink("../uploads/expenses/$existing_file_name");
                }
                $extended_alert_description = '. File successfully uploaded.';
            }
        }
    }

    logAction("Expense", "Edit", "$session_name edited expense $description", $client_id, $expense_id);

    flash_alert("Expense modified" . $extended_alert_description);

    redirect();

}

if (isset($_GET['delete_expense'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_financial', 3);

    $expense_id = intval($_GET['delete_expense']);

    // R4: the row is locked while the booked refunds are looked at (a refund being added locks the original too), and an expense that has refunds booked against
    // it is not deleted: that would leave the refunds as a net negative expense. Delete the refunds first.
    beginMoneyTransaction($mysqli);
    $sql = mysqli_query($mysqli,"SELECT * FROM expenses WHERE expense_id = $expense_id FOR UPDATE");
    $row = mysqli_fetch_assoc($sql);
    if (!$row) {
        mysqli_rollback($mysqli);
        flash_alert("Expense not found", 'error');
        redirect();
    }
    $expense_receipt = sanitizeInput($row['expense_receipt']);
    $expense_description = sanitizeInput($row['expense_description']);
    $client_id = intval($row['expense_client_id']);

    if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

    if (moneyToCents($row['expense_amount']) > 0 && ($booked_refunds = expenseRefundedSoFar($mysqli, $expense_id)) > 0) {
        mysqli_rollback($mysqli);
        flash_alert("This expense has refunds booked against it (" . number_format($booked_refunds, 2, '.', '') . "); delete the refunds first", 'error');
        redirect();
    }

    mysqli_query($mysqli,"DELETE FROM expenses WHERE expense_id = $expense_id");
    mysqli_commit($mysqli);
    if ($expense_receipt !== '' && is_file("../uploads/expenses/$expense_receipt")) {
        unlink("../uploads/expenses/$expense_receipt");
    }

    logAction("Expense", "Delete", "$session_name deleted expense $expense_description", $client_id);

    flash_alert("Expense deleted", 'error');

    redirect();

}

if (isset($_POST['bulk_edit_expense_category'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $category_id = intval($_POST['bulk_category_id'] ?? 0);
    bulkCategory($category_id, 'Expense');

    // Get Category name for logging and Notification
    $category_name = sanitizeInput(getFieldById('categories', $category_id, 'category_name'));

    // Assign category to Selected Expenses
    if (isset($_POST['expense_ids'])) {

        bulkRecords('expense_ids', 'expenses', 'expense_id', 'expense_client_id', true);
        bulkBegin();

        // Get Selected Count
        $count = count($_POST['expense_ids']);
        $skipped_refunds = 0;

        foreach($_POST['expense_ids'] as $expense_id) {
            $expense_id = intval($expense_id);

            // Get Expense Details for Logging
            $sql = mysqli_query($mysqli,"SELECT expense_description, expense_client_id, expense_amount FROM expenses WHERE expense_id = $expense_id");
            $row = mysqli_fetch_assoc($sql);
            if (!$row) {
                continue;
            }
            $expense_description = sanitizeInput($row['expense_description']);
            $client_id = intval($row['expense_client_id']);

            if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

            // R4: a refund keeps the category of the expense it refunds (it moves with the original, below); it is not re-classified on its own
            if (moneyToCents($row['expense_amount']) < 0) {
                $skipped_refunds++;
                continue;
            }

            if (expenseUpdateAttributes($mysqli, $expense_id, ['expense_category_id' => $category_id], false) !== 'ok') {
                continue;
            }

            bulkAfter(fn() => logAction("Expense", "Edit", "$session_name assigned expense $expense_description to category $category_name", $client_id, $expense_id));

        } // End Assign Loop

        bulkAfter(fn() => logAction("Expense", "Bulk Edit", "$session_name assigned $count expenses to category $category_name"));

        bulkCommit();

        flash_alert("You assigned expense category <strong>$category_name</strong> to <strong>" . ($count - $skipped_refunds) . "</strong> expense(s)" . ($skipped_refunds ? "; <strong>$skipped_refunds</strong> refund(s) skipped (a refund keeps the category of the expense it refunds)" : ''));
    }

    redirect();

}

if (isset($_POST['bulk_edit_expense_account'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    $account_id = intval($_POST['bulk_account_id'] ?? 0);
    if (!bulkRow("SELECT account_id FROM accounts WHERE account_id = $account_id AND account_archived_at IS NULL")) {
        bulkRefuse('Choose an account. Nothing was changed.');
    }

    // Get Account name for logging and Notification
    $account_name = sanitizeInput(getFieldById('accounts', $account_id, 'account_name'));

    // Assign account to Selected Expenses
    if (isset($_POST['expense_ids'])) {

        bulkRecords('expense_ids', 'expenses', 'expense_id', 'expense_client_id', true);
        bulkBegin();

        // Get Selected Contacts Count
        $count = count($_POST['expense_ids']);
        $skipped_refunds = 0;

        foreach($_POST['expense_ids'] as $expense_id) {
            $expense_id = intval($expense_id);

            // Get Expense Details for Logging
            $sql = mysqli_query($mysqli,"SELECT expense_description, expense_client_id, expense_amount FROM expenses WHERE expense_id = $expense_id");
            $row = mysqli_fetch_assoc($sql);
            if (!$row) {
                continue;
            }
            $expense_description = sanitizeInput($row['expense_description']);
            $client_id = intval($row['expense_client_id']);

            if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

            // R4: a refund keeps the account of the expense it refunds (it moves with the original, below)
            if (moneyToCents($row['expense_amount']) < 0) {
                $skipped_refunds++;
                continue;
            }

            if (expenseUpdateAttributes($mysqli, $expense_id, ['expense_account_id' => $account_id], false) !== 'ok') {
                continue;
            }

            bulkAfter(fn() => logAction("Expense", "Edit", "$session_name assigned expense $expense_description to account $account_name", $client_id, $expense_id));

        } // End Assign Loop

        bulkAfter(fn() => logAction("Expense", "Bulk Edit", "$session_name assigned $count expense(s) to account $account_name"));

        bulkCommit();

        flash_alert("You assigned account <strong>$account_name</strong> to <strong>" . ($count - $skipped_refunds) . "</strong> expense(s)" . ($skipped_refunds ? "; <strong>$skipped_refunds</strong> refund(s) skipped (a refund keeps the account of the expense it refunds)" : ''));
    }

    redirect();

}

if (isset($_POST['bulk_edit_expense_client'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 2);

    // "0" is the explicit "No Client" choice; blank is refused
    $client_id = bulkNumber('bulk_client_id', 'Choose a client. Nothing was changed.');
    if ($client_id && (!bulkRow("SELECT client_id FROM clients WHERE client_id = $client_id AND client_archived_at IS NULL") || !userMayAccessClient($client_id))) {
        bulkRefuse('Choose a client. Nothing was changed.');
    }

    // Get Client name for logging and Notification
    $client_name = sanitizeInput(getFieldById('clients', $client_id, 'client_name'));

    // Assign Client to Selected Expenses
    if (isset($_POST['expense_ids'])) {

        bulkRecords('expense_ids', 'expenses', 'expense_id', 'expense_client_id', true);
        bulkBegin();

        // Get Selected Count
        $count = count($_POST['expense_ids']);
        $expense_count = 0;
        $skipped_refunds = 0;

        foreach($_POST['expense_ids'] as $expense_id) {
            $expense_id = intval($expense_id);

            // Get Expense Details for Logging, and confirm access to the expense's current client
            $sql = mysqli_query($mysqli, "SELECT expense_description, expense_client_id, expense_amount FROM expenses WHERE expense_id = $expense_id");
            $row = mysqli_fetch_assoc($sql);
            if (!$row) {
                continue;
            }
            $expense_description = sanitizeInput($row['expense_description']);
            $source_client_id = intval($row['expense_client_id']);
            if ($source_client_id) { enforceClientAccess($source_client_id); }

            // R4: a refund keeps the client of the expense it refunds (it moves with the original, below)
            if (moneyToCents($row['expense_amount']) < 0) {
                $skipped_refunds++;
                continue;
            }

            if (expenseUpdateAttributes($mysqli, $expense_id, ['expense_client_id' => $client_id], false) !== 'ok') {
                continue;
            }
            $expense_count++;

            bulkAfter(fn() => logAction("Expense", "Edit", "$session_name assigned expense $expense_description to client $client_name", $client_id, $expense_id));

        } // End Assign Loop

       bulkCommit();

       flash_alert("You assigned Client <b>$client_name</b> to <b>$expense_count</b> expenses" . ($skipped_refunds ? "; <b>$skipped_refunds</b> refund(s) skipped (a refund keeps the client of the expense it refunds)" : ''));
    }

    redirect();

}

if (isset($_POST['bulk_delete_expenses'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial', 3);

    if (isset($_POST['expense_ids'])) {

        // Get Selected Count
        $count = count($_POST['expense_ids']);
        $deleted = 0;
        $kept = 0;

        // R5: refunds first, then the rest, whatever order the form posted them in (an original selected together with its refunds is deleted with them)
        $bulk_ids = array_values(array_unique(array_map('intval', (array) $_POST['expense_ids'])));
        $bulk_neg = [];
        if ($bulk_ids !== []) {
            $nr = mysqli_query($mysqli, 'SELECT expense_id FROM expenses WHERE expense_amount < 0 AND expense_id IN (' . implode(',', $bulk_ids) . ')');
            while ($nr && ($nrow = mysqli_fetch_row($nr))) {
                $bulk_neg[(int) $nrow[0]] = true;
            }
        }
        usort($bulk_ids, fn ($a, $b) => (isset($bulk_neg[$b]) <=> isset($bulk_neg[$a])));

        // Cycle through array and delete each expense
        foreach ($bulk_ids as $expense_id) {

            $expense_id = intval($expense_id);

            // R4: one transaction per row; an expense with refunds booked against it stays (delete the refunds first, or select them together)
            beginMoneyTransaction($mysqli);
            $sql = mysqli_query($mysqli,"SELECT * FROM expenses WHERE expense_id = $expense_id FOR UPDATE");
            $row = mysqli_fetch_assoc($sql);
            if (!$row) {
                mysqli_rollback($mysqli);
                continue;
            }
            $expense_description = sanitizeInput($row['expense_description']);
            $expense_receipt = sanitizeInput($row['expense_receipt']);
            $client_id = intval($row['expense_client_id']);

            if ($client_id) { enforceClientAccess(); } // MSP-DS-55: internal (no-client) rows have no client to check

            if (moneyToCents($row['expense_amount']) > 0 && expenseRefundedSoFar($mysqli, $expense_id) > 0) {
                mysqli_rollback($mysqli);
                $kept++;
                continue;
            }

            mysqli_query($mysqli, "DELETE FROM expenses WHERE expense_id = $expense_id");
            mysqli_commit($mysqli);
            if ($expense_receipt !== '' && is_file("../uploads/expenses/$expense_receipt")) {
                unlink("../uploads/expenses/$expense_receipt");
            }
            $deleted++;

            logAction("Expense", "Delete", "$session_name deleted expense $expense_description", $client_id);

        }

        logAction("Expense", "Bulk Delete", "$session_name deleted $deleted expense(s)" . ($kept ? " ($kept kept: refunds are booked against them)" : ''));

        flash_alert("Deleted <strong>$deleted</strong> expense(s)" . ($kept ? "; <strong>$kept</strong> kept because refunds are booked against them (delete the refunds first)" : ''), 'error');

    }

    redirect();

}

if (isset($_POST['export_expenses_csv'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial');

    $date_from = sanitizeInput($_POST['date_from']);
    $date_to = sanitizeInput($_POST['date_to']);
    $account = intval($_POST['account']);
    $vendor = intval($_POST['vendor']);
    $category = intval($_POST['category']);

    if (!empty($date_from) && !empty($date_to)) {
        $date_query = "AND DATE(expense_date) BETWEEN '$date_from' AND '$date_to'";
        $file_name_date = "$date_from-to-$date_to";
    }else{
        $date_query = "";
        $file_name_date = date('Y-m-d');
    }

    // Vendor Filter
    if ($account) {
        $account_query = "AND expense_account_id = $account";
    } else {
        $account_query = '';
    }

    // Vendor Filter
    if ($vendor) {
        $vendor_query = "AND expense_vendor_id = $vendor";
    } else {
        // Default - any
        $vendor_query = '';
    }

    // Category Filter
    if ($category) {
        $category_query = "AND expense_category_id = $category";
    } else {
        // Default - any
        $category_query = '';
    }

    //get records from database
    $sql = mysqli_query($mysqli,"SELECT * FROM expenses
      LEFT JOIN categories ON expense_category_id = category_id
      LEFT JOIN vendors ON expense_vendor_id = vendor_id
      LEFT JOIN accounts ON expense_account_id = account_id
      WHERE expense_vendor_id > 0
      AND (expense_client_id = 0 OR " . ($client_access_string && !$session_is_admin ? "expense_client_id IN ($client_access_string)" : '1 = 1') . ")   -- MSP-INJ-8: only expenses of clients this user may access
      $date_query
      $account_query
      $vendor_query
      $category_query
      ORDER BY expense_date DESC
    ");

    $num_rows = mysqli_num_rows($sql);
    if ($num_rows > 0) {
        $delimiter = ",";
        $enclosure = '"';
        $escape    = '';   // empty: plain RFC 4180 quoting; a backslash escape lets  x\",=2+5  split into a formula cell (MSP-DS-99, review R21)
        $filename = sanitize_filename("$session_company_name-Expenses-" . date('Y-m-d_H-i-s') . ".csv");

        //create a file pointer
        $f = fopen('php://memory', 'w');

        //set column headers
        $fields = array('Date', 'Amount', 'Vendor', 'Description', 'Category', 'Account');
        fputcsv($f, $fields, $delimiter, $enclosure, $escape);

        //output each row of the data, format line as csv and write to file pointer
        while($row = mysqli_fetch_assoc($sql)) {
            $lineData = array($row['expense_date'], $row['expense_amount'], $row['vendor_name'], $row['expense_description'], $row['category_name'], $row['account_name']);
            fputcsv($f, csvSafeRow($lineData), $delimiter, $enclosure, $escape);
        }

        //move back to beginning of file
        fseek($f, 0);

        //set headers to download file rather than displayed
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '";');

        //output all remaining data on a file pointer
        fpassthru($f);
    }

    logAction("Expense", "Export", "$session_name exported $num_rows expense(s) to CSV file");

    exit;

}
