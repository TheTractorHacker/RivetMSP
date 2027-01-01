<?php
// Link, a rebuilt manager (held), accept, Restore and Unlink through the real pages and handler, against RivetCore's FakeWazuhServer. SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_wazuh_flow_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
$one = fn (string $sql) => $m->query($sql)->fetch_row()[0] ?? null;
// the manager: ten agents named pc1..pc10; "registered" is what a rebuilt manager changes
$state = $app['dir'] . '/.fake_wazuh.json';
$fleet = static fn (string $registered, string $first = 'pc1', bool $dc = false): string => json_encode(['registered' => $registered, 'first' => $first, 'dc' => $dc]);
file_put_contents($state, $fleet('2026-01-01T00:00:00Z'));
file_put_contents($app['dir'] . '/config.php', "\nrequire_once __DIR__ . '/vendor/autoload.php';\n\$f = json_decode((string) file_get_contents(__DIR__ . '/.fake_wazuh.json'), true);\n"
    . "\$w = new \\RivetCore\\Testing\\FakeWazuhServer();\nfor (\$i = 1; \$i <= 10; \$i++) { \$w->addAgent(sprintf('%03d', \$i), \$i === 1 ? \$f['first'] : 'pc' . \$i, '10.0.0.' . \$i, 'active', 'Wazuh v5.0.0', ['default'], \$f['registered']); }\n"
    . "if (\$f['dc']) { foreach ([11] as \$i) { \$w->addAgent(sprintf('%03d', \$i), 'dc01', '10.0.1.' . \$i, 'active', 'Wazuh v5.0.0', ['default'], \$f['registered']); } }\n\$w->addVulnerability('001', 'Critical')->addFimFile('002');\n\$GLOBALS['rivet_test_wazuh_transport'] = \$w;\n", FILE_APPEND);
$pw = 'Correct-Horse-9-Battery';
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $q("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$q("INSERT INTO clients SET client_id = 5, client_name = 'Alpha Co', client_created_at = NOW()");
for ($i = 1; $i <= 10; $i++) { $q("INSERT INTO endpoint_agent_devices SET device_id = " . (100 + $i) . ", install_id = UUID(), hostname = 'pc$i', client_id = 5, link_state = 'linked', first_seen_at = NOW()"); }
$q("UPDATE settings SET config_core_rmm_enabled = 1, config_enable_cron = 1");
$q("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true, 'wazuh' => true])) . "' WHERE id = 1");
@unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'ada@scratch.test', 'password' => $pw], 'ada');
$conn = '/admin/settings_security_connections.php?client_id=0';
$get = fn (string $p) => scratchHttp($app, 'GET', $p, null, 'ada')[2];
preg_match('/name="csrf_token" value="([^"]+)"/', $get($conn), $cc); $csrf = $cc[1] ?? '';
$act = function (array $f) use (&$app, $csrf): string { return scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrf, 'return' => '/agent/security_wazuh.php'] + $f, 'ada', '127.0.0.1', ['Accept: application/json', 'Referer: ' . $app['base'] . '/agent/security_wazuh.php'])[2]; };
$sync = function () use ($q, $act): string { $q("DELETE FROM security_job_run"); return $act(['action' => 'wazuh_sync_now', 'client_id' => 0]); };
$links = fn (string $where = '1') => (int) $one("SELECT COUNT(*) FROM security_wazuh_link WHERE $where");

$x = $act(['action' => 'save_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0, 'enabled' => 1, 'manager_url' => 'https://wazuh.example.test:55000', 'api_user' => 'wazuh-wui', 'secret_api_password' => 'api-pass',
    'indexer_url' => 'https://wazuh.example.test:9200', 'indexer_user' => 'admin', 'secret_indexer_password' => 'idx-pass']);
