<?php
/*
 * RMM execution security hardening (RivetCore 1.0.0-rc.80) in RivetMSP: the pin and the migration step, the six abilities, the audit service and floor, the legacy
 * script paths (Tactical script, Tactical command, automation run_script, saved scripts) behind Core's gate, suspension, the context selector, the labels and the pages.
 *
 * SCRATCH database only, fully loaded from db.sql (the same schema a new install gets):
 *   bash tests/lib/with_scratch_db.sh php tests/msp_exec_hardening_rc80.php
 * (the full db.sql load takes a few minutes on a busy server; a scratch DB created by hand works too: set RIVETMSP_TEST_DB=1 and RIVETMSP_TEST_DB_NAME/USER/PASS).
 */
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
mysqli_report(MYSQLI_REPORT_OFF);
$fails = 0; $passes = 0;
$ok = function (bool $c, string $l) use (&$fails, &$passes) { echo ($c ? 'PASS' : 'FAIL') . "  $l\n"; $c ? $passes++ : $fails++; };
register_shutdown_function(function () use (&$fails, &$passes) { echo "\n$passes passed, $fails failed\n"; if ($fails > 0) { exit(1); } });
$db = new mysqli('localhost', (string) getenv('RIVETMSP_TEST_DB_USER'), (string) getenv('RIVETMSP_TEST_DB_PASS'), (string) getenv('RIVETMSP_TEST_DB_NAME'));
if ($db->connect_errno) { fwrite(STDERR, "connect failed\n"); exit(2); }
$db->query("SET SESSION sql_mode=''");
date_default_timezone_set('UTC');
$q = fn (string $sql) => $db->query($sql);
$one = fn (string $sql) => ($r = $db->query($sql)) ? ($r->fetch_row()[0] ?? null) : null;
$rows = function (string $sql) use ($db): array { $o = []; $r = $db->query($sql); while ($r && ($x = $r->fetch_assoc())) { $o[] = $x; } return $o; };
$src = static fn (string $p): string => (string) file_get_contents("$root/$p");

$stateDir = sys_get_temp_dir() . '/x80_state_' . getmypid();
@mkdir($stateDir, 0700, true);
define('RMM_STATE_DIR', $stateDir);
$_SERVER['DOCUMENT_ROOT'] = $root; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_USER_AGENT'] = 'x80-test';
$GLOBALS['mysqli'] = $db; $mysqli = $db;
require_once "$root/vendor/autoload.php";
ob_start();
require_once "$root/functions.php";
ob_end_clean();
require_once "$root/includes/rmm_bootstrap.php";
require_once "$root/includes/rmm_exec_pages.php";

use RivetCore\Rmm\Authz\RmmAbility;
use RivetMSP\Core\Adapter\Endpoint\EndpointAccessPolicy;

