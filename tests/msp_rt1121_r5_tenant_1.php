<?php
// Round 5, TENANT lane (red team 2026-11-21, reviewer's round-4 results). Real handlers in a scratch DB; each assertion failed on rt1121-r4.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r5_tenant_1.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
putenv('RT_TEST_VAULT=1');
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = static fn (string $p): string => (string) file_get_contents("$root/$p");
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query('SET FOREIGN_KEY_CHECKS=0');
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_client_id) VALUES (1,'ContactAlpha',1),(2,'ContactBravoSECRET',2)");
$m->query("INSERT INTO assets (asset_id,asset_name,asset_client_id) VALUES (1,'AssetAlpha',1),(2,'AssetBravoSECRET',2)");
$m->query("INSERT INTO vendors (vendor_id,vendor_name,vendor_client_id) VALUES (1,'VendorAlpha',1),(2,'VendorBravoSECRET',2)");
$m->query("INSERT INTO locations (location_id,location_name,location_client_id) VALUES (1,'LocAlpha',1),(2,'LocBravoSECRET',2)");
$m->query("INSERT INTO networks (network_id,network_name,network,network_gateway,network_client_id) VALUES (1,'NetA','10.0.0.0/24','10.0.0.1',1),(2,'NetBSECRET','10.9.0.0/24','10.9.0.1',2)");
$m->query("INSERT INTO domains (domain_id,domain_name,domain_client_id) VALUES (1,'a.test',1),(2,'b.test',2)");
$m->query("INSERT INTO documents (document_id,document_name,document_client_id) VALUES (1,'DocAlpha',1)");
$m->query("INSERT INTO racks (rack_id,rack_name,rack_client_id) VALUES (1,'RackA',1)");
$m->query("INSERT INTO software (software_id,software_name,software_client_id) VALUES (1,'SoftAlpha',1)");
$m->query("INSERT INTO credentials (credential_id,credential_name,credential_client_id) VALUES (11,'CredA',1)");
$cnt = fn (string $t, string $w = '1=1') => (int) $one("SELECT COUNT(*) FROM $t WHERE $w");
$refused = fn (string $alert, string $out) => str_contains($alert, 'does not belong') && !str_contains($out, 'SECRET');

// ---- 1. every write handler refuses another client's contact/asset/vendor/location/... BEFORE the INSERT/UPDATE
[$out, $alert] = runPostHandler('document.php', 1, ['add_document' => 1, 'client_id' => 1, 'name' => 'NewDoc', 'description' => '', 'folder' => 0, 'content' => 'x', 'contact' => 2, 'asset' => 2]);
$ok('add_document with a foreign contact/asset: refused, no document, no link rows', $refused($alert, $out) && $cnt('documents') === 1 && $cnt('contact_documents') === 0 && $cnt('asset_documents') === 0);
[$out, $alert] = runPostHandler('document.php', 1, ['add_document' => 1, 'client_id' => 1, 'name' => 'NewDoc', 'description' => '', 'folder' => 0, 'content' => 'x', 'contact' => 1, 'asset' => 1]);
$ok('add_document with own contact/asset still works', $cnt('documents') === 2 && $cnt('contact_documents') === 1 && $cnt('asset_documents') === 1);
[$out, $alert] = runPostHandler('file.php', 1, ['upload_files' => 1, 'client_id' => 1, 'folder_id' => 0, 'description' => '', 'contact_id' => 2, 'asset_id' => 2]);
$ok('upload_files with a foreign contact/asset is refused before anything is stored', $refused($alert, $out));
[$out, $alert] = runPostHandler('asset.php', 1, ['add_asset' => 1, 'client_id' => 1, 'name' => 'NewAsset', 'contact' => 2] + array_fill_keys(['description', 'type', 'make', 'model', 'serial', 'os', 'ip', 'ipv6', 'nat_ip', 'mac', 'uri', 'uri_2', 'uri_client', 'status', 'physical_location', 'purchase_reference', 'purchase_date', 'warranty_expire', 'install_date', 'notes'], ''));
$ok('add_asset with a foreign contact: refused, no asset created', $refused($alert, $out) && $cnt('assets', "asset_name='NewAsset'") === 0);
foreach ([['vendor', 'vendor', 2], ['location', 'location', 2]] as [$k, $field, $id]) {
    [$out, $alert] = runPostHandler('asset.php', 1, ['add_asset' => 1, 'client_id' => 1, 'name' => "NewAsset$k", $field => $id] + array_fill_keys(['description', 'type', 'make', 'model', 'serial', 'os', 'ip', 'ipv6', 'nat_ip', 'mac', 'uri', 'uri_2', 'uri_client', 'status', 'physical_location', 'purchase_reference', 'purchase_date', 'warranty_expire', 'install_date', 'notes'], ''));
    $ok("add_asset with a foreign $k: refused", $refused($alert, $out) && $cnt('assets', "asset_name='NewAsset$k'") === 0);
}
$assetPost = ['edit_asset' => 1, 'asset_id' => 1, 'name' => 'AssetAlpha'] + array_fill_keys(['description', 'type', 'make', 'model', 'serial', 'os', 'ip', 'ipv6', 'nat_ip', 'mac', 'uri', 'uri_2', 'uri_client', 'status', 'physical_location', 'purchase_reference', 'purchase_date', 'warranty_expire', 'install_date', 'notes'], '');
[$out, $alert] = runPostHandler('asset.php', 1, ['contact' => 2, 'vendor' => 2] + $assetPost);
$ok('edit_asset moving to a foreign contact/vendor is refused and changes nothing', $refused($alert, $out) && intval($one('SELECT asset_contact_id FROM assets WHERE asset_id=1')) === 0 && intval($one('SELECT asset_vendor_id FROM assets WHERE asset_id=1')) === 0);
$m->query("UPDATE assets SET asset_contact_id = 2 WHERE asset_id = 1");   // a LEGACY cross-client link
[$out, $alert] = runPostHandler('asset.php', 1, ['contact' => 2, 'name' => 'AssetAlphaRenamed'] + $assetPost);
$ok('edit_asset: an unchanged legacy contact link may be saved back (record stays editable)', !str_contains($alert, 'does not belong') && $one('SELECT asset_name FROM assets WHERE asset_id=1') === 'AssetAlphaRenamed');
$m->query("UPDATE assets SET asset_contact_id = 0 WHERE asset_id = 1");

