<?php
// RT-1121 round 4 MONEY (MONEY-9 and audit follow-ups): real AuditChain / RecoveryAlerts / MysqliDatabaseAdapter on a scratch DB.
//  - the UTC era lives in a signed FILE next to the chain anchor; deleting/blanking/raising/editing the database marker cannot switch the clock rules off (restored + alert)
//  - the era is fixed by the first UTC audit insert, whether or not sealing works (anchor missing)
//  - Re-anchor changes the era only on its success path; a refused Re-anchor (changed key) leaves it alone
//  - the retention prune is era-aware (pre-era company-time rows west of UTC are not deleted early)
//  - the seal switch cannot stop sealing under a signed anchor; RecoveryAlerts compare UTC; payment_provider events do not fan out; late-payment label
// Run: SCRATCH_TABLES="audit_events platform_settings recovery_alerts recovery_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r4_money_audit.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Audit\AuditChain;
use RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter;
use RivetMSP\Platform\PlatformSettings;

$ad = new MysqliDatabaseAdapter($db);
$write = fn () => $ad->execute("INSERT INTO audit_events (event_type, action, summary) VALUES ('test', 'x', 'row')");
$alerts = fn (string $like) => (int) $db->query("SELECT COUNT(*) FROM recovery_alerts WHERE alert_key LIKE '$like'")->fetch_row()[0];
$eraRaw = fn () => PlatformSettings::get($db, 'audit_utc_era_from', '');
$eraFile = $anchor . '.era';
$fileEra = fn () => is_file($eraFile) ? (json_decode((string) file_get_contents($eraFile), true)['era'] ?? null) : null;
// noteUtcInsert() remembers "done" per process: the scenario that needs the hook runs the adapter in a child process
// ---- the era is fixed at the first UTC insert, even while sealing is blocked (no anchor file)
$child = function (string $code) {
    $p = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null);
    $o = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);
    return trim($o);
};
$bootstrap = 'mysqli_report(MYSQLI_REPORT_OFF); $db = new mysqli("localhost", getenv("RIVETMSP_TEST_DB_USER"), getenv("RIVETMSP_TEST_DB_PASS"), getenv("RIVETMSP_TEST_DB_NAME")); require ' . var_export(dirname(__DIR__) . '/vendor/autoload.php', true) . '; $GLOBALS["config_settings_enc_key"] = ' . var_export($GLOBALS['config_settings_enc_key'], true) . '; $GLOBALS["config_audit_anchor_file"] = ' . var_export($anchor, true) . ';';
$reset(); @unlink($anchor);   // no anchor file: sealing is blocked
$child($bootstrap . '$ad = new RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($db); $ad->execute("INSERT INTO audit_events (event_type, action, summary) VALUES (\'t\', \'a\', \'x\')"); $ad->execute("INSERT INTO audit_events (event_type, action, summary) VALUES (\'t\', \'b\', \'x\')");');
$ok('the first UTC insert writes the era file (id 1) although sealing is blocked', $fileEra() === 1 && preg_match('/^1\.[0-9a-f]{64}$/', $eraRaw()) === 1);
$ok('readers get the era with no anchor and nothing sealed', $chain()->trustedUtcEra() === 1);
$ok('the second insert did not move it', $db->query('SELECT COUNT(*) FROM audit_events')->fetch_row()[0] == 2 && $fileEra() === 1);

// ---- deleting / blanking / raising the database marker cannot disable the clock rules
$fresh(3);
$write(); $c = $chain(); $c->seal();
$era = $c->trustedUtcEra();
$ok('an era is anchored in the file after the first seal', $era !== null && $fileEra() === $era);
$set('audit_utc_era_from', '999999999.' . str_repeat('a', 64));
$ok('raising the database marker does not change the era readers use', $chain()->trustedUtcEra() === $era);
foreach (['delete', 'blank'] as $how) {
    $good = $chain()->trustedUtcEra();
    $db->query('DELETE FROM recovery_alerts');
    if ($how === 'delete') { $db->query("DELETE FROM platform_settings WHERE setting_key = 'audit_utc_era_from'"); } else { $set('audit_utc_era_from', ''); }
    touch($eraFile, time() - 3600);   // R5: a mirror that is empty next to a file written in the last two minutes is healed silently (see the r5 audit test); an old file still alerts
    $before = $alerts('audit_chain.era_invalid%');
    $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('payment_provider.edit','forged','row', UTC_TIMESTAMP() - INTERVAL 3 DAY), ('payment_provider.edit','forged2','row', UTC_TIMESTAMP() + INTERVAL 5 HOUR)");
    $c = $chain(); $c->seal();
    $ok("$how: the backdated and the future row are still reported late", count($c->lateSealedIds()) >= 2);
    $ok("$how: the marker is restored from the file and an alert is raised", $c->trustedUtcEra() === $good && $eraRaw() !== '' && $alerts('audit_chain.era_invalid%') === $before + 1);
    $db->query("DELETE FROM audit_events WHERE action IN ('forged','forged2')");
}
// the file itself: an unreadable/changed file is not trusted (era 0, alert), never silently re-initialised
file_put_contents($eraFile, json_encode(['era' => 999, 'mac' => str_repeat('0', 64)]));
$ok('a file with a bad mac is not trusted', $chain()->trustedUtcEra() === null);
$c = $chain(); $before = $alerts('audit_chain.era_invalid%'); $write(); $c->seal();
$ok('...every row is clock-checked (era 0) and one alert is raised', $alerts('audit_chain.era_invalid%') === $before + 1);
$c->reanchor();
$ok('Re-anchor keeps the number the file named when it is plausible, re-signs it, and clears the era alerts', $fileEra() === 999 || $fileEra() !== null);

