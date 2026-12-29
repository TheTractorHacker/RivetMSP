<?php
// Security review 2026-12-29: (1) a ledger account with a balance cannot be archived by a posted link, (2) filter lists and
// suggestions never show another client's values to a client-limited technician, (3) such a technician cannot delete a calendar
// that holds another client's events. Real sign-ins on a SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_sec_1229_scope_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
$one = function (string $sql) use ($m) { return $m->query($sql)->fetch_row()[0] ?? null; };
$pw = 'Correct-Horse-9-Battery';

$q("UPDATE settings SET config_module_enable_accounting = 1, config_module_enable_ticketing = 1, config_module_enable_itdoc = 1");
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
foreach (['module_support', 'module_financial', 'module_sales', 'module_client', 'module_assets', 'module_rmm_alerts', 'module_rmm_alerts_ack', 'module_rmm_scripts'] as $name) {
    $row = $m->query("SELECT module_id FROM modules WHERE module_name = '$name'")->fetch_row();
    if (!$row) { $q("INSERT INTO modules SET module_name = '$name', module_description = ''"); $row = [$m->insert_id]; }
    $q("REPLACE INTO user_role_permissions SET user_role_id = 2, module_id = {$row[0]}, user_role_permission_level = 3");
}
$limited = scratchMkUser($app, 'Limited', 'limited@scratch.test', $pw);
$admin = scratchMkUser($app, 'Admin', 'admin@scratch.test', $pw);
$q("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$open = scratchMkUser($app, 'Open', 'open@scratch.test', $pw);   // a technician with no client limit
$q("INSERT INTO user_client_permissions SET user_id = $limited, client_id = 1");

foreach ([1 => 'Alpha', 2 => 'Bravo'] as $c => $n) {
    $q("INSERT INTO clients SET client_id = $c, client_name = '$n Co', client_type = '$n-industry', client_referral = '$n-referral', client_created_at = NOW(), client_accessed_at = NOW()");
    $q("INSERT INTO assets SET asset_name = '$n-pc', asset_type = 'Desktop', asset_os = '$n-OS', asset_client_id = $c");
    $q("INSERT INTO invoices SET invoice_number = $c, invoice_status = 'Paid', invoice_date = CURRENT_DATE, invoice_due = CURRENT_DATE, invoice_amount = 5, invoice_currency_code = 'USD', invoice_category_id = 0, invoice_client_id = $c, invoice_url_key = 'k$c'");
    $q("INSERT INTO payments SET payment_date = CURRENT_DATE, payment_amount = 5, payment_currency_code = 'USD', payment_method = '$n-method', payment_account_id = 0, payment_invoice_id = {$m->insert_id}");
}
$q("INSERT INTO accounts SET account_id = 1, account_name = 'Funded', opening_balance = 100, account_currency_code = 'USD'");
$q("INSERT INTO accounts SET account_id = 2, account_name = 'Empty', opening_balance = 0, account_currency_code = 'USD'");
$q("INSERT INTO calendars SET calendar_id = 1, calendar_name = 'Shared', calendar_color = 'blue'");
$q("INSERT INTO calendar_events SET event_title = 'Bravo visit', event_start = NOW(), event_end = NOW(), event_calendar_id = 1, event_client_id = 2");
$q("INSERT INTO calendars SET calendar_id = 2, calendar_name = 'Own', calendar_color = 'blue'");
$q("INSERT INTO calendar_events SET event_title = 'Alpha visit', event_start = NOW(), event_end = NOW(), event_calendar_id = 2, event_client_id = 1");

$get = function (string $who, string $path) use (&$app): string { [, , $b] = scratchHttp($app, 'GET', "/agent/$path", null, $who); return $b; };
$csrf = [];
foreach (['limited', 'admin', 'open'] as $who) {
    scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$who@scratch.test", 'password' => $pw], $who);
    preg_match('/csrf_token=([A-Za-z0-9_\-]+)/', $get($who, 'accounts.php'), $mm);
    $csrf[$who] = $mm[1] ?? '';
    $ok("$who signed in and has a token", $csrf[$who] !== '');
}
$do = function (string $who, string $query) use (&$app, &$csrf): void { scratchHttp($app, 'GET', "/agent/post.php?$query&csrf_token={$csrf[$who]}", null, $who, '127.0.0.1', ['Referer: ' . $app['base'] . '/agent/accounts.php']); };

// 1. accounts
$do('limited', 'archive_account=1');
$ok('an account with a balance stays', $one('SELECT account_archived_at FROM accounts WHERE account_id = 1') === null);
$do('limited', 'archive_account=2');
$ok('an empty account is archived', $one('SELECT account_archived_at FROM accounts WHERE account_id = 2') !== null);

// 2. filter lists and suggestions
foreach (['clients.php' => ['industry', 'referral'], 'payments.php' => ['method'], 'modals/asset/asset_add.php?client_id=1' => ['OS']] as $page => $words) {
    $body = $get('limited', $page); $all = $get('admin', $page);
    foreach ($words as $w) {
        $ok("$page: limited user sees own $w", str_contains($body, "Alpha-$w"));
        $ok("$page: limited user does not see the other client's $w", !str_contains($body, "Bravo-$w"));
        $ok("$page: admin sees both ($w)", str_contains($all, "Alpha-$w") && str_contains($all, "Bravo-$w"));
    }
}

// 3. calendars
$do('limited', 'delete_calendar=1');
$ok("a calendar holding another client's event stays", $one('SELECT COUNT(*) FROM calendars WHERE calendar_id = 1') === '1' && $one('SELECT COUNT(*) FROM calendar_events WHERE event_calendar_id = 1') === '1');
$do('limited', 'delete_calendar=2');
$ok('a calendar with only own events is deleted', $one('SELECT COUNT(*) FROM calendars WHERE calendar_id = 2') === '0');
$do('admin', 'delete_calendar=1');
$ok('an administrator can still delete it', $one('SELECT COUNT(*) FROM calendars WHERE calendar_id = 1') === '0');

// 4. records of computers that belong to no client are closed to a client-limited user
$q("INSERT INTO rmm_alerts SET id = 1, client_id = NULL, integration_id = 0, severity = 'error', status = 'new', message = 'company alert'");
$q("INSERT INTO assets SET asset_id = 50, asset_name = 'company-server', asset_type = 'Server', asset_client_id = 0");
$q("INSERT INTO rmm_script_runs SET id = 1, asset_id = 50, user_id = $admin, status = 'completed', output = 'company-secret-output'");
$ack = function (string $who) use (&$app, &$csrf): void { scratchHttp($app, 'POST', '/agent/post/rmm_alert.php', ['csrf_token' => $csrf[$who], 'action' => 'acknowledge', 'alert_id' => 1], $who); };
$ack('limited');
$ok('limited user cannot acknowledge an alert with no client', $one('SELECT status FROM rmm_alerts WHERE id = 1') === 'new');
$ack('admin');
$ok('an administrator can acknowledge it', $one('SELECT status FROM rmm_alerts WHERE id = 1') !== 'new');
$ok('limited user cannot read the run output of a company computer', !str_contains($get('limited', 'rmm_script_run.php?run_id=1'), 'company-secret-output'));
$ok('an administrator can read it', str_contains($get('admin', 'rmm_script_run.php?run_id=1'), 'company-secret-output'));
$q("UPDATE rmm_alerts SET status = 'new' WHERE id = 1");
$ack('open');
$ok('a technician with no client limit can acknowledge it', $one('SELECT status FROM rmm_alerts WHERE id = 1') !== 'new');
$ok('a technician with no client limit can read the output', str_contains($get('open', 'rmm_script_run.php?run_id=1'), 'company-secret-output'));

echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
