<?php
// RT-1121 round 5 MONEY (expenses): the REAL agent/post/expense.php handler on a scratch DB.
//  - the refund-marker strip runs until nothing changes (a 25-level nested marker cannot reassemble), a leftover look-alike is refused
//  - bulk delete: an original selected together with its refunds is deleted whatever the posted order
//  - bulk edit of an original moves its refunds; a refund edit posts no account/vendor/category/client (no PHP warnings)
//  - a legacy refund booked against a transfer's expense row can be lowered
//  - source: lock order original -> refund, per-row transaction helper, lock conflicts mapped in agent/post.php
// Run: SCRATCH_TABLES="users user_roles user_settings user_client_permissions logs clients expenses transfers revenues accounts categories" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r5_money_expense.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$hash = password_hash('x', PASSWORD_DEFAULT);
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','$hash',1,1,1)");
$m->query("INSERT INTO clients (client_id, client_name) VALUES (1,'C'),(2,'D')");
// the bulk edits refuse a target that does not exist (rows need their NOT NULL columns under strict SQL mode)
$m->query("SET SESSION sql_mode=''"); $m->query("INSERT IGNORE INTO clients (client_id, client_name) VALUES (1,'C'),(2,'D')");
$m->query("INSERT INTO accounts (account_id, account_name) VALUES (4,'A4'),(5,'A5'),(6,'A6'),(9,'A9')");
$m->query("INSERT INTO categories (category_id, category_name, category_type, category_color) VALUES (9,'Cat9','Expense','x')");
$m->query("SET SESSION sql_mode=DEFAULT");
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_vendor_id, expense_category_id, expense_client_id, expense_description)
    VALUES (1,'2026-01-01',100,'USD',1,7,3,1,'Original'), (2,'2026-01-01',500,'USD',2,8,4,2,'Other expense')");
$base = ['date' => '2026-02-01', 'reference' => 'r', 'vendor' => 0, 'category' => 0, 'account' => 9, 'client_id' => 0];
$edit = fn (int $id, array $p) => runPostHandler('../post/expense.php', 1, ['edit_expense' => 1, 'expense_id' => $id] + $p + $base);
$post = fn (array $p) => runPostHandler('../post/expense.php', 1, $p);
$refund = fn (float $amt, int $of = 1) => runPostHandler('../post/expense.php', 1, ['add_expense' => 1, 'is_refund' => '1', 'refund_of' => $of, 'amount' => (string) $amt, 'description' => 'Refund'] + $base);
$desc = fn (int $id) => (string) $one("SELECT expense_description FROM expenses WHERE expense_id = $id");

// nesting: '[refund of expense #6' + inner + '00]' repeated, deeper than the old 20-pass cap
$nest = function (int $levels) { $s = '[refund of expense #600]'; for ($i = 1; $i < $levels; $i++) { $s = '[refund of expense #6' . $s . '00]'; } return $s; };
$ok('the nested marker really is a nested marker (sanity)', strlen($nest(25)) > 500);
foreach ([21, 22, 25, 60] as $lv) {
    $m->query("INSERT INTO expenses (expense_date, expense_amount, expense_currency_code, expense_account_id, expense_description) VALUES ('2026-01-01', 5, 'USD', 1, 'seed')");
    $id = (int) $one('SELECT MAX(expense_id) FROM expenses');
    [$o, $a] = $edit($id, ['amount' => '5', 'description' => 'note ' . $nest($lv)]);
    $ok("a $lv-level nested marker is not stored as a server marker (stripped or refused)", expenseMarkerFree($desc($id)));
}
function expenseMarkerFree(string $d): bool { return preg_match('/\[refund of expense #\d+\]$/D', $d) !== 1; }
// look-alikes the strip cannot normalise are refused rather than stored
foreach (['[ REFUND of expense #1', '[réfund of expense', '[ refund of expense', "[\u{200B}refund of expense"] as $bad) {   // R6: marker-SHAPED look-alikes only; plain '[Refund' text is allowed now (tests/msp_rt1121_r6_money_expense.php)
    $m->query("INSERT INTO expenses (expense_date, expense_amount, expense_currency_code, expense_account_id, expense_description) VALUES ('2026-01-01', 5, 'USD', 1, 'seed')");
    $id = (int) $one('SELECT MAX(expense_id) FROM expenses');
    [$o, $a] = $edit($id, ['amount' => '5', 'description' => "x $bad"]);
    $ok("a leftover look-alike '$bad' is refused", str_contains($a, 'refund marker') && $desc($id) === 'seed');
}

