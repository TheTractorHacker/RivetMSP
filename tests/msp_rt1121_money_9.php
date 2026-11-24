<?php
// RT-1121 MSP-MONEY-9: seal() signs every unsealed audit row with the install's key whatever its origin, so a row a database writer inserted (even backdated)
// was sealed and verified as genuine, silently. Every application writer seals its own row at once, so seal() now reports rows that stayed unsealed more than
// 30 minutes or are dated before the row sealed ahead of them (alert audit_chain.sealed_late). The rows are still sealed; this is detection, documented in
// docs/AUDIT_CHAIN.md. Real AuditChain, scratch DB.
// Run: SCRATCH_TABLES="audit_events platform_settings recovery_alerts recovery_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_money_9.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Audit\AuditChain;

$ins = fn (string $at, string $who = 'x') => $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test', '$who', 'row', $at)");
$alerts = fn () => (int) $db->query("SELECT COUNT(*) FROM recovery_alerts WHERE alert_key LIKE 'audit_chain.sealed_late%'")->fetch_row()[0];

$fresh(3);
$ins('NOW()'); $c = $chain(); $c->seal();
$ok('a row sealed right after it was written is not reported', $c->lateSealedIds() === [] && $alerts() === 0);
$ins('NOW() - INTERVAL 3 HOUR', 'forged'); $c = $chain(); $s = $c->seal();
$ok('CHAIN-MSP-4: a row inserted by someone else and still unsealed hours later is sealed but reported', count($s) === 1 && in_array((int) $s[0]['audit_id'], $c->lateSealedIds(), true));   // r2: the row dated before it (its predecessor) is reported too
$ok('...and an alert is raised', $alerts() === 1);
$ok('...while the chain still verifies (the seal itself cannot tell)', $chain()->verify()['status'] === 'ok');
$ins('NOW() - INTERVAL 5 MINUTE'); $c = $chain(); $c->seal();
$ok('a row a few minutes old (cron tick lag, automation events written without a seal) is not reported', $c->lateSealedIds() === []);
$ins('NOW()'); $ins('NOW() - INTERVAL 2 DAY', 'backdated'); $c = $chain(); $c->seal();
$ok('a backdated row dated well before the row sealed ahead of it is reported', count($c->lateSealedIds()) >= 1);
$ok('without any new row nothing is reported', ($c = $chain()) && $c->seal() === [] && $c->lateSealedIds() === []);
$src = file_get_contents(dirname(__DIR__) . '/src/Audit/ChainedAudit.php');
$ok('every application writer seals at insert time (ChainedAudit seals under the same lock)', str_contains($src, 'sealForSink(') && str_contains($src, '$chain->lock()'));
$doc = file_get_contents(dirname(__DIR__) . '/docs/AUDIT_CHAIN.md');
$ok('the structural limit is documented', str_contains($doc, 'MSP-MONEY-9') && str_contains($doc, 'sealed_late'));
$reset();
exit($fail ? 1 : 0);
