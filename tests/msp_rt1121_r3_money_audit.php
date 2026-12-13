<?php
// RT-1121 round 3 MONEY (audit): real AuditChain / RecoveryAlerts on a scratch DB.
//  - audit_utc_era_from is signed: raising it (or writing it unsigned) no longer switches the late-seal detector off
//  - the late-seal alert cannot be silenced by a planted recovery_alerts row (guessable key, future send time)
//  - the retention prune compares UTC rows with the UTC clock (rows were deleted up to 14 h early east of UTC)
//  - readers (page, CSV, event rules SQL, bounds) take each row's zone from the era: rows below it are company time, rows from it on are UTC
//  - a cut that retention does not explain raises one alert and the text names the benign causes
// Run: SCRATCH_TABLES="audit_events platform_settings recovery_alerts recovery_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r3_money_audit.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Audit\AuditChain;
use RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter;
use RivetMSP\Platform\PlatformSettings;

$ad = new MysqliDatabaseAdapter($db);
$write = fn () => $ad->execute("INSERT INTO audit_events (event_type, action, summary) VALUES ('test', 'x', 'row')");
$alerts = fn (string $like = 'audit_chain.sealed_late%') => (int) $db->query("SELECT COUNT(*) FROM recovery_alerts WHERE alert_key LIKE '$like'")->fetch_row()[0];
$noEra = fn () => @unlink($anchor . '.era');   // R4: the era also lives in a signed file; these R3 checks are about a database value with no file (an install upgraded from R3)
$eraRaw = fn () => PlatformSettings::get($db, 'audit_utc_era_from', '');

// ---- the era is signed
$fresh(3);
$write(); $c = $chain(); $c->seal();
$ok('the era is stored as "<id>.<mac>"', preg_match('/^\d+\.[0-9a-f]{64}$/', $eraRaw()) === 1);
$ok('trustedUtcEra() accepts it', $chain()->trustedUtcEra() !== null);
$good = $eraRaw();

// the attack: raise the era above every audit id (plain digits), then insert a row backdated 3 days and one dated in the future
$noEra(); $set('audit_utc_era_from', '999999999');
$ok('an unsigned era is not trusted', $chain()->trustedUtcEra() === null);
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('payment_provider.edit','forged','row', UTC_TIMESTAMP() - INTERVAL 3 DAY), ('payment_provider.edit','forged2','row', UTC_TIMESTAMP() + INTERVAL 5 HOUR)");
$c = $chain(); $c->seal();
$ok('with an unsigned era the clock rules still run (era 0): the backdated and the future row are both reported', count($c->lateSealedIds()) >= 2);
$ok('...an alert about the untrusted marker is raised too', $alerts('audit_chain.era_invalid%') === 1 && $alerts() >= 1);
// a signed value for ANOTHER id, a valid-looking mac copied from elsewhere, and a mac over a higher id are all refused
$noEra(); $set('audit_utc_era_from', '999999999.' . substr($good, strpos($good, '.') + 1));
$ok('a mac copied from another value does not validate a raised era', $chain()->trustedUtcEra() === null);
$set('audit_utc_era_from', $good);
$ok('the genuine value is trusted again', $chain()->trustedUtcEra() !== null);
// a signed era above MAX+1 (implausible: only possible with the key) is refused too
$m = new ReflectionMethod(AuditChain::class, 'signEra'); $m->setAccessible(true);
$noEra(); $set('audit_utc_era_from', $m->invoke($chain(), 999999999));
$ok('a validly signed but implausible era (above MAX(audit_id)+1) is refused', $chain()->trustedUtcEra() === null);
$set('audit_utc_era_from', $good);

// Re-anchor (the administrator accepting the rows) re-signs an unsigned or forged marker
$noEra(); $set('audit_utc_era_from', '999999999');
$res = $chain()->reanchor();
$ok('Re-anchor re-signs a forged era marker (restarting it at MAX+1) so the detector is trusted again', $chain()->trustedUtcEra() !== null && $chain()->trustedUtcEra() <= (int) $db->query('SELECT MAX(audit_id)+1 FROM audit_events')->fetch_row()[0]);
$noEra(); $set('audit_utc_era_from', '2');
$chain()->reanchor();
$ok('...and keeps the number of a plausible unsigned value (the pre-signing format)', $chain()->trustedUtcEra() === 2);

