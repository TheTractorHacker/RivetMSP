<?php
// MSP-DS-173 (re-review M3-17): the retention window that explains a gap came from DB-writable config_audit_retention_days with no floor on the web and 0 in cron.
// One function (AuditChain::effectiveRetentionDays / retentionFromSettings, used by cron too) applies the compliance and SecurityBaseline floors.
// Run: SCRATCH_TABLES="audit_events platform_settings settings" bash tests/lib/with_scratch_db.sh php tests/msp_m3_17.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Audit\AuditChain;

$ok('M3-17 retentionFromSettings floors a tiny value at the baseline (90)', method_exists(AuditChain::class, 'retentionFromSettings') && AuditChain::retentionFromSettings(1, 'none') >= 90);
$ok('M3-17 0 keeps forever (no floor turns it into a window)', AuditChain::retentionFromSettings(0, 'none') === 0);
$ok('M3-17 a normal value is untouched', AuditChain::retentionFromSettings(365, 'none') === 365);
$ok('M3-17 cron.php uses the same function', str_contains((string) file_get_contents(dirname(__DIR__) . '/cron/cron.php'), 'AuditChain::retentionFromSettings('));

$wipe = function (int $storedDays, ?int $globalDays, int $headAgeDays) use ($db, $reset, $add, $chain, $backdate, $set) {
    $reset(); $db->query('DELETE FROM settings'); $db->query("INSERT INTO settings (company_id, config_current_database_version, config_audit_retention_days) VALUES (1, '0', $storedDays)");
    if ($globalDays === null) { unset($GLOBALS['config_audit_retention_days']); } else { $GLOBALS['config_audit_retention_days'] = $globalDays; }
    $add(4); $c = $chain(); $c->seal(); $c->record($c->verify()); $backdate($headAgeDays);
    $db->query('DELETE FROM audit_events');
    return new AuditChain($db, null, $GLOBALS['__anchor'], null);   // default retention, as production callers build it
};
$GLOBALS['__anchor'] = $anchor;
$ins = $db->query('SELECT COUNT(*) FROM settings'); $canSettings = $ins !== false;
$ok('M3-17 setup: settings table is there', $canSettings);

// web: stored 1 day (DB writer lowered it) and the global says 1: a wipe of a 40 day old head must NOT be explained
$c = $wipe(1, 1, 40);
$ok('M3-17 web: a stored retention of 1 day does not explain a wipe (floored)', $c->verify()['status'] === 'broken');
// cron: no globals loaded; a legitimate 365 day retention explains a wipe of a head recorded 400 days ago
$c = $wipe(365, null, 400);
// RT-1121 MSP-MONEY-1: a version 2 anchor carries a signed floor, so no retention window explains a wipe any more (only AuditChain::pruneWithFloor() moves the
// floor; tests/msp_rt1121_money_1.php). The stored retention still decides how much the cron prune deletes, it just can no longer excuse a manual DELETE.
$ok('M3-17 cron: even a legitimate-looking old gap is not explained by the stored retention (MSP-MONEY-1)', $c->verify()['status'] === 'broken');
$c = $wipe(0, null, 400);
$rr = $c->verify(); $ok("M3-17 keep-forever (0) explains nothing", $rr["status"] === "broken"); if ($rr["status"] !== "broken") { var_dump($rr["status"], $rr["reason"]); }

// R3: version 1 heads (an upgraded install, or one whose floor TOFU kept at v1) are still explained by the STORED retention through the default constructor
// (new AuditChain($db, null, $anchor, null) -> effectiveRetentionDays()): the v2 cases above all say 'broken' whatever the setting is, so they no longer cover that read.
$wipeV1 = function (int $storedDays, int $headAgeDays) use ($db, $reset, $add, $chain, $backdate, $anchor) {
    $reset(); $db->query('DELETE FROM settings'); $db->query("INSERT INTO settings (company_id, config_current_database_version, config_audit_retention_days) VALUES (1, '0', $storedDays)");
    unset($GLOBALS['config_audit_retention_days']);
    $add(4); $c = $chain(); $c->seal(); $c->record($c->verify());
    $m = new ReflectionMethod(AuditChain::class, 'headMac'); $m->setAccessible(true);   // strip the floor: what 26.11.x wrote
    $a = json_decode((string) file_get_contents($anchor), true);
    $v1 = ['id' => $a['id'], 'hash' => $a['hash'], 'at' => $a['at'], 'kid' => $a['kid'], 'from' => $a['from'], 'mode' => $a['mode']];
    $v1['mac'] = $m->invoke($c, (int) $a['id'], (string) $a['hash'], (string) $a['at'], (string) $a['kid'], (int) $a['from'], (string) $a['mode']);
    file_put_contents($anchor, json_encode($v1));
    \RivetMSP\Platform\PlatformSettings::set($db, 'audit_chain_head', json_encode($v1));
    $backdate($headAgeDays);
    $db->query('DELETE FROM audit_events');
    return new AuditChain($db, null, $anchor, null);
};
$ok('M3-17 v1 head, stored retention 1 (floored to 90): a wipe of a 40 day old head is NOT explained', $wipeV1(1, 40)->verify()['status'] === 'broken');
$r = $wipeV1(365, 400)->verify();
$ok('M3-17 v1 head, stored retention 365: a wipe of a head recorded 400 days ago IS explained by the stored retention (default constructor reads it)', $r['status'] !== 'broken');
$ok('M3-17 v1 head, stored retention 0 (keep forever): nothing explains a wipe', $wipeV1(0, 400)->verify()['status'] === 'broken');
$reset(); $db->query('DELETE FROM settings');
exit($fail ? 1 : 0);
