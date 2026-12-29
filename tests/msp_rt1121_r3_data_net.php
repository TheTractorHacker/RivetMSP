<?php
// RT1121-R3 DATA lane: outbound URL guards (never-list with the switch off, NAT64/Teredo/SIIT, S3 virtual-host mirror of the SDK, OIDC issuer vetting and
// pinned fetch), RMM web_url shape check, checkImageUpload messages + .ico PNG, activity-log allow-list types, credential staging swap, repo hygiene, nginx.
// Offline: IP literals and unresolvable names only.
// Run: SCRATCH_TABLES="platform_settings settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r3_data_net.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
require_once $root . '/vendor/autoload.php';
require_once $root . '/includes/net_guards.php';
$P = fn (string $url, bool $allow, bool $https = false) => rivetOutboundUrlProblem($m, 's3', $url, null, $https, $allow);

// ---- never-list: with the switch OFF and ON
foreach (['http://168.63.129.16/', 'http://169.254.169.254/', 'http://100.100.100.200/', 'http://192.0.0.192/', 'http://[fd00:ec2::254]/', 'http://[fd20:ce::254]/'] as $u) {
    $ok("switch off: $u refused", $P($u, false) !== null);
    $ok("switch on: $u refused", $P($u, true) !== null);
}
foreach (['http://[64:ff9b:1::a9fe:a9fe]/', 'http://[::ffff:0:a9fe:a9fe]/', 'http://[2001:0:4136:e378:8000:63bf:5601:5601]/', 'http://[64:ff9b::a9fe:a9fe]/', 'http://[2002:a9fe:a9fe::1]/'] as $u) {
    $ok("switch on: $u (metadata embedded in an IPv6 form) refused", $P($u, true) !== null);
}
$ok('rivetOutboundIpNeverAllowed unwraps Teredo (obfuscated 169.254.169.254) and SIIT', rivetOutboundIpNeverAllowed('2001:0:4136:e378:8000:63bf:5601:5601') && rivetOutboundIpNeverAllowed('::ffff:0:a9fe:a9fe') && rivetOutboundIpNeverAllowed('64:ff9b:1::a9fe:a9fe'));   // judged by the embedded IPv4 (RT1121-R5: no longer listed outright)
foreach (['http://10.0.0.5:9000/', 'http://192.168.1.10/'] as $u) { $ok("switch on: LAN $u still works", $P($u, true) === null); }
foreach (['http://127.0.0.1:9000/', 'http://[::1]:9000/'] as $u) { $ok("switch on: loopback $u is refused", $P($u, true) !== null); }
$ok('switch off: a public address is fine', $P('http://8.8.8.8/', false) === null && $P('http://[2606:4700::1111]/', false) === null);
$ok('rivetOutboundFetchTarget refuses loopback/metadata, pins a public literal', rivetOutboundFetchTarget($m, 'oidc', 'https://127.0.0.1/') === null && rivetOutboundFetchTarget($m, 'oidc', 'https://169.254.169.254/x') === null
    && rivetOutboundFetchTarget($m, 'oidc', 'http://8.8.8.8/') === null && (rivetOutboundFetchTarget($m, 'oidc', 'https://8.8.8.8/x')['ips'] ?? []) === ['8.8.8.8']);

// ---- S3 virtual-host (mirrors the SDK: isVirtualHostableS3Bucket)
$vh = fn (string $ep, string $bucket) => rivetS3VirtualHostProblem($m, $ep, $bucket, false);
$ok('dotted bucket over http: the SDK virtual-hosts it, so the derived host is vetted (unresolvable = refused)', $vh('http://s3.invalid.example:9000', 'a-b.c-d') !== null);
$ok('dotted bucket over https: path-style, not applicable', $vh('https://s3.invalid.example', 'a-b.c-d') === null);
$ok('plain bucket over https is still vetted', $vh('https://s3.invalid.example', 'bkt') !== null);
$ok('an upper-case bucket is always path-style: not applicable (no false refusal)', $vh('https://s3.invalid.example', 'UPPER') === null && $vh('http://s3.invalid.example', 'UPPER') === null);
$ok('an IP-looking bucket and a too short one are path-style', $vh('http://s3.invalid.example', '1.2.3.4') === null && $vh('http://s3.invalid.example', 'ab') === null);

