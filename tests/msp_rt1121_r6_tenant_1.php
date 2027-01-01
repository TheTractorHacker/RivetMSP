<?php
// Round 6, TENANT lane (red team 2026-11-21, reviewer's round-5 results). Real handlers in a scratch DB; each behavioural assertion failed on rt1121-r5.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r6_tenant_1.php   (full schema: the ticket handlers touch many tables)
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = static fn (string $p): string => (string) file_get_contents("$root/$p");
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query('SET FOREIGN_KEY_CHECKS=0');
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'Tech',0)");
$m->query("INSERT INTO modules (module_id,module_name) VALUES (1,'module_client'),(2,'module_support')");
$m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (2,1,2),(2,2,2)");
// 1 admin; 2 tech restricted to client 1; 3 tech restricted to client 2; 4 unrestricted tech
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'TechOne','t1@x.test','x',2,1,1),(3,'TechTwo','t2@x.test','x',2,1,1),(4,'TechAll','t4@x.test','x',2,1,1)");
$m->query("INSERT INTO user_client_permissions (user_id,client_id) VALUES (2,1),(3,2)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_client_id,contact_location_id) VALUES (1,'ContactAlpha',1,0),(2,'ContactBravoSECRET',2,0),(3,'ContactLegacy',1,2)");
$m->query("INSERT INTO locations (location_id,location_name,location_client_id) VALUES (1,'LocAlpha',1),(2,'LocBravoSECRET',2)");
$m->query("INSERT INTO assets (asset_id,asset_name,asset_client_id) VALUES (1,'AssetAlpha',1),(2,'AssetBravoSECRET',2),(3,'AssetAlpha2',1)");
$m->query("INSERT INTO networks (network_id,network_name,network,network_gateway,network_client_id) VALUES (1,'NetA','10.0.0.0/24','10.0.0.1',1),(2,'NetBSECRET','10.9.0.0/24','10.9.0.1',2)");
$m->query("INSERT INTO asset_interfaces (interface_id,interface_name,interface_asset_id,interface_network_id) VALUES (1,'ethA',1,0),(2,'ethBSECRET',2,2),(3,'ethA2',3,2)");
$m->query("INSERT INTO vendors (vendor_id,vendor_name,vendor_client_id) VALUES (1,'VendorA',1),(2,'VendorBSECRET',2)");
$m->query("INSERT INTO software_templates (software_template_id,software_template_name) VALUES (1,'TplSoft')");
$cnt = fn (string $t, string $w = '1=1') => (int) $one("SELECT COUNT(*) FROM $t WHERE $w");
$refused = fn (string $alert, string $out) => str_contains($alert, 'does not belong') && !str_contains($out, 'SECRET');
$contactBase = ['name' => 'N', 'title' => '', 'department' => '', 'phone_country_code' => '', 'phone' => '', 'extension' => '', 'mobile_country_code' => '', 'mobile' => '', 'email' => '', 'notes' => '', 'pin' => '', 'auth_method' => '', 'contact_password' => ''];

// ---- 1. add_contact / edit_contact: the location must be the contact's client's
[$out, $alert] = runPostHandler('contact.php', 2, ['add_contact' => 1, 'client_id' => 1, 'location' => 2] + $contactBase);
$ok('add_contact with a foreign location: refused, nothing stored', $refused($alert, $out) && $cnt('contacts', "contact_name='N'") === 0);
[$out, $alert] = runPostHandler('contact.php', 2, ['add_contact' => 1, 'client_id' => 1, 'location' => 1] + $contactBase);
$ok('add_contact with an own location still works', $cnt('contacts', "contact_name='N' AND contact_location_id=1") === 1);
[$out, $alert] = runPostHandler('contact.php', 2, ['edit_contact' => 1, 'contact_id' => 1, 'location' => 2] + $contactBase);
$ok('edit_contact to a foreign location: refused, location unchanged', $refused($alert, $out) && intval($one('SELECT contact_location_id FROM contacts WHERE contact_id=1')) === 0);
[$out, $alert] = runPostHandler('contact.php', 2, ['edit_contact' => 1, 'contact_id' => 3, 'location' => 2] + $contactBase);
$ok('edit_contact keeping an unchanged legacy foreign location still saves', intval($one("SELECT COUNT(*) FROM contacts WHERE contact_id=3 AND contact_name='N'")) === 1);
[$out, $alert] = runPostHandler('contact.php', 2, ['edit_contact' => 1, 'contact_id' => 1, 'location' => 1] + $contactBase);
$ok('edit_contact to an own location works', intval($one('SELECT contact_location_id FROM contacts WHERE contact_id=1')) === 1);

