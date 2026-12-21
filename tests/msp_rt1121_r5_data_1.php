<?php
// RT1121-R5 DATA lane: RMM assign_client guard covers tickets/recurring tickets (and asset_details filters them), mail request queue fetches verdicts in one IN()
// pass (no per-row correlated subquery), mailbox edit validates the sender-auth settings before writing, RFC 8215 NAT64 is judged by its IPv4 and the OIDC
// loopback rule decodes embedded IPv4, audit-chain alert dedupe does not accept a planted future stamp, Apache docs, harness (hermetic child Redis, stale stub).
// Run: SCRATCH_TABLES="recovery_alerts assets tickets ticket_assets recurring_tickets recurring_ticket_assets credentials" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r5_data_1.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''"); $m->query('SET foreign_key_checks=0');
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$f = fn (string $p) => (string) file_get_contents("$root/$p");
require_once $root . '/vendor/autoload.php';
require_once $root . '/includes/net_guards.php';

// ---- RMM assign_client: tickets and recurring tickets block a cross-client move
$ag = $f('agent/post/rmm_sync.php');
foreach (['FROM tickets WHERE ticket_asset_id = $asset_id', 'FROM ticket_assets WHERE asset_id = $asset_id', 'FROM recurring_tickets WHERE recurring_ticket_asset_id = $asset_id', 'FROM recurring_ticket_assets WHERE asset_id = $asset_id', 'FROM credentials WHERE credential_asset_id = $asset_id'] as $needle) {
    $ok("assign_client probes: $needle", str_contains($ag, $needle));
}
$ok('assign_client: a failed probe refuses the move (fail closed)', str_contains($ag, '$has_links = !$q || mysqli_num_rows($q) > 0;'));
// the probe SQL is valid against the real schema and answers true for a linked asset
$m->query("INSERT INTO tickets (ticket_id, ticket_asset_id, ticket_client_id, ticket_subject) VALUES (1, 77, 1, 's')");
$m->query("INSERT INTO ticket_assets (ticket_id, asset_id) VALUES (2, 78)");
$m->query("INSERT INTO recurring_tickets (recurring_ticket_id, recurring_ticket_asset_id, recurring_ticket_client_id) VALUES (1, 79, 1)");
$m->query("INSERT INTO recurring_ticket_assets (recurring_ticket_id, asset_id) VALUES (2, 80)");
$m->query("INSERT INTO credentials (credential_id, credential_asset_id, credential_client_id) VALUES (1, 81, 1)");
$probe = fn (string $sql) => ($r = $m->query($sql)) !== false && $r->num_rows > 0;
$ok('probe SQL runs and finds each kind of link', $probe('SELECT 1 FROM tickets WHERE ticket_asset_id = 77 LIMIT 1') && $probe('SELECT 1 FROM ticket_assets WHERE asset_id = 78 LIMIT 1') && $probe('SELECT 1 FROM recurring_tickets WHERE recurring_ticket_asset_id = 79 LIMIT 1') && $probe('SELECT 1 FROM recurring_ticket_assets WHERE asset_id = 80 LIMIT 1') && $probe('SELECT 1 FROM credentials WHERE credential_asset_id = 81 LIMIT 1'));
$ad = $f('agent/asset_details.php');
$ok('asset_details: related tickets and recurring tickets are filtered to the asset\'s own client', substr_count($ad, 'SELECT asset_client_id FROM assets WHERE asset_id = $asset_id)') >= 3 && str_contains($ad, 'AND ticket_client_id = (SELECT asset_client_id') && str_contains($ad, 'AND recurring_ticket_client_id = (SELECT asset_client_id'));