$swPost = ['client_id' => 1, 'name' => 'SwNew', 'version' => '', 'description' => '', 'type' => '', 'license_type' => '', 'notes' => '', 'key' => '', 'seats' => 1, 'purchase_reference' => '', 'purchase' => '', 'expire' => ''];
[$out, $alert] = runPostHandler('software.php', 1, ['add_software' => 1, 'vendor' => 2, 'assets' => [2], 'contacts' => [2]] + $swPost);
$ok('add_software with a foreign vendor/asset/contact: refused, nothing stored', $refused($alert, $out) && $cnt('software', "software_name='SwNew'") === 0 && $cnt('software_assets') === 0 && $cnt('software_contacts') === 0);
[$out, $alert] = runPostHandler('software.php', 1, ['edit_software' => 1, 'software_id' => 1, 'assets' => [2]] + $swPost);
$ok('edit_software with a foreign asset: refused, links untouched', $refused($alert, $out) && $cnt('software_assets') === 0);
[$out, $alert] = runPostHandler('software.php', 1, ['edit_software' => 1, 'software_id' => 1, 'assets' => [1], 'contacts' => [1]] + $swPost);
$ok('edit_software with own asset/contact still works', $cnt('software_assets') === 1 && $cnt('software_contacts') === 1);

$crPost = ['client_id' => 1, 'name' => 'CrNew', 'description' => '', 'uri' => '', 'uri_2' => '', 'username' => 'u', 'password' => 'p', 'note' => ''];
[$out, $alert] = runPostHandler('credential.php', 1, ['add_credential' => 1, 'contact' => 2] + $crPost);
$ok('add_credential with a foreign contact: refused', $refused($alert, $out) && $cnt('credentials', "credential_name='CrNew'") === 0);
[$out, $alert] = runPostHandler('credential.php', 1, ['edit_credential' => 1, 'credential_id' => 11, 'contact' => 2] + $crPost);
$ok('edit_credential changing to a foreign contact: refused', $refused($alert, $out) && intval($one('SELECT credential_contact_id FROM credentials WHERE credential_id=11')) === 0);

