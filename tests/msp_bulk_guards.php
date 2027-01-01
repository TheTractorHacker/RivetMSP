<?php
// Bulk actions that take a target or a value: a blank or invalid one changes nothing, a valid one still works, and one bad record in the
// selection refuses the whole action. Real handlers on a SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_bulk_guards.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query('SET FOREIGN_KEY_CHECKS=0');
$q = function (string $s) use ($m): void { if (!$m->query($s)) { throw new RuntimeException($m->error . ' in ' . $s); } };
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;

$q("INSERT INTO settings SET company_id = 1, config_ticket_next_number = 100");
$q("INSERT INTO companies SET company_id = 1, company_name = 'Co'");
$q("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'Tech',0)");
$i = 0;
foreach (['module_client', 'module_support', 'module_financial', 'module_sales', 'module_credential'] as $mod) {
    $i++; $q("INSERT INTO modules (module_id,module_name) VALUES ($i,'$mod')");
    $q("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (2,$i,3)");
}
// 1 admin; 2 tech restricted to client 1
$q("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'TechOne','t1@x.test','x',2,1,1)");
$q("INSERT INTO user_client_permissions (user_id,client_id) VALUES (2,1)");
$q("INSERT INTO clients (client_id,client_name,client_type,client_referral,client_rate,client_net_terms,client_archived_at) VALUES (1,'Alpha','Law','Friend',50,30,NULL),(2,'Bravo','Med','Ad',60,15,NULL),(3,'Gone','','',0,0,NOW())");
$q("INSERT INTO locations (location_id,location_name,location_client_id,location_archived_at) VALUES (1,'L1',1,NULL),(2,'L2',2,NULL),(3,'LOld',1,NOW())");
$q("INSERT INTO contacts (contact_id,contact_name,contact_email,contact_client_id,contact_location_id,contact_phone,contact_department,contact_important) VALUES (1,'C1','c1@x.test',1,1,'5551111','Ops',1),(2,'C2','c2@x.test',2,2,'5552222','HR',1)");
$q("INSERT INTO assets (asset_id,asset_name,asset_type,asset_client_id,asset_location_id,asset_contact_id,asset_physical_location,asset_status) VALUES (1,'A1','Laptop',1,1,1,'Shelf','Deployed'),(2,'A2','Laptop',2,2,2,'Rack','Deployed')");
$q("INSERT INTO networks (network_id,network_name,network,network_client_id) VALUES (1,'N1','10.0.0.0/24',1),(2,'N2','10.1.0.0/24',2)");
$q("INSERT INTO asset_interfaces (interface_id,interface_name,interface_asset_id,interface_network_id,interface_type) VALUES (1,'e0',1,1,'Ethernet')");
$q("INSERT INTO categories (category_id,category_name,category_type) VALUES (1,'Spare','asset_status'),(2,'SFP','network_interface'),(3,'Partner','Referral'),(4,'Travel','Expense'),(5,'Sales','Income'),(6,'Fault','Ticket')");
$q("INSERT INTO tags (tag_id,tag_name,tag_type) VALUES (1,'ct',1),(2,'lt',2),(3,'cnt',3),(4,'crt',4),(5,'at',5),(6,'at2',5)");
$q("INSERT INTO asset_tags (asset_tag_asset_id,asset_tag_tag_id) VALUES (1,6)");
$q("INSERT INTO client_tags (client_id,tag_id) VALUES (1,1)");
$q("INSERT INTO contact_tags (contact_id,tag_id) VALUES (1,3)");
$q("INSERT INTO location_tags (location_id,tag_id) VALUES (1,2)");
$q("INSERT INTO credential_tags (credential_id,tag_id) VALUES (1,4)");
$q("INSERT INTO folders (folder_id,folder_name,folder_client_id,folder_location) VALUES (1,'Docs1',1,0),(2,'Docs2',2,0),(3,'Cred1',1,2),(4,'Docs1b',1,0)");
$q("INSERT INTO credentials (credential_id,credential_name,credential_client_id,credential_folder_id) VALUES (1,'cr1',1,3)");
$q("INSERT INTO documents (document_id,document_name,document_client_id,document_folder_id) VALUES (1,'d1',1,1)");
$q("INSERT INTO files (file_id,file_name,file_client_id,file_folder_id) VALUES (1,'f1',1,1)");
$q("INSERT INTO accounts (account_id,account_name) VALUES (1,'Acc1'),(2,'Acc2')");
$q("INSERT INTO expenses (expense_id,expense_date,expense_amount,expense_currency_code,expense_account_id,expense_category_id,expense_client_id,expense_description) VALUES (1,'2026-01-01',10,'USD',1,0,1,'e1')");
$q("INSERT INTO invoices (invoice_id,invoice_number,invoice_status,invoice_client_id,invoice_category_id,invoice_url_key) VALUES (1,1,'Draft',1,0,'k')");
$q("INSERT INTO products (product_id,product_name,product_category_id) VALUES (1,'p1',0)");
$q("INSERT INTO ticket_statuses (ticket_status_id,ticket_status_name,ticket_status_color,ticket_status_active) VALUES (1,'New','x',1),(2,'Open','x',1),(3,'Hold','x',1),(4,'Resolved','x',1),(5,'Closed','x',1)");
$q("INSERT INTO projects (project_id,project_name,project_client_id,project_completed_at) VALUES (1,'P1',1,NULL),(2,'P2',2,NULL),(3,'Done',1,NOW())");
foreach ([10 => 1, 11 => 1, 20 => 2] as $t => $c) {
    $q("INSERT INTO tickets (ticket_id,ticket_number,ticket_subject,ticket_details,ticket_priority,ticket_status,ticket_client_id,ticket_assigned_to,ticket_category,ticket_url_key) VALUES ($t,$t,'s$t','d','Medium',2,$c,2,6,'k$t')");
}
$q("INSERT INTO recurring_tickets (recurring_ticket_id,recurring_ticket_subject,recurring_ticket_client_id,recurring_ticket_assigned_to,recurring_ticket_priority,recurring_ticket_category,recurring_ticket_billable,recurring_ticket_next_run,recurring_ticket_frequency) VALUES (1,'r',1,2,'High',6,1,'2027-03-01','monthly')");

