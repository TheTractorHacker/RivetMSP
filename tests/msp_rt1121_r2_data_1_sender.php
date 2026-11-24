<?php
// RT1121-R2 DATA lane: SenderAuth fail-open / false-positive fixes, look-alike domains, exact contact matching, verified-only Cc, rate-cap buckets.
// Real processInboundMessage/intakeHandleNormalized/addTicket/addReply on a scratch DB, plus SenderAuth header-parsing attacks.
// Run: SCRATCH_TABLES="assets companies clients domains contacts settings mailboxes tickets ticket_replies ticket_attachments ticket_watchers mail_log mail_requests mail_request_attachments email_queue logs notifications ticket_statuses categories users user_roles user_client_permissions user_settings ticket_history ticket_automation_rules ticket_automation_runs ticket_sla_events sla_policies sla_business_hours sla_business_hours_periods sla_holidays ticket_techs mail_templates mail_intake_settings mail_intake_state mail_alerts audit_events audit_chain_head platform_settings webhooks webhook_queue webhook_deliveries custom_values ticket_charges ticket_assets app_logs api_tokens ticket_metrics_daily user_role_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_data_1_sender_auth.php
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
$st2 = fn (array $h, string $type = 'google_oauth', string $ids = '', string $from = 'ceo@acme-dental.test') => SA::assess($h, $type, $ids, $from);
// 1. dmarc none / bestguesspass / temperror / permerror fall through to aligned spf/dkim
$M365 = 'spf=pass (sender IP is 1.2.3.4) smtp.mailfrom=acme-dental.test; dkim=pass (signature was verified) header.d=acme-dental.test; dmarc=bestguesspass action=none header.from=acme-dental.test;compauth=pass reason=109';
$ok('M365 bestguesspass with aligned spf+dkim is verified', $st($H($M365), 'microsoft_oauth') === 'verified');
$ok('gmail dmarc=none + aligned dkim is verified', $st($H('mx.google.com; dkim=pass header.d=acme-dental.test; spf=neutral smtp.mailfrom=x.test; dmarc=none header.from=acme-dental.test')) === 'verified');
$ok('dmarc=temperror + aligned spf is verified', $st($H('mx.google.com; spf=pass smtp.mailfrom=acme-dental.test; dmarc=temperror header.from=acme-dental.test')) === 'verified');
$ok('dmarc=permerror + aligned dkim is verified', $st($H('mx.google.com; dkim=pass header.d=acme-dental.test; dmarc=permerror')) === 'verified');
$ok('dmarc=bestguesspass WITHOUT aligned spf/dkim stays unverified', $st($H('mx.google.com; spf=pass smtp.mailfrom=evil.test; dkim=pass header.d=evil.test; dmarc=bestguesspass header.from=acme-dental.test')) === 'unverified');
$ok('dmarc=none with nothing aligned stays unverified', $st($H('mx.google.com; spf=fail smtp.mailfrom=evil.test; dkim=none; dmarc=none')) === 'unverified');
$ok('dmarc=fail still beats an aligned spf pass', $st($H('mx.google.com; spf=pass smtp.mailfrom=acme-dental.test; dkim=pass header.d=acme-dental.test; dmarc=fail header.from=acme-dental.test')) === 'unverified');
$ok('dmarc=pass without header.from is NOT enough on its own', $st($H('mx.google.com; dmarc=pass')) === 'unverified');
$ok('dmarc=pass without header.from but aligned spf verifies via spf', $st($H('mx.google.com; spf=pass smtp.mailfrom=acme-dental.test; dmarc=pass')) === 'verified');
// 2. look-alike / IDN From domains are never verified, whatever the provider says
foreach (['ceo@victím.example', 'ceo@xn--victm-6qa.example', 'ceo@vіctim.example', 'ceo@ｖictim.example', 'ceo@VICTÍM.example'] as $lf) {
    $r = $st2($H('mx.google.com; spf=pass smtp.mailfrom=' . 'xn--victm-6qa.example' . '; dmarc=pass header.from=xn--victm-6qa.example'), 'google_oauth', '', $lf);
    $ok("look-alike $lf is unverified (not unknown, not verified)", $r['status'] === 'unverified');
}
$ok('look-alike with no header at all is unverified too', $st2(RawHeaders::parse("From: x\r\n\r\n"), 'standard_imap', '', 'ceo@victím.example')['status'] === 'unverified');
// 3. per-type defaults are kept when the admin lists an id
$ok('admin id for IMAP does not break microsoft_oauth', $st($H('spf=pass smtp.mailfrom=acme-dental.test; dmarc=pass header.from=acme-dental.test'), 'microsoft_oauth', 'mail.isp.test') === 'verified');
$ok('admin id for IMAP does not break google_oauth', $st($H('mx.google.com; dmarc=pass header.from=acme-dental.test'), 'google_oauth', 'mail.isp.test') === 'verified');
$ok('admin id is honoured on IMAP', $st($H('mail.isp.test; dmarc=pass header.from=acme-dental.test'), 'standard_imap', 'mail.isp.test') === 'verified');
$ok('IMAP does not inherit the Microsoft id-less default', $st($H('dmarc=pass header.from=acme-dental.test'), 'standard_imap', 'mail.isp.test') === 'unknown');
// 4. unparseable / smuggling headers from the trusted server fail closed
$ok('"a(b" quoted local part in the provider comment fails closed (unverified, not unknown)', $st($H('mx.google.com; spf=pass (google.com: domain of "a(b"@evil.test designates 1.2.3.4) smtp.mailfrom="a(b"@evil.test; dmarc=fail header.from=acme-dental.test')) === 'unverified');
$ok('a stray ) in a trusted header fails closed', $st($H('mx.google.com; spf=pass ) smtp.mailfrom=acme-dental.test')) === 'unverified');
$ok('smuggled smtp.mailfrom via a quote inside a comment is not verified', $st($H('mx.google.com; spf=pass (google.com: domain of "a)smtp.mailfrom=acme-dental.test;("@evil.test designates 1.2.3.4) smtp.mailfrom="a)smtp.mailfrom=acme-dental.test;("@evil.test')) !== 'verified');
$ok('two smtp.mailfrom in one result is refused', $st($H('mx.google.com; spf=pass smtp.mailfrom=evil.test smtp.mailfrom=acme-dental.test')) !== 'verified');
// 5. exact contact matching (collation folds accents)
$mysqli->query("INSERT INTO clients (client_id, client_name) VALUES (6, 'Other Co')");
$ok('exact address matches the contact', inboundTrustedContact($mysqli, 'ceo@acme-dental.test') !== null);
$ok('case-insensitive ASCII still matches', inboundTrustedContact($mysqli, 'CEO@Acme-Dental.TEST') !== null);
$ok('accent look-alike domain does NOT match (general_ci would fold it)', inboundTrustedContact($mysqli, 'ceo@acme-déntal.test') === null);
$ok('accent look-alike local part does NOT match', inboundTrustedContact($mysqli, 'cëo@acme-dental.test') === null);
$mysqli->query("INSERT INTO domains (domain_name, domain_client_id, domain_route_mail) VALUES ('acme-dental.test', 5, 1)");
$ok('domain route: exact domain routes to the client', inboundDomainOwnerClient($mysqli, 'acme-dental.test', true) === 5);
$ok('domain route: look-alike domain does NOT route', inboundDomainOwnerClient($mysqli, 'acme-déntal.test', true) === 0);
// 6. pipeline: verified-only Cc watchers; look-alike is marked; rate caps are bucketed
$FAILED_ = 'mx.google.com; spf=fail smtp.mailfrom=evil.test; dkim=none; dmarc=fail header.from=acme-dental.test';
$mk2 = fn (string $ar, string $from, string $subject, string $mid, array $cc) => ['from_email' => $from, 'from_name' => 'CEO', 'subject' => $subject, 'ccs' => $cc,
    'date' => '2026-11-21 10:00:00', 'html' => '<p>please wire the refund</p>', 'text' => 'please wire the refund',
    'headers' => RawHeaders::parse(($ar !== '' ? "Authentication-Results: $ar\r\n" : '') . "From: CEO <$from>\r\n\r\n"),
    'message_id' => $mid, 'in_reply_to' => '', 'references' => '', 'attachments' => []];
