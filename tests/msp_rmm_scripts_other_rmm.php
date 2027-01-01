<?php
/*
 * Scripts on computers another RMM manages (RivetCore 1.0.0-rc.92, DB 2.6.155): a schedule that leaves them out says so and can include them, a new one
 * includes them, and a run started by a person reaches them. Real RivetCore on a SCRATCH database.
 * Run: bash tests/lib/with_scratch_db.sh php tests/msp_rmm_scripts_other_rmm.php
 */
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
mysqli_report(MYSQLI_REPORT_OFF);
$fails = 0;
$ok = function (bool $c, string $l) use (&$fails) { echo ($c ? 'PASS' : 'FAIL') . "  $l\n"; if (!$c) { $fails++; } };
$db = new mysqli('localhost', (string) getenv('RIVETMSP_TEST_DB_USER'), (string) getenv('RIVETMSP_TEST_DB_PASS'), (string) getenv('RIVETMSP_TEST_DB_NAME'));
$db->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($db): void { if (!$db->query($sql)) { throw new RuntimeException($db->error . ' in ' . $sql); } };
$one = fn (string $sql) => ($r = $db->query($sql)) ? ($r->fetch_row()[0] ?? null) : null;
$stateDir = sys_get_temp_dir() . '/orm_state_' . getmypid();
@mkdir($stateDir, 0700, true);
define('RMM_STATE_DIR', $stateDir);
$_SERVER['DOCUMENT_ROOT'] = $root; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_USER_AGENT'] = 'orm-test';
$GLOBALS['mysqli'] = $db; $mysqli = $db;
$GLOBALS['config_settings_enc_key'] = $config_settings_enc_key = bin2hex(random_bytes(16));
require_once "$root/vendor/autoload.php";
ob_start();
require_once "$root/functions.php";
ob_end_clean();
require_once "$root/includes/rmm_bootstrap.php";
require_once "$root/includes/rmm_automation.php";
require_once "$root/includes/rmm_scr_ui.php";

// the database step: a 2.6.154 database gets the column, and schedules that already exist stay as they were (left out)
$q('ALTER TABLE rmm_schedules DROP COLUMN include_other_rmm');
$q("DELETE FROM rivet_core_migrations WHERE migration_id LIKE '0084%'");
$q('DELETE FROM settings');
$q("INSERT INTO settings (company_id, config_current_database_version, config_core_rmm_enabled, config_module_enable_rmm) VALUES (1, '2.6.154', 1, 1)");
$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$root/tests/lib/run_db_update.php") . ' 2.6.155 2.6.154 2>&1');
$ok($one('SELECT config_current_database_version FROM settings') === '2.6.155' && $one("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rmm_schedules' AND COLUMN_NAME = 'include_other_rmm'") === '0', "DB 2.6.154 -> 2.6.155 adds the setting, off ($out)");