$ok("connection saved ($x)", str_contains($x, '"success":true'));
$x = $sync();
$ok("first sync ($x)", str_contains($x, '"success":true') && $links() === 0 && (int) $one('SELECT COUNT(*) FROM security_wazuh_suggestion') === 10);
// Link
foreach ($m->query('SELECT id FROM security_wazuh_suggestion')->fetch_all() as [$id]) { $x = $act(['action' => 'wazuh_suggestion_confirm', 'suggestion_id' => $id]); }
$ok("Link: all ten confirmed ($x)", $links() === 10);
$x = $sync();
$found = (int) $one("SELECT COUNT(*) FROM security_finding WHERE provider = 'wazuh' AND status = 'open' AND suspended_at IS NULL");
$ok("findings imported after linking ($found; $x)", $found === 2);
// a rebuilt manager: every agent registered anew
file_put_contents($state, $fleet('2026-12-01T00:00:00Z'));
$x = $sync();
$ok("rebuilt manager: held and nothing imported ($x)", str_contains($x, 'restored or rebuilt') && (string) $one('SELECT hold_reason FROM security_wazuh_sync_state WHERE client_id = 0') !== '');
$ok('the warning with the accept button is shown', str_contains($get('/agent/security.php'), 'value="wazuh_accept_rebuild"'));
// while it is held, a client's own computers wait: counted on the card and in the answer of its sync, and a group change says why it is refused
$q("DELETE FROM security_job_run");
$x = $act(['action' => 'wazuh_sync_now', 'client_id' => 5]);
$ok("client sync while held: the computers wait for a full sync ($x)", str_contains($x, '10 computers are waiting for a full sync'));
$ok('the sync card says so', str_contains($get('/agent/security_wazuh.php?client_id=5'), '10 computers are waiting for a full sync'));
$x = $act(['action' => 'wazuh_group_assign', 'client_id' => 5, 'device_id' => 101, 'group' => 'default']);
$ok("adding a waiting computer to a group is refused with the reason ($x)", str_contains($x, 'It waits for a full sync'));
$x = $act(['action' => 'wazuh_accept_rebuild', 'client_id' => 0]);
$ok("accept: same names are taken over ($x)", str_contains($x, '"success":true') && str_contains($x, '10 links taken over') && $links('suspended_at IS NULL') === 10 && !str_contains($get('/agent/security.php'), 'value="wazuh_accept_rebuild"'));
$q("DELETE FROM security_job_run");
$x = $act(['action' => 'wazuh_sync_now', 'client_id' => 5]);
$ok("nothing waits after the accept ($x)", !str_contains($x, 'waiting for a full sync') && !str_contains($get('/agent/security_wazuh.php?client_id=5'), 'waiting for a full sync'));
// one agent is no longer the computer it was: it is hidden, and Restore brings it back
$q("UPDATE security_wazuh_link SET suspended_at = UTC_TIMESTAMP(), suspended_reason = 'identity' WHERE device_id = 101");
$q("UPDATE security_finding SET suspended_at = UTC_TIMESTAMP() WHERE device_id = 101 AND provider = 'wazuh'");
$ok('hidden: its finding is not listed', !str_contains($get('/agent/security_findings.php?client_id=5'), 'pc1</'));
$x = $act(['action' => 'wazuh_link_restore', 'client_id' => 5, 'device_id' => 101]);
$ok("Restore: link and finding are back ($x)", str_contains($x, '"success":true') && $links('device_id = 101 AND suspended_at IS NULL') === 1 && (int) $one("SELECT COUNT(*) FROM security_finding WHERE device_id = 101 AND suspended_at IS NULL") === 1);
// Unlink, then link again from the turned-down pair
$x = $act(['action' => 'wazuh_unlink', 'client_id' => 5, 'device_id' => 101]);
$ok("Unlink ($x)", str_contains($x, '"success":true') && $links('device_id = 101') === 0);
$sync();
$ok('a sync does not link it again', $links('device_id = 101') === 0);
$id = (int) $one("SELECT id FROM security_wazuh_suggestion WHERE device_id = 101 AND state = 'rejected'");
$ok('the pair is listed as unlinked', $id > 0 && str_contains($get("$conn&view=suggestions"), 'Turned down'));
$x = $act(['action' => 'wazuh_suggestion_confirm', 'suggestion_id' => $id]);
$ok("and can be linked again ($x)", str_contains($x, '"success":true') && $links('device_id = 101') === 1);
// another computer has the agent's id now: restore is refused and nothing changes; a person links it by hand
$hide = function (int $dev) use ($q): void { $q("UPDATE security_wazuh_link SET suspended_at = UTC_TIMESTAMP(), suspended_reason = 'identity' WHERE device_id = $dev"); };
file_put_contents($state, $fleet('2026-12-01T00:00:00Z', 'other-pc'));
$hide(101);
$b = $get("$conn&view=hidden");
$ok('hidden link: the stored name and the current agent side by side, marked as another computer', str_contains($b, 'other-pc') && str_contains($b, 'This agent is a different computer now') && str_contains($b, 'value="wazuh_link_by_hand"') && str_contains($b, 'Client: Alpha Co. Computer: pc1.') && str_contains($b, 'Now agent 001 is other-pc (10.0.0.1)'));
$x = $act(['action' => 'wazuh_link_restore', 'client_id' => 5, 'device_id' => 101]);
$ok("restore is refused with Core's reason and nothing changes ($x)", str_contains($x, '"success":false') && str_contains($x, 'not shown to be the same computer') && $links('device_id = 101 AND suspended_at IS NOT NULL') === 1);
$x = $act(['action' => 'wazuh_link_by_hand', 'client_id' => 5, 'device_id' => 101, 'agent_id' => '001']);
$ok("link by hand, and the answer names the agent ($x)", str_contains($x, '"success":true') && str_contains($x, 'other-pc (10.0.0.1)') && $links("device_id = 101 AND agent_id = '001' AND suspended_at IS NULL") === 1);
$b = $get('/admin/audit_trail.php?q=Wazuh');
$x = $act(['action' => 'wazuh_link_by_hand', 'client_id' => 5, 'device_id' => 101, 'agent_id' => '2']);
$ok("a linked computer is not linked again ($x)", str_contains($x, 'already linked') && $links("device_id = 101 AND agent_id = '001'") === 1);
$ok('both events have readable names in the audit trail', str_contains($b, 'Wazuh link refused') && str_contains($b, 'Wazuh link made by hand'));
// two clients, each with a computer called dc01 (a manager has one agent of a name): never matched alone, a person chooses
file_put_contents($state, $fleet('2026-12-01T00:00:00Z', 'other-pc', true));
$q("INSERT INTO clients SET client_id = 6, client_name = 'Beta Co', client_created_at = NOW()");
foreach ([111 => 5, 112 => 6] as $dev => $c) { $q("INSERT INTO endpoint_agent_devices SET device_id = $dev, install_id = UUID(), hostname = 'dc01', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); }
$sync();
$ok('one dc01 agent, a dc01 computer at two clients: nothing is linked on its own', $links('device_id IN (111, 112)') === 0);
$b = $get("$conn&view=suggestions");
$ok('the page says why, offers to link by hand, and has the form for any computer without a link', str_contains($b, 'two called dc01') && str_contains($b, 'value="wazuh_link_by_hand"') && str_contains($b, 'name="computer"') && str_contains($b, 'Beta Co - dc01'));
$x = $act(['action' => 'wazuh_link_by_hand', 'computer' => '6:112', 'agent_id' => 'abc']);
$ok("an agent id that is not a number is refused ($x)", str_contains($x, 'as a number'));
$x = $act(['action' => 'wazuh_link_by_hand', 'client_id' => 5, 'device_id' => 111, 'agent_id' => '011']);
$ok("a person links the one dc01 agent to the right client's computer ($x)", $links('device_id = 111 AND suspended_at IS NULL') === 1 && $links('device_id = 112') === 0);
$hide(111);
$x = $act(['action' => 'wazuh_link_restore', 'client_id' => 5, 'device_id' => 111]);
$ok("restoring a dc01 is refused ($x)", str_contains($x, '"success":false') && $links('device_id = 111 AND suspended_at IS NOT NULL') === 1);
$x = $act(['action' => 'wazuh_link_by_hand', 'client_id' => 5, 'device_id' => 111, 'agent_id' => '011']);
$ok("and linked by hand ($x)", str_contains($x, '"success":true') && $links('device_id = 111 AND suspended_at IS NULL') === 1);
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