// snapshot of everything a refused action must leave alone
$tables = ['assets', 'asset_tags', 'asset_interfaces', 'clients', 'client_tags', 'contacts', 'contact_tags', 'locations', 'location_tags', 'credentials', 'credential_tags', 'documents', 'files', 'expenses', 'invoices', 'products', 'tickets', 'ticket_replies', 'recurring_tickets', 'email_queue'];
$snap = function () use ($m, $tables): string { $s = ''; foreach ($tables as $t) { $r = $m->query("SELECT * FROM $t"); $s .= $t . json_encode($r->fetch_all()) . "\n"; } return $s; };
$from = ['config_mail_from_email' => 'help@msp.test'];
$run = fn (string $h, array $p, int $u = 1, array $g = []) => runPostHandler($h, $u, $p, [], 'agent', $g + $from);
$refused = function (string $name, string $h, array $p, string $msg, int $u = 1) use ($run, $snap, $ok): void {
    $before = $snap(); [$out, $alert] = $run($h, $p, $u);
    $ok("refused: $name [$alert]", $snap() === $before && str_starts_with($alert, 'error:') && str_contains($alert, $msg));
};
$works = function (string $name, string $h, array $p, string $sql, $want, int $u = 1) use ($run, $one, $ok): void {
    [$out, $alert] = $run($h, $p, $u);
    $got = $one($sql);
    $ok("works: $name [$alert]" . ((string) $got === (string) $want ? '' : " got " . var_export($got, true) . ' ' . substr($out, 0, 400)), (string) $got === (string) $want && !str_starts_with($alert, 'error:'));
};
$NC = 'Nothing was changed.'; $NS = 'Enter a subject and a message. Nothing was sent.';

// ---- asset tags
$t = ['bulk_assign_asset_tags' => 1, 'asset_ids' => [1], 'remove_tags' => 0];
$refused('asset tags none', 'asset.php', $t, "No tags entered. $NC");
$refused('asset tags remove with none', 'asset.php', ['remove_tags' => 1] + $t, "No tags entered. $NC");
$refused('asset tags unknown tag', 'asset.php', $t + ['tags' => [99]], "Choose a tag. $NC");
$refused('asset tags wrong type', 'asset.php', $t + ['tags' => [1]], "Choose a tag. $NC");
$refused('asset tags one missing asset', 'asset.php', ['asset_ids' => [1, 999], 'tags' => [5]] + $t, $NC);
$works('asset tags add', 'asset.php', $t + ['tags' => [5]], 'SELECT COUNT(*) FROM asset_tags WHERE asset_tag_asset_id=1', 2);
$works('asset tags clear', 'asset.php', $t + ['clear_value' => 1], 'SELECT COUNT(*) FROM asset_tags WHERE asset_tag_asset_id=1', 0);

