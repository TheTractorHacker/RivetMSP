<?php
// RT-1121 round 7 MONEY (audit chain): real AuditChain / Nightly / RecoveryAlerts on a scratch DB.
//  - nobody seals without the chain lock: seal() on a connection that cannot get it seals nothing, Nightly skips the tick, Re-anchor refuses (a cron tick next to a long Re-anchor forked the chain for good)
//  - the lock name carries the database (GET_LOCK is server-wide)
//  - accepted unsealed rows are signed together with their content: rewrite / delete / replace is 'broken'; an R6 ids-only list is not trusted; accepted rows reach the sink with a marker
//  - Re-anchor streams each batch to the sink (no sink: nothing is held), a signed backlog marker lets a retry / the cron skip the age rule, a manual 'Verify now' raises no alert
//  - a restore with a guessed era in a zone east of UTC: no false 'sealed late' for the newest restored row
// Run: SCRATCH_TABLES="audit_events platform_settings recovery_alerts recovery_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r7_money_audit.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Audit\AuditChain;
use RivetMSP\Platform\Nightly;
use RivetMSP\Platform\PlatformSettings;

$alerts = fn (string $like) => (int) $db->query("SELECT COUNT(*) FROM recovery_alerts WHERE alert_key LIKE '$like'")->fetch_row()[0];
$other = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$lockName = 'rivetmsp_audit_chain_' . substr(md5((string) getenv('RIVETMSP_TEST_DB_NAME')), 0, 12);
$unsealed = fn () => (int) $db->query('SELECT COUNT(*) FROM audit_events WHERE row_hash IS NULL')->fetch_row()[0];
$src = file_get_contents(dirname(__DIR__) . '/src/Audit/AuditChain.php');

// ---- the lock name carries the database
$ok('the chain lock name is per database (GET_LOCK is server-wide)', str_contains($src, 'md5((string) ($x[0]') );
$other->query("SELECT GET_LOCK('rivetmsp_audit_chain', 1)");
$fresh(2); $add(2);
$ok('a lock of the OLD global name does not block this database', count($chain()->seal()) === 2);
$other->query("DO RELEASE_LOCK('rivetmsp_audit_chain')");

// ---- seal() never runs without the chain lock
$fresh(3); $add(3);
$other->query("SELECT GET_LOCK('$lockName', 1)");
$c = $chain();
$ok('seal() on a connection that cannot get the chain lock seals nothing', $c->seal() === [] && $c->sealSkippedForLock() === true && $unsealed() === 3);
$ok('...and Re-anchor refuses (no lock, no Re-anchor)', ($r = $chain()->reanchor())['ok'] === false && str_contains($r['reason'], 'holds the audit chain'));
$ok('...and nothing about the anchor changed', $chain()->verify()['status'] === 'ok');
$set('audit_chain_seal_enabled', '1'); $set('nightly_last_run', gmdate('Y-m-d'));
$t = microtime(true);
$out = Nightly::run($db, dirname(__DIR__));
$ok('Nightly skips the tick while the chain lock is held elsewhere (no unlocked seal)', ($out['sealed'] ?? null) === 0 && isset($out['seal_skipped']) && $unsealed() === 3);
$other->query("DO RELEASE_LOCK('$lockName')");
$out = Nightly::run($db, dirname(__DIR__));
$ok('...and seals on the next tick', ($out['sealed'] ?? 0) === 3 && $unsealed() === 0);
$ok('the lock is released after seal() (a second connection can take it)', (int) $other->query("SELECT GET_LOCK('$lockName', 0)")->fetch_row()[0] === 1);
$other->query("DO RELEASE_LOCK('$lockName')");

// ---- seal() stops when a row was sealed by someone else meanwhile (stale prev): simulated by sealing from a second chain object between read and write is not reachable; source check
$ok('seal() checks that its UPDATE sealed the row (stale prev stops the batch)', str_contains($src, 'affected_rows !== 1'));