// ---- 2. bulk_assign_contact_location never touches another client's contact
$m->query('UPDATE contacts SET contact_location_id = 0 WHERE contact_id IN (1,2)');
[$out, $alert] = runPostHandler('contact.php', 2, ['bulk_assign_contact_location' => 1, 'bulk_location_id' => 1, 'contact_ids' => [1, 2]]);
$ok('bulk_assign_contact_location: a selection holding another tenant\'s contact is refused whole', str_starts_with($alert, 'error:') && intval($one('SELECT contact_location_id FROM contacts WHERE contact_id=1')) === 0 && intval($one('SELECT contact_location_id FROM contacts WHERE contact_id=2')) === 0);
[$out, $alert] = runPostHandler('contact.php', 2, ['bulk_assign_contact_location' => 1, 'bulk_location_id' => 1, 'contact_ids' => [1]]);
$ok('bulk_assign_contact_location: own contact assigned', intval($one('SELECT contact_location_id FROM contacts WHERE contact_id=1')) === 1);
[$out, $alert] = runPostHandler('contact.php', 1, ['bulk_assign_contact_location' => 1, 'bulk_location_id' => 1, 'contact_ids' => [2]]);
$ok('even an admin cannot give a client-1 location to a client-2 contact', intval($one('SELECT contact_location_id FROM contacts WHERE contact_id=2')) === 0);
[$out, $alert] = runPostHandler('contact.php', 1, ['bulk_assign_contact_location' => 1, 'bulk_location_id' => 99, 'contact_ids' => [2]]);
$ok('a missing location is refused cleanly', !str_contains($out, 'Warning') && !str_contains($out, 'EXC'));

// ---- 3. asset interface handlers
$ifaceBase = ['name' => 'if', 'primary_interface' => 0, 'description' => '', 'type' => '', 'mac' => '', 'ip' => '', 'dhcp' => 0, 'nat_ip' => '', 'ipv6' => '', 'notes' => ''];
[$out, $alert] = runPostHandler('asset.php', 2, ['add_asset_interface' => 1, 'asset_id' => 1, 'network' => 2, 'connected_to' => 0] + $ifaceBase);
$ok('add_asset_interface with a foreign network: refused, nothing stored', $refused($alert, $out) && $cnt('asset_interfaces', "interface_name='if'") === 0);
[$out, $alert] = runPostHandler('asset.php', 2, ['add_asset_interface' => 1, 'asset_id' => 1, 'network' => 1, 'connected_to' => 2] + $ifaceBase);
$ok('add_asset_interface connected to a foreign interface: refused, no interface, no link', $refused($alert, $out) && $cnt('asset_interfaces', "interface_name='if'") === 0 && $cnt('asset_interface_links') === 0);
[$out, $alert] = runPostHandler('asset.php', 2, ['add_asset_interface' => 1, 'asset_id' => 1, 'network' => 1, 'connected_to' => 1] + $ifaceBase);
$ok('add_asset_interface with an own network and own interface works', $cnt('asset_interfaces', "interface_name='if' AND interface_network_id=1") === 1 && $cnt('asset_interface_links') === 1);
[$out, $alert] = runPostHandler('asset.php', 2, ['add_asset_multiple_interfaces' => 1, 'asset_id' => 1, 'interface_start' => 1, 'interfaces' => 2, 'type' => '', 'name_prefix' => 'mm', 'network' => 2, 'notes' => '']);
$ok('add_asset_multiple_interfaces with a foreign network: refused, none created', $refused($alert, $out) && $cnt('asset_interfaces', "interface_name LIKE 'mm%'") === 0);
[$out, $alert] = runPostHandler('asset.php', 2, ['add_asset_multiple_interfaces' => 1, 'asset_id' => 1, 'interface_start' => 1, 'interfaces' => 2, 'type' => '', 'name_prefix' => 'mm', 'network' => 1, 'notes' => '']);
$ok('add_asset_multiple_interfaces with an own network works', $cnt('asset_interfaces', "interface_name LIKE 'mm%'") === 2);
[$out, $alert] = runPostHandler('asset.php', 2, ['edit_asset_interface' => 1, 'interface_id' => 1, 'network' => 2, 'connected_to' => 0] + $ifaceBase);
$ok('edit_asset_interface to a foreign network: refused, network unchanged', $refused($alert, $out) && intval($one('SELECT interface_network_id FROM asset_interfaces WHERE interface_id=1')) === 0);
[$out, $alert] = runPostHandler('asset.php', 2, ['edit_asset_interface' => 1, 'interface_id' => 1, 'network' => 0, 'connected_to' => 2] + $ifaceBase);
$ok('edit_asset_interface connected to a foreign interface: refused, links unchanged', $refused($alert, $out) && $cnt('asset_interface_links', 'interface_b_id=2') === 0);
[$out, $alert] = runPostHandler('asset.php', 2, ['edit_asset_interface' => 1, 'interface_id' => 3, 'network' => 2, 'connected_to' => 0, 'name' => 'legacyedit'] + $ifaceBase);
$ok('edit_asset_interface keeping an unchanged legacy foreign network still saves', intval($one("SELECT COUNT(*) FROM asset_interfaces WHERE interface_id=3 AND interface_name='legacyedit'")) === 1);
[$out, $alert] = runPostHandler('asset.php', 2, ['bulk_edit_asset_interface_network' => 1, 'bulk_network' => 2, 'interface_ids' => [1]]);
$ok('bulk_edit_asset_interface_network with a foreign network: not applied and the name is not echoed', !str_contains($out, 'NetBSECRET') && intval($one('SELECT interface_network_id FROM asset_interfaces WHERE interface_id=1')) !== 2);
[$out, $alert] = runPostHandler('asset.php', 2, ['bulk_edit_asset_interface_network' => 1, 'bulk_network' => 1, 'interface_ids' => [1, 2]]);
$ok('bulk_edit_asset_interface_network: a selection holding another tenant\'s interface is refused whole', intval($one('SELECT interface_network_id FROM asset_interfaces WHERE interface_id=1')) === 0 && intval($one('SELECT interface_network_id FROM asset_interfaces WHERE interface_id=2')) === 2);
[$out, $alert] = runPostHandler('asset.php', 2, ['bulk_edit_asset_interface_network' => 1, 'bulk_network' => 1, 'interface_ids' => [1]]);
$ok('bulk_edit_asset_interface_network: own interface set', intval($one('SELECT interface_network_id FROM asset_interfaces WHERE interface_id=1')) === 1);

