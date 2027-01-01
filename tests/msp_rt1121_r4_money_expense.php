<?php
// RT-1121 round 4 MONEY (M3 + MONEY-8): the REAL agent/post/expense.php and transfer.php handlers on a scratch DB.
//  - bulk category/account/client edits skip stored refunds (they keep the original's attributes) and move them WITH the original
//  - an original (or transfer row) with refunds booked cannot be deleted (single, bulk, delete_transfer) or lowered (edit_transfer); a transfer's expense row cannot be refunded
//  - the marker strip is case/space/accent-insensitive and repeated (nested markers), and the sum counts only the exact server-written marker at the end
//  - a refund is booked in the original's currency; a description too long for the TEXT column is refused (the marker can never be cut off)
//  - the receipt is replaced after the commit (source order)
// Run: SCRATCH_TABLES="users user_roles user_settings user_client_permissions logs clients expenses transfers revenues accounts categories" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r4_money_expense.php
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
    VALUES (1,'2026-01-01',100,'EUR',1,7,3,1,'Original'), (2,'2026-01-01',500,'USD',2,8,4,2,'Other expense'), (3,'2026-01-01',50,'USD',1,7,3,1,'Third')");
$base = ['date' => '2026-02-01', 'reference' => 'r', 'vendor' => 0, 'category' => 0, 'account' => 9, 'client_id' => 0];
$refund = fn (float $amt, int $of = 1, array $extra = []) => runPostHandler('../post/expense.php', 1, $extra + ['add_expense' => 1, 'is_refund' => '1', 'refund_of' => $of, 'amount' => (string) $amt, 'description' => 'Refund: Original'] + $base);
$edit = fn (int $id, array $p) => runPostHandler('../post/expense.php', 1, ['edit_expense' => 1, 'expense_id' => $id] + $p + $base);
$post = fn (array $p, array $get = []) => runPostHandler('../post/expense.php', 1, $p, $get);
$row = fn (int $id) => $m->query("SELECT expense_amount, expense_account_id a, expense_category_id c, expense_client_id cl, expense_currency_code cur, expense_description d FROM expenses WHERE expense_id = $id")->fetch_assoc();

[$o, $a] = $refund(30);
$r1 = (int) $one('SELECT MAX(expense_id) FROM expenses');
$ok("a refund of an EUR expense is booked in EUR ($a)", $row($r1)['cur'] === 'EUR' && str_ends_with($row($r1)['d'], '[refund of expense #1]'));

// ---- bulk edits: the refund is skipped, the original moves and takes its refunds along
[$o, $a] = $post(['bulk_edit_expense_account' => 1, 'bulk_account_id' => 5, 'expense_ids' => [$r1, 1]]);
$ok("bulk account edit: original and its refund end on account 5, no refund moved alone ($a)", $row(1)['a'] === '5' && $row($r1)['a'] === '5');
[$o, $a] = $post(['bulk_edit_expense_account' => 1, 'bulk_account_id' => 6, 'expense_ids' => [$r1]]);
$ok("bulk account edit of the refund alone changes nothing and says it was skipped ($a)", $row($r1)['a'] === '5' && str_contains($a, 'skipped'));
[$o, $a] = $post(['bulk_edit_expense_category' => 1, 'bulk_category_id' => 9, 'expense_ids' => [$r1]]);
$ok('bulk category edit of the refund alone changes nothing', $row($r1)['c'] === '3');
[$o, $a] = $post(['bulk_edit_expense_category' => 1, 'bulk_category_id' => 9, 'expense_ids' => [1]]);
$ok('bulk category edit of the original moves its refund too', $row(1)['c'] === '9' && $row($r1)['c'] === '9');
[$o, $a] = $post(['bulk_edit_expense_client' => 1, 'bulk_client_id' => 2, 'expense_ids' => [$r1]]);
$ok('bulk client edit of the refund alone changes nothing', $row($r1)['cl'] === '1');
[$o, $a] = $post(['bulk_edit_expense_client' => 1, 'bulk_client_id' => 2, 'expense_ids' => [1, 3]]);
$ok("bulk client edit of the original moves its refund too, and the message counts the rows ($a)", $row(1)['cl'] === '2' && $row($r1)['cl'] === '2' && str_contains($a, 'to 2 expenses'));
// the single edit of the original also carries the refunds
[$o, $a] = $edit(1, ['amount' => '100', 'account' => 4, 'vendor' => 7, 'category' => 3, 'client_id' => 1, 'description' => 'Original']);
$ok("edit_expense of the original moves its refunds with it ($a)", $row($r1)['a'] === '4' && $row($r1)['c'] === '3' && $row($r1)['cl'] === '1');

// ---- the original cannot be deleted while refunds are booked
[$o, $a] = runPostHandler('../post/expense.php', 1, [], ['delete_expense' => 1]);
$ok("delete_expense of an original with a refund booked is refused ($a)", (int) $one('SELECT COUNT(*) FROM expenses WHERE expense_id = 1') === 1 && str_contains($a, 'refunds booked'));
[$o, $a] = runPostHandler('../post/expense.php', 1, ['bulk_delete_expenses' => 1, 'expense_ids' => [1, 3]]);
$ok("bulk delete keeps the original with a refund booked and deletes the other ($a)", (int) $one('SELECT COUNT(*) FROM expenses WHERE expense_id = 1') === 1 && (int) $one('SELECT COUNT(*) FROM expenses WHERE expense_id = 3') === 0 && str_contains($a, 'kept'));
[$o, $a] = runPostHandler('../post/expense.php', 1, ['bulk_delete_expenses' => 1, 'expense_ids' => [$r1]]);
[$o, $a] = runPostHandler('../post/expense.php', 1, ['bulk_delete_expenses' => 1, 'expense_ids' => [1]]);
$ok('...once the refund is gone the original can be deleted', (int) $one('SELECT COUNT(*) FROM expenses WHERE expense_id = 1') === 0);
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_vendor_id, expense_category_id, expense_client_id, expense_description) VALUES (1,'2026-01-01',100,'EUR',1,7,3,1,'Original')");

