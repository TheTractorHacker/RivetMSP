<?php
// Portal contact management (REAL client/post.php): only the primary contact may change ANOTHER contact's login email or sign-in method or
// create a login; a contact editing its own record still may; a changed login identity drops any open password reset link.
// Run: SCRATCH_TABLES="settings users clients contacts companies logs domains" bash tests/lib/with_scratch_db.sh php tests/msp_sec_portal_login_identity.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
require_once $root . '/includes/security_sessions.php';
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO settings (company_id, config_client_portal_enable) VALUES (1, 1)");
$m->query("INSERT INTO companies (company_id, company_name, company_locale, company_currency, company_country) VALUES (1, 'MSP', 'en_US', 'USD', 'US')");
$m->query("INSERT INTO clients (client_id, client_name) VALUES (7, 'Acme')");
$hash = password_hash('portal-pass-1', PASSWORD_DEFAULT);
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES (20, 'Pat', 'pat@example.test', '$hash', 2, 1, 'local'), (21, 'Tess', 'tess@example.test', '$hash', 2, 1, 'local'), (22, 'Sam', 'sam@example.test', '$hash', 2, 1, 'local')");
$m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id, contact_primary, contact_technical) VALUES (30, 'Pat', 'pat@example.test', 7, 20, 1, 0), (31, 'Tess', 'tess@example.test', 7, 21, 0, 1), (32, 'Sam', 'sam@example.test', 7, 22, 0, 0), (33, 'Nolog', 'nolog@example.test', 7, 0, 0, 0)");
$col = fn (string $s) => (string) ($m->query($s)->fetch_row()[0] ?? '');
$run = function (array $session, array $post) {
    $p = proc_open([PHP_BINARY, __DIR__ . '/lib/run_portal_gate.php', json_encode(['session' => $session, 'post' => $post, 'file' => 'post.php'])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);
};
$mk = function (int $uid, int $cid) use ($m) { $s = ['client_logged_in' => true, 'client_id' => 7, 'user_id' => $uid, 'contact_id' => $cid, 'user_type' => 2, 'csrf_token' => 'x']; secPortalSessionBegin($s, null, $m, $uid); return $s; };
$pat = $mk(20, 30); $tess = $mk(21, 31);
$token = fn (int $u) => $m->query("UPDATE users SET user_password_reset_token = 'tok', user_password_reset_token_expire = NOW() + INTERVAL 1 HOUR WHERE user_id = $u");

// a technical (non-primary) contact editing somebody else
$token(22);
$run($tess, ['edit_contact' => 1, 'contact_id' => 32, 'contact_name' => 'Sammy', 'contact_email' => 'evil@example.test', 'contact_auth_method' => 'azure']);
$ok('non-primary: the name is saved', $col('SELECT contact_name FROM contacts WHERE contact_id = 32') === 'Sammy');
$ok('non-primary: login email, sign-in method and contact email stay', $col('SELECT CONCAT(user_email, "|", user_auth_method) FROM users WHERE user_id = 22') === 'sam@example.test|local' && $col('SELECT contact_email FROM contacts WHERE contact_id = 32') === 'sam@example.test');
$ok('non-primary: the reset link is untouched', $col('SELECT user_password_reset_token FROM users WHERE user_id = 22') === 'tok');
$run($tess, ['edit_contact' => 1, 'contact_id' => 33, 'contact_name' => 'Nolog', 'contact_email' => 'evil2@example.test', 'contact_auth_method' => 'local']);
$ok('non-primary: cannot create a login for a contact without one', $col('SELECT contact_user_id FROM contacts WHERE contact_id = 33') === '0' && $col("SELECT COUNT(*) FROM users WHERE user_email LIKE 'evil%'") === '0');
$run($tess, ['add_contact' => 1, 'contact_name' => 'New', 'contact_email' => 'new@example.test', 'contact_auth_method' => 'local']);
$ok('non-primary add_contact: the contact is made, without a login', $col("SELECT contact_user_id FROM contacts WHERE contact_email = 'new@example.test'") === '0' && $col("SELECT COUNT(*) FROM users WHERE user_email = 'new@example.test'") === '0');

// editing itself is still allowed
$token(21);
$run($tess, ['edit_contact' => 1, 'contact_id' => 31, 'contact_name' => 'Tess', 'contact_email' => 'tess.new@example.test', 'contact_auth_method' => 'local']);
$ok('self-edit: the login email changes', $col('SELECT user_email FROM users WHERE user_id = 21') === 'tess.new@example.test');
$ok('self-edit: the reset link is dropped', $col('SELECT IFNULL(user_password_reset_token, "none") FROM users WHERE user_id = 21') === 'none');

// the primary contact
$token(22);
$run($pat, ['edit_contact' => 1, 'contact_id' => 32, 'contact_name' => 'Sam', 'contact_email' => 'sam@example.test', 'contact_auth_method' => 'local']);
$ok('primary, nothing about the login changed: the reset link stays', $col('SELECT user_password_reset_token FROM users WHERE user_id = 22') === 'tok');
$run($pat, ['edit_contact' => 1, 'contact_id' => 32, 'contact_name' => 'Sam', 'contact_email' => 'sam.new@example.test', 'contact_auth_method' => 'local']);
$ok('primary: login email changes and the reset link is dropped', $col('SELECT user_email FROM users WHERE user_id = 22') === 'sam.new@example.test' && $col('SELECT IFNULL(user_password_reset_token, "none") FROM users WHERE user_id = 22') === 'none');
$run($pat, ['add_contact' => 1, 'contact_name' => 'Pn', 'contact_email' => 'pn@example.test', 'contact_auth_method' => 'local']);
$ok('primary add_contact: a login is created', $col("SELECT COUNT(*) FROM users WHERE user_email = 'pn@example.test'") === '1');
exit($fail ? 1 : 0);