// ---- asset location / contact / physical location / status
$t = ['bulk_assign_asset_location' => 1, 'asset_ids' => [1]];
$refused('asset location blank', 'asset.php', $t + ['bulk_location_id' => ''], "No location entered. $NC");
$refused('asset location unknown', 'asset.php', $t + ['bulk_location_id' => 99], "Choose a location. $NC");
$refused('asset location archived', 'asset.php', $t + ['bulk_location_id' => 3], "Choose a location. $NC");
$refused('asset location inaccessible', 'asset.php', $t + ['bulk_location_id' => 2], "Choose a location. $NC", 2);
$refused('asset location other client in selection', 'asset.php', ['asset_ids' => [1, 2], 'bulk_location_id' => 1] + $t, 'another client than the chosen location: A2');
$works('asset location set', 'asset.php', $t + ['bulk_location_id' => 1], 'SELECT asset_location_id FROM assets WHERE asset_id=1', 1);
$works('asset location clear', 'asset.php', $t + ['bulk_location_id' => '', 'clear_value' => 1], 'SELECT asset_location_id FROM assets WHERE asset_id=1', 0);
$t = ['bulk_assign_asset_contact' => 1, 'asset_ids' => [1]];
$refused('asset contact blank', 'asset.php', $t + ['bulk_contact_id' => ''], "No contact entered. $NC");
$refused('asset contact unknown', 'asset.php', $t + ['bulk_contact_id' => 99], "Choose a contact. $NC");
$refused('asset contact other client in selection', 'asset.php', ['asset_ids' => [1, 2], 'bulk_contact_id' => 1] + $t, 'another client than the chosen contact: A2');
$works('asset contact set', 'asset.php', $t + ['bulk_contact_id' => 1], 'SELECT asset_contact_id FROM assets WHERE asset_id=1', 1);
$works('asset contact clear', 'asset.php', $t + ['bulk_contact_id' => '', 'clear_value' => 1], 'SELECT asset_contact_id FROM assets WHERE asset_id=1', 0);
$t = ['bulk_assign_asset_physical_location' => 1, 'asset_ids' => [1]];
$refused('physical location blank', 'asset.php', $t + ['physical_location' => '  '], "No physical location entered. $NC");
$refused('physical location missing asset', 'asset.php', ['asset_ids' => [1, 999], 'physical_location' => 'x'] + $t, $NC);
$works('physical location set', 'asset.php', $t + ['physical_location' => 'Closet'], 'SELECT asset_physical_location FROM assets WHERE asset_id=1', 'Closet');
$works('physical location clear', 'asset.php', $t + ['physical_location' => '', 'clear_value' => 1], 'SELECT asset_physical_location FROM assets WHERE asset_id=1', '');
$t = ['bulk_edit_asset_status' => 1, 'asset_ids' => [1]];
$refused('status blank', 'asset.php', $t + ['bulk_status' => ''], "No status entered. $NC");
$refused('status unknown', 'asset.php', $t + ['bulk_status' => 'Nope'], "Choose a status. $NC");
$works('status set', 'asset.php', $t + ['bulk_status' => 'Spare'], 'SELECT asset_status FROM assets WHERE asset_id=1', 'Spare');

// ---- interfaces
$t = ['bulk_edit_asset_interface_type' => 1, 'interface_ids' => [1]];
$refused('interface type blank', 'asset.php', $t + ['bulk_type' => ''], "No interface type entered. $NC");
$refused('interface type missing record', 'asset.php', ['interface_ids' => [1, 999], 'bulk_type' => 'SFP'] + $t, $NC);
$works('interface type set', 'asset.php', $t + ['bulk_type' => 'SFP'], 'SELECT interface_type FROM asset_interfaces WHERE interface_id=1', 'SFP');
$t = ['bulk_edit_asset_interface_network' => 1, 'interface_ids' => [1]];
$refused('network blank', 'asset.php', $t + ['bulk_network' => ''], "No network entered. $NC");
$refused('network unknown', 'asset.php', $t + ['bulk_network' => 99], "Choose a network. $NC");
$refused('network other client', 'asset.php', $t + ['bulk_network' => 2], 'another client than the chosen network: A1');
$works('network set', 'asset.php', $t + ['bulk_network' => 1], 'SELECT interface_network_id FROM asset_interfaces WHERE interface_id=1', 1);
$works('network clear', 'asset.php', $t + ['bulk_network' => '', 'clear_value' => 1], 'SELECT interface_network_id FROM asset_interfaces WHERE interface_id=1', 0);

// ---- transfer
$t = ['bulk_transfer_client_asset' => 1, 'asset_ids' => [1]];
$refused('transfer blank client', 'asset.php', $t + ['bulk_client_id' => ''], "Choose a client. $NC");
$refused('transfer unknown client', 'asset.php', $t + ['bulk_client_id' => 99], "Choose a client. $NC");
$refused('transfer archived client', 'asset.php', $t + ['bulk_client_id' => 3], "Choose a client. $NC");
$refused('transfer inaccessible client', 'asset.php', $t + ['bulk_client_id' => 2], "Choose a client. $NC", 2);
$refused('transfer to own client', 'asset.php', $t + ['bulk_client_id' => 1], 'already with that client: A1');
$refused('transfer one missing asset', 'asset.php', ['asset_ids' => [1, 999], 'bulk_client_id' => 2] + $t, $NC);
$works('transfer', 'asset.php', $t + ['bulk_client_id' => 2], "SELECT COUNT(*) FROM assets WHERE asset_name='A1' AND asset_client_id=2 AND asset_archived_at IS NULL", 1);

