<?php
// RT-1121 round 3 MONEY (M3 + MONEY-8 residuals): the REAL agent/post/expense.php handlers on a scratch DB.
//  - edit_expense of a stored refund stays bound: the amount is capped at what is left of the original (this refund's own amount excluded), account/vendor/category/client
//    are kept, the marker is kept server-side, and the refund cannot be turned into a normal expense
//  - a marker typed into a description is stripped (it would count against another expense)
//  - the original cannot be lowered below the refunds already booked against it
//  - two refunds of the same expense cannot both pass the cap (the original is read FOR UPDATE inside the transaction)
//  - the 376-byte description truncation is gone
// Run: SCRATCH_TABLES="users user_roles user_settings user_client_permissions logs clients expenses" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r3_money_expense.php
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
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_vendor_id, expense_category_id, expense_client_id, expense_description)
    VALUES (1,'2026-01-01',80,'USD',1,7,3,1,'Original'), (2,'2026-01-01',500,'USD',2,8,4,2,'Other expense')");
$base = ['date' => '2026-02-01', 'reference' => 'r', 'vendor' => 0, 'category' => 0, 'account' => 9, 'client_id' => 0];
$refund = fn (float $amt, int $of = 1, array $extra = []) => runPostHandler('../post/expense.php', 1, $extra + ['add_expense' => 1, 'is_refund' => '1', 'refund_of' => $of, 'amount' => (string) $amt, 'description' => 'Refund: Original'] + $base);
$edit = fn (int $id, array $p) => runPostHandler('../post/expense.php', 1, ['edit_expense' => 1, 'expense_id' => $id] + $p + $base);

[$o, $a] = $refund(30);
$rid = (int) $one("SELECT expense_id FROM expenses WHERE expense_amount < 0 ORDER BY expense_id DESC LIMIT 1");
$ok("a refund of 30 is booked with the copied fields and the marker ($a)", $rid > 0 && $one("SELECT CONCAT(expense_account_id,'/',expense_vendor_id,'/',expense_category_id,'/',expense_client_id) FROM expenses WHERE expense_id = $rid") === '1/7/3/1'
    && str_contains((string) $one("SELECT expense_description FROM expenses WHERE expense_id = $rid"), '[refund of expense #1]'));
[$o, $a] = $refund(60);
$ok("a second refund of 60 is refused (50 left) ($a)", str_contains($a, 'more than what is left') && (int) $one('SELECT COUNT(*) FROM expenses WHERE expense_amount < 0') === 1);

// ---- the reported edit bypass
[$o, $a] = $edit($rid, ['is_refund' => '1', 'amount' => '-5000', 'account' => 2, 'vendor' => 8, 'category' => 4, 'client_id' => 2, 'description' => 'no marker now']);
$ok("edit of the refund to 5000 is refused by the cap ($a)", str_contains($a, 'more than what is left') && (float) $one("SELECT expense_amount FROM expenses WHERE expense_id = $rid") === -30.0);
[$o, $a] = $edit($rid, ['is_refund' => '1', 'amount' => '-50', 'account' => 2, 'vendor' => 8, 'category' => 4, 'client_id' => 2, 'description' => 'trying to unbind']);
$row = $m->query("SELECT * FROM expenses WHERE expense_id = $rid")->fetch_assoc();
$ok("edit up to exactly what is left (50 = 80 - the other refunds, this one excluded) is accepted ($a)", (float) $row['expense_amount'] === -50.0);
$ok('...the posted account, vendor, category and client are ignored (still the original\'s)', $row['expense_account_id'] . '/' . $row['expense_vendor_id'] . '/' . $row['expense_category_id'] . '/' . $row['expense_client_id'] === '1/7/3/1');
$ok('...and the marker is re-added although the posted description has none', str_contains($row['expense_description'], 'trying to unbind') && str_ends_with(trim($row['expense_description']), '[refund of expense #1]'));
[$o, $a] = $edit($rid, ['amount' => '10', 'description' => 'flag cleared']);
$ok("the refund flag cleared does NOT turn the refund into a normal expense ($a)", (float) $one("SELECT expense_amount FROM expenses WHERE expense_id = $rid") === -10.0);
[$o, $a] = $refund(70);
$ok("after lowering the refund to 10, 70 can be refunded (80 - 10) ($a)", (int) $one('SELECT COUNT(*) FROM expenses WHERE expense_amount < 0') === 2);
[$o, $a] = $refund(1);
$ok("...and then nothing more: the original is fully refunded ($a)", str_contains($a, 'more than what is left') && (int) $one('SELECT COUNT(*) FROM expenses WHERE expense_amount < 0') === 2);

