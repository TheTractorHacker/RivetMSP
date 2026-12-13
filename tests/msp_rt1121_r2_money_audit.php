<?php
// RT-1121 round 2, MONEY lane: audit chain time zones. audit_events.created_at is the writer's SESSION zone; writers with different zones (web/cron set the company offset,
// api/mcp/CLI do not) made the late-seal check raise false alerts and let the retention prune cut a non-contiguous set. Audit inserts through MysqliDatabaseAdapter are now
// written under a UTC session (and restored), seal() compares instants in UTC for rows of that era only, alerts are per batch, future-dated rows are flagged.
// Real AuditChain + adapter, scratch DB.
// Run: SCRATCH_TABLES="audit_events platform_settings recovery_alerts recovery_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r2_money_audit.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Audit\AuditChain;
use RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter;

$ad = new MysqliDatabaseAdapter($db);
$write = fn (string $zone, string $who = 'x') => ($db->query("SET time_zone = '$zone'") && $ad->execute("INSERT INTO audit_events (event_type, action, summary) VALUES ('test', ?, 'row')", [$who]));
$alerts = fn () => (int) $db->query("SELECT COUNT(*) FROM recovery_alerts WHERE alert_key LIKE 'audit_chain.sealed_late%'")->fetch_row()[0];
$zone = fn () => (string) $db->query('SELECT @@session.time_zone')->fetch_row()[0];

$fresh(3);
$db->query("SET time_zone = '-06:00'");
$ad->execute("INSERT INTO audit_events (event_type, action, summary) VALUES ('test', 'x', 'row')");
$ok('the audit insert is written in UTC whatever the session zone', abs(strtotime((string) $db->query('SELECT created_at FROM audit_events ORDER BY audit_id DESC LIMIT 1')->fetch_row()[0] . ' UTC') - time()) < 120);
$ok('...and the session zone is restored afterwards', $zone() === '-06:00');
$ok('a non-audit statement keeps the session zone untouched', ($ad->execute('SELECT 1')) && $zone() === '-06:00');

// web (company zone Chicago) and api (system zone UTC, then Tokyo) writers interleaved: nothing is reported
$c = $chain(); $c->seal();
foreach (['-06:00', '+00:00', '+09:00', '-06:00', '+14:00', '-12:00'] as $z) { $write($z); $c = $chain(); $c->seal(); }
$ok('writers in different session zones are not reported as sealed late', $alerts() === 0 && $c->lateSealedIds() === []);
$write('-06:00'); $write('+09:00'); $c = $chain(); $c->seal();
$ok('...even when two rows of different zones are sealed together (cron after a quiet spell)', $alerts() === 0 && $c->lateSealedIds() === []);
$db->query("SET time_zone = '+00:00'");

// rows from before the UTC era (their zone is unknown) are never compared by wall clock
$reset();
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test','old','row', NOW() + INTERVAL 5 HOUR), ('test','old','row', NOW() - INTERVAL 9 HOUR)");
$c = $chain(); $c->seal();
$ok('rows that predate the UTC era are not flagged by the clock', $c->lateSealedIds() === [] && $alerts() === 0);

// a forged row dated in the future is flagged, and so is the predecessor of a backdated one
$write('+00:00'); $c = $chain(); $c->seal();
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test','forged','row', UTC_TIMESTAMP() + INTERVAL 3 HOUR)");
$c = $chain(); $s = $c->seal();
$ok('a row dated in the future is sealed but reported (it used to be silent)', count($c->lateSealedIds()) === 1 && $alerts() === 1);
$ok('...and the sealed row carries sealed_late for the off-database copy', ($s[0]['sealed_late'] ?? false) === true);

// the alert is not suppressed by an earlier one, nor by a database writer pre-planting the old key with a far future time
$db->query("INSERT INTO recovery_alerts (alert_key, alert_last_sent_at) VALUES ('audit_chain.sealed_late', '2099-01-01 00:00:00') ON DUPLICATE KEY UPDATE alert_last_sent_at = '2099-01-01 00:00:00'");
$write('+00:00'); $c = $chain(); $c->seal();
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test','forged2','row', UTC_TIMESTAMP() - INTERVAL 3 DAY)");
$c = $chain(); $c->seal();
$ok('a second forgery is alerted although an alert was raised before and the old key is planted', $alerts() === 4 && $c->lateSealedIds() !== []);   // R3: first alert + the planted row + the batch that flagged #15 and #16 again (it used to be swallowed: same min id => same key) + this batch
$ok('a backdated row also reports the row sealed ahead of it', count($c->lateSealedIds()) === 2);

// reanchor takes the floor lock
$src = file_get_contents(dirname(__DIR__) . '/src/Audit/AuditChain.php');
$ok('reanchor() takes the floor lock before reading the anchor', preg_match('/public function reanchor.*?takeFloorLock\(30\).*?\$file = \$this->readAnchor\(\)/s', $src) === 1);
$other = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$lockName = 'rivetmsp_audit_chain_floor_' . substr(md5((string) getenv('RIVETMSP_TEST_DB_NAME')), 0, 12);   // R7: the lock name carries the database
$other->query("SELECT GET_LOCK('$lockName', 1)");
$fresh(3);
$t = microtime(true); $res = $chain()->reanchor(); $held = microtime(true) - $t;
$ok('re-anchor waits for / refuses while a prune holds the floor lock', $res['ok'] === false && str_contains($res['reason'], 'prune is running') && $held > 20);
$other->query("DO RELEASE_LOCK('$lockName')");
$reset();
exit($fail ? 1 : 0);
