<?php
// The ticket made from an RMM alert shows endpoint text as text. Run: bash tests/lib/with_scratch_db.sh php tests/rmm_alert_ticket_text.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_USER_AGENT'] = 'test'; $_SERVER['DOCUMENT_ROOT'] = $root;
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$mysqli->set_charset('utf8mb4');
$mysqli->query("SET SESSION sql_mode=''");
require $root . '/vendor/autoload.php';
require $root . '/functions.php';
require $root . '/includes/rmm_functions.php';
$session_ip = '127.0.0.1'; $session_user_agent = 'test'; $session_user_id = 0;
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$mysqli->query("INSERT INTO settings (company_id, config_ticket_prefix, config_ticket_next_number) VALUES (1, 'T', 1)");
$name = 'evil <a href=https://x.example>click</a><img src=https://x.example/p.png>.com';
$esc = $mysqli->real_escape_string($name);
$mysqli->query("INSERT INTO assets SET asset_id = 31, asset_type = 'Desktop', asset_make = '', asset_name = '$esc', asset_client_id = 5, asset_created_at = NOW()");
$mysqli->query("INSERT INTO asset_rmm_links SET asset_id = 31, integration_id = 0, tactical_agent_id = 'x', hostname = '$esc', os_name = '<b>os</b>', logged_in_user = '$esc'");
$mysqli->query("INSERT INTO rmm_alerts SET asset_id = 31, client_id = 5, integration_id = 0, severity = 'warning', message = 'Threat in $esc', tactical_alert_id = '<i>id</i>'");
$alert = $mysqli->query('SELECT * FROM rmm_alerts WHERE id = ' . (int) $mysqli->insert_id)->fetch_assoc();
$r = createTicketFromRmmAlert($mysqli, $alert, 0);
$t = $mysqli->query('SELECT ticket_subject, ticket_details FROM tickets WHERE ticket_id = ' . (int) $r['ticket_id'])->fetch_assoc();
$body = str_replace("<br>\n", '', (string) ($t['ticket_details'] ?? ''));
$ok('the body holds no markup of its own besides the line breaks', $body !== '' && !str_contains($body, '<'));
$ok('the names are still readable', substr_count($body, '&lt;a href=https://x.example&gt;click&lt;/a&gt;') >= 3 && str_contains($body, '&lt;b&gt;os&lt;/b&gt;'));
$ok('the subject has no angle brackets', strpbrk((string) $t['ticket_subject'], '<>') === false && str_contains((string) $t['ticket_subject'], 'Threat in evil'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
