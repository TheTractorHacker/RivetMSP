<?php
// GET  /api/v1/expenses   list
// POST /api/v1/expenses   create (multipart with optional receipt)
defined('FROM_API') || die();
require_once __DIR__ . '/includes/api_permissions.php';

$uid = $api_user_id;
// MSP-DS-76: creating an expense needs level 2, like agent/post/expense.php; listing stays at level 1.
api_require_module_permission($mysqli, $uid, 'module_financial', $method === 'GET' ? 1 : 2);

// Client-scope restriction, mirroring tickets.php/client_tabs.php.
$expense_client_scope_clause = api_client_scope_sql('e.expense_client_id');

if ($method === 'GET') {
    $page   = max(1, intval($_GET['page'] ?? 1));
    $limit  = min(50, max(1, intval($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;

    $total    = intval(mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT COUNT(*) AS c FROM expenses e WHERE e.expense_archived_at IS NULL AND $expense_client_scope_clause"))['c']);
    $expenses = [];
    $sql      = mysqli_query($mysqli,
        "SELECT e.expense_id, e.expense_description, e.expense_amount, e.expense_currency_code,
                e.expense_date, e.expense_reference, e.expense_payment_method, e.expense_receipt,
                c.client_name
         FROM expenses e LEFT JOIN clients c ON e.expense_client_id = c.client_id
         WHERE e.expense_archived_at IS NULL AND $expense_client_scope_clause
         ORDER BY e.expense_date DESC LIMIT $limit OFFSET $offset"
    );
    while ($row = mysqli_fetch_assoc($sql)) {
        $expenses[] = [
            'id'             => intval($row['expense_id']),
            'description'    => $row['expense_description'],
            'amount'         => floatval($row['expense_amount']),
            'currency'       => $row['expense_currency_code'],
            'date'           => $row['expense_date'],
            'reference'      => $row['expense_reference'],
            'payment_method' => $row['expense_payment_method'],
            'has_receipt'    => !empty($row['expense_receipt']),
            'client'         => $row['client_name'],
        ];
    }
    api_response(200, ['data' => $expenses, 'total' => $total]);
}

if ($method === 'POST') {
    $description    = mysqli_real_escape_string($mysqli, trim($_POST['description'] ?? ''));
    require_once __DIR__ . '/../../includes/billing_guards.php';
    $amount         = parsePositiveMoney($_POST['amount'] ?? null) ?? 0;   // MSP-MONEY-8: finite and greater than zero (1e999 / nan used to get through)
    $date_raw       = trim((string) ($_POST['date'] ?? date('Y-m-d')));
    $date           = mysqli_real_escape_string($mysqli, $date_raw);
    $reference      = mysqli_real_escape_string($mysqli, trim($_POST['reference'] ?? ''));
    $payment_method = mysqli_real_escape_string($mysqli, trim($_POST['payment_method'] ?? ''));
    $client_id      = intval($_POST['client_id'] ?? 0);
    $currency_raw   = strtoupper(trim((string) ($_POST['currency'] ?? 'USD')));
    $currency       = mysqli_real_escape_string($mysqli, $currency_raw);

    if (!$description || $amount <= 0) api_error(400, 'description and amount required (amount: a number greater than zero)');
    // R2 MONEY-8: a real date and a 3-letter currency code (the amount, date and currency used to be stored as posted)
    $date_check = DateTime::createFromFormat('!Y-m-d', $date_raw);
    if (!$date_check || $date_check->format('Y-m-d') !== $date_raw) api_error(400, 'date must be YYYY-MM-DD');
    if (!preg_match('/^[A-Z]{3}$/', $currency_raw)) api_error(400, 'currency must be a 3-letter code');

    // A key limited to one client must name it: an expense without a client is outside its limit.
    if (($client_id || !empty($api_key_client_id)) && !api_client_scope_ok($client_id)) {
        api_error(403, 'Access denied');
    }

    $receipt_name = 'NULL';
    if (!empty($_FILES['receipt']['tmp_name'])) {
        $allowed = ['image/jpeg','image/png','image/gif','application/pdf'];
        $finfo   = new finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($_FILES['receipt']['tmp_name']);
        if (!in_array($mime, $allowed)) api_error(400, 'Invalid receipt file type');

        // MSP-DS-144: the extension comes from the sniffed type, never from the client's file name
        $ext      = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'application/pdf' => 'pdf'][$mime];
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;   // R2: 128 random bits like checkFileUpload() (was time() + 32 bits)
        $dest     = $_SERVER['DOCUMENT_ROOT'] . '/uploads/expenses/' . $filename;
        @mkdir(dirname($dest), 0755, true);
        if (!move_uploaded_file($_FILES['receipt']['tmp_name'], $dest)) {
            api_error(500, 'Failed to save receipt');
        }
        $receipt_name = "'" . mysqli_real_escape_string($mysqli, $filename) . "'";
    }

    try {
        $inserted = mysqli_query($mysqli,
            "INSERT INTO expenses (expense_description, expense_amount, expense_currency_code, expense_date,
                                   expense_reference, expense_payment_method, expense_receipt, expense_client_id)
             VALUES ('$description', $amount, '$currency', '$date', '$reference', '$payment_method', $receipt_name, $client_id)"
        );
    } catch (\Throwable $e) {
        $inserted = false;
    }

    if (!$inserted) {
        api_error(500, 'Expense could not be saved');   // R2: a database error is a clean JSON error, not an uncaught exception
    }
    api_response(201, ['id' => mysqli_insert_id($mysqli)]);
}

api_error(405, 'Method not allowed');
