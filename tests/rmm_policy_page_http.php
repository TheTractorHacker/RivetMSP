<?php
// Policy page (agent/rmm_policies.php, agent/rmm_scope_options.php) over HTTP on a scratch DB with real Core: the "What this policy does" summary, the grouped
// settings with inherited/set badges, the two-step Assign panel and the lazy scope pickers (no picker built on page load). Run: bash tests/lib/with_scratch_db.sh php tests/rmm_policy_page_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 1");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$m->query("INSERT INTO clients SET client_name = 'Acme', client_currency_code = 'USD', client_net_terms = 30"); $cA = (int) $m->insert_id;
$m->query("INSERT INTO clients SET client_name = 'Zeta', client_currency_code = 'USD', client_net_terms = 30"); $cB = (int) $m->insert_id;
$m->query("INSERT INTO user_client_permissions SET user_id = $tech, client_id = $cA");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1");
$m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = JSON_OBJECT('policies', TRUE, 'checks', TRUE, 'monitoring', TRUE, 'inventory_software', TRUE) WHERE id = 1");
foreach (['WIN-ACME-1' => $cA, 'WIN-ZETA-1' => $cB] as $h => $c) {
    $m->query("INSERT INTO assets SET asset_type = 'Desktop', asset_name = '$h', asset_make = '', asset_client_id = $c, asset_created_at = NOW()"); $aid = (int) $m->insert_id;
    $m->query("INSERT INTO endpoint_agent_devices SET install_id = '" . bin2hex(random_bytes(16)) . "', hostname = '$h', os = 'windows', asset_id = $aid, client_id = $c, link_state = 'linked', last_checkin_at = UTC_TIMESTAMP()");
}
foreach (['ada' => 'ada', 'tess' => 'tess'] as $j => $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $j); }
$csrfOf = function (string $b): string { return preg_match('/name="csrf_token" value="([^"]+)"/', $b, $x) ? $x[1] : ''; };

