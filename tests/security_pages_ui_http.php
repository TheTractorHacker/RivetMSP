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
$patch(1, 5, 'libalpha', 'Alpha low update', 'low');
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
// ---- the computers behind a row, and approving it there
$q("UPDATE endpoint_agent_devices SET last_checkin_at = NOW() - INTERVAL 9 DAY WHERE device_id = 1");
[, , $b] = $get('/agent/security_apps.php');
$ok('computers link to the computer and say when it was last seen', str_contains($b, '/agent/rmm_agent_device.php?device_id=1#rmm-patches') && str_contains($text($b), 'last seen 9 d'));
preg_match('/<ul class="secx-hosts">.*?<\/ul>/s', $b, $list);
$ok('computers are sorted by client', strpos($list[0] ?? '', 'alpha-pc') !== false && strpos($list[0], 'alpha-pc') < strpos($list[0], 'zulu-pc'));
$ok('each system update can be approved from its row', str_contains($b, 'action="/agent/post/rmm_patch.php"') && str_contains($b, 'name="update_id" value="100"'));
$q("INSERT INTO user_roles SET role_id = 4, role_name = 'ViewOnly', role_is_admin = 0, role_description = ''");
$q("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $mod, user_role_permission_level = 1");
$view = scratchMkUser($app, 'Vic', 'vic@scratch.test', $pw); $q("UPDATE users SET user_role_id = 4 WHERE user_id = $view");
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'vic@scratch.test', 'password' => $pw], 'vic');
[, , $b] = $get('/agent/security_apps.php', 'vic');
$ok('a person who may only look gets no approve button', str_contains($b, 'Shared cumulative update') && !str_contains($b, 'name="update_id"') && !str_contains($b, 'Approve updates'));


// the row button approves exactly the computers its row counts: not a retired one, an archived client's, one without a client, or one that appeared since
preg_match('/name="csrf_token" value="([^"]+)"/', $get('/agent/security_apps.php')[2], $cc); $csrf = $cc[1] ?? '';
$q("INSERT INTO clients SET client_id = 7, client_name = 'Old Archived', client_created_at = NOW(), client_archived_at = NOW()");
foreach ([[10, 7, 'old-pc'], [11, 0, 'nobody-pc'], [12, 5, 'late-pc']] as [$d, $c, $h]) { $q("INSERT INTO endpoint_agent_devices SET device_id = $d, install_id = UUID(), hostname = '$h', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); }
foreach ([[10, 7], [11, 0]] as [$d, $c]) { $patch($d, $c, 'libalpha', 'Alpha low update', 'low'); }
$form = static function (string $html, string $u): array {
    preg_match_all('/<form method="post" action="\/agent\/post\/rmm_patch\.php".*?<\/form>/s', $html, $forms);
    foreach ($forms[0] as $f) {
        if (str_contains($f, 'name="update_id" value="' . $u . '"')) {
            preg_match_all('/name="([a-z_]+)" value="([^"]*)"/', $f, $in);
            preg_match('/data-rmm-confirm="([^"]*)"/', $f, $say);
            return [array_combine($in[1], $in[2]), html_entity_decode($say[1] ?? '')];
        }
    }
    return [[], ''];
};
$postAs = function (string $who, string $token, array $fields) use (&$app): string {
    return scratchHttp($app, 'POST', '/agent/post/rmm_patch.php', ['csrf_token' => $token] + $fields, $who, '127.0.0.1', ['Accept: application/json', 'Referer: ' . $app['base'] . '/agent/security_apps.php'])[2];
};
$approved = static fn (): array => array_map('intval', array_column($m->query("SELECT device_id FROM rmm_patch_available WHERE update_id = 'libalpha' AND status = 'approved' ORDER BY device_id")->fetch_all(MYSQLI_ASSOC), 'device_id'));
[$fields, $say] = $form($get('/agent/security_apps.php')[2], 'libalpha');
$ok("the dialog says how many computers, and that number is what is posted ($say)", str_contains($say, 'on 1 computer') && ($fields['devices'] ?? '') === '1' && str_contains($say, 'in every client you can see'));
$patch(12, 5, 'libalpha', 'Alpha low update', 'low');   // appears after the page was shown
$r = $postAs('ada', $csrf, $fields);
$ok('only the computers the dialog counted are approved (' . implode(',', $approved()) . ")", str_contains($r, '"success":true') && $approved() === [1]);
$q("UPDATE rmm_patch_available SET status = 'available' WHERE update_id = 'libalpha'");
// a posted computer that is not on the list for this person is never approved
$r = $postAs('ada', $csrf, ['devices' => '1,4,10,11'] + $fields);
$ok('posting other computers adds nothing', $approved() === [1]);
$q("UPDATE rmm_patch_available SET status = 'available' WHERE update_id = 'libalpha'");
[, $say] = $form($get('/agent/security_apps.php?client_id=5')[2], 'libalpha');
$ok('for one client the dialog names it', str_contains($say, 'on 2 computers') && str_contains($say, 'in Alpha Co'));
$q("DELETE FROM rmm_patch_available WHERE device_id = 12"); $q("DELETE FROM endpoint_agent_devices WHERE device_id = 12");
// computers that do not agree on what the update is: refused for all clients, as before
$q("UPDATE rmm_patch_available SET title = 'Something else' WHERE device_id = 2 AND update_id = '100'");
[$fields] = $form($get('/agent/security_apps.php')[2], '100');
$r = $postAs('ada', $csrf, $fields);
$ok('all clients, disagreeing reports: refused (' . substr($r, 0, 80) . ')', str_contains($r, '"success":false') && (int) $m->query("SELECT COUNT(*) FROM rmm_patch_available WHERE update_id = '100' AND status = 'approved'")->fetch_row()[0] === 0);
$q("UPDATE rmm_patch_available SET title = 'Shared cumulative update' WHERE device_id = 2 AND update_id = '100'");
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'vic@scratch.test', 'password' => $pw], 'vic2');
preg_match('/name="csrf_token" value="([^"]+)"/', $get('/agent/security_findings.php', 'vic2')[2], $vc);
$r = $postAs('vic2', $vc[1] ?? '', ['action' => 'approve_listed', 'update_id' => 'libalpha', 'client_id' => 0, 'devices' => '1']);
$ok('a person who may only look cannot approve', !str_contains($r, '"success":true') && $approved() === []);