// ---------------------------------------------------------------- 1. the pin, the migration step, db.sql
$composer = json_decode($src('composer.json'), true);
$ok(preg_match('/rc\.(\d+)/', (string) ($composer['require']['rivet/rivet-core'] ?? ''), $m) === 1 && (int) $m[1] >= 80, 'composer.json requires RivetCore rc.80 or newer');
$ok(class_exists(\RivetCore\Rmm\Exec\ExecutionContext::class) && class_exists(\RivetCore\Rmm\Suspension\ExecutionGate::class), 'the installed RivetCore has the execution contexts and the suspension');
require_once "$root/includes/database_version.php";
$ver = (string) \constant('LATEST_DATABASE_VERSION');
$ok(version_compare($ver, '2.6.144', '>='), "the database version is 2.6.144 or newer ($ver)");
$upd = $src('admin/database_updates.php');
$p = strpos($upd, "if (\$rivetit_db_version() == '2.6.143')");
$block = $p === false ? '' : substr($upd, $p, 2200);
$ok($p !== false && str_contains($block, 'CoreMigrations::all()') && str_contains($block, "'2.6.144'"), 'DB step 2.6.144 runs CoreMigrations::all() through MigrationRunner and records the version');
// a fresh db.sql has the rc.80 schema
$col = static fn (string $t, string $c): bool => (bool) $GLOBALS['one']("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND COLUMN_NAME = '$c'");
$ok($col('endpoint_agent_jobs', 'execution_context_requested') && $col('endpoint_agent_jobs', 'user_session') && $col('rmm_script_versions', 'execution_context') && $col('rmm_schedules', 'user_session') && $col('rmm_approvals', 'steps_json'), 'db.sql: the context columns exist');
$ok((bool) $one("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rmm_exec_suspensions'") && (int) $one('SELECT exec_approval_enforcement FROM rmm_exec_policy WHERE client_id = 0') === 0, 'db.sql: the suspension table and the policy row (switch off) exist');
// the snapshot of the schema before the step: take the policy and suspension tables and one added column away, then run the REAL updater step
$q('DROP TABLE rmm_exec_suspensions');
$q('ALTER TABLE rmm_approvals DROP COLUMN steps_json');
$q('ALTER TABLE endpoint_agent_jobs DROP COLUMN context_reason');
$q("DELETE FROM rivet_core_migrations WHERE migration_id LIKE '0056%' OR migration_id LIKE '0057%'");
$q('DELETE FROM settings');
$q("INSERT INTO settings SET company_id = 1, config_current_database_version = '2.6.143'");
$run = function (string $latest, string $current) use ($root): string {
    $p = proc_open([PHP_BINARY, "-d", "auto_prepend_file=$root/vendor/autoload.php", "$root/tests/lib/run_db_update.php", $latest, $current], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $o = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);

    return trim($o);
};
$ok(($r = $run($ver, '2.6.143')) === 'OK' || (print("   $r\n") && false), 'the updater step 2.6.143 -> 2.6.144 runs without error');
$ok((bool) $one("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rmm_exec_suspensions'") && $col('rmm_approvals', 'steps_json') && $col('endpoint_agent_jobs', 'context_reason'), 'the step restores the dropped table and columns');
$ok((bool) $one("SELECT 1 FROM rivet_core_migrations WHERE migration_id LIKE '0056%'") && (bool) $one("SELECT 1 FROM rivet_core_migrations WHERE migration_id LIKE '0057%'") && (string) $one('SELECT config_current_database_version FROM settings') === $ver, 'Core migrations 0056 and 0057 are recorded and the version is set');
$applied = (int) $one('SELECT COUNT(*) FROM rivet_core_migrations');
$ok((int) $one('SELECT exec_approval_enforcement FROM rmm_exec_policy WHERE client_id = 0') === 0, 'exec_approval_enforcement is off after the migration');
$sig = (string) $one("SELECT GROUP_CONCAT(CONCAT(TABLE_NAME, '.', COLUMN_NAME, ':', COLUMN_TYPE) ORDER BY TABLE_NAME, COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('endpoint_agent_jobs','rmm_approvals','rmm_script_versions','rmm_schedules','rmm_exec_policy','rmm_exec_suspensions')");
$ok(($r = $run($ver, '2.6.143')) === 'OK' && (int) $one('SELECT COUNT(*) FROM rivet_core_migrations') === $applied, 'running the step a second time applies nothing');
$ok($sig === (string) $one("SELECT GROUP_CONCAT(CONCAT(TABLE_NAME, '.', COLUMN_NAME, ':', COLUMN_TYPE) ORDER BY TABLE_NAME, COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('endpoint_agent_jobs','rmm_approvals','rmm_script_versions','rmm_schedules','rmm_exec_policy','rmm_exec_suspensions')"), 'and the schema is unchanged by the second run');
(new \RivetCore\Migration\MigrationRunner(new \RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($db), \RivetCore\Migration\CoreMigrations::all(), new \RivetCore\Support\SystemClock()))->run();
$ok((int) $one('SELECT COUNT(*) FROM rivet_core_migrations') === $applied, 'the Core catch-up pass applies nothing either');

