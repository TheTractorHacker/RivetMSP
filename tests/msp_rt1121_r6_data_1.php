<?php
// Round 6, DATA lane. Each assertion failed on rt1121-r5 (83501f2f7): harness hermeticity, NAT64 candidates, mail verdict decision, rack legacy links, mailbox edit order, admin staff assignment.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r6_data_1.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
require_once __DIR__ . '/lib/scratch_app.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = static fn (string $p): string => (string) file_get_contents("$root/$p");
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''"); $m->query('SET FOREIGN_KEY_CHECKS=0');
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;

// ---- harness: key ring, ports, output dir, schema failure, socket owner
$kf = (string) getenv('RIVETMSP_KEYFILE');
$ok('with_scratch_db.sh gives the run its own generated key ring (in its temp dir, never /etc/rivetmsp)', $kf !== '' && !str_starts_with($kf, '/etc/rivetmsp') && is_file($kf) && str_starts_with($kf, (string) getenv('TMPDIR')));
$ok('the scratch app config does not name the host key ring', !str_contains($f('tests/lib/scratch_app.php'), 'keys.json'));
$ports = []; for ($i = 0; $i < 30; $i++) { $ports[] = scratchFreePort(); }
$ok('scratchFreePort stays below the kernel ephemeral range (20000..31999)', min($ports) >= 20000 && max($ports) < 32000);
putenv('SCRATCH_PORT_MIN=25000'); putenv('SCRATCH_PORT_MAX');
$p = scratchFreePort();
$ok('SCRATCH_PORT_MIN alone gives MIN..MIN+999, not a swapped range', $p >= 25000 && $p <= 25999);
putenv('SCRATCH_PORT_MIN');
$sock = (string) getenv('RIVETMSP_PRIVATE_SOCKET');
$tmp = sys_get_temp_dir() . '/rt_r6_data_' . bin2hex(random_bytes(4)); mkdir($tmp);
file_put_contents("$tmp/keep.log", 'x');
$env = 'RIVET_SUITE_OUT=' . escapeshellarg($tmp) . ' RIVETMSP_PRIVATE_SOCKET=' . escapeshellarg($sock);
shell_exec("$env bash " . escapeshellarg("$root/tests/lib/run_suite.sh") . ' tests/no_such_test_pattern_r6_*.php 2>&1');
$ok('run_suite.sh never deletes *.log in a directory it did not create (it uses a subdirectory)', is_file("$tmp/keep.log") && is_file("$tmp/rivet-suite-out/.rivet-suite-out"));
shell_exec("$env bash " . escapeshellarg("$root/tests/lib/run_suite.sh") . ' tests/no_such_test_pattern_r6_*.php 2>&1');
file_put_contents("$tmp/rivet-suite-out/old.log", 'x');
shell_exec("$env bash " . escapeshellarg("$root/tests/lib/run_suite.sh") . ' tests/no_such_test_pattern_r6_*.php 2>&1');
$ok('...and clears the stale logs of a directory it did make', !is_file("$tmp/rivet-suite-out/old.log") && is_file("$tmp/keep.log"));
// a schema that does not load is an environment failure (rc 78), not a test run on a partial schema
@mkdir("$tmp/fake/tests/lib", 0777, true);
copy("$root/tests/lib/with_scratch_db.sh", "$tmp/fake/tests/lib/with_scratch_db.sh");
file_put_contents("$tmp/fake/db.sql", "CREATE TABLE `t1` (\n  `a` int(11) NOT NULL\n) ENGINE=InnoDB;\nCREATE TABLE `t2` (`a` int(11), `b` nonsense_type);\n");
$o = []; exec('RIVETMSP_PRIVATE_SOCKET=' . escapeshellarg($sock) . ' bash ' . escapeshellarg("$tmp/fake/tests/lib/with_scratch_db.sh") . ' echo SHOULD_NOT_RUN 2>&1', $o, $rc);
$ok('a scratch schema that fails to load stops with rc 78 and does not run the command', $rc === 78 && !in_array('SHOULD_NOT_RUN', $o, true) && str_contains(implode("\n", $o), 'schema load failed'));
$o = []; exec('RIVETMSP_KEYFILE=/etc/rivetmsp/keys.json RIVETMSP_PRIVATE_SOCKET=' . escapeshellarg($sock) . ' bash ' . escapeshellarg("$root/tests/lib/with_scratch_db.sh") . ' echo X 2>&1', $o, $rc);
$ok('an explicit host key ring path is refused', $rc === 2 && str_contains(implode("\n", $o), 'host key ring'));
shell_exec('rm -rf ' . escapeshellarg($tmp));
$cs = $f('tests/lib/config_stub.php');
$ok('config_stub: the last runner out removes the lock and meta files (inode-checked open)', str_contains($cs, "@unlink(rivetConfigStubLockPath(\$root, 'lock'))") && str_contains($cs, 'rivetConfigStubLockOpen'));
foreach (['tests/msp_ds_110_root_redirect.php', 'tests/msp_ds2_165.php', 'tests/msp_ds2_182.php', 'tests/msp_m3_21.php', 'tests/msp_rt1121_r2_data_2_outbound.php'] as $t) {
    $ok("$t: ports come from scratchFreePort (no hard-coded ranges above the ephemeral start)", str_contains($f($t), 'scratchFreePort()') && !preg_match('/random_int\((2|3|4)\d{4}/', $f($t)));
}

