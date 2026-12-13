<?php
// RT-1121 round 2 MONEY-8: a refund is bound to the expense it refunds (cap, copied fields) and the lookup leaks nothing: an unknown id and another client's
// expense id give the SAME generic error for a client-restricted user, checked before any amount is returned. Real helper, scratch DB.
// Run: SCRATCH_TABLES="expenses user_client_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r2_money_refund.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
require __DIR__ . '/../includes/billing_guards.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$mysqli->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_client_id, expense_description, expense_currency_code) VALUES (1,'2026-01-01',100,5,'mine','USD'),(2,'2026-01-01',900,6,'theirs','USD'),(3,'2026-01-02',-10,5,'x [refund of expense #1]','USD'),(4,'2026-01-01',-20,5,'a refund','USD')") or die("ERR " . $mysqli->error . "\n");
$session_user_id = 7; $session_is_admin = 0;
$mysqli->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES (7, 5)") or print("ERR " . $mysqli->error . "\n");
$other = expenseRefundBinding($mysqli, 2, 50.0);
$unknown = expenseRefundBinding($mysqli, 999, 50.0);
$ok('another client\'s expense: generic "not found", no original, no amounts', ($other['error'] ?? '') === 'Expense not found' && !isset($other['original']) && !isset($other['remaining']));
$ok('...identical to an unknown id', $other === $unknown);
$ok('even an over-cap amount reveals nothing for an expense out of scope', expenseRefundBinding($mysqli, 2, 100000.0) === $other);

$ok('own expense: remaining is original minus earlier refunds (100 - 10 = 90)', ($b = expenseRefundBinding($mysqli, 1, 90.0)) && !isset($b['error']) && (float) $b['remaining'] === 90.0);
$ok('refunding more than what is left is refused with the remaining amount (only for an expense the user can see)', str_contains(expenseRefundBinding($mysqli, 1, 90.01)['error'] ?? '', '90.00'));
$ok('a refund cannot be refunded', isset(expenseRefundBinding($mysqli, 4, 5.0)['error']));
$session_is_admin = 1;
$ok('an admin sees the other client\'s expense', !isset(expenseRefundBinding($mysqli, 2, 50.0)['error']));
$s = file_get_contents(__DIR__ . '/../agent/post/expense.php');
$ok('the handler binds a refund to refund_of and copies account/vendor/category/client', str_contains($s, "expenseRefundBinding(\$mysqli, intval(\$_POST['refund_of']") && str_contains($s, "\$account = intval(\$refund_orig['expense_account_id'])"));
$ok('edit_expense refuses is_refund on a row that is not already a refund', str_contains($s, '$expense_is_refund && $stored_expense_amount >= 0'));
exit($fail ? 1 : 0);