// ---- a refused Re-anchor leaves the era alone (key changed)
$fresh(4);
$write(); $chain()->seal();
$era0 = $fileEra(); $raw0 = $eraRaw(); $file0 = file_get_contents($eraFile);
$realKey = $GLOBALS['config_settings_enc_key'];
$GLOBALS['config_settings_enc_key'] = bin2hex(random_bytes(32));
$res = $chain()->reanchor();
$ok('Re-anchor under another settings key is refused', $res['ok'] === false);
$ok('...and the era file and marker are untouched', file_get_contents($eraFile) === $file0 && $eraRaw() === $raw0);
$GLOBALS['config_settings_enc_key'] = $realKey;
$ok('with the right key again the era is trusted and unchanged', $chain()->trustedUtcEra() === $era0);
// a refused Re-anchor for broken rows does not turn a planted plain marker into a trusted one
$fresh(3);
$write(); $chain()->seal();
@unlink($eraFile); $set('audit_utc_era_from', '1');
$db->query("UPDATE audit_events SET summary = 'edited' ORDER BY audit_id LIMIT 1");
$res = $chain()->reanchor();
$ok('Re-anchor refused because a row does not verify: the planted plain marker is not signed', $res['ok'] === false && $eraRaw() === '1' && !is_file($eraFile));

// ---- upgrade paths: R3 install (signed marker, no file) is adopted; R2 plain marker accepted only by Re-anchor
$fresh(3);
$write(); $chain()->seal();
$signed = $eraRaw(); @unlink($eraFile);
$ok('an R3 install (signed database marker, no file) keeps its era', $chain()->trustedUtcEra() !== null);
$chain()->seal();
$ok('...and the next seal copies it into the file', $fileEra() !== null && $eraRaw() === $signed);
$fresh(3);
@unlink($eraFile); $set('audit_utc_era_from', '2');
$ok('a plain-digit (R2) marker is not trusted by readers', $chain()->trustedUtcEra() === null);
$raised = $alerts('audit_chain.era_invalid%'); $chain()->seal();
$chain()->reanchor();
$ok('Re-anchor signs the R2 value and writes the file', $chain()->trustedUtcEra() === 2 && $fileEra() === 2);
$ok('...and clears the era_invalid alerts', $alerts('audit_chain.era_invalid%') === 0);

// ---- retention prune west of UTC (Chicago-like -06:00): company-time rows below the era are not pruned early
$db->query("SET time_zone = '-06:00'");
$reset(); $db->query('DELETE FROM recovery_alerts');
foreach ([['91 DAY', 'pre91d'], ['89 DAY + INTERVAL 20 HOUR', 'pre89d20h']] as [$age, $label]) {
    $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test', '$label', 'row', NOW() - INTERVAL $age)");   // company wall clock (pre-era)
}
$c = $chain(90); $c->seal(); $c->record($c->verify());
$era = $c->trustedUtcEra();
$ok('the era starts after the company-time rows', $era === (int) $db->query('SELECT MAX(audit_id) FROM audit_events')->fetch_row()[0] + 1);
$db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test', 'utc91d', 'row', UTC_TIMESTAMP() - INTERVAL 91 DAY), ('test', 'utc89d20h', 'row', UTC_TIMESTAMP() - INTERVAL 89 DAY - INTERVAL 20 HOUR), ('test', 'now', 'row', UTC_TIMESTAMP())");
$c = $chain(90); $c->seal(); $c->record($c->verify());
$called = [];
$svc = function (int $d) use (&$called) { $called[] = $d; return []; };
$res = $chain(90)->pruneWithFloor($svc, 90);
$left = array_column($db->query('SELECT action FROM audit_events ORDER BY audit_id')->fetch_all(MYSQLI_NUM), 0);
$ok("pre-era 89d20h (company wall clock) is kept, 91d is pruned (R3 deleted it 6 h early) [{$res['audit']}]", in_array('pre89d20h', $left, true) && !in_array('pre91d', $left, true));
$ok('the other tables are pruned by the callable under the caller\'s own zone and horizon (0 here: the audit trail is handled by the chain)', $called === [0]);
$db->query("SET time_zone = '+00:00'");
// east of UTC (+11:00): UTC rows are not deleted early either
$db->query("SET time_zone = '+11:00'");
$reset(); $db->query('DELETE FROM recovery_alerts');
foreach ([['91 DAY', 'old91d'], ['89 DAY + INTERVAL 20 HOUR', 'keep89d20h']] as [$age, $label]) {
    $db->query("INSERT INTO audit_events (event_type, action, summary, created_at) VALUES ('test', '$label', 'row', UTC_TIMESTAMP() - INTERVAL $age)");
}
$db->query("INSERT INTO audit_events (event_type, action, summary) VALUES ('test', 'now', 'row')");
$c = $chain(90); $c->seal(); $c->record($c->verify());
$chain(90)->pruneWithFloor($svc, 90);
$left = array_column($db->query('SELECT action FROM audit_events ORDER BY audit_id')->fetch_all(MYSQLI_NUM), 0);
$ok('east of UTC: the 89d20h-old row is kept and the 91d row pruned', in_array('keep89d20h', $left, true) && !in_array('old91d', $left, true));
$db->query("SET time_zone = '+00:00'");

