<?php
// Rewrap and retire: the rewrap moves every value sealed under the key file, and a key is retired only when nothing is left on it.
// SCRATCH database, throwaway key ring.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_key_retire.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$config_settings_enc_key = bin2hex(random_bytes(16)); $config_crypto_v3_settings = true;
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../functions.php';
use RivetMSP\Core\Adapter\Security\SecurityEnvelope;
use RivetMSP\Crypto\{KeyAdmin, KeyStore, RewrapService, VaultV3};
$fail = 0;
$ok = function (bool $c, string $l) use (&$fail): void { echo ($c ? 'ok    ' : 'FAIL  ') . $l . "\n"; if (!$c) { $fail++; } };
$db = $mysqli;
$db->query("SET SESSION sql_mode=''");
$db->query('INSERT IGNORE INTO settings SET company_id = 1');
$one = function (string $sql, string ...$v) use ($db): void { $s = $db->prepare($sql); if ($v) { $s->bind_param(str_repeat('s', count($v)), ...$v); } $s->execute(); $s->close(); };
$stored = fn (string $sql): string => (string) ($db->query($sql)->fetch_row()[0] ?? '');
$first = (string) KeyStore::load()->ring->activeKid();

// The vault data key, prepared the way an install does it (it needs the canonical vault key).
$one('UPDATE settings SET config_vault_canonical_key = ? WHERE company_id = 1', encryptSetting('0123456789abcdef', \RivetMSP\Crypto\SettingsCrypto::VAULT_CANONICAL_KEY));
$prepared = VaultV3::prepare($db);
$ok($prepared['status'] === 'created', 'the vault data key is prepared the way an install does it (' . $prepared['message'] . ')');
VaultV3::forget();
$dek = VaultV3::instanceDek($db);
$one("INSERT INTO endpoint_agent_feed_state (state_key, state_value) VALUES ('gh_token', ?)", encryptSetting('build-value', 'agent_feed_token'));
$one("INSERT INTO endpoint_agent_feed_state (state_key, state_value) VALUES ('gh_token_test', ?)", '{"ok":true}');
// Two rows that differ only in the last key column: paging and replacing must treat them as two.
$one("INSERT INTO rmm_package_params SET package_id = 1, scope_type = 'global', scope_id = 0, name = 'a', value_enc = ?, set_at = NOW()", encryptSetting('param-a'));
$one("INSERT INTO rmm_package_params SET package_id = 1, scope_type = 'global', scope_id = 0, name = 'b', value_enc = ?, set_at = NOW()", encryptSetting('param-b'));
$ctx = \RivetCore\Security\SecurityIntegrationStore::context(0, 'wazuh');
$one("INSERT INTO security_integration (client_id, provider, enabled, settings_json, secrets_enc, created_at, updated_at) VALUES (0, 'wazuh', 1, '{}', ?, NOW(), NOW())", (new SecurityEnvelope())->seal('integration-value', $ctx));
$all = [
    'the vault data key' => 'SELECT config_vault_dek_wrap FROM settings WHERE company_id = 1',
    'the agent build token' => "SELECT state_value FROM endpoint_agent_feed_state WHERE state_key = 'gh_token'",
    'package parameter a' => "SELECT value_enc FROM rmm_package_params WHERE name = 'a'",
    'package parameter b' => "SELECT value_enc FROM rmm_package_params WHERE name = 'b'",
    'the integration secret' => "SELECT secrets_enc FROM security_integration WHERE client_id = 0 AND provider = 'wazuh'",
];
foreach ($all as $what => $sql) { $ok(str_starts_with($stored($sql), "v3:$first:"), "$what is sealed with the first key"); }

KeyAdmin::addKey(true);
$second = (string) KeyStore::load()->ring->activeKid();
$uses = fn (): int => (int) ((new RewrapService($db))->inventory()['totals']["v3:$first"] ?? 0);
$ok($uses() >= 5, 'all of them are counted as uses of the old key (' . $uses() . ')');
$refused = function (array $usage, bool $force) use ($first): string { try { KeyAdmin::retire($first, $usage, $force); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };
$ok(str_contains($refused([], false), 'vault'), 'retire is refused while the vault data key is on the key, whatever the caller counted');
$ok(str_contains($refused([], true), 'vault'), 'also with force');
if (!KeyStore::load()->ring->has($first)) { echo "the key is gone; stopping\n"; exit(1); }

(new RewrapService($db))->run(null, false, 1);   // one row per batch: the cursor of a multi-column key has to advance
KeyStore::reset();
foreach ($all as $what => $sql) { $ok(str_starts_with($stored($sql), "v3:$second:"), "the rewrap moved $what"); }
$ok($stored("SELECT state_value FROM endpoint_agent_feed_state WHERE state_key = 'gh_token_test'") === '{"ok":true}', 'the other feed state rows are left alone');
$ok($uses() === 0, 'nothing is left on the old key (' . $uses() . ')');
$ok($refused([], false) === '', 'then the old key is retired');
VaultV3::forget();
$ok($dek !== null && VaultV3::instanceDek($db) === $dek, 'the vault data key still opens, and is the same one');
$ok(decryptSetting($stored($all['the agent build token']), 'agent_feed_token') === 'build-value' && decryptSetting($stored($all['package parameter b'])) === 'param-b', 'the token and the parameters open');
$ok((new SecurityEnvelope())->open($stored($all['the integration secret']), $ctx) === 'integration-value', 'the integration secret opens');
exit($fail ? 1 : 0);