// refunds + bulk delete order
[$o, $a] = $refund(30); $r1 = (int) $one('SELECT MAX(expense_id) FROM expenses');
$ok("setup: refund booked ($a)", str_ends_with($desc($r1), '[refund of expense #1]'));
[$o, $a] = $post(['bulk_delete_expenses' => 1, 'expense_ids' => [1, $r1]]);   // original FIRST
$ok("bulk delete: original selected before its refund is deleted together with it ($a)", (int) $one("SELECT COUNT(*) FROM expenses WHERE expense_id IN (1, $r1)") === 0);

// bulk edit moves refunds with the original (per-row helper) and leaves unrelated rows alone
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_category_id, expense_client_id, expense_description) VALUES (50,'2026-01-01',100,'USD',1,3,1,'O50')");
[$o, $a] = $refund(10, 50); $r50 = (int) $one('SELECT MAX(expense_id) FROM expenses');
[$o, $a] = $post(['bulk_edit_expense_category' => 1, 'bulk_category_id' => 9, 'expense_ids' => [50, 2]]);
$ok("bulk category: original and its refund move together, the unrelated row too ($a)", $one('SELECT expense_category_id FROM expenses WHERE expense_id = 50') === '9' && $one("SELECT expense_category_id FROM expenses WHERE expense_id = $r50") === '9' && $one('SELECT expense_category_id FROM expenses WHERE expense_id = 2') === '9');

// refund edit: disabled selects post nothing -> no warnings, values kept
[$o, $a] = runPostHandler('../post/expense.php', 1, ['edit_expense' => 1, 'expense_id' => $r50, 'is_refund' => '1', 'date' => '2026-02-01', 'reference' => 'r', 'amount' => '8', 'description' => 'edited']);
$ok("refund edit without account/vendor/category/client fields logs no 'Undefined array key' ($a)", !str_contains($o, 'Undefined array key') && abs((float) $one("SELECT expense_amount FROM expenses WHERE expense_id = $r50") + 8) < 0.001 && $one("SELECT expense_category_id FROM expenses WHERE expense_id = $r50") === '9');

// legacy refund against a transfer's expense row: lowered, marker kept
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_description) VALUES (60,'2026-01-01',100,'USD',1,'transfer')");
$m->query("INSERT INTO revenues (revenue_id, revenue_date, revenue_amount, revenue_currency_code, revenue_account_id) VALUES (60,'2026-01-01',100,'USD',2)");
$m->query("INSERT INTO transfers (transfer_id, transfer_expense_id, transfer_revenue_id) VALUES (60,60,60)");
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_description) VALUES (61,'2026-01-01',-40,'USD',1,'old refund [refund of expense #60]')");
[$o, $a] = runPostHandler('../post/expense.php', 1, ['edit_expense' => 1, 'expense_id' => 61, 'is_refund' => '1', 'date' => '2026-02-01', 'reference' => 'r', 'amount' => '30', 'description' => 'fixed text']);
$ok("a pre-R4 refund of a transfer row can be lowered and keeps its marker ($a)", abs((float) $one('SELECT expense_amount FROM expenses WHERE expense_id = 61') + 30) < 0.001 && str_ends_with($desc(61), '[refund of expense #60]'));
[$o, $a] = runPostHandler('../post/expense.php', 1, ['edit_expense' => 1, 'expense_id' => 61, 'is_refund' => '1', 'date' => '2026-02-01', 'reference' => 'r', 'amount' => '90', 'description' => 'raise']);
$ok('...but not raised', abs((float) $one('SELECT expense_amount FROM expenses WHERE expense_id = 61') + 30) < 0.001);

// source properties
$src = file_get_contents(__DIR__ . '/../agent/post/expense.php'); $bg = file_get_contents(__DIR__ . '/../includes/billing_guards.php'); $pp = file_get_contents(__DIR__ . '/../agent/post.php');
$ok('edit_expense locks the original before the refund row', strpos($src, '$pre_refund_of') !== false && strpos($src, 'FOR UPDATE\');', strpos($src, '$pre_refund_of > 0')) < strpos($src, '$lock_res = mysqli_query'));
$ok('the strip loop is bounded (R6: quadratic CPU) and what survives it is refused, never stored', str_contains($bg, 'EXPENSE_STRIP_MAX_PASSES') && !str_contains($bg, 'while (true)') && str_contains($bg, 'function expenseRefundMarkerRemains'));
$ok('bulk handlers use the per-row transaction helper, not an autocommit cascade', substr_count($src, 'expenseUpdateAttributes(') === 3);
$ok('lock timeouts / deadlocks are mapped to a retry message', str_contains($pp, '1205, 1213'));

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
