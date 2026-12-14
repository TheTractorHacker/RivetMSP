<?php
// RT1121-R4 DATA lane: recovery-alert de-dupe stamped in UTC (no duplicate sends across sessions in different zones), S3 virtual-host rule identical to the
// SDK for dotted buckets, RMM web_url (unchanged stored value, Level field type), RMM assign_client guard, trip edit with an archived driver,
// JSON upload refusal does not linger, Apache docs.
// Offline. Run: SCRATCH_TABLES="recovery_alerts platform_settings settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r4_data_net.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
require_once $root . '/vendor/autoload.php';
require_once $root . '/includes/net_guards.php';
use RivetMSP\Recovery\RecoveryAlerts as RA;

// ---- recovery alert claim across session zones
foreach (['+00:00', '-06:00', '+05:30', '+14:00', '-12:00'] as $first) {
    foreach (['+00:00', '-06:00', '+14:00', '-12:00'] as $second) {
        $key = 'zone.test.' . md5($first . $second);
        $m->query("SET time_zone = '$first'"); $a = RA::claim($m, $key, 'first', 24);
        $m->query("SET time_zone = '$second'"); $b = RA::claim($m, $key, 'second', 24);
        $ok("claim from $first then $second: the first sends, the second is de-duplicated", $a === true && $b === false);
    }
}
$m->query("SET time_zone = '+00:00'");
$m->query("INSERT INTO recovery_alerts (alert_key, alert_last_sent_at) VALUES ('planted', '2099-01-01 00:00:00')");
$ok('a far-future planted send time still re-arms the alert', RA::claim($m, 'planted', 'x', 24) === true);
$m->query("INSERT INTO recovery_alerts (alert_key, alert_last_sent_at) VALUES ('old', UTC_TIMESTAMP() - INTERVAL 30 HOUR)");
$ok('a send older than the window re-arms (UTC compare)', RA::claim($m, 'old', 'x', 24) === true && RA::claim($m, 'old', 'x', 24) === false);
$m->query("SET time_zone = '-06:00'");
$stamp = $m->query("SELECT alert_last_sent_at FROM recovery_alerts WHERE alert_key = 'old'")->fetch_row()[0];
$utc = $m->query("SELECT UTC_TIMESTAMP()")->fetch_row()[0];
$ok('the stamp is the UTC time (within a minute), whatever the session zone', abs(strtotime($stamp . ' UTC') - strtotime($utc . ' UTC')) < 90);

// ---- S3 virtual-host: mirror of the SDK (every dot-separated label 3-63 chars over http)
$vh = fn (string $ep, string $bucket) => rivetS3VirtualHostProblem($m, $ep, $bucket, false);
foreach (['my.backups', 'co.backups', 'ab.cd.ef', 'a.b', 'x1.2.3.4', 'acme.it.backups', 'xn--a.b', 'my.bk'] as $b) {
    $ok("http endpoint, bucket '$b': the SDK addresses it path-style, so the guard has nothing to vet", $vh('http://s3.invalid.example:9000', $b) === null);
}
foreach (['abc.def', 'a-b.c-d', 'backups.prod', 'my-bucket'] as $b) {
    $ok("http endpoint, bucket '$b': virtual-hosted by the SDK, derived host vetted (unresolvable = refused)", $vh('http://s3.invalid.example:9000', $b) !== null);
}
$ok('https: a dotted bucket is path-style, a single label is vetted', $vh('https://s3.invalid.example', 'my.backups') === null && $vh('https://s3.invalid.example', 'backups') !== null);
// cross-check against the SDK itself for the set above
$lib = new \Aws\EndpointV2\Ruleset\RulesetStandardLibrary(['version' => '1.0', 'parameters' => [], 'rules' => []], []);
$mism = [];
foreach (['my.backups', 'co.backups', 'ab.cd.ef', 'a.b', 'x1.2.3.4', 'acme.it.backups', 'xn--a.b', 'abc.def', 'a-b.c-d', 'backups.prod', 'my-bucket', 'ab', '1.2.3.4', 'a..b', 'abc.-def', 'UPPER', 'abc.def.ghi'] as $b) {
    $sdk = $lib->isVirtualHostableS3Bucket($b, true);
    $guard = $vh('http://s3.invalid.example:9000', $b) !== null;
    if ($sdk !== $guard) { $mism[] = $b; }
}
$ok('the guard vets exactly the buckets the SDK virtual-hosts over http' . ($mism ? ' (mismatch: ' . implode(',', $mism) . ')' : ''), $mism === []);