// ---- client fields
$t = ['bulk_edit_client_industry' => 1, 'client_ids' => [1]];
$refused('industry blank', 'client.php', $t + ['bulk_industry' => ''], "No industry entered. $NC");
$refused('industry missing client', 'client.php', ['client_ids' => [1, 999], 'bulk_industry' => 'x'] + $t, $NC);
$works('industry set', 'client.php', $t + ['bulk_industry' => 'Retail'], 'SELECT client_type FROM clients WHERE client_id=1', 'Retail');
$works('industry clear', 'client.php', $t + ['bulk_industry' => '', 'clear_value' => 1], 'SELECT client_type FROM clients WHERE client_id=1', '');
$t = ['bulk_edit_client_referral' => 1, 'client_ids' => [1]];
$refused('referral blank', 'client.php', $t + ['bulk_referral' => ''], "No referral entered. $NC");
$refused('referral unknown', 'client.php', $t + ['bulk_referral' => 'Nope'], "Choose a referral. $NC");
$works('referral set', 'client.php', $t + ['bulk_referral' => 'Partner'], 'SELECT client_referral FROM clients WHERE client_id=1', 'Partner');
$works('referral clear', 'client.php', $t + ['bulk_referral' => '', 'clear_value' => 1], 'SELECT client_referral FROM clients WHERE client_id=1', '');
$t = ['bulk_edit_client_hourly_rate' => 1, 'client_ids' => [1]];
$refused('rate blank', 'client.php', $t + ['bulk_rate' => ''], "No hourly rate entered. $NC");
$refused('rate text', 'client.php', $t + ['bulk_rate' => 'abc'], "No hourly rate entered. $NC");
$works('rate zero', 'client.php', $t + ['bulk_rate' => '0'], 'SELECT client_rate = 0 FROM clients WHERE client_id=1', 1);
$t = ['bulk_edit_client_net_terms' => 1, 'client_ids' => [1]];
$refused('net terms blank', 'client.php', $t + ['net_terms' => ''], "No net terms entered. $NC");
$works('net terms zero', 'client.php', $t + ['net_terms' => '0'], 'SELECT client_net_terms FROM clients WHERE client_id=1', 0);
$t = ['bulk_assign_client_tags' => 1, 'client_ids' => [1], 'bulk_remove_tags' => 0];
$refused('client tags none', 'client.php', $t, "No tags entered. $NC");
$refused('client tags remove with none', 'client.php', ['bulk_remove_tags' => 1] + $t, "No tags entered. $NC");
$works('client tags clear', 'client.php', $t + ['clear_value' => 1], 'SELECT COUNT(*) FROM client_tags WHERE client_id=1', 0);
$works('client tags add', 'client.php', $t + ['bulk_tags' => [1]], 'SELECT COUNT(*) FROM client_tags WHERE client_id=1', 1);

// ---- client e-mail and tickets
$t = ['bulk_send_client_email' => 1, 'client_ids' => [1], 'mail_from' => 'help@msp.test', 'mail_from_name' => 'H', 'subject' => 'Hi', 'body' => '<p>Hello</p>', 'queued_at' => ''];
$refused('client mail no subject', 'client.php', ['subject' => ' '] + $t, $NS);
$refused('client mail empty editor body', 'client.php', ['body' => "<p>&nbsp;</p>\n<p><br></p>"] + $t, $NS);
$refused('client mail missing client', 'client.php', ['client_ids' => [1, 999]] + $t, 'Nothing was');
$works('client mail queued', 'client.php', $t, 'SELECT COUNT(*) FROM email_queue', 1);
$t = ['send_bulk_mail_now' => 1, 'contact_ids' => [1], 'mail_from' => 'help@msp.test', 'mail_from_name' => 'H', 'subject' => 'Hi', 'body' => '<p>Hello</p>', 'queued_at' => ''];
$refused('contact mail no subject', 'contact.php', ['subject' => ''] + $t, $NS);
$refused('contact mail no body', 'contact.php', ['body' => ''] + $t, $NS);
$refused('contact mail missing contact', 'contact.php', ['contact_ids' => [1, 999]] + $t, 'Nothing was');
$works('contact mail queued', 'contact.php', $t, 'SELECT COUNT(*) FROM email_queue', 2);

$t = ['bulk_add_client_ticket' => 1, 'client_ids' => [1], 'bulk_subject' => 'New one', 'bulk_details' => '', 'bulk_priority' => 'Low', 'bulk_category' => 0, 'bulk_assigned_to' => 0, 'bulk_project' => 0, 'use_primary_contact' => 0, 'bulk_ticket_template_id' => 0];
$refused('client ticket no subject', 'client.php', ['bulk_subject' => ' '] + $t, 'Enter a subject. Nothing was created.');
$refused('client ticket bad priority', 'client.php', ['bulk_priority' => ''] + $t, 'Choose a priority.');
$refused('client ticket unknown project', 'client.php', ['bulk_project' => 99] + $t, 'Choose a project.');
$refused('client ticket unknown assignee', 'client.php', ['bulk_assigned_to' => 99] + $t, 'Choose an agent.');
$refused('client ticket unknown category', 'client.php', ['bulk_category' => 99] + $t, 'Choose a category.');
$refused('client ticket unknown template', 'client.php', ['bulk_ticket_template_id' => 99] + $t, 'Choose a template.');
$refused('client ticket missing client', 'client.php', ['client_ids' => [1, 999]] + $t, 'Nothing was');
$works('client ticket created', 'client.php', $t, "SELECT COUNT(*) FROM tickets WHERE ticket_subject='New one'", 1);
$t = ['bulk_add_asset_ticket' => 1, 'asset_ids' => [2], 'bulk_subject' => 'AT', 'bulk_details' => '', 'bulk_priority' => 'Low', 'bulk_category' => 0, 'bulk_assigned_to' => 0, 'bulk_project' => 0, 'use_primary_contact' => 0, 'bulk_ticket_template_id' => 0];
$refused('asset ticket no subject', 'ticket.php', ['bulk_subject' => ''] + $t, 'Enter a subject. Nothing was created.');
$refused('asset ticket project of another client', 'ticket.php', ['bulk_project' => 1] + $t, 'Choose a project.');
$refused('asset ticket missing asset', 'ticket.php', ['asset_ids' => [2, 999]] + $t, 'Nothing was');
$works('asset ticket created', 'ticket.php', $t, "SELECT COUNT(*) FROM tickets WHERE ticket_subject='A2 - AT'", 1);