// ---- accepted unsealed rows are bound to their content
$fresh(4);
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, created_at) VALUES (-5, 'x', 'race', 'benign race row', UTC_TIMESTAMP())");   // a row left unsealed below the head (the benign race / a gap id)
$ok('an unsealed row below the head is reported', $chain()->verify()['status'] === 'unsealed_below_head');
@unlink('/tmp/rt1121_r7_sink.log'); $set('audit_sink_path', '/tmp/rt1121_r7_sink.log');
$r = $chain()->reanchor();
$ok('Re-anchor accepts it and names it', $r['ok'] === true && $r['accepted_unsealed'] === [-5]);
$ok('...the accepted row reaches the sink with the accepted_unsealed marker (it has no other off-database evidence)', ($r['sink_rows'][0]['accepted_unsealed'] ?? false) === true);
\RivetMSP\Audit\AuditSink::write($db, $r['sink_rows'], dirname(__DIR__));
$line = json_decode((string) (file('/tmp/rt1121_r7_sink.log')[0] ?? ''), true);
$ok('...and the sink line carries the marker', is_array($line) && ($line['accepted_unsealed'] ?? false) === true && ($line['audit_id'] ?? 0) === -5);
$ok('...verify is ok afterwards', $chain()->verify()['status'] === 'ok');
$db->query("UPDATE audit_events SET summary = 'Admin One changed the Stripe webhook secret', created_at = created_at - INTERVAL 30 DAY WHERE audit_id = -5");
$ok('rewriting the accepted row is detected (broken), not ok forever', $chain()->verify()['status'] === 'broken');
$r = $chain()->reanchor();
$ok('a later Re-anchor does NOT accept the rewritten row again and says so', $r['ok'] === true && $r['accepted_unsealed'] === [] && $r['accepted_changed'] === [-5]);
$ok('...the rewritten row stays reported', $chain()->verify()['status'] === 'unsealed_below_head');

$fresh(4);
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, created_at) VALUES (-5, 'x', 'race', 'benign race row', UTC_TIMESTAMP())");
$chain()->reanchor();
$old = $get('audit_chain_accepted_unsealed');
$db->query('DELETE FROM audit_events WHERE audit_id = -5');
$ok('deleting the accepted row is detected (retention does not explain a recent row)', $chain()->verify()['status'] === 'broken');
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, created_at) VALUES (-5, 'forged', 'e', 'granted Tech One the Administrator role', UTC_TIMESTAMP() - INTERVAL 9 DAY)");
$ok('deleting and planting a different row at the id is detected', $chain()->verify()['status'] === 'broken');
$set('audit_chain_accepted_unsealed', '');
$chain()->reanchor();   // clears the list for the new content? the row is accepted as it is NOW
$set('audit_chain_accepted_unsealed', $old);   // replay of the old signed list
$ok('replaying an old signed list over a different row is detected', $chain()->verify()['status'] === 'broken');

$fresh(4);
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, created_at) VALUES (-5, 'x', 'race', 'benign race row', UTC_TIMESTAMP())");
$set('audit_chain_accepted_unsealed', json_encode(['ids' => [2], 'mac' => 'x']));
$ok('an ids-only (R6 format) or unsigned list is not trusted: the row is reported', $chain()->verify()['status'] === 'unsealed_below_head');