// ---- 4. bulk asset location/contact: same client only (an admin has access to both)
[$out, $alert] = runPostHandler('asset.php', 1, ['bulk_assign_asset_location' => 1, 'bulk_location_id' => 2, 'asset_ids' => [1, 2]]);
$ok('bulk_assign_asset_location: assets of two clients are refused whole, none given a foreign location', str_starts_with($alert, 'error:') && intval($one('SELECT asset_location_id FROM assets WHERE asset_id=1')) === 0 && intval($one('SELECT asset_location_id FROM assets WHERE asset_id=2')) === 0);
[$out, $alert] = runPostHandler('asset.php', 1, ['bulk_assign_asset_contact' => 1, 'bulk_contact_id' => 2, 'asset_ids' => [1, 2]]);
$ok('bulk_assign_asset_contact: assets of two clients are refused whole, none given a foreign contact', str_starts_with($alert, 'error:') && intval($one('SELECT asset_contact_id FROM assets WHERE asset_id=1')) === 0 && intval($one('SELECT asset_contact_id FROM assets WHERE asset_id=2')) === 0);

// ---- 5. add_software_from_template: vendor of the same client only
[$out, $alert] = runPostHandler('software.php', 2, ['add_software_from_template' => 1, 'client_id' => 1, 'software_template_id' => 1, 'vendor' => 2]);
$ok('add_software_from_template with a foreign vendor: refused, nothing stored', $refused($alert, $out) && $cnt('software') === 0);
[$out, $alert] = runPostHandler('software.php', 2, ['add_software_from_template' => 1, 'client_id' => 1, 'software_template_id' => 1, 'vendor' => 1]);
$ok('add_software_from_template with an own vendor works', $cnt('software', 'software_vendor_id=1') === 1);

// ---- 6. neutral refusal wording
require_once $root . '/includes/same_client.php';
$ok('same-client refusal no longer says "ticket\'s client"', !str_contains($f('includes/same_client.php'), "this ticket's client.\""));
$ok("'interface' belongs to its asset's client", childBelongsToClient($m, 'interface', 1, 1) && !childBelongsToClient($m, 'interface', 2, 1) && childBelongsToClient($m, 'interface', 2, 2));

