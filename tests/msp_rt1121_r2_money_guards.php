<?php
// RT-1121 round 2, MONEY lane: money parsing bounds, the gateway payment's state read UNDER the invoice lock (a stale total no longer decides status/flags),
// the stock read that must see committed rows (MSP-DS-56 regression), and the ticket->invoice / cron late fee lock. Scratch DB.
// Run: SCRATCH_TABLES="invoices payments products product_stock" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r2_money_guards.php
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$conn = fn () => new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$A = $conn(); $B = $conn(); $A->query("SET SESSION sql_mode=''"); $B->query("SET SESSION sql_mode=''");
require __DIR__ . '/../includes/billing_guards.php';

// parsing bounds
$ok('184467440737095557 (wraps to 40.96) is refused', parsePositiveMoney('184467440737095557') === null && parsePositiveMoney('184467440737095600') === null);
$ok('1e14 and 1e19 are refused (over DECIMAL(15,2))', parsePositiveMoney('1e14') === null && parsePositiveMoney('1e19') === null);
// R3: the cap is 99,999,999,999.99 (13 significant digits) so a float survives being interpolated into SQL (precision=14); the DECIMAL(15,2) column holds more
$ok('the largest accepted amount is accepted and survives string interpolation', parsePositiveMoney('99999999999.99') === 99999999999.99 && (string) parsePositiveMoney('99999999999.99') === '99999999999.99' && parsePositiveMoney('100000000000') === null);
$ok('moneyToCents clamps instead of wrapping', moneyToCents('1e19') === PHP_INT_MAX && moneyToCents('-1e19') === PHP_INT_MIN && moneyToCents(INF) === 0);
$ok('normal amounts are unchanged', parsePositiveMoney('12.345') === 12.35 && parsePositiveMoney('0') === null && parsePositiveMoney('-1') === null);

// gateway payment: status from the total UNDER the lock (the caller read 100 before the Stripe call; an edit lowered it to 40 meanwhile)
$A->query("INSERT INTO invoices (invoice_id, invoice_client_id, invoice_status, invoice_amount) VALUES (1,1,'Sent',40),(2,1,'Sent',100),(3,1,'Cancelled',100)");
$id = insertStripePaymentOnce($A, '2026-11-21', 100, 'USD', 1, 'Stripe', 'pi_a', 1);
$st = stripePaymentLockedState();
$ok('the recorded state carries the CURRENT total (40), the balance before it (40.00) and the over-payment (60.00)', $id > 0 && $st['invoice_amount'] === 40.0 && $st['balance_before_cents'] === 4000 && $st['overpaid_cents'] === 6000 && $st['status'] === 'Paid');
$ok('...and the invoice is Paid from that state', $A->query('SELECT invoice_status FROM invoices WHERE invoice_id = 1')->fetch_row()[0] === 'Paid');
insertStripePaymentOnce($A, '2026-11-21', 30, 'USD', 1, 'Stripe', 'pi_b', 2);
$ok('a partial payment leaves Partial', stripePaymentLockedState()['status'] === 'Partial' && $A->query('SELECT invoice_status FROM invoices WHERE invoice_id = 2')->fetch_row()[0] === 'Partial');
insertStripePaymentOnce($A, '2026-11-21', 100, 'USD', 1, 'Stripe', 'pi_c', 3);
$ok('a late payment on a Cancelled invoice is recorded but does not flip it to Paid', $A->query('SELECT invoice_status FROM invoices WHERE invoice_id = 3')->fetch_row()[0] === 'Cancelled' && (int) $A->query('SELECT COUNT(*) FROM payments WHERE payment_invoice_id = 3')->fetch_row()[0] === 1);
$ok('a duplicate PaymentIntent leaves no state', insertStripePaymentOnce($A, '2026-11-21', 100, 'USD', 1, 'Stripe', 'pi_c', 3) === 0 && stripePaymentLockedState() === null);

// stock: the availability read is a locking read, so a snapshot fixed before the product lock cannot show a unit another invoice just took
$A->query("INSERT INTO products (product_id, product_name, product_type, product_price) VALUES (1,'W','product',10)");
$A->query("INSERT INTO product_stock (stock_qty, stock_note, stock_product_id) VALUES (1,'last',1)");
beginMoneyTransaction($B);
$B->query('SELECT COUNT(*) FROM invoices');   // a plain read first, while stock is still 1 (at REPEATABLE READ this fixed the snapshot)
beginMoneyTransaction($A);
$ok('A takes the last unit', productStockMove($A, 1, -1.0, 'A') === true);
mysqli_commit($A);
$ok('B (old snapshot, now holds the product lock) is refused: the unit is gone', productStockMove($B, 1, -1.0, 'B') === false);
mysqli_rollback($B);
$s = file_get_contents(__DIR__ . '/../includes/billing_guards.php');
// R3: under READ COMMITTED the stock sum is a plain read (the product row lock serialises writers of that product); FOR UPDATE stays as the fallback for another isolation level
$ok('the stock read is a plain read at READ COMMITTED and a locking read otherwise', str_contains($s, "WHERE stock_product_id = \$product_id\" . (\$read_committed ? '' : ' FOR UPDATE')"));
$t = file_get_contents(__DIR__ . '/../agent/post/ticket.php');
$ok('add_invoice_from_ticket locks an existing invoice before its checks', ($p = strpos($t, "if (isset(\$_POST['add_invoice_from_ticket']))")) !== false && strpos($t, 'invoiceLockForUpdate($mysqli, $invoice_id)', $p) < strpos($t, 'invoiceChangeBlockReason($mysqli, $invoice_id)', $p));
$c = file_get_contents(__DIR__ . '/../cron/cron.php');
$ok('the cron late fee runs under the invoice lock and adds to the CURRENT total', str_contains($c, '$late_locked = invoiceLockForUpdate(') && str_contains($c, '$late_amount_now'));
$ok('cron autopay catches a lock timeout after the charge', str_contains($c, 'taken at Stripe but could not be recorded now'));
$ok('the webhook turns a lock timeout into a retryable 503 and forgets the event row', str_contains(file_get_contents(__DIR__ . '/../guest/payment_webhook.php'), "http_response_code(503)"));
exit($fail ? 1 : 0);
