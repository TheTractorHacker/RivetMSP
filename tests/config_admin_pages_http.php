<?php
// Configuration pages under Administration over HTTP on a SCRATCH database: admin guard, admin sidebar, old agent/ URLs redirect, the handler is admin-only, scope and switch.
// Run: bash tests/lib/with_scratch_db.sh php tests/config_admin_pages_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 4, role_name = 'ViewOnly', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 5, role_name = 'Lead', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO modules SET module_name = 'module_rmm_scripts', module_description = 'Scripts'"); $mods = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mods, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $mod, user_role_permission_level = 1");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 5, module_id = $mod, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 5, module_id = $mods, user_role_permission_level = 3");
foreach ([[5, 'Alpha Co'], [6, 'Beta Co']] as [$id, $n]) { $m->query("INSERT INTO clients SET client_id = $id, client_name = '$n', client_created_at = NOW()"); }
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$view = scratchMkUser($app, 'Vic', 'vic@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 4 WHERE user_id = $view");
$lead = scratchMkUser($app, 'Lee', 'lee@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 5 WHERE user_id = $lead");
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($tech, 5), ($view, 5), ($lead, 5)");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1, config_rmm_approve_scripts_lvl3 = 1");
$feat = fn (array $f) => $m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $m->real_escape_string(json_encode($f)) . "' WHERE id = 1") && @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
$feat(['security_config' => true, 'security_providers' => true, 'config_management' => true, 'clamav' => true]);

foreach (['ada', 'tess', 'vic', 'lee'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$act = function (string $who, array $f, string $page = 'config_profiles') use (&$app, $csrfOf) {
    return scratchHttp($app, 'POST', '/agent/post/config_mgmt.php', ['csrf_token' => $csrfOf($who), 'return' => "/admin/$page.php?client_id=5"] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . "/admin/$page.php", 'Accept: application/json']);
};
$good = '{"clamd.MaxThreads": 8}';
$pages = ['profiles', 'editor', 'revisions', 'approvals', 'deployments', 'drift'];
foreach ($pages as $p) {
    [$st, $hd] = [0, ''];
    [$st, $hd, $b] = scratchHttp($app, 'GET', "/agent/config_$p.php?client_id=5&profile_id=1", null, 'ada');
    $ok("old agent/config_$p.php redirects to /admin with the query ($st)", in_array($st, [301, 302], true) && str_contains((string) $hd, "/admin/config_$p.php?client_id=5&profile_id=1"));
    [$st, , $b] = scratchHttp($app, 'GET', "/admin/config_$p.php?client_id=5", null, 'ada');
    $ok("administrator opens Administration > Configuration: $p ($st)", $st === 200 && str_contains($b, 'nav-link-title">Settings') && str_contains($b, 'nav-link-title">Configuration<'));
    foreach (['tess', 'vic'] as $who) {
        [$st, , $b] = scratchHttp($app, 'GET', "/admin/config_$p.php?client_id=5", null, $who);
        $ok("$who (a technician or viewer) is refused on $p ($st)", $st === 403 || str_contains($b, 'admin access'));
    }
}
[, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php', null, 'ada');
$ok('the sidebar item is active, short and has a description', preg_match('~nav-link active"[^>]*title="[^"]+"[^>]*>\\s*<span class="nav-link-icon"><i class="fas fa-file-code"~', $b) === 1);
$ok('the page has its one-line description', str_contains($b, 'A profile is the configuration of a security tool'));
[, , $b] = $act('ada', ['action' => 'config_profile_create', 'client_id' => 5, 'name' => 'Base <b>', 'provider' => 'clamav', 'body' => $good]);
$ok('administrator creates a draft (' . trim(substr($b, 0, 100)) . ')', str_contains($b, '"success":true'));
$pid = (int) ($m->query("SELECT id FROM security_config_profile WHERE client_id = 5 LIMIT 1")->fetch_row()[0] ?? 0);
$ok('profile stored', $pid > 0);
[, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php?client_id=5', null, 'ada');
$ok('list shows it, name escaped, editor link under /admin', str_contains($b, 'Base &lt;b&gt;') && !str_contains($b, 'Base <b>') && str_contains($b, '/admin/config_editor.php'));
[, , $b] = $act('ada', ['action' => 'config_profile_publish', 'client_id' => 5, 'profile_id' => $pid], 'config_editor');
$ok('super admin publish needs no approval', str_contains($b, '"success":true'));
foreach (['tess', 'vic'] as $who) {
    [, , $b] = $act($who, ['action' => 'config_profile_create', 'client_id' => 5, 'name' => 'N', 'provider' => 'clamav', 'body' => $good]);
    $ok("$who cannot post to the handler", str_contains($b, '"success":false') && (int) $m->query("SELECT COUNT(*) FROM security_config_profile WHERE name = 'N'")->fetch_row()[0] === 0);
}
[, , $b] = $act('ada', ['action' => 'nope', 'client_id' => 5]);
$ok('unknown action refused', str_contains($b, '"success":false'));
[, , $b] = $act('ada', ['action' => 'config_profile_delete', 'client_id' => 5, 'profile_id' => $pid]);
$ok('administrator deletes the profile', str_contains($b, '"success":true'));
[$st, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php?client_id=5', null, 'lee');
$ok("a manager is let in ($st)", $st === 200 && str_contains($b, 'nav-link-title">Configuration<'));
$feat(['security_config' => true, 'security_providers' => true]);
[$st, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php', null, 'ada');
$ok("config_management off: switched-off notice ($st)", str_contains($b, 'switched off'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
