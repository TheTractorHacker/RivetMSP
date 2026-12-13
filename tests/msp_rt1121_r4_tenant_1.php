<?php
// Round 4, TENANT lane (red team 2026-11-21, reviewer's round-3 results). Real handlers in a scratch DB; each assertion failed on rt1121-r3.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r4_tenant_1.php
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
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'SupportW',0),(3,'ClientOnly',0),(4,'SalesW',0),(5,'KBOnly',0),(6,'SupNoClient',0),(7,'FinW',0),(8,'FinSup',0)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'Sup','s@x.test','x',2,1,1),(3,'CliOnly','co@x.test','x',3,1,1),(4,'Sales','sa@x.test','x',4,1,1),(5,'KB','kb@x.test','x',5,1,1),(6,'SupNC','snc@x.test','x',6,1,1),(7,'Fin','f@x.test','x',7,1,1)");
$m->query("INSERT INTO modules (module_id,module_name) VALUES (1,'module_client'),(2,'module_support'),(3,'module_credential'),(4,'module_sales'),(5,'module_financial'),(6,'module_kb')");
$grant = function (int $role, array $levels) use ($m) { foreach ($levels as $mod => $lvl) { $m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES ($role,$mod,$lvl)"); } };
$grant(2, [1 => 2, 2 => 2, 3 => 2]); $grant(3, [1 => 2]); $grant(4, [1 => 1, 4 => 2]); $grant(5, [6 => 2]); $grant(6, [2 => 2]); $grant(7, [1 => 1, 5 => 2]);
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_client_id) VALUES (1,'ContactAlpha',1),(2,'ContactBravoSECRET',2)");
$m->query("INSERT INTO assets (asset_id,asset_name,asset_client_id) VALUES (1,'AssetAlpha',1),(2,'AssetBravoSECRET',2),(3,'AssetArchived',1)");
$m->query("UPDATE assets SET asset_archived_at = NOW() WHERE asset_id = 3");
$m->query("INSERT INTO vendors (vendor_id,vendor_name,vendor_client_id) VALUES (1,'VendorAlpha',1),(2,'VendorBravoSECRET',2)");
$m->query("INSERT INTO files (file_id,file_name,file_client_id) VALUES (1,'FileAlpha',1),(2,'FileBravoSECRET',2)");
$m->query("INSERT INTO software (software_id,software_name,software_client_id) VALUES (1,'SoftAlpha',1),(2,'SoftBravoSECRET',2)");
$m->query("INSERT INTO services (service_id,service_name,service_client_id) VALUES (1,'SvcAlpha',1),(2,'SvcBravoSECRET',2)");
$m->query("INSERT INTO documents (document_id,document_name,document_client_id) VALUES (1,'DocAlpha',1)");
$m->query("INSERT INTO credentials (credential_id,credential_name,credential_client_id,credential_asset_id,credential_contact_id) VALUES (10,'CredA',1,3,0),(11,'CredA2',1,0,0)");

// ---- 1. MSP-TENANT-2 (r4): document.php / asset.php / file.php link handlers refuse another client's record BEFORE any name lookup
foreach ([
    ['link_contact_to_document', 'document.php', ['document_id' => 1, 'contact_id' => 2], 'contact_documents'],
    ['link_contact_to_document', 'document.php', ['document_id' => 1, 'contact_id' => 1], 'contact_documents', true],
    ['link_file_to_document', 'document.php', ['document_id' => 1, 'file_id' => 2], 'document_files'],
    ['link_vendor_to_document', 'document.php', ['document_id' => 1, 'vendor_id' => 2], 'vendor_documents'],
    ['link_asset_to_document', 'document.php', ['document_id' => 1, 'asset_id' => 2], 'asset_documents'],
    ['link_software_to_document', 'document.php', ['document_id' => 1, 'software_id' => 2], 'software_documents'],
    ['link_software_to_asset', 'asset.php', ['software_id' => 1, 'asset_id' => 2], 'software_assets'],
    ['link_service_to_asset', 'asset.php', ['service_id' => 1, 'asset_id' => 2], 'service_assets'],
    ['link_asset_to_file', 'asset.php', ['file_id' => 1, 'asset_id' => 2], 'asset_files'],
    ['link_asset_to_file', 'file.php', ['file_id' => 1, 'asset_id' => 2], 'asset_files'],
] as $t) {
    [$flag, $h, $post, $tbl] = $t; $legit = $t[4] ?? false;
    [$out, $alert] = runPostHandler($h, 1, [$flag => 1] + $post);
    $n = (int) $one("SELECT COUNT(*) FROM $tbl");
    if ($legit) {
        $ok("$h $flag: a same-client record still links", $n === 1 && !str_contains($alert, 'does not belong'));
        $m->query("DELETE FROM $tbl");
    } else {
        $ok("$h $flag: a record of another client is refused, no row stored, no foreign name echoed", $n === 0 && !str_contains($out, 'SECRET') && str_contains($alert, 'does not belong'));
    }
}
// the credential link keeps its own check (asset of another client) and also never names it
[$out, $alert] = runPostHandler('asset.php', 1, ['link_asset_to_credential' => 1, 'credential_id' => 11, 'asset_id' => 2]);
$ok('link_asset_to_credential: another client\'s asset is refused without its name', intval($one('SELECT credential_asset_id FROM credentials WHERE credential_id = 11')) === 0 && !str_contains($out, 'SECRET'));
$ok('includes/same_client.php knows file, software and service', str_contains($f('includes/same_client.php'), "'file'        => ['files'") && str_contains($f('includes/same_client.php'), "'software'    => ['software'") && str_contains($f('includes/same_client.php'), "'service'     => ['services'"));

// ---- 2. unlink keeps working for a legacy cross-client link row, never names the foreign record, and only touches the row it names
$m->query("INSERT INTO document_files (document_id, file_id) VALUES (1, 2)");
$m->query("INSERT INTO contact_documents (document_id, contact_id) VALUES (1, 2)");
[$out, $alert] = runPostHandler('document.php', 1, [], ['unlink_file_from_document' => 1, 'document_id' => 1, 'file_id' => 2]);
$ok('unlink_file_from_document removes a legacy cross-client link without echoing the file name', (int) $one('SELECT COUNT(*) FROM document_files') === 0 && !str_contains($out, 'SECRET'));
[$out, $alert] = runPostHandler('document.php', 1, [], ['unlink_contact_from_document' => 1, 'document_id' => 1, 'contact_id' => 2]);
$ok('unlink_contact_from_document likewise', (int) $one('SELECT COUNT(*) FROM contact_documents') === 0 && !str_contains($out, 'SECRET'));
$m->query("UPDATE assets SET asset_contact_id = 2 WHERE asset_id = 1");
[$out] = runPostHandler('contact.php', 1, [], ['unlink_asset_from_contact' => 1, 'asset_id' => 1, 'contact_id' => 1]);
$ok('unlink_asset_from_contact with a DIFFERENT contact id leaves the asset link alone', intval($one('SELECT asset_contact_id FROM assets WHERE asset_id = 1')) === 2);
[$out, $alert] = runPostHandler('contact.php', 1, [], ['unlink_asset_from_contact' => 1, 'asset_id' => 1, 'contact_id' => 2]);
$ok('unlink_asset_from_contact clears a legacy cross-client contact link (admin) without naming the contact', intval($one('SELECT asset_contact_id FROM assets WHERE asset_id = 1')) === 0 && !str_contains($out, 'SECRET'));
$m->query("UPDATE credentials SET credential_contact_id = 2 WHERE credential_id = 11");
runPostHandler('contact.php', 1, [], ['unlink_credential_from_contact' => 1, 'credential_id' => 11, 'contact_id' => 1]);
$ok('unlink_credential_from_contact is scoped to the named contact', intval($one('SELECT credential_contact_id FROM credentials WHERE credential_id = 11')) === 2);
runPostHandler('contact.php', 1, [], ['unlink_credential_from_contact' => 1, 'credential_id' => 11, 'contact_id' => 2]);
$ok('... and removes the legacy link when the ids match', intval($one('SELECT credential_contact_id FROM credentials WHERE credential_id = 11')) === 0);
$m->query("UPDATE credentials SET credential_asset_id = 1 WHERE credential_id = 11");
runPostHandler('asset.php', 1, [], ['unlink_credential_from_asset' => 1, 'credential_id' => 11, 'asset_id' => 2]);
$ok('unlink_credential_from_asset is scoped to the named asset', intval($one('SELECT credential_asset_id FROM credentials WHERE credential_id = 11')) === 1);
$m->query("UPDATE credentials SET credential_asset_id = 0 WHERE credential_id = 11");

// ---- 3. vendors are module_support data in the Link picker / linked-records list
require_once $root . '/src/Links/EntityTypes.php';
require_once $root . '/src/Links/LinkActor.php';
$spec = \RivetMSP\Links\EntityTypes::spec('vendor');
$ok('EntityTypes: vendor read needs module_support only', $spec['modules'] === ['module_support']);
$mk = fn (array $lv) => new \RivetMSP\Links\LinkActor(9, false, $lv, null);
$ok('LinkActor: client / sales / financial roles cannot read vendors, a support role can', !$mk(['module_client' => 2])->canRead('vendor') && !$mk(['module_financial' => 2])->canRead('vendor') && $mk(['module_support' => 1])->canRead('vendor'));

// ---- 4. global search + live search: clients and contacts need module_client
foreach (['agent/global_search.php' => ['$sql_clients', '$sql_contacts'], 'agent/ajax.php' => ['// Clients', '// Contacts']] as $file => $marks) {
    $s = $f($file);
    foreach ($marks as $mk2) {
        $i = strpos($s, $mk2); $j = strpos($s, 'LIMIT 5', (int) $i);
        $ok("$file: the " . trim($mk2, '$/ ') . " query carries \$gs_deny_client", $i !== false && $j !== false && str_contains(substr($s, $i, $j - $i), '$gs_deny_client'));
    }
    $ok("$file defines \$gs_deny_client from module_client", (bool) preg_match('/\$gs_deny_client = searchModuleDeny\(lookupUserPermission\([\'"]module_client[\'"]\)\)/', $s));
}

// ---- 5. real 403 for the remaining module_support pages
foreach (['assets', 'networks', 'software', 'domains', 'certificates', 'racks', 'printers', 'network_drives', 'ticket', 'projects', 'problems', 'changes', 'recurring_tickets', 'csat', 'structured_docs'] as $pg) {
    $s = $f("agent/$pg.php"); $a = strpos($s, "\$page_required_module = 'module_support';"); $b = strpos($s, 'includes/inc_all');
    $ok("$pg.php declares module_support before its layout include", $a !== false && $b !== false && $a < $b);
}
$cd = $f('agent/contact_details.php');
$ok('contact_details.php: every unlink link is shown only to a role that can run the handler', preg_match_all('/<\?php if \([^\n]*lookupUserPermission\("module_(?:support|credential)"\) >= 2\) \{[^\n]*\?>\s*(?:<div class="dropdown-divider"><\/div>\s*)?<a [^>]*unlink_/s', $cd) >= 6);

// ---- 6. client-overview activity feed: Payment Provider rows (saved-payment-method delete, logged against a client) are finance rows
$src = $f('functions.php');
$ok("the activity allow-list maps 'Payment Provider' to module_financial", (bool) preg_match("/'module_financial'\s*=>\s*\[[^\]]*'Payment Provider'/", $src));

// ---- 7. opportunity: the 'contact was cleared' warning survives to the user
$m->query("INSERT INTO opportunities (opportunity_id, opportunity_name, opportunity_client_id, opportunity_contact_id, opportunity_stage, opportunity_status) VALUES (50,'Legacy',NULL,1,'Qualification','Open')");
[$out, $alert] = runPostHandler('opportunity.php', 4, ['edit_opportunity' => 1, 'opportunity_id' => 50, 'name' => 'Legacy renamed', 'client_id' => 0, 'contact_id' => 1, 'stage' => 'Qualification']);
$ok('edit of a legacy opportunity: ONE final flash that says the contact was cleared', $one('SELECT opportunity_contact_id FROM opportunities WHERE opportunity_id = 50') === null && str_contains($alert, 'contact was cleared') && str_contains($alert, 'Legacy renamed'));

// ---- 8. portal contact e-mail change drops a generic OIDC identity link too
require_once $root . '/includes/security_policy.php';
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status,user_auth_method,user_oidc_issuer,user_oidc_subject) VALUES (20,'Jane','jane@b.test','x',0,2,1,'oidc','https://idp.example','sub-jane')");
secPortalEntraUnbind($m, 20, 'oidc');
$ok('(unchanged) method oidc and no e-mail change: the generic OIDC link is kept', $one('SELECT user_oidc_subject FROM users WHERE user_id = 20') === 'sub-jane');
secPortalEntraUnbind($m, 20, 'oidc', true);
$ok('method oidc but the e-mail changed: issuer and subject are cleared', $one('SELECT user_oidc_subject FROM users WHERE user_id = 20') === null && $one('SELECT user_oidc_issuer FROM users WHERE user_id = 20') === null);
$ok('both portal edit paths pass the e-mail change', str_contains($f('agent/post/contact.php'), "strcasecmp((string) \$contact_before['user_email'], \$email_cmp) !== 0);") && str_contains($f('client/post.php'), "email_changed"));

