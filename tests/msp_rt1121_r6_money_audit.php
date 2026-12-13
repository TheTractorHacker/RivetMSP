<?php
// RT-1121 round 6 MONEY (audit chain): real AuditChain / ChainedAudit / RecoveryAlerts on a scratch DB.
//  - walk() starts below every id: a forged sealed-looking row at id 0 or below is no longer invisible (MSP-MONEY-9)
//  - upgrade from a release that predates the UTC era (signed anchor, sealed rows, no era marker): silent initialisation, no false alert; a deleted era on a chain
//    whose SIGNED anchor says an era exists is still an alert (the "era expected" flag is bound into the anchor signature)
//  - Re-anchor: era nobody recorded -> every row of the backlog clock-checked + alert; backlog over one batch fully sealed; age rule kept when a signed anchor existed;
//    the rows it seals reach the sink; unsealed rows below the head are acceptable (signed list) instead of repeating forever
//  - an empty mirror next to an old era file is healed silently while no sealed row sits at or above the era (rolled-back first insert)
//  - ChainedAudit never seals without the chain lock; the seal switch cannot stop sealing on an install with a key and audit rows
// Run: SCRATCH_TABLES="audit_events platform_settings recovery_alerts recovery_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r6_money_audit.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Audit\AuditChain;
use RivetMSP\Platform\PlatformSettings;

$alerts = fn (string $like) => (int) $db->query("SELECT COUNT(*) FROM recovery_alerts WHERE alert_key LIKE '$like'")->fetch_row()[0];
$eraRaw = fn () => PlatformSettings::get($db, 'audit_utc_era_from', '');
$eraFile = $anchor . '.era';
$fileEra = fn () => is_file($eraFile) ? (json_decode((string) file_get_contents($eraFile), true)['era'] ?? null) : null;
$child = function (string $code) {
    $p = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null);
    $o = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);
    return trim($o);
};
$bootstrap = 'mysqli_report(MYSQLI_REPORT_OFF); $db = new mysqli("localhost", getenv("RIVETMSP_TEST_DB_USER"), getenv("RIVETMSP_TEST_DB_PASS"), getenv("RIVETMSP_TEST_DB_NAME")); require ' . var_export(dirname(__DIR__) . '/vendor/autoload.php', true) . '; $GLOBALS["config_settings_enc_key"] = ' . var_export($GLOBALS['config_settings_enc_key'], true) . '; $GLOBALS["config_audit_anchor_file"] = ' . var_export($anchor, true) . ';';
$insertChild = fn () => $child($bootstrap . '$ad = new RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($db); $ad->execute("INSERT INTO audit_events (event_type, action, summary) VALUES (\'t\', \'a\', \'x\')");');
$anchorJson = fn () => json_decode((string) file_get_contents($anchor), true);
$signHead = new ReflectionMethod(AuditChain::class, 'signHead'); $signHead->setAccessible(true);
$writeAnchor = new ReflectionMethod(AuditChain::class, 'writeAnchor'); $writeAnchor->setAccessible(true);
/** Rewrite the anchor file as a release that predates the era flag wrote it (same head, no 'era'). */
$stripEraFlag = function () use ($anchorJson, $signHead, $writeAnchor, $chain) {
    $a = $anchorJson(); $c = $chain();
    $floor = isset($a['fid']) ? [(int) $a['fid'], (string) $a['fprev']] : null;
    $writeAnchor->invoke($c, $signHead->invoke($c, (int) $a['id'], (string) $a['hash'], (int) $a['from'], $floor, (string) $a['at'], false, false));
};

// ---- MONEY-9: a forged SEALED-looking row at id 0 or below is not skipped by the walk
foreach ([['negative id', -7], ['minus one', -1], ['very negative id', -2147483000]] as [$label, $id]) {
    $fresh(4);
    $ok("[$label] clean chain verifies ok", $chain()->verify()['status'] === 'ok');
    $f = str_repeat('f', 64);
    $db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, prev_hash, row_hash) VALUES ($id, 'admin.settings', 'update', 'Admin One changed the Stripe webhook secret', '$f', '$f')");
    $v = $chain()->verify();
    $ok("[$label] a planted row with a dummy row_hash is reported (broken), not ignored", $v['status'] === 'broken');
    $r = $chain()->reanchor();
    $ok("[$label] Re-anchor refuses to accept it", $r['ok'] === false);
}
$fresh(3);
$ok('the walk starts below every id (source)', str_contains(file_get_contents(dirname(__DIR__) . '/src/Audit/AuditChain.php'), '$afterId = -9223372036854775807'));

