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
$name = 'WS-01 <a href=https://x.example>click</a><img src=https://x.example/p.png>.com';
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
$ok('the subject has no angle brackets', strpbrk((string) $t['ticket_subject'], '<>') === false && str_contains((string) $t['ticket_subject'], 'Threat in WS-01'));
// Plain-text consumers show the name as written, not as entity codes.
$plain = 'O\'Brien "Lab" R&D';
$mysqli->query("INSERT INTO rmm_alerts SET asset_id = 0, client_id = 5, integration_id = 0, severity = 'warning', message = '" . $mysqli->real_escape_string("Disk full on $plain <x>") . "', tactical_alert_id = 'p1'");
$r2 = createTicketFromRmmAlert($mysqli, $mysqli->query('SELECT * FROM rmm_alerts WHERE id = ' . (int) $mysqli->insert_id)->fetch_assoc(), 0);
$d2 = (string) $mysqli->query('SELECT ticket_details FROM tickets WHERE ticket_id = ' . (int) $r2['ticket_id'])->fetch_row()[0];
$ok('plain text reads as written', str_contains(ticketPlainText($d2), "Disk full on $plain <x>"));
require_once $root . '/includes/automation_functions.php';
$ok('an automation rule matches the name as written', automationConditionsMatch([['field' => 'details', 'op' => 'contains', 'value' => $plain]], ['details' => $d2]));

// Event rules: the template stays HTML, the event's values do not.
require_once $root . '/includes/event_bus.php';
$rule = ['rule_id' => 1, 'action_type' => 'create_ticket', 'action_config_json' => json_encode(['subject' => 'Disk -> {backup.name}', 'details' => '<p>Failed: {backup.name}</p>', 'priority' => 'Low'])];
$res = (new \RivetCore\Automation\AutomationExecutor())->execute($rule, ['backup.name' => '<a href=https://x.example>n</a>'], rivetAutomationActionHandlers($mysqli, 'r'));
$e = $mysqli->query('SELECT ticket_subject, ticket_details FROM tickets ORDER BY ticket_id DESC LIMIT 1')->fetch_assoc();
$ok('event rule ticket: template kept, event value escaped (' . $res['message'] . ')', str_starts_with($e['ticket_details'], '<p>Failed: &lt;a href=') && !str_contains($e['ticket_details'], '<a ') && !str_contains($e['ticket_subject'], '<a'));
(new \RivetCore\Automation\AutomationExecutor())->execute($rule, ['backup.name' => "O'Brien \"Lab\" <x>"], rivetAutomationActionHandlers($mysqli, 'r'));
$e = $mysqli->query('SELECT ticket_subject, ticket_details FROM tickets ORDER BY ticket_id DESC LIMIT 1')->fetch_assoc();
$ok('event rule ticket: quotes are stored as written, not as entity codes', str_contains($e['ticket_details'], "O'Brien \"Lab\" &lt;x&gt;") && !str_contains($e['ticket_details'], '&#039;'));
$ok('event rule subject: the administrator\'s arrow stays, only the event value is cleaned', $e['ticket_subject'] === "Disk -> O'Brien \"Lab\" (x)");
$h = rivetEventTicketHtml('<p title="{v}">Said {v}</p><a href=\'{v}\'>x</a>', ['v' => 'a" style="x\' b']);
$ok('event value: quotes are encoded inside tags and kept in body text', $h === '<p title="a&quot; style=&quot;x&#039; b">Said a" style="x\' b</p><a href=\'a&quot; style=&quot;x&#039; b\'>x</a>');
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
