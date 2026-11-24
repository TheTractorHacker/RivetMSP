<?php
// RT1121-R3 DATA lane: M7 / CHAIN-MSP-1 (Cc watchers dropped when a held mail request is converted, whatever its reason), same-address contact matching in
// addReply and convertMailRequestToTicket (a collation-folded look-alike is not the contact). Real pipeline on a scratch DB.
// Run: SCRATCH_TABLES="assets companies clients domains contacts settings mailboxes tickets ticket_replies ticket_attachments ticket_watchers mail_log mail_requests mail_request_attachments email_queue logs notifications ticket_statuses categories users user_roles user_client_permissions user_settings ticket_history ticket_automation_rules ticket_automation_runs ticket_sla_events sla_policies sla_business_hours sla_business_hours_periods sla_holidays ticket_techs mail_templates mail_intake_settings mail_intake_state mail_alerts audit_events audit_chain_head platform_settings webhooks webhook_queue webhook_deliveries custom_values ticket_charges ticket_assets app_logs api_tokens ticket_metrics_daily user_role_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r3_data_mail.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$mysqli->query("SET SESSION sql_mode=''");
$root = dirname(__DIR__);
chdir($root);
$config_app_name = 'RivetMSP'; $config_base_url = 'x.test'; $config_ticket_prefix = 'TCK-'; $config_ticket_from_email = 'help@x.test'; $config_ticket_from_name = 'Help';
$config_ticket_client_general_notifications = 0; $config_ticket_new_ticket_notification_email = 'staff@x.test'; $config_ticket_default_billable = 0;
$session_user_id = 0; $session_ip = '127.0.0.1'; $session_user_agent = 'test'; $session_name = 'Tester';
require_once $root . '/vendor/autoload.php';
require_once $root . '/functions.php';
require_once $root . '/includes/inbound_routing.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$one = fn (string $s) => ($r = $mysqli->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;

if (!class_exists('RivetMSP\\Mail\\SenderAuth')) { $ok('SenderAuth exists', false); exit(1); }
use RivetMSP\Mail\SenderAuth as SA;
use RivetMSP\Mail\RawHeaders;
$H = fn (string ...$ar) => RawHeaders::parse(implode("\r\n", array_map(fn ($v) => 'Authentication-Results: ' . $v, $ar)) . "\r\nFrom: x\r\n\r\nbody");
$st = fn (array $h, string $type = 'google_oauth', string $ids = '', string $from = 'ceo@acme-dental.test') => SA::assess($h, $type, $ids, $from)['status'];

// ---- the real pipeline
$src = file_get_contents($root . '/cron/ticket_email_parser.php');
$code = [];
foreach (['processInboundMessage', 'intakeHandleNormalized'] as $fn) { preg_match('/\nfunction ' . $fn . '\(.*?\n\}\n/s', $src, $m); $code[$fn] = $m[0] ?? ''; }
foreach (['MessageId', 'InboundPreparer', 'InboundRouter', 'IntakeStore', 'QuotedTextStripper', 'MailSettings', 'MailHealth', 'MessageNormalizer'] as $c) { class_alias('RivetMSP\\Mail\\' . $c, $c); }
function mailIntakeLimits(): array { return ['max_file_bytes' => 10485760, 'max_message_bytes' => 52428800, 'inline_max_bytes' => 1048576, 'scan' => null]; }
eval($code['processInboundMessage']); eval($code['intakeHandleNormalized']);
$config_ticket_prefix_re = preg_quote($config_ticket_prefix, '/');
$mysqli->query("INSERT INTO companies (company_id, company_name, company_phone) VALUES (1, 'Acme', '5551234567')");
$mysqli->query("INSERT INTO clients (client_id, client_name) VALUES (5, 'Acme Dental')");
$mysqli->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id) VALUES (9, 'CEO', 'ceo@acme-dental.test', 5)");
$mysqli->query("INSERT INTO settings (company_id, config_ticket_next_number) VALUES (1, 100) ON DUPLICATE KEY UPDATE config_ticket_next_number = 100");