[$out, $alert] = runPostHandler('recurring_ticket.php', 1, ['add_recurring_ticket' => 1, 'client_id' => 1, 'subject' => 'RT', 'priority' => 'Low', 'details' => 'd', 'frequency' => 'monthly', 'start_date' => '2030-01-01', 'asset_id' => 2, 'contact_id' => 2, 'additional_assets' => [2]]);
$ok('add_recurring_ticket with a foreign asset/contact: refused', $refused($alert, $out) && $cnt('recurring_tickets') === 0 && $cnt('recurring_ticket_assets') === 0);
[$out, $alert] = runPostHandler('recurring_ticket.php', 1, ['add_recurring_ticket' => 1, 'client_id' => 1, 'subject' => 'RT', 'priority' => 'Low', 'details' => 'd', 'frequency' => 'monthly', 'start_date' => '2030-01-01', 'asset_id' => 1, 'contact_id' => 1, 'additional_assets' => [1]]);
$ok('add_recurring_ticket with own asset/contact still works', $cnt('recurring_tickets') === 1 && $cnt('recurring_ticket_assets') === 1);
[$out, $alert] = runPostHandler('rack.php', 1, ['add_rack_unit' => 1, 'rack_id' => 1, 'name' => 'dev', 'unit_start' => 1, 'unit_end' => 2, 'asset' => 2]);
$ok('add_rack_unit with a foreign asset: refused', $refused($alert, $out) && $cnt('rack_units') === 0);
[$out, $alert] = runPostHandler('printer.php', 1, ['add_printer' => 1, 'client_id' => 1, 'name' => 'P', 'ip_address' => '', 'location_id' => 2, 'physical_location' => '', 'model' => '', 'serial_number' => '', 'mac_address' => '', 'notes' => '']);
$ok('add_printer with a foreign location: refused', $refused($alert, $out) && $cnt('printers') === 0);
[$out, $alert] = runPostHandler('network.php', 1, ['add_network' => 1, 'client_id' => 1, 'name' => 'N', 'description' => '', 'vlan' => 1, 'network' => '10.1.0.0/24', 'gateway' => '10.1.0.1', 'primary_dns' => '', 'secondary_dns' => '', 'dhcp_range' => '', 'notes' => '', 'location' => 2]);
$ok('add_network with a foreign location: refused', $refused($alert, $out) && $cnt('networks') === 2);
[$out, $alert] = runPostHandler('domain.php', 1, ['add_domain' => 1, 'client_id' => 1, 'name' => 'new.test', 'description' => '', 'registrar' => 2, 'dnshost' => 0, 'webhost' => 0, 'mailhost' => 0, 'expire' => '', 'notes' => '']);
$ok('add_domain with a foreign registrar vendor: refused', $refused($alert, $out) && $cnt('domains') === 2);

// ---- 2. unlink handlers: a wrong pair of ids changes nothing and writes no audit entry
$m->query("UPDATE assets SET asset_contact_id = 1 WHERE asset_id = 1");
$before = $cnt('logs');
[$out, $alert] = runPostHandler('contact.php', 1, [], ['unlink_asset_from_contact' => 1, 'asset_id' => 1, 'contact_id' => 99]);
$ok('unlink with ids that match no link: no audit entry and no success message', $cnt('logs') === $before && str_contains($alert, 'No such link') && intval($one('SELECT asset_contact_id FROM assets WHERE asset_id=1')) === 1);
[$out, $alert] = runPostHandler('contact.php', 1, [], ['unlink_asset_from_contact' => 1, 'asset_id' => 1, 'contact_id' => 1]);
$ok('unlink with the real pair still works and is logged', intval($one('SELECT asset_contact_id FROM assets WHERE asset_id=1')) === 0 && $cnt('logs') === $before + 1);

// ---- 3. rmm_sync assign_client scans credential_asset_id, rack units, tickets, recurring tickets
$rs = $f('agent/post/rmm_sync.php');
foreach (['credentials', 'credential_asset_id', 'rack_units', 'unit_asset_id', 'tickets', 'ticket_asset_id', 'recurring_tickets', 'recurring_ticket_asset_id', "'ticket_assets'", "'recurring_ticket_assets'"] as $needle) {
    $ok("rmm_sync link scan mentions $needle", str_contains($rs, $needle));
}
$db = $f('db.sql');
$ok('the tables/columns scanned exist', preg_match('/CREATE TABLE `rack_units`.*?`unit_asset_id`/s', $db) === 1 && preg_match('/CREATE TABLE `recurring_ticket_assets`.*?`asset_id`/s', $db) === 1);