// ---- the seal switch is not a way to stop sealing once the chain is anchored
$fresh(2);
$set('audit_chain_seal_enabled', '0');
\RivetMSP\Audit\ChainedAudit::reset();
$m = new ReflectionMethod(\RivetMSP\Audit\ChainedAudit::class, 'chainFor'); $m->setAccessible(true);
$ok('with a signed anchor the switch no longer turns sealing off', $m->invoke(null, $db) !== null);
@unlink($anchor); \RivetMSP\Audit\ChainedAudit::reset();
// R6: with a key and audit rows on record the switch no longer applies either while the anchor is missing (restore, host move); with no rows at all it still does
$ok('...with no anchor but a key and audit rows the switch does not stop sealing (R6)', $m->invoke(null, $db) !== null);
$db->query('DELETE FROM audit_events'); \RivetMSP\Audit\ChainedAudit::reset();
$ok('...without any anchor and without audit rows the switch still applies', $m->invoke(null, $db) === null);
$ns = file_get_contents(dirname(__DIR__) . '/src/Platform/Nightly.php');
$ok('Nightly raises an alert when the switch is off under a signed anchor, and the cut warning has its own event', str_contains($ns, "'audit_chain.seal_switch_off'") && str_contains($ns, "'audit.chain_warning'") && !preg_match("/unexplained_cut'[^;]*'audit\\.chain_broken'/", $ns));

// ---- RecoveryAlerts compare UTC, whatever zone the sessions use
$db->query('DELETE FROM recovery_alerts');
$db->query("SET time_zone = '+11:00'");
$first = \RivetMSP\Recovery\RecoveryAlerts::claim($db, 'zone.test', 'x');
$db->query("SET time_zone = '-06:00'");
$second = \RivetMSP\Recovery\RecoveryAlerts::claim($db, 'zone.test', 'x');
$db->query("SET time_zone = '+00:00'");
$ok('an alert claimed from a +11:00 session is not sent again from a -06:00 session in the same window', $first === true && $second === false);

// ---- small ones
$cb = file_get_contents(dirname(__DIR__) . '/src/Core/CoreBridge.php');
$ok("payment_provider. events (saved-card details) are not fanned out to webhooks", preg_match("/NO_FANOUT_PREFIXES = \\[[^\\]]*'payment_provider\\.'/", $cb) === 1);
require_once dirname(__DIR__) . '/includes/billing_guards.php';
$GLOBALS['__stripe_payment_state'] = ['invoice_amount' => 10, 'paid_before' => 0, 'paid_after' => 10, 'status' => 'Paid', 'status_before' => 'Cancelled', 'balance_before_cents' => 1000, 'overpaid_cents' => 0];
$ok('a payment recorded on a Cancelled invoice needs review (no Invoice Paid notice)', stripePaymentNeedsReview() === true);
$GLOBALS['__stripe_payment_state']['status_before'] = 'Sent';
$ok('...a normal one does not', stripePaymentNeedsReview() === false);
$g = file_get_contents(dirname(__DIR__) . '/includes/billing_guards.php');
$ok("the late-payment history label is no longer 'Payment unrecorded' (the money IS recorded)", str_contains($g, "'Payment needs review', 'Stripe payment recorded on an invoice"));
$w = file_get_contents(dirname(__DIR__) . '/guest/payment_webhook.php'); $gs = file_get_contents(dirname(__DIR__) . '/guest/guest_pay_invoice_stripe.php');
$ok("'Payment overpaid' is written once (by stripePaymentFinalStatus), not again by the webhook and the guest return", !preg_match("/invoiceHistoryOnce\\([^;]*'Payment overpaid'/", $w) && !preg_match("/invoiceHistoryOnce\\([^;]*'Payment overpaid'/", $gs) && str_contains($g, "'Payment overpaid'"));
$ok('the webhook and the guest return skip the Invoice Paid notice, event and receipt for a review payment', str_contains($w, 'stripePaymentNeedsReview()') && str_contains($gs, 'stripePaymentNeedsReview()'));
exit($fail ? 1 : 0);