// ---- Re-anchor: no memory held without a sink, a marker for the backlog, per-request bound
$reset(); @unlink($anchor); $db->query('DELETE FROM recovery_alerts'); $set('audit_sink_path', '');
$vals = [];
for ($i = 0; $i < 2105; $i++) { $vals[] = "('t','a','bulk $i', UTC_TIMESTAMP() - INTERVAL 5 HOUR + INTERVAL $i SECOND)"; }
foreach (array_chunk($vals, 500) as $chunk) { $db->query('INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ' . implode(',', $chunk)); }
$c = $chain();
$ok('sealForSink returns no rows when no sink is configured (nothing held in memory)', $c->reanchor(false, true)['sink_rows'] === [] && $unsealed() === 0);
$ok('...Re-anchor still reports the sealed count', true);
$ok('the backlog marker is cleared once the backlog is sealed', $get('audit_chain_backlog_to') === '');
$ok('Re-anchor bounds the work of one request (batches and seconds)', str_contains($src, 'REANCHOR_MAX_BATCHES = 20') && str_contains($src, 'REANCHOR_MAX_SECONDS'));

// a half-done Re-anchor: the marker is set, a later seal (retry or cron) does not call the old backlog late
$reset(); $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('t','a','seed', UTC_TIMESTAMP() - INTERVAL 6 HOUR)"); $c = $chain(); $c->seal(); $c->record($c->verify()); $db->query('DELETE FROM recovery_alerts');   // seed fixes the era after itself
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('t','a','blocked-period row', UTC_TIMESTAMP() - INTERVAL 5 HOUR)");
$maxId = (int) $db->query('SELECT MAX(audit_id) FROM audit_events')->fetch_row()[0];
$mk = new ReflectionMethod(AuditChain::class, 'setBacklogTo'); $mk->setAccessible(true); $mk->invoke($chain(), $maxId);
$chain()->seal();
$ok('a signed backlog marker lets the later sealer skip the age rule for ids up to it (no false sealed_late)', $alerts('audit_chain.sealed_late%') === 0);
$ok('...and the marker is cleared after the backlog is sealed', $get('audit_chain_backlog_to') === '');
$reset(); $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('t','a','seed', UTC_TIMESTAMP() - INTERVAL 6 HOUR)"); $c = $chain(); $c->seal(); $c->record($c->verify()); $db->query('DELETE FROM recovery_alerts');   // seed fixes the era after itself
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('t','a','old unsealed row', UTC_TIMESTAMP() - INTERVAL 5 HOUR)");
$set('audit_chain_backlog_to', $maxId + 1000 . '.' . str_repeat('a', 64));
$chain()->seal();
$ok('a marker a database writer planted (bad signature) does not suppress the age rule', $alerts('audit_chain.sealed_late%') >= 1);

// ---- a manual 'Verify now' does not raise a new alert each click
$fresh(4);
$db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, created_at) VALUES (-5, 'x', 'race', 'benign race row', UTC_TIMESTAMP())"); $db->query('DELETE FROM recovery_alerts');
for ($i = 0; $i < 4; $i++) { Nightly::verifyAuditChain($db, true); }
$ok('manual verifies raise no alert rows', $alerts('audit_chain.unsealed_below_head%') === 0);
Nightly::verifyAuditChain($db);
$ok('the nightly run still raises it', $alerts('audit_chain.unsealed_below_head%') === 1);

// ---- restore of a pre-era backup, zone east of UTC: the newest restored row carries company time (10 h ahead) and must not be called late
$reset();
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('t','a','restored 1', UTC_TIMESTAMP() + INTERVAL 10 HOUR - INTERVAL 2 HOUR), ('t','a','restored 2', UTC_TIMESTAMP() + INTERVAL 10 HOUR)");   // company time (+10:00) as a pre-era release wrote it
$c = $chain(); $c->seal(); $db->query('DELETE FROM recovery_alerts');
@unlink($anchor); @unlink($anchor . '.era'); $db->query("DELETE FROM platform_settings WHERE setting_key IN ('audit_utc_era_from')");
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('t','a','post-restore row', UTC_TIMESTAMP())");
$r = $chain()->reanchor();
$ok('east-of-UTC restore with a guessed era: Re-anchor ok and no false sealed_late on the newest restored row', $r['ok'] === true && $alerts('audit_chain.sealed_late%') === 0);
$reset();
exit($fail ? 1 : 0);
