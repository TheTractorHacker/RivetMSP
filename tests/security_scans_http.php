<?php
// Security ClamAV and Quarantine tabs: real pages and handler over HTTP on a SCRATCH database, two clients.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_scans_http.php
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
$m->query("INSERT INTO rmm_device_state SET device_id = 12, platform = 'linux', capabilities_json = '" . json_encode(['clamav:status', 'clamav:scan', 'clamav:quarantine', 'clamav:verified']) . "'");
$q = fn (int $c, int $d, string $item, string $threat, string $path, string $st = 'quarantined') => $m->query("INSERT INTO clamav_quarantine SET client_id = $c, device_id = $d, item_id = '$item', original_path = '" . $m->real_escape_string($path) . "', sha256 = '" . str_repeat('a', 64) . "', size_bytes = 2048, threat = '" . $m->real_escape_string($threat) . "', status = '$st', quarantined_at = NOW()");
$q(5, 12, str_repeat('1', 32), 'Eicar-Alpha', '/home/a/eicar.com');
$q(5, 12, str_repeat('2', 32), 'Old-Alpha', '/home/a/<b>old</b>.bin', 'deleted');
$q(6, 13, str_repeat('3', 32), 'Eicar-Beta', '/srv/beta.exe');
foreach (['ada', 'tess', 'vic'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php', null, 'tess');
$ok("technician: ClamAV tab lists Alpha's computer with version, state and stale signatures ($st)", $st === 200 && str_contains($b, 'alpha-pc') && str_contains($b, '1.4.1') && str_contains($b, 'Degraded') && str_contains($b, 'Stale'));
$ok('technician: nothing of Beta (computer, version)', !str_contains($b, 'beta-pc') && !str_contains($b, '9.9.9-beta'));
$ok('technician (RMM 2) gets Check now and Scan', str_contains($b, 'value="clamav_status"') && str_contains($b, 'value="clamav_scan"'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=6', null, 'tess');
$ok('asking for Beta Co shows Alpha, never Beta', !str_contains($b, 'beta-pc') && !str_contains($b, '9.9.9-beta'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php?client_id=6', null, 'ada');
$ok('admin sees Beta Co', str_contains($b, 'beta-pc') && str_contains($b, '9.9.9-beta'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php', null, 'vic');
$ok('viewer sees the list and gets no Check now or Scan', str_contains($b, 'alpha-pc') && !str_contains($b, 'value="clamav_status"') && !str_contains($b, 'value="clamav_scan"'));
// strip order: Overview, ClamAV, Threats, Quarantine, Findings (manifest order: overview 10, clamav 50, threats 60, quarantine 70, findings 90)
$ok('the strip follows the manifest order', (bool) preg_match('#rmm-group-tabs.*href="/agent/security.php".*href="/agent/security_clamav.php".*href="/agent/security_threats.php".*href="/agent/security_quarantine.php".*href="/agent/security_findings.php"#s', $b));

$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/security_findings.php', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$act = fn (string $who, array $f) => scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrfOf($who), 'return' => '/agent/security_findings.php?client_id=5'] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . '/agent/security_findings.php', 'Accept: application/json']);
$path = '/home/a/eicar.com'; $threat = 'Eicar-Test-Signature';
$ext = 'ca:' . sha1("12|$path|$threat");
$m->query("INSERT INTO security_finding SET client_id = 5, device_id = 12, provider = 'clamav', external_id = '$ext', severity = 'critical', kind = 'threat', title = '" . $m->real_escape_string("$threat in $path") . "', status = 'open', first_seen = NOW(), last_seen = NOW()");
$fid = (int) $m->insert_id;
$m->query("INSERT INTO security_finding SET client_id = 5, device_id = 12, provider = 'wazuh', external_id = 'w1', severity = 'high', kind = 'vulnerability', title = 'CVE x', status = 'open', first_seen = NOW(), last_seen = NOW()");
$wid = (int) $m->insert_id;
$m->query("INSERT INTO security_finding SET client_id = 6, device_id = 13, provider = 'clamav', external_id = 'ca:other', severity = 'critical', kind = 'threat', title = 'X in /srv/x', status = 'open', first_seen = NOW(), last_seen = NOW()");
$bid = (int) $m->insert_id;
[, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php?client_id=5', null, 'tess');
$ok('technician: Quarantine on the ClamAV finding only', substr_count($b, 'value="finding_quarantine"') === 2);
[, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php?client_id=5', null, 'vic');
$ok('viewer: no Quarantine button', !str_contains($b, 'finding_quarantine'));
$m->query("UPDATE rmm_device_state SET capabilities_json = '" . json_encode(['clamav:status', 'clamav:scan', 'clamav:quarantine']) . "' WHERE device_id = 12");
[, , $b] = scratchHttp($app, 'GET', '/agent/security_findings.php?client_id=5', null, 'tess');
$ok('an agent without verified detections: no Quarantine button, and the reason is shown', substr_count($b, 'value="finding_quarantine"') === 0 && str_contains($b, 'Update this computer&#039;s agent to use quarantine.') && str_contains($b, 'Unverified'));
$m->query("UPDATE rmm_device_state SET capabilities_json = '" . json_encode(['clamav:status', 'clamav:scan', 'clamav:quarantine', 'clamav:verified']) . "' WHERE device_id = 12");
[, , $b] = $act('vic', ['action' => 'finding_quarantine', 'client_id' => 5, 'finding_id' => $fid]);
$ok('viewer cannot quarantine', str_contains($b, '"success":false') && (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE type = 'clamav_quarantine'")->fetch_row()[0] === 0);
[, , $b] = $act('tess', ['action' => 'finding_quarantine', 'client_id' => 5, 'finding_id' => $bid]);
$ok("another client's finding: refused, nothing queued", str_contains($b, '"success":false') && (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE type = 'clamav_quarantine'")->fetch_row()[0] === 0);
[, , $b] = $act('tess', ['action' => 'finding_quarantine', 'client_id' => 5, 'finding_id' => $wid]);
$ok("a Wazuh finding: refused", str_contains($b, '"success":false') && (int) $m->query("SELECT COUNT(*) FROM clamav_job WHERE type = 'clamav_quarantine'")->fetch_row()[0] === 0);
[, , $b] = $act('tess', ['action' => 'finding_quarantine', 'client_id' => 5, 'finding_id' => $fid, 'path' => '/etc/passwd']);
$ok('technician queues it (' . trim(substr($b, 0, 90)) . ')', str_contains($b, '"success":true'));
$qj = $m->query("SELECT ref_id, device_id FROM clamav_job WHERE type = 'clamav_quarantine'")->fetch_all(MYSQLI_ASSOC);
$ok('one quarantine job queued for the finding\'s computer (the handler sends only client_id)', count($qj) === 1 && (int) $qj[0]['device_id'] === 12);
// Scan history
$act('tess', ['action' => 'clamav_scan', 'client_id' => 5, 'device_id' => 12, 'paths' => '/home', 'recursive' => 1]);
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_scans.php?client_id=5', null, 'tess');
$ok("scan history lists the requests with the computer ($st)", $st === 200 && str_contains($b, 'alpha-pc') && str_contains($b, 'Scan') && str_contains($b, 'Quarantine'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_scans.php?client_id=5&kind=scan', null, 'tess');
$ok('kind filter', str_contains($b, 'alpha-pc') && !str_contains($b, '<td>Quarantine</td>'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_scans.php?client_id=6', null, 'tess');
$ok('out-of-scope client: Alpha only, no Beta computer', str_contains($b, 'Alpha Co') && !str_contains($b, 'beta-pc'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_scans.php?client_id=5&state=bogus&kind=%27%22%3Cx%3E&offset=abc', null, 'vic');
$ok('bogus filters are ignored, viewer reads', str_contains($b, 'alpha-pc') && !str_contains($b, '<x>'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_clamav.php', null, 'tess');
$ok('Scan history is a tab of the Security group', str_contains($b, 'security_scans.php'));
// A failed scan from last week is found under hundreds of newer automatic status checks.
$job = function (string $type, string $source, string $state, string $age) use ($m) {
    static $n = 0; $id = sprintf('00000000-0000-4000-8000-%012d', ++$n);
    $m->query("INSERT INTO endpoint_agent_jobs SET job_id = '$id', device_id = 12, type = '$type', state = '$state', created_at = UTC_TIMESTAMP() - INTERVAL $age");
    $m->query("INSERT INTO clamav_job SET job_id = '$id', client_id = 5, device_id = 12, type = '$type', source = '$source', created_at = UTC_TIMESTAMP() - INTERVAL $age");
};
$job('clamav_scan', 'manual', 'failed', '7 DAY');
for ($i = 0; $i < 230; $i++) { $job('clamav_status', 'schedule', 'succeeded', ($i + 1) . ' MINUTE'); }
$get = fn (string $q) => scratchHttp($app, 'GET', '/agent/security_scans.php?client_id=5' . $q, null, 'tess')[2];
$b = $get('');
$ok('automatic status checks are hidden by default, and the page says how many', str_contains($b, '230 automatic status checks are hidden') && str_contains($b, 'auto=1') && str_contains($b, '<td>Scan</td>'));
$b = $get('&kind=scan&state=failed');
$ok('the Result and Kind filters search everything, not one page', str_contains($b, '<td>Scan</td>') && str_contains($b, '>Failed<') && str_contains($b, '1 in all'));
$b = $get('&auto=1');
$ok('with the automatic ones shown there are Older links and the total', str_contains($b, 'offset=50') && str_contains($b, 'auto=1&amp;offset=50') && (bool) preg_match('/2[3-9]\d in all/', $b));
$b = $get('&auto=1&offset=200');
$ok('the oldest page reaches the week-old scan and links back', str_contains($b, '>Failed<') && str_contains($b, 'offset=150'));
$b = $get('&state=succeeded&auto=1');
$ok('paging carries the filters', str_contains($b, 'state=succeeded&amp;auto=1&amp;offset=50'));
$b = $get('&q=ALPHA&kind=scan&state=failed');
$ok('search by computer name is done by the server and keeps the other filters', str_contains($b, '1 in all') && str_contains($b, 'value="ALPHA"'));
$ok('a name that matches nothing says so', str_contains($get('&q=nomatch'), 'Nothing matches'));
$ok('a percent sign is a character, not a wildcard', str_contains($get('&q=%25&auto=1'), 'Nothing matches'));
$ok('paging carries the search', str_contains($get('&q=alpha&auto=1'), 'q=alpha&amp;auto=1&amp;offset=50'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