// ---- OIDC issuer: vetted at save, vetted + pinned at fetch
$idp = file_get_contents($root . '/admin/post/identity_provider.php');
$ok('identity_provider.php vets the issuer with rivetOutboundUrlProblem before the UPDATE', preg_match("/rivetOutboundUrlProblem\(\\\$mysqli, 'oidc', \\\$oidc_issuer.*?UPDATE settings SET config_oidc_enabled/s", $idp) === 1);
$ok('the identity provider form has the LAN switch', str_contains((string) file_get_contents($root . '/admin/identity_provider.php'), 'oap_oidc'));
require_once $root . '/includes/oidc_portal.php';
$GLOBALS['mysqli'] = $m;
foreach (['https://127.0.0.1/.well-known/openid-configuration', 'https://169.254.169.254/latest', 'https://[::1]/x', 'https://10.0.0.5/x'] as $u) {
    $msg = '';
    try { portalOidcHttp($u); } catch (\RuntimeException $e) { $msg = $e->getMessage(); }
    $ok("portalOidcHttp refuses $u before any connection", $msg === 'The identity provider address is not allowed.');
}
$ok('portalOidcHttp pins the vetted addresses (CURLOPT_RESOLVE)', str_contains((string) file_get_contents($root . '/includes/oidc_portal.php'), 'CURLOPT_RESOLVE'));

// ---- RMM web_url: shape only, api_url still vetted
$rmm = file_get_contents($root . '/admin/post/settings_rmm.php');
$ok('settings_rmm.php vets api_url only with rivetOutboundUrlProblem', substr_count($rmm, 'rivetOutboundUrlProblem(') === 1 && str_contains($rmm, "rivetOutboundUrlProblem(\$mysqli, 'rmm', \$raw_url"));
$ok('...web_url: a Level id is a slug, a dashboard link is an http(s) URL without userinfo', str_contains($rmm, "'/^[A-Za-z0-9._-]{1,100}$/'") && str_contains($rmm, "['http', 'https']") && str_contains($rmm, '!isset($wp[\'user\'])'));

// ---- checkImageUpload: png-as-ico accepted, refusals reported, the report survives the handler's own flash
$src = file_get_contents($root . '/functions.php');
$flash = [];
function flash_alert_probe($m, $t) { global $flash; $flash[] = [$t, $m]; }
foreach (['checkFileUpload', 'checkImageUpload', 'rivetUploadRefusedThisRequest', 'flash_alert'] as $fn) { preg_match('/\nfunction ' . $fn . '\(.*?\n\}\n/s', $src, $mm); eval($mm[0]); }
$d = sys_get_temp_dir() . '/rt1121r3_' . bin2hex(random_bytes(3)); mkdir($d);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
$mk = function (string $name, string $bytes) use ($d): array { $p = $d . '/' . bin2hex(random_bytes(4)); file_put_contents($p, $bytes); return ['name' => $name, 'tmp_name' => $p, 'size' => strlen($bytes)]; };
$_SESSION = [];
$ok('a PNG saved as favicon.ico is accepted', is_string(checkImageUpload($mk('favicon.ico', $png), ['ico'])) && !isset($_SESSION['alert_message']));
$ok('HTML named favicon.ico is still refused', checkImageUpload($mk('favicon.ico', '<html><script>alert(1)</script>'), ['ico']) === false);
$ok('...and the user is told why (warning flash)', ($_SESSION['alert_type'] ?? '') === 'warning' && str_starts_with((string) ($_SESSION['alert_message'] ?? ''), 'That file was not saved:'));
$_SESSION = [];
checkImageUpload($mk('x.png', $gif), ['png']);
$ok('a mislabelled photo (GIF named .png) is refused with the extension reason', str_contains((string) ($_SESSION['alert_message'] ?? ''), 'do not match'));
flash_alert('Avatar updated');
$ok('the handler\'s own success message does not hide the refusal', str_starts_with($_SESSION['alert_message'], 'That file was not saved:') && str_contains($_SESSION['alert_message'], 'Avatar updated') && $_SESSION['alert_type'] === 'warning');
$_SESSION = [];
flash_alert('Plain message');
$ok('an ordinary flash is unchanged', $_SESSION['alert_message'] === 'Plain message' && $_SESSION['alert_type'] === 'success');
$_SESSION = [];
checkImageUpload(['name' => '', 'tmp_name' => '', 'size' => 0], ['png']);
$ok('no file chosen: no warning', !isset($_SESSION['alert_message']));
$theme = file_get_contents($root . '/admin/post/settings_theme.php');
$ok('settings_theme.php does not follow a refused favicon with "Favicon Updated"', preg_match('/\$favicon_checked === false.*?redirect\(\);.*?Favicon Updated/s', $theme) === 1);

