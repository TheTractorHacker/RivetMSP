<?php
// RT-1121 round 5 MONEY (MONEY-9 audit follow-ups): real AuditChain / RecoveryAlerts / Nightly on a scratch DB.
//  - a forged unsealed row at or below the newest sealed id (negative id, id gap) is reported: verify() = unsealed_below_head, Nightly raises an alert
//  - the era is not silently re-initialised once the chain has sealed rows (deleted file + mirror), nor by a racing loser; a stale era file does not beat the signed mirror
//  - Re-anchor seals the backlog written while sealing was blocked without calling it late
//  - an empty mirror next to a just-written era file is healed silently; the setup genesis move takes the .era file with it
//  - the prune treats rows below the era as old only when both readings agree
// Run: SCRATCH_TABLES="audit_events platform_settings recovery_alerts recovery_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r5_money_audit.php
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

// ---- MONEY-9: unsealed rows below the head
foreach ([['negative id', -7], ['id gap', 'gap']] as [$label, $id]) {
    $fresh(6);
    $db->query('DELETE FROM recovery_alerts');
    $ok("[$label] clean chain verifies ok", $chain()->verify()['status'] === 'ok');
    if ($id === 'gap') {
        $db->query("UPDATE audit_events SET row_hash = NULL, prev_hash = NULL WHERE audit_id = 2");   // a sealed row turned back into an unsealed one
        $db->query("DELETE FROM audit_events WHERE audit_id = 3");
        $db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, created_at) VALUES (3,'payment_provider.edit','edit','Admin One changed the Stripe webhook secret',UTC_TIMESTAMP() - INTERVAL 2 DAY)");
    } else {
        $db->query("INSERT INTO audit_events (audit_id, event_type, action, summary, created_at) VALUES ($id,'payment_provider.edit','edit','Admin One changed the Stripe webhook secret',UTC_TIMESTAMP() - INTERVAL 2 DAY)");
    }
    $c = $chain(); $c->seal();
    $v = $chain()->verify();
    if ($id === 'gap') {
        $ok("[$label] the walk itself breaks on a hole in the chain (already detected)", in_array($v['status'], ['broken', 'unsealed_below_head'], true));
    } else {
        $ok("[$label] never sealed by seal(), yet reported: status unsealed_below_head, late_unsealed=1", $v['status'] === 'unsealed_below_head' && $v['late_unsealed'] === 1 && str_contains($v['reason'], '#-7'));
        $r = \RivetMSP\Platform\Nightly::verifyAuditChain($db);
        $ok("[$label] Nightly raises a recovery alert", $r['status'] === 'unsealed_below_head' && $alerts('audit_chain.unsealed_below_head%') === 1);
        $db->query('DELETE FROM audit_events WHERE audit_id < 1');
        \RivetMSP\Platform\Nightly::verifyAuditChain($db);
        $ok("[$label] removing the row clears the alert", $alerts('audit_chain.unsealed_below_head%') === 0 && $chain()->verify()['status'] === 'ok');
    }
}
$reset(); $db->query("INSERT INTO audit_events (audit_id, event_type, action, summary) VALUES (-3,'t','x','forged')");
$ok('a negative-id row on an otherwise empty chain is reported too', $chain()->verify()['late_unsealed'] === 1);

// ---- era: not silently re-initialised after the chain sealed rows
$fresh(3);
$era0 = $chain()->trustedUtcEra();
@unlink($eraFile); $db->query("DELETE FROM platform_settings WHERE setting_key = 'audit_utc_era_from'");
$insertChild();
$ok('mirror and file both deleted after sealing: a new audit insert does not fix a new era silently', $fileEra() === null && $eraRaw() === '');
$chain()->seal();
$ok('...the seal path treats it as untrusted (alert, era 0)', $chain()->trustedUtcEra() === null && $alerts('audit_chain.era_invalid%') >= 1);
$reset(); @unlink($anchor);   // fresh install, never sealed, no anchor: the first insert still fixes the era
$insertChild();
$ok('a fresh install (nothing ever sealed) still fixes the era at the first UTC insert', $fileEra() !== null && $fileEra() >= 1 && $eraRaw() !== '');
// R3-to-R4 upgrade: signed mirror, no file -> the first insert writes the file from the mirror
$fresh(3); $signed = $eraRaw(); @unlink($eraFile);
$insertChild();
$ok('signed mirror and no file: the first insert writes the file from the mirror (window closed)', $fileEra() === (int) explode('.', $signed)[0] && $eraRaw() === $signed);

