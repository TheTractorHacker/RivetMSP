<?php
// Security > Managed agents: the page's rendering (pure, with a synthetic view model: a manager cannot be reached from a scratch box) and the real page and handler
// over HTTP on a SCRATCH database (no connection, unreachable manager, scope, roles, switch off).
// Run: bash tests/lib/with_scratch_db.sh php tests/security_agents_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };

// ---- pure rendering
if (!function_exists('nullable_htmlentities')) { function nullable_htmlentities($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); } }
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/includes/rmm_ui.php';
require_once dirname(__DIR__) . '/includes/rmm_ui_render.php';
require_once dirname(__DIR__) . '/includes/rmm_automation.php';
require_once dirname(__DIR__) . '/includes/rmm_patch_ui.php';
require_once dirname(__DIR__) . '/includes/security_ui.php';
mysqli_report(MYSQLI_REPORT_OFF);
$pm = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$ctx = ['uid' => 1, 'name' => 'x', 'csrf' => 'tok', 'perm' => [], 'mysqli' => $pm];
$GLOBALS['csp_nonce'] = 'n';
$vm = ['error' => '', 'none' => false, 'client_id' => 5, 'capped' => false,
    'agents' => [['id' => '001', 'name' => 'web01 <i>', 'ip' => '10.0.0.5', 'status' => 'active', 'version' => 'Wazuh v5.0.0', 'groups' => ['default', 'srv'], 'os' => 'Ubuntu', 'last_keep_alive' => gmdate('c'), 'device_id' => 0],
        ['id' => '002', 'name' => 'old', 'ip' => '10.0.0.6', 'status' => 'disconnected', 'version' => '', 'groups' => [], 'os' => '', 'last_keep_alive' => null, 'device_id' => 0]],
    'groups' => [['name' => 'default', 'agent_count' => 2], ['name' => 'srv', 'agent_count' => 1]]];
$h = rivetSecAgentsPage($vm, $ctx, [5 => 'Alpha Co'], true, false);
$ok('agents render, names escaped, status pills, unlinked shown', str_contains($h, 'web01 &lt;i&gt;') && !str_contains($h, 'web01 <i>') && str_contains($h, 'Active') && str_contains($h, 'Disconnected') && substr_count($h, 'Not linked') === 2);
$ok('manage: the link button is there; no group editing without wazuh.manager.edit', str_contains($h, 'value="wazuh_sync"') && !str_contains($h, 'wazuh_group_create') && !str_contains($h, 'wazuh_group_assign'));
$h2 = rivetSecAgentsPage($vm, $ctx, [5 => 'Alpha Co'], false, true);
$ok('no manage: no link button; group creation offered with manager edit', !str_contains($h2, 'value="wazuh_sync"') && str_contains($h2, 'wazuh_group_create'));
$h3 = rivetSecAgentsPage(['none' => true] + $vm, $ctx, [5 => 'Alpha Co'], true, true);
$ok('no connection: points to the Wazuh tab', str_contains($h3, 'No Wazuh connection') && str_contains($h3, '/agent/security_wazuh.php?client_id=5'));
$h4 = rivetSecAgentsPage(['error' => 'The manager did not answer <x>'] + $vm, $ctx, [5 => 'Alpha Co'], true, true);
$ok('manager error is shown escaped', str_contains($h4, 'did not answer &lt;x&gt;'));

// ---- over HTTP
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
$j = $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true, 'wazuh' => true]));
$m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
foreach (['ada', 'tess', 'vic'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_agents.php', null, 'tess');
$ok("no connection yet: a friendly empty state, not an error ($st)", $st === 200 && str_contains($b, 'No Wazuh connection for this client'));
$m->query("INSERT INTO security_integration SET client_id = 5, provider = 'wazuh', enabled = 1, settings_json = '" . json_encode(['manager_url' => 'https://wazuh.invalid:55000', 'api_user' => 'u']) . "', created_at = NOW(), updated_at = NOW()");
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_agents.php', null, 'tess');
$ok("unreachable manager: one sentence, no stack, no URL query ($st)", $st === 200 && (str_contains($b, 'alert-danger') || str_contains($b, 'No Wazuh connection')) && !str_contains($b, 'Stack trace') && !str_contains($b, 'wazuh.invalid:55000/'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_agents.php?client_id=6', null, 'tess');
$ok('asking for Beta Co shows Alpha Co only', str_contains($b, 'Alpha Co') && !str_contains($b, 'Beta Co'));
$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/security_agents.php', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$act = fn (string $who, array $f) => scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrfOf($who), 'return' => '/agent/security_agents.php'] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . '/agent/security_agents.php', 'Accept: application/json']);
foreach (['vic' => 'viewer', 'tess' => 'technician (RMM 2: no wazuh.manager.edit)'] as $who => $label) {
    [$st, , $b] = $act($who, ['action' => 'wazuh_group_create', 'client_id' => 5, 'name' => 'servers']);
    $ok("$label cannot create a group (" . trim(substr($b, 0, 100)) . ')', str_contains($b, '"success":false'));
}
[, , $b] = $act('tess', ['action' => 'wazuh_sync', 'client_id' => 6]);
$ok('technician cannot sync a client outside their scope', str_contains($b, '"success":false'));
[, , $b] = $act('ada', ['action' => 'wazuh_group_create', 'client_id' => 5, 'name' => 'bad name; rm']);
$ok('an invalid group name is refused before any call', str_contains($b, '"success":false') && str_contains($b, 'letters, digits'));
[, , $b] = $act('ada', ['action' => 'wazuh_group_assign', 'client_id' => 5, 'device_id' => 0, 'group' => 'x']);
$ok('assign needs a computer', str_contains($b, '"success":false'));
$j = $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true]));
$m->query("UPDATE endpoint_agent_settings SET features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
[$st, , $b] = scratchHttp($app, 'GET', '/agent/security_agents.php', null, 'ada');
$ok("wazuh off: switched-off notice ($st)", str_contains($b, 'Wazuh is switched off'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