// ---- net_guards: local-use NAT64 judged by the IPv4 it carries
require_once $root . '/includes/net_guards.php';
$cand = fn (string $ip) => rivetOutboundIpCandidates($ip);
$ok('64:ff9b:1:3412:1:100:: (/48 layout of 52.18.1.1): candidate 52.18.1.1, no 0.0.0.0', in_array('52.18.1.1', $cand('64:ff9b:1:3412:1:100::'), true) && !in_array('0.0.0.0', $cand('64:ff9b:1:3412:1:100::'), true));
$ok('64:ff9b:1:e000::3412:101 (/96 sub-prefix): candidate 52.18.1.1, no 224.0.0.0', in_array('52.18.1.1', $cand('64:ff9b:1:e000:0:0:3412:101'), true) && !in_array('224.0.0.0', $cand('64:ff9b:1:e000:0:0:3412:101'), true));
$ok('64:ff9b:1:abcd:ef00:0:3412:101: every RFC 6052 layout is judged (R7; the /64 reading 0.0.0.52 fails closed)', rivetOutboundIpNeverAllowed('64:ff9b:1:abcd:ef00:0:3412:101'));
$ok('the metadata address behind the prefix is still a candidate (both layouts)', in_array('169.254.169.254', $cand('64:ff9b:1::a9fe:a9fe'), true) && in_array('169.254.169.254', $cand('64:ff9b:1:a9fe:a9:fe00::'), true));
$ok('...and still never-allowed', rivetOutboundIpNeverAllowed('64:ff9b:1::a9fe:a9fe') && rivetOutboundIpNeverAllowed('64:ff9b:1:a9fe:a9:fe00::') && !rivetOutboundIpNeverAllowed('64:ff9b:1:3412:1:100::'));

// ---- mail verdict: one decision
$GLOBALS['mysqli'] = $m;
require_once $root . '/functions.php';
$m->query("INSERT INTO mail_requests (mail_request_id, mail_request_from_email, mail_request_reason) VALUES (1,'a@x.test',''),(2,'b@x.test','unverified_sender'),(3,'c@x.test',''),(4,'d@x.test',''),(5,'e@x.test','unverified_sender'),(6,'f@x.test','')");
$m->query("INSERT INTO mail_log (mail_log_mail_request_id, mail_log_detail) VALUES (1,'unproven: [unknown] no verdict'),(2,'unproven: [unknown] no verdict'),(3,'unproven: spf fail'),(4,'queued'),(6,'queued'),(6,'unproven: [unknown] later')");
$rows = []; foreach ([1 => '', 2 => 'unverified_sender', 3 => '', 4 => '', 5 => 'unverified_sender', 6 => ''] as $id => $r) { $rows[] = ['mail_request_id' => $id, 'mail_request_reason' => $r]; }
$bulk = rivetMailRequestVerdicts($m, $rows); ksort($bulk);
$want = [1 => 'unknown', 2 => 'unproven', 3 => 'unproven', 4 => 'ok', 5 => 'unproven', 6 => 'unknown'];
$ok('bulk helper: [unknown] -> unknown, reason unverified_sender first (even over [unknown]), newest log row wins', $bulk === $want);
$single = []; foreach ($want as $id => $_) { $single[$id] = rivetMailRequestVerdict($m, $id, $rows[$id - 1]['mail_request_reason']); }
$ok('the single-row helper agrees with the bulk helper on every row', $single === $want);
$ok('badges: unknown shows "Not checked", unproven "Not verified", ok nothing, queues stay quiet about unrecorded',
    str_contains(rivetMailRequestVerdictBadge('unknown'), 'Not checked') && str_contains(rivetMailRequestVerdictBadge('unproven'), 'Not verified') && rivetMailRequestVerdictBadge('ok') === ''
    && str_contains(rivetMailRequestVerdictBadge('unrecorded'), 'not recorded') && rivetMailRequestVerdictBadge('unrecorded', '', true) === '' && rivetMailRequestVerdictBadge('unproven', 'unverified_sender') === '');
