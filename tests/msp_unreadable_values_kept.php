<?php
// A stored secret that cannot be opened (its key is missing, or it is damaged) shows as an empty field: saving that form keeps the stored value.
// The REAL post handlers run in child processes against a scratch DB.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_unreadable_values_kept.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
const VAULT_MASTER = 'scratchMasterKey';
const VAULT_KEY = 'scratchSession16';
const VAULT_IV = 'scratchIv1234567';
$encKey = str_repeat('ab', 32);

if (($argv[1] ?? '') === 'child') {
    [$handler, $post] = json_decode((string) base64_decode($argv[2]), true);
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
    $mysqli->query("SET SESSION sql_mode=''");
    chdir("$root/" . dirname($handler, 2));
    $GLOBALS['config_settings_enc_key'] = $config_settings_enc_key = $encKey;
    $config_base_url = 'x.test'; $installation_id = 'scratch';
    require "$root/vendor/autoload.php";
    require "$root/functions.php";
    require "$root/includes/load_global_settings.php";
    define('FROM_POST_HANDLER', 1);
    $session_user_id = 1; $session_name = 'Tester'; $session_ip = '127.0.0.1'; $session_user_agent = 'test';
    $session_is_admin = true; $session_user_role = 3; $client_access_string = ''; $access_permission_query = '';
    $_SESSION = ['csrf_token' => 'tok', 'user_encryption_session_iv' => VAULT_IV,
        'user_encryption_session_ciphertext' => openssl_encrypt(VAULT_MASTER, 'aes-128-cbc', VAULT_KEY, 0, VAULT_IV)];
    $_COOKIE = ['user_encryption_session_key' => VAULT_KEY];
    $_POST = ['csrf_token' => 'tok'] + $post;
    $_SERVER['HTTP_REFERER'] = '/' . $handler;
    register_shutdown_function(function () { echo "\nFLASH " . json_encode($_SESSION['alert_message'] ?? ''); });
    require "$root/$handler";
    exit;
}