// ---------------------------------------------------------------- 2. the six abilities in the access policy
$q("DELETE urp FROM user_role_permissions urp JOIN user_roles r ON r.role_id = urp.user_role_id WHERE r.role_name LIKE 'x80\\_%'");
$q("DELETE FROM users WHERE user_name LIKE 'x80\\_%'");
$q("DELETE FROM user_roles WHERE role_name LIKE 'x80\\_%'");
$modId = static function (string $n) use ($one, $q, $db): int {
    $id = (int) $one("SELECT module_id FROM modules WHERE module_name = '" . $db->real_escape_string($n) . "'");
    if ($id === 0) { $q("INSERT INTO modules SET module_name = '" . $db->real_escape_string($n) . "', module_description = 'x80 fixture'"); $id = (int) $db->insert_id; }

    return $id;
};
$mkUser = static function (string $name, array $levels, bool $admin = false) use ($q, $db, $modId): int {
    $q("INSERT INTO user_roles SET role_name = '$name', role_is_admin = " . ($admin ? 1 : 0));
    $role = (int) $db->insert_id;
    foreach ($levels as $mod => $lvl) { $q("INSERT INTO user_role_permissions SET user_role_id = $role, module_id = " . $modId($mod) . ", user_role_permission_level = $lvl"); }
    $q("INSERT INTO users SET user_name = '$name', user_email = '$name@example.test', user_password = 'x', user_role_id = $role, user_type = 1, user_status = 1");

    return (int) $db->insert_id;
};
$admin = $mkUser('x80_admin', [], true);
$tech2 = $mkUser('x80_tech2', ['module_client' => 1, 'module_rmm' => 1, 'module_rmm_scripts' => 2]);
$tech3 = $mkUser('x80_tech3', ['module_client' => 1, 'module_rmm' => 1, 'module_rmm_scripts' => 3]);
$viewer = $mkUser('x80_viewer', ['module_client' => 1, 'module_rmm' => 1]);
$policy = new EndpointAccessPolicy(new \RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($db));
$can = static fn (int $u, string $a): bool => $policy->can($u, $a);
$six = [RmmAbility::SCRIPT_RUN_SYSTEM, RmmAbility::SCRIPT_RUN_RESTRICTED, RmmAbility::SCRIPT_RUN_CURRENT_USER, RmmAbility::SCRIPT_APPROVE_FINAL, RmmAbility::EXEC_SUSPEND, RmmAbility::AUDIT_READ];
$ok(array_reduce($six, static fn (bool $c, string $a): bool => $c && $can($admin, $a), true), 'an administrator holds all six new abilities');
$ok($can($tech2, RmmAbility::SCRIPT_RUN_SYSTEM) && $can($tech2, RmmAbility::SCRIPT_RUN_RESTRICTED) && !$can($tech2, RmmAbility::SCRIPT_RUN_CURRENT_USER), 'a level 2 script technician: System and Restricted, not Current User');
$ok($can($tech3, RmmAbility::SCRIPT_RUN_SYSTEM) && $can($tech3, RmmAbility::SCRIPT_RUN_RESTRICTED) && $can($tech3, RmmAbility::SCRIPT_RUN_CURRENT_USER), 'a level 3 script technician: all three run contexts');
$ok(!$can($tech3, RmmAbility::SCRIPT_APPROVE_FINAL) && !$can($tech3, RmmAbility::EXEC_SUSPEND) && !$can($tech3, RmmAbility::AUDIT_READ), 'a technician holds neither final approval, suspension nor the audit');
$ok(!$can($viewer, RmmAbility::SCRIPT_RUN_SYSTEM) && !$can($viewer, RmmAbility::SCRIPT_RUN_RESTRICTED) && !$can($viewer, RmmAbility::SCRIPT_RUN_CURRENT_USER), 'a view-only role runs nothing');
$ok(!$can(0, RmmAbility::AUDIT_READ) && !$can(99999, RmmAbility::EXEC_SUSPEND), 'no user, an unknown user: denied');
$ok($can($tech2, RmmAbility::JOB_RUN_SAVED) && !$can($tech2, RmmAbility::JOB_RUN_SCRIPT) && $can($tech3, RmmAbility::JOB_RUN_SCRIPT), 'the legacy run abilities still map as before');
$q("UPDATE users SET user_status = 0 WHERE user_id = $tech3");
$ok(!$can($tech3, RmmAbility::SCRIPT_RUN_RESTRICTED), 'a disabled account holds none of them');
$q("UPDATE users SET user_status = 1 WHERE user_id = $tech3");