// ---- race: only the process whose link() won reports success
$fresh(2); @unlink($eraFile);
$c = $chain(); $w = new ReflectionMethod(AuditChain::class, 'writeEraFile'); $w->setAccessible(true);
$ok('first writer wins', $w->invoke($c, 5) === true && $fileEra() === 5);
$ok('the loser of a race gets false (and so never writes its own id to the mirror)', $w->invoke($c, 9) === false && $fileEra() === 5);
// an empty mirror next to a file written moments ago is healed without an alert; a deleted mirror next to an OLD file still alerts
$fresh(3); $db->query('DELETE FROM recovery_alerts');
$db->query("DELETE FROM platform_settings WHERE setting_key = 'audit_utc_era_from'");
$chain()->seal();
$ok('empty mirror + fresh file: healed silently', $alerts('audit_chain.era_invalid%') === 0 && $eraRaw() !== '');
$db->query("DELETE FROM platform_settings WHERE setting_key = 'audit_utc_era_from'"); touch($eraFile, time() - 3600);
$chain()->seal();
$ok('empty mirror + old file: still alerts', $alerts('audit_chain.era_invalid%') === 1);

// ---- Re-anchor prefers the restored database's signed era over a stale invalid file
$fresh(3); $c = $chain(); $c->seal();
$good = $c->trustedUtcEra();
file_put_contents($eraFile, json_encode(['era' => 1, 'mac' => str_repeat('0', 64)]));
$set('audit_utc_era_from', $good . '.' . hash_hmac('sha256', 'audit-utc-era|' . $good, (new ReflectionMethod(AuditChain::class, 'deriveKey'))->invoke(null)));
$chain()->reanchor();
$ok('stale/invalid era file does not override a valid signed mirror on Re-anchor', $fileEra() === $good);

// ---- setup restore moves the era file with the genesis anchor
$reset();
$ok('(setup state) a genesis anchor exists', is_file($anchor));
file_put_contents($eraFile, json_encode(['era' => 1, 'mac' => 'x']));
$to = AuditChain::setGenesisAnchorAside($anchor);
$ok('the genesis anchor is moved aside and its .era file goes with it', $to !== null && !is_file($eraFile) && is_file($to . '.era'));
@unlink($to); @unlink($to . '.era');

// ---- Re-anchor seals the blocked backlog without a 'sealed late' alert
$reset(); @unlink($anchor); $db->query('DELETE FROM recovery_alerts');
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('t','a','x', UTC_TIMESTAMP() - INTERVAL 2 HOUR), ('t','b','x', UTC_TIMESTAMP() - INTERVAL 100 MINUTE)");
$res = $chain()->reanchor(false, true);
$ok('Re-anchor (new chain) accepted the rows', $res['ok'] === true);
$sealed = (int) $db->query('SELECT COUNT(*) FROM audit_events WHERE row_hash IS NOT NULL')->fetch_row()[0];
$ok('...and sealed the backlog itself', $sealed === 2);
$ok('...with no sealed_late alert for time spent blocked', $alerts('audit_chain.sealed_late%') === 0);
// the age rule still applies to rows written afterwards
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('forged','e','x', UTC_TIMESTAMP() - INTERVAL 2 HOUR)");
$c = $chain(); $c->seal();
$ok('a backdated row inserted after Re-anchor is still reported', count($c->lateSealedIds()) === 1);

// ---- source properties
$src = file_get_contents(dirname(__DIR__) . '/src/Audit/AuditChain.php');
$ok('prune: rows below the era need BOTH readings to be old', str_contains($src, '(audit_id < " . (int) $era . " AND $oldUtc AND $oldLocal)'));
$ns = file_get_contents(dirname(__DIR__) . '/src/Platform/Nightly.php');
$ok('Nightly keeps the sink copy running and reports a switched-off seal while the anchor is missing', str_contains($ns, '$inUse') && str_contains($src, 'public function inUse') && str_contains($src, '$this->key !== null && $this->hasAnyRows()'));   // R6: the in-use rule moved into AuditChain::inUse(), shared with ChainedAudit::chainFor
$ok('the era file is chowned like the anchor', str_contains($src, 'chownLikeDir($this->eraFile())'));

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
