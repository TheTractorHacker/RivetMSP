<?php
// Stored secrets that name a key the key file does not hold are counted and alerted; a key file that cannot be read is reported as that
// instead, and text that only looks sealed is encrypted like any other value. SCRATCH database, throwaway key ring.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_missing_key_notice.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$config_settings_enc_key = bin2hex(random_bytes(16)); $config_crypto_v3_settings = true;
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../functions.php';
require __DIR__ . '/../includes/security_crypto.php';
use RivetMSP\Crypto\{KeyStore, RewrapService};
use RivetMSP\Platform\Nightly;
$fail = 0;
$ok = function (bool $c, string $l) use (&$fail): void { echo ($c ? 'ok    ' : 'FAIL  ') . $l . "\n"; if (!$c) { $fail++; } };
$db = $mysqli;
$db->query("SET SESSION sql_mode=''");
$db->query('INSERT IGNORE INTO settings SET company_id = 1');
$alert = fn (string $key): bool => (bool) $db->query("SELECT 1 FROM recovery_alerts WHERE alert_key = '$key'")->fetch_row();
$set = function (string $v) use ($db): void { $s = $db->prepare('UPDATE settings SET config_smtp_password = ? WHERE company_id = 1'); $s->bind_param('s', $v); $s->execute(); };

$lost = 'v3:gone:' . base64_encode(str_repeat('x', 48));
$set($lost);
$ok((new RewrapService($db))->missingKeys() === ['gone' => 1], 'a value sealed with a key that is not in the file is counted');
Nightly::checkSealedKeys($db);
$ok($alert('crypto.key_missing'), 'the nightly check raises the alert');

$set(encryptSetting('fine'));
Nightly::checkSealedKeys($db);
$ok((new RewrapService($db))->missingKeys() === [] && !$alert('crypto.key_missing'), 'with nothing missing the alert is cleared');

$set('v3:abc');
$ok((new RewrapService($db))->missingKeys() === [], 'text that only begins like a sealed value names no key');
$typed = 'v3:nosuchkey:hello';
$wrapped = secWrapIfPlain($typed);
$ok($wrapped !== $typed && decryptSetting($wrapped) === $typed, 'typed text that looks sealed is encrypted like any other value');
$sealed = encryptSetting('already');
$ok(secWrapIfPlain($sealed) === $sealed, 'a value that is really sealed is left as it is');

// An unreadable key file is not a removed key.
$set($sealed);
$file = getenv('RIVETMSP_KEYFILE');
$keep = (string) file_get_contents($file);
file_put_contents($file, 'not json');
KeyStore::reset();
Nightly::checkSealedKeys($db);
$ok($alert('crypto.key_file') && !$alert('crypto.key_missing'), 'an unreadable key file is reported as that, not as a missing key');
file_put_contents($file, $keep);
KeyStore::reset();
Nightly::checkSealedKeys($db);
$ok(!$alert('crypto.key_file'), 'and cleared once the file is readable again');

echo $fail ? "$fail FAILED\n" : "ALL PASSED\n";
exit($fail ? 1 : 0);