// ---- the signed anchor carries "era expected" once an era marker exists
$fresh(3);
$ok('an anchor written after the era marker exists says so (signed)', !empty($anchorJson()['era']) && $chain()->verify()['status'] === 'ok');
$a = $anchorJson(); unset($a['era']); file_put_contents($anchor, json_encode($a));
$ok('stripping the flag from the anchor file breaks its signature (a database/file writer without the key cannot do it)', $chain()->verify()['status'] === 'broken');

// ---- upgrade from a release that predates the UTC era: no false alert, era initialised, new rows classified UTC
foreach (['company zone +10:00' => '+10:00', 'company zone -06:00' => '-06:00', 'UTC' => '+00:00'] as $label => $zone) {
    $fresh(3);
    $db->query("UPDATE audit_events SET created_at = created_at");   // (rows stay as sealed)
    @unlink($eraFile); $db->query("DELETE FROM platform_settings WHERE setting_key = 'audit_utc_era_from'"); $db->query('DELETE FROM recovery_alerts');
    $stripEraFlag();   // the anchor as the older release wrote it
    $ok("[$label] upgrade state: signed anchor, sealed rows, no era file, no mirror, anchor without flag", $fileEra() === null && $eraRaw() === '' && empty($anchorJson()['era']) && $chain()->verify()['status'] === 'ok');
    $insertChild();
    $ok("[$label] the first UTC insert after the upgrade fixes the era silently (file + mirror)", $fileEra() !== null && $eraRaw() !== '');
    $ok("[$label] ...and the anchor now says an era exists", !empty($anchorJson()['era']));
    $c = $chain(); $c->seal();
    $ok("[$label] no era alert and no late-seal alert after the upgrade", $alerts('audit_chain.era_invalid%') === 0 && $alerts('audit_chain.sealed_late%') === 0 && $c->trustedUtcEra() !== null);
    $ok("[$label] the era is above the pre-upgrade rows", $c->trustedUtcEra() > 3 && $c->verify()['status'] === 'ok');
}
// the same upgrade, but the era is first met by seal() (a writer that did not go through the adapter)
$fresh(3); @unlink($eraFile); $db->query("DELETE FROM platform_settings WHERE setting_key = 'audit_utc_era_from'"); $db->query('DELETE FROM recovery_alerts'); $stripEraFlag();
$add(1); $c = $chain(); $c->seal();
$ok('upgrade, era first met by seal(): silent init, no alert, era file written, flag set', $alerts('audit_chain.era_invalid%') === 0 && $fileEra() !== null && !empty($anchorJson()['era']));
// ...but a DELETED era on a chain whose signed anchor says one exists is still a tamper signal (era 0 + alert), through both paths
$fresh(3); $ok('(precondition) flagged anchor', !empty($anchorJson()['era']));
@unlink($eraFile); $db->query("DELETE FROM platform_settings WHERE setting_key = 'audit_utc_era_from'"); $db->query('DELETE FROM recovery_alerts');
$insertChild();
$ok('flagged anchor + era deleted: a new insert does not re-fix the era', $fileEra() === null && $eraRaw() === '');
$chain()->seal();
$ok('...the seal path alerts and uses era 0', $alerts('audit_chain.era_invalid%') >= 1 && $chain()->trustedUtcEra() === null);

// ---- an empty mirror next to an OLD file is healed silently while no sealed row sits at or above the era (rolled-back first insert)
$reset(); $db->query('DELETE FROM recovery_alerts');
$w = new ReflectionMethod(AuditChain::class, 'writeEraFile'); $w->setAccessible(true);
$add(2); $eraAt = (int) $db->query('SELECT MIN(audit_id) FROM audit_events')->fetch_row()[0];
$w->invoke($chain(), $eraAt); touch($eraFile, time() - 3600);   // the file says era N; nothing sealed yet; the mirror is gone (rolled back with its transaction)
$chain()->seal();   // seal() meets the old file and the empty mirror before any sealed row exists
$se = new ReflectionMethod(AuditChain::class, 'signEra'); $se->setAccessible(true);
$ok('rolled-back first insert (old file, empty mirror, nothing sealed at/above the era): healed silently', $alerts('audit_chain.era_invalid%') === 0 && $eraRaw() === $se->invoke($chain(), $eraAt));

