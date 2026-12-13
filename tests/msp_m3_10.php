<?php
// MSP-DS-173 (re-review M3-10): DELETE audit_id <= N with later rows surviving used to read ok because the oldest surviving row follows the head's hash.
// A cut older than the head is accepted only when the retention window explains it. Real AuditChain, scratch DB.
// Run: SCRATCH_TABLES="audit_events platform_settings" bash tests/lib/with_scratch_db.sh php tests/msp_m3_10.php
require __DIR__ . '/lib/audit_chain_m3.php';

$fresh(6); $add(2); $c = $chain(); $c->seal();          // anchor at row 6 (recorded); rows 7, 8 sealed since
$db->query('SELECT 1');
$r0 = $chain()->verify();
$ok('setup: the chain with rows after the head verifies', $r0['status'] === 'ok');
$first = (int) $db->query('SELECT MIN(audit_id) FROM audit_events')->fetch_row()[0];
$db->query('DELETE FROM audit_events WHERE audit_id <= ' . ($first + 5));   // up to and including the anchored head row; rows 7, 8 survive and follow its hash
$r = $chain()->verify();
$ok('M3-10 DELETE up to the head with later rows surviving is broken (the survivor follows the head hash)', $r['status'] === 'broken');

// the same cut used to be "legitimate when the head is older than the retention window". RT-1121 MSP-MONEY-1: nothing explains a DELETE by date any more;
// only AuditChain::pruneWithFloor() (the retention job) moves the signed floor, so a manual cut is a break whatever the retention window says.
$fresh(6); $add(2); $c = $chain(); $c->seal(); $c->record($c->verify()); $backdate(40);
$first = (int) $db->query('SELECT MIN(audit_id) FROM audit_events')->fetch_row()[0];
$db->query('DELETE FROM audit_events WHERE audit_id <= ' . ($first + 5));
$ok('M3-10 ...and is NOT accepted just because the head is older than a 30 day window (MSP-MONEY-1: inverted)', $chain(30)->verify()['status'] === 'broken');
$ok('M3-10 ...nor when retention keeps forever', $chain(0)->verify()['status'] === 'broken');

// RT1121-R3: the head row itself is gone, and nothing was recorded after the seal (the head stays at row 6), while the head is older than the window
foreach ([30, 0] as $ret) {
    $fresh(6); $add(2); $c = $chain(); $c->seal(); $backdate(40);    // no record() here: the head is the sealed row 6
    $first = (int) $db->query('SELECT MIN(audit_id) FROM audit_events')->fetch_row()[0];
    $db->query('DELETE FROM audit_events WHERE audit_id <= ' . ($first + 5));   // the head row goes, rows 7 and 8 survive
    $ok("M3-10/R3 head row deleted and older than the window is broken at retention $ret", $chain($ret)->verify()['status'] === 'broken');
}

// MSP-MONEY-1 (inverted from "ordinary retention of the oldest rows while the head row survives is still accepted"): deleting the oldest rows by hand is a break
foreach ([365, 0] as $ret) {
    $fresh(6); $db->query('DELETE FROM audit_events WHERE audit_id <= (SELECT m FROM (SELECT MIN(audit_id) + 1 AS m FROM audit_events) t)');
    $ok("M3-10/MONEY-1 deleting the oldest rows while the head row survives is detected at retention $ret", $chain($ret)->verify()['status'] === 'broken');
}
$reset();
exit($fail ? 1 : 0);
