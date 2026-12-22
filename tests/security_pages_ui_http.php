<?php
// Security pages' layout (page explanation behind "?", plain finding titles, the agents table, tab order) and Security > Apps to update, over HTTP on a SCRATCH database.
// A person limited to one client must see no name, count or computer of another.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_pages_ui_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };

$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
$pw = 'Correct-Horse-9-Battery';
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
$q("INSERT INTO modules SET module_name = 'module_rmm', module_description = ''"); $mod = (int) $m->insert_id;
$q("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $q("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$q("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($tech, 5)");
foreach ([5 => 'Alpha Co', 6 => 'Zulu Secret'] as $c => $n) { $q("INSERT INTO clients SET client_id = $c, client_name = '$n', client_created_at = NOW()"); }
foreach ([[1, 5, 'alpha-pc'], [2, 6, 'zulu-pc'], [3, 6, 'zulu-srv']] as [$d, $c, $h]) { $q("INSERT INTO endpoint_agent_devices SET device_id = $d, install_id = UUID(), hostname = '$h', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); }
$patch = fn (int $d, int $c, string $u, string $title, string $sev, string $ver = '1.0') => $q("INSERT INTO rmm_patch_available SET device_id = $d, client_id = $c, update_id = '$u', title = '$title', kb = 'KB$u', kind = 'security', severity = '$sev', current_version = '$ver', status = 'available', first_seen_at = NOW(), last_seen_at = NOW()");
$patch(1, 5, '100', 'Shared cumulative update', 'critical', '1.0');
$patch(2, 6, '100', 'Shared cumulative update', 'critical', '9.9-zulu');
$patch(3, 6, '200', 'Zulu only update', 'important');
$patch(1, 5, '300', 'Alpha low update', 'low');
$f = fn (int $c, int $d, string $title) => $q("INSERT INTO security_finding SET client_id = $c, device_id = $d, provider = 'wazuh', external_id = UUID(), severity = 'critical', kind = 'vulnerability', title = '$title', first_seen = NOW(), last_seen = NOW(), status = 'open'");
$f(5, 1, '12 vulnerabilities (3 critical, 9 high) (Wazuh agent 007)');
$f(6, 2, '44 vulnerabilities (44 critical) (Wazuh agent 008)');
$q("UPDATE settings SET config_core_rmm_enabled = 1, config_enable_cron = 1");
$features = function (array $on) use ($m, $q, &$app): void { $q("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $m->real_escape_string(json_encode($on)) . "' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json'); };
$base = ['security_config' => true, 'security_providers' => true, 'wazuh' => true, 'clamav' => true];
$features($base + ['patching' => true]);
foreach (['ada', 'tess'] as $w) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$w@scratch.test", 'password' => $pw], $w); }
$get = fn (string $p, string $who = 'ada') => scratchHttp($app, 'GET', $p, null, $who);
$text = static fn (string $html): string => preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<script\b.*?<\/script>/s', '', $html)));

// ---- page head, tabs, titles
foreach (['security', 'security_findings', 'security_threats', 'security_agents', 'security_wazuh', 'security_clamav', 'security_quarantine', 'security_scans', 'security_apps'] as $p) {
    [$st, , $b] = $get("/agent/$p.php");
    $ok("$p: explanation behind a \"?\", none under the title ($st)", $st === 200 && str_contains($b, 'class="secx-about"') && str_contains($b, 'class="secx-about-pop"') && !str_contains($b, 'class="rmmx-sub"'));
}
[, , $b] = $get('/agent/security.php');
preg_match('/<ul class="nav nav-tabs mb-3 rmm-group-tabs".*?<\/ul>/s', $b, $tabs);
preg_match_all('/href="\/agent\/([a-z_]+)\.php"/', $tabs[0] ?? '', $order);
$ok('tabs: results first, setup last (' . implode(' ', $order[1]) . ')', $order[1] === ['security', 'security_apps', 'security_findings', 'security_threats', 'security_clamav', 'security_quarantine', 'security_scans', 'security_agents', 'security_wazuh']);
[, , $b] = $get('/agent/security_findings.php?client_id=5');
$ok('finding title: no agent number, the total then one chip per severity', !str_contains($b, 'Wazuh agent 007') && str_contains($b, '12 vulnerabilities<span class="secx-count-chips">') && str_contains($text($b), '3 critical') && str_contains($text($b), '9 high'));
[, , $b] = $get('/agent/security.php');
$ok('overview: no agent number either', !str_contains($b, 'Wazuh agent 0'));

// ---- Apps to update
[$st, , $b] = $get('/agent/security_apps.php');
$t = $text($b);
$ok("most urgent first ($st)", $st === 200 && strpos($t, 'Shared cumulative update') < strpos($t, 'Zulu only update') && strpos($t, 'Zulu only update') < strpos($t, 'Alpha low update'));
$ok('headline counts items, computers and critical ones', str_contains($t, '3 items need updating on 3 computers, 1 critical.'));
$ok('the computers are behind each row', str_contains($b, 'class="secx-hosts"') && str_contains($b, 'alpha-pc') && str_contains($b, 'zulu-srv') && str_contains($b, '9.9-zulu'));
foreach (['/agent/security_apps.php', '/agent/security_apps.php?client_id=6', '/agent/security_apps.php?client_id=0'] as $p) {
    [$st, , $b] = $get($p, 'tess');
    $t = $text($b);
    $ok("limited to Alpha Co: no name, computer, version or count of the other client ($p, $st)", $st === 200 && !preg_match('/zulu/i', $b) && str_contains($t, '2 items need updating on 1 computer, 1 critical.') && str_contains($b, 'alpha-pc'));
}
foreach (['security', 'security_findings', 'security_threats', 'security_agents', 'security_clamav', 'security_quarantine', 'security_scans'] as $p) {
    [, , $b] = $get("/agent/$p.php?client_id=6", 'tess');
    $ok("limited to Alpha Co: nothing of the other client on $p", !preg_match('/zulu|44 vulnerabilit/i', $b));
}
$features($base);
[$st, , $b] = $get('/agent/security_apps.php');
$ok("nothing feeds the list: says what to switch on, no empty table ($st)", $st === 200 && str_contains($b, 'Nothing can be listed yet') && !str_contains($b, 'sec-apps'));
$features(['security_config' => true]);
[, , $b] = $get('/agent/security_apps.php');
$ok('security providers off: the page says so and lists nothing', !str_contains($b, 'Shared cumulative update'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
