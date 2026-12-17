<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Security module (rc.86) edition adapters on a SCRATCH database: EndpointAccessPolicy maps the six security/config abilities, SecurityRoles gives the approval role,
// SecurityEnvelope seals/opens under the settings key ring, and the nav manifest context carries the switches and abilities. Deletes users/roles/modules in that database.
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "Refusing: needs RIVETMSP_TEST_DB=1 and a DB name containing 'scratch'\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
require dirname(__DIR__) . '/vendor/autoload.php';
$q = fn ($s) => $m->query($s) or die($m->error . "\n" . $s);
$q("SET SESSION sql_mode=''"); foreach (['users', 'modules', 'user_role_permissions', 'user_roles'] as $t) { $q("DELETE FROM $t"); }
$q("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (91,'Adm',1),(92,'View',0),(93,'Tech',0),(94,'Lead',0),(95,'None',0)");
$q("INSERT INTO modules (module_id, module_name) VALUES (901,'module_rmm'),(903,'module_rmm_scripts')");
// 92: rmm 1, scripts 0 | 93: rmm 2, scripts 2 | 94: rmm 2, scripts 3 | 95: no rmm
$q("INSERT INTO user_role_permissions (user_role_id, module_id, user_role_permission_level) VALUES (92,901,1),(92,903,0),(93,901,2),(93,903,2),(94,901,2),(94,903,3)");
foreach ([[1,91],[2,92],[3,93],[4,94],[5,95]] as [$id, $r]) { $q("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status,user_token,user_auth_method,user_created_at) VALUES ($id,'u$id','u$id@x.test','x',$r,1,1,'','local','2020-01-01')"); }
$q("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status,user_token,user_auth_method,user_created_at) VALUES (6,'portal','p@x.test','x',91,2,1,'','local','2020-01-01')");
$q("INSERT IGNORE INTO settings (company_id) VALUES (1)");
$q("UPDATE settings SET config_rmm_approve_scripts_lvl3 = 0 WHERE company_id = 1");
$fail = 0; $ok = function ($n, $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$db = new \RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($m);
$pol = new \RivetMSP\Core\Adapter\Endpoint\EndpointAccessPolicy($db);
use RivetCore\Security\SecurityAbility as A;
$can = fn (int $u, string $a) => $pol->can($u, $a, 'client', 5);
$ok('admin holds all six', array_reduce(A::all(), fn ($c, $a) => $c && $can(1, $a), true));
$ok('rmm 1: view only', $can(2, A::VIEW) && !$can(2, A::MANAGE) && !$can(2, A::CONFIG_EDIT) && !$can(2, A::CONFIG_APPROVE) && !$can(2, A::CONFIG_DEPLOY) && !$can(2, A::WAZUH_MANAGER_EDIT));
$ok('rmm 2 + scripts 2: view, manage, edit; not approve/deploy/wazuh', $can(3, A::VIEW) && $can(3, A::MANAGE) && $can(3, A::CONFIG_EDIT) && !$can(3, A::CONFIG_APPROVE) && !$can(3, A::CONFIG_DEPLOY) && !$can(3, A::WAZUH_MANAGER_EDIT));
$ok('scripts 3: deploy yes, approve NO while the switch is off', $can(4, A::CONFIG_DEPLOY) && !$can(4, A::CONFIG_APPROVE));
$q("UPDATE settings SET config_rmm_approve_scripts_lvl3 = 1 WHERE company_id = 1");
$ok('scripts 3 + switch on: approve yes (the manager); wazuh.manager.edit still admin only', $can(4, A::CONFIG_APPROVE) && !$can(4, A::WAZUH_MANAGER_EDIT) && !$can(3, A::CONFIG_APPROVE));
$ok('no module_rmm: everything denied', array_reduce(A::all(), fn ($c, $a) => $c && !$can(5, $a), true));
$ok('portal contact (user_type 2) denied even with an admin role', array_reduce(A::all(), fn ($c, $a) => $c && !$can(6, $a), true));
$ok('unknown ability, null user, user 0 denied', !$can(1, 'security.nuke') && !$pol->can(null, A::VIEW) && !$pol->can(0, A::VIEW));
$roles = new \RivetMSP\Core\Adapter\Security\SecurityRoles($db);
$ok('roles: admin=super_admin, scripts3+switch=manager, scripts2=technician, portal/unknown=technician', $roles->roleOf(1, 5) === 'super_admin' && $roles->roleOf(4, 5) === 'manager' && $roles->roleOf(3, 5) === 'technician' && $roles->roleOf(6, 5) === 'technician' && $roles->roleOf(999, 5) === 'technician');
$q("UPDATE settings SET config_rmm_approve_scripts_lvl3 = 0 WHERE company_id = 1");
$ok('roles: manager falls back to technician when the switch is off (consistent with config.approve)', $roles->roleOf(4, 5) === 'technician');
// envelope: with a key ring it seals and opens, bound to its context; a copy does not open under another context
$GLOBALS['config_settings_enc_key'] = str_repeat('k', 32);
$env = new \RivetMSP\Core\Adapter\Security\SecurityEnvelope();
if (\RivetMSP\Core\Adapter\Security\SecurityEnvelope::available()) {
    $c = $env->seal('s3cret-value', 'security_integration:5:wazuh:secrets');
    $ok('envelope: v3 ciphertext, no plaintext in it, opens under its context', str_starts_with($c, 'v3:') && !str_contains($c, 's3cret') && $env->open($c, 'security_integration:5:wazuh:secrets') === 's3cret-value');
    $bad = false; try { $env->open($c, 'security_integration:6:wazuh:secrets'); } catch (\Throwable) { $bad = true; }
    $ok('envelope: a ciphertext copied to another client does not open', $bad);
} else {
    echo "skip envelope (no usable key file in this scratch: available() is false, Core then answers 501 not_configured)\n";
    $ok('envelope: unavailable without a key file, so the bootstrap passes none', !\RivetMSP\Core\Adapter\Security\SecurityEnvelope::available());
}
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
