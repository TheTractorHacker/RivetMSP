<?php
// RT-1121 MSP-MONEY-6: cron autopay charged invoices at or above the provider's card threshold (cardPaymentAllowedForInvoice() was only on the portal and guest
// pages). Cron now skips them before claiming or calling Stripe, and tells billing / logs ONCE per invoice and day (the block runs every cron tick of the due date).
// Run: SCRATCH_TABLES="history payment_providers" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_money_6.php
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$mysqli->query("SET SESSION sql_mode=''");
require __DIR__ . '/../includes/billing_guards.php';
$mysqli->query("INSERT INTO payment_providers (payment_provider_id, payment_provider_name, payment_provider_active, payment_provider_threshold) VALUES (1, 'Stripe', 1, 100.00)");
$ok('the 500.00 invoice is over the threshold of 100.00', !cardPaymentAllowedForInvoice($mysqli, 500.0));
$ok('a 50.00 invoice is under it', cardPaymentAllowedForInvoice($mysqli, 50.0));
$ok('exactly the threshold is not allowed (at or above)', !cardPaymentAllowedForInvoice($mysqli, 100.0));
$d = date('Y-m-d');
$first = invoiceHistoryOnce($mysqli, 7, 'Autopay skipped', 'Autopay skipped: the invoice is at or above the card payment limit. Date', $d);
$again = invoiceHistoryOnce($mysqli, 7, 'Autopay skipped', 'Autopay skipped: the invoice is at or above the card payment limit. Date', $d);
$ok('the skip is reported once per invoice and day (second cron tick: no notification)', $first === true && $again === false);
$ok('another invoice is reported separately', invoiceHistoryOnce($mysqli, 8, 'Autopay skipped', 'Autopay skipped: the invoice is at or above the card payment limit. Date', $d) === true);
$c = file_get_contents(__DIR__ . '/../cron/cron.php');
$gate = strpos($c, '!cardPaymentAllowedForInvoice($mysqli, $invoice_amount, ');
$ok('cron checks the threshold', $gate !== false);
$ok('...before the autopay claim and before any charge', $gate < strpos($c, 'autopayClaimToday($mysqli, $invoice_id)') && $gate < strpos($c, 'chargeAttemptClaim($mysqli, $invoice_id, \'cron\''));
$blk = substr($c, $gate, 900);
$ok('the skip notifies billing, logs, and does not charge (continue)', str_contains($blk, 'appNotify(') && str_contains($blk, 'logAction(') && str_contains($blk, 'continue;') && str_contains($blk, 'invoiceHistoryOnce('));
exit($fail ? 1 : 0);