// ---- the alert cannot be silenced by a planted row (predictable key, send time in the year 2099)
$fresh(3); $write(); $chain()->seal();
$next = (int) $db->query('SELECT COALESCE(MAX(audit_id),0)+1 FROM audit_events')->fetch_row()[0];
for ($i = 0; $i < 6; $i++) { $k = $db->real_escape_string('audit_chain.sealed_late.' . ($next + $i)); $db->query("INSERT INTO recovery_alerts (alert_key, alert_last_sent_at) VALUES ('$k', '2099-01-01 00:00:00') ON DUPLICATE KEY UPDATE alert_last_sent_at = '2099-01-01 00:00:00'"); }
$before = $alerts();
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test','forged','row', UTC_TIMESTAMP() - INTERVAL 3 DAY)");
$c = $chain(); $c->seal();
$ok('planted keys (future send time) do not suppress the late-seal alert', $c->lateSealedIds() !== [] && $alerts() === $before + 1);
$ok('the batch alert key carries an unguessable part', (int) $db->query("SELECT COUNT(*) FROM recovery_alerts WHERE alert_key REGEXP '^audit_chain\\\\.sealed_late\\\\.[0-9]+\\\\.[0-9a-f]{8}$'")->fetch_row()[0] >= 1);
// claim() itself ignores a future send time (also protects the backup alerts)
$db->query("INSERT INTO recovery_alerts (alert_key, alert_last_sent_at) VALUES ('backup.failed', '2099-01-01 00:00:00') ON DUPLICATE KEY UPDATE alert_last_sent_at = '2099-01-01 00:00:00'");
$ok('RecoveryAlerts::claim() treats a send time in the future as expired', \RivetMSP\Recovery\RecoveryAlerts::claim($db, 'backup.failed', 'x') === true);
$ok('...and a genuine recent alert still suppresses a repeat', \RivetMSP\Recovery\RecoveryAlerts::claim($db, 'backup.failed', 'x') === false);

// ---- prune compares UTC with UTC (company zone +11:00, retention 90)
$db->query("SET time_zone = '+11:00'");
$reset();
foreach ([['120 DAY', 'old120d'], ['91 DAY', 'old91d'], ['89 DAY + INTERVAL 20 HOUR', 'keep89d20h'], ['89 DAY + INTERVAL 14 HOUR', 'keep89d14h']] as [$age, $label]) {
    $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test', '$label', 'row', UTC_TIMESTAMP() - INTERVAL $age)");
}
$db->query("INSERT INTO audit_events (event_type, action, summary) VALUES ('test', 'now', 'row')");
$c = $chain(90); $c->seal(); $c->record($c->verify());
// what RetentionService does: its cut-off is the SESSION's NOW() (the cron runs in the company zone)
$svc = function (int $d) use ($db) { if ($d < 1) { return []; } $db->query("DELETE FROM audit_events WHERE created_at < NOW() - INTERVAL $d DAY"); return ['audit_events' => $db->affected_rows]; };
$res = $chain(90)->pruneWithFloor($svc, 90);   // R4: the audit trail is pruned by the chain itself (era-aware); the callable only gets 0
$left = array_column($db->query('SELECT action FROM audit_events ORDER BY audit_id')->fetch_all(MYSQLI_NUM), 0);
$ok('rows 89d20h and 89d14h old (UTC) are kept at +11:00 (they were deleted up to 11 h early)', in_array('keep89d20h', $left, true) && in_array('keep89d14h', $left, true));
$ok('rows older than 90 days are pruned', !in_array('old91d', $left, true) && !in_array('old120d', $left, true));
$ok('the session zone is restored after the prune', (string) $db->query('SELECT @@session.time_zone')->fetch_row()[0] === '+11:00');
$db->query("SET time_zone = '+00:00'");