// ---- RMM web_url: unchanged stored value accepted, Level field is text, assign_client guard
$sr = file_get_contents($root . '/admin/post/settings_rmm.php');
$ok('settings_rmm.php skips the shape check for an unchanged stored web_url', str_contains($sr, "\$web_raw !== rtrim((string) (\$rmm_prev['web_url'] ?? ''), '/')"));
$si = file_get_contents($root . '/admin/settings_integrations.php');
$ok("rmmUpdateModalLabels turns the web_url input into type=text for Level (a bare slug is not a URL)", str_contains($si, "getElementById('rmm_integration_web_url').type        = type === 'level' ? 'text' : 'url'"));
$ag = file_get_contents($root . '/agent/post/rmm_sync.php');
$ok('assign_client: only an asset synced from this integration', str_contains($ag, 'FROM asset_rmm_links WHERE asset_id = $asset_id AND integration_id = $integration_id'));
$ok('assign_client: refuses a move to another client while client-bound links exist', str_contains($ag, "'asset_credentials', 'asset_documents', 'asset_files', 'contact_assets', 'asset_vendors', 'software_assets', 'service_assets'") && str_contains($ag, 'asset_contact_id, asset_location_id, asset_vendor_id') && str_contains($ag, 'interface_network_id'));
// the guard's link list covers every table that references assets and belongs to a client
$db = file_get_contents($root . '/db.sql');
$ok('the link tables named in assign_client exist in the schema', count(array_filter(['asset_credentials', 'asset_documents', 'asset_files', 'contact_assets', 'asset_vendors', 'software_assets', 'service_assets', 'asset_rmm_links'], fn ($t) => str_contains($db, "CREATE TABLE `$t`"))) === 8);

// ---- trip edit with an archived driver
$tm = file_get_contents($root . '/agent/post/trip_model.php');
$ok('trip_model.php keeps the stored driver on an edit (archived driver), staff check otherwise', str_contains($tm, "isset(\$_POST['edit_trip'])") && str_contains($tm, "getFieldById('trips'") && str_contains($tm, "'trip_user_id'") && str_contains($tm, 'staffUserIdOrZero'));

// ---- upload refusal flash does not linger from a JSON endpoint
require_once $root . '/functions.php';
$tmpd = sys_get_temp_dir() . '/rt_r4_up_' . bin2hex(random_bytes(3)); mkdir($tmpd);
file_put_contents($tmpd . '/x.png', '{"a":1}');
$bad = ['name' => 'x.png', 'tmp_name' => $tmpd . '/x.png', 'size' => 7];
$_SESSION = [];
$r = checkImageUpload($bad, ['png'], false);
$ok('flash=false: refused, and no flash is left behind', $r === false && !isset($_SESSION['alert_message']));
flash_alert('Reply added to ticket TCK-123');
$ok('...so the next success message stays a success', ($_SESSION['alert_type'] ?? '') === 'success' && $_SESSION['alert_message'] === 'Reply added to ticket TCK-123');
$_SESSION = ['alert_type' => 'warning', 'alert_message' => 'That file was not saved: stale text from some earlier request'];
flash_alert('Saved');
$ok('a stale refusal text in the session is never merged (request-scoped flag, not session text)', $_SESSION['alert_message'] === 'Saved' && $_SESSION['alert_type'] === 'success');
$_SESSION = [];
$r = checkImageUpload($bad, ['png']);
$ok('flash=true (form post): refused, flashed', $r === false && str_starts_with((string) $_SESSION['alert_message'], 'That file was not saved:'));
flash_alert('Profile updated');
$ok('...and the handler message is appended as a warning (R3 behaviour kept)', $_SESSION['alert_type'] === 'warning' && str_contains($_SESSION['alert_message'], '(Profile updated)'));
$ta = file_get_contents($root . '/agent/ticket_attachment_upload.php');
$ok('ticket_attachment_upload.php (JSON) passes flash=false', str_contains($ta, "checkImageUpload(\$_FILES['file'], \$allowed, false)"));
@unlink($tmpd . '/x.png'); @rmdir($tmpd);

// ---- Apache documentation / .htaccess note
$ht = file_get_contents($root . '/.htaccess');
$ok('.htaccess explains the AllowOverride Options requirement next to the Options line', preg_match('/AllowOverride[^\n]*(\n[^\n]*)*?\nOptions -Indexes -MultiViews/', $ht) === 1);
$up = file_get_contents($root . '/docs/UPDATING.md');
$ok('docs/UPDATING.md documents AllowOverride (Options) for Apache', str_contains($up, '## Apache') && str_contains($up, 'AllowOverride All') && str_contains($up, 'Options not allowed here'));
exit($fail ? 1 : 0);