// ---- activity-log allow-list: types that were hidden from the roles that own them; Pax8 prices belong to sales
$lines = [];
function lookupUserPermission($mod) { return $GLOBALS['perm'][$mod] ?? 0; }
function mysqli_real_escape_string_probe() {}
$session_is_admin = false;
$mysqli = $m;
preg_match('/\nfunction clientActivityLogFilterSql\(.*?\n\}\n/s', $src, $mm); eval($mm[0]);
$perm = ['module_client' => 1, 'module_support' => 1, 'module_credential' => 0, 'module_sales' => 0, 'module_financial' => 0, 'module_kb' => 0];
$f = clientActivityLogFilterSql();
$ok('support role sees Comet and UniFi, not Pax8 prices or CRM', str_contains($f, "'Comet'") && str_contains($f, "'UniFi'") && !str_contains($f, "'Pax8'") && !str_contains($f, "'CRM Activity'"));
$perm = ['module_client' => 1, 'module_support' => 0, 'module_sales' => 1, 'module_financial' => 1];
$f = clientActivityLogFilterSql();
$ok('sales sees CRM Activity, CRM Campaign and Pax8; financial sees Stripe, Refund, Accounting', str_contains($f, "'CRM Activity'") && str_contains($f, "'CRM Campaign'") && str_contains($f, "'Pax8'") && str_contains($f, "'Stripe'") && str_contains($f, "'Refund'") && str_contains($f, "'Accounting'"));
$perm = ['module_client' => 1];
$ok('a client-only role sees no billing/support types', !str_contains(clientActivityLogFilterSql(), "'Pax8'") && !str_contains(clientActivityLogFilterSql(), "'Stripe'"));
$cl = file_get_contents($root . '/agent/post/client.php');
$ok('"Delete Refused" no longer carries invoice and payment counts to module_client roles', !str_contains($cl, "which has a financial record ({\$money['invoices']}"));
$cr = file_get_contents($root . '/agent/credentials.php');
$ok('credentials list hides the asset name and its pop-up without module_support', str_contains($cr, "\$asset_visible = lookupUserPermission('module_support') >= 1;") && str_contains($cr, 'if ($credential_asset_id && $asset_visible)'));

// ---- credential staging: one atomic RENAME for data tables and owner row
$cres = file_get_contents($root . '/admin/post/credential_restore.php');
$ok('credential restore swaps staging tables and owner row in ONE RENAME TABLE, owner row prepared before', str_contains($cres, "credential_restore_staging_meta_new") && substr_count($cres, "'RENAME TABLE '") === 1
    && strpos($cres, 'credential_restore_staging_meta_new') < strpos($cres, "'RENAME TABLE '") && !str_contains($cres, "DROP TABLE IF EXISTS `credential_restore_staging_meta`\");\n    mysqli_query"));

// ---- repo hygiene
$tracked = (string) shell_exec('git -C ' . escapeshellarg($root) . ' ls-files uploads/mail_requests 2>/dev/null');
$ok('only uploads/mail_requests/index.php is tracked (no test artifacts)', trim($tracked) === 'uploads/mail_requests/index.php' || trim($tracked) === '');
$gi = file_get_contents($root . '/.gitignore');
$ok('.gitignore ignores held mail but keeps the index stub', str_contains($gi, "uploads/mail_requests/*\n!uploads/mail_requests/index.php"));
$kb = file_get_contents($root . '/agent/post/kb_article.php');
$ok('KB import rollback removes the 403 stub before rmdir (both paths)', substr_count($kb, "@unlink(\$docx_upload_dir . '/index.php')") + substr_count($kb, "@unlink(\$pdf_upload_dir . '/index.php')") === 2);
$kbm = file_get_contents($root . '/agent/kb_media.php') . file_get_contents($root . '/agent/includes/kb_media_serve.php');
$ok('KB media comments describe the 128-bit names and legacy md5 names', str_contains($kbm, 'bin2hex(random_bytes(16))') && !str_contains($kbm, 'which names files md5(contents) . randomString(2)'));