// ---------------------------------------------------------------- 3. the module on, a device that announces the contexts
foreach (['endpoint_agent_jobs', 'endpoint_agent_devices', 'rmm_device_state', 'rmm_exec_suspensions', 'assets', 'clients'] as $t) { $q("DELETE FROM $t"); }
$q("UPDATE settings SET config_core_rmm_enabled = 1 WHERE company_id = 1");
$q("UPDATE endpoint_agent_settings SET enabled = 1, features_json = '{\"scripts\":true}' WHERE id = 1");
rivetRmmModule($db)->settings()->refresh();
rivetRmmSyncState($db);
$q("INSERT INTO clients SET client_id = 9801, client_name = 'Client X', client_created_at = NOW()");
$q("INSERT INTO assets SET asset_id = 9810, asset_type = 'Laptop', asset_name = 'X-1', asset_client_id = 9801, asset_created_at = NOW()");
$cols = array_column($rows("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'endpoint_agent_devices' AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL AND EXTRA NOT LIKE '%auto_increment%'"), 'COLUMN_NAME');
$set = ['client_id' => 9801, 'asset_id' => 9810, 'hostname' => "'x-1'"];
foreach ($cols as $c) { if (!isset($set[$c])) { $set[$c] = "''"; } }
$q('INSERT INTO endpoint_agent_devices SET ' . implode(', ', array_map(fn ($k, $v) => "`$k` = $v", array_keys($set), $set)));
$dev = (int) $one('SELECT device_id FROM endpoint_agent_devices WHERE asset_id = 9810');
$ok($dev > 0 && rivetRmmEnabled($db) && rivetRmmFeatureOn('scripts', $db), 'the scratch module is on with a linked device');
$rmm = rivetRmmModule($db);
$ok(rivetRmmModule($db) === $rmm && $rmm->execAuditRetentionDays() >= 30, 'the module builds with the audit service option; the execution trail floor is at least 30 days');

