<?php
// How often a Security page asks the Wazuh manager (RivetCore's FakeWazuhServer, every request counted). No page load may ask once per client. SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_provider_reads_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
const CLIENTS = 12;
$log = $app['dir'] . '/.wazuh_calls';
file_put_contents($app['dir'] . '/config.php', "\nrequire_once __DIR__ . '/vendor/autoload.php';\n\$w = new \\RivetCore\\Testing\\FakeWazuhServer();\n"
    . "for (\$i = 1; \$i <= " . CLIENTS . "; \$i++) { \$w->addAgent(sprintf('%03d', \$i), sprintf('pc%03d', \$i), '10.0.0.' . \$i, 'active', 'Wazuh v5.0.0', ['default', 'site' . \$i]); }\n"
    . "\$GLOBALS['rivet_test_wazuh_transport'] = new class(\$w, __DIR__ . '/.wazuh_calls') implements \\RivetCore\\Security\\Wazuh\\WazuhTransport {\n"
    . "    public function __construct(private \$w, private string \$log) {}\n"
    . "    public function send(\\RivetCore\\Security\\Wazuh\\WazuhRequest \$r): \\RivetCore\\Security\\Wazuh\\WazuhResponse { file_put_contents(\$this->log, (string) parse_url(\$r->url, PHP_URL_PATH) . \"\\n\", FILE_APPEND); return \$this->w->send(\$r); }\n};\n", FILE_APPEND);
$pw = 'Correct-Horse-9-Battery';
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
$q("INSERT INTO modules SET module_name = 'module_rmm', module_description = ''"); $mod = (int) $m->insert_id;
$q("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $q("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
for ($c = 1; $c <= CLIENTS; $c++) {
    $q("INSERT INTO clients SET client_id = $c, client_name = 'Client " . sprintf('%02d', $c) . "', client_created_at = NOW()");
    $q("INSERT INTO endpoint_agent_devices SET device_id = $c, install_id = UUID(), hostname = '" . sprintf('pc%03d', $c) . "', client_id = $c, link_state = 'linked', first_seen_at = NOW()");
}
$q("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($tech, 1)");
$q("UPDATE settings SET config_core_rmm_enabled = 1, config_enable_cron = 1");
$q("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true, 'wazuh' => true, 'clamav' => true])) . "' WHERE id = 1");
@unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
foreach (['ada', 'tess'] as $w) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$w@scratch.test", 'password' => $pw], $w); }
$conn = '/admin/settings_security_connections.php?client_id=0';
$get = fn (string $p, string $who = 'ada') => scratchHttp($app, 'GET', $p, null, $who);
preg_match('/name="csrf_token" value="([^"]+)"/', $get($conn)[2], $cc); $csrf = $cc[1] ?? '';
$post = function (array $f) use (&$app, $csrf, $conn): array { return scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrf, 'return' => $conn] + $f, 'ada', '127.0.0.1', ['Accept: application/json', 'Referer: ' . $app['base'] . $conn]); };
$ok('connection saved', str_contains($post(['action' => 'save_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0, 'enabled' => 1, 'manager_url' => 'https://wazuh.example.test:55000', 'api_user' => 'wazuh-wui', 'secret_api_password' => 'api-pass'])[2], '"success":true'));
$ok('synced', str_contains($post(['action' => 'wazuh_sync_now', 'client_id' => 0])[2], '"success":true'));
$ok('mapped one group', str_contains($post(['action' => 'wazuh_group_map', 'group' => 'site2', 'map_client' => 2])[2], '"success":true'));

foreach ([1, 7] as $c) {
    $id = (int) $m->query("SELECT id FROM security_wazuh_suggestion WHERE device_id = $c AND state = 'pending'")->fetch_row()[0];
    $ok("linked the computer of client $c", str_contains($post(['action' => 'wazuh_suggestion_confirm', 'suggestion_id' => $id])[2], '"success":true'));
}

// every page load, with its manager calls
$reads = function (string $path, string $who = 'ada') use ($get, $log): array {
    @unlink($log);
    [$status, , $body] = $get($path, $who);
    $calls = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [];

    return [$status, $body, count($calls), count(array_keys($calls, '/agents', true))];
};
$pages = ['/agent/security.php', '/agent/security_findings.php', '/agent/security_threats.php', '/agent/security_agents.php', '/agent/security_wazuh.php', '/agent/security_wazuh.php?client_id=0', '/agent/security_clamav.php',
    '/agent/security_quarantine.php', '/agent/security_scans.php', "$conn&view=connection", "$conn&view=suggestions", "$conn&view=hidden", "$conn&view=groups", "$conn&view=bulk"];
foreach ($pages as $p) {
    [$status, $body, $n, $agents] = $reads($p);
    echo "     $n manager calls ($agents agent list reads): $p\n";
    $ok("renders and does not ask once per client: $p ($status, $agents)", $status === 200 && $agents <= 2);
}
foreach (['/agent/security_agents.php?client_id=1', "$conn&view=suggestions"] as $p) {
    [, , , $agents] = $reads($p);
    $ok("one read of the agent list, not two: $p ($agents)", $agents === 1);
}
[, $body] = $reads('/agent/security_agents.php?client_id=1');
$ok('the groups of the linked agents are still offered and counted', str_contains($body, 'site1 <span class="opacity-75">1</span>') && str_contains($body, '<option value="site1">site1</option>') && !str_contains($body, 'site2'));
$ok('a group every client is in counts only this client\'s agents', str_contains($body, 'default <span class="opacity-75">1</span>'));
[, $body, $n] = $reads("$conn&view=groups");
$ok("the mapping view asks nothing on load ($n)", $n === 0);
$ok('it still suggests the mapped group, and offers to read the others', str_contains($body, '<option value="site2"></option>') && !str_contains($body, '<option value="site7"></option>') && str_contains($body, 'names=1'));
[, $body, $n] = $reads("$conn&view=groups&names=1");
$ok("on request the group names come from the manager ($n calls)", $n > 0 && str_contains($body, '<option value="site7"></option>'));
[, $body, $n] = $reads("$conn&view=groups&names=1", 'tess');
$ok("a technician limited to one client gets no name and causes no call ($n)", $n === 0 && !str_contains($body, 'site7') && !str_contains($body, 'Client 02'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
