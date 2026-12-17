<?php
// DB 2.6.151: the Security module tables (RivetCore migrations 0066-0072). Fresh db.sql has them; the REAL admin/database_updates.php step creates them on a database built from
// the PREVIOUS db.sql (060b25ad4, ledger through 0065, DB 2.6.150) and keeps existing rows; a second run and a run at the latest version are no-ops.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_db_2_6_151_security_tables.php     (loads the whole schema twice: takes a few minutes)
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
// RT1121-R3: the mysql CLI ignores PHP's ini, so it is given the private socket explicitly; without one the test fails closed (never the host socket)
$sock = (string) getenv('RIVETMSP_PRIVATE_SOCKET');
// RT1121-R4: compare the resolved path with the host socket (a substring test refused private sockets under .../run/mysqld.sock and ignored symlinks)
$rp = $sock === '' ? false : realpath($sock);
if ($rp === false || filetype($rp) !== 'socket' || in_array($rp, ['/run/mysqld/mysqld.sock', '/var/run/mysqld/mysqld.sock', (string) realpath('/run/mysqld/mysqld.sock')], true) || in_array($sock, ['/run/mysqld/mysqld.sock', '/var/run/mysqld/mysqld.sock'], true)) { fwrite(STDERR, "RIVETMSP_PRIVATE_SOCKET (the private test server) is required\n"); exit(2); }
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$col = fn (string $t, string $c) => ($r = $m->query("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '$t' AND column_name = '$c'")) ? $r->fetch_row() : null;