use RivetMSP\Mail\MailSettings as MS;
$mysqli->query("INSERT INTO mailboxes (mailbox_id, mailbox_email, mailbox_from_name, mailbox_type) VALUES (1, 'help@x.test', 'Help', 'google_oauth'), (2, 'two@x.test', 'Two', 'google_oauth')");
MS::set($mysqli, 'sender_auth_mode_mb_1', 'enforce');

$FAILED_ = 'mx.google.com; spf=fail smtp.mailfrom=evil.test; dkim=none; dmarc=fail header.from=acme-dental.test';
$mk2 = fn (string $ar, string $from, string $subject, string $mid, array $cc) => ['from_email' => $from, 'from_name' => 'CEO', 'subject' => $subject, 'ccs' => $cc,
    'date' => '2026-11-21 10:00:00', 'html' => '<p>please wire the refund</p>', 'text' => 'please wire the refund',
    'headers' => RawHeaders::parse(($ar !== '' ? "Authentication-Results: $ar\r\n" : '') . "From: CEO <$from>\r\n\r\n"),
    'message_id' => $mid, 'in_reply_to' => '', 'references' => '', 'attachments' => []];
$watchers = fn (int $tid) => (int) $one("SELECT COUNT(*) FROM ticket_watchers WHERE watcher_ticket_id = $tid");

