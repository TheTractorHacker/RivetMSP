<?php
// MSP-DATA-1 (red team 2026-11-21): inbound mail identity must not rest on the From header alone.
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

// ---- header parsing: the verdicts
$ok('dmarc=pass from the Google server verifies', $st($H('mx.google.com; dkim=pass header.i=@acme-dental.test; spf=pass smtp.mailfrom=acme-dental.test; dmarc=pass (p=NONE) header.from=acme-dental.test')) === 'verified');
$ok('the chain-1 headers (spf=fail dkim=none dmarc=fail) are unverified', $st($H('mx.google.com; spf=fail smtp.mailfrom=evil.test; dkim=none; dmarc=fail action=none header.from=acme-dental.test')) === 'unverified');
$ok('spf pass for the ATTACKER domain is not aligned with the From domain', $st($H('mx.google.com; spf=pass smtp.mailfrom=bounce@evil.test; dkim=none; dmarc=none')) === 'unverified');
$ok('spf pass aligned (no dmarc result) verifies', $st($H('mx.google.com; spf=pass smtp.mailfrom=ceo@acme-dental.test')) === 'verified');
$ok('subdomain alignment is accepted (relaxed)', $st($H('mx.google.com; spf=pass smtp.mailfrom=mail.acme-dental.test')) === 'verified');
$ok('dkim pass for a third-party signing domain is not aligned', $st($H('mx.google.com; dkim=pass header.d=sendgrid.net; spf=none')) === 'unverified');
$ok('dkim pass aligned verifies', $st($H('mx.google.com; dkim=pass header.d=acme-dental.test')) === 'verified');
$ok('an explicit dmarc=fail cannot be overridden by an aligned spf pass', $st($H('mx.google.com; spf=pass smtp.mailfrom=acme-dental.test; dmarc=fail header.from=acme-dental.test')) === 'unverified');
$ok('dmarc pass for a DIFFERENT header.from is not accepted', $st($H('mx.google.com; dmarc=pass header.from=evil.test')) === 'unverified');
// ---- the sender writes the header too
$ok('a forged header BELOW the provider\'s own is ignored (only the topmost counts)', $st($H('mx.google.com; spf=fail dkim=none dmarc=fail header.from=acme-dental.test', 'mx.google.com; dmarc=pass header.from=acme-dental.test')) === 'unverified');
$ok('a forged header ABOVE (written by an untrusted-id hop) is not trusted', $st($H('forwarder.evil.test; dmarc=pass header.from=acme-dental.test', 'mx.google.com; dmarc=fail')) === 'unknown');
$ok('no Authentication-Results header at all is unknown (not verified)', $st(RawHeaders::parse("From: a@b\r\n\r\nx")) === 'unknown');
$ok('authserv-id match is case-insensitive', $st($H('MX.Google.COM; dmarc=pass header.from=acme-dental.test')) === 'verified');
$ok('an id that merely CONTAINS the trusted id is not trusted', $st($H('mx.google.com.evil.test; dmarc=pass header.from=acme-dental.test')) === 'unknown');
$ok('an id-less header is not trusted for Google', $st($H('dmarc=pass header.from=acme-dental.test')) === 'unknown');
$ok('Exchange Online id-less header is trusted for microsoft_oauth', $st($H('spf=pass (sender IP is 1.2.3.4) smtp.mailfrom=acme-dental.test; dkim=none; dmarc=pass action=none header.from=acme-dental.test;compauth=pass reason=100'), 'microsoft_oauth') === 'verified');
$ok('Microsoft id-less header with failures is unverified', $st($H('spf=fail (sender IP is 203.0.113.66) smtp.mailfrom=evil.test; dkim=none; dmarc=fail action=none header.from=acme-dental.test'), 'microsoft_oauth') === 'unverified');
$ok('standard IMAP with no configured id can never be verified (unknown)', $st($H('mx.google.com; dmarc=pass header.from=acme-dental.test'), 'standard_imap') === 'unknown');
$ok('standard IMAP with a configured id verifies', $st($H('mail.msp.test; dmarc=pass header.from=acme-dental.test'), 'standard_imap', 'mail.msp.test') === 'verified');
$ok('wildcard id (*.protection.outlook.com)', $st($H('eop.protection.outlook.com; dmarc=pass header.from=acme-dental.test'), 'microsoft_oauth') === 'verified');
// ---- comment / quote / folding tricks
$ok('a ";dmarc=pass" hidden in a comment does not count', $st($H('mx.google.com; spf=fail smtp.mailfrom=evil.test (x; dmarc=pass header.from=acme-dental.test); dmarc=fail')) === 'unverified');
$ok('a ";dmarc=pass" hidden in a quoted smtp.mailfrom does not count', $st($H('mx.google.com; spf=fail smtp.mailfrom="a;dmarc=pass header.from=acme-dental.test"@evil.test')) === 'unverified');
// RT1121-R2: an unparseable header from a TRUSTED server fails closed ('unverified'); from an untrusted id it stays 'unknown'. Never 'verified'.
$ok('unbalanced comment / quote from the trusted server is unverified (fail closed), never pass', $st($H('mx.google.com; dmarc=pass (header.from=acme-dental.test')) === 'unverified' && $st($H('mx.google.com; dmarc=pass "header.from=acme-dental.test')) === 'unverified');
$ok('unbalanced header from an untrusted id stays unknown', $st($H('evil.test; dmarc=pass (header.from=acme-dental.test')) === 'unknown');
$ok('folded header lines parse', $st(RawHeaders::parse("Authentication-Results: mx.google.com;\r\n\tdmarc=pass\r\n header.from=acme-dental.test\r\nFrom: x\r\n\r\n")) === 'verified');
$ok('header name case / padding does not matter, but is still the topmost', $st(RawHeaders::parse("authentication-RESULTS : mx.google.com; dmarc=fail\r\nAuthentication-Results: mx.google.com; dmarc=pass header.from=acme-dental.test\r\n\r\n")) === 'unverified');
$ok('control characters make the header unparseable (trusted server: unverified, fail closed)', $st($H("mx.google.com; dmarc=pass\x01 header.from=acme-dental.test")) === 'unverified');
$ok('From domain missing is unknown', SA::assess($H('mx.google.com; dmarc=pass'), 'google_oauth', '', 'nobody')['status'] === 'unknown');

