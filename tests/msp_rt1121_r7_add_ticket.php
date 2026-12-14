<?php
// Round 7 follow-up: add_ticket must not fatal (an undefined $ticket_id in the stored-links check) and must still reject a cross-client link.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r7_add_ticket.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''"); $m->query('SET FOREIGN_KEY_CHECKS=0');
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_client_id) VALUES (1,'CA',1),(2,'CB',2)");
$m->query("INSERT INTO ticket_statuses (ticket_status_id,ticket_status_name) VALUES (1,'New')");
$m->query("INSERT INTO settings (company_id, config_ticket_next_number, config_ticket_prefix) VALUES (1, 1, 'T')");
$post = ['add_ticket' => 1, 'client_id' => 1, 'subject' => 'ZZ regression', 'details' => 'x', 'priority' => 'Low', 'contact_id' => 0];
[$out, $alert] = runPostHandler('ticket.php', 1, $post);
$ok('add_ticket: no fatal (undefined $ticket_id)', !preg_match('/Undefined variable \$ticket_id|Fatal error|Uncaught/i', $out));
$ok('add_ticket: ticket row created', intval($one("SELECT COUNT(*) FROM tickets WHERE ticket_subject LIKE 'ZZ regression%'")) === 1);
[$out, $alert] = runPostHandler('ticket.php', 1, ['subject' => 'ZZ cross', 'contact_id' => 2] + $post);
$ok('add_ticket: another client\'s contact still refused', intval($one("SELECT COUNT(*) FROM tickets WHERE ticket_subject LIKE 'ZZ cross%'")) === 0);
exit($fail ? 1 : 0);