$ok('on a phone the number says what it counts', str_contains($get('/agent/security_apps.php')[2], '<span class="d-md-none"> computers</span>'));

// ---- overview wording and colours
[, , $b] = $get('/agent/security.php');
$ok('zero counts are left out of the Wazuh line', !preg_match('/Wazuh on computers:[^.]*\b0 /', $text($b)));
$f(5, 1, 'x'); $q("UPDATE security_finding SET severity = 'high' WHERE title = 'x'");
$q("INSERT INTO security_integration SET client_id = 5, provider = 'wazuh', enabled = 1, settings_json = '{}', created_at = NOW(), updated_at = NOW()");
[, , $b] = $get('/agent/security_findings.php?client_id=5');
$ok('a High finding is orange, Critical stays red', str_contains($b, 'rmmx-pill-sev-high') && str_contains($b, 'text-bg-danger'));
[, , $b] = $get('/agent/security.php');
$ok('connections that never answered are grey, not green', (bool) preg_match('/rmmx-tone-neutral[^>]*>(?:(?!rmmx-kpi-label).)*?<[^>]*rmmx-kpi-value[^>]*>0\/\d/s', $b));

// ---- the number shown is the number of computers listed: a retired computer that still has a row is in neither
$q("INSERT INTO endpoint_agent_devices SET device_id = 4, install_id = UUID(), hostname = 'gone-pc', client_id = 5, link_state = 'linked', first_seen_at = NOW(), retired_at = NOW()");
$patch(4, 5, 'libalpha', 'Alpha low update', 'low');
$patch(4, 5, '400', 'Only on a retired computer', 'critical');
[, , $b] = $get('/agent/security_apps.php?client_id=5');
$t = $text($b);
$ok('a retired computer is not counted and a row with no computer left is not listed', str_contains($t, '2 items need updating on 1 computer, 1 critical.') && !str_contains($t, 'Only on a retired computer') && !str_contains($b, '<strong>2</strong>'));
// a name written with other case or spaces still finds its computers
$features($base + ['patching' => true, 'inventory_software' => true, 'vulnerability_scan' => true]);
$v = fn (int $d, string $name, string $adv) => $q("INSERT INTO rmm_vuln_finding SET device_id = $d, software_key = SHA1('$d$adv'), advisory_id = '$adv', software_name = '$name', installed_version = '1', severity = 'high', status = 'open', first_seen_at = NOW(), last_seen_at = NOW()");
$v(1, 'Zip Tool', 'CVE-1'); $v(2, 'zip tool ', 'CVE-2');
[, , $b] = $get('/agent/security_apps.php');
preg_match_all('/<span hidden>([^<]*)<\/span>/', $b, $hidden);
$ok('both computers are behind the one app', (bool) array_filter($hidden[1], static fn (string $h): bool => str_contains($h, 'alpha-pc') && str_contains($h, 'zulu-pc') && !str_contains($h, 'srv')) && substr_count($b, 'data-title="Zip Tool') + substr_count($b, 'data-title="zip tool') === 1);
// one computer at a time is only done for a few: past 50 single approvals nothing is started
for ($d = 101; $d <= 151; $d++) { $q("INSERT INTO endpoint_agent_devices SET device_id = $d, install_id = UUID(), hostname = 'bulk-$d', client_id = 5, link_state = 'linked', first_seen_at = NOW()"); $patch($d, 5, 'libbulk', 'Bulk update', 'low'); }
$q("INSERT INTO endpoint_agent_devices SET device_id = 200, install_id = UUID(), hostname = 'retired-bulk', client_id = 5, link_state = 'linked', first_seen_at = NOW(), retired_at = NOW()"); $patch(200, 5, 'libbulk', 'Bulk update', 'low');
$bulk = static fn () => (int) $m->query("SELECT COUNT(*) FROM rmm_patch_available WHERE update_id = 'libbulk' AND status = 'approved'")->fetch_row()[0];
[$fields] = $form($get('/agent/security_apps.php')[2], 'libbulk');
$r = $postAs('ada', $csrf, $fields);
$ok('all clients, 51 single approvals needed: nothing starts, says to choose a client (' . substr($r, 0, 100) . ')', str_contains($r, '"success":false') && str_contains($r, 'Choose a client') && $bulk() === 0);
[$fields] = $form($get('/agent/security_apps.php?client_id=5')[2], 'libbulk');
$r = $postAs('ada', $csrf, $fields);
$ok('one client: the retired computer that causes it is named', str_contains($r, '"success":false') && str_contains($r, 'retired-bulk') && $bulk() === 0);
$r = $postAs('ada', $csrf, ['devices' => implode(',', range(101, 150))] + $fields);
$ok('50 single approvals are still done', str_contains($r, '"success":true') && $bulk() === 50);
$q("DELETE FROM rmm_patch_available WHERE update_id = 'libbulk'"); $q("DELETE FROM endpoint_agent_devices WHERE device_id BETWEEN 101 AND 200");