// ---- nginx
$tpl = file_get_contents($root . '/deploy/templates/itflow-locations.conf'); $dock = file_get_contents($root . '/docker/nginx.conf');
$ok('uploads locations send the sandbox CSP (parity with uploads/.htaccess)', substr_count($tpl, "Content-Security-Policy \"default-src 'none'; sandbox\"") === 1 && substr_count($dock, "Content-Security-Policy \"default-src 'none'; sandbox\"") === 1);
$ok('docker openapi.yaml location no longer replaces the server-level headers', preg_match('/location = \/api\/v1\/openapi\.yaml \{\s*\}/', $dock) === 1);
$ok('the legacy-script deny regex matches PATH_INFO forms in both nginx files', substr_count($tpl . $dock, '\.php(/|$)') >= 2);

// ---- harness
$h = file_get_contents($root . '/tests/lib/with_scratch_db.sh');
$ok('with_scratch_db.sh: private socket exported, host socket refused, per-run ini + tmp, trap cleanup, TZ pinned', str_contains($h, 'export PHP_INI_SCAN_DIR') && str_contains($h, 'RIVETMSP_PRIVATE_SOCKET="$sock"') && str_contains($h, '/run/mysqld/mysqld.sock')
    && str_contains($h, 'mktemp -d /dev/shm/rt-ini.') && str_contains($h, 'trap cleanup EXIT') && str_contains($h, 'export TZ=UTC') && !str_contains($h, '/dev/shm/rt-ini/zz-rt.ini'));
$rs = file_get_contents($root . '/tests/lib/run_suite.sh');
$ok('run_suite.sh reads a Run command from the next comment line and always uses the private ini', str_contains($rs, 'getline') && str_contains($rs, 'PHP_INI_SCAN_DIR=') && str_contains($rs, 'refusing to run'));
$line = trim((string) shell_exec("awk '/^\\/\\/ Run: /{sub(/^\\/\\/ Run: /,\"\"); print; exit} /^\\/\\/.*Run:[[:space:]]*\$/{getline; sub(/^\\/\\/[[:space:]]*/,\"\"); print; exit}' " . escapeshellarg($root . '/tests/msp_ds2_16_33_migration.php')));
$ok('the awk finds the next-line Run command of msp_ds2_16_33_migration', str_contains($line, 'SCRATCH_TABLES="domains report_schedules settings"'));
$ok('tests that start children or the mysql CLI pass the private socket', str_contains((string) file_get_contents($root . '/tests/msp_ds2_172.php'), "'PHP_INI_SCAN_DIR' => (string) getenv('PHP_INI_SCAN_DIR')")
    && str_contains((string) file_get_contents($root . '/tests/msp_ds2_migration_141.php'), 'mariadb --no-defaults -S %s'));
// RT1121-R4: the marker check moved into the shared tests/lib/config_stub.php (RIVETMSP_TEST_CONFIG_STUB) that all three runners use
$g = file_get_contents($root . '/tests/lib/run_guest_post.php') . file_get_contents($root . '/tests/lib/config_stub.php');
$ok('run_guest_post.php refuses a real config.php (via the shared stub helper)', str_contains($g, 'rivetConfigStubAcquire') && str_contains($g, 'RIVETMSP_TEST_CONFIG_STUB') && str_contains($g, 'is a real config.php'));
$ok('scratch_app.php switches Redis off when none is wanted', str_contains((string) file_get_contents($root . '/tests/lib/scratch_app.php'), 'config_core_redis_enabled'));
foreach (glob($d . '/*') as $f) { @unlink($f); } @rmdir($d);
exit($fail ? 1 : 0);