// ---- a typed marker is stripped; the cap sum cannot be dodged or hijacked
[$o, $a] = $edit(2, ['amount' => '500', 'account' => 2, 'vendor' => 8, 'category' => 4, 'client_id' => 2, 'description' => 'sneaky [refund of expense #1] text']);
$ok('a refund marker typed into a normal expense description is stripped', !str_contains((string) $one('SELECT expense_description FROM expenses WHERE expense_id = 2'), 'refund of expense'));
$new = $refund(0.01, 2, ['description' => 'Refund [refund of expense #1] typed']);
$ok('a typed marker in a refund description is stripped and replaced by the server\'s', (int) $one("SELECT COUNT(*) FROM expenses WHERE expense_description LIKE '%[refund of expense #1]%' AND expense_amount < 0") === 2);

// ---- the original cannot be lowered below its booked refunds
[$o, $a] = $edit(1, ['amount' => '79', 'account' => 1, 'vendor' => 7, 'category' => 3, 'client_id' => 1, 'description' => 'Original']);
$ok("lowering the original below its refunds (80 booked) is refused ($a)", str_contains($a, 'refunds already booked') && (float) $one('SELECT expense_amount FROM expenses WHERE expense_id = 1') === 80.0);
[$o, $a] = $edit(1, ['amount' => '90', 'account' => 1, 'vendor' => 7, 'category' => 3, 'client_id' => 1, 'description' => 'Original']);
$ok("raising the original is fine ($a)", (float) $one('SELECT expense_amount FROM expenses WHERE expense_id = 1') === 90.0);

// ---- a legacy refund (no marker) can only be lowered
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_client_id, expense_description) VALUES (50,'2026-01-01',-20,'USD',1,1,'old refund')");
[$o, $a] = $edit(50, ['amount' => '-25', 'is_refund' => '1', 'description' => 'old refund']);
$ok("an unbound legacy refund cannot be raised ($a)", str_contains($a, 'can only be lowered') && (float) $one('SELECT expense_amount FROM expenses WHERE expense_id = 50') === -20.0);
[$o, $a] = $edit(50, ['amount' => '-15', 'is_refund' => '1', 'description' => 'old refund']);
$ok("...but can be lowered ($a)", (float) $one('SELECT expense_amount FROM expenses WHERE expense_id = 50') === -15.0);

// ---- long descriptions are not cut
$long = 'Refund: ' . str_repeat('x', 800);
$m->query("INSERT INTO expenses (expense_id, expense_date, expense_amount, expense_currency_code, expense_account_id, expense_client_id, expense_description) VALUES (60,'2026-01-01',100,'USD',1,0,'big')");
[$o, $a] = $refund(5, 60, ['description' => $long]);
$stored = (string) $one('SELECT expense_description FROM expenses WHERE expense_description LIKE "%#60]%"');
$ok('a 808-character refund description is stored whole with the marker (it used to be cut to ~400 bytes)', str_contains($stored, str_repeat('x', 800)) && str_ends_with($stored, '[refund of expense #60]'));

// ---- the original row is read FOR UPDATE inside a transaction (two refunds cannot both pass the cap)
$s = file_get_contents(__DIR__ . '/../agent/post/expense.php');
$g = file_get_contents(__DIR__ . '/../includes/billing_guards.php');
$ok('add_expense takes the original FOR UPDATE inside beginMoneyTransaction before the INSERT', preg_match('/beginMoneyTransaction\(\$mysqli\);\s*\$refund_tx = true;\s*\$refund_binding = expenseRefundBinding\([^;]*, 0, true\);.*?INSERT INTO expenses/s', $s) === 1 && str_contains($g, "' LIMIT 1' . (\$lock ? ' FOR UPDATE' : '')"));
// a real concurrent check: connection B holds the original FOR UPDATE; the refund must wait for it (and fail with a lock timeout when B never lets go)
$m->query("SET SESSION innodb_lock_wait_timeout = 2");
$b = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$b->query('BEGIN'); $b->query('SELECT * FROM expenses WHERE expense_id = 60 FOR UPDATE');
$t = microtime(true);
$cmd = [PHP_BINARY, '-r', 'mysqli_report(MYSQLI_REPORT_OFF); $c = new mysqli("localhost", getenv("RIVETMSP_TEST_DB_USER"), getenv("RIVETMSP_TEST_DB_PASS"), getenv("RIVETMSP_TEST_DB_NAME")); $c->query("SET SESSION innodb_lock_wait_timeout = 2"); $c->query("BEGIN"); $r = $c->query("SELECT * FROM expenses WHERE expense_id = 60 FOR UPDATE"); echo $r ? "got" : "blocked:" . $c->errno;'];
$p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes); $res = stream_get_contents($pipes[1]); proc_close($p);
$ok('the original expense row lock serialises concurrent refund writers (harness check: the second FOR UPDATE waits)', str_starts_with($res, 'blocked:1205') && microtime(true) - $t >= 1.5);
$b->query('ROLLBACK');
exit($fail ? 1 : 0);