// ---- contact fields
$t = ['bulk_assign_contact_location' => 1, 'contact_ids' => [1]];
$refused('contact location blank', 'contact.php', $t + ['bulk_location_id' => ''], "No location entered. $NC");
$refused('contact location unknown', 'contact.php', $t + ['bulk_location_id' => 99], "Choose a location. $NC");
$refused('contact location other client in selection', 'contact.php', ['contact_ids' => [1, 2], 'bulk_location_id' => 1] + $t, 'another client than the chosen location: C2');
$works('contact location set', 'contact.php', $t + ['bulk_location_id' => 1], 'SELECT contact_location_id FROM contacts WHERE contact_id=1', 1);
$works('contact location clear', 'contact.php', $t + ['bulk_location_id' => '', 'clear_value' => 1], 'SELECT contact_location_id FROM contacts WHERE contact_id=1', 0);
$t = ['bulk_edit_contact_phone' => 1, 'contact_ids' => [1]];
$refused('phone blank', 'contact.php', $t + ['bulk_phone' => ''], "No phone number entered. $NC");
$refused('phone no digits', 'contact.php', $t + ['bulk_phone' => 'abc'], "No phone number entered. $NC");
$refused('phone missing contact', 'contact.php', ['contact_ids' => [1, 999], 'bulk_phone' => '123'] + $t, $NC);
$works('phone set', 'contact.php', $t + ['bulk_phone' => '123-4567'], 'SELECT contact_phone FROM contacts WHERE contact_id=1', '1234567');
$works('phone clear', 'contact.php', $t + ['bulk_phone' => '', 'clear_value' => 1], 'SELECT contact_phone FROM contacts WHERE contact_id=1', '');
$t = ['bulk_edit_contact_department' => 1, 'contact_ids' => [1]];
$refused('department blank', 'contact.php', $t + ['bulk_department' => ''], "No department entered. $NC");
$works('department set', 'contact.php', $t + ['bulk_department' => 'IT'], 'SELECT contact_department FROM contacts WHERE contact_id=1', 'IT');
$works('department clear', 'contact.php', $t + ['bulk_department' => '', 'clear_value' => 1], 'SELECT contact_department FROM contacts WHERE contact_id=1', '');
$t = ['bulk_edit_contact_role' => 1, 'contact_ids' => [1], 'bulk_contact_important' => 0, 'bulk_contact_billing' => 0, 'bulk_contact_technical' => 0];
$refused('role none ticked', 'contact.php', $t, "No role entered. $NC");
$works('role set', 'contact.php', ['bulk_contact_billing' => 1] + $t, 'SELECT CONCAT(contact_important,contact_billing,contact_technical) FROM contacts WHERE contact_id=1', '010');
$works('role clear', 'contact.php', $t + ['clear_value' => 1], 'SELECT CONCAT(contact_important,contact_billing,contact_technical) FROM contacts WHERE contact_id=1', '000');

// ---- tags on contacts, credentials, locations
foreach ([['contact.php', 'bulk_assign_contact_tags', 'contact_ids', 'contact_tags', 'contact_id', 3],
          ['credential.php', 'bulk_assign_credential_tags', 'credential_ids', 'credential_tags', 'credential_id', 4],
          ['location.php', 'bulk_assign_location_tags', 'location_ids', 'location_tags', 'location_id', 2]] as [$h, $btn, $ids, $tbl, $col, $tag]) {
    $t = [$btn => 1, $ids => [1], 'bulk_remove_tags' => 0];
    $count = "SELECT COUNT(*) FROM $tbl WHERE $col=1";
    $refused("$btn none", $h, $t, "No tags entered. $NC");
    $refused("$btn remove with none", $h, ['bulk_remove_tags' => 1] + $t, "No tags entered. $NC");
    $refused("$btn unknown tag", $h, $t + ['bulk_tags' => [99]], "Choose a tag. $NC");
    $refused("$btn missing record", $h, [$ids => [1, 999], 'bulk_tags' => [$tag]] + $t, $NC);
    $works("$btn clear", $h, $t + ['clear_value' => 1], $count, 0);
    $works("$btn add", $h, $t + ['bulk_tags' => [$tag]], $count, 1);
}