// ---------------------------------------------------------------- 4. the context selector and what is offered
$ok(rivetRmmExecOffered($db, $admin, $dev) === ['system'], 'a device that announces nothing is offered System only');
$q("INSERT INTO rmm_device_state SET device_id = $dev, platform = 'linux', capabilities_json = '[\"exec:restricted\"]'");
$ok(rivetRmmExecOffered($db, $admin, $dev) === ['system', 'restricted'], 'exec:restricted announced: Restricted is offered, Current User is not');
$ok(rivetRmmExecOffered($db, $viewer, $dev) === ['system'], 'a role without the ability is not offered the context');
$q("UPDATE rmm_device_state SET capabilities_json = '[\"exec:restricted\",\"exec:current_user\"]' WHERE device_id = $dev");
$ok(rivetRmmExecOffered($db, $admin, $dev) === ['system', 'restricted', 'current_user'], 'both announced: all three are offered');
$ok(rivetRmmExecOffered($db, $tech2, $dev) === ['system', 'restricted'], 'a level 2 technician is not offered Current User');
$h = rivetRmmExecContextField('t', ['system'], 'system');
$ok(!str_contains($h, '<select') && str_contains($h, 'type="hidden"') && str_contains($h, 'value="system"'), 'only System offered: no selector, a hidden System field');
$h = rivetRmmExecContextField('t', ['system', 'restricted'], 'system');
$ok(str_contains($h, '<select') && str_contains($h, 'value="restricted"') && !str_contains($h, 'value="current_user"') && !str_contains($h, 'name="user_session"'), 'Restricted offered: a selector without Current User and without a session field');
$h = rivetRmmExecContextField('t', ['system', 'restricted', 'current_user'], 'current_user', 'alice', 'execution_context', 'Run as', 'col-md-6', 'The version\'s default');
$ok(str_contains($h, 'value="current_user" selected') && str_contains($h, 'name="user_session"') && str_contains($h, 'value="alice"') && !str_contains($h, '_sess_wrap" hidden'), 'Current User picked: the session field is shown and filled, with a default option');
$h = rivetRmmExecContextField('t', ['system', 'restricted', 'current_user'], 'system');
$ok(str_contains($h, '_sess_wrap" hidden') && !str_contains($h, '<script'), 'the session field starts hidden and no inline script is used (CSP)');
$ok(rivetRmmExecContextField('t', ['system'], '', '', 'execution_context', 'Run as', 'col-md-6', 'default') === '', 'a default-capable form with only System offered shows nothing and posts nothing');
$_POST = ['execution_context' => 'current_user', 'user_session' => '  bob '];
$ok(rivetRmmExecReadPost() === ['execution_context' => 'current_user', 'user_session' => 'bob'], 'a posted Current User context carries its session');
$_POST = ['execution_context' => 'restricted', 'user_session' => 'x'];
$ok(rivetRmmExecReadPost() === ['execution_context' => 'restricted', 'user_session' => null], 'a session is dropped for any other context');
$_POST = ['execution_context' => ''];
$ok(rivetRmmExecReadPost() === [], 'an empty context leaves the body alone (the version\'s default applies)');
$_POST = ['execution_context' => 'root'];
$ok(rivetRmmExecReadPost() === [], 'an unknown context is never passed on');
$_POST = [];
// the selector is wired into the forms
$scr = $src('includes/rmm_scr_ui.php');
$ok(substr_count($scr, 'rivetRmmExecContextField(') >= 5, 'the script editor, run panel, schedule form, device run pane and library pane carry the selector');
$ok(str_contains($src('includes/rmm_ui_render.php'), "rivetRmmExecContextField('rmm-run'") && str_contains($src('js/rmm_panel.js'), "data.execution_context = ctxEl.value"), 'the device run dialog carries the selector and posts it');
$ok(str_contains($src('agent/post/rmm_automation_scr.php'), 'rivetRmmExecReadPost()') && str_contains($src('agent/post/rmm_agent.php'), 'rivetRmmExecReadPost()'), 'the run and schedule posts pass the context to Core');
$ok(str_contains($src('js/app.js'), 'data-rmm-exec-select'), 'js/app.js shows the session field only for Current User');

