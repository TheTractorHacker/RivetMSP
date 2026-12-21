<?php
// Security ClamAV and Quarantine tabs: real pages and handler over HTTP on a SCRATCH database, two clients.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_clamav_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 4, role_name = 'ViewOnly', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $mod, user_role_permission_level = 1");
foreach ([[5, 'Alpha Co'], [6, 'Beta Co']] as [$id, $n]) { $m->query("INSERT INTO clients SET client_id = $id, client_name = '$n', client_created_at = NOW()"); }
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$view = scratchMkUser($app, 'Vic', 'vic@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 4 WHERE user_id = $view");
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($tech, 5), ($view, 5)");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1");
$j = $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true, 'clamav' => true, 'jobs' => true]));
$m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
foreach ([[12, 'alpha-pc', 5], [13, 'beta-pc', 6]] as [$id, $h, $c]) { $m->query("INSERT INTO endpoint_agent_devices SET device_id = $id, install_id = UUID(), hostname = '$h', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); }
foreach ([5, 6] as $c) { $m->query("INSERT INTO security_integration SET client_id = $c, provider = 'wazuh', enabled = 1, settings_json = '{}', created_at = NOW(), updated_at = NOW()"); }
$m->query("INSERT INTO security_provider_health SET client_id = 5, provider = 'wazuh', status = 'ok', message = '', checked_at = NOW()");
$m->query("INSERT INTO security_provider_health SET client_id = 6, provider = 'wazuh', status = 'down', message = 'beta manager unreachable', checked_at = NOW()");

$m->query("INSERT INTO security_device_state SET client_id = 5, device_id = 12, provider = 'clamav', installed_version = '1.4.1', service_health = 'degraded', signatures_updated_at = DATE_SUB(NOW(), INTERVAL 10 DAY), last_seen = NOW(), updated_at = NOW()");
$m->query("INSERT INTO security_device_state SET client_id = 6, device_id = 13, provider = 'clamav', installed_version = '9.9.9-beta', service_health = 'ok', signatures_updated_at = NOW(), last_seen = NOW(), updated_at = NOW()");
$m->query("INSERT INTO rmm_device_state SET device_id = 12, platform = 'linux', capabilities_json = '" . json_encode(['clamav:status', 'clamav:scan', 'clamav:quarantine']) . "'");
$q = fn (int $c, int $d, string $item, string $threat, string $path, string $st = 'quarantined') => $m->query("INSERT INTO clamav_quarantine SET client_id = $c, device_id = $d, item_id = '$item', original_path = '" . $m->real_escape_string($path) . "', sha256 = '" . str_repeat('a', 64) . "', size_bytes = 2048, threat = '" . $m->real_escape_string($threat) . "', status = '$st', quarantined_at = NOW()");
$q(5, 12, str_repeat('1', 32), 'Eicar-Alpha', '/home/a/eicar.com');
$q(5, 12, str_repeat('2', 32), 'Old-Alpha', '/home/a/<b>old</b>.bin', 'deleted');
$q(6, 13, str_repeat('3', 32), 'Eicar-Beta', '/srv/beta.exe');
foreach (['ada', 'tess', 'vic'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php', null, 'tess');
$ok("technician: ClamAV tab lists Alpha's computer with version, state and stale signatures ($st)", $st === 200 && str_contains($b, 'alpha-pc') && str_contains($b, '1.4.1') && str_contains($b, 'Degraded') && str_contains($b, 'Stale'));
$ok('technician: nothing of Beta (computer, version)', !str_contains($b, 'beta-pc') && !str_contains($b, '9.9.9-beta'));
$ok('a computer whose agent reports ClamAV support is not counted for an update', !str_contains($b, 'an agent update'));
$m->query("INSERT INTO endpoint_agent_devices SET device_id = 14, install_id = UUID(), hostname = 'alpha-old', client_id = 5, link_state = 'linked', first_seen_at = NOW()");
[, , $ub] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=5', null, 'tess');
$ok('an agent without ClamAV support is counted and marked; a technician is told who can fix it', str_contains($ub, '1 computer needs an agent update') && str_contains($ub, 'Agent needs an update') && !str_contains($ub, 'settings_endpoint_agent.php#agent-build'));
[, , $ub] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=5', null, 'ada');
$ok('an administrator gets the link to the agent builds', str_contains($ub, 'settings_endpoint_agent.php#agent-build'));
[, , $ub] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=6', null, 'ada');
$ok('the count is per client, and a computer that has reported ClamAV is not asked to update', !str_contains($ub, 'needs an agent update'));
$m->query("DELETE FROM endpoint_agent_devices WHERE device_id = 14");
$ok('technician (RMM 2) gets Check now and Scan', str_contains($b, 'value="clamav_status"') && str_contains($b, 'value="clamav_scan"'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=6', null, 'tess');
$ok('asking for Beta Co shows Alpha, never Beta', !str_contains($b, 'beta-pc') && !str_contains($b, '9.9.9-beta'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=6', null, 'ada');
$ok('admin sees Beta Co', str_contains($b, 'beta-pc') && str_contains($b, '9.9.9-beta'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php', null, 'vic');
$ok('viewer sees the list and gets no Check now, Check all or Scan', str_contains($b, 'alpha-pc') && !str_contains($b, 'value="clamav_status"') && !str_contains($b, 'value="clamav_status_all"') && !str_contains($b, 'value="clamav_scan"'));
// Only what a computer can do is offered: one that announces status checks but not scanning gets no Scan.
$m->query("UPDATE rmm_device_state SET capabilities_json = '[\"clamav:status\"]' WHERE device_id = 12");
[, , $cb] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=5', null, 'tess');
$ok('status only: Check now, no Scan', str_contains($cb, 'value="clamav_status"') && !str_contains($cb, 'value="clamav_scan"'));
$m->query("UPDATE rmm_device_state SET capabilities_json = '[\"clamav:status\",\"clamav:scan\"]' WHERE device_id = 12");
[, , $cb] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=5', null, 'tess');
$ok('status and scan: both', str_contains($cb, 'value="clamav_status"') && str_contains($cb, 'value="clamav_scan"'));
$m->query("UPDATE security_device_state SET installed_version = NULL WHERE device_id = 12");
[, , $cb] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=5', null, 'tess');
$ok('not installed: no Scan', str_contains($cb, 'value="clamav_status"') && !str_contains($cb, 'value="clamav_scan"'));
$m->query("UPDATE security_device_state SET installed_version = '1.4.1' WHERE device_id = 12");
$m->query("UPDATE rmm_device_state SET capabilities_json = '[]' WHERE device_id = 12");
[, , $cb] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=5', null, 'tess');
$ok('an agent that announces nothing: no Check now, Check all or Scan', !str_contains($cb, 'value="clamav_status') && !str_contains($cb, 'value="clamav_scan"'));
$m->query("UPDATE rmm_device_state SET capabilities_json = '[\"clamav:status\",\"clamav:scan\",\"clamav:quarantine\"]' WHERE device_id = 12");

// Five groups, counted once each: healthy, installed with a problem (alpha-pc above), not installed, never checked, agent needs an update.
$add = function (int $id, string $h, bool $can, ?string $ver, ?string $health) use ($m) {
    $m->query("INSERT INTO endpoint_agent_devices SET device_id = $id, install_id = UUID(), hostname = '$h', client_id = 5, link_state = 'linked', first_seen_at = NOW()");
    if ($can) { $m->query("INSERT INTO rmm_device_state SET device_id = $id, capabilities_json = '" . json_encode(['clamav:status']) . "'"); }
    if ($health !== null) { $v = $ver === null ? 'NULL' : "'$ver'"; $m->query("INSERT INTO security_device_state SET client_id = 5, device_id = $id, provider = 'clamav', installed_version = $v, service_health = '$health', signatures_updated_at = " . ($ver === null ? 'NULL' : 'UTC_TIMESTAMP()') . ", last_seen = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()"); }
};
$add(21, 'g-healthy', true, '1.4.1', 'ok'); $add(22, 'g-missing', true, null, 'unknown'); $add(23, 'g-unchecked', true, null, null); $add(24, 'g-old', false, null, null);
[, , $fb] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=5', null, 'tess');
$line = 'ClamAV is installed on 2 of 5 computers.</strong> <span class="text-muted">1 healthy · 1 installed with a problem · 1 not installed · 1 never checked · 1 needs an agent update';
$ok('ClamAV page: five groups, installed out of all computers', str_contains($fb, $line));
$ok('the tab badge is the installed count', str_contains($fb, '"security_clamav.php":2'));
$ok('installed computers are listed first', strpos($fb, 'alpha-pc') < strpos($fb, 'g-missing') && strpos($fb, 'g-healthy') < strpos($fb, 'g-missing'));
[, , $ov] = scratchHttp($app, 'GET', '/agent/security.php?client_id=5', null, 'tess');
$ok('Overview says the same numbers', str_contains($ov, $line));
$ok('Devices covered counts only computers a tool covers (2 of 5, not 3)', str_contains($ov, '>40%<') && str_contains($ov, '2 of 5'));
[, , $bv] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=6', null, 'ada');
$ok('counted per client: Beta Co is its own', str_contains($bv, 'ClamAV is installed on 1 of 1 computers.'));
$m->query("DELETE FROM security_device_state WHERE device_id BETWEEN 21 AND 24"); $m->query("DELETE FROM rmm_device_state WHERE device_id BETWEEN 21 AND 24"); $m->query("DELETE FROM endpoint_agent_devices WHERE device_id BETWEEN 21 AND 24");
// strip order: Overview, ClamAV, Threats, Quarantine, Findings (manifest order: overview 10, clamav 50, threats 60, quarantine 70, findings 90)
$ok('the strip follows the manifest order', (bool) preg_match('#rmm-group-tabs.*href="/agent/security.php".*href="/agent/security_clamav.php".*href="/agent/security_threats.php".*href="/agent/security_quarantine.php".*href="/agent/security_findings.php"#s', $b));

$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/security_clamav.php', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$act = fn (string $who, array $f) => scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrfOf($who), 'return' => '/agent/security_clamav.php'] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . '/agent/security_clamav.php']);
$jobs = fn () => (int) $m->query("SELECT COUNT(*) FROM clamav_job")->fetch_row()[0];
$act('vic', ['action' => 'clamav_status', 'client_id' => 5, 'device_id' => 12]);
$act('vic', ['action' => 'clamav_status_all', 'client_id' => 5]);
$ok('viewer cannot send a status check, one or all', $jobs() === 0);
$act('tess', ['action' => 'clamav_status', 'client_id' => 5, 'device_id' => 12]);
$ok('a technician can, and it queues one job', $jobs() === 1);
$act('vic', ['action' => 'clamav_scan', 'client_id' => 5, 'device_id' => 12, 'paths' => '/home']);
$ok('viewer cannot queue a scan', (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE type = 'clamav_scan'")->fetch_row()[0] === 0);
$act('tess', ['action' => 'clamav_status', 'client_id' => 6, 'device_id' => 13]);
$ok("technician cannot queue a job for a Beta computer", (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE client_id = 6")->fetch_row()[0] === 0);
$act('tess', ['action' => 'clamav_scan', 'client_id' => 6, 'device_id' => 13, 'paths' => '/srv']);
$ok('nor a scan', (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE client_id = 6")->fetch_row()[0] === 0);
$act('tess', ['action' => 'clamav_scan', 'client_id' => 5, 'device_id' => 12, 'paths' => "relative/path\n", 'recursive' => 1]);
$ok('a relative path is refused (nothing queued)', (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE type = 'clamav_scan'")->fetch_row()[0] === 0);
$act('tess', ['action' => 'clamav_scan', 'client_id' => 5, 'device_id' => 12, 'paths' => "/home\n/srv/data", 'recursive' => 1]);
$scan = (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE type = 'clamav_scan' AND client_id = 5 AND requested_by = $tech")->fetch_row()[0];
$ok('technician queues a scan of an Alpha computer (one job, by them)', $scan === 1);
$ok('the same scan twice does not queue a second', (function () use ($act, $m) { $act('tess', ['action' => 'clamav_scan', 'client_id' => 5, 'device_id' => 12, 'paths' => '/home']); return (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE type = 'clamav_scan'")->fetch_row()[0] === 1; })());

// quarantine
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_quarantine.php', null, 'tess');
$ok("technician: Quarantine lists Alpha's item, escapes the path, hides Beta ($st)", $st === 200 && str_contains($b, 'Eicar-Alpha') && str_contains($b, '&lt;b&gt;old&lt;/b&gt;') && !str_contains($b, '<b>old</b>') && !str_contains($b, 'Eicar-Beta'));
$ok('actions only on the item still in quarantine', substr_count($b, 'value="quarantine_restore"') === 2 && substr_count($b, 'value="quarantine_delete"') === 2);
[, , $b] = scratchHttp($app, 'GET', '/agent/security_quarantine.php?client_id=5&status=deleted', null, 'tess');
$ok('status filter', str_contains($b, 'Old-Alpha') && !str_contains($b, 'Eicar-Alpha'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_quarantine.php', null, 'vic');
$ok('viewer sees the records without actions', str_contains($b, 'Eicar-Alpha') && !str_contains($b, 'quarantine_restore'));
$itemA = (int) $m->query("SELECT id FROM clamav_quarantine WHERE threat = 'Eicar-Alpha'")->fetch_row()[0];
$itemB = (int) $m->query("SELECT id FROM clamav_quarantine WHERE threat = 'Eicar-Beta'")->fetch_row()[0];
$qj = fn () => (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE type = 'clamav_quarantine'")->fetch_row()[0];
$act('tess', ['action' => 'quarantine_restore', 'client_id' => 6, 'item_id' => $itemB]);
$act('tess', ['action' => 'quarantine_delete', 'client_id' => 5, 'item_id' => $itemB]);
$ok("technician cannot restore or delete a Beta item, directly or with Alpha's client id", $qj() === 0);
$act('vic', ['action' => 'quarantine_delete', 'client_id' => 5, 'item_id' => $itemA]);
$ok('viewer cannot delete', $qj() === 0);
$act('tess', ['action' => 'quarantine_restore', 'client_id' => 5, 'item_id' => $itemA]);
$ok('technician restores an Alpha item (one quarantine job)', $qj() === 1);
// switch off
$j = $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true]));
$m->query("UPDATE endpoint_agent_settings SET features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php', null, 'ada');
$ok("clamav off: the tab says switched off ($st)", in_array($st, [200, 403], true) && str_contains($b, 'ClamAV is switched off') && !str_contains($b, 'alpha-pc'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_quarantine.php', null, 'ada');
$ok('clamav off: Quarantine says switched off', str_contains($b, 'switched off') && !str_contains($b, 'Eicar-Alpha'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