// ---- Re-anchor: an era that nobody recorded is not a free pass for the backlog
$fresh(3); $db->query('DELETE FROM recovery_alerts'); @unlink($eraFile); $db->query("DELETE FROM platform_settings WHERE setting_key = 'audit_utc_era_from'");
@unlink($anchor);   // restore window: no anchor, no era file, no mirror
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('forged','e','Admin One changed the Stripe webhook secret', UTC_TIMESTAMP() - INTERVAL 3 HOUR)");
$res = $chain()->reanchor();
$ok('Re-anchor with no recorded era accepts the chain', $res['ok'] === true);
$ok('...raises an era alert instead of silently guessing', $alerts('audit_chain.era_invalid%') >= 1);
$ok('...and the backdated forged row sealed in the backlog is reported (every row clock-checked)', $alerts('audit_chain.sealed_late%') >= 1);
$ok('...the new era is still fixed after the newest entry (new rows are UTC)', $chain()->trustedUtcEra() !== null && $chain()->trustedUtcEra() > (int) $db->query('SELECT MAX(audit_id) FROM audit_events')->fetch_row()[0] - 1);
// the legitimate upgrade path: one-time setup (legacy) on an install with nothing recorded raises no era alert
$reset(); @unlink($anchor); $db->query('DELETE FROM recovery_alerts');
$add(3);
$res = $chain()->reanchor(false, true);
$ok('a new chain over existing unsealed rows (no era recorded) still accepts', $res['ok'] === true);

// ---- Re-anchor seals the WHOLE backlog (more than one batch), without late alerts, and hands the rows to the sink
$reset(); @unlink($anchor); $db->query('DELETE FROM recovery_alerts');
$set('audit_sink_path', '/tmp/rt1121_r6_sink.log');
$vals = [];
for ($i = 0; $i < 2105; $i++) { $vals[] = "('t','a','bulk $i', UTC_TIMESTAMP() - INTERVAL 5 HOUR + INTERVAL $i SECOND)"; }
foreach (array_chunk($vals, 500) as $chunk) { $db->query('INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ' . implode(',', $chunk)); }
@unlink('/tmp/rt1121_r6_sink.log');
$res = $chain()->reanchor(false, true);
$left = (int) $db->query('SELECT COUNT(*) FROM audit_events WHERE row_hash IS NULL')->fetch_row()[0];
$ok('Re-anchor of a backlog over 2000 rows seals all of them', $res['ok'] === true && $left === 0);
$ok('...with no sealed_late alert for the blocked time', $alerts('audit_chain.sealed_late%') === 0);
// R7: the batches are written to the sink inside the loop (nothing is held in memory), so the copy is read from the sink file, not from the return value
$ok('...and every sealed row reaches the off-database copy (streamed per batch)', is_file('/tmp/rt1121_r6_sink.log') && count(file('/tmp/rt1121_r6_sink.log')) === 2105 && ($res['sealed_backlog'] ?? 0) === 2105 && ($res['sink_rows'] ?? null) === []);
$set('audit_sink_path', '');

// ---- Re-anchor keeps the age rule when a valid signed anchor existed (sealing was not blocked)
$reset(); $db->query('DELETE FROM recovery_alerts');
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('t','a','old', UTC_TIMESTAMP() - INTERVAL 5 HOUR)");
$c = $chain(); $c->seal(); $c->record($c->verify());
$db->query('DELETE FROM recovery_alerts');
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('forged','e','x', UTC_TIMESTAMP() - INTERVAL 3 HOUR)");   // after the last sealed row's time, so the ordering rule does not fire
$res = $chain()->reanchor();
$ok('with a signed anchor in place Re-anchor still reports a row left unsealed for hours', $res['ok'] === true && $alerts('audit_chain.sealed_late%') >= 1);

