<?php
// RT-1121 MSP-MONEY-7: add_payment / add_bulk_payment trusted the posted currency, account and date (a JPY amount on a USD invoice, an account that does
// not exist, a date in 2031 all settled the invoice). The currency now comes from the invoice, the account must exist and not be archived, the date must be
// real and inside a window (not before the invoice: deposits and back-dating stay legal). edit_payment checks account and date too.
// Run: SCRATCH_TABLES="accounts" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_money_7.php
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$mysqli->query("SET SESSION sql_mode=''");
require __DIR__ . '/../includes/billing_guards.php';
$ok('helpers exist', function_exists('paymentAccountIssue') && function_exists('paymentDateIssue'));
if (!function_exists('paymentAccountIssue')) { exit(1); }
$mysqli->query("INSERT INTO accounts (account_id, account_name, account_currency_code, account_archived_at) VALUES (1, 'Checking', 'USD', NULL), (2, 'Old', 'USD', '2025-01-01 00:00:00'), (3, 'Euro', 'EUR', NULL)");
$ok('an existing account is accepted', paymentAccountIssue($mysqli, 1) === null);
$ok('an account in another currency is accepted (not compared)', paymentAccountIssue($mysqli, 3) === null);
$ok('a nonexistent account (987654) is refused', paymentAccountIssue($mysqli, 987654) !== null);
$ok('account 0 is refused', paymentAccountIssue($mysqli, 0) !== null);
$ok('an archived account is refused', paymentAccountIssue($mysqli, 2) !== null);
$now = strtotime('2026-11-21 12:00:00');
$ok('today is accepted', paymentDateIssue('2026-11-21', $now) === null);
$ok('a past date (back-dating, deposit before the invoice date) is accepted', paymentDateIssue('2026-01-02', $now) === null);
$ok('tomorrow is accepted (time zones)', paymentDateIssue('2026-11-22', $now) === null);
$ok('2031-01-01 is refused', paymentDateIssue('2031-01-01', $now) !== null);
$ok('a date 30 days ahead is refused', paymentDateIssue('2026-12-21', $now) !== null);
$ok('1970 is refused', paymentDateIssue('1970-01-01', $now) !== null);
$ok('garbage is refused', paymentDateIssue('not-a-date', $now) !== null && paymentDateIssue('', $now) !== null && paymentDateIssue('2026-02-30', $now) !== null);
$GLOBALS['config_payment_date_future_days'] = 40;
$ok('the future window is configurable', paymentDateIssue('2026-12-21', $now) === null);
$p = file_get_contents(__DIR__ . '/../agent/post/payment.php');
$seg = function (string $start, string $end) use ($p) { $a = strpos($p, $start); return substr($p, $a, strpos($p, $end, $a) - $a); };
$add = $seg("isset(\$_POST['add_payment'])", "isset(\$_POST['edit_payment'])");
$ok('add_payment: the currency is not read from the form', !str_contains($add, "\$_POST['currency_code']") && str_contains($add, "\$balance_row['invoice_currency_code']"));
$ok('add_payment: account and date are checked before the INSERT', strpos($add, 'paymentAccountIssue(') < strpos($add, 'INSERT INTO payments') && strpos($add, 'paymentDateIssue(') < strpos($add, 'INSERT INTO payments'));
$bulk = $seg("isset(\$_POST['add_bulk_payment'])", "isset(\$_GET['delete_payment'])");
$ok('bulk: the currency is not read from the form', !str_contains($bulk, "\$_POST['currency_code']") && str_contains($bulk, 'invoice_currency_code'));
$ok('bulk: account and date are checked before the INSERT', strpos($bulk, 'paymentAccountIssue(') < strpos($bulk, 'INSERT INTO payments') && strpos($bulk, 'paymentDateIssue(') < strpos($bulk, 'INSERT INTO payments'));
$ok('bulk: with open invoices in several currencies the payment applies to ONE currency only (r2: the chosen/company one; the others no longer block it)', str_contains($bulk, '$bulk_pick') && str_contains($bulk, '=== $bulk_pick'));
$edit = $seg("isset(\$_POST['edit_payment'])", 'Apply Credit Not ready');
$ok('edit_payment: account and date are checked before the UPDATE', strpos($edit, 'paymentAccountIssue(') < strpos($edit, 'UPDATE payments SET') && strpos($edit, 'paymentDateIssue(') < strpos($edit, 'UPDATE payments SET'));
exit($fail ? 1 : 0);
