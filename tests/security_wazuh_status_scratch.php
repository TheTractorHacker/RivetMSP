<?php
// The one Wazuh status, state by state, on a SCRATCH database. Run: bash tests/lib/with_scratch_db.sh php tests/security_wazuh_status_scratch.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
function rivetRmmFeatureOn(string $f, $m = null): bool { return !in_array($f, $GLOBALS['off'] ?? [], true); }
require dirname(__DIR__) . '/includes/security_status.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$q = fn (string $s) => $m->query($s);
$state = fn (int $c) => rivetSecWazuhStatus($m, $c)['state'];
$q("INSERT INTO settings (company_id, config_core_rmm_enabled, config_enable_cron) VALUES (1, 1, 1)");
$q("REPLACE INTO endpoint_agent_settings (id, enabled) VALUES (1, 1)");
$ok('no connection: not configured', $state(5) === 'none' && $state(0) === 'none');
$q("INSERT INTO security_integration SET client_id = 0, provider = 'wazuh', enabled = 1, created_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR, updated_at = UTC_TIMESTAMP()");
$ok('saved, nothing has run: never synced (a client inherits it)', $state(0) === 'never' && $state(5) === 'never');
$ok('nothing has run for an hour: the page says so', str_contains(implode(' ', rivetSecSchedulerBlockers($m)), 'have not run'));
$health = fn (int $c, string $st, string $msg = '') => $q("REPLACE INTO security_provider_health SET client_id = $c, provider = 'wazuh', status = '$st', message = '$msg', checked_at = UTC_TIMESTAMP()");
$health(5, 'ok');
$ok('health without a sync is still never synced', $state(5) === 'never');
$q("REPLACE INTO security_job_run SET name = 'wazuh_sync', last_run_at = UTC_TIMESTAMP()");
$ok('healthy and synced: connected', $state(5) === 'ok' && $state(0) === 'ok' && rivetSecSchedulerBlockers($m) === []);
$health(5, 'degraded', 'newer than tested');
$ok('degraded: connected with a warning and its reason', $state(5) === 'warn' && rivetSecWazuhStatus($m, 5)['reason'] === 'newer than tested');
$health(5, 'down', 'no route to manager');
$ok('down carries the reason', $state(5) === 'down' && rivetSecWazuhStatus($m, 5)['reason'] === 'no route to manager');
$q("INSERT INTO security_integration SET client_id = 6, provider = 'wazuh', enabled = 0, created_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()");
$health(6, 'ok'); $q('DELETE FROM security_provider_health WHERE client_id = 5');
$ok('a client\'s own connection wins, even switched off', $state(6) === 'off');
$ok('the company-wide status ignores a client with its own manager', $state(0) === 'never');
$GLOBALS['off'] = ['wazuh']; $q('UPDATE settings SET config_enable_cron = 0'); $q('UPDATE endpoint_agent_settings SET enabled = 0');
$why = implode(' ', rivetSecSchedulerBlockers($m));
$ok('each thing that stops the schedule is named', str_contains($why, 'endpoint agent') && str_contains($why, '"Wazuh" switch') && str_contains($why, 'Cron is switched off'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
