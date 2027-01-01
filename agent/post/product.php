<?php

/*
 * ITFlow - GET/POST request handler for products
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['add_product'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);

    require_once 'product_model.php';
    $type = sanitizeInput($_POST['type']);

    // Company currency / document prefixes are admin-entered settings loaded raw from the database: escape before use in SQL.
    $company_currency_sql = mysqli_real_escape_string($mysqli, (string) $session_company_currency);
    mysqli_query($mysqli,"INSERT INTO products SET product_name = '$name', product_type = '$type', product_description = '$description', product_code = '$code', product_location = '$location', product_price = '$price', product_currency_code = '$company_currency_sql', product_tax_id = $tax, product_category_id = $category");

    $product_id = mysqli_insert_id($mysqli);

    logAction("Product", "Create", "$session_name created product $name", 0, $product_id);

    flash_alert("Product <strong>$name</strong> created");

    redirect();

}

if (isset($_POST['edit_product'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);

    require_once 'product_model.php';

    $product_id = intval($_POST['product_id']);

    mysqli_query($mysqli,"UPDATE products SET product_name = '$name', product_description = '$description', product_code = '$code', product_location = '$location', product_price = '$price', product_tax_id = $tax, product_category_id = $category WHERE product_id = $product_id");

    logAction("Product", "Edit", "$session_name edited product $name", 0, $product_id);

    flash_alert("Product <strong>$name</strong> edited");

    redirect();

}

if (isset($_GET['archive_product'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_sales', 2);

    $product_id = intval($_GET['archive_product']);

    $product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));

    mysqli_query($mysqli,"UPDATE products SET product_archived_at = NOW() WHERE product_id = $product_id");

    logAction("Product", "Archive", "$session_name archived product $product_name", 0, $product_id);

    flash_alert("Product <strong>$product_name</strong> archived", 'error');

    redirect();

}

if (isset($_GET['restore_product'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_sales', 2);

    $product_id = intval($_GET['restore_product']);

    $product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));

    mysqli_query($mysqli,"UPDATE products SET product_archived_at = NULL WHERE product_id = $product_id");

    logAction("Product", "Restore", "$session_name restored product $product_name", 0, $product_id);

    flash_alert("Product <strong>$product_name</strong> restored");

    redirect();

}

if (isset($_GET['delete_product'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_sales', 3);

    $product_id = intval($_GET['delete_product']);

    //Get Product Name
    $product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));

    mysqli_query($mysqli,"DELETE FROM products WHERE product_id = $product_id");

    logAction("Product", "Delete", "$session_name deleted product $product_name");

    flash_alert("Product <strong>$product_name</strong> deleted", 'error');

    redirect();

}

if (isset($_POST['bulk_edit_product_category'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);

    $category_id = intval($_POST['bulk_category_id'] ?? 0);
    bulkCategory($category_id, 'Income');

    // Get Category name for logging and Notification
    $category_name = sanitizeInput(getFieldById('categories', $category_id, 'category_name'));

    // Assign category to Selected Products
    if (isset($_POST['product_ids'])) {

        bulkRecords('product_ids', 'products', 'product_id');
        bulkBegin();

        // Get Count
        $count = count($_POST['product_ids']);

        foreach($_POST['product_ids'] as $product_id) {
            $product_id = intval($product_id);

            // Get Product Details for Logging
            $product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));

            mysqli_query($mysqli,"UPDATE products SET product_category_id = $category_id WHERE product_id = $product_id");

            bulkAfter(fn() => logAction("Product", "Edit", "$session_name assigned product $product_name to category $category_name", 0, $product_id));

        } // End Assign Product Loop

        bulkAfter(fn() => logAction("Product", "Edit", "$session_name assigned category $category_name to $count product(s)"));

        bulkCommit();

        flash_alert("Assigned category <strong>$category_name</strong> to <strong>$count</strong> product(s)");
    }

    redirect();

}

if (isset($_POST['bulk_archive_products'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);

    if (isset($_POST['product_ids'])) {

        $count = count($_POST['product_ids']);

        // Cycle through array and archive each record
        foreach ($_POST['product_ids'] as $product_id) {

            $product_id = intval($product_id);

            $product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));

            mysqli_query($mysqli,"UPDATE products SET product_archived_at = NOW() WHERE product_id = $product_id");

            logAction("Product", "Archive", "$session_name archived product $product_name", 0, $product_id);
        }

        logAction("Product", "Bulk Archive", "$session_name archived $count product(s)");

        flash_alert("Archived <strong>$count</strong> product(s)", 'error');

    }

    redirect();

}

if (isset($_POST['bulk_restore_products'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);

    if (isset($_POST['product_ids'])) {

        $count = count($_POST['product_ids']);

        // Cycle through array and unarchive each record
        foreach ($_POST['product_ids'] as $product_id) {

            $product_id = intval($product_id);

            $product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));

            mysqli_query($mysqli,"UPDATE products SET product_archived_at = NULL WHERE product_id = $product_id");

            logAction("Product", "Restore", "$session_name restored product $product_name", 0, $product_id);

        }

        logAction("Product", "Bulk Restore", "$session_name restored $count product(s)");

        flash_alert("Restored <strong>$count</strong> product(s)");

    }

    redirect();

}

if (isset($_POST['bulk_delete_products'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 3);


    if (isset($_POST['product_ids'])) {

        $count = count($_POST['product_ids']);

        // Cycle through array and delete each record
        foreach ($_POST['product_ids'] as $product_id) {
            $product_id = intval($product_id);

            $product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));

            mysqli_query($mysqli, "DELETE FROM products WHERE product_id = $product_id");

            logAction("Product", "Delete", "$session_name deleted product $product_name");

        }

        logAction("Product", "Bulk Delete", "$session_name deleted $count product(s)");

        flash_alert("Deleted <strong>$count</strong> product(s)", 'error');

    }

    redirect();

}

if (isset($_POST['export_products_csv'])) {

    enforceUserPermission('module_sales');

    //get records from database
    $sql = mysqli_query($mysqli,"SELECT * FROM products
      LEFT JOIN categories ON product_category_id = category_id
      LEFT JOIN taxes ON product_tax_id = tax_id
      WHERE product_archived_at IS NULL
      ORDER BY product_name DESC
    ");

    $num_rows = mysqli_num_rows($sql);

    if ($num_rows > 0) {
        $delimiter = ",";
        $enclosure = '"';
        $escape    = '';   // empty: plain RFC 4180 quoting; a backslash escape lets  x\",=2+5  split into a formula cell (MSP-DS-99, review R21)
        $filename = sanitize_filename("$session_company_name-Products-" . date('Y-m-d_H-i-s') . ".csv");

        //create a file pointer
        $f = fopen('php://memory', 'w');

        //set column headers
        $fields = array('Product', 'Description', 'Price', 'Currency', 'Category', 'Tax');
        fputcsv($f, $fields, $delimiter, $enclosure, $escape);

        //output each row of the data, format line as csv and write to file pointer
        while($row = mysqli_fetch_assoc($sql)) {
            $lineData = array($row['product_name'], $row['product_description'], $row['product_price'], $row['product_currency_code'], $row['category_name'], $row['tax_name']);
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

    logAction("Product", "Export", "$session_name exported $num_rows product(s) to a CSV file");

    exit;
}

if (isset($_POST['remove_product_stock'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);

    // RT1121-R4: the only way to LOWER stock by hand (a mistyped count, shrinkage, a write-off). Same serialisation as an invoice line: the product row
    // is locked and the move is refused when it would take stock below zero (productStockMove).
    $product_id = intval($_POST['product_id']);
    $qty = intval($_POST['qty']);
    $note = trim(strip_tags((string) ($_POST['note'] ?? '')));   // RT1121-R5: same markup stripping as the add path

    if ($qty < 1 || $qty > 1000000) {
        flash_alert('Enter a whole number of units between 1 and 1,000,000 to remove; nothing was changed.', 'error');
        redirect();
    }
    if ($note === '') {
        flash_alert('Say why the stock is being removed; nothing was changed.', 'error');
        redirect();
    }
    $product_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT product_name FROM products WHERE product_id = $product_id"));
    if (!$product_row) {
        flash_alert('Product not found; nothing was changed.', 'error');
        redirect();
    }
    $product_name = sanitizeInput($product_row['product_name']);

    require_once dirname(__DIR__, 2) . '/includes/billing_guards.php';
    beginMoneyTransaction($mysqli);
    $moved = productStockMove($mysqli, $product_id, -$qty, 'Stock removed: ' . mb_substr($note, 0, 400));
    if (!$moved) {
        mysqli_rollback($mysqli);
        flash_alert("Not enough stock of <strong>$product_name</strong> to remove $qty units; nothing was changed.", 'error');
        redirect();
    }
    mysqli_commit($mysqli);

    logAction("Product", "Stock", "$session_name removed $qty units from stock for product $product_name: " . sanitizeInput(mb_substr($note, 0, 200)), 0, $product_id);

    flash_alert("Removed $qty units from <strong>$product_name</strong> stock");

    redirect();

}

if (isset($_POST['add_product_stock'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);

    $product_id = intval($_POST['product_id']);
    $qty = intval($_POST['qty']);
    $expense = intval($_POST['expense']);
    $note = sanitizeInput($_POST['note']);

    // Stock is only ever ADDED here: a zero, negative or absurd quantity would drive stock below zero outside productStockMove's row lock (MSP-DS-56).
    if ($qty < 1 || $qty > 1000000) {
        flash_alert('Enter a whole number of units between 1 and 1,000,000 to add; nothing was changed.', 'error');
        redirect();
    }
    $product_name_check = mysqli_fetch_row(mysqli_query($mysqli, "SELECT product_id FROM products WHERE product_id = $product_id"));
    if (!$product_name_check) {
        flash_alert('Product not found; nothing was changed.', 'error');
        redirect();
    }

    // MSP-TENANT-1 (r2): the optional expense link is a financial record. A role without module_financial (the built-in Technician) can still add stock but
    // cannot link an expense, and a linked expense must be one the user may see (client scope).
    if ($expense > 0) {
        $exp_ok = lookupUserPermission('module_financial') >= 1
            && mysqli_num_rows(mysqli_query($mysqli, "SELECT expense_id FROM expenses WHERE expense_id = $expense " . clientScopeSql('expense_client_id', true))) === 1;
        if (!$exp_ok) {
            $expense = 0;
        }
    }

    // Get product name
    $product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));

    mysqli_query($mysqli,"INSERT INTO product_stock SET stock_qty = $qty, stock_expense_id = $expense, stock_note = '$note', stock_product_id = $product_id");

    logAction("Product", "Stock", "$session_name added $qty units to stock for product $product_name", 0, $product_id);

    flash_alert("Added $qty units to <strong>$product_name</strong> stock");

    redirect();

}
