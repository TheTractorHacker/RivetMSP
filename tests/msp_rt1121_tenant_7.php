<?php
// MSP-TENANT-7 (red team 2026-11-21): guest URL keys are compared case-sensitively (BINARY), so a key with different letter case no longer matches (the column collation is
// utf8mb4_general_ci, which ignored case). Runs the REAL guest/guest_post.php against a scratch DB; an exact key still works.
// Run: SCRATCH_TABLES="settings companies clients quotes tickets ticket_replies history logs notifications users user_roles user_settings user_client_permissions shared_items" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_tenant_7.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$s = fn (string $q) => ($r = $m->query($q)) && ($x = $r->fetch_row()) ? $x[0] : null;
$m->query("INSERT INTO settings (company_id, config_core_redis_enabled) VALUES (1, 0)");
$m->query("INSERT INTO companies (company_id, company_name, company_locale, company_currency, company_country) VALUES (1, 'MSP', 'en_US', 'USD', 'US')");
$m->query("INSERT INTO clients (client_id, client_name) VALUES (7, 'Acme')");
$m->query("INSERT INTO quotes (quote_id, quote_prefix, quote_number, quote_status, quote_client_id, quote_url_key, quote_date) VALUES (1, 'QUO-', 1, 'Sent', 7, 'AbCdEf123456', CURDATE()), (2, 'QUO-', 2, 'Sent', 7, 'AbCdEf123456', CURDATE())");
$m->query("INSERT INTO tickets (ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_client_id, ticket_status, ticket_url_key, ticket_resolved_at) VALUES (1, 'TCK-', 1, 'S', 7, 4, 'ZyXwVu987654', NOW()), (2, 'TCK-', 2, 'S', 7, 4, 'ZyXwVu987654', NOW())");
$run = function (array $post) {
    $p = proc_open([PHP_BINARY, __DIR__ . '/lib/run_guest_post.php', json_encode(['post' => $post])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);
    return $out;
};
$run(['accept_quote' => 1, 'url_key' => 'abcdef123456']);
$ok('quote accept with the key in the wrong letter case is refused', $s('SELECT quote_status FROM quotes WHERE quote_id = 1') === 'Sent');
$run(['accept_quote' => 1, 'url_key' => 'ABCDEF123456']);
$ok('...also all-upper-case', $s('SELECT quote_status FROM quotes WHERE quote_id = 1') === 'Sent');
$run(['accept_quote' => 1, 'url_key' => 'AbCdEf123456']);
$ok('quote accept with the exact key still works', $s('SELECT quote_status FROM quotes WHERE quote_id = 1') === 'Accepted');
$run(['decline_quote' => 2, 'url_key' => 'abcdef123456']);
$ok('quote decline with the wrong-case key is refused', $s('SELECT quote_status FROM quotes WHERE quote_id = 2') === 'Sent');
$run(['close_ticket' => 1, 'ticket_id' => 1, 'url_key' => 'zyxwvu987654']);
$ok('guest ticket close with the wrong-case key is refused', $s('SELECT ticket_closed_at FROM tickets WHERE ticket_id = 1') === null);
$run(['close_ticket' => 1, 'ticket_id' => 1, 'url_key' => 'ZyXwVu987654']);
$ok('guest ticket close with the exact key still works', $s('SELECT ticket_closed_at FROM tickets WHERE ticket_id = 1') !== null);
$run(['reopen_ticket' => 1, 'ticket_id' => 2, 'url_key' => 'ZYXWVU987654']);
$ok('guest ticket reopen with the wrong-case key is refused', $s('SELECT ticket_resolved_at FROM tickets WHERE ticket_id = 2') !== null);
// every lookup of a guest key in guest/ and client/post.php is BINARY
$loose = [];
foreach (array_merge(glob(dirname(__DIR__) . '/guest/*.php'), [dirname(__DIR__) . '/client/post.php']) as $f) {
    foreach (file($f) as $n => $line) {
        if (preg_match("/(url_key|item_key)\s*=\s*'\\$/", $line) && !preg_match('/(INSERT|SET\s+[a-z_]*(url_key|item_key))/i', preg_replace('/WHERE.*/i', '', $line))) { $loose[] = basename($f) . ':' . ($n + 1); }
    }
}
$ok('no guest key lookup is left case-insensitive' . ($loose ? ' (' . implode(', ', $loose) . ')' : ''), $loose === []);
$ok('the legacy API key identity is documented', str_contains((string) file_get_contents(dirname(__DIR__) . '/docs/API.md'), 'lowest-id active staff user'));
exit($fail ? 1 : 0);