// ---- 4. portal contact edit: an apostrophe e-mail is not an e-mail change
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status,user_auth_method,user_oidc_issuer,user_oidc_subject) VALUES (50,'Pat','pat.o\\'brien@example.com','x',1,2,1,'oidc','https://idp.example','sub-1')");
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_email,contact_client_id,contact_user_id) VALUES (50,'Pat','pat.o\\'brien@example.com',1,50)");
runPostHandler('contact.php', 1, ['edit_contact' => 1, 'contact_id' => 50, 'name' => 'Pat', 'title' => 'New title', 'department' => '', 'phone_country_code' => '', 'phone' => '', 'extension' => '', 'mobile_country_code' => '', 'mobile' => '', 'email' => "pat.o'brien@example.com", 'notes' => '', 'pin' => '', 'auth_method' => 'oidc', 'location' => 0, 'contact_password' => '']);
$ok('editing a portal contact whose e-mail has an apostrophe keeps its OIDC link', $one('SELECT user_oidc_subject FROM users WHERE user_id=50') === 'sub-1');
runPostHandler('contact.php', 1, ['edit_contact' => 1, 'contact_id' => 50, 'name' => 'Pat', 'title' => 'New title', 'department' => '', 'phone_country_code' => '', 'phone' => '', 'extension' => '', 'mobile_country_code' => '', 'mobile' => '', 'email' => 'someone.else@example.com', 'notes' => '', 'pin' => '', 'auth_method' => 'oidc', 'location' => 0, 'contact_password' => '']);
$ok('... while a REAL e-mail change still clears the binding', $one('SELECT user_oidc_subject FROM users WHERE user_id=50') === null);

// ---- 5. net_guards: loopback refusal covers embedded-IPv4 forms
require_once $root . '/includes/net_guards.php';
foreach (['64:ff9b::7f00:1', '::127.0.0.1', '2002:7f00:1::1', '::ffff:127.0.0.1', '127.0.0.9', '::1'] as $ip) { $ok("rivetOutboundIsLoopback($ip)", rivetOutboundIsLoopback($ip)); }
foreach (['8.8.8.8', '2001:4860:4860::8888', '10.0.0.5', '64:ff9b::808:808'] as $ip) { $ok("rivetOutboundIsLoopback($ip) is false", !rivetOutboundIsLoopback($ip)); }

// ---- 6. product stock note, restore lock/refusal, mail verdicts, cc note
$ok('remove_product_stock strips markup from the note', str_contains($f('agent/post/product.php'), "trim(strip_tags((string) (\$_POST['note'] ?? '')))"));
$cr = $f('admin/post/credential_restore.php');
$ok('credential restore lock name is per database', !str_contains($cr, "GET_LOCK('rivet_credential_restore'") && str_contains($cr, "CONCAT('rivet_credential_restore:', LEFT(MD5(DATABASE()), 10))"));
define('FROM_POST_HANDLER', 1);
require_once $root . '/admin/post/credential_restore.php';
[$c, $ins, $rej] = credentialRestoreExtractTable(["CREATE TABLE `credentials` (", "  `a` int(11),", ") ENGINE=InnoDB;", "INSERT INTO `credentials` VALUES", "(1,'x'),", "INSERT INTO `credentials` VALUES (2,'y');"], 'credentials');
$ok('restore extraction counts INSERT statements it could not read (multi-line VALUES) instead of silently dropping them', $rej === 1 && count($ins) === 1);
$ok('restore handler refuses an upload with unreadable INSERTs', str_contains($cr, '$rejectedInserts > 0'));

// mail verdicts: one query for a whole page, same answers as the single-row helper
$m->query("INSERT INTO mail_requests (mail_request_id, mail_request_from_email, mail_request_reason) VALUES (1,'a@x.test',''),(2,'b@x.test',''),(3,'c@x.test','unverified_sender'),(4,'d@x.test','')");
$m->query("INSERT INTO mail_log (mail_log_mail_request_id, mail_log_detail) VALUES (1,'unproven: spf fail'),(2,'queued'),(2,'queued again')");
$GLOBALS['mysqli'] = $m;
require_once $root . '/functions.php';
$v = rivetMailRequestVerdicts($m, [['mail_request_id' => 1, 'mail_request_reason' => ''], ['mail_request_id' => 2, 'mail_request_reason' => ''], ['mail_request_id' => 3, 'mail_request_reason' => 'unverified_sender'], ['mail_request_id' => 4, 'mail_request_reason' => '']]);
ksort($v);
$ok('rivetMailRequestVerdicts: unproven / ok / unproven by reason / unrecorded', $v === [1 => 'unproven', 2 => 'ok', 3 => 'unproven', 4 => 'unrecorded']);
$ok('verdicts agree with the single-row helper', rivetMailRequestVerdict($m, 1, '') === 'unproven' && rivetMailRequestVerdict($m, 2, '') === 'ok' && rivetMailRequestVerdict($m, 4, '') === 'unrecorded');
$q = $f('agent/mail_requests.php');
$ok('agent mail queue shows the verdict badge from one batched query', str_contains($q, 'rivetMailRequestVerdicts(') && str_contains($f('functions.php'), 'mail_log_mail_request_id IN (') && str_contains($f('functions.php'), 'Not verified'));   // R6: one shared helper
$ok('agent mail-request view modal shows the verdict', str_contains($f('agent/modals/mail_request/mail_request_view.php'), 'rivetMailRequestVerdict(') );
$fn = $f('functions.php');
$ok('cc_dropped note no longer claims the verdict is not kept', !str_contains($fn, 'verification result is not kept with a held request'));

echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
