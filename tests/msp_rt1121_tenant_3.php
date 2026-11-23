<?php
// MSP-TENANT-3 (red team 2026-11-21): an opportunity's contact_id must belong to its client_id; with no client the opportunity carries no contact.
// Runs the REAL agent/post/opportunity.php handlers as a client-restricted tech against a scratch DB.
// Run: SCRATCH_TABLES="users user_roles modules user_role_permissions user_client_permissions logs clients contacts opportunities settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_tenant_3.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'Tech',0)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'TechA','t@x.test','x',2,1,1)");
$m->query("INSERT INTO modules (module_id,module_name) VALUES (1,'module_sales')");
$m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (2,1,3)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'A'),(2,'B')");
$m->query("INSERT INTO user_client_permissions (user_id,client_id) VALUES (2,1)");
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_client_id) VALUES (1,'CA',1),(2,'CB',2)");
$add = fn (int $uid, array $p) => runPostHandler('opportunity.php', $uid, $p + ['add_opportunity' => 1, 'name' => 'Opp', 'stage' => 'Qualification', 'amount' => 1, 'probability' => 10]);
$cnt = fn () => intval($one('SELECT COUNT(*) FROM opportunities'));

[, $alert] = $add(2, ['client_id' => 1, 'contact_id' => 2]);
$ok("add: own client with ANOTHER client's contact is refused ($alert)", $cnt() === 0);
[, $alert] = $add(2, ['client_id' => 0, 'contact_id' => 2]);
$ok('add: no client + another client\'s contact stores no contact', $cnt() === 1 && $one('SELECT opportunity_contact_id FROM opportunities ORDER BY opportunity_id DESC LIMIT 1') === null);
$m->query('DELETE FROM opportunities');
[, $alert] = $add(2, ['client_id' => 1, 'contact_id' => 1]);
$ok("add: own client + its own contact is stored ($alert)", $cnt() === 1 && intval($one('SELECT opportunity_contact_id FROM opportunities')) === 1);
[, $alert] = $add(2, ['client_id' => 1, 'contact_id' => 0]);
$ok('add: contact_id 0 (no contact) is still allowed', $cnt() === 2);
[, $alert] = $add(1, ['client_id' => 2, 'contact_id' => 2]);
$ok('add: admin with a matching client and contact works', $cnt() === 3);
[, $alert] = $add(1, ['client_id' => 1, 'contact_id' => 2]);
$ok('add: even an admin cannot pair a contact with a different client', $cnt() === 3);

$oid = intval($one('SELECT opportunity_id FROM opportunities WHERE opportunity_contact_id = 1 LIMIT 1'));
$edit = fn (int $uid, array $p) => runPostHandler('opportunity.php', $uid, $p + ['edit_opportunity' => 1, 'opportunity_id' => $oid, 'name' => 'Opp2', 'stage' => 'Qualification', 'amount' => 1, 'probability' => 10]);
$edit(2, ['client_id' => 1, 'contact_id' => 2]);
$ok('edit: switching to another client\'s contact is refused', intval($one("SELECT opportunity_contact_id FROM opportunities WHERE opportunity_id = $oid")) === 1 && $one("SELECT opportunity_name FROM opportunities WHERE opportunity_id = $oid") === 'Opp');
$edit(2, ['client_id' => 0, 'contact_id' => 2]);
$ok('edit: clearing the client cannot smuggle in another client\'s contact', $one("SELECT opportunity_contact_id FROM opportunities WHERE opportunity_id = $oid") === null);
$edit(2, ['client_id' => 1, 'contact_id' => 1]);
$ok('edit: own client + own contact works', intval($one("SELECT opportunity_contact_id FROM opportunities WHERE opportunity_id = $oid")) === 1 && $one("SELECT opportunity_name FROM opportunities WHERE opportunity_id = $oid") === 'Opp2');
exit($fail ? 1 : 0);