// ---- transfer rows
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_description) VALUES (20,'2026-01-01',100,'USD',1,'transfer')");
$m->query("INSERT INTO revenues (revenue_id, revenue_date, revenue_amount, revenue_currency_code, revenue_account_id) VALUES (20,'2026-01-01',100,'USD',2)");
$m->query("INSERT INTO transfers (transfer_id, transfer_expense_id, transfer_revenue_id) VALUES (20,20,20)");
[$o, $a] = $refund(10, 20);
$ok("a transfer's expense row cannot be named by refund_of ($a)", (int) $one("SELECT COUNT(*) FROM expenses WHERE expense_description LIKE '%#20]'") === 0 && str_contains($a, 'normal'));
// an older refund booked against it (made before this fix): edit_transfer cannot go below it, delete_transfer is refused
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_description) VALUES (21,'2026-01-02',-60,'USD',1,'old [refund of expense #20]')");
[$o, $a] = runPostHandler('../post/transfer.php', 1, ['edit_transfer' => 1, 'transfer_id' => 20, 'date' => '2026-01-03', 'amount' => '1.00', 'account_from' => 1, 'account_to' => 2, 'method' => 'x', 'notes' => '']);
$ok("edit_transfer refuses an amount below the refunds booked ($a)", (float) $one('SELECT expense_amount FROM expenses WHERE expense_id = 20') === 100.0);
[$o, $a] = runPostHandler('../post/transfer.php', 1, [], ['delete_transfer' => 20]);
$ok("delete_transfer is refused while refunds are booked ($a)", (int) $one('SELECT COUNT(*) FROM expenses WHERE expense_id = 20') === 1);

// ---- marker look-alikes
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_client_id, expense_description) VALUES (600,'2026-01-01',100,'USD',1,2,'victim')");
[$o, $a] = $refund(10, 3, []);   // (3 was deleted above: this one is refused)
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_client_id, expense_description) VALUES (500,'2026-01-01',100,'USD',1,1,'orig500')");
foreach (['x [REFUND OF EXPENSE #600]', 'x [Refund Of Expense #600]', 'x [réfund of expense #600]', 'x [refund of expense #[refund of expense #1]600]', 'x [ refund  of expense # 600 ]'] as $i => $desc) {
    [$o, $a] = $refund(5, 500, ['description' => $desc]);
    $last = (int) $one('SELECT MAX(expense_id) FROM expenses');
    $stored = (string) $one("SELECT expense_description FROM expenses WHERE expense_id = $last");
    $ok("description variant #$i: nothing but the server marker for #500 is stored", substr_count(strtolower($stored), 'refund of expense') === 1 && str_ends_with($stored, '[refund of expense #500]'));
}
[$o, $a] = $refund(100, 600);
$ok("#600 is still fully refundable after those look-alikes ($a)", str_contains($a, 'success') || (float) $one("SELECT COALESCE(SUM(-expense_amount),0) FROM expenses WHERE expense_amount < 0 AND expense_description LIKE BINARY '%[refund of expense #600]'") === 100.0);
// a look-alike already stored in the database (an earlier exploit) does not count against another expense either
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_client_id, expense_description) VALUES (700,'2026-01-01',100,'USD',1,1,'orig700'), (701,'2026-01-02',-90,'USD',1,1,'x [REFUND OF EXPENSE #700] [refund of expense #500]')");
[$o, $a] = $refund(100, 700);
$ok("a stored upper-case look-alike does not eat #700's cap ($a)", (float) $one("SELECT COALESCE(SUM(-expense_amount),0) FROM expenses WHERE expense_amount < 0 AND expense_description LIKE BINARY '%[refund of expense #700]'") === 100.0);

// ---- too long
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_client_id, expense_description) VALUES (800,'2026-01-01',100,'USD',1,1,'orig800')");
$before = (int) $one('SELECT COUNT(*) FROM expenses');
[$o, $a] = $refund(100, 800, ['description' => str_repeat('y', 65400)]);
$ok("a refund description of about 64 KB is refused, not truncated ($a)", (int) $one('SELECT COUNT(*) FROM expenses') === $before && str_contains($a, 'too long'));
[$o, $a] = $refund(10, 800, ['description' => str_repeat('y', 59000)]);
$ok('a 59,000 byte description is stored whole with its marker', str_ends_with((string) $one('SELECT expense_description FROM expenses WHERE expense_id = ' . (int) $one('SELECT MAX(expense_id) FROM expenses')), '[refund of expense #800]'));

// ---- receipt order and modal
$s = file_get_contents(__DIR__ . '/../agent/post/expense.php');
$ok('edit_expense moves/deletes the receipt files only after mysqli_commit', preg_match('/expense_reference = .\$reference. WHERE expense_id = \$expense_id"\);.*?mysqli_commit\(\$mysqli\);.*?move_uploaded_file.*?unlink\(/s', $s) === 1 && !preg_match('/FOR UPDATE.*?move_uploaded_file.*?mysqli_commit/s', substr($s, strpos($s, "isset(\$_POST['edit_expense'])"), strpos($s, "isset(\$_GET['delete_expense'])") - strpos($s, "isset(\$_POST['edit_expense'])"))));
$mod = file_get_contents(__DIR__ . '/../agent/modals/expense/expense_edit.php');
$ok('the refund edit modal disables account, vendor, category and client', substr_count($mod, "if (\$expense_amount < 0) { echo ' disabled'; }") === 4);
exit($fail ? 1 : 0);