// ---------------------------------------------------------------- 5. labels
$ok(str_contains(rivetRmmExecReasonLabel('context_mismatch'), 'not trusted') && rivetRmmExecReasonLabel('execution_suspended') !== 'execution_suspended' && rivetRmmExecReasonLabel('session_ended') !== 'session_ended', 'context_mismatch, execution_suspended and session_ended have labels');
foreach (['context_unavailable', 'context_unsupported', 'session_unavailable', 'identity_failed', 'policy'] as $r) { $ok(rivetRmmExecReasonLabel($r) !== $r, "the refusal reason $r has a label"); }
$ok(str_contains(rivetRmmExecStatePill('refused'), 'Refused') && str_contains(rivetRmmExecStatePill('failed', 'context_mismatch'), 'Context mismatch') && rivetRmmExecStatePill('succeeded') === '', 'the pill labels refused and context_mismatch');
$ok(str_contains(rivetRmmScrJobPill('refused'), 'Refused'), 'the script pages label the state refused');
$ok(str_contains($src('includes/rmm_ui_render.php'), "'refused' => ['crit', 'Refused']") && str_contains($src('includes/rmm_ui_render.php'), 'rivetRmmExecJobContext($j)'), 'the device Jobs card labels a refused job and shows its context');
$j = rivetRmmExecJobContext(['execution_context' => 'restricted', 'execution_context_actual' => 'system', 'context_reason' => 'context_mismatch', 'user_session' => null]);
$ok(str_contains($j, 'Restricted') && str_contains($j, 'ran as System') && str_contains($j, 'not trusted'), 'a job page shows requested, actual and the reason');
$ok(rivetRmmExecJobContext(['execution_context' => 'system']) === '', 'a plain System job shows nothing extra');
$ch = rivetRmmExecApprovalChain(['execution_context' => 'system', 'chain' => 'second_final', 'stage' => 1, 'next_stage' => 'final', 'steps' => [['stage' => 'second', 'by' => $tech2, 'at' => null, 'decision' => 'approve']]], [$tech2 => 'Tech Two']);
$ok(str_contains($ch, 'Final approval') && str_contains($ch, 'Tech Two') && str_contains($ch, 'rmm.script.approve_final'), 'the approval view shows the context, the chain, the waiting stage and who approved which');

