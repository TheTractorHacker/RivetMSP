<?php
// RT-1121 MSP-MONEY-8: negative / non-finite expense amounts were accepted (1e999 -> HTTP 500, nan -> 0.00, -5000 stored). The shared expense model
// (add, edit, copy, refund) and the recurring expense and API paths now require a finite amount greater than zero; a negative entry is only accepted
// as an explicit refund (is_refund=1, which the Refund modal and the edit form of an existing refund post). No database needed.
// Run: php tests/msp_rt1121_money_8.php
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
define('FROM_POST_HANDLER', 1);
require __DIR__ . '/../includes/billing_guards.php';
function sanitizeInput($v) { return (string) $v; }
$GLOBALS['__flash'] = null;
function flash_alert(string $m, string $t = 'success'): void { $GLOBALS['__flash'] = $m; }
class RedirectEx extends Exception {}
function redirect($u = null) { throw new RedirectEx('redirect'); }
$run = function (array $post) {
    $_POST = $post + ['date' => '2026-01-01', 'account' => '1', 'vendor' => '1', 'client_id' => '0', 'category' => '1', 'description' => 'd', 'reference' => 'r'];
    $GLOBALS['__flash'] = null;
    try { (function () { require __DIR__ . '/../agent/post/expense_model.php'; return $GLOBALS['__amount'] = $amount; })(); return $GLOBALS['__amount']; } catch (RedirectEx $e) { return 'REFUSED'; }
};
$ok('a normal amount is accepted', $run(['amount' => '12.50']) === 12.5);
$ok('thousands separator is accepted', $run(['amount' => '1,234.50']) === 1234.5);
$ok('a negative amount without the refund flag is refused', $run(['amount' => '-5000']) === 'REFUSED');
$ok('zero is refused', $run(['amount' => '0']) === 'REFUSED');
$ok('1e999 (INF) is refused', $run(['amount' => '1e999']) === 'REFUSED');
$ok('nan is refused', $run(['amount' => 'nan']) === 'REFUSED');
$ok('inf is refused', $run(['amount' => 'inf']) === 'REFUSED');
$ok('empty is refused', $run(['amount' => '']) === 'REFUSED');
$ok('text is refused', $run(['amount' => 'abc']) === 'REFUSED');
$ok('an explicit refund keeps its sign (negative stored)', $run(['amount' => '-40.00', 'is_refund' => '1']) === -40.0);
$ok('an explicit refund posted without a sign is still stored negative', $run(['amount' => '40', 'is_refund' => '1']) === -40.0);
$ok('a refund of 1e999 is refused', $run(['amount' => '-1e999', 'is_refund' => '1']) === 'REFUSED');
$ok('a refund of zero is refused', $run(['amount' => '-0', 'is_refund' => '1']) === 'REFUSED');
$re = file_get_contents(__DIR__ . '/../agent/post/recurring_expense.php');
$ok('recurring expense add and edit use parsePositiveMoney', substr_count($re, 'parsePositiveMoney(') === 2 && !str_contains($re, "floatval(str_replace(',', '', \$_POST['amount']))"));
$api = file_get_contents(__DIR__ . '/../api/v1/expenses.php');
$ok('the API uses parsePositiveMoney', str_contains($api, 'parsePositiveMoney($_POST[\'amount\']'));
$ok('the Refund modal posts the refund flag', str_contains(file_get_contents(__DIR__ . '/../agent/modals/expense/expense_refund.php'), 'name="is_refund" value="1"'));
exit($fail ? 1 : 0);