// ---- 9. stock can be removed again (and never below zero)
$m->query("INSERT INTO products (product_id, product_name, product_type) VALUES (1,'Widget','product')");
$m->query("INSERT INTO product_stock (stock_product_id, stock_qty, stock_note) VALUES (1, 100, 'typo')");
[$out, $alert] = runPostHandler('product.php', 4, ['remove_product_stock' => 1, 'product_id' => 1, 'qty' => 90, 'note' => 'miscount']);
$ok('remove_product_stock lowers stock by the quantity with a note', floatval($one('SELECT SUM(stock_qty) FROM product_stock WHERE stock_product_id = 1')) === 10.0 && str_contains((string) $one("SELECT stock_note FROM product_stock WHERE stock_qty < 0 LIMIT 1"), 'miscount'));
[$out, $alert] = runPostHandler('product.php', 4, ['remove_product_stock' => 1, 'product_id' => 1, 'qty' => 11, 'note' => 'too many']);
$ok('... refused below zero', floatval($one('SELECT SUM(stock_qty) FROM product_stock WHERE stock_product_id = 1')) === 10.0 && str_contains($alert, 'Not enough stock'));
runPostHandler('product.php', 4, ['remove_product_stock' => 1, 'product_id' => 1, 'qty' => 1, 'note' => '']);
runPostHandler('product.php', 4, ['remove_product_stock' => 1, 'product_id' => 1, 'qty' => -5, 'note' => 'neg']);
$ok('... a missing reason or a negative quantity changes nothing', floatval($one('SELECT SUM(stock_qty) FROM product_stock WHERE stock_product_id = 1')) === 10.0);
runPostHandler('product.php', 3, ['remove_product_stock' => 1, 'product_id' => 1, 'qty' => 1, 'note' => 'x']);
$ok('... needs module_sales write', floatval($one('SELECT SUM(stock_qty) FROM product_stock WHERE stock_product_id = 1')) === 10.0);