// ---- readers
require_once dirname(__DIR__) . '/includes/rmm_time.php';
$GLOBALS['rivet_company_tz_override'] = 'America/Chicago';
$ok('a UTC-era row is shown in company time (20:19 CST, not 02:19)', rivetAuditTime('2026-11-24 02:19:01', 10, 5, true, 'Y-m-d H:i:s') === '2026-11-23 20:19:01 CST');
$ok('a row below the era is already company time and is only formatted', rivetAuditTime('2026-11-23 20:19:01', 3, 5, true, 'Y-m-d H:i:s') === '2026-11-23 20:19:01 CST');
$ok('with no trusted era every row is read as company time (the pre-UTC behaviour)', rivetAuditTime('2026-11-23 20:19:01', 99, null, true, 'Y-m-d H:i:s') === '2026-11-23 20:19:01 CST');
$ok('the CSV time is ISO 8601 with the company offset', rivetAuditTimeIso('2026-11-24 02:19:01', 10, 5) === '2026-11-23T20:19:01-06:00' && rivetAuditTimeIso('2026-11-23 20:19:01', 3, 5) === '2026-11-23T20:19:01-06:00');
$ok('rivetAuditUtcSql splits on the era', str_contains(rivetAuditUtcSql(5), 'IF(audit_id >= 5, created_at, COALESCE(CONVERT_TZ(created_at, @@session.time_zone') && str_starts_with(rivetAuditUtcSql(null), 'COALESCE(CONVERT_TZ('));
// the SQL: a pre-era row stored in company time (Sydney, +11) becomes the right UTC instant; an era row stays
$db->query("SET time_zone = '+11:00'");
$u = rivetAuditUtcSql(2);
$db->query('DELETE FROM audit_events');
$db->query("ALTER TABLE audit_events AUTO_INCREMENT = 1");
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, created_at) VALUES (1,'test','a','x','2026-11-24 13:19:32'), (2,'test','b','x','2026-11-24 02:19:32')");
$rows = $db->query("SELECT audit_id, $u AS utc FROM audit_events ORDER BY audit_id")->fetch_all(MYSQLI_ASSOC);
$ok('rivetAuditUtcSql: the local row (13:19 at +11) and the UTC row (02:19) are the same instant', $rows[0]['utc'] === '2026-11-24 02:19:32' && $rows[1]['utc'] === '2026-11-24 02:19:32');
$db->query("SET time_zone = '+00:00'");
// bounds: a day typed in company time maps to the UTC instant only inside the UTC era
$GLOBALS['rivet_company_tz_override'] = 'Australia/Sydney';
$ok('a bound inside the UTC era becomes its UTC instant', rivetAuditBound($db, 2, '2026-11-24 13:30:00') === '2026-11-24 02:30:00');
$ok('a bound before the first UTC row stays company time (it is compared with company-time rows)', rivetAuditBound($db, 2, '2026-11-20 00:00:00') === '2026-11-20 00:00:00');
$ok('no trusted era: the bound is unchanged', rivetAuditBound($db, null, '2026-11-24 13:00:00') === '2026-11-24 13:00:00');
$src = fn (string $f) => file_get_contents(dirname(__DIR__) . '/' . $f);
$ok('audit_trail.php shows, filters and exports through the era helpers', str_contains($src('admin/audit_trail.php'), 'rivetAuditTime(') && str_contains($src('admin/audit_trail.php'), 'rivetAuditTimeIso(') && str_contains($src('admin/audit_trail.php'), 'rivetAuditBound(') && !str_contains($src('admin/audit_trail.php'), "rivetRmmTime(\$r['created_at'], false"));
$ok('event rules statistics compare the UTC instant with UTC_TIMESTAMP(), not NOW()', substr_count($src('includes/event_rules_lib.php'), 'UTC_TIMESTAMP()') >= 5 && !preg_match('/FROM audit_events[^;]*NOW\\(\\)|NOW\\(\\)[^;]*FROM audit_events/', $src('includes/event_rules_lib.php')));
$ok('the MCP activity list, the event-rule runs and the compliance page read the era too', str_contains($src('admin/settings_mcp.php'), 'rivetAuditTime(') && str_contains($src('admin/event_rules.php'), 'rivetAuditTime(') && str_contains($src('admin/settings_compliance.php'), 'rivetAuditTime('));

// ---- an unexplained cut raises one alert and is worded for the benign causes
$s = $src('src/Audit/AuditChain.php');
$ok('the unexplained_cut text names a quiet spell / retention change and the Re-anchor remedy', str_contains($s, 'long quiet spell') && str_contains($s, 'Re-anchor') && !str_contains($s, 'otherwise treat it as tampering'));
$ok('Nightly raises it once (and clears it when gone)', str_contains($src('src/Platform/Nightly.php'), "'audit_chain.unexplained_cut'"));
exit($fail ? 1 : 0);