// ---- 6b. edit_rack / edit_rack_unit / edit_recurring_ticket: an unchanged legacy cross-client link stays saveable, a changed one is refused
$m->query("INSERT INTO racks (rack_id,rack_name,rack_client_id,rack_location_id) VALUES (1,'RackA',1,2)");
$m->query("INSERT INTO rack_units (unit_id,unit_rack_id,unit_device,unit_asset_id) VALUES (1,1,'dev',2)");
$rackBase = ['edit_rack' => 1, 'rack_id' => 1, 'name' => 'RackRenamed', 'description' => '', 'type' => '', 'make' => '', 'depth' => '', 'units' => 42, 'physical_location' => '', 'notes' => ''];
[$out, $alert] = runPostHandler('rack.php', 2, ['location' => 2] + $rackBase);
$ok('edit_rack keeping an unchanged legacy foreign location still saves', $one("SELECT rack_name FROM racks WHERE rack_id=1") === 'RackRenamed');
$m->query("UPDATE racks SET rack_location_id = 1 WHERE rack_id=1");
[$out, $alert] = runPostHandler('rack.php', 2, ['location' => 2, 'name' => 'RackNo'] + $rackBase);
$ok('edit_rack changing to a foreign location is refused', $refused($alert, $out) && $one("SELECT rack_name FROM racks WHERE rack_id=1") === 'RackRenamed');
[$out, $alert] = runPostHandler('rack.php', 2, ['edit_rack_unit' => 1, 'unit_id' => 1, 'rack_id' => 1, 'name' => 'devRenamed', 'unit_start' => 1, 'unit_end' => 2, 'asset' => 2]);
$ok('edit_rack_unit keeping an unchanged legacy foreign asset still saves', $one("SELECT unit_device FROM rack_units WHERE unit_id=1") === 'devRenamed');
$m->query("UPDATE rack_units SET unit_asset_id = 1 WHERE unit_id=1");
[$out, $alert] = runPostHandler('rack.php', 2, ['edit_rack_unit' => 1, 'unit_id' => 1, 'rack_id' => 1, 'name' => 'devNo', 'unit_start' => 1, 'unit_end' => 2, 'asset' => 2]);
$ok('edit_rack_unit changing to a foreign asset is refused', $refused($alert, $out) && $one("SELECT unit_device FROM rack_units WHERE unit_id=1") === 'devRenamed');

// ---- 7. rmm assign_client keeps refusing while cabling / relationships remain
$rs = $f('agent/post/rmm_sync.php');
$ok('rmm assign_client probes interface cabling and entity_links', str_contains($rs, 'FROM asset_interface_links l JOIN asset_interfaces i') && str_contains($rs, "FROM entity_links WHERE (src_type = 'asset'"));
$m->query("INSERT INTO entity_links (client_id,src_type,src_id,dst_type,dst_id) VALUES (1,'asset',1,'contact',1)");
$m->query("INSERT INTO asset_interface_links (interface_a_id,interface_b_id) VALUES (3,1)");
preg_match_all('/"(SELECT 1 FROM (?:asset_interface_links|entity_links)[^"]*)"/', $rs, $pm);
$hits = 0; foreach ($pm[1] as $q) { $q = str_replace('$asset_id', '1', $q); $r = $m->query($q); $hits += ($r && $r->num_rows > 0) ? 1 : 0; }
$ok('the new probes find a linked asset (cabling + relationship)', count($pm[1]) === 2 && $hits === 2);

// ---- 8. pop-up / page queries carry the asset's client
$ad = $f('agent/modals/asset/asset_details.php') . $f('agent/asset_details.php');
$ok('asset pop-up: tickets, recurring tickets, network and cabling are filtered to the asset\'s client', substr_count($f('agent/modals/asset/asset_details.php'), 'AND ticket_client_id = (SELECT asset_client_id') === 1 && substr_count($ad, 'n.network_client_id = (SELECT asset_client_id') === 2 && substr_count($ad, 'connected_interfaces.interface_asset_id IN (SELECT asset_id FROM assets WHERE asset_client_id') === 2);
$ok('rack unit asset join is limited to the rack\'s client', str_contains($f('agent/racks.php'), 'ON unit_asset_id = asset_id AND asset_client_id = $client_id'));
$ok('get_client_assets blanks contact names without module_client', str_contains($f('agent/ajax.php'), "\$row['contact_name'] = '';") && str_contains($f('agent/ajax.php'), '$ga_hide_contacts'));