// ---- folder moves
$t = ['bulk_move_credentials' => 1, 'credential_ids' => [1]];
$refused('credential folder blank', 'credential.php', $t + ['bulk_folder_id' => ''], "Choose a folder. $NC");
$refused('credential folder of documents', 'credential.php', $t + ['bulk_folder_id' => 1], "Choose a folder. $NC");
$works('credential to root', 'credential.php', $t + ['bulk_folder_id' => '0'], 'SELECT credential_folder_id FROM credentials WHERE credential_id=1', 0);
$works('credential to folder', 'credential.php', $t + ['bulk_folder_id' => 3], 'SELECT credential_folder_id FROM credentials WHERE credential_id=1', 3);
foreach ([['document.php', 'bulk_move_document'], ['file.php', 'bulk_move_files']] as [$h, $btn]) {
    $t = [$btn => 1, 'document_ids' => [1]] + ($btn === 'bulk_move_files' ? ['file_ids' => [1]] : []);
    $refused("$btn folder blank", $h, $t + ['bulk_folder_id' => ''], "Choose a folder. $NC");
    $refused("$btn folder unknown", $h, $t + ['bulk_folder_id' => 99], "Choose a folder. $NC");
    $refused("$btn folder of another client", $h, $t + ['bulk_folder_id' => 2], 'another client than the chosen folder');
    $refused("$btn missing record", $h, ['document_ids' => [1, 999], 'bulk_folder_id' => 4] + $t, $NC);
    $works("$btn to folder", $h, $t + ['bulk_folder_id' => 4], 'SELECT document_folder_id FROM documents WHERE document_id=1', 4);
    $works("$btn to root (restricted tech)", $h, $t + ['bulk_folder_id' => '0'], 'SELECT document_folder_id FROM documents WHERE document_id=1', 0, 2);
}

// ---- money
$t = ['bulk_edit_expense_category' => 1, 'expense_ids' => [1]];
$refused('expense category blank', 'expense.php', $t + ['bulk_category_id' => ''], "Choose a category. $NC");
$refused('expense category wrong type', 'expense.php', $t + ['bulk_category_id' => 5], "Choose a category. $NC");
$refused('expense missing record', 'expense.php', ['expense_ids' => [1, 999], 'bulk_category_id' => 4] + $t, $NC);
$works('expense category set', 'expense.php', $t + ['bulk_category_id' => 4], 'SELECT expense_category_id FROM expenses WHERE expense_id=1', 4);
$t = ['bulk_edit_expense_account' => 1, 'expense_ids' => [1]];
$refused('expense account blank', 'expense.php', $t + ['bulk_account_id' => ''], "Choose an account. $NC");
$refused('expense account unknown', 'expense.php', $t + ['bulk_account_id' => 99], "Choose an account. $NC");
$works('expense account set', 'expense.php', $t + ['bulk_account_id' => 2], 'SELECT expense_account_id FROM expenses WHERE expense_id=1', 2);
$t = ['bulk_edit_expense_client' => 1, 'expense_ids' => [1]];
$refused('expense client blank', 'expense.php', $t + ['bulk_client_id' => ''], "Choose a client. $NC");
$refused('expense client unknown', 'expense.php', $t + ['bulk_client_id' => 99], "Choose a client. $NC");
$refused('expense client inaccessible', 'expense.php', $t + ['bulk_client_id' => 2], "Choose a client. $NC", 2);
$works('expense no client (explicit)', 'expense.php', $t + ['bulk_client_id' => '0'], 'SELECT expense_client_id FROM expenses WHERE expense_id=1', 0);
$t = ['bulk_edit_invoice_category' => 1, 'invoice_ids' => [1]];
$refused('invoice category blank', 'invoice.php', $t + ['bulk_category_id' => ''], "Choose a category. $NC");
$refused('invoice category wrong type', 'invoice.php', $t + ['bulk_category_id' => 4], "Choose a category. $NC");
$refused('invoice missing record', 'invoice.php', ['invoice_ids' => [1, 999], 'bulk_category_id' => 5] + $t, $NC);
$works('invoice category set', 'invoice.php', $t + ['bulk_category_id' => 5], 'SELECT invoice_category_id FROM invoices WHERE invoice_id=1', 5);
$t = ['bulk_edit_product_category' => 1, 'product_ids' => [1]];
$refused('product category blank', 'product.php', $t + ['bulk_category_id' => ''], "Choose a category. $NC");
$refused('product missing record', 'product.php', ['product_ids' => [1, 999], 'bulk_category_id' => 5] + $t, $NC);
$works('product category set', 'product.php', $t + ['bulk_category_id' => 5], 'SELECT product_category_id FROM products WHERE product_id=1', 5);

