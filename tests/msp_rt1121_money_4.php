<?php
// RT-1121 MSP-MONEY-4: edit_invoice / add, edit, delete invoice item / edit_payment / delete_payment / cancel / non-billable did their balance check and write
// without the invoice row lock add_payment takes, so a discount could land between a payment's check and its INSERT (amount 40.00, paid 100.00). They now
// run under invoiceLockForUpdate() (SELECT ... FOR UPDATE in a transaction); gateway payments are recorded under the same lock.
// Real InnoDB lock waits on two connections, scratch DB.
// Run: SCRATCH_TABLES="invoices payments" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_money_4.php
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$conn = fn () => new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$A = $conn(); $B = $conn(); $A->query("SET SESSION sql_mode=''"); $B->query("SET SESSION sql_mode=''");
require __DIR__ . '/../includes/billing_guards.php';
$ok('helper exists', function_exists('invoiceLockForUpdate'));
if (!function_exists('invoiceLockForUpdate')) { exit(1); }
$A->query("INSERT INTO invoices (invoice_id, invoice_client_id, invoice_status, invoice_amount) VALUES (1,1,'Sent',100)");
$ok('the helper returns the locked invoice row', ($r = invoiceLockForUpdate($A, 1)) !== null && (float) $r['invoice_amount'] === 100.0);
$B->query('SET SESSION innodb_lock_wait_timeout = 1');
$t = microtime(true);
$ok('a second edit on the same invoice WAITS for the first (lock wait timeout, no row returned)', invoiceLockForUpdate($B, 1) === null && microtime(true) - $t >= 0.9);
$ok('a payment recorded by the gateway path waits for the lock too and never records without it', (function () use ($B) {
    try { $id = insertStripePaymentOnce($B, '2026-11-21', 100, 'USD', 1, 'Stripe', 'pi_race', 1); } catch (\RuntimeException $e) { return (int) $B->query("SELECT COUNT(*) FROM payments")->fetch_row()[0] === 0; }
    return false;
})());
mysqli_commit($A);
$ok('after the first commits the second gets the lock', ($r = invoiceLockForUpdate($B, 1)) !== null);
mysqli_rollback($B);
$id = insertStripePaymentOnce($B, '2026-11-21', 100, 'USD', 1, 'Stripe', 'pi_ok', 1);
$ok('insertStripePaymentOnce still records once, then reports the duplicate as 0', $id > 0 && insertStripePaymentOnce($B, '2026-11-21', 100, 'USD', 1, 'Stripe', 'pi_ok', 1) === 0 && (int) $B->query("SELECT COUNT(*) FROM payments")->fetch_row()[0] === 1);
$ok('a missing invoice returns null', invoiceLockForUpdate($B, 99) === null);

// the handlers take the lock before they read the state they decide on, and release it by commit
$inv = file_get_contents(__DIR__ . '/../agent/post/invoice.php');
$pay = file_get_contents(__DIR__ . '/../agent/post/payment.php');
$seg = function (string $s, string $start, string $end) { $a = strpos($s, $start); return $a === false ? '' : substr($s, $a, strpos($s, $end, $a + 10) - $a); };
$h = [
    'edit_invoice' => [$seg($inv, "isset(\$_POST['edit_invoice'])", "isset(\$_POST['add_invoice_copy'])"), 'invoiceChangeBlockReason(', 'UPDATE invoices SET invoice_scope'],
    'add_invoice_item' => [$seg($inv, "isset(\$_POST['add_invoice_item'])", "isset(\$_POST['invoice_note'])"), 'invoiceChangeBlockReason(', 'INSERT INTO invoice_items'],
    'edit_invoice_item' => [$seg($inv, "isset(\$_POST['edit_invoice_item'])", "isset(\$_GET['delete_invoice_item'])"), 'invoiceChangeBlockReason(', 'UPDATE invoice_items'],
    'delete_invoice_item' => [$seg($inv, "isset(\$_GET['delete_invoice_item'])", "isset(\$_GET['email_invoice'])"), 'invoiceChangeBlockReason(', 'DELETE FROM invoice_items'],
    'cancel_invoice' => [$seg($inv, "isset(\$_GET['cancel_invoice'])", "isset(\$_GET['delete_invoice'])"), 'invoiceChangeBlockReason(', "invoice_status = 'Cancelled'"],
    'edit_payment' => [$seg($pay, "isset(\$_POST['edit_payment'])", 'Apply Credit Not ready'), 'paymentFitsBalance(', 'UPDATE payments SET'],
    'delete_payment' => [$seg($pay, "isset(\$_GET['delete_payment'])", "isset(\$_POST['export_payments_csv'])"), 'SELECT SUM(payment_amount)', 'DELETE FROM payments'],
];
foreach ($h as $name => [$code, $check, $write]) {
    $lock = strpos($code, 'invoiceLockForUpdate(');
    if ($lock === false) { $lock = strpos($code, 'invoice_id = $invoice_id FOR UPDATE'); }   // edit_payment / delete_payment lock the invoice row inline
    if ($lock === false) { $lock = strpos($code, 'FROM invoices LEFT JOIN payments'); }
    $ok("$name: the invoice row is locked before the check and the write", $code !== '' && $lock !== false && $lock < strpos($code, $check) && $lock < strpos($code, $write));
    $ok("$name: the transaction is committed after the write", strrpos($code, 'mysqli_commit($mysqli)') > strpos($code, $write));
}
$items = [$h['add_invoice_item'][0], $h['edit_invoice_item'][0]];
foreach ($items as $i => $code) { $ok(['add', 'edit'][$i] . '_invoice_item: no second BEGIN (it would commit and drop the invoice lock)', substr_count($code, 'mysqli_begin_transaction(') === 0); }
exit($fail ? 1 : 0);
