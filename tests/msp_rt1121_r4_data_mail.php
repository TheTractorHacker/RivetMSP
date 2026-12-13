<?php
// RT1121-R4 DATA lane: sender-verification notes. A reply whose provider verdict is 'unknown' gets a softer note (once per ticket and sender per day); a
// converted mail request is judged by the verdict recorded in the mail log (not a blanket 'was not verified'), Cc-less spoofs are marked too, the queue
// shows a Not verified badge; the trusted authserv-id list can be per mailbox. Real pipeline on a scratch DB.
// Run: SCRATCH_TABLES="assets companies clients domains contacts settings mailboxes tickets ticket_replies ticket_attachments ticket_watchers mail_log mail_requests mail_request_attachments email_queue logs notifications ticket_statuses categories users user_roles user_client_permissions user_settings ticket_history ticket_automation_rules ticket_automation_runs ticket_sla_events sla_policies sla_business_hours sla_business_hours_periods sla_holidays ticket_techs mail_templates mail_intake_settings mail_intake_state mail_alerts audit_events audit_chain_head platform_settings webhooks webhook_queue webhook_deliveries custom_values ticket_charges ticket_assets app_logs api_tokens ticket_metrics_daily user_role_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r4_data_mail.php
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
use RivetMSP\Mail\SenderAuth as SA;
use RivetMSP\Mail\RawHeaders;
use RivetMSP\Mail\MailSettings as MS;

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
$mysqli->query("INSERT INTO mailboxes (mailbox_id, mailbox_email, mailbox_from_name, mailbox_type) VALUES (1, 'help@x.test', 'Help', 'standard_imap'), (2, 'two@x.test', 'Two', 'standard_imap'), (3, 'three@x.test', 'Three', 'standard_imap')");
$mk = fn (string $ar, string $from, string $subject, string $mid) => ['from_email' => $from, 'from_name' => 'CEO', 'subject' => $subject, 'ccs' => [],
    'date' => '2026-11-21 10:00:00', 'html' => '<p>please wire the refund ' . $mid . '</p>', 'text' => 'please wire the refund ' . $mid,
    'headers' => RawHeaders::parse(($ar !== '' ? "Authentication-Results: $ar\r\n" : '') . "From: CEO <$from>\r\n\r\n"),
    'message_id' => $mid, 'in_reply_to' => '', 'references' => '', 'attachments' => []];