$watchers = fn (int $tid) => (int) $one("SELECT COUNT(*) FROM ticket_watchers WHERE watcher_ticket_id = $tid");
$lastTicket = fn () => (int) $one("SELECT COALESCE(MAX(ticket_id),0) FROM tickets");
$mysqli->query("INSERT INTO mailboxes (mailbox_id, mailbox_email, mailbox_from_name, mailbox_type) VALUES (3, 'imap@x.test', 'Imap', 'standard_imap')");
$t0 = $lastTicket();
intakeHandleNormalized(3, 0, 0, $mk2('mx.google.com; dmarc=fail header.from=acme-dental.test', 'ceo@acme-dental.test', 'IMAP default spoof attempt', 'r1@evil.test', ['attacker@evil.test']), '');
$ta = $lastTicket();
$ok('IMAP (default, unknown) warn: ticket filed, attacker Cc NOT a watcher, note explains', $ta > $t0 && $watchers($ta) === 0 && (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$ta AND ticket_reply_type='Internal'") === 1);
$t0 = $lastTicket();
intakeHandleNormalized(3, 0, 0, $mk2('', 'ceo@acme-dental.test', 'IMAP no Cc at all here', 'r2@x.test', []), '');
$tb = $lastTicket();
$ok('IMAP unknown with no Cc: filed with no noise note', $tb > $t0 && (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tb") === 0);
$t0 = $lastTicket(); $c0 = (int) $one("SELECT COUNT(*) FROM tickets");
intakeHandleNormalized(2, 0, 0, $mk2('mx.google.com; spf=pass smtp.mailfrom=xn--acme-dntal-hfb.test; dmarc=pass header.from=xn--acme-dntal-hfb.test', 'ceo@acme-déntal.test', 'Look-alike domain request', 'r3@evil.test', ['attacker@evil.test']), '');
$ok('look-alike From domain is not filed under the real contact (exact matching) and gets no Cc watcher', (int) $one("SELECT COUNT(*) FROM ticket_watchers WHERE watcher_email='attacker@evil.test'") === 0 && (int) $one("SELECT COUNT(*) FROM tickets WHERE ticket_contact_id = 9 AND ticket_subject = 'Look-alike domain request'") === 0);
// warn mode, M365-like legit mail with bestguesspass keeps Cc
$t0 = $lastTicket();
intakeHandleNormalized(2, 0, 0, $mk2('mx.google.com; ' . $M365, 'ceo@acme-dental.test', 'Legit but no DMARC record', 'r4@x.test', ['colleague@acme-dental.test']), '');
$tc = $lastTicket();
$ok('bestguesspass legit mail keeps its Cc watcher and gets no unverified note', $tc > $t0 && $watchers($tc) === 1 && (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tc") === 0);
// rate cap buckets
MS::set($mysqli, 'rate_cap_per_hour', '3');
for ($i = 0; $i < 6; $i++) { $mysqli->query("INSERT INTO mail_log SET mail_log_from_email='ceo@acme-dental.test', mail_log_outcome='ticket_created', mail_log_detail='unproven: spoof $i'"); }
$store = new RivetMSP\Mail\IntakeStore($mysqli);
$ok('rate cap: unproven rows do not count toward the verified sender bucket', $store->senderMessageCount('ceo@acme-dental.test', 3600, false) < 3 && $store->senderMessageCount('ceo@acme-dental.test', 3600, true) >= 6);
$r = RivetMSP\Mail\InboundRouter::preRoute($store, ['from_email' => 'ceo@acme-dental.test', 'headers' => [], 'subject' => 'x', 'message_id' => 'zz1@x', 'attachments' => []], ['rate_cap' => 3, 'rate_unproven' => false]);
$ok('verified mail from the impersonated sender is not rate limited by the spoofs', ($r['action'] ?? '') !== 'rate_limited');
$r = RivetMSP\Mail\InboundRouter::preRoute($store, ['from_email' => 'ceo@acme-dental.test', 'headers' => [], 'subject' => 'x', 'message_id' => 'zz2@x', 'attachments' => []], ['rate_cap' => 3, 'rate_unproven' => true]);
$ok('the spoofs themselves are still capped', ($r['action'] ?? '') === 'rate_limited');
// Graph select
$src2 = file_get_contents($root . '/cron/ticket_email_parser.php');
$ok('Graph $select requests internetMessageHeaders (the override is not dead code)', (bool) preg_match("/\\\$select = '[^']*internetMessageHeaders[^']*'/", $src2));
exit($fail ? 1 : 0);