$fail = 0;
$ok = function (string $n, bool $c, string $said = '') use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; if (!$c) { $fail++; echo '     ' . substr($said, 0, 500) . "\n"; } };
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$db->query("SET SESSION sql_mode=''");
$run = function (string $handler, array $post): string {
    return (string) shell_exec(sprintf('%s %s child %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg(__FILE__), escapeshellarg(base64_encode(json_encode([$handler, $post])))));
};
$one = fn (string $q) => $db->query($q)->fetch_row()[0] ?? null;
$lost = 'v3:gone:' . base64_encode(str_repeat('x', 48));   // sealed with a key the key file does not hold
$db->query("INSERT INTO companies (company_id, company_name, company_currency) VALUES (1, 'Scratch', 'USD')");
$db->query("INSERT INTO settings (company_id) VALUES (1)");

// Login key: the "required" switch must survive too.
$db->query("UPDATE settings SET config_login_key_required = 1, config_login_key_secret = '$lost', config_comet_webhook_secret = '$lost' WHERE company_id = 1");
$security = ['edit_security_settings' => '1', 'config_login_message' => '', 'config_login_key_required' => '1', 'config_login_key_secret' => '', 'config_login_remember_me_expire' => '30', 'config_log_retention' => '0'];
$said = $run('admin/post/settings_security.php', $security);
$ok('login key secret: an empty field keeps the unreadable value and the switch', $one('SELECT config_login_key_secret FROM settings') === $lost && (int) $one('SELECT config_login_key_required FROM settings') === 1, $said);
$said = $run('admin/post/settings_security.php', ['config_login_key_secret' => 'MYSECRETMYSECRET1'] + $security);
$ok('login key secret: a typed value replaces it', !in_array($one('SELECT config_login_key_secret FROM settings'), [$lost, ''], true), $said);
$said = $run('admin/post/settings_security.php', $security);
$ok('login key secret: clearing a readable value still clears it', $one('SELECT config_login_key_secret FROM settings') === '', $said);

$comet = ['save_comet_settings' => '1', 'config_comet_webhook_secret' => ''];
$said = $run('admin/post/settings_comet.php', $comet);
$ok('Comet webhook secret: an empty field keeps the unreadable value', $one('SELECT config_comet_webhook_secret FROM settings') === $lost, $said);
$said = $run('admin/post/settings_comet.php', ['config_comet_webhook_secret' => 'new-secret'] + $comet);
$ok('Comet webhook secret: a typed value replaces it', !in_array($one('SELECT config_comet_webhook_secret FROM settings'), [$lost, ''], true), $said);

$db->query("INSERT INTO software SET software_id = 1, software_name = 'S', software_type = 'Other', software_license_type = 'Device', software_key = '$lost', software_client_id = 0, software_seats = 1");
$soft = ['edit_software' => '1', 'software_id' => '1', 'name' => 'S', 'version' => '', 'description' => '', 'type' => 'Other', 'license_type' => 'Device', 'notes' => '',
    'key' => '', 'seats' => '1', 'purchase_reference' => '', 'purchase' => '', 'expire' => '', 'vendor' => '0'];
$said = $run('agent/post/software.php', $soft);
$ok('licence key: an empty field keeps the unreadable value', $one('SELECT software_key FROM software') === $lost, $said);
$said = $run('agent/post/software.php', ['key' => 'AAAA-BBBB'] + $soft);
$ok('licence key: a typed value replaces it', !in_array($one('SELECT software_key FROM software'), [$lost, ''], true), $said);

// Credential: damaged username, password and OTP secret.
$bad = VAULT_IV . 'not-a-ciphertext';
$badOtp = 'enc:' . VAULT_IV . 'not-a-ciphertext';
$db->query("INSERT INTO clients (client_id, client_name) VALUES (1, 'C')");
$db->query("INSERT INTO credentials SET credential_id = 1, credential_name = 'R', credential_username = '$bad', credential_password = '$bad', credential_otp_secret = '$badOtp', credential_client_id = 1");
$cred = ['edit_credential' => '1', 'credential_id' => '1', 'name' => 'R2', 'description' => '', 'uri' => '', 'uri_2' => '', 'note' => '', 'username' => '', 'password' => '', 'otp_secret' => '', 'contact' => '0', 'asset' => '0', 'folder_id' => '0'];
$said = $run('agent/post/credential.php', $cred);
$row = $db->query('SELECT * FROM credentials')->fetch_assoc();
$ok('credential: the rest of the form saves', $row['credential_name'] === 'R2', $said);
$ok('credential: empty fields keep the unreadable username, password and OTP secret', $row['credential_username'] === $bad && $row['credential_password'] === $bad && $row['credential_otp_secret'] === $badOtp, $said);
$said = $run('agent/post/credential.php', ['password' => 'n3w-pass', 'username' => 'bob'] + $cred);
$row = $db->query('SELECT * FROM credentials')->fetch_assoc();
$ok('credential: typed values replace them, the OTP secret stays', $row['credential_username'] !== $bad && $row['credential_password'] !== $bad && $row['credential_otp_secret'] === $badOtp, $said);
$said = $run('agent/post/credential.php', ['username' => '', 'password' => ''] + $cred);
$row = $db->query('SELECT * FROM credentials')->fetch_assoc();
$ok('credential: clearing readable values still clears them', openssl_decrypt(substr($row['credential_password'], 16), 'aes-128-cbc', VAULT_MASTER, 0, substr($row['credential_password'], 0, 16)) === '', $said);

// RMM OAuth pair: one typed half must not throw the other, unreadable, half away.
$db->query("INSERT INTO rmm_integrations SET id = 1, name = 'N', type = 'action1', api_url = 'https://app.action1.com', api_key_enc = '$lost', enabled = 0");
$rmm = ['save_rmm_integration' => '1', 'integration_id' => '1', 'integration_name' => 'N', 'integration_type' => 'action1', 'integration_api_url' => 'https://app.action1.com', 'integration_web_url' => '', 'integration_api_key' => 'id-only', 'integration_client_secret' => ''];
$said = $run('admin/post/settings_rmm.php', $rmm);
$ok('RMM: one half of an unreadable pair is refused', $one('SELECT api_key_enc FROM rmm_integrations') === $lost, $said);
$said = $run('admin/post/settings_rmm.php', ['integration_client_secret' => 'both'] + $rmm);
$ok('RMM: both halves replace it', !in_array($one('SELECT api_key_enc FROM rmm_integrations'), [$lost, ''], true), $said);

echo $fail ? "$fail FAILED\n" : "ALL PASSED\n";
exit($fail ? 1 : 0);
