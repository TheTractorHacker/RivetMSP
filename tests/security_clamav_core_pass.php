<?php
// RivetCore's scheduled ClamAV status pass (run by the cron housekeeping) and the "Check all" button. Scratch database only.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_clamav_core_pass.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO clients SET client_id = 5, client_name = 'Alpha Co', client_created_at = NOW()");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1");
$feat = function (array $f) use ($m, &$app) { $j = $m->real_escape_string(json_encode($f)); $m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json'); };
$feat(['security_config' => true, 'security_providers' => true, 'clamav' => true, 'jobs' => true]);
foreach ([[20, 'never-pc'], [21, 'stale-pc'], [22, 'fresh-pc']] as [$id, $h]) {
    $m->query("INSERT INTO endpoint_agent_devices SET device_id = $id, install_id = UUID(), hostname = '$h', client_id = 5, link_state = 'linked', first_seen_at = NOW()");
    $m->query("INSERT INTO rmm_device_state SET device_id = $id, platform = 'linux', capabilities_json = '" . json_encode(['clamav:status', 'clamav:scan']) . "'");
}
$m->query("INSERT INTO endpoint_agent_devices SET device_id = 23, install_id = UUID(), hostname = 'revoked-pc', client_id = 5, link_state = 'linked', first_seen_at = NOW(), revoked_at = NOW()");
$m->query("INSERT INTO security_device_state SET client_id = 5, device_id = 21, provider = 'clamav', installed_version = '1.4.1', service_health = 'ok', last_seen = DATE_SUB(NOW(), INTERVAL 3 DAY), updated_at = DATE_SUB(NOW(), INTERVAL 3 DAY)");
$m->query("INSERT INTO security_device_state SET client_id = 5, device_id = 22, provider = 'clamav', installed_version = '1.4.1', service_health = 'ok', last_seen = NOW(), updated_at = NOW()");

$sweep = function () use ($app): string {
    $code = '$_SERVER["DOCUMENT_ROOT"] = ' . var_export($app['dir'], true) . '; chdir($_SERVER["DOCUMENT_ROOT"]); require "config.php"; require "vendor/autoload.php"; require "includes/rmm_bootstrap.php"; $r = rivetRmmHousekeeping($mysqli); echo (int) ($r["security_clamav_status_queued"] ?? 0);';
    return trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1'));
};
$jobs = fn () => array_map(fn ($r) => ['device_id' => (int) $r['device_id']] + $r, $m->query("SELECT device_id, type, source FROM clamav_job ORDER BY device_id")->fetch_all(MYSQLI_ASSOC));

$out = $sweep();
$j = $jobs();
$ok("the Core pass queues a status check for the never-checked and the stale computer only (answer '$out')", $out === '2' && array_column($j, 'device_id') === [20, 21] && array_unique(array_column($j, 'type')) === ['clamav_status']);
$m->query("UPDATE security_job_run SET last_run_at = last_run_at WHERE name = 'clamav_status'");
[, , $pb] = scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'ada@scratch.test', 'password' => $pw], 'ada');
[, , $ov] = scratchHttp($app, 'GET', '/agent/security.php', null, 'ada');
$ok('the overview shows when the status pass last ran', str_contains($ov, 'Last ClamAV status pass') || str_contains($ov, 'Nothing connected yet'));
$ok('a revoked computer is never asked', !in_array(23, array_column($j, 'device_id'), true));
$ok('a second pass queues nothing new while those jobs wait', $sweep() === '0' && count($jobs()) === 2);
$m->query("DELETE FROM clamav_job");
$feat(['security_config' => true, 'security_providers' => true, 'jobs' => true]);
$ok('with the ClamAV switch off the Core pass does nothing', $sweep() === '0' && $jobs() === []);
$feat(['security_providers' => true, 'clamav' => true, 'jobs' => true]);
$ok('with the Security parent switch off the Core pass does nothing', $sweep() === '0' && $jobs() === []);

// ---- Check all (button) and the "never checked" wording
$feat(['security_config' => true, 'security_providers' => true, 'clamav' => true, 'jobs' => true]);
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'ada@scratch.test', 'password' => $pw], 'ada');
[, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=5', null, 'ada');
preg_match('/name="csrf_token" value="([^"]+)"/', $b, $c); $csrf = $c[1] ?? '';
$ok('the ClamAV page says Never checked, counts them (one), and offers Check all and Check now', str_contains($b, 'Never checked') && (bool) preg_match('#rmmx-kpi-value[^>]*>1</span><span class="rmmx-kpi-label[^>]*>Never checked#', $b) && str_contains($b, 'value="clamav_status_all"') && str_contains($b, 'value="clamav_status"'));
scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrf, 'return' => '/agent/security_clamav.php?client_id=5', 'action' => 'clamav_status_all', 'client_id' => 5], 'ada', '127.0.0.1', ['Referer: ' . $app['base'] . '/agent/security_clamav.php']);
$ok('Check all queues one status job per enrolled computer (three), none for the revoked one', array_column($jobs(), 'device_id') === [20, 21, 22]);
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