// ---- 10. a credential linked to an archived asset can be detached
$base = ['edit_credential' => 1, 'credential_id' => 10, 'name' => 'CredA', 'description' => '', 'uri' => '', 'uri_2' => '', 'username' => 'u', 'password' => 'p', 'note' => '', 'contact' => ''];
runPostHandler('credential.php', 1, $base + ['asset' => 0]);
$ok('asset=0 detaches a credential from its archived asset', intval($one('SELECT credential_asset_id FROM credentials WHERE credential_id = 10')) === 0);
$m->query('UPDATE credentials SET credential_asset_id = 3 WHERE credential_id = 10');
runPostHandler('credential.php', 1, $base);
$ok('a form that does not post the asset field keeps the stored link', intval($one('SELECT credential_asset_id FROM credentials WHERE credential_id = 10')) === 3);
$mod = $f('agent/modals/credential/credential_edit.php');
$ok('credential_edit lists the linked asset even when archived', str_contains($mod, 'asset_archived_at IS NULL OR asset_id = $credential_asset_id') && str_contains($mod, "' (archived)'"));

// ---- 11. credential restore upload: one at a time
$cr = $f('admin/post/credential_restore.php');
$lock = strpos($cr, "GET_LOCK(CONCAT('rivet_credential_restore:', LEFT(MD5(DATABASE()), 10)), 0)"); $first = strpos($cr, 'DROP TABLE IF EXISTS `$new`');
$ok('the upload takes a named lock before it touches any *_new table', $lock !== false && $first !== false && $lock < $first);
$ok('the lock is released on the success and the failure path', substr_count($cr, "RELEASE_LOCK(CONCAT('rivet_credential_restore:', LEFT(MD5(DATABASE()), 10)))") >= 2);
// RT1121-R6: the assertion used to probe the retired name 'rivet_credential_restore' (always true, whatever the handler does). It now uses the exact
// per-database lock expression the handler contains (read from its source), held on a second connection: the same database is refused, another database is not.
preg_match("/GET_LOCK\\((CONCAT\\('rivet_credential_restore:', LEFT\\(MD5\\(DATABASE\\(\\)\\), 10\\))\\), 0\\)/", $cr, $lm);
$lockExpr = $lm[1] ?? "'rivet_credential_restore'";
$ok('the handler lock is named per database (not the retired global name)', $lockExpr !== "'rivet_credential_restore'" && str_contains($lockExpr, 'DATABASE()'));
$m2 = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m2->query("SELECT GET_LOCK($lockExpr), 0)");
$ok('a second upload in the same database is refused while the first holds the per-database lock', intval($one("SELECT GET_LOCK($lockExpr), 0)")) === 0);
$otherDb = "CONCAT('rivet_credential_restore:', LEFT(MD5('some_other_database'), 10))";
$ok('an upload for a different database is not blocked', intval($one("SELECT GET_LOCK($otherDb, 0)")) === 1);
$m2->close();

echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
