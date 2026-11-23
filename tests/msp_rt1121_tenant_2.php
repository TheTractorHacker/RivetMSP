<?php
// MSP-TENANT-2 (red team 2026-11-21): a client-restricted technician must not see other clients' names, contacts, networks or projects in pop-ups and filters.
// Runs the REAL pop-ups (tests/lib/run_modal.php) as a restricted tech, an unrestricted tech and an admin against a scratch DB.
// Run: SCRATCH_TABLES="user_roles users modules user_role_permissions clients user_client_permissions contacts projects networks assets asset_interfaces asset_interface_links locations settings accounts categories expenses payments revenues vendors" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_tenant_2.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'Tech',0)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'TechA','t@x.test','x',2,1,1),(3,'TechFree','f@x.test','x',2,1,1)");
$m->query("INSERT INTO modules (module_id,module_name) VALUES (1,'module_sales'),(2,'module_support'),(3,'module_client'),(4,'module_financial')");
$m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (2,1,3),(2,2,3),(2,3,3),(2,4,3)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO user_client_permissions (user_id,client_id) VALUES (2,1)");   // tech 2 is restricted to client 1; tech 3 has no rows = unrestricted
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_client_id) VALUES (1,'ContactAlpha',1),(2,'ContactBravo',2)");
$m->query("INSERT INTO projects (project_id,project_name,project_client_id) VALUES (1,'ProjAlpha',1),(2,'ProjBravo',2),(3,'ProjGlobal',0)");
$m->query("INSERT INTO networks (network_id,network_name,network,network_client_id) VALUES (1,'NetAlpha','10.1.0.0/24',1),(2,'NetBravo','10.9.9.0/24',2)");
$m->query("INSERT INTO assets (asset_id,asset_name,asset_client_id) VALUES (1,'AssetAlpha',1),(2,'AssetBravo',2)");
$run = function (string $modal, array $get, int $uid): string {
    return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/run_modal.php') . ' ' . escapeshellarg(json_encode(['modal' => $modal, 'get' => $get, 'user_id' => $uid])) . ' 2>&1');
};
$denied = fn (string $o) => str_contains($o, 'You do not have access to this client');
// client lists
foreach (['invoice/invoice_add.php', 'quote/quote_add.php', 'recurring_invoice/recurring_invoice_add.php', 'expense/expense_add.php', 'opportunity/opportunity_add.php'] as $mod) {
    $r = $run($mod, [], 2); $a = $run($mod, [], 1); $u = $run($mod, [], 3);
    $ok("$mod: restricted tech sees their own client", str_contains($r, 'ZZAlpha'));
    $ok("$mod: restricted tech does NOT see the other client", !str_contains($r, 'ZZBravo'));
    $ok("$mod: admin and unrestricted tech still see every client", str_contains($a, 'ZZBravo') && str_contains($u, 'ZZBravo'));
}
// contacts across clients
$r = $run('opportunity/opportunity_add.php', [], 2);
$ok('opportunity_add: other clients\' contacts are not listed, own are', !str_contains($r, 'ContactBravo') && str_contains($r, 'ContactAlpha'));
$ok('opportunity_add: unrestricted tech still sees all contacts', str_contains($run('opportunity/opportunity_add.php', [], 3), 'ContactBravo'));
// projects
$r = $run('ticket/ticket_bulk_add_project.php', [], 2);
$ok('ticket_bulk_add_project: other clients\' projects hidden; own and client-less projects kept', !str_contains($r, 'ProjBravo') && str_contains($r, 'ProjAlpha') && str_contains($r, 'ProjGlobal'));
$ok('ticket_bulk_add_project: unrestricted tech sees all projects', str_contains($run('ticket/ticket_bulk_add_project.php', [], 3), 'ProjBravo'));
$r = $run('asset/asset_bulk_add_ticket.php', ['asset_ids' => [1], 'client_id' => 1], 2);
$ok('asset_bulk_add_ticket: other clients\' projects hidden', !str_contains($r, 'ProjBravo'));
// owning client resolved from asset_id / id / project_id / contact_id
$r = $run('asset/asset_interface_add.php', ['asset_id' => 2], 2);
$ok('asset_interface_add?asset_id=<other client\'s asset> is refused (no network names leak)', $denied($r) && !str_contains($r, 'NetBravo') && !str_contains($r, '10.9.9'));
$ok('asset_interface_add?asset_id=<own asset> works and lists own networks', str_contains($run('asset/asset_interface_add.php', ['asset_id' => 1], 2), 'NetAlpha'));
$ok('asset_interface_add: admin / unrestricted tech can use any asset', str_contains($run('asset/asset_interface_add.php', ['asset_id' => 2], 1), 'NetBravo') && str_contains($run('asset/asset_interface_add.php', ['asset_id' => 2], 3), 'NetBravo'));
$ok('asset_edit?id=<other client\'s asset> is refused', $denied($run('asset/asset_edit.php', ['id' => 2], 2)));
$ok('project_edit?id=<other client\'s project> is refused', $denied($run('project/project_edit.php', ['id' => 2], 2)));
$ok('project/task_edit?id= is a TASK id and is not mistaken for a project id', !$denied($run('project/task_edit.php', ['id' => 2], 2)));
$ok('asset_interface_edit?id= is an INTERFACE id and is not mistaken for an asset id', !$denied($run('asset/asset_interface_edit.php', ['id' => 2], 2)));
$ok('contact_edit?id=<other client\'s contact> is refused', $denied($run('contact/contact_edit.php', ['id' => 2], 2)));
$ok('?project_id=<other client\'s project> is refused in any folder', $denied($run('ticket/ticket_bulk_add_project.php', ['project_id' => 2], 2)));
$ok('?client_id=<other client> is still refused (MSP-DS-30)', $denied($run('contact/contact_add.php', ['client_id' => 2], 2)));
$ok('?client_id=<own client> still works', !$denied($run('contact/contact_add.php', ['client_id' => 1], 2)));
$ok('a non-existent record id is not mistaken for a denial (the pop-up\'s own handling applies)', !$denied($run('asset/asset_edit.php', ['id' => 999], 2)));
exit($fail ? 1 : 0);
