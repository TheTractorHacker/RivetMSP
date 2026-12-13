<?php
// MSP-TENANT-5 (red team 2026-11-21): guest quote accept/decline is one atomic transition. A quote that was already answered (here: by a request whose UPDATE is still in
// flight) cannot also be answered the other way, and only the winning request writes history and notifies.
// Runs the REAL guest/guest_post.php. A BEFORE UPDATE trigger holds the accept's UPDATE for ~6 s (the test waits until the accept is provably asleep inside it before the second request starts) so the decline's state check provably runs inside that window.
// Run: SCRATCH_TABLES="settings companies clients quotes history logs notifications users user_roles user_settings user_client_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_tenant_5.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$n = fn (string $s) => (int) (($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : -1);
$s = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$m->query("INSERT INTO settings (company_id, config_core_redis_enabled) VALUES (1, 0)");
$m->query("INSERT INTO companies (company_id, company_name, company_locale, company_currency, company_country) VALUES (1, 'MSP', 'en_US', 'USD', 'US')");
$m->query("INSERT INTO clients (client_id, client_name) VALUES (7, 'Acme')");
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status) VALUES (1, 'Agent', 'a@x.test', 'x', 1, 1)");   // one agent = one notification row per event
foreach ([1, 2, 3, 4] as $i) { $m->query("INSERT INTO quotes (quote_id, quote_prefix, quote_number, quote_status, quote_client_id, quote_url_key, quote_date) VALUES ($i, 'QUO-', $i, 'Sent', 7, 'key$i', CURDATE())"); }
$m->query("CREATE TRIGGER slow_accept BEFORE UPDATE ON quotes FOR EACH ROW BEGIN IF NEW.quote_status = 'Accepted' AND OLD.quote_status <> 'Accepted' THEN DO SLEEP(6); END IF; END");
$spawn = function (array $post) {
    $p = proc_open([PHP_BINARY, __DIR__ . '/lib/run_guest_post.php', json_encode(['post' => $post])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    return [$p, $pipes];
};
$finish = function (array $h): string { [$p, $pipes] = $h; $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p); return preg_match('/::END::(.*)$/m', $out, $x) ? $x[1] : 'ERR ' . $out; };

$asleep = function () use ($m): void { for ($i = 0; $i < 300; $i++) { $r = $m->query("SELECT COUNT(*) FROM information_schema.processlist WHERE state LIKE 'User sleep%'"); if ($r && (int) $r->fetch_row()[0] > 0) { return; } usleep(100000); } };
// 1. accept in flight, then decline arrives
$a = $spawn(['accept_quote' => 1, 'url_key' => 'key1']); $asleep();
$d = $spawn(['decline_quote' => 1, 'url_key' => 'key1']);
$ra = $finish($a); $rd = $finish($d);
$ok("accept wins: quote is Accepted ($ra / $rd)", $s('SELECT quote_status FROM quotes WHERE quote_id = 1') === 'Accepted');
$ok('the late decline is refused and writes no Declined history', $n("SELECT COUNT(*) FROM history WHERE history_quote_id = 1 AND history_status = 'Declined'") === 0 && str_contains($rd, 'no longer be changed'));
$ok('exactly one Accepted history row and one notification', $n("SELECT COUNT(*) FROM history WHERE history_quote_id = 1 AND history_status = 'Accepted'") === 1 && $n("SELECT COUNT(*) FROM notifications WHERE notification_action = '/agent/quote.php?quote_id=1'") === 1);
// 2. two accepts at once: one notification
$a1 = $spawn(['accept_quote' => 2, 'url_key' => 'key2']); $asleep();
$a2 = $spawn(['accept_quote' => 2, 'url_key' => 'key2']);
$finish($a1); $r2 = $finish($a2);
$ok('two concurrent accepts: one Accepted history row, one notification', $n("SELECT COUNT(*) FROM history WHERE history_quote_id = 2 AND history_status = 'Accepted'") === 1 && $n("SELECT COUNT(*) FROM notifications WHERE notification_action = '/agent/quote.php?quote_id=2'") === 1);
// 3. plain sequential behaviour is unchanged
$finish($spawn(['decline_quote' => 3, 'url_key' => 'key3']));
$ok('a normal decline still works (Sent -> Declined, history, notification)', $s('SELECT quote_status FROM quotes WHERE quote_id = 3') === 'Declined' && $n("SELECT COUNT(*) FROM history WHERE history_quote_id = 3 AND history_status = 'Declined'") === 1 && $n("SELECT COUNT(*) FROM notifications WHERE notification_action = '/agent/quote.php?quote_id=3' AND notification_type = 'Quote Declined'") === 1);
$finish($spawn(['accept_quote' => 3, 'url_key' => 'key3']));
$ok('accepting an already-declined quote is refused', $s('SELECT quote_status FROM quotes WHERE quote_id = 3') === 'Declined' && $n("SELECT COUNT(*) FROM history WHERE history_quote_id = 3 AND history_status = 'Accepted'") === 0);
$m->query("UPDATE quotes SET quote_status = 'Viewed' WHERE quote_id = 4");
$finish($spawn(['decline_quote' => 4, 'url_key' => 'key4']));
$ok('a Viewed quote can still be declined', $s('SELECT quote_status FROM quotes WHERE quote_id = 4') === 'Declined');
exit($fail ? 1 : 0);