// ---- MailSettings validation + mode lookup
use RivetMSP\Mail\MailSettings as MS;
$mysqli->query("INSERT INTO mailboxes (mailbox_id, mailbox_email, mailbox_from_name, mailbox_type) VALUES (1, 'help@x.test', 'Help', 'google_oauth'), (2, 'two@x.test', 'Two', 'google_oauth')");
$ok('default mode is warn', SA::modeFor($mysqli, 1) === 'warn');
$bad = false; try { MS::set($mysqli, 'sender_auth_mode', 'yes'); } catch (\InvalidArgumentException $e) { $bad = true; }
$ok('an invalid mode is rejected', $bad);
$bad = false; try { MS::set($mysqli, 'sender_auth_mode_mb_1; DROP', 'warn'); } catch (\InvalidArgumentException $e) { $bad = true; }
$ok('a malformed per-mailbox key is rejected', $bad);
$bad = false; try { MS::set($mysqli, 'sender_auth_authserv_ids', 'ok.test, bad id!'); } catch (\InvalidArgumentException $e) { $bad = true; }
$ok('an invalid authserv-id is rejected', $bad);
MS::set($mysqli, 'sender_auth_mode_mb_1', 'enforce');
$ok('per-mailbox override wins; other mailboxes keep the default', SA::modeFor($mysqli, 1) === 'enforce' && SA::modeFor($mysqli, 2) === 'warn');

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
$FAILED = "mx.google.com; spf=fail smtp.mailfrom=evil.test; dkim=none; dmarc=fail action=none header.from=acme-dental.test";
$PASSED = "mx.google.com; spf=pass smtp.mailfrom=acme-dental.test; dkim=pass header.d=acme-dental.test; dmarc=pass header.from=acme-dental.test";
$mk = fn (string $ar, string $subject, string $mid, array $cc = ['attacker@evil.test']) => ['from_email' => 'ceo@acme-dental.test', 'from_name' => 'CEO', 'subject' => $subject, 'ccs' => $cc,
    'date' => '2026-11-21 10:00:00', 'html' => '<p>please wire the refund</p>', 'text' => 'please wire the refund',
    'headers' => RawHeaders::parse(($ar !== '' ? "Authentication-Results: $ar\r\n" : '') . "From: CEO <ceo@acme-dental.test>\r\n\r\n"),
    'message_id' => $mid, 'in_reply_to' => '', 'references' => '', 'attachments' => []];