// ---- recurring tickets
$t = ['bulk_assign_recurring_ticket' => 1, 'recurring_ticket_ids' => [1]];
$R = 'FROM recurring_tickets WHERE recurring_ticket_id=1';
$refused('recurring assign blank', 'recurring_ticket.php', $t + ['assign_to' => ''], "Choose an agent. $NC");
$refused('recurring assign unknown', 'recurring_ticket.php', $t + ['assign_to' => 99], "Choose an agent. $NC");
$refused('recurring assign missing record', 'recurring_ticket.php', ['recurring_ticket_ids' => [1, 999], 'assign_to' => 1] + $t, $NC);
$works('recurring unassign (explicit)', 'recurring_ticket.php', $t + ['assign_to' => '0'], "SELECT recurring_ticket_assigned_to $R", 0);
$t = ['bulk_edit_recurring_ticket_priority' => 1, 'recurring_ticket_ids' => [1]];
$refused('recurring priority blank', 'recurring_ticket.php', $t + ['bulk_priority' => ''], "No priority entered. $NC");
$works('recurring priority set (restricted tech)', 'recurring_ticket.php', $t + ['bulk_priority' => 'Low'], "SELECT recurring_ticket_priority $R", 'Low', 2);
$t = ['bulk_edit_recurring_ticket_category' => 1, 'recurring_ticket_ids' => [1]];
$refused('recurring category blank', 'recurring_ticket.php', $t + ['bulk_category' => ''], "No category entered. $NC");
$refused('recurring category unknown', 'recurring_ticket.php', $t + ['bulk_category' => 99], "Choose a category. $NC");
$works('recurring uncategorised (explicit)', 'recurring_ticket.php', $t + ['bulk_category' => '0'], "SELECT recurring_ticket_category $R", 0);
$t = ['bulk_edit_recurring_ticket_billable' => 1, 'recurring_ticket_ids' => [1]];
$refused('recurring billable blank', 'recurring_ticket.php', $t + ['billable' => ''], "No billable setting entered. $NC");
$refused('recurring billable absent', 'recurring_ticket.php', $t, "No billable setting entered. $NC");
$works('recurring billable no', 'recurring_ticket.php', $t + ['billable' => '0'], "SELECT recurring_ticket_billable $R", 0);
$t = ['bulk_edit_recurring_ticket_next_run_date' => 1, 'recurring_ticket_ids' => [1]];
$refused('recurring next run blank', 'recurring_ticket.php', $t + ['next_run_date' => ''], "No next run date entered. $NC");
$refused('recurring next run invalid', 'recurring_ticket.php', $t + ['next_run_date' => '2027-13-40'], "No next run date entered. $NC");
$works('recurring next run set', 'recurring_ticket.php', $t + ['next_run_date' => '2027-05-01'], "SELECT recurring_ticket_next_run $R", '2027-05-01');

// ---- tickets
$T = 'FROM tickets WHERE ticket_id=10';
$t = ['bulk_set_ticket_send_email' => 1, 'ticket_ids' => [10]];
$refused('send-email blank', 'ticket_flags.php', $t + ['bulk_send_email' => ''], $NC);
$refused('send-email missing ticket', 'ticket_flags.php', ['ticket_ids' => [10, 999], 'bulk_send_email' => '0'] + $t, $NC);
$works('send-email off', 'ticket_flags.php', $t + ['bulk_send_email' => '0'], "SELECT ticket_send_email $T", 0);
$t = ['bulk_assign_ticket' => 1, 'ticket_ids' => [10]];
$refused('assign blank', 'ticket.php', $t + ['assign_to' => ''], "Choose an agent. $NC");
$refused('assign unknown', 'ticket.php', $t + ['assign_to' => 99], "Choose an agent. $NC");
$refused('assign restricted tech to other client', 'ticket.php', ['ticket_ids' => [10, 20], 'assign_to' => 2] + $t, 'no access to the client of these: 20');
$refused('assign missing ticket', 'ticket.php', ['ticket_ids' => [10, 999], 'assign_to' => 1] + $t, $NC);
$works('unassign (explicit)', 'ticket.php', $t + ['assign_to' => '0'], "SELECT ticket_assigned_to $T", 0);
$works('assign', 'ticket.php', $t + ['assign_to' => 1], "SELECT ticket_assigned_to $T", 1);
$t = ['bulk_edit_ticket_priority' => 1, 'ticket_ids' => [10]];
$refused('priority blank', 'ticket.php', $t + ['bulk_priority' => ''], "No priority entered. $NC");
$refused('priority missing ticket', 'ticket.php', ['ticket_ids' => [10, 999], 'bulk_priority' => 'High'] + $t, $NC);
$works('priority set', 'ticket.php', $t + ['bulk_priority' => 'High'], "SELECT ticket_priority $T", 'High');
$t = ['bulk_edit_ticket_category' => 1, 'ticket_ids' => [10]];
$refused('ticket category blank', 'ticket.php', $t + ['bulk_category' => ''], "No category entered. $NC");
$refused('ticket category unknown', 'ticket.php', $t + ['bulk_category' => 99], "Choose a category. $NC");
$works('ticket uncategorised (explicit)', 'ticket.php', $t + ['bulk_category' => '0'], "SELECT ticket_category $T", 0);
$t = ['bulk_add_ticket_project' => 1, 'ticket_ids' => [10]];
$refused('project blank', 'ticket.php', $t + ['project_id' => ''], "Choose a project. $NC");
$refused('project completed', 'ticket.php', $t + ['project_id' => 3], "Choose a project. $NC");
$refused('project of another client', 'ticket.php', $t + ['project_id' => 2], 'another client than the chosen project: 10');
$works('project set', 'ticket.php', $t + ['project_id' => 1], "SELECT ticket_project_id $T", 1);
$works('no project (explicit)', 'ticket.php', $t + ['project_id' => '0'], "SELECT ticket_project_id $T", 0);
$t = ['bulk_ticket_reply' => 1, 'ticket_ids' => [10], 'bulk_status' => 3, 'bulk_reply_details' => '<p>update</p>', 'time' => '00:01:00', 'bulk_private_reply' => 1];
$refused('reply empty', 'ticket.php', ['bulk_reply_details' => '<p>&nbsp;</p>'] + $t, 'Enter a message. Nothing was sent.');
$refused('reply no status', 'ticket.php', ['bulk_status' => ''] + $t, 'Choose a status.');
$refused('reply missing ticket', 'ticket.php', ['ticket_ids' => [10, 999]] + $t, 'Nothing was');
$works('reply', 'ticket.php', $t, "SELECT ticket_status $T", 3);
$t = ['bulk_resolve_tickets' => 1, 'ticket_ids' => [11], 'bulk_details' => '', 'time' => '00:01:00', 'bulk_private_note' => 1];
$refused('resolve missing ticket', 'ticket.php', ['ticket_ids' => [11, 999]] + $t, $NC);
$t2 = ['bulk_merge_tickets' => 1, 'ticket_ids' => [10], 'merge_comment' => 'dup'];
$refused('merge blank target', 'ticket.php', $t2 + ['merge_into_ticket_id' => ''], "Choose a ticket. $NC");
$refused('merge unknown target', 'ticket.php', $t2 + ['merge_into_ticket_id' => 999], "Choose a ticket. $NC");
$refused('merge inaccessible target', 'ticket.php', $t2 + ['merge_into_ticket_id' => 20], "Choose a ticket. $NC", 2);
$refused('merge missing source', 'ticket.php', ['ticket_ids' => [10, 999], 'merge_into_ticket_id' => 11] + $t2, $NC);
$works('merge', 'ticket.php', $t2 + ['merge_into_ticket_id' => 11], "SELECT ticket_merged_into_id $T", 11);
$works('resolve', 'ticket.php', $t, 'SELECT ticket_status FROM tickets WHERE ticket_id=11', 5);
$refused('merge into closed ticket', 'ticket.php', ['ticket_ids' => [20], 'merge_into_ticket_id' => 11] + $t2, "Choose a ticket. $NC");

