<?php
// Round 7, TENANT lane (2): problem unlink handler, vendor role remove, admin mail-request modal badge. Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r7_tenant_2.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = static fn (string $p): string => (string) file_get_contents("$root/$p");
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''"); $m->query('SET FOREIGN_KEY_CHECKS=0');
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$cnt = fn (string $t, string $w = '1=1') => (int) $one("SELECT COUNT(*) FROM $t WHERE $w");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'Tech',0)");
$m->query("INSERT INTO modules (module_id,module_name) VALUES (1,'module_client'),(2,'module_support')");
$m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (2,1,2),(2,2,2)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'TechOne','t1@x.test','x',2,1,1)");
$m->query("INSERT INTO user_client_permissions (user_id,client_id) VALUES (2,1)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO ticket_statuses (ticket_status_id,ticket_status_name) VALUES (1,'New')");
$m->query("INSERT INTO settings (company_id, config_core_itsm_enabled) VALUES (1, 1)");   // the Problems module switch must be on or the handler refuses everything
$m->query("INSERT INTO problems (problem_id,title) VALUES (1,'P1'),(2,'P2')");
$m->query("INSERT INTO tickets (ticket_id,ticket_prefix,ticket_number,ticket_subject,ticket_status,ticket_client_id,ticket_problem_id) VALUES (10,'T',10,'S',1,1,1),(11,'T',11,'S',1,1,0),(12,'T',12,'S',1,2,1)");

// ---- problem unlink: wrong pair, problem 0, unknown ticket, cross-client, legitimate, repeated
$l0 = $cnt('logs');
foreach ([['wrong pair', 2, 10], ['problem 0', 0, 10], ['unknown ticket', 1, 9999], ['negative id', -1, 10]] as [$n, $p, $t]) {
    [$out, $alert] = runPostHandler('problem.php', 2, ['unlink_problem_ticket' => 1, 'problem_id' => $p, 'ticket_id' => $t]);
    $ok("unlink_problem_ticket $n: nothing changed, no log row", $cnt('logs') === $l0 && intval($one('SELECT ticket_problem_id FROM tickets WHERE ticket_id=10')) === 1);
}
[$out, $alert] = runPostHandler('problem.php', 2, ['unlink_problem_ticket' => 1, 'problem_id' => 1, 'ticket_id' => 12]);
$ok('unlink_problem_ticket on another client\'s ticket: refused', intval($one('SELECT ticket_problem_id FROM tickets WHERE ticket_id=12')) === 1);
[$out, $alert] = runPostHandler('problem.php', 2, ['unlink_problem_ticket' => 1, 'problem_id' => 1, 'ticket_id' => 10]);
$ok('unlink_problem_ticket legitimate unlink works', intval($one('SELECT ticket_problem_id FROM tickets WHERE ticket_id=10')) === 0);
$l1 = $cnt('logs');
[$out, $alert] = runPostHandler('problem.php', 2, ['unlink_problem_ticket' => 1, 'problem_id' => 1, 'ticket_id' => 10]);
$ok('unlink_problem_ticket repeated unlink: No such link, no new log', str_contains($alert, 'No such link') && $cnt('logs') === $l1);

// ---- vendor role remove: no row => no audit entry
$m->query("INSERT INTO vendors (vendor_id,vendor_name,vendor_client_id) VALUES (1,'VendorA',1)");
$m->query("INSERT INTO assets (asset_id,asset_name,asset_client_id) VALUES (1,'AssetA',1)");
$a0 = $cnt('audit_events');
[$out, $alert] = runPostHandler('relationship.php', 2, ['remove_vendor_role' => 1, 'vendor_kind' => 'asset', 'record_id' => 1, 'vendor_id' => 1, 'vendor_role' => 'reseller']);
$ok('remove_vendor_role with no such role: error, no audit row', str_contains($alert, 'No such vendor role') && $cnt('audit_events') === $a0);

// ---- admin mail-request modals carry the verdict badge
$ok('admin mail-request View and Convert modals render the verdict badge', str_contains($f('admin/modals/mail_request/mail_request_view.php'), 'rivetMailRequestVerdictBadge') && str_contains($f('admin/modals/mail_request/mail_request_convert.php'), 'rivetMailRequestVerdictBadge') && str_contains($f('admin/modals/mail_request/mail_request_convert.php'), 'mr.mail_request_reason'));
$ok('legacy display joins are client-filtered', str_contains($f('agent/contact_details.php'), 'location_client_id = contact_client_id') && str_contains($f('agent/contacts.php'), 'location_client_id = contact_client_id') && str_contains($f('agent/racks.php'), 'location_client_id = rack_client_id'));
exit($fail ? 1 : 0);