// ---- unsealed rows below the head: reported, then acceptable at Re-anchor (signed list), never silently
$reset(); $db->query('DELETE FROM recovery_alerts');
foreach ([1000, 1001, 1003, 1004] as $i) { $db->query("INSERT INTO audit_events (audit_id, event_type, action, summary) VALUES ($i, 't', 'a', 'sealed row')"); }
$c = $chain(); $c->seal(); $c->record($c->verify());
$head = 1004;   // the row with id 1002 turns up only now: a raw writer allocated its id before a chained writer but committed after that writer had sealed
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary) VALUES (1002, 'mcp.tool', 'call', 'raw writer row that lost the race')");
$v = $chain()->verify();
$ok('an unsealed row below the head is reported', $v['status'] === 'unsealed_below_head' && $v['late_unsealed'] === 1);
$ok('the report names the race and the remedy', str_contains($v['reason'], 'Re-anchor') && str_contains($v['reason'], 'lock'));
$res = $chain()->reanchor();
$ok('Re-anchor accepts it and says which rows (for the log)', $res['ok'] === true && ($res['accepted_unsealed'] ?? []) === [1002]);
$v = $chain()->verify();
$ok('...afterwards the chain verifies ok', $v['status'] === 'ok' && $v['late_unsealed'] === 0);
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary) VALUES (999, 'x', 'y', 'a second one, planted later')");
$ok('...but a row planted afterwards is reported again (the accepted list is by id)', $chain()->verify()['status'] === 'unsealed_below_head');
$db->query('DELETE FROM audit_events WHERE audit_id = 999');
$set('audit_chain_accepted_unsealed', json_encode(['ids' => [999], 'mac' => str_repeat('0', 64)]));
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary) VALUES (999, 'x', 'y', 'planted with a forged accept list')");
$ok('...and a database writer cannot accept a row by editing the list (the list is signed)', $chain()->verify()['status'] === 'unsealed_below_head');

// ---- ChainedAudit: never seals without the chain lock; the seal switch does not stop sealing while the anchor is missing (key + rows)
$src = file_get_contents(dirname(__DIR__) . '/src/Audit/ChainedAudit.php');
$ok('ChainedAudit seals (and feeds the sink) only while it holds the chain lock', (bool) preg_match('/\$chain !== null && \$locked\)/', $src));
$reset(); $db->query("DELETE FROM platform_settings WHERE setting_key LIKE 'audit_chain_seal%'");
$db->query("INSERT INTO platform_settings (setting_key, setting_value) VALUES ('audit_chain_seal_enabled','1') ON DUPLICATE KEY UPDATE setting_value = '1'");
\RivetMSP\Audit\ChainedAudit::reset();
$core = new \RivetCore\Audit\AuditService(new \RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($db), new \RivetMSP\Core\Adapter\Http\ServerRequestContext());
$other = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$lockName = 'rivetmsp_audit_chain_' . substr(md5((string) getenv('RIVETMSP_TEST_DB_NAME')), 0, 12);   // R7: the lock name carries the database
$other->query("SELECT GET_LOCK('$lockName', 5)");
$t = microtime(true);
(new \RivetMSP\Audit\ChainedAudit($core, $db))->log('t.locked', null, 'x', 1, 'a', 'written while another writer holds the chain lock');
$other->query("DO RELEASE_LOCK('$lockName')");
$unsealed = (int) $db->query('SELECT COUNT(*) FROM audit_events WHERE row_hash IS NULL')->fetch_row()[0];
$ok('a writer that could not get the chain lock leaves its row for the cron instead of sealing unlocked', $unsealed === 1);
\RivetMSP\Audit\ChainedAudit::reset();
(new \RivetMSP\Audit\ChainedAudit($core, $db))->log('t.free', null, 'x', 2, 'a', 'written with the lock free');
$ok('with the lock free both rows are sealed (the earlier one by the next writer)', (int) $db->query('SELECT COUNT(*) FROM audit_events WHERE row_hash IS NULL')->fetch_row()[0] === 0);

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
@unlink($anchor); @unlink($eraFile);
exit($fail === 0 ? 0 : 1);
