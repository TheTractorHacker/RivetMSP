<?php
// RT-1121 MSP-MONEY-1: deleting the OLDEST audit rows (head truncation) was undetected: the oldest survivor was the trust start and the anchor row still existed.
// The anchor now binds a signed FLOOR (first surviving audit_id + its prev_hash) into a versioned head MAC; only AuditChain::pruneWithFloor() (the retention
// prune, under the floor lock, with a contiguity check) moves it. Real AuditChain, scratch DB, test key.
// Run: SCRATCH_TABLES="audit_events platform_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_money_1.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Audit\AuditChain;
use RivetMSP\Platform\PlatformSettings;

$firstId = fn () => (int) $db->query('SELECT MIN(audit_id) FROM audit_events')->fetch_row()[0];
$status = fn ($c) => $c->verify();
/** a sealed, recorded chain of $old rows created $days days ago followed by $new rows from now (created_at is part of the row hash, so rows must be born old) */
$build = function (int $old, int $new, int $days, int $ret = 365) use ($db, $reset, $chain) {
    $reset();
    for ($i = 0; $i < $old; $i++) { $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test', 'x', 'row', NOW() - INTERVAL $days DAY)"); }
    for ($i = 0; $i < $new; $i++) { $db->query("INSERT INTO audit_events (event_type, action, summary) VALUES ('test', 'x', 'row')"); }
    $c = $chain($ret); $c->seal(); $c->record($c->verify());
};
/** what RetentionService does to audit_events (the real service is exercised in msp_rt1121_money_1b) */
$deleter = fn (int $days) => function (int $auditDays) use ($db) { if ($auditDays < 1) { return []; } $db->query("DELETE FROM audit_events WHERE created_at < NOW() - INTERVAL $auditDays DAY"); return ["audit_events" => $db->affected_rows]; };
$fileHead = fn () => json_decode((string) file_get_contents($anchor), true);
/** write a version 1 head (what 26.11.x wrote: no floor) into the file and the database mirror */
$writeV1 = function () use ($db, $anchor, $chain) {
    $c = $chain(); $m = new ReflectionMethod(AuditChain::class, 'headMac'); $m->setAccessible(true);
    $a = json_decode((string) file_get_contents($anchor), true);
    $v1 = ['id' => $a['id'], 'hash' => $a['hash'], 'at' => $a['at'], 'kid' => $a['kid'], 'from' => $a['from'], 'mode' => $a['mode']];
    $v1['mac'] = $m->invoke($c, (int) $a['id'], (string) $a['hash'], (string) $a['at'], (string) $a['kid'], (int) $a['from'], (string) $a['mode']);
    file_put_contents($anchor, json_encode($v1));
    PlatformSettings::set($db, 'audit_chain_head', json_encode($v1));
};

// ---- the attack at retention 365 and at retention 0, with and without the database head mirror ----
foreach ([365, 0] as $ret) {
    foreach (['mirror kept', 'mirror wiped'] as $variant) {
        $fresh(8); $add(2); $c = $chain($ret); $c->seal(); $c->record($c->verify());
        $ok("[$ret/$variant] setup: intact chain verifies and carries a floor", $chain($ret)->verify()['status'] === 'ok' && isset($fileHead()['fid']) && (int) $fileHead()['v'] === 2);
        $f = $firstId();
        $db->query('DELETE FROM audit_events WHERE audit_id < ' . ($f + 5));   // the oldest rows, the anchor/head row survives
        if ($variant === 'mirror wiped') { PlatformSettings::set($db, 'audit_chain_head', ''); }
        $r = $chain($ret)->verify();
        $ok("[$ret/$variant] MONEY-1 head truncation is detected", $r['status'] === 'broken');
        $ok("[$ret/$variant] ...with the distinct cause floor_mismatch", ($r['cause'] ?? '') === 'floor_mismatch');
        // the next record() must not launder it: a failed verify records nothing, and a following successful-looking path does not exist
        $c2 = $chain($ret); $c2->record($r); $ok("[$ret/$variant] recording the broken result does not move the anchor", $chain($ret)->verify()['status'] === 'broken');
        // sealing new rows does not turn the gap into a baseline either
        $add(1); $chain($ret)->seal(); $ok("[$ret/$variant] new events do not heal it", $chain($ret)->verify()['status'] === 'broken');
    }
}

// the old behaviour: a cut that "retention would explain" (head recorded long ago) is now ALSO a break, only the prune may do it
$fresh(6); $add(2); $c = $chain(30); $c->seal(); $c->record($c->verify()); $backdate(40);
$db->query('DELETE FROM audit_events WHERE audit_id <= ' . ($firstId() + 5));
$ok('MONEY-1 a backdated head no longer explains a manual DELETE of the oldest rows', $chain(30)->verify()['status'] === 'broken');

// a forged floor cannot be written without the key
$fresh(6); $a = $fileHead(); $a['fid'] = $a['fid'] + 3; file_put_contents($anchor, json_encode($a));
$ok('MONEY-1 editing the floor in the anchor file breaks its signature', $chain()->verify()['status'] === 'broken');
$fresh(6); $a = $fileHead(); unset($a['v'], $a['fid'], $a['fprev']); file_put_contents($anchor, json_encode($a));
$ok('MONEY-1 stripping the floor from a v2 anchor (downgrade to v1) fails its signature', $chain()->verify()['status'] === 'broken');

// ---- upgrade: a v1 head, trust on first use, no false alert ----
$build(3, 3, 364);   // r2: the oldest survivor of a pre-upgrade prune is about as old as the retention horizon (that is what makes the cut plausible)
$db->query('DELETE FROM audit_events WHERE audit_id < ' . ($firstId() + 1));   // retention already ran before the upgrade: oldest survivor does not follow genesis
$writeV1();
$ok('upgrade: a v1 anchor over an already-pruned chain still verifies (no false tamper alert)', $chain(365)->verify()['status'] === 'ok');
$c = $chain(365); $c->record($c->verify());
$ok('upgrade: the first record() adds the floor from the current oldest row', isset($fileHead()['fid']) && (int) $fileHead()['fid'] === $firstId());
$ok('upgrade: ...and verify() is still ok afterwards', $chain(365)->verify()['status'] === 'ok');
$db->query('DELETE FROM audit_events WHERE audit_id < ' . ($firstId() + 2));
$ok('upgrade: ...and from then on a cut is detected', $chain(365)->verify()['status'] === 'broken');

// ---- the legitimate prune ----
$build(5, 7, 400);
$res = $chain(365)->pruneWithFloor($deleter(365), 365);
$ok('prune: removed the old rows', (int) ($res['pruned']['audit_events'] ?? 0) === 5);
$ok('prune: the floor moved to the new oldest row', (int) $fileHead()['fid'] === $firstId());
$r = $chain(365)->verify(); $ok('prune: the chain verifies after a legitimate prune', $r['status'] === 'ok');
$c = $chain(365); $c->record($r); $ok('prune: and still after record()', $chain(365)->verify()['status'] === 'ok');
$ok('prune: the database mirror carries the same floor', (int) json_decode(PlatformSettings::get($db, 'audit_chain_head', ''), true)['fid'] === (int) $fileHead()['fid']);
$ok('prune: the pending marker is cleared', PlatformSettings::get($db, 'audit_chain_prune_pending', 'x') === '');
$db->query('DELETE FROM audit_events WHERE audit_id < ' . ($firstId() + 1));
$ok('prune: a manual cut after a prune is still detected', $chain(365)->verify()['status'] === 'broken');

// retention only touches rows older than the window: nothing to do leaves the floor alone
$fresh(6); $before = $fileHead(); $res = $chain(365)->pruneWithFloor($deleter(365), 365);
$ok('prune: nothing old enough leaves the anchor floor unchanged', $fileHead()['fid'] === $before['fid'] && $chain(365)->verify()['status'] === 'ok');

// the audit trail is looked at once a day
$build(3, 2, 400); $n = 0; $cnt = function (int $d) use (&$n, $deleter) { $n++; return $deleter(365)($d); };
$chain(365)->pruneWithFloor($cnt, 365); $r2 = $chain(365)->pruneWithFloor($cnt, 365);
$ok('prune: a second call the same day does not walk the chain again (audit horizon 0 passed)', str_contains($r2['audit'], 'nothing past the horizon') || str_contains($r2['audit'], 'already pruned today'));

// retention emptied the whole trail (a quiet install): legitimate, and new events chain on
$build(5, 0, 500, 30);
$res = $chain(30)->pruneWithFloor($deleter(30), 30);
$ok('prune all: every sealed row removed', (int) $db->query('SELECT COUNT(*) FROM audit_events')->fetch_row()[0] === 0);
$ok('prune all: verify reports empty, not a wipe', in_array($chain(30)->verify()['status'], ['ok', 'empty'], true));
$add(3); $chain(30)->seal(); $r = $chain(30)->verify();
$ok('prune all: new events chain on from genesis and verify ok', $r['status'] === 'ok' && $r['checked'] === 3);
$c = $chain(30); $c->record($r); $ok('prune all: record() keeps it ok', $chain(30)->verify()['status'] === 'ok');
$db->query('DELETE FROM audit_events'); $ok('prune all: a real wipe afterwards is still detected', $chain(30)->verify()['status'] === 'broken');

// entries sealed WHILE the prune runs (a busy install) must not look like "nothing was pruned": as many rows are sealed as are deleted here
$build(5, 2, 400);
$busy = function (int $d) use ($db, $add, $chain) { $add(5); $chain(365)->seal(); if ($d < 1) { return ['audit_events' => 0]; }   // R6: pruneWithFloor() deletes the audit rows itself and calls this with 0 (the other tables): a 0-day DELETE here removed fresh rows whenever the clock ticked a second (1-2 % flake)
    $db->query("DELETE FROM audit_events WHERE created_at < NOW() - INTERVAL $d DAY"); return ['audit_events' => $db->affected_rows]; };
$res = $chain(365)->pruneWithFloor($busy, 365);
$ok('prune: rows sealed during the prune do not hide it (floor moved)', str_contains($res['audit'], 'floor moved'));
$ok('prune: ...and the chain verifies', $chain(365)->verify()['status'] === 'ok');

// retention 0 keeps everything: the callback gets 0 and nothing is pruned
$fresh(4); $got = null; $chain(0)->pruneWithFloor(function (int $d) use (&$got) { $got = $d; return []; }, 0);
$ok('prune: retention 0 passes 0 to the prune (keep forever)', $got === 0);

// a broken chain is never cleaned up by the prune
$build(4, 4, 400);
$db->query('DELETE FROM audit_events WHERE audit_id = ' . ($firstId() + 6));
$got = null; $res = $chain(365)->pruneWithFloor(function (int $d) use (&$got, $db) { $got = $d; return []; }, 365);
$ok('prune: a chain that does not verify is not pruned (callback told 0)', $got === 0 && str_contains($res['audit'], 'skipped'));

// a "prune" that cuts rows that are NOT older than the window (the attacker's DELETE dressed up as retention) does not move the floor
$build(2, 6, 400);   // two rows really are past the horizon, so the prune path runs; the callback then cuts a THIRD, fresh row too
$evil = function (int $d) use ($db) { $db->query('DELETE FROM audit_events WHERE audit_id < ' . ((int) $db->query('SELECT MIN(audit_id) FROM audit_events')->fetch_row()[0] + 3)); return ['audit_events' => 3]; };
$res = $chain(365)->pruneWithFloor($evil, 365);
$ok('prune: rows that are not older than the window never move the floor', str_contains($res['audit'], 'FLOOR NOT MOVED'));
$r = $chain(365)->verify(); $ok('prune: ...and verify fails closed as a floor mismatch (r2: the signed marker planned a cut of 2 rows, the over-cut is not explained by it, so it is NOT labelled a failed prune)', $r['status'] === 'broken' && $r['cause'] === 'floor_mismatch');

// the floor write failing after a real prune: fail closed (floor_stale), not silently ok
$build(3, 5, 400); $savedAnchor = file_get_contents($anchor);
$brk = function (int $d) use ($anchor) { @unlink($anchor); mkdir($anchor); return []; };   // R4: the chain deletes the audit prefix itself (era-aware); the callable only breaks the anchor path (now a directory: it cannot be replaced)
$res = $chain(365)->pruneWithFloor($brk, 365);
$ok('prune: a failed floor write is reported', str_contains($res['audit'], 'FLOOR NOT MOVED'));
$ok('prune: ...and the pending marker stays', PlatformSettings::get($db, 'audit_chain_prune_pending', '') !== '');
@rmdir($anchor); file_put_contents($anchor, $savedAnchor);   // the old (pre-prune) signed anchor is back: the floor write 'failed'
$ok('r2 MONEY: a failed floor write after a correct prune is labelled floor_stale (signed marker matches the oldest survivor)', ($r = $chain(365)->verify()) && $r['status'] === 'broken' && $r['cause'] === 'floor_stale');
// a DB-only attacker: truncate the head and write a marker of their own: not trusted (no key => no valid mac)
$fresh(8); $db->query('DELETE FROM audit_events WHERE audit_id < ' . ($firstId() + 4));
PlatformSettings::set($db, 'audit_chain_prune_pending', json_encode(['at' => gmdate('c'), 'bid' => 1, 'bh' => 'x', 'old' => 1, 'mac' => 'forged']));
$r = $chain(365)->verify(); $ok('r2 MONEY: a forged prune marker does not turn a truncation into floor_stale (no Re-anchor hint)', $r['status'] === 'broken' && $r['cause'] === 'floor_mismatch' && !str_contains($r['reason'], 'floor write failed'));
PlatformSettings::set($db, 'audit_chain_prune_pending', '1');
$r = $chain(365)->verify(); $ok('r2 MONEY: ...nor does a bare non-empty flag', $r['status'] === 'broken' && $r['cause'] === 'floor_mismatch');
// a retention prune over rows dated in two zones (non-contiguous created_at < cutoff): pruned by audit_id prefix, chain stays verifiable
$reset();
foreach ([['old', 'NOW() - INTERVAL 400 DAY'], ['young', 'NOW()'], ['old', 'NOW() - INTERVAL 400 DAY'], ['young', 'NOW()'], ['young', 'NOW()']] as [$k, $at]) { $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test', '$k', 'row', $at)"); }
$c = $chain(365); $c->seal(); $c->record($c->verify());
$svc = $deleter(365);
$res = $chain(365)->pruneWithFloor($svc, 365);
$v = $chain(365)->verify();
$ok('r2 MONEY: a non-contiguous created_at cut is pruned by audit_id prefix and the chain still verifies (' . $res['audit'] . ')', $v['status'] === 'ok' && !str_contains($res['audit'], 'FLOOR NOT MOVED') && (int) $db->query('SELECT COUNT(*) FROM audit_events')->fetch_row()[0] === 4);
// the TOFU upgrade does not adopt an implausible cut (rows minutes old at retention 365)
$fresh(6); $add(2); $c = $chain(); $c->seal(); $c->record($c->verify());
$db->query('DELETE FROM audit_events WHERE audit_id < ' . ($firstId() + 4));
$writeV1();
$c = $chain(365); $r = $c->verify(); $c->record($r);
$ok('r2 MONEY: the first record() after the upgrade does not sign in a cut retention cannot explain, and verify warns', !isset($fileHead()['fid']) && ($r['warning'] ?? '') === 'unexplained_cut');
$reset();

$reset();
exit($fail ? 1 : 0);