// ---------------------------------------------------------------- 6. suspension and the legacy script paths
$api = static fn (int $u, string $m, array $seg, array $query = [], ?array $body = null): array => rivetRmmAutoApi($db, $u, 'T', $m, $seg, $query, $body);
$legacy = static fn (int $u = 0): ?string => rivetRmmExecLegacyGate($db, $u, 9810, 9801, 0, 'x80 run', 'tactical_legacy');
$ok($legacy($tech2) === null, 'switch off, nothing suspended: a legacy System run is decided as before');
$r = $api($tech3, 'POST', ['suspensions'], [], ['scope_type' => 'client', 'scope_id' => 9801, 'reason' => 'x80']);
$ok(!$r['ok'] && $r['status'] === 403, 'a technician without rmm.exec.suspend cannot suspend');
$r = $api($admin, 'POST', ['suspensions'], [], ['scope_type' => 'client', 'scope_id' => 9801, 'reason' => '']);
$ok(!$r['ok'], 'a suspension needs a reason');
$r = $api($admin, 'POST', ['suspensions'], [], ['scope_type' => 'client', 'scope_id' => 9801, 'reason' => 'x80 incident']);
$sid = (int) ($r['data']['suspension']['suspension_id'] ?? 0);
$ok($r['ok'] && $sid > 0, 'an administrator suspends a client');
$ok(str_contains((string) $legacy($tech2), 'suspended') && str_contains((string) rivetRmmExecLegacyGate($db, 0, 9810, 9801, 0, 'automation', 'automation'), 'suspended'), 'a suspension stops the legacy Tactical path and the automation path');
$ok((int) $one("SELECT COUNT(*) FROM audit_events WHERE event_type = 'rmm.exec.run_refused' AND metadata_json LIKE '%tactical_legacy%'") >= 1, 'the refusal is in the execution audit trail');
// Round 8: a suspension scoped to the DEVICE (and to a group holding it) also stops the legacy path; a failure inside the gate refuses instead of letting the run through
$r = $api($admin, 'POST', ['suspensions'], [], ['scope_type' => 'device', 'scope_id' => $dev, 'reason' => 'x80 device']);
$dsid = (int) ($r['data']['suspension']['suspension_id'] ?? 0);
$api($admin, 'POST', ['suspensions', $sid, 'resume'], [], ['reason' => 'client lifted']);
$ok($dsid > 0 && str_contains((string) $legacy($tech2), 'suspended'), 'a DEVICE-scoped suspension stops the legacy path even with the client suspension lifted');
$api($admin, 'POST', ['suspensions', $dsid, 'resume'], [], ['reason' => 'device lifted']);
$ok($legacy($tech2) === null, 'with both lifted the legacy path runs again');
$r = $api($admin, 'POST', ['suspensions'], [], ['scope_type' => 'client', 'scope_id' => 9801, 'reason' => 'x80 incident']);
$sid = (int) ($r['data']['suspension']['suspension_id'] ?? 0);
// Round 8: a stale device row (client_id 0) must not hide a client-scoped suspension on the asset's own client
$q("UPDATE endpoint_agent_devices SET client_id = 0, location_id = 0 WHERE device_id = $dev");
$ok(str_contains((string) $legacy($tech2), 'suspended'), 'a client suspension still stops the legacy path when the device row carries a stale client (client 0)');
$q("UPDATE endpoint_agent_devices SET client_id = 9801 WHERE device_id = $dev");
$GLOBALS['session_user_id'] = $admin;
$b = rivetRmmExecDeviceBanner($dev);
$ok(str_contains($b, 'suspended') && str_contains($b, 'x80 incident'), 'a device page shows the suspension banner with the reason');
$r = $api($admin, 'GET', ['suspensions']);
$ok($r['ok'] && count((array) $r['data']['data']) === 1, 'the suspension is listed');
$r = $api($tech3, 'POST', ['suspensions', $sid, 'resume'], [], ['reason' => 'x']);
$ok(!$r['ok'] && $r['status'] === 403, 'a technician cannot resume');
$r = $api($admin, 'POST', ['suspensions', $sid, 'resume'], [], ['reason' => 'all clear']);
$ok($r['ok'], 'an administrator resumes it, with a reason');
$ok($legacy($tech2) === null, 'after the resume the legacy path runs again');
$r = $api($tech3, 'PUT', ['exec_policy'], [], ['client_id' => 0, 'exec_approval_enforcement' => true]);
$ok(!$r['ok'], 'a technician cannot turn the switch on');
$r = $api($admin, 'PUT', ['exec_policy'], [], ['client_id' => 0, 'exec_approval_enforcement' => true]);
$ok($r['ok'], 'an administrator turns exec_approval_enforcement on');
$ok(str_contains((string) $legacy($tech2), 'approval chain') && str_contains((string) rivetRmmExecLegacyGate($db, 0, 9810, 9801, 0, 'automation', 'automation'), 'approval chain'), 'switch on: the legacy Tactical and automation paths are refused');
$ok((int) $one("SELECT COUNT(*) FROM audit_events WHERE event_type = 'rmm.exec.policy_changed'") >= 1, 'the policy change is audited');
$r = $api($admin, 'PUT', ['exec_policy'], [], ['client_id' => 0, 'exec_approval_enforcement' => false]);
$ok($r['ok'] && $legacy($tech2) === null, 'switched off again: the legacy path is as before');
// the call sites: the gate comes before the vendor call, and the saved-script text is read by Core only
foreach (['agent/post/rmm_script_run.php' => 'runScript(', 'includes/automation_functions.php' => 'runScript(', 'agent/post/rmm_action.php' => 'runCommand('] as $file => $call) {
    $t = $src($file);
    $g = strpos($t, 'rivetRmmExecLegacyGate(');
    $c = strpos($t, '->' . $call);
    $ok($g !== false && $c !== false && $g < $c, "$file: the execution gate comes before the vendor call");
}
$callers = [];
$it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $path = (string) $f;
    if (!str_ends_with($path, '.php') || preg_match('~/(vendor|tests|backups|uploads|node_modules|\.git)/~', $path)) { continue; }
    if (str_contains((string) file_get_contents($path), 'savedPowerShellScript(') && !str_ends_with($path, 'EndpointBridge.php')) { $callers[] = $path; }
}
$ok($callers === [], 'nothing in the edition calls savedPowerShellScript() (only Core reads it, inside submitJob)');

