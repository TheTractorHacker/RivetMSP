<?php
// Red-team 2026-11-21: MSP-AUTH-4 (portal passwords meet the staff policy on ALL five paths), MSP-AUTH-7a (portal hashes are Argon2id) and the
// hardening on rejected MSP-AUTH-3 (reset links expire, expiry enforced, cleared on password/email change). Real handlers, scratch DB.
// Run: SCRATCH_TABLES="settings companies users user_settings user_roles logs contacts clients security_settings email_queue mail_templates user_client_permissions user_sessions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_auth_4_3_portal_password.php
require_once __DIR__ . '/lib/scratch_app.php';
require_once __DIR__ . '/lib/handler_run.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db'];
$m->query("UPDATE settings SET config_smtp_host = 'localhost', config_smtp_port = 25, config_mail_from_email = 'n@scratch.test', config_mail_from_name = 'S', config_ticket_from_email = 't@scratch.test'");
$m->query("INSERT INTO clients (client_id, client_name) VALUES (7, 'Acme')");
$old = $m->real_escape_string(password_hash('Old-Portal-Pass-12345', PASSWORD_BCRYPT));
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES (40, 'Pat', 'pat@acme.test', '$old', 2, 1, 'local')");
$m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id) VALUES (50, 'Pat', 'pat@acme.test', 7, 40)");
$pw = fn () => (string) $m->query("SELECT user_password FROM users WHERE user_id = 40")->fetch_row()[0];
$tok = fn () => $m->query("SELECT user_password_reset_token t, user_password_reset_token_expire e FROM users WHERE user_id = 40")->fetch_assoc();
$issue = function (string $expireSql) use ($m) {
    $raw = bin2hex(random_bytes(8));
    $h = hash('sha256', $raw);
    $m->query("UPDATE users SET user_password_reset_token = '$h', user_password_reset_token_expire = $expireSql WHERE user_id = 40");
    return $raw;
};
$reset = function (string $raw, string $newpw) use (&$app) {
    $q = http_build_query(['email' => 'pat@acme.test', 'token' => $raw, 'client' => 7]);
    return scratchHttp($app, 'POST', '/client/login_reset.php?' . $q, ['password_reset_set_password' => 1, 'new_password' => $newpw, 'email' => 'pat@acme.test', 'token' => $raw, 'client' => 7], 'r');
};

// ---- path 1: the reset link (client/login_reset.php) ----
$raw = $issue('UTC_TIMESTAMP() + INTERVAL 1 HOUR');
$reset($raw, 'a');
$ok('AUTH-4 #1 reset: a one-character password is refused, the old password stays', $pw() === html_entity_decode($old) || password_verify('Old-Portal-Pass-12345', $pw()));
$ok('AUTH-4 #1 reset: and the link is still usable (a policy refusal does not burn it)', $tok()['t'] === hash('sha256', $raw));
$reset($raw, 'Pat');
$ok('AUTH-4 #1 reset: a password equal to the account name is refused', password_verify('Old-Portal-Pass-12345', $pw()));
$reset($raw, 'Brand-New-Portal-Pass-77');
$ok('AUTH-4 #1 reset: a strong password is accepted, stored as Argon2id (AUTH-7a), link consumed',
    password_verify('Brand-New-Portal-Pass-77', $pw()) && str_starts_with($pw(), '$argon2id$') && $tok()['t'] === null && $tok()['e'] === null);

// ---- AUTH-3 hardening: expiry is enforced and the sweep spares fresh links ----
$raw = $issue('UTC_TIMESTAMP() - INTERVAL 1 MINUTE');
$before = $pw();
$reset($raw, 'Another-Strong-Portal-Pass-88');
$ok('AUTH-3: an EXPIRED link does not reset the password', $pw() === $before);
[$st, $h, $body] = scratchHttp($app, 'GET', '/client/login_reset.php?' . http_build_query(['email' => 'pat@acme.test', 'token' => $raw, 'client' => 7]), null, 'g');
$ok('AUTH-3: an EXPIRED link does not even show the new-password form', !str_contains($body, 'name="new_password"'));
$raw = $issue('NULL');
$reset($raw, 'Another-Strong-Portal-Pass-88');
$ok('AUTH-3: a link with NO expiry (issued by the old code) is refused too', $pw() === $before);
$raw = $issue('UTC_TIMESTAMP() + INTERVAL 1 HOUR');
[$st, $h, $body] = scratchHttp($app, 'GET', '/client/login_reset.php?' . http_build_query(['email' => 'pat@acme.test', 'token' => $raw, 'client' => 7]), null, 'g');
$ok('AUTH-3: a fresh link shows the form', str_contains($body, 'name="new_password"'));
$src = file_get_contents(__DIR__ . '/../cron/cron.php');
$ok('AUTH-3: the nightly sweep clears only expired/unstamped links', str_contains($src, 'user_password_reset_token_expire IS NULL OR user_password_reset_token_expire < NOW()') && !str_contains($src, "UPDATE users SET user_password_reset_token = NULL\");"));
require_once __DIR__ . '/../includes/security_sessions.php';
$raw = $issue('UTC_TIMESTAMP() + INTERVAL 1 HOUR');
secPortalSessionsRevoke($m, 40);
$ok('AUTH-3: a password/email/method change (secPortalSessionsRevoke) kills an unused reset link', $tok()['t'] === null && $tok()['e'] === null);
$issueSrc = file_get_contents(__DIR__ . '/../client/login_reset.php');
$ok('AUTH-3: issuing a link writes the expiry', str_contains($issueSrc, "user_password_reset_token_expire = NOW() + INTERVAL 1 HOUR"));

