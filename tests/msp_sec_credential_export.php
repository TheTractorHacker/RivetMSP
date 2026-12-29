<?php
// Credential CSV: export needs Full access (module_credential 3) and username / password / TOTP are formula-guarded in a way the import
// reverses exactly. Real handler for the permission; the real csv helpers for the round trip.
// Run: SCRATCH_TABLES="users user_roles user_settings user_client_permissions modules user_role_permissions logs settings clients credentials" bash tests/lib/with_scratch_db.sh php tests/msp_sec_credential_export.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$fn = file_get_contents("$root/functions.php");
$a = strpos($fn, 'function csvSafeRow'); eval(substr($fn, $a, strpos($fn, 'function generateReadablePassword') - $a));

$secrets = ['=1+1', '+plus', '-Kx9#aP!', '@SUM(A1)', '|pipe', "\tTab", "\rCr", "'quoted", "'=already", "''-two", '-5', "'-5", '123', 'plain', '', 'a\\"b,=2+5'];
$h = fopen('php://memory', 'w+');
foreach ($secrets as $s) { fputcsv($h, [csvSecretCell($s)], ',', '"', ''); }
rewind($h);
foreach ($secrets as $s) {
    $cell = (string) fgetcsv($h, 1000, ',', '"', '')[0];
    $safe = $cell === '' || is_numeric($cell) || !in_array($cell[0], ['=', '+', '-', '@', '|', "\t", "\r"], true);
    $ok('guarded and lossless: ' . json_encode($s), $safe && csvSecretUncell($cell) === $s);
}
$src = file_get_contents("$root/agent/post/credential.php");
$ok('export writes all three secret columns through the guard', substr_count($src, 'csvSecretCell(') === 3);
$ok('import takes the guard off all three', substr_count($src, 'csvSecretUncell($column[') === 3);
$ok('the menu item needs level 3', preg_match('/lookupUserPermission\("module_credential"\) >= 3\) \{ \?>\s*<a [^>]*>?\s*[^<]*credential_export\.php/s', file_get_contents("$root/agent/credentials.php")) === 1);

$ok('the client PDF includes credentials only at level 3', preg_match('/lookupUserPermission\("module_credential"\) >= 3\) \{[^\n]*\n\s*\$export_credentials = intval/', file_get_contents("$root/agent/post/client.php")) === 1);
$ok('the client PDF dialog offers credentials only at level 3', preg_match('/lookupUserPermission\("module_credential"\) >= 3\) \{ \?>\s*<li[^>]*>\s*<div[^>]*>\s*<input[^>]*name="export_credentials"/', file_get_contents("$root/agent/modals/client/client_download_pdf.php")) === 1);

mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (4,'Writer',0), (5,'Full',0)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (4,'W','w@example.test','x',4,1,1), (5,'F','f@example.test','x',5,1,1)");
$m->query("INSERT INTO modules (module_id, module_name) VALUES (1,'module_credential')");
$m->query("INSERT INTO user_role_permissions (user_role_id, module_id, user_role_permission_level) VALUES (4,1,2), (5,1,3)");
$export = fn (int $uid) => runPostHandler('credential.php', $uid, ['export_credentials_csv' => 1, 'client_id' => 0]);
[$o] = $export(4);
$ok('level 2 is refused the export', (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_action = 'Export'")->fetch_row()[0] === 0);
[$o, $al] = $export(5);
$ok("level 3 may export ($al)", (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_action = 'Export'")->fetch_row()[0] === 1);
exit($fail ? 1 : 0);