// the same answer for everybody without the right, listed computer or not
$a1 = $postAs('vic2', $vc[1] ?? '', ['action' => 'approve_listed', 'update_id' => 'libalpha', 'client_id' => 0, 'devices' => '1']);
$a2 = $postAs('vic2', $vc[1] ?? '', ['action' => 'approve_listed', 'update_id' => 'libalpha', 'client_id' => 0, 'devices' => '999']);
$ok('without the right the answer does not depend on the computer', $a1 === $a2 && str_contains($a1, 'permission'));
// titles that differ only in case still disagree
$q("UPDATE rmm_patch_available SET title = 'SHARED cumulative update' WHERE device_id = 2 AND update_id = '100'");
[$fields] = $form($get('/agent/security_apps.php')[2], '100');
$r = $postAs('ada', $csrf, $fields);
$ok('a title differing only in case is a disagreement', str_contains($r, 'do not agree'));
$q("UPDATE rmm_patch_available SET title = 'Shared cumulative update' WHERE device_id = 2 AND update_id = '100'");
// with a second-person rule a second click makes no second request
$q("INSERT INTO rmm_patch_policies SET policy_id = 1, name = 'Two', settings_json = '{\"two_person\":{\"mode\":\"override\",\"value\":true}}', created_at = NOW(), updated_at = NOW()");
$q("INSERT INTO rmm_patch_assignments SET policy_id = 1, scope_type = 'global', scope_id = 0, created_at = NOW()");
$open = static fn () => (int) $m->query("SELECT COUNT(*) FROM rmm_approvals WHERE kind = 'patch'")->fetch_row()[0];
[$fields] = $form($get('/agent/security_apps.php?client_id=5')[2], 'libalpha');
$r = $postAs('ada', $csrf, $fields);
$ok('two-person rule: one request is made (' . substr($r, 0, 90) . ')', str_contains($r, 'Sent for approval') && $open() === 1);
$r = $postAs('ada', $csrf, $fields);
$ok('a second click makes none and says it is already waiting', str_contains($r, 'already waiting for a second person') && $open() === 1);
$q("DELETE FROM rmm_approvals"); $q("DELETE FROM rmm_patch_assignments"); $q("DELETE FROM rmm_patch_policies");
// 500 computers or more is not split by client around the second person
for ($d = 1001; $d <= 1500; $d++) { $c = $d <= 1250 ? 5 : 6; $q("INSERT INTO endpoint_agent_devices SET device_id = $d, install_id = UUID(), hostname = 'big-$d', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); $patch($d, $c, 'libbig', 'Big update', 'low'); }
[$fields] = $form($get('/agent/security_apps.php')[2], 'libbig');
$r = $postAs('ada', $csrf, $fields);
$ok('500 computers over two clients: nothing starts, points to Patch approvals (' . substr($r, 0, 100) . ')', str_contains($r, 'Patch approvals') && (int) $m->query("SELECT COUNT(*) FROM rmm_patch_available WHERE update_id = 'libbig' AND status = 'approved'")->fetch_row()[0] === 0);
$q("DELETE FROM rmm_patch_available WHERE update_id = 'libbig'"); $q("DELETE FROM endpoint_agent_devices WHERE device_id BETWEEN 1001 AND 1500");

// the list of vulnerable apps stops at 100: then the headline says "at least"
for ($i = 0; $i < 101; $i++) { $v(1, "App $i", "MANY-$i"); }
$t = $text($get('/agent/security_apps.php')[2]);
$ok('at 100 vulnerable apps: "at least"', preg_match('/At least \d+ items need updating on at least \d+ computer/', $t) === 1);
$q("DELETE FROM rmm_vuln_finding WHERE advisory_id LIKE 'MANY-%'");

$features($base);
[$st, , $b] = $get('/agent/security_apps.php');
$ok("nothing feeds the list: says what to switch on, no empty table ($st)", $st === 200 && str_contains($b, 'Nothing can be listed yet') && !str_contains($b, 'sec-apps'));
$features(['security_config' => true]);
[, , $b] = $get('/agent/security_apps.php');
$ok('security providers off: the page says so and lists nothing', !str_contains($b, 'Shared cumulative update'));
// a list that reached its limit says "at least", and keeps a row whose computers were all past the limit
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/includes/security_apps.php';
$item = static fn (string $k, int $n): array => ['source' => 'updates', 'key' => $k, 'name' => $k, 'ref' => '', 'rank' => 1, 'exploited' => false, 'computers' => $n, 'reboot' => false];
$rows = rivetSecAppsRows([$item('a', 9), $item('b', 7)], ['by' => ['updates|a' => [1 => ['hostname' => 'x']]], 'cut' => ['updates' => true]]);
$by = array_column($rows, null, 'key');
$ok('past the limit: "at least" what was found, else the source\'s own number', $by['a']['computers'] === 1 && $by['a']['atleast'] && $by['b']['computers'] === 7 && !$by['b']['atleast']);
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