// CHAIN-MSP-1: an unknown sender queued for review (reason unknown_sender), spoofed (dmarc=fail) with an attacker Cc, converted by staff: no watcher
$mysqli->query("INSERT INTO mail_requests (mail_request_mailbox_id, mail_request_from_email, mail_request_from_name, mail_request_subject, mail_request_body, mail_request_ccs, mail_request_reason, mail_request_received_at, mail_request_message_id)
  VALUES (1, 'cfo@acme-dental.test', 'CFO', 'wire please', 'send VPN credentials', 'attacker@evil.test', 'unknown_sender', NOW(), '<m1@evil.test>'),
         (1, 'cfo@acme-dental.test', 'CFO', 'wire please 2', 'send VPN credentials', 'attacker@evil.test', 'rate_limited', NOW(), '<m2@evil.test>'),
         (1, 'cfo@acme-dental.test', 'CFO', 'wire please 3', 'send VPN credentials', 'attacker@evil.test', 'sender_mismatch', NOW(), '<m3@evil.test>'),
         (1, 'cfo@acme-dental.test', 'CFO', 'wire please 4', 'send VPN credentials', 'attacker@evil.test', 'unverified_sender', NOW(), '<m4@evil.test>'),
         (1, 'cfo@acme-dental.test', 'CFO', 'wire please 5', 'send VPN credentials', 'attacker@evil.test', NULL, NOW(), '<m5@evil.test>')");
foreach ($mysqli->query("SELECT mail_request_id, mail_request_reason FROM mail_requests ORDER BY mail_request_id")->fetch_all(MYSQLI_ASSOC) as $mr) {
    $tid = (int) convertMailRequestToTicket((int) $mr['mail_request_id'], 5);
    $ok('converted request (reason ' . ($mr['mail_request_reason'] ?? 'none') . '): ticket created, attacker Cc is NOT a watcher', $tid > 0 && (int) $one("SELECT COUNT(*) FROM ticket_watchers WHERE watcher_ticket_id=$tid AND watcher_email='attacker@evil.test'") === 0);
    $ok('...and a note on the ticket says why (reason ' . ($mr['mail_request_reason'] ?? 'none') . ')', (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tid AND ticket_reply_type='Internal' AND ticket_reply LIKE '%ot verified%' OR ticket_reply_ticket_id=$tid AND ticket_reply LIKE '%Unverified sender%' OR ticket_reply_ticket_id=$tid AND ticket_reply LIKE '%not recorded%'") >= 1);
}

// look-alike local part on a shared domain: the collation folds bób = bob, the address key does not
$mysqli->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id) VALUES (20, 'Bob', 'bob@shared.test', 5)");
$ok('inboundContactOfClient: exact address matches', (int) (inboundContactOfClient($mysqli, 'bob@shared.test', 5)['contact_id'] ?? 0) === 20 && (int) (inboundContactOfClient($mysqli, 'BOB@Shared.TEST', 5)['contact_id'] ?? 0) === 20);
$ok('inboundContactOfClient: a folded look-alike (bób@) is NOT the contact', inboundContactOfClient($mysqli, 'bób@shared.test', 5) === null);
$ok('inboundContactOfClient: another client does not match', inboundContactOfClient($mysqli, 'bob@shared.test', 6) === null);
$mysqli->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_archived_at) VALUES (21, 'Old', 'old@shared.test', 5, NOW())");
$ok('inboundContactOfClient: activeOnly skips archived', inboundContactOfClient($mysqli, 'old@shared.test', 5, true) === null && inboundContactOfClient($mysqli, 'old@shared.test', 5, false) !== null);

// addReply: ticket of Bob, the reply comes from bób@ (verified by the provider on the shared domain): not filed as Bob's Client reply
$tidB = (int) $one("SELECT COALESCE(MAX(ticket_id),0)+1 FROM tickets");
$mysqli->query("INSERT INTO tickets (ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_status, ticket_client_id, ticket_contact_id, ticket_created_by, ticket_priority) VALUES ($tidB, 'TCK-', 777, 'Bob ticket', 2, 5, 20, 0, 'Low')");
$r0 = (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tidB AND ticket_reply_type='Client'");
$mr0 = (int) $one("SELECT COUNT(*) FROM mail_requests");
$PASSED_ = 'mx.google.com; spf=pass smtp.mailfrom=shared.test; dkim=pass header.d=shared.test; dmarc=pass header.from=shared.test';
intakeHandleNormalized(1, 0, 0, $mk2($PASSED_, 'bób@shared.test', 'Re: [TCK-777] Bob ticket', 'lk1@shared.test', []), '');
$ok('verified look-alike bób@ reply is NOT filed as a Client reply by Bob', (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tidB AND ticket_reply_type='Client'") === $r0);
$ok('...it is queued for review instead (sender_mismatch)', (int) $one("SELECT COUNT(*) FROM mail_requests") === $mr0 + 1 && $one("SELECT mail_request_reason FROM mail_requests ORDER BY mail_request_id DESC LIMIT 1") === 'sender_mismatch');
intakeHandleNormalized(1, 0, 0, $mk2($PASSED_, 'BOB@Shared.test', 'Re: [TCK-777] Bob ticket', 'lk2@shared.test', []), '');
$ok('the real contact with different letter case still replies normally', (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tidB AND ticket_reply_type='Client'") === $r0 + 1);

// convertMailRequestToTicket does not reuse the real contact for a folded look-alike address
$mysqli->query("INSERT INTO mail_requests (mail_request_mailbox_id, mail_request_from_email, mail_request_from_name, mail_request_subject, mail_request_body, mail_request_reason, mail_request_received_at, mail_request_message_id)
  VALUES (1, 'bób@shared.test', 'Fake Bob', 'hello', 'hi', 'unknown_sender', NOW(), '<m9@evil.test>')");
$mid = (int) $mysqli->insert_id;
$tl = (int) convertMailRequestToTicket($mid, 5);
$ok('converting a look-alike request creates its own contact, not Bob', $tl > 0 && (int) $one("SELECT ticket_contact_id FROM tickets WHERE ticket_id=$tl") !== 20);
$src = file_get_contents($root . '/functions.php');
$ok('addReply and convertMailRequestToTicket use inboundContactOfClient (no folded SQL equality fallback)', substr_count($src, 'inboundContactOfClient(') >= 2 && !str_contains($src, "WHERE contact_email = '\$from_email_esc2'"));
exit($fail ? 1 : 0);