// ---- 9. explicit assignees must be allowed to work the client
$GLOBALS['mysqli'] = $m;
require_once $root . '/functions.php';
$ok('resolveTicketAssignee: an explicit technician restricted to other clients is not assigned', resolveTicketAssignee(3, 1) === 0 && resolveTicketAssignee(2, 1) === 2 && resolveTicketAssignee(4, 1) === 4 && resolveTicketAssignee(3, 2) === 3);
$ok('assigneePickerClientSql hides restricted techs but keeps the current assignee', str_contains(assigneePickerClientSql(1, 3), 'ucp_this.client_id = 1') && str_contains(assigneePickerClientSql(1, 3), 'users.user_id = 3') && assigneePickerClientSql(0) === '');
$r = $m->query("SELECT user_id FROM users WHERE user_type = 1 " . assigneePickerClientSql(1)); $ids = []; while ($r && ($x = $r->fetch_row())) { $ids[] = (int) $x[0]; }
$ok('the picker lists the admin, the client-1 tech and the unrestricted tech, not the client-2 tech', $ids === [1, 2, 4]);

// ---- 10. bulk_assign_ticket: skipped tickets are not counted or notified
$m->query("INSERT INTO ticket_statuses (ticket_status_id,ticket_status_name) VALUES (1,'New'),(2,'Open')");
$m->query("INSERT INTO tickets (ticket_id,ticket_prefix,ticket_number,ticket_subject,ticket_status,ticket_client_id) VALUES (60,'T',60,'S60',1,1),(61,'T',61,'S61',1,1)");
[$out, $alert] = runPostHandler('ticket.php', 1, ['bulk_assign_ticket' => 1, 'assign_to' => 3, 'ticket_ids' => [60, 61]]);
$ok('bulk_assign_ticket: all skipped -> an error, no "assigned" claim, no undefined-variable warning', str_starts_with($alert, 'error:') && !str_contains($alert, 'You assigned') && !str_contains($out, 'Undefined variable') && intval($one('SELECT ticket_assigned_to FROM tickets WHERE ticket_id=60')) === 0);
$ok('bulk_assign_ticket: no notification row for the skipped technician', $cnt('notifications', 'notification_user_id = 3') === 0);
[$out, $alert] = runPostHandler('ticket.php', 1, ['bulk_assign_ticket' => 1, 'assign_to' => 2, 'ticket_ids' => [60, 61]]);
$ok('bulk_assign_ticket: an allowed technician is assigned both and told 2', intval($one('SELECT COUNT(*) FROM tickets WHERE ticket_assigned_to=2')) === 2 && str_contains($alert, 'You assigned 2 Tickets'));

// ---- 11. recurring tickets and schedules refuse a restricted technician
$recur = ['add_recurring_ticket' => 1, 'client_id' => 1, 'subject' => 'RT', 'priority' => 'Low', 'details' => 'd', 'frequency' => 'weekly', 'start_date' => '2030-01-01', 'assigned_to' => 3];
[$out, $alert] = runPostHandler('recurring_ticket.php', 1, $recur);
$ok('add_recurring_ticket with a technician restricted to other clients: refused, nothing stored', str_contains($alert, 'restricted') && $cnt('recurring_tickets') === 0);
[$out, $alert] = runPostHandler('recurring_ticket.php', 1, ['assigned_to' => 2] + $recur);
$ok('add_recurring_ticket with an allowed technician works', $cnt('recurring_tickets', 'recurring_ticket_assigned_to=2') === 1);
[$out, $alert] = runPostHandler('ticket.php', 1, ['add_ticket_schedule' => 1, 'ticket_id' => 60, 'schedule_onsite' => 0, 'schedule_start' => '2030-01-01 10:00:00', 'schedule_tech_ids' => [3]]);
$ok('add_ticket_schedule with a restricted technician: refused, no appointment', str_contains($alert, 'restricted') && $cnt('ticket_schedules') === 0);