$ok('view and convert modals and both queues render the badge helper', str_contains($f('agent/modals/mail_request/mail_request_view.php'), 'rivetMailRequestVerdictBadge(') && str_contains($f('agent/modals/mail_request/mail_request_convert.php'), 'rivetMailRequestVerdictBadge(')
    && str_contains($f('agent/mail_requests.php'), 'rivetMailRequestVerdictBadge(') && str_contains($f('admin/mail_requests.php'), 'rivetMailRequestVerdictBadge('));

// ---- staffMayWorkClient: an Administrator with client-access rows may work any client
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'Technician',0)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'Tech','t@x.test','x',2,1,1)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES (1,2),(2,2)");
$ok('admin with a client-access row for client 2 may work client 1', staffMayWorkClient($m, 1, 1) === true && staffMayWorkClient($m, 1, 2) === true);
$ok('a restricted technician still may not work another client', staffMayWorkClient($m, 2, 1) === false && staffMayWorkClient($m, 2, 2) === true);

// ---- racks: unchanged legacy cross-client links stay saveable, changed ones are refused
$m->query("INSERT INTO locations (location_id, location_name, location_client_id) VALUES (1,'LocA',1),(2,'LocB',2),(3,'LocC',2)");
$m->query("INSERT INTO assets (asset_id, asset_name, asset_client_id) VALUES (1,'AssetA',1),(2,'AssetB',2),(3,'AssetC',2)");
$m->query("INSERT INTO racks (rack_id, rack_name, rack_type, rack_units, rack_location_id, rack_client_id) VALUES (1,'R1','Wall',10,2,1)");
$m->query("INSERT INTO rack_units (unit_id, unit_rack_id, unit_device, unit_asset_id, unit_start_number, unit_end_number) VALUES (1,1,'dev',2,1,2)");
$rk = ['edit_rack' => 1, 'rack_id' => 1, 'name' => 'R1renamed', 'description' => '', 'type' => 'Wall', 'make' => '', 'depth' => '', 'units' => 10, 'physical_location' => '', 'location' => 2, 'notes' => ''];
runPostHandler('rack.php', 1, $rk);
$ok('edit_rack: rename with the unchanged legacy cross-client location saves', $one('SELECT rack_name FROM racks WHERE rack_id=1') === 'R1renamed');
[$out, $alert] = runPostHandler('rack.php', 1, ['name' => 'R1other', 'location' => 3] + $rk);
$ok('edit_rack: changing to another client\'s location is refused', $one('SELECT rack_name FROM racks WHERE rack_id=1') === 'R1renamed' && (int) $one('SELECT rack_location_id FROM racks WHERE rack_id=1') === 2 && str_contains($alert, 'does not belong to this'));
runPostHandler('rack.php', 1, ['name' => 'R1own', 'location' => 1] + $rk);
$ok('edit_rack: moving to the rack\'s own client\'s location works', (int) $one('SELECT rack_location_id FROM racks WHERE rack_id=1') === 1);
$ru = ['edit_rack_unit' => 1, 'unit_id' => 1, 'rack_id' => 1, 'name' => 'dev-renamed', 'unit_start' => 1, 'unit_end' => 2, 'asset' => 2];
runPostHandler('rack.php', 1, $ru);
$ok('edit_rack_unit: rename with the unchanged legacy cross-client asset saves', $one('SELECT unit_device FROM rack_units WHERE unit_id=1') === 'dev-renamed');
[$out, $alert] = runPostHandler('rack.php', 1, ['name' => 'dev-x', 'asset' => 3] + $ru);
$ok('edit_rack_unit: changing to another foreign asset is refused', $one('SELECT unit_device FROM rack_units WHERE unit_id=1') === 'dev-renamed' && (int) $one('SELECT unit_asset_id FROM rack_units WHERE unit_id=1') === 2 && str_contains($alert, 'does not belong to this'));
$ok('the same-client refusal no longer says "ticket"', !str_contains($f('includes/same_client.php'), "this ticket's client"));