$notes = fn (int $tid, string $like) => (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tid AND ticket_reply_type='Internal' AND ticket_reply_by=0 AND ticket_reply LIKE '$like'");
$clientReplies = fn (int $tid) => (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tid AND ticket_reply_type='Client'");

// ---- A. reply with no usable verdict (standard IMAP, no authserv-id): filed, but with a softer note, once per ticket+sender+day
$tid = (int) $one("SELECT COALESCE(MAX(ticket_id),0)+1 FROM tickets");
$mysqli->query("INSERT INTO tickets (ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_status, ticket_client_id, ticket_contact_id, ticket_created_by, ticket_priority) VALUES ($tid, 'TCK-', 501, 'Refund', 2, 5, 9, 0, 'Low')");
intakeHandleNormalized(1, 0, 0, $mk('', 'ceo@acme-dental.test', 'Re: [TCK-501] Refund', 'r1@x.test'), '');
$ok('unknown-verdict reply is still filed as the contact\'s reply (warn mode)', $clientReplies($tid) === 1);
$ok('...and carries a "Sender not verified" note naming the sender', $notes($tid, '%Sender not verified%') === 1 && $notes($tid, '%ceo@acme-dental.test%') === 1);
$ok('...which is softer than the unverified one (no "did not confirm", no "no Cc" claim)', $notes($tid, '%did not confirm%') === 0);
intakeHandleNormalized(1, 0, 0, $mk('', 'ceo@acme-dental.test', 'Re: [TCK-501] Refund', 'r2@x.test'), '');
intakeHandleNormalized(1, 0, 0, $mk('', 'ceo@acme-dental.test', 'Re: [TCK-501] Refund', 'r3@x.test'), '');
$ok('further replies the same day add no further notes (once per ticket, sender and day)', $clientReplies($tid) === 3 && $notes($tid, '%Sender not verified%') === 1);
$mysqli->query("UPDATE ticket_replies SET ticket_reply_created_at = NOW() - INTERVAL 2 DAY WHERE ticket_reply_ticket_id=$tid AND ticket_reply LIKE '%Sender not verified%'");
intakeHandleNormalized(1, 0, 0, $mk('', 'ceo@acme-dental.test', 'Re: [TCK-501] Refund', 'r4@x.test'), '');
$ok('the next day it is noted again', $notes($tid, '%Sender not verified%') === 2);
MS::set($mysqli, 'sender_auth_authserv_ids', 'imap.global.test');
$PASS = 'imap.global.test; spf=pass smtp.mailfrom=acme-dental.test; dkim=pass header.d=acme-dental.test; dmarc=pass header.from=acme-dental.test';
$before = $notes($tid, '%Sender not verified%');
intakeHandleNormalized(1, 0, 0, $mk($PASS, 'ceo@acme-dental.test', 'Re: [TCK-501] Refund', 'r5@x.test'), '');
$ok('a verified reply gets no note', $clientReplies($tid) === 5 && $notes($tid, '%Sender not verified%') === $before);
$FAILH = 'imap.global.test; spf=fail smtp.mailfrom=evil.test; dkim=none; dmarc=fail header.from=acme-dental.test';
intakeHandleNormalized(1, 0, 0, $mk($FAILH, 'ceo@acme-dental.test', 'Re: [TCK-501] Refund', 'r6@x.test'), '');
$ok('a failed reply still gets the Unverified sender note (unchanged)', $notes($tid, '%Unverified sender%') === 1);

// ---- B. per-mailbox authserv-id list
MS::set($mysqli, 'sender_auth_authserv_ids_mb_2', 'imap.two.test');
$hdr = fn (string $id) => RawHeaders::parse("Authentication-Results: $id; spf=pass smtp.mailfrom=acme-dental.test; dkim=pass header.d=acme-dental.test; dmarc=pass header.from=acme-dental.test\r\nFrom: x\r\n\r\n");
$st = fn (int $mb, string $id) => SA::assessForMailbox($mysqli, $mb, ['headers' => $hdr($id)], 'ceo@acme-dental.test')['status'];
$ok('mailbox without its own list trusts the global list', $st(1, 'imap.global.test') === 'verified' && $st(1, 'imap.two.test') === 'unknown');
$ok('mailbox 2 trusts ITS list and no longer the global one', $st(2, 'imap.two.test') === 'verified' && $st(2, 'imap.global.test') === 'unknown');
$ok('a third mailbox does not inherit mailbox 2\'s id', $st(3, 'imap.two.test') === 'unknown' && $st(3, 'imap.global.test') === 'verified');
MS::set($mysqli, 'sender_auth_authserv_ids_mb_2', '');
$ok('an emptied per-mailbox list falls back to the global one', $st(2, 'imap.global.test') === 'verified');
$thrown = false; try { MS::set($mysqli, 'sender_auth_authserv_ids_mb_2', 'bad id!'); } catch (\InvalidArgumentException $e) { $thrown = true; }
$ok('an invalid id in a per-mailbox list is refused', $thrown);
$thrown = false; try { MS::set($mysqli, 'sender_auth_authserv_ids_mb_x', 'a.test'); } catch (\InvalidArgumentException $e) { $thrown = true; }
$ok('a malformed per-mailbox key is refused', $thrown);

// ---- C. converted mail requests: the note follows the recorded verdict
$ins = function (string $reason, string $ccs, ?string $logDetail, string $mid) use ($mysqli, $one) {
    $mysqli->query("INSERT INTO mail_requests (mail_request_mailbox_id, mail_request_from_email, mail_request_from_name, mail_request_subject, mail_request_body, mail_request_ccs, mail_request_reason, mail_request_received_at, mail_request_message_id)
      VALUES (1, 'new@customer.test', 'New', 'hello $mid', 'hi', '$ccs', '$reason', NOW(), '<$mid>')");
    $id = (int) $mysqli->insert_id;
    if ($logDetail !== null) {
        $d = $mysqli->real_escape_string($logDetail);
        $mysqli->query("INSERT INTO mail_log SET mail_log_mailbox_id = 1, mail_log_from_email = 'new@customer.test', mail_log_outcome = 'mail_request', mail_log_detail = '$d', mail_log_mail_request_id = $id");
    }
    return $id;
};
$conv = fn (int $id) => (int) convertMailRequestToTicket($id, 5);
$t1 = $conv($ins('unknown_sender', 'cc@evil.test', 'unproven: Unknown sender queued for review', 'c1@x.test'));
$ok('unproven + Cc: Unverified sender note, no watcher', $notes($t1, '%Unverified sender%') === 1 && (int) $one("SELECT COUNT(*) FROM ticket_watchers WHERE watcher_ticket_id=$t1 AND watcher_email='cc@evil.test'") === 0);
$t2 = $conv($ins('unknown_sender', '', 'unproven: Unknown sender queued for review', 'c2@x.test'));
$ok('unproven WITHOUT a Cc is marked too (a Cc-less spoof used to convert silently)', $notes($t2, '%Unverified sender%') === 1);
$t3 = $conv($ins('unknown_sender', 'colleague@customer.test', 'Unknown sender queued for review', 'c3@x.test'));
$ok('verified/unmarked + Cc: no claim that the sender was not verified', $notes($t3, '%not verified%') === 0 && $notes($t3, '%Unverified%') === 0 && $notes($t3, '%did not confirm%') === 0);
$ok('...only that the Cc watchers were not added, and none were', $notes($t3, '%Cc recipients were not added%') === 1 && (int) $one("SELECT COUNT(*) FROM ticket_watchers WHERE watcher_ticket_id=$t3 AND watcher_email='colleague@customer.test'") === 0);
$t4 = $conv($ins('rate_limited', '', 'Unknown sender queued for review', 'c4@x.test'));
$ok('verified without a Cc: no note at all', (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$t4 AND ticket_reply_by=0 AND ticket_reply_type='Internal'") === 0);
$t5 = $conv($ins('unknown_sender', '', null, 'c5@x.test'));
$ok('no mail-log row left: "verification was not recorded"', $notes($t5, '%verification was not recorded%') === 1);
$t6 = $conv($ins('unverified_sender', '', null, 'c6@x.test'));
$ok('reason unverified_sender is unproven even without a log row', $notes($t6, '%Unverified sender%') === 1);
// RT1121-R5: an 'unknown' verdict (no usable provider header; the parser logs 'unproven: [unknown] ...') gets the softer note, not the harsh 'Unverified sender' one
$t7 = $conv($ins('unknown_sender', '', 'unproven: [unknown] no trusted authserv-id', 'c7@x.test'));
$ok('unknown verdict: softer "Sender not verified" note, not "Unverified sender"', $notes($t7, '%Sender not verified%') === 1 && $notes($t7, '%Unverified sender%') === 0);
$mq = file_get_contents($root . '/admin/mail_requests.php');
$ok('the Requests queue shows a "Not verified" badge from the logged verdict', str_contains($mq, 'rivetMailRequestVerdictBadge(') && str_contains($mq, 'rivetMailRequestVerdicts(') && str_contains(file_get_contents($root . '/functions.php'), "'unproven: '") && str_contains(file_get_contents($root . '/functions.php'), 'Not verified'));   // R6: one shared decision and badge in functions.php
$help = file_get_contents($root . '/admin/mailbox.php');
$ok('the mailbox help text matches the behaviour (replies get a softer note, once per day)', str_contains($help, 'once per ticket and sender per day'));
exit($fail ? 1 : 0);