// ---- 12. mail verdicts: one classifier, 'unknown' visible in the modal
$ok('rivetMailRequestVerdictOf (the one decision function)', rivetMailRequestVerdictOf('unverified_sender', null) === 'unproven' && rivetMailRequestVerdictOf('', null) === 'unrecorded' && rivetMailRequestVerdictOf('unverified_sender', 'unproven: [unknown] x') === 'unproven' && rivetMailRequestVerdictOf('', 'unproven: [unknown] x') === 'unknown' && rivetMailRequestVerdictOf('', 'unproven: spf') === 'unproven' && rivetMailRequestVerdictOf('', 'queued') === 'ok');
$m->query("INSERT INTO mail_requests (mail_request_id, mail_request_from_email, mail_request_reason) VALUES (1,'a@x.test',''),(2,'b@x.test','unverified_sender')");
$m->query("INSERT INTO mail_log (mail_log_mail_request_id, mail_log_detail) VALUES (1,'unproven: [unknown] no Authentication-Results'),(2,'unproven: [unknown] none')");
$v = rivetMailRequestVerdicts($m, [['mail_request_id' => 1, 'mail_request_reason' => ''], ['mail_request_id' => 2, 'mail_request_reason' => 'unverified_sender']]);
ksort($v);
$ok('batched and single verdict agree for [unknown] rows (also with reason unverified_sender)', $v === [1 => 'unknown', 2 => 'unproven'] && rivetMailRequestVerdict($m, 1, '') === 'unknown' && rivetMailRequestVerdict($m, 2, 'unverified_sender') === 'unproven');   // merged R6: the reason unverified_sender is a reported failure and wins over the [unknown] marker
$ok('the view modal shows the verdict badge (the shared badge helper covers unknown)', str_contains($f('agent/modals/mail_request/mail_request_view.php'), "rivetMailRequestVerdictBadge(\$mr_verdict"));

// ---- 13. credential restore reader: INSERT IGNORE / REPLACE / unquoted are counted as unreadable (never "0 rows loaded")
define('FROM_POST_HANDLER', 1);
require_once $root . '/admin/post/credential_restore.php';
foreach (['INSERT IGNORE INTO `credentials` VALUES (1,2);', 'REPLACE INTO `credentials` VALUES (1,2);', 'insert into credentials values (1,2);', 'INSERT INTO credentials VALUES (1,2);'] as $stmt) {
    [$c, $ins, $rej] = credentialRestoreExtractTable(["CREATE TABLE `credentials` (", ") ENGINE=InnoDB;", $stmt], 'credentials');
    $ok("credential restore counts as unreadable: $stmt", $rej === 1 && count($ins) === 0);
}
[$c, $ins, $rej] = credentialRestoreExtractTable(["CREATE TABLE `credentials` (", ") ENGINE=InnoDB;", "INSERT INTO `credentials` VALUES (1,'x');", "INSERT INTO `credentials_other` VALUES (1);"], 'credentials');
$ok('a readable INSERT is still accepted and another table is not counted', $rej === 0 && count($ins) === 1);

// ---- 14. mailbox edit: validate first (admin handler)
$m->query("INSERT INTO mailboxes (mailbox_id,mailbox_name,mailbox_email,mailbox_imap_host) VALUES (1,'MB','mb@x.test','old.host')");
$mbPost = ['edit_mailbox' => 1, 'mailbox_id' => 1, 'mailbox_name' => 'MB', 'mailbox_email' => 'mb@x.test', 'mailbox_imap_host' => 'new.host', 'mailbox_type' => 'standard_imap'];
[$out, $alert] = runPostHandler('mailbox.php', 1, $mbPost + ['sender_auth_mode_mb' => 'bogus'], [], 'admin');
$ok('edit_mailbox with an unknown sender-verification mode: refused BEFORE anything is saved', str_contains($alert, 'not recognised') && $one('SELECT mailbox_imap_host FROM mailboxes WHERE mailbox_id=1') === 'old.host');
[$out, $alert] = runPostHandler('mailbox.php', 1, $mbPost + ['sender_auth_mode_mb' => 'warn'], [], 'admin');
$ok('edit_mailbox with a valid mode saves it, no undefined variable, and the log says old -> new', $one('SELECT mailbox_imap_host FROM mailboxes WHERE mailbox_id=1') === 'new.host' && !str_contains($out, 'Undefined variable') && str_contains((string) $one("SELECT log_description FROM logs WHERE log_type='Mailbox' ORDER BY log_id DESC LIMIT 1"), 'default -> warn'));
$ok('add_mailbox no longer carries the dead validation block', !str_contains(substr($f('admin/post/mailbox.php'), 0, strpos($f('admin/post/mailbox.php'), "isset(\$_POST['edit_mailbox'])")), 'sa_mode_new'));

echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
