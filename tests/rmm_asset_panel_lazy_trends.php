<?php
// Asset page (perf): the Checks card no longer reads every check's history while the page is built; it renders a placeholder per check and
// agent/rmm_check_trends.php fills the cells after first paint. Real RivetCore on a scratch DB: 20 checks with history on one device.
// Run: bash tests/lib/with_scratch_db.sh php tests/rmm_asset_panel_lazy_trends.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; chdir($root . '/scripts');
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$mysqli->query("SET SESSION sql_mode=''"); $GLOBALS['mysqli'] = $mysqli;
$config_app_name = 'T'; $config_base_url = 'localhost'; $config_timezone = 'UTC'; $session_ip = '127.0.0.1'; $session_user_agent = 't'; $session_name = 'T';
require_once $root . '/functions.php'; require_once $root . '/vendor/autoload.php'; require_once $root . '/includes/rmm_bootstrap.php'; require_once $root . '/includes/rmm_ui_render.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$q = function (string $s) use ($mysqli): int { if (!$mysqli->query($s)) { fwrite(STDERR, $mysqli->error . "\n$s\n"); exit(4); } return (int) $mysqli->insert_id; };
$role = $q("INSERT INTO user_roles SET role_name = 'A', role_is_admin = 1, role_description = ''");
$uid = $q("INSERT INTO users SET user_name = 'A', user_email = 'a@t.test', user_password = 'x', user_role_id = $role, user_status = 1");
$mysqli->query("INSERT INTO settings SET company_id = 1, config_core_rmm_enabled = 1") || $mysqli->query("UPDATE settings SET config_core_rmm_enabled = 1");
$GLOBALS['config_core_rmm_enabled'] = 1;
$mysqli->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test' WHERE id = 1");
$cid = $q("INSERT INTO clients SET client_name = 'C', client_currency_code = 'USD', client_net_terms = 30");
$aid = $q("INSERT INTO assets SET asset_type = 'Desktop', asset_name = 'perf-1', asset_make = '', asset_client_id = $cid, asset_created_at = NOW()");
$did = $q("INSERT INTO endpoint_agent_devices SET install_id = '" . bin2hex(random_bytes(16)) . "', hostname = 'perf-1', os = 'windows', asset_id = $aid, client_id = $cid, link_state = 'linked', last_checkin_at = UTC_TIMESTAMP()");
$mysqli->query("UPDATE endpoint_agent_settings SET features_json = JSON_SET(COALESCE(NULLIF(features_json,''),'{}'),'$.checks',true) WHERE id = 1");
for ($i = 1; $i <= 20; $i++) {
    $k = 'chk' . $i;
    $q("INSERT INTO endpoint_agent_checks SET device_id = $did, check_key = '$k', status = 'ok', detail = 'fine', last_reported_at = UTC_TIMESTAMP(), last_changed_at = UTC_TIMESTAMP()");
    for ($j = 0; $j < 50; $j++) { $mysqli->query("INSERT INTO endpoint_agent_check_history SET device_id = $did, check_key = '$k', status = '" . ($j % 7 === 0 ? 'fail' : 'ok') . "', detail = '', reported_at = UTC_TIMESTAMP() - INTERVAL " . ($j * 20) . " MINUTE"); }
}
echo '  settings=' . json_encode($mysqli->query('SELECT config_core_rmm_enabled FROM settings')->fetch_all()) . ' ea=' . json_encode($mysqli->query('SELECT id, enabled FROM endpoint_agent_settings')->fetch_all()) . ' err=' . $mysqli->error . "\n";
$rmm = rivetRmmModule($mysqli);
rivetRmmSyncState();   // the page does this too: the zero-database state file must agree with the database
echo '  state_dir=' . var_export(rivetRmmStateDir(), true) . ' module_enabled=' . var_export($rmm->enabled(), true) . ' rivetRmmEnabled=' . var_export(rivetRmmEnabled($mysqli), true) . "\n";
$days = (int) ($rmm->settings()->limits()['check_history_days'] ?? 0);
echo "  check_history_days = $days\n";
$qs = fn () => (int) $mysqli->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch_row()[1];
rivetRmmUiPanel($mysqli, $aid, $uid, $did, null, []);   // warm: module, settings, autoload
$q0 = $qs(); $t0 = microtime(true);
$vm = rivetRmmUiPanel($mysqli, $aid, $uid, $did, null, []);
$ms = (microtime(true) - $t0) * 1000; $nq = $qs() - $q0 - 1;
echo sprintf("  PERF panel build: %d queries, %.1f ms (20 checks x 50 history rows)\n", $nq, $ms);
$ok('panel built for the linked device', is_array($vm));
$ok('trend_keys lists the checks', is_array($vm['trend_keys'] ?? null) && ($days <= 0 || count($vm['trend_keys']) > 0));
$ok('no trends were read while building the page', empty($vm['trends']));
$html = rivetRmmUiChecksCard($vm);
$slots = substr_count($html, 'rmm-trend-slot');
$ok('Checks card carries one placeholder per trended check (or history is off)', $days <= 0 ? $slots === 0 : $slots === count($vm['trend_keys']) && $slots > 0);
if ($days > 0) {
    $read = $rmm->readModel(); $cells = 0;
    foreach (array_keys($vm['trend_keys']) as $key) { $cell = rivetRmmUiTrendCell($key, rivetRmmUiTrend($read->checkHistory($did, $key, 24, 200), time()), false); $cells += ($cell !== '' && !str_contains($cell, 'Loading')) ? 1 : 0; }
    $ok('the endpoint\'s read path (checkHistory + rivetRmmUiTrend + cell) renders a cell per key', $cells === count($vm['trend_keys']));
}
echo $fail === 0 ? "ALL PASS\n" : "FAILURES: $fail\n"; exit($fail === 0 ? 0 : 1);