// ---- mail request queues: one IN() pass, no correlated subquery on mail_log
foreach (['admin/mail_requests.php', 'agent/mail_requests.php'] as $q) {
    $s = $f($q);
    $ok("$q: verdicts fetched with one batched helper call (R6: rivetMailRequestVerdicts, one IN() query in functions.php)", str_contains($s, 'rivetMailRequestVerdicts($mysqli, $mr_rows)') && !str_contains($s, 'FROM mail_log ml WHERE') && str_contains($f('functions.php'), 'mail_log_mail_request_id IN ('));
}
$ok('agent queue shows the verdict (R6: shared badge helper, "Unverified sender" text lives in functions.php) / reason badges too', str_contains($f('agent/mail_requests.php'), 'rivetMailRequestVerdictBadge(') && str_contains($f('functions.php'), 'Unverified sender') && str_contains($f('agent/mail_requests.php'), 'Unverified sender'));

// ---- mailbox edit: validate before write, and log the sender-auth change
$mb = $f('admin/post/mailbox.php');
$pe = strpos($mb, "isset(\$_POST['edit_mailbox'])");   // RT1121-R6: the validation lives in edit_mailbox (it was in add_mailbox, which persists none of these settings)
$pv = strpos($mb, 'MailSettings::normaliseAuthservIds', $pe); $pu = strpos($mb, 'mysqli_query($mysqli, "UPDATE mailboxes SET $set');
$ok('mailbox edit: the authserv-id list is validated BEFORE the UPDATE', $pv !== false && $pu !== false && $pv < $pu);
$ok('mailbox edit: the sender-auth mode is validated before the UPDATE and the audit line records mode and ids', strpos($mb, 'The sender verification mode was not recognised', $pe) < $pu && str_contains($mb, "' sender verification mode '") && str_contains($mb, 'authserv-ids='));
$ms = '\RivetMSP\Mail\MailSettings';
$bad = false; try { $ms::normaliseAuthservIds('good.example, bad_id!'); } catch (\InvalidArgumentException $e) { $bad = true; }
$ok('normaliseAuthservIds: refuses an invalid id, normalises a good list', $bad && $ms::normaliseAuthservIds(' Mx.Example ;*.good.test') === 'mx.example,*.good.test');

// ---- net guards: RFC 8215 NAT64 judged by the IPv4 it carries; OIDC loopback decodes embedded forms
$P = fn (string $url, bool $allow, string $int = 's3') => rivetOutboundUrlProblem($m, $int, $url, null, false, $allow);
$ok('64:ff9b:1::/48 is no longer refused outright by the never-list (public IPv4 inside)', rivetOutboundIpNeverAllowed('64:ff9b:1::34d8:101') === false);
$ok('...but a metadata IPv4 inside it still is', rivetOutboundIpNeverAllowed('64:ff9b:1::a9fe:a9fe') === true);
$ok('rivetOutboundIsLoopback: ::127.0.0.1, 64:ff9b::7f00:1 and 64:ff9b:1::7f00:1 are loopback', rivetOutboundIsLoopback('::127.0.0.1') && rivetOutboundIsLoopback('64:ff9b::7f00:1') && rivetOutboundIsLoopback('64:ff9b:1::7f00:1'));
$ok('...and ordinary addresses are not', !rivetOutboundIsLoopback('::') && !rivetOutboundIsLoopback('64:ff9b::808:808') && !rivetOutboundIsLoopback('8.8.8.8') && rivetOutboundIsLoopback('127.0.0.5') && rivetOutboundIsLoopback('::1'));
$ok('OIDC with the LAN switch on still refuses https://[::127.0.0.1]/ and https://[64:ff9b::7f00:1]/', $P('https://[::127.0.0.1]/', true, 'oidc') !== null && $P('https://[64:ff9b::7f00:1]/', true, 'oidc') !== null);

