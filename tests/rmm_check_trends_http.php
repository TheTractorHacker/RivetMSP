<?php
// agent/rmm_check_trends.php over HTTP (real php -S scratch app, real RivetCore, scratch DB): the asset page's after-first-paint check trends.
// Unauthenticated, outside-the-user's-clients, no RMM permission, client-portal login, wrong method, bad/oversized key lists, and the happy path.
// Run: bash tests/lib/with_scratch_db.sh php tests/rmm_check_trends_http.php   (full schema)
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 4, role_name = 'NoRmm', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 1");   // Technician: RMM view
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);                                  // role 2, limited to client A below
$norm = scratchMkUser($app, 'Nora', 'nora@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 4 WHERE user_id = $norm");
$portal = scratchMkUser($app, 'Pia', 'pia@scratch.test', $pw, 2);                               // client-portal (module-only) login
$cA = 0; $m->query("INSERT INTO clients SET client_name = 'A', client_currency_code = 'USD', client_net_terms = 30"); $cA = (int) $m->insert_id;
$m->query("INSERT INTO clients SET client_name = 'B', client_currency_code = 'USD', client_net_terms = 30"); $cB = (int) $m->insert_id;
$m->query("INSERT INTO user_client_permissions SET user_id = $tech, client_id = $cA");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1"); $m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test' WHERE id = 1");
$dev = function (int $client, string $name) use ($m): int {
    $m->query("INSERT INTO assets SET asset_type = 'Desktop', asset_name = '$name', asset_make = '', asset_client_id = $client, asset_created_at = NOW()"); $aid = (int) $m->insert_id;
    $m->query("INSERT INTO endpoint_agent_devices SET install_id = '" . bin2hex(random_bytes(16)) . "', hostname = '$name', os = 'windows', asset_id = $aid, client_id = $client, link_state = 'linked', last_checkin_at = UTC_TIMESTAMP()");
    $did = (int) $m->insert_id;
    foreach (['a', 'b'] as $k) { $m->query("INSERT INTO endpoint_agent_checks SET device_id = $did, check_key = 'k$k', status = 'ok'"); for ($j = 0; $j < 10; $j++) { $m->query("INSERT INTO endpoint_agent_check_history SET device_id = $did, check_key = 'k$k', status = 'ok', detail = '', reported_at = UTC_TIMESTAMP() - INTERVAL $j HOUR"); } }
    return $did;
};
$dA = $dev($cA, 'devA'); $dB = $dev($cB, 'devB');
foreach (['ada' => 'ada', 'tess' => 'tess', 'nora' => 'nora', 'pia' => 'pia'] as $j => $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $j); }
$get = fn (string $jar, string $qs, string $method = 'GET') => scratchHttp($app, $method, '/agent/rmm_check_trends.php?' . $qs, null, $jar);
$q = fn (int $d) => "device_id=$d&keys[]=ka&keys[]=kb";

[$st, $h, $b] = $get('anon', $q($dA));
$ok("unauthenticated: refused, no data (got $st)", $st !== 200 && !str_contains($b, '"cells"'));
[$st, $h, $b] = $get('ada', $q($dA));
$j = json_decode($b, true);
$ok("admin, own-scope device: 200 success with a cell per key (got $st)", $st === 200 && ($j['success'] ?? false) === true && isset($j['cells']['ka'], $j['cells']['kb']));
[$st, , $b] = $get('tess', $q($dA));
$ok("limited user, device inside their client: 200 (got $st)", $st === 200);
[$st, , $b] = $get('tess', $q($dB));
$ok("limited user, device OUTSIDE their clients: 404, same as the asset page (got $st)", $st === 404 && !str_contains($b, '"cells"'));
[$st, , $b] = $get('tess', $q(999999));
$ok("limited user, device that does not exist: the same 404 (got $st)", $st === 404);
[$st, , $b] = $get('nora', $q($dA));
$ok("role without RMM permission: 404 (got $st)", $st === 404 && !str_contains($b, '"cells"'));
[$st, $h, $b] = $get('pia', $q($dA));
$ok("client-portal (module-only) login: refused, no data (got $st)", $st !== 200 && !str_contains($b, '"cells"'));
[$st, $h] = scratchHttp($app, 'POST', '/agent/rmm_check_trends.php?' . $q($dA), 'x=1', 'ada');
$ok("POST: 405 with Allow: GET (got $st)", $st === 405 && stripos($h, 'allow: get') !== false);
[$st] = $get('ada', "device_id=$dA");
$ok("no key list: 400 (got $st)", $st === 400);
[$st] = $get('ada', "device_id=$dA&keys=ka");
$ok("keys not an array: 400 (got $st)", $st === 400);
[$st] = $get('ada', "device_id=$dA&keys[][]=x");
$ok("a nested key: 400 (got $st)", $st === 400);
[$st] = $get('ada', "device_id=$dA&keys[]=");
$ok("an empty key: 400 (got $st)", $st === 400);
[$st] = $get('ada', "device_id=$dA&keys[]=" . str_repeat('x', 101));
$ok("a 101 character key: 400 (got $st)", $st === 400);
$many = ''; for ($i = 0; $i <= 20; $i++) { $many .= "&keys[]=k$i"; }
[$st] = $get('ada', "device_id=$dA$many");
$ok("more keys than the page ever asks for: 400 (got $st)", $st === 400);
[$st] = $get('ada', "device_id=abc&keys[]=ka");
$ok("a non-numeric device id: 404 (got $st)", $st === 404);
echo $fail === 0 ? "ALL PASS\n" : "FAILURES: $fail\n"; exit($fail === 0 ? 0 : 1);