// ---------------------------------------------------------------- 7. the pages
$GLOBALS['session_user_id'] = $admin;
$ctx = ['uid' => $admin, 'name' => 'Admin', 'csrf' => 'tok', 'perm' => rivetRmmAutoPerm($db, $admin), 'mysqli' => $db];
$page = rivetRmmExecControlPage(rivetRmmExecControlView($ctx), $ctx);
$ok(str_contains($page, 'Execution control') && str_contains($page, 'exec_approval_enforcement') && str_contains($page, 'cannot follow the chain') && str_contains($page, 'name="reason"'), 'the control page shows the switch, its warning and the suspend form with a reason');
$ctx3 = ['uid' => $viewer, 'name' => 'V', 'csrf' => 'tok', 'perm' => rivetRmmAutoPerm($db, $viewer), 'mysqli' => $db];
$page3 = rivetRmmExecControlPage(rivetRmmExecControlView($ctx3), $ctx3);
$ok(!str_contains($page3, 'value="suspend"') && !str_contains($page3, 'exec_approval_enforcement') && str_contains($page3, 'cannot suspend'), 'a viewer sees the list but neither suspend controls nor the policy switch');
$audit = rivetRmmExecAuditPage(rivetRmmExecAuditView($ctx, []), $ctx);
$ok(str_contains($audit, 'Execution audit') && str_contains($audit, 'Execution suspended') && str_contains($audit, 'Execution resumed') && str_contains($audit, 'Run refused'), 'the audit page lists the suspension, the resume and the refusals');
$ok(!str_contains($audit, '<form method="post"'), 'the audit page has no write form');
$av = rivetRmmExecAuditView($ctx, ['event' => 'suspended']);
$ok($av['error'] === '' && $av['total'] >= 1 && count(array_filter($av['rows'], fn ($r) => $r['event'] !== 'suspended')) === 0, 'the audit filters by event');
$ok(rivetRmmExecAuditView(['uid' => $viewer, 'name' => 'V', 'csrf' => 't', 'perm' => rivetRmmAutoPerm($db, $viewer), 'mysqli' => $db], [])['error'] !== '', 'a role without rmm.audit.read gets a refusal from Core');
$nav = rivetRmmAutoNav($admin);
$hrefs = array_column($nav, 'href');
$ok(in_array('/agent/rmm_exec_control.php', $hrefs, true) && in_array('/agent/rmm_exec_audit.php', $hrefs, true), 'the Endpoints menu lists both pages for an administrator');
$ok(!in_array('/agent/rmm_exec_audit.php', array_column(rivetRmmAutoNav($viewer), 'href'), true), 'and hides the audit from a role without the ability');
$ok(str_contains($src('agent/includes/side_nav.php'), 'rmm_exec_control.php') && str_contains($src('agent/rmm_exec_audit.php'), 'AUDIT_READ'), 'the side navigation knows the pages; the audit page asks for rmm.audit.read');

// ---------------------------------------------------------------- 8. the audit service and the retention floor
$svc = \RivetMSP\Core\CoreBridge::execAuditService($db);
$ok($svc instanceof \RivetCore\Audit\AuditService, 'the edition builds RivetCore\'s AuditService for the module');
$ok(str_contains($src('includes/rmm_bootstrap.php'), "\$options['audit_service']"), 'the module is built with the audit_service option');
$cron = $src('cron/cron.php');
$ok(str_contains($cron, 'withAuditFloor(rivetRmmModule($mysqli)->execAuditRetentionDays())') && strpos($cron, 'withAuditFloor') < strpos($cron, '$retention_service->prune('), 'the audit-pruning cron applies withAuditFloor() before pruning');
// the D modifier on edition matches of Core pattern constants
$ok(!preg_match('/preg_match\(\s*\\\\?(?:RivetCore\\\\Rmm\\\\)?RmmProtocol::[A-Z_]+_RE\s*,/', $src('includes/rmm_pol_ui.php') . $src('includes/rmm_linux_store.php')), 'edition matches of RmmProtocol *_RE constants carry the D modifier');
@array_map('unlink', glob("$stateDir/*") ?: []); @rmdir($stateDir);