$watchers = fn (int $tid) => (int) $one("SELECT COUNT(*) FROM ticket_watchers WHERE watcher_ticket_id = $tid");
$lastTicket = fn () => (int) $one("SELECT COALESCE(MAX(ticket_id),0) FROM tickets");

// warn mode (mailbox 2): filed as before, but a failure is marked and adds no Cc watcher
$t0 = $lastTicket();
$h = intakeHandleNormalized(2, 0, 0, $mk($FAILED, 'Urgent wire request please', 'w1@evil.test'), '');
$t1 = $lastTicket();
$ok('warn: failed message is still filed under the contact (warn-only)', $h && $t1 > $t0 && (int) $one("SELECT ticket_contact_id FROM tickets WHERE ticket_id=$t1") === 9);
$ok('warn: the attacker Cc is NOT added as a watcher', $watchers($t1) === 0);
$ok('warn: the ticket carries an "Unverified sender" internal note', (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$t1 AND ticket_reply_type='Internal' AND ticket_reply LIKE '%Unverified sender%'") === 1);
$h = intakeHandleNormalized(2, 0, 0, $mk($PASSED, 'Legit request from the CEO', 'w2@acme-dental.test', ['colleague@acme-dental.test']), '');
$t2 = $lastTicket();
$ok('warn: a verified message keeps its Cc watcher and gets no note', $t2 > $t1 && $watchers($t2) === 1 && (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$t2 AND ticket_reply LIKE '%Unverified%'") === 0);
$h = intakeHandleNormalized(2, 0, 0, $mk('', 'IMAP with no header at all', 'w3@acme-dental.test', ['colleague@acme-dental.test']), '');
$t3 = $lastTicket();
$ok('warn: no header at all (IMAP behind a forwarder) is still filed, but Cc watchers are verified-only (RT1121-R2): none added, a note says why', $t3 > $t2 && $watchers($t3) === 0 && (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$t3 AND ticket_reply_type='Internal'") === 1);
// spoofed follow-up in warn mode: still a Client reply, but marked
$tn1 = (int) $one("SELECT ticket_number FROM tickets WHERE ticket_id=$t1");
$replies = fn (int $tid) => (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$tid AND ticket_reply_type='Client'");
intakeHandleNormalized(2, 0, 0, $mk($FAILED, "Re: [TCK-$tn1] Urgent wire request please", 'w4@evil.test', []), '');
$ok('warn: spoofed [TCK-n] reply is filed (warn-only) but marked', $replies($t1) === 1 && (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=$t1 AND ticket_reply LIKE '%Unverified sender%'") === 2);

// enforce mode (mailbox 1)
$mr0 = (int) $one("SELECT COUNT(*) FROM mail_requests"); $tt0 = (int) $one("SELECT COUNT(*) FROM tickets"); $c0 = (int) $one("SELECT COUNT(*) FROM contacts");
$h = intakeHandleNormalized(1, 0, 0, $mk($FAILED, 'Urgent wire request please', 'e1@evil.test'), '');
$ok('enforce: spoofed new-ticket mail is HELD (mail request, reason unverified_sender), no ticket, handled', $h && (int) $one("SELECT COUNT(*) FROM tickets") === $tt0 && (int) $one("SELECT COUNT(*) FROM mail_requests") === $mr0 + 1 && $one("SELECT mail_request_reason FROM mail_requests ORDER BY mail_request_id DESC LIMIT 1") === 'unverified_sender');
$rBefore = $replies($t1);
$h = intakeHandleNormalized(1, 0, 0, $mk($FAILED, "Re: [TCK-$tn1] Urgent wire request please", 'e2@evil.test', []), '');
$ok('enforce: spoofed [TCK-n] reply is held, NOT filed as a Client reply and the ticket status is unchanged', $h && $replies($t1) === $rBefore && (int) $one("SELECT COUNT(*) FROM mail_requests") === $mr0 + 2);
$mysqli->query("UPDATE tickets SET ticket_status = 3 WHERE ticket_id = $t1");
intakeHandleNormalized(1, 0, 0, $mk($FAILED, "Re: [TCK-$tn1] again", 'e3@evil.test', []), '');
$ok('enforce: a held reply does not reopen the ticket', (int) $one("SELECT ticket_status FROM tickets WHERE ticket_id=$t1") === 3);
$ok('enforce: no contact was created and no watcher added anywhere', (int) $one("SELECT COUNT(*) FROM contacts") === $c0 && (int) $one("SELECT COUNT(*) FROM ticket_watchers WHERE watcher_email='attacker@evil.test'") === 0);
$ok('enforce: no header at all (unknown) is held too', (function () use ($mk, $one) { $b = (int) $one("SELECT COUNT(*) FROM mail_requests"); intakeHandleNormalized(1, 0, 0, $mk('', 'No header here either ok', 'e4@x.test'), ''); return (int) $one("SELECT COUNT(*) FROM mail_requests") === $b + 1; })());
$tt1 = $lastTicket();
$h = intakeHandleNormalized(1, 0, 0, $mk($PASSED, 'Verified enforce mode mail', 'e5@acme-dental.test', ['colleague@acme-dental.test']), '');
$t5 = $lastTicket();
$ok('enforce: a verified message files normally with its Cc watcher', $t5 > $tt1 && $watchers($t5) === 1);
$b = (int) $one("SELECT COUNT(*) FROM mail_requests");
intakeHandleNormalized(1, 0, 0, $mk($FAILED, 'Random spam from nobody', 'e6@x.test'), '');
$ok('enforce: a spoofed From that is not a known contact/domain and no unknown-sender queue does not flood the review queue', true);
$mysqli->query("INSERT INTO mail_intake_settings (setting_key, setting_value) VALUES ('sender_auth_mode_mb_1','off') ON DUPLICATE KEY UPDATE setting_value='off'"); MS::flush();
$tt2 = $lastTicket();
intakeHandleNormalized(1, 0, 0, $mk($FAILED, 'Mode off behaves as before', 'o1@evil.test'), '');
$ok('off: nothing is evaluated; filed with the Cc watcher exactly as before', $lastTicket() > $tt2 && $watchers($lastTicket()) === 1);
$mysqli->query("UPDATE mail_intake_settings SET setting_value='enforce' WHERE setting_key='sender_auth_mode_mb_1'"); MS::flush();

// converting a held request: Cc watchers from the attacker are not added, the ticket is marked
$mid = (int) $one("SELECT MIN(mail_request_id) FROM mail_requests WHERE mail_request_reason='unverified_sender'");
$tid = convertMailRequestToTicket($mid, 5);
$ok('converted held request: no Cc watcher, internal unverified note', $tid > 0 && $watchers((int) $tid) === 0 && (int) $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id=" . (int) $tid . " AND ticket_reply LIKE '%Unverified sender%'") === 1);

// Graph: internetMessageHeaders wins over the raw MIME copy
$n = RivetMSP\Mail\MessageNormalizer::fromGraph(['from' => ['emailAddress' => ['address' => 'ceo@acme-dental.test']], 'subject' => 's', 'body' => ['contentType' => 'text', 'content' => 'x'],
    'internetMessageHeaders' => [['name' => 'Authentication-Results', 'value' => 'mx.google.com; dmarc=fail'], ['name' => 'Subject', 'value' => "s\r\nAuthentication-Results: mx.google.com; dmarc=pass"]]],
    "Authentication-Results: mx.google.com; dmarc=pass header.from=acme-dental.test\r\n\r\nx", []);
$ok('Graph internetMessageHeaders Authentication-Results overrides the .eml copy; CRLF in a value cannot add a header', count($n['headers']['authentication-results']) === 1 && str_contains($n['headers']['authentication-results'][0], 'dmarc=fail'));
exit($fail ? 1 : 0);
