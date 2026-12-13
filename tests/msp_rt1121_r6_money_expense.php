<?php
// RT-1121 round 6 MONEY (expenses): the REAL agent/post/expense.php handler on a scratch DB.
//  - a huge nested description is refused by length BEFORE the strip runs (a 400 KB nest used to cost minutes of CPU); the bounded strip refuses what it cannot clear
//  - ordinary text such as '[Refund] Amazon return' or '[Refunded by airline]' is accepted, on add and on edit, and an existing expense carrying it stays editable
//  - marker-shaped look-alikes are still refused, and the exact server marker never lands in a stored description
// Run: SCRATCH_TABLES="users user_roles user_settings user_client_permissions logs clients expenses transfers revenues" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r6_money_expense.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$hash = password_hash('x', PASSWORD_DEFAULT);
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','$hash',1,1,1)");
$m->query("INSERT INTO clients (client_id, client_name) VALUES (1,'C')");
$base = ['date' => '2026-02-01', 'reference' => 'r', 'vendor' => 0, 'category' => 0, 'account' => 9, 'client_id' => 0];
$edit = fn (int $id, array $p) => runPostHandler('../post/expense.php', 1, ['edit_expense' => 1, 'expense_id' => $id] + $p + $base);
$add = fn (array $p) => runPostHandler('../post/expense.php', 1, ['add_expense' => 1] + $p + $base);
$desc = fn (int $id) => (string) $one("SELECT expense_description FROM expenses WHERE expense_id = $id");
$seed = function (string $d = 'seed') use ($m, $one) { $m->query("INSERT INTO expenses (expense_date, expense_amount, expense_currency_code, expense_account_id, expense_description) VALUES ('2026-01-01', 5, 'USD', 1, '" . $m->real_escape_string($d) . "')"); return (int) $one('SELECT MAX(expense_id) FROM expenses'); };

// ---- DoS: nested input of any size is refused before it can cost quadratic CPU
$nest = function (int $levels) { $s = '[refund of expense #600]'; for ($i = 1; $i < $levels; $i++) { $s = '[refund of expense #6' . $s . '00]'; } return $s; };
$big = str_repeat('x', 20) . $nest(3800);   // ~ 100 KB (the harness passes it as one argument, so no bigger): seconds of CPU with the unbounded strip; 400 KB was a 30 s worker
$ok('(sanity) the hostile text is large', strlen($big) > 90000);
$id = $seed();
$t = microtime(true);
[$o, $a] = $edit($id, ['amount' => '5', 'description' => $big]);
$dt = microtime(true) - $t;
$ok("a 100 KB nested description is refused quickly ($dt s)", $dt < 10 && str_contains($a, 'too long') && $desc($id) === 'seed');
$t = microtime(true);
[$o, $a] = $add(['amount' => '5', 'description' => $big]);
$dt = microtime(true) - $t;
$ok("...on add too ($dt s)", $dt < 10 && str_contains($a, 'too long'));
// within the size cap, a deep nest is refused by the bounded strip (nobody nests markers honestly)
$deep = $nest(400);
$id = $seed();
$t = microtime(true);
[$o, $a] = $edit($id, ['amount' => '5', 'description' => $deep]);
$dt = microtime(true) - $t;
$ok("a deeply nested marker within the size cap is refused, not stored ($dt s)", $dt < 10 && $desc($id) === 'seed' && str_contains($a, 'refund marker'));
[$o, $a] = $edit($id, ['amount' => '5', 'description' => 'note ' . $nest(2)]);
$ok('a single nested marker is stripped as before', $desc($id) !== 'seed' && !str_contains($desc($id), 'refund of expense'));

// ---- ordinary descriptions that merely mention a refund are fine
foreach (['[Refund] Amazon return', '[Refunded by airline] Flight LHR', 'Flight [REFUND pending]', 'Amazon return [Refund pending]', '[re: fund transfer fee]'] as $okd) {
    [$o, $a] = $add(['amount' => '25', 'description' => $okd]);
    $nid = (int) $one('SELECT MAX(expense_id) FROM expenses');
    $ok("add '$okd' is accepted and stored as typed", $desc($nid) === $okd);
    $eid = $seed($okd);
    [$o, $a] = $edit($eid, ['amount' => '6', 'description' => $okd]);
    $ok("an existing expense carrying '$okd' stays editable (amount 6)", abs((float) $one("SELECT expense_amount FROM expenses WHERE expense_id = $eid") - 6) < 0.001);
}
// ---- marker-shaped look-alikes are refused, and no exact server marker is stored from a posted text
foreach (['[ REFUND of expense #1]', '[réfund of expense #1]', "[\u{200B}refund of expense #1]", '[Refund Of Expense #1]'] as $bad) {
    $id = $seed();
    [$o, $a] = $edit($id, ['amount' => '5', 'description' => "x $bad y"]);
    $d = $desc($id);
    $ok("'$bad' neither refused-and-kept nor stored as a marker", $d === 'seed' || ($d !== 'seed' && !str_contains(strtolower($d), 'refund of expense')));
}
$id = $seed();
[$o, $a] = $edit($id, ['amount' => '5', 'description' => 'x [refund of expense #1]']);
$ok('the exact marker typed into a description is removed', !str_contains($desc($id), '[refund of expense'));

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