// ---- a database failure part-way through leaves nothing behind
$q("CREATE TRIGGER bulk_boom BEFORE UPDATE ON contacts FOR EACH ROW BEGIN IF NEW.contact_id = 2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'boom'; END IF; END");
$logs = (int) $one('SELECT COUNT(*) FROM logs'); $before = $snap();
$run('contact.php', ['bulk_edit_contact_department' => 1, 'contact_ids' => [1, 2], 'bulk_department' => 'Boom']);
$ok('a failing second record rolls back the first, and logs nothing', $snap() === $before && (int) $one('SELECT COUNT(*) FROM logs') === $logs);

// The refusal names the records in the way (escaped), and only those
$q("UPDATE assets SET asset_name = 'A2 <b>' WHERE asset_id = 2");
[, $alert] = $run('asset.php', ['bulk_assign_asset_location' => 1, 'asset_ids' => [1, 2], 'bulk_location_id' => 1]);
$ok("refusal names the record and why [$alert]", str_contains((string) $alert, 'These belong to another client than the chosen location: A2 &lt;b&gt;. Untick them and try again.'));
$ok('refusal does not name records that fit', !str_contains((string) $alert, 'A1'));
// A repeated id is handled once
$before = (int) $one('SELECT COUNT(*) FROM assets');
$run('asset.php', ['bulk_transfer_client_asset' => 1, 'asset_ids' => [1, 1], 'bulk_client_id' => 2]);
$ok('a repeated asset id transfers once', (int) $one('SELECT COUNT(*) FROM assets') === $before + 1);

// A cleared field says so, in the message and in the activity log
$q('DROP TRIGGER IF EXISTS bulk_boom');
foreach ([
    ['client.php', ['bulk_edit_client_industry' => 1, 'client_ids' => [1, 2]], 'Cleared the industry for 2 clients', 'cleared the industry for 2 client'],
    ['contact.php', ['bulk_edit_contact_phone' => 1, 'contact_ids' => [1, 2], 'bulk_phone' => ''], 'Cleared the phone number for 2 contacts', 'cleared the Phone Number for 2 contacts'],
    ['asset.php', ['bulk_assign_asset_physical_location' => 1, 'asset_ids' => [1, 2], 'physical_location' => ''], 'Cleared the physical location of 2 assets', 'cleared the physical location of 2 assets'],
] as [$h, $p, $msg, $log]) {
    [$out, $alert] = $run($h, $p + ['clear_value' => 1]);
    if ($alert === 'none') { echo substr($out, 0, 600), "\n"; }
    $ok("clear says so: $msg [$alert]", str_contains((string) $alert, $msg));
    $ok("and logs it: $log", (int) $one("SELECT COUNT(*) FROM logs WHERE log_description LIKE '%$log%'") > 0);
}

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail ? 1 : 0);
