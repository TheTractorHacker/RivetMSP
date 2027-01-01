<?php
// api/v1/outtakes.php hands the guest sign token (a write capability) only to callers who may write support records. SCRATCH database only.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_outtake_sign_token.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };

$row = $m->query("SELECT module_id FROM modules WHERE module_name = 'module_support'")->fetch_row();
if (!$row) { $q("INSERT INTO modules SET module_name = 'module_support', module_description = ''"); $mod = (int) $m->insert_id; } else { $mod = (int) $row[0]; }
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Reader', role_is_admin = 0, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 4, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$q("REPLACE INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$q("REPLACE INTO user_role_permissions SET user_role_id = 3, module_id = $mod, user_role_permission_level = 1");
$mk = function (string $name, int $role) use (&$app, $q): int {
    $id = scratchMkUser($app, $name, strtolower($name) . '@scratch.test', 'Correct-Horse-9-Battery');
    $q("UPDATE users SET user_role_id = $role WHERE user_id = $id");
    return $id;
};
$admin = $mk('Ada', 4); $tech = $mk('Tess', 2); $reader = $mk('Rex', 3);
$q("INSERT INTO clients SET client_id = 1, client_name = 'Alpha', client_created_at = NOW()");
$q("INSERT INTO tickets SET ticket_id = 1, ticket_number = 1, ticket_subject = 's', ticket_details = '', ticket_status = 1, ticket_client_id = 1");
$sign = bin2hex(random_bytes(32));
$q("INSERT INTO ticket_outtake_forms SET outtake_id = 1, outtake_ticket_id = 1, outtake_sign_token = '$sign', outtake_created_by = $tech");

$tok = function (int $uid) use ($q): array { $raw = bin2hex(random_bytes(16)); $q("INSERT INTO api_tokens SET token_user_id = $uid, token_hash = '" . hash('sha256', $raw) . "'"); return ["Authorization: Bearer $raw"]; };
$key = function (string $perm) use ($q): array { $raw = bin2hex(random_bytes(24)); $q("INSERT INTO api_keys SET api_key_name = '$perm', api_key_secret = '" . hash('sha256', $raw) . "', api_key_decrypt_hash = '', api_key_expire = CURRENT_DATE + INTERVAL 30 DAY, api_key_client_id = 0, api_key_permission = '$perm'"); return ["X-Api-Key: $raw"]; };
$callers = ['admin' => [$tok($admin), $sign], 'tech' => [$tok($tech), $sign], 'reader' => [$tok($reader), null], 'write key' => [$key('write'), $sign], 'read key' => [$key('read'), null]];
foreach ($callers as $who => [$headers, $want]) {
    foreach (['outtakes/1' => false, 'tickets/1/outtakes' => true] as $path => $isList) {
        [$s, , $b] = scratchHttp($app, 'GET', "/api/v1/$path", null, 'api-' . md5($who), '127.0.0.1', $headers);
        $d = json_decode($b, true);
        $d = $isList ? ($d[0] ?? $d['data'][0] ?? null) : ($d['data'] ?? $d);
        $ok("$who GET $path: sign_token " . ($want === null ? 'withheld' : 'returned') . " (HTTP $s)", $s === 200 && is_array($d) && array_key_exists('sign_token', $d) && $d['sign_token'] === $want);
    }
}
exit($fail ? 1 : 0);