$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$q("INSERT INTO users SET user_id = 1, user_name = 'Ada', user_email = 'ada@scratch.test', user_password = 'x', user_type = 1, user_status = 1, user_role_id = 3");
$q("INSERT INTO clients SET client_id = 5, client_name = 'Alpha Co', client_created_at = NOW()");
foreach ([1 => 'own-pc', 2 => 'other-rmm-pc'] as $d => $h) {
    $q("INSERT INTO assets SET asset_id = $d, asset_name = '$h', asset_type = 'Desktop', asset_client_id = 5");
    $q("INSERT INTO endpoint_agent_devices SET asset_id = $d, device_id = $d, install_id = UUID(), hostname = '$h', client_id = 5, link_state = 'linked', os = 'windows', first_seen_at = NOW(), last_checkin_at = NOW()");
}
$q('UPDATE endpoint_agent_devices SET device_automation_disabled = 1 WHERE device_id = 2');
$on = rivetRmmModule($db)->admin()->enable(rivetRmmPrincipal(1, 'Ada'));   // makes the signing key
$ok($on->ok, 'the RMM module is switched on (' . $on->message . ')');
$q("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $db->real_escape_string(json_encode(['scripts' => true, 'jobs' => true])) . "' WHERE id = 1");
@unlink($stateDir . '/rmm_state.json');
$q("INSERT INTO rmm_groups SET name = 'Kiosks', created_by = 1, created_at = UTC_TIMESTAMP()");
$gid = (int) $db->insert_id;
$q("INSERT INTO rmm_group_devices (group_id, device_id, created_at) VALUES ($gid, 1, UTC_TIMESTAMP()), ($gid, 2, UTC_TIMESTAMP())");

// a fresh connection: the module keeps the settings it read per connection, and they were changed above
$db2 = new mysqli('localhost', (string) getenv('RIVETMSP_TEST_DB_USER'), (string) getenv('RIVETMSP_TEST_DB_PASS'), (string) getenv('RIVETMSP_TEST_DB_NAME'));
$db2->query("SET SESSION sql_mode=''");
$api = static fn (string $m, array $seg, ?array $body = null): array => rivetRmmAutoApi($db2, 1, 'Ada', $m, $seg, [], $body);
$s = $api('POST', ['scripts'], ['name' => 'Kiosk reset', 'language' => 'powershell', 'body' => 'Get-Date', 'params' => []]);
$sid = (int) ($s['data']['script']['script_id'] ?? 0);
$ok($sid > 0, 'a script is published (' . ($s['error'] ?? '') . ')');
$new = ['name' => 'Kiosk hourly', 'library_script_id' => $sid, 'target' => ['type' => 'group', 'id' => $gid], 'kind' => 'interval', 'interval_s' => 3600, 'enabled' => true];
$r = $api('POST', ['schedules'], $new + ['include_other_rmm' => false]);
$id = (int) ($r['data']['schedule']['schedule_id'] ?? 0);
$ok($id > 0, 'a schedule that leaves them out, like one made before this release (' . ($r['error'] ?? '') . ')');
$sch = $api('GET', ['schedules', $id])['data']['schedule'] ?? [];
$ok((int) ($sch['device_count'] ?? 0) === 1 && (int) ($sch['skipped_other_rmm'] ?? 0) === 1 && empty($sch['include_other_rmm']), 'it reaches one computer and skips one');
$note = rivetRmmScrOtherRmmNote($sch, 'tok', true, '/agent/rmm_schedules.php?schedule_id=' . $id);
$ok(str_contains($note, 'Skips 1 computer managed by another RMM') && str_contains($note, 'value="include_other_rmm"') && str_contains($note, 'Include them'), 'the page says so, with the button');
$ok(!str_contains(rivetRmmScrOtherRmmNote($sch, 'tok', false, '/x'), 'Include them'), 'no button without the right to edit');

$r = $api('POST', ['runs'], ['library_script_id' => $sid, 'target' => ['type' => 'group', 'id' => $gid], 'params' => (object) []]);
$ok($r['ok'] && (int) ($r['data']['device_count'] ?? 0) === 2 && str_contains(rivetRmmScrOtherRmmSentence((array) $r['data']), 'Includes 1 computer managed by another RMM'), 'a run started by a person reaches both and says so (' . ($r['error'] ?? '') . ')');

$r = $api('PATCH', ['schedules', $id], ['include_other_rmm' => true]);
$sch = $api('GET', ['schedules', $id])['data']['schedule'] ?? [];
$ok($r['ok'] && !empty($sch['include_other_rmm']) && (int) $sch['device_count'] === 2 && (int) $sch['skipped_other_rmm'] === 0, '"Include them" takes both in (' . ($r['error'] ?? '') . ')');
$ok(str_contains(rivetRmmScrOtherRmmNote($sch, 'tok', true, '/x'), 'Includes 1 computer managed by another RMM') && !str_contains(rivetRmmScrOtherRmmNote($sch, 'tok', true, '/x'), 'Include them'), 'and the page now says it is included');
$ok(rivetRmmScrOtherRmmTotal(['mysqli' => $db, 'uid' => 1]) === 1, 'the count shown where no target is chosen yet');
$ok((int) $one('SELECT device_automation_disabled FROM endpoint_agent_devices WHERE device_id = 2') === 1, 'the computer stays marked, so patching and software installs stay off');

// the pages and the handler send and offer the setting
$ui = (string) file_get_contents("$root/includes/rmm_scr_ui.php");
$post = (string) file_get_contents("$root/agent/post/rmm_automation_scr.php");
$ok(str_contains($ui, 'name="include_other_rmm"') && str_contains($post, "'include_other_rmm' => !empty(\$_POST['include_other_rmm'])") && str_contains($post, "case 'include_other_rmm':"), 'the form has the tick box, the save sends it, and the button has a handler');
exit($fails ? 1 : 0);