// ---- recovery alerts: an audit-chain key does not honour a planted future stamp
$R = '\RivetMSP\Recovery\RecoveryAlerts';
$m->query('DELETE FROM recovery_alerts');
$m->query("INSERT INTO recovery_alerts (alert_key, alert_last_sent_at, alert_last_message) VALUES ('audit_chain.broken', UTC_TIMESTAMP() + INTERVAL 14 HOUR, 'planted')");
$ok('audit_chain.* key: a stamp 14 h ahead (planted) does not suppress the alert', $R::claim($m, 'audit_chain.broken', 'x') === true);
$ok('...and the genuine recent alert suppresses the repeat', $R::claim($m, 'audit_chain.broken', 'x') === false);
$m->query("INSERT INTO recovery_alerts (alert_key, alert_last_sent_at, alert_last_message) VALUES ('backup.failed', UTC_TIMESTAMP() + INTERVAL 14 HOUR, 'older version row')");
$ok('other keys keep the 15 h skew allowance for rows older versions wrote', $R::claim($m, 'backup.failed', 'x') === false);
$ok('the repeat window of an audit_chain.* key is capped at 24 h', str_contains($f('src/Recovery/RecoveryAlerts.php'), '$hours = min($hours, self::DEDUPE_HOURS);'));

// ---- Apache docs and .htaccess
$ht = $f('.htaccess'); $up = $f('docs/UPDATING.md');
$ok('docs: no trailing comment on the AllowOverride directive line (Apache rejects it)', !preg_match('/^\s*AllowOverride\s+\S+.*#/m', $up));
$ok('docs and .htaccess list AuthConfig (Require rules) with Options', str_contains($ht, 'FileInfo Indexes Limit AuthConfig Options') && str_contains($up, 'FileInfo Indexes Limit AuthConfig Options'));
$ok('uploads/.htaccess: php_flag only under mod_php (PHP-FPM would answer 500)', (bool) preg_match('/<IfModule mod_php\.c>\s*php_flag engine off/', $f('uploads/.htaccess')));

// ---- harness
$sa = $f('tests/lib/scratch_app.php');
$ok('scratch_app: child gets an explicit Redis environment (own port or closed 1), never the overrides unset', str_contains($sa, "RIVETMSP_REDIS_PORT=' . (\$app['redis_port'] ?: 1)") && str_contains($sa, 'RIVETMSP_REDIS_ENV_FILE=/nonexistent') && !str_contains($sa, 'env -u'));
$ok('scratch_app: per-checkout default port window', str_contains($sa, 'crc32('));
$cs = $f('tests/lib/config_stub.php');
$ok('config_stub: rivetConfigStubExclusive removes a stale marked stub once it holds the exclusive lock', (bool) preg_match('/function rivetConfigStubExclusive.*?RIVET_CONFIG_STUB_MARK\)\) \{ @unlink\(\$stub\); \}/s', $cs));
$rs = $f('tests/lib/run_suite.sh');
$ok('run_suite: security_*.php are in the glob, output dir on /dev/shm and cleared', str_contains($rs, '(msp|it|security)_') && str_contains($rs, '/dev/shm/suite_out_') && str_contains($rs, 'rm -f "$OUT"/*.log'));
$ok('with_scratch_db: an empty @@hostname answer is a refusal', str_contains($f('tests/lib/with_scratch_db.sh'), 'cannot read @@hostname'));
// stale-stub behaviour, for real
require_once $root . '/tests/lib/config_stub.php';
$tmp = sys_get_temp_dir() . '/r5stub_' . bin2hex(random_bytes(3)); mkdir($tmp);
file_put_contents("$tmp/config.php", "<?php // " . RIVET_CONFIG_STUB_MARK . "\n");
$h = rivetConfigStubExclusive($tmp);
$ok('a marked leftover stub is gone after taking the exclusive lock', !file_exists("$tmp/config.php"));
file_put_contents("$tmp/config.php", "<?php \$dbhost='real';\n");
flock($h, LOCK_UN); fclose($h);   // same process: a second exclusive take would wait for our own first one
$h2 = rivetConfigStubExclusive($tmp);
$ok('a real config.php is never removed', file_exists("$tmp/config.php"));
@unlink("$tmp/config.php"); @rmdir($tmp); @unlink(rivetConfigStubLockPath($tmp, 'lock')); @unlink(rivetConfigStubLockPath($tmp, 'meta'));
echo $fail ? "\n$fail FAILED\n" : "\nALL PASSED\n";
exit($fail ? 1 : 0);