$cols = function () use ($m): array { $o = []; $r = $m->query("SELECT table_name, column_name, column_type, is_nullable, IFNULL(column_default,'~') d FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name REGEXP '^(security_|clamav_)' ORDER BY table_name, ordinal_position"); while ($r && ($x = $r->fetch_row())) { $o[] = implode('|', $x); } return $o; };
$tables = fn () => array_column($m->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name REGEXP '^(security_|clamav_)' ORDER BY 1")->fetch_all(), 0);
$ledger = fn () => (int) $m->query("SELECT COUNT(*) FROM rivet_core_migrations WHERE migration_id REGEXP '^00(6[6-9]|7[0-2])_'")->fetch_row()[0];

// 1. fresh install (the scratch DB was just built from the current db.sql)
$freshCols = $cols(); $freshTables = $tables();
$ok('LATEST_DATABASE_VERSION is 2.6.151', preg_match('/"(\d+\.\d+\.\d+)"/', file_get_contents($root . '/includes/database_version.php'), $vm) && $vm[1] === '2.6.151');
$ok('fresh db.sql: the Security tables exist (' . count($freshTables) . ')', count($freshTables) >= 19);
$ok('fresh db.sql: ledger has migrations 0066-0072 (6)', $ledger() === 6);

// 2. upgrade path: rebuild the schema from the previous db.sql (DB 2.6.150, ledger through 0065)
$m->query('SET FOREIGN_KEY_CHECKS = 0');
foreach (array_column($m->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()")->fetch_all(), 0) as $t) { $m->query('DROP TABLE IF EXISTS `' . $t . '`'); }
$m->query('SET FOREIGN_KEY_CHECKS = 1');
$old = tempnam(sys_get_temp_dir(), 'olddb');
require_once __DIR__ . '/lib/old_db_sql.php';
file_put_contents($old, rivetOldDbSql('060b25ad4'));
$cmd = sprintf('mariadb --no-defaults -S %s -u%s -p%s %s < %s 2>&1', escapeshellarg($sock), escapeshellarg((string) getenv('RIVETMSP_TEST_DB_USER')), escapeshellarg((string) getenv('RIVETMSP_TEST_DB_PASS')), escapeshellarg((string) getenv('RIVETMSP_TEST_DB_NAME')), escapeshellarg($old));
$out = (string) shell_exec($cmd);
unlink($old);
$ok('previous schema loaded', !preg_match('/ERROR/', $out));
$oldTables = $tables();
$ok('old schema lacks the new Security tables (' . count($oldTables) . ' of ' . count($freshTables) . ') and has no 0066-0072 ledger rows', count($oldTables) <= 1 && $ledger() === 0);
$ok('old ledger has 0065 (the baseline is what a 2.6.150 install has)', (int) $m->query("SELECT COUNT(*) FROM rivet_core_migrations WHERE migration_id LIKE '0065\\_%'")->fetch_row()[0] === 1);

$m->query("DELETE FROM settings");
$m->query("INSERT INTO settings (company_id, config_current_database_version, config_core_rmm_enabled) VALUES (1, '2.6.150', 1)");
$m->query("INSERT INTO clients (client_id, client_name, client_created_at) VALUES (7, 'Keep Co', NOW())");
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status) VALUES (20, 'Pat', 'pat@x.test', 'x', 1, 1)");
$m->query("INSERT INTO assets (asset_id, asset_name, asset_type, asset_make, asset_client_id, asset_created_at) VALUES (9, 'keep-pc', 'Desktop', '', 7, NOW())");
$m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test' WHERE id = 1");
$ok('old rows inserted', $m->errno === 0);
$ledgerBefore = (int) $m->query("SELECT COUNT(*) FROM rivet_core_migrations")->fetch_row()[0];

$run = function (string $latest, string $current) {
    $p = proc_open([PHP_BINARY, __DIR__ . '/lib/run_db_update.php', $latest, $current], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $o = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);

    return trim($o);
};
$ok('Update Database from 2.6.150 runs without error', ($r = $run('2.6.151', '2.6.150')) === 'OK' ? true : (print("   $r\n") && false));
$ok('the Security tables now exist, same set as a fresh install', $tables() === $freshTables);
$ok('every column matches a fresh db.sql (type, null, default)', $cols() === $freshCols);
$ok('ledger now has 0066-0072', $ledger() === 6);
$ok('version advanced to 2.6.151', $m->query("SELECT config_current_database_version FROM settings WHERE company_id = 1")->fetch_row()[0] === '2.6.151');
$ok('existing rows kept (client, user, asset, endpoint settings)', $m->query("SELECT COUNT(*) FROM clients WHERE client_id = 7 AND client_name = 'Keep Co'")->fetch_row()[0] === '1' && $m->query("SELECT COUNT(*) FROM users WHERE user_id = 20")->fetch_row()[0] === '1' && $m->query("SELECT COUNT(*) FROM assets WHERE asset_id = 9")->fetch_row()[0] === '1' && $m->query("SELECT service_url FROM endpoint_agent_settings WHERE id = 1")->fetch_row()[0] === 'https://s.example.test');
$ok('the module is still off: no switch was turned on', (string) ($m->query("SELECT features_json FROM endpoint_agent_settings WHERE id = 1")->fetch_row()[0] ?? '') === '' || strpos((string) $m->query("SELECT features_json FROM endpoint_agent_settings WHERE id = 1")->fetch_row()[0], 'security') === false);
$ledgerAfter = (int) $m->query("SELECT COUNT(*) FROM rivet_core_migrations")->fetch_row()[0];
$ok('ledger grew by exactly the 6 Security migrations', $ledgerAfter === $ledgerBefore + 6);

// 3. second run is a no-op: at the latest version, and as if the version write had been lost
$stamp = $m->query("SELECT MAX(applied_at) FROM rivet_core_migrations")->fetch_row()[0];
$m->query("INSERT INTO security_integration (client_id, provider, enabled, settings_json, created_at, updated_at) VALUES (7, 'wazuh', 1, '{}', NOW(), NOW())");
$ok('run at the latest version: no error', ($r = $run('2.6.151', '2.6.151')) === 'OK' ? true : (print("   $r\n") && false));
$m->query("UPDATE settings SET config_current_database_version = '2.6.150' WHERE company_id = 1");
$ok('re-run from 2.6.150 (lost version write): clean, no duplicate-table error', ($r = $run('2.6.151', '2.6.150')) === 'OK' ? true : (print("   $r\n") && false));
$ok('data written in between survives (no table was recreated)', $m->query("SELECT COUNT(*) FROM security_integration WHERE client_id = 7")->fetch_row()[0] === '1');
$ok('ledger unchanged by the re-runs', (int) $m->query("SELECT COUNT(*) FROM rivet_core_migrations")->fetch_row()[0] === $ledgerAfter && $m->query("SELECT MAX(applied_at) FROM rivet_core_migrations")->fetch_row()[0] === $stamp);
$ok('and the version is 2.6.151 again', $m->query("SELECT config_current_database_version FROM settings WHERE company_id = 1")->fetch_row()[0] === '2.6.151');
exit($fail ? 1 : 0);