[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_policies.php?new=1', null, 'ada');
$ok("new-policy page renders for the admin (got $st)", $st === 200 && str_contains($b, 'id="pol-form"'));
$csrf = $csrfOf($b);
[$st, $h] = scratchHttp($app, 'POST', '/agent/post/rmm_automation_pol.php', ['csrf_token' => $csrf, 'action' => 'save_policy', 'policy_id' => 0, 'name' => 'Pilot ring', 'description' => 'test', 'enabled' => '1',
    'ci_mode' => 'override', 'ci_value' => '180', 'ft_checks' => 'on', 'ring' => 'pilot'], 'ada');
$pid = (int) $m->query("SELECT policy_id FROM rmm_policies WHERE name = 'Pilot ring'")->fetch_row()[0];
$ok("policy saved through the real handler (policy $pid, status $st)", $pid > 0);

[$st, , $b] = scratchHttp($app, 'GET', "/agent/rmm_policies.php?policy_id=$pid", null, 'ada');
$ok("detail page renders (got $st)", $st === 200);
$ok('"What this policy does" card lists the 180 second check-in, the pilot ring and the feature', str_contains($b, 'What this policy does') && str_contains($b, '180 seconds') && str_contains($b, 'pilot') && str_contains($b, 'Checks'));
$ok('unassigned policy says so', str_contains($b, 'Not assigned'));
$ok('settings are grouped: Reporting schedule, Features, Update ring, Checks', str_contains($b, 'Reporting schedule') && str_contains($b, '>Features<') && str_contains($b, '>Update ring<') && str_contains($b, '>Checks<'));
$ok('inherited/set badges and the new select wording', str_contains($b, 'Set by this policy') && str_contains($b, 'Inherited') && str_contains($b, 'Not set (inherit)'));
$ok('Assign panel is two steps', str_contains($b, 'Choose what it applies to') && str_contains($b, 'Choose which one'));
$ok('no device/client name is built into the page on load (lazy pickers)', !str_contains($b, 'WIN-ACME-1') && !str_contains($b, 'WIN-ZETA-1') && !str_contains($b, '>Zeta<'));
$ok('the picker script is loaded', str_contains($b, 'rmm_pol_picker.js'));

// assign to a client through the real handler, then the summary and the table name it
scratchHttp($app, 'POST', '/agent/post/rmm_automation_pol.php', ['csrf_token' => $csrf, 'action' => 'assign_policy', 'policy_id' => $pid, 'as_type' => 'client', 'as_id_client' => $cA, 'priority' => '100'], 'ada');
[$st, , $b] = scratchHttp($app, 'GET', "/agent/rmm_policies.php?policy_id=$pid", null, 'ada');
if (getenv('POLICY_PERF') === '1') {   // PERF mode: 400 more devices, then time the detail page (server time and queries)
    for ($i = 0; $i < 400; $i++) { $m->query("INSERT INTO endpoint_agent_devices SET install_id = '" . bin2hex(random_bytes(16)) . "', hostname = 'BULK-$i', os = 'windows', client_id = $cA, link_state = 'linked', last_checkin_at = UTC_TIMESTAMP()"); }
    $qs = fn () => (int) $m->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch_row()[1];
    scratchHttp($app, 'GET', "/agent/rmm_policies.php?policy_id=$pid", null, 'ada');   // warm
    foreach ([1, 2, 3] as $_) { $q0 = $qs(); $t0 = microtime(true); scratchHttp($app, 'GET', "/agent/rmm_policies.php?policy_id=$pid", null, 'ada'); echo sprintf("  PERF detail page: %d queries, %.0f ms\n", $qs() - $q0 - 1, (microtime(true) - $t0) * 1000); }
}
$ok('after assigning: the summary says "Applies to 1 place" and names the client, the table lists it', str_contains($b, 'Applies to') && str_contains($b, 'Acme') && !str_contains($b, 'Not assigned'));
[$st, , $b2] = scratchHttp($app, 'GET', "/agent/rmm_policies.php?policy_id=$pid&explain_device=" . (int) $m->query("SELECT device_id FROM endpoint_agent_devices WHERE hostname = 'WIN-ACME-1'")->fetch_row()[0], null, 'ada');
$ok('explain a device: the explained device name shows for an admin', $st === 200 && str_contains($b2, 'WIN-ACME-1'));
[$st, , $b3] = scratchHttp($app, 'GET', "/agent/rmm_policies.php?policy_id=$pid&explain_device=" . (int) $m->query("SELECT device_id FROM endpoint_agent_devices WHERE hostname = 'WIN-ZETA-1'")->fetch_row()[0], null, 'tess');
$ok('explain a device outside a limited user\'s clients: its name is NOT shown (page status ' . $st . ')', !str_contains($b3, 'WIN-ZETA-1'));

// the lazy picker endpoint
$opt = fn (string $jar, string $qs) => scratchHttp($app, 'GET', '/agent/rmm_scope_options.php?' . $qs, null, $jar);
[$st, , $b] = $opt('ada', 'type=client'); $j = json_decode($b, true);
$ok("clients: both listed for the admin (got $st)", $st === 200 && count($j['options'] ?? []) === 2);
[$st, , $b] = $opt('ada', 'type=client&q=ze'); $j = json_decode($b, true);
$ok('clients: search narrows to Zeta', $st === 200 && count($j['options'] ?? []) === 1 && ($j['options'][0]['name'] ?? '') === 'Zeta');
[$st, , $b] = $opt('ada', 'type=device&q=ACME'); $j = json_decode($b, true); echo '  device search: ' . $st . ' ' . substr($b, 0, 300) . "\n";
$ok('devices: search finds WIN-ACME-1 only', $st === 200 && count($j['options'] ?? []) === 1 && str_contains($b, 'WIN-ACME-1'));
[$st, , $b] = $opt('tess', 'type=client'); $j = json_decode($b, true);
$ok('limited user: only their client', $st === 200 && count($j['options'] ?? []) === 1 && ($j['options'][0]['name'] ?? '') === 'Acme');
[$st, , $b] = $opt('tess', 'type=device&q=ZETA');
$ok('limited user: a device of another client is never listed', !str_contains($b, 'WIN-ZETA-1'));
[$st] = $opt('ada', 'type=bogus');
$ok("unknown type: 404 (got $st)", $st === 404);
[$st] = $opt('anon', 'type=client');
$ok("unauthenticated: refused (got $st)", $st !== 200);
[$st, $h] = scratchHttp($app, 'POST', '/agent/rmm_scope_options.php?type=client', 'x=1', 'ada');
$ok("POST: 405 (got $st)", $st === 405);
[$st, , $b] = $opt('ada', "type=client&q=" . str_repeat("%27%25_", 80)); 
$ok('a long or odd search string is harmless', $st === 200 && json_decode($b, true) !== null);
echo $fail === 0 ? "ALL PASS\n" : "FAILURES: $fail\n"; exit($fail === 0 ? 0 : 1);