// ---- mailbox edit: an invalid list/mode refuses the whole edit; a valid mode change is logged
$m->query("INSERT INTO mailboxes (mailbox_id, mailbox_name, mailbox_email, mailbox_type, mailbox_imap_host) VALUES (1,'MB1','mb@x.test','standard_imap','old.example.test')");
$mb = ['edit_mailbox' => 1, 'mailbox_id' => 1, 'mailbox_name' => 'MB1', 'mailbox_email' => 'mb@x.test', 'mailbox_type' => 'standard_imap', 'mailbox_imap_host' => 'new.example.test', 'mailbox_imap_port' => '993', 'mailbox_imap_encryption' => 'ssl', 'mailbox_imap_username' => 'u'];
runPostHandler('mailbox.php', 1, $mb + ['sender_auth_mode_mb' => 'off', 'sender_auth_authserv_ids_mb' => 'bad_id!'], [], 'admin');
$ok('edit_mailbox: an invalid trusted list refuses the whole edit (host and mode unchanged, no log row)', $one('SELECT mailbox_imap_host FROM mailboxes WHERE mailbox_id=1') === 'old.example.test'
    && $one("SELECT COUNT(*) FROM mail_intake_settings WHERE setting_key='sender_auth_mode_mb_1'") === '0' && $one("SELECT COUNT(*) FROM logs WHERE log_type='Mailbox'") === '0');
runPostHandler('mailbox.php', 1, $mb + ['sender_auth_mode_mb' => 'bogus'], [], 'admin');
$ok('edit_mailbox: an unknown mode refuses the whole edit', $one('SELECT mailbox_imap_host FROM mailboxes WHERE mailbox_id=1') === 'old.example.test');
[$out, $alert] = runPostHandler('mailbox.php', 1, $mb + ['sender_auth_mode_mb' => 'enforce', 'sender_auth_authserv_ids_mb' => 'mx.example'], [], 'admin');
$ok('edit_mailbox: a valid edit saves, no undefined-variable warning, and the log row names the mode', $one('SELECT mailbox_imap_host FROM mailboxes WHERE mailbox_id=1') === 'new.example.test'
    && !str_contains($out, 'Undefined variable') && str_contains((string) $one("SELECT log_description FROM logs WHERE log_type='Mailbox' ORDER BY log_id DESC LIMIT 1"), 'sender verification mode default -> enforce'));
$mbs = $f('admin/post/mailbox.php'); $add = substr($mbs, strpos($mbs, "isset(\$_POST['add_mailbox'])"), strpos($mbs, "isset(\$_POST['edit_mailbox'])") - strpos($mbs, "isset(\$_POST['add_mailbox'])"));
$ok('the validation block is in edit_mailbox, not add_mailbox', !str_contains($add, 'sender_auth_mode_mb'));

// ---- nightly alert: the unsealed-below-head alert key is not a fixed, pre-plantable one
$nt = $f('src/Platform/Nightly.php');
$ok('Nightly: unsealed_below_head alert has a random key part, an error_log copy, and clears every variant', str_contains($nt, "'audit_chain.unsealed_below_head.' . bin2hex(random_bytes(4))") && str_contains($nt, "error_log('AUDIT CHAIN: unsealed entries below the chain head") && str_contains($nt, 'unsealed\\\\_below\\\\_head%'));

echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