// ---- path 2: the portal profile (client/post.php edit_profile) ----
$run = function (array $post) use ($m) {
    $s = ['client_logged_in' => true, 'client_id' => 7, 'user_id' => 40, 'contact_id' => 50, 'user_type' => 2, 'csrf_token' => 'x'];
    $p = proc_open([PHP_BINARY, __DIR__ . '/lib/run_portal_gate.php', json_encode(['session' => $s, 'post' => $post, 'file' => 'post.php'])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);
    return preg_match('/::END::(PASS|BLOCKED):sv=([^:]*):(.*)$/m', $out, $x) ? $x[3] : $out;
};
$before = $pw();
$alert = $run(['edit_profile' => 1, 'current_password' => 'Brand-New-Portal-Pass-77', 'new_password' => 'short']);
$ok("AUTH-4 #2 profile: a short new password is refused even with the right current password ($alert)", $pw() === $before && stripos($alert, 'at least') !== false);
$m->query("UPDATE users SET user_failed_login_count = 0");
$alert = $run(['edit_profile' => 1, 'current_password' => 'Brand-New-Portal-Pass-77', 'new_password' => 'Profile-Changed-Pass-9911']);
$ok('AUTH-4 #2 profile: a strong one is accepted and stored as Argon2id', password_verify('Profile-Changed-Pass-9911', $pw()) && str_starts_with($pw(), '$argon2id$'));

// ---- paths 3-5: the agent contact handler (add with a password, edit existing, edit creating a user) ----
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (3, 'Admin', 1) ON DUPLICATE KEY UPDATE role_is_admin = 1");
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_role_id) VALUES (1, 'Admin', 'adm@x.test', 'x', 1, 1, 3)");
$base = ['name' => 'New Contact', 'email' => 'new@acme.test', 'client_id' => 7, 'auth_method' => 'local', 'phone' => '', 'extension' => '', 'mobile' => '', 'title' => '', 'department' => '', 'pin' => '', 'notes' => '', 'location' => 0];
$n0 = (int) $m->query("SELECT COUNT(*) FROM users WHERE user_email = 'new@acme.test'")->fetch_row()[0];
[$out, $alert] = runPostHandler('contact.php', 1, ['add_contact' => 1, 'contact_password' => 'x'] + $base);
$ok("AUTH-4 #3 agent add: a weak typed password creates NO account ($alert)", (int) $m->query("SELECT COUNT(*) FROM users WHERE user_email = 'new@acme.test'")->fetch_row()[0] === $n0);
[$out, $alert] = runPostHandler('contact.php', 1, ['add_contact' => 1, 'contact_password' => 'The-Strong-Agent-Set-Pass-5'] + $base);
$h = (string) ($m->query("SELECT user_password FROM users WHERE user_email = 'new@acme.test'")->fetch_row()[0] ?? '');
$ok("AUTH-4 #3 agent add: a strong password creates the account, Argon2id ($alert)", str_starts_with($h, '$argon2id$') && password_verify('The-Strong-Agent-Set-Pass-5', $h));
$before = $pw();
[$out, $alert] = runPostHandler('contact.php', 1, ['edit_contact' => 1, 'contact_id' => 50, 'contact_password' => 'weak'] + ['name' => 'Pat', 'email' => 'pat@acme.test'] + $base);
$ok("AUTH-4 #4 agent edit: a weak password for an existing portal user is refused ($alert)", $pw() === $before);
[$out, $alert] = runPostHandler('contact.php', 1, ['edit_contact' => 1, 'contact_id' => 50, 'contact_password' => 'Edited-By-Agent-Pass-4455'] + ['name' => 'Pat', 'email' => 'pat@acme.test'] + $base);
echo '     (agent edit output: ', substr(preg_replace('/\s+/', ' ', $out), -300), ")\n";
$ok("AUTH-4 #4 agent edit: a strong one is set as Argon2id ($alert)", str_starts_with($pw(), '$argon2id$') && password_verify('Edited-By-Agent-Pass-4455', $pw()));
$m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id) VALUES (60, 'Lee', 'lee@acme.test', 7, 0)");
[$out, $alert] = runPostHandler('contact.php', 1, ['edit_contact' => 1, 'contact_id' => 60, 'contact_password' => '1234'] + ['name' => 'Lee', 'email' => 'lee@acme.test'] + $base);
$ok("AUTH-4 #5 agent edit creating a user: a weak password creates NO account ($alert)", (int) $m->query("SELECT COUNT(*) FROM users WHERE user_email = 'lee@acme.test'")->fetch_row()[0] === 0);
[$out, $alert] = runPostHandler('contact.php', 1, ['edit_contact' => 1, 'contact_id' => 60, 'contact_password' => 'Lee-Gets-A-Strong-One-31'] + ['name' => 'Lee', 'email' => 'lee@acme.test'] + $base);
$lh = (string) ($m->query("SELECT user_password FROM users WHERE user_email = 'lee@acme.test'")->fetch_row()[0] ?? '');
$ok("AUTH-4 #5 agent edit creating a user: a strong password creates the account (Argon2id) ($alert)", str_starts_with($lh, '$argon2id$'));
exit($fail ? 1 : 0);
