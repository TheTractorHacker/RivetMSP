<?php
// Navigation step 3: Assets is ONE sidebar entry (Active / Trash tabs) with a Source filter on the global list; limited users see only their clients; Trash needs module_support >= 3.
// Run: bash tests/lib/with_scratch_db.sh php tests/rmm_assets_nav_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $s) use ($m): int { if (!$m->query($s)) { fwrite(STDERR, $m->error . "\n$s\n"); exit(4); } return (int) $m->insert_id; };
$pw = 'Correct-Horse-9-Battery';
$q("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$mid = function (string $n) use ($m, $q): int { $r = $m->query("SELECT module_id FROM modules WHERE module_name = '$n' LIMIT 1")->fetch_row(); return $r ? (int) $r[0] : $q("INSERT INTO modules SET module_name = '$n', module_description = '$n'"); };
$mr = $mid('module_rmm'); $ms = $mid('module_support');
$m->query("DELETE FROM user_role_permissions WHERE user_role_id IN (2,4) AND module_id IN ($mr, $ms)");
// role 2 (technician): RMM view, assets level 2 (no Trash); role 4: assets level 3
$q("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mr, user_role_permission_level = 1");
$q("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $ms, user_role_permission_level = 2");
$q("INSERT INTO user_roles SET role_id = 4, role_name = 'Lead', role_is_admin = 0, role_description = ''");
$q("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $mr, user_role_permission_level = 1");
$q("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $ms, user_role_permission_level = 3");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$lead = scratchMkUser($app, 'Lee', 'lee@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 4 WHERE user_id = $lead");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1");
$m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = \x27{\"scripts\":true}\x27 WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
$c1 = $q("INSERT INTO clients SET client_name = 'Alpha Co', client_currency_code = 'USD', client_net_terms = 30");
$c2 = $q("INSERT INTO clients SET client_name = 'Beta Co', client_currency_code = 'USD', client_net_terms = 30");
$mk = fn (string $n, int $c) => $q("INSERT INTO assets SET asset_type = 'Desktop', asset_name = '$n', asset_make = '', asset_client_id = $c, asset_created_at = NOW()");
$aAgent = $mk('agent-pc', $c1); $aPlain = $mk('plain-pc', $c1); $aBeta = $mk('beta-pc', $c2);
$q("INSERT INTO endpoint_agent_devices SET install_id = '" . bin2hex(random_bytes(16)) . "', hostname = 'agent-pc', os = 'windows', asset_id = $aAgent, client_id = $c1, link_state = 'linked', last_checkin_at = UTC_TIMESTAMP()");
$m->query("INSERT INTO user_client_permissions SET user_id = $tech, client_id = $c1") || $m->query("INSERT INTO user_client_permissions SET user_id = $tech, client_id = $c1");
foreach (['ada', 'tess', 'lee'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
foreach (['ada','tess','lee'] as $n) { scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, $n); }   // writes the RMM state file the menu reads
$entry = fn (string $b, string $file) => (bool) preg_match('#<a href="/agent/' . preg_quote($file, '#') . '" class="dropdown-item#', $b);
$tabs = function (string $b): array { preg_match('#<ul class="nav nav-tabs mb-3 rmm-group-tabs".*?</ul>#s', $b, $x); preg_match_all('#<a class="nav-link[^"]*" href="/agent/([a-z_]+\.php)"#', $x[0] ?? '', $y); return $y[1]; };
$has = fn (string $b, string $n) => str_contains($b, $n);

[$st, , $b] = scratchHttp($app, 'GET', '/agent/assets.php', null, 'ada');
file_put_contents("/tmp/claude-1000/s/652625337247/scratchpad/assets_ada.html", $b);
$ok("admin: global Assets renders ($st)", $st === 200 && $has($b, 'agent-pc') && $has($b, 'plain-pc') && $has($b, 'beta-pc'));
[, , $bf] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'ada');
$ok('admin: Endpoints menu has ONE Assets entry (assets.php), no separate Asset Trash or vendor Assets entry', $entry($bf, 'assets.php') && !$entry($bf, 'asset_trash.php') && !$entry($bf, 'rmm_assets.php'));
$ok('admin: Active / Trash tabs', $tabs($b) === ['assets.php', 'asset_trash.php']);
$ok('admin: Source select offers Agent-managed and Unmanaged, not Vendor RMM (off)', $has($b, 'name="source"') && $has($b, 'Agent-managed') && $has($b, 'Unmanaged') && !$has($b, 'Vendor RMM'));
[, , $b] = scratchHttp($app, 'GET', '/agent/assets.php?source=agent', null, 'ada');
$ok('source=agent: only the agent-managed asset', $has($b, 'agent-pc') && !$has($b, 'plain-pc') && !$has($b, 'beta-pc'));
[, , $b] = scratchHttp($app, 'GET', '/agent/assets.php?source=unmanaged', null, 'ada');
$ok('source=unmanaged: the others', !$has($b, 'agent-pc') && $has($b, 'plain-pc') && $has($b, 'beta-pc'));
[$st, , $b] = scratchHttp($app, 'GET', '/agent/assets.php?source=bogus%27%20OR%201%3D1', null, 'ada');
$ok("unknown source is ignored (all assets, got $st)", $st === 200 && $has($b, 'agent-pc') && $has($b, 'plain-pc'));
$ok('vendor source is not accepted while vendor RMM is off', (function () use ($app, $has) { [, , $x] = scratchHttp($app, 'GET', '/agent/assets.php?source=vendor', null, 'ada'); return $has($x, 'agent-pc') && $has($x, 'plain-pc'); })());
$m->query("UPDATE settings SET config_module_enable_rmm = 1");
[, , $b] = scratchHttp($app, 'GET', '/agent/assets.php', null, 'ada');
$ok('vendor RMM on: Vendor RMM source offered', $has($b, 'Vendor RMM'));
$q("INSERT INTO rmm_integrations SET type = 'tactical_rmm', name = 'T', enabled = 1") ;
$m->query("UPDATE settings SET config_module_enable_rmm = 0");

[$st, , $b] = scratchHttp($app, 'GET', '/agent/asset_trash.php', null, 'ada');
$ok("admin: Trash page shows the same tabs, Trash active ($st)", $st === 200 && $tabs($b) === ['assets.php', 'asset_trash.php'] && $has($b, 'aria-current="page">Trash'));

// technician (level 2): sees only Alpha, no Trash tab, Trash page forbidden
[$st, , $b] = scratchHttp($app, 'GET', '/agent/assets.php', null, 'tess');
$ok("technician: global list renders ($st), Alpha only", $st === 200 && $has($b, 'agent-pc') && !$has($b, 'beta-pc'));
[, , $bf] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'tess');
$ok('technician: Assets entry, no Trash tab (module_support < 3), no strip with one tab', $entry($bf, 'assets.php') && $tabs($b) === []);
[$st, , $tb] = scratchHttp($app, 'GET', '/agent/asset_trash.php', null, 'tess');
$ok("technician: Trash page refused (Access denied, no trash list; status $st)", str_contains($tb, 'Access denied') && !str_contains($tb, 'id="assetTrash"'));
[, , $b] = scratchHttp($app, 'GET', '/agent/assets.php?source=unmanaged', null, 'tess');
$ok('technician: Source filter still respects the visible clients', $has($b, 'plain-pc') && !$has($b, 'beta-pc'));
// lead (level 3): Trash tab
[, , $b] = scratchHttp($app, 'GET', '/agent/assets.php', null, 'lee');
$ok('lead (module_support 3): Trash tab offered', $tabs($b) === ['assets.php', 'asset_trash.php']);
// per-client page unchanged: no strip
[$st, , $b] = scratchHttp($app, 'GET', "/agent/assets.php?client_id=$c1", null, 'ada');
$ok("per-client Assets page: no tab strip, still renders ($st)", $st === 200 && $tabs($b) === [] && $has($b, 'agent-pc'));
echo $fail ? "FAILURES: $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
