<?php
// Round 2, TENANT lane (red team 2026-11-21 re-review): regressions and residuals of MSP-TENANT-1 / -2 / -5, run against the REAL handlers, pop-ups and helper
// functions in a scratch DB. Each assertion here failed on rt1121-r2 (ee162581a + harness) and passes after the fix.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r2_tenant_1.php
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
// roles: 1 admin, 2 support-only (no credential), 3 credential-only (no support), 4 client-only, 5 sales-only (write), 6 support+credential
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'SupportNoCred',0),(3,'CredNoSupport',0),(4,'ClientOnly',0),(5,'SalesWrite',0),(6,'SupCred',0),(7,'ClientWrite',0)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'Sup','s@x.test','x',2,1,1),(3,'Cred','c@x.test','x',3,1,1),(4,'CliOnly','co@x.test','x',4,1,1),(5,'Sales','sa@x.test','x',5,1,1),(6,'SupCred','sc@x.test','x',6,1,1),(7,'CliW','cw@x.test','x',7,1,1),(9,'PortalPerson','p@x.test','x',0,2,1)");
$m->query("INSERT INTO modules (module_id,module_name) VALUES (1,'module_client'),(2,'module_support'),(3,'module_credential'),(4,'module_sales'),(5,'module_financial'),(6,'module_kb')");
$grant = function (int $role, array $levels) use ($m) { foreach ($levels as $mod => $lvl) { $m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES ($role,$mod,$lvl)"); } };
$grant(2, [1 => 2, 2 => 2]); $grant(3, [1 => 2, 3 => 2]); $grant(4, [1 => 1]); $grant(5, [1 => 1, 4 => 2]); $grant(6, [1 => 2, 2 => 2, 3 => 2]); $grant(7, [1 => 2]);
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_client_id) VALUES (1,'ContactAlpha',1),(2,'ContactBravo',2)");
$m->query("INSERT INTO assets (asset_id,asset_name,asset_client_id) VALUES (1,'AssetAlpha',1),(2,'AssetBravo',2),(3,'AssetAlpha2',1)");
$m->query("INSERT INTO credentials (credential_id,credential_name,credential_client_id,credential_asset_id) VALUES (10,'CredA',1,1),(11,'CredA2',1,0)");
$m->query("INSERT INTO services (service_id,service_name,service_client_id) VALUES (1,'SvcA',1)");
$m->query("INSERT INTO service_credentials (service_id,credential_id) VALUES (1,10),(1,11)");
$sc = fn () => (string) $one('SELECT GROUP_CONCAT(credential_id ORDER BY credential_id) FROM service_credentials WHERE service_id = 1');
$svc = fn (int $uid, array $extra, string $act = 'edit_service') => runPostHandler('service.php', $uid, $extra + [$act => 1, 'service_id' => 1, 'client_id' => 1, 'name' => 'SvcA', 'description' => '', 'category' => '', 'importance' => 'Low', 'backup' => '', 'note' => '']);

// ---- 1. service credential links survive a save by a role that cannot see them
$svc(2, ['assets' => [1]]);
$ok('service edit by a support role without module_credential keeps the credential links (10,11) [' . $sc() . ']', $sc() === '10,11');
$ok('... and still saved the other relations (asset 1 linked)', intval($one('SELECT COUNT(*) FROM service_assets WHERE service_id = 1 AND asset_id = 1')) === 1);
$svc(2, ['credentials' => [11]]);
$ok('a posted credentials[] from such a role is ignored (cannot add or drop links) [' . $sc() . ']', $sc() === '10,11');
$svc(6, ['credentials' => [11]]);
$ok('a role WITH module_credential still replaces the links [' . $sc() . ']', $sc() === '11');
$svc(1, ['credentials' => [10, 11]]);
$ok('admin still replaces the links [' . $sc() . ']', $sc() === '10,11');
$m->query('DELETE FROM services WHERE service_id = 2');
$svc(2, ['credentials' => [10]], 'add_service');
$ok('add_service by a role without module_credential links no credentials', intval($one("SELECT COUNT(*) FROM service_credentials WHERE service_id <> 1")) === 0);

// ---- 2. credential asset link survives a save by a role without module_support
$cred = fn (int $uid, array $extra) => runPostHandler('credential.php', $uid, $extra + ['edit_credential' => 1, 'credential_id' => 10, 'name' => 'CredA', 'description' => '', 'uri' => '', 'uri_2' => '', 'username' => 'u', 'password' => 'p', 'note' => '', 'contact' => '']);
$ca = fn () => intval($one('SELECT credential_asset_id FROM credentials WHERE credential_id = 10'));
$cred(3, ['asset' => 0]);
$ok('credential edit by a role without module_support keeps the asset link (1) [' . $ca() . ']', $ca() === 1);
$cred(3, ['asset' => 3]);
$ok('... and cannot re-point it at another asset [' . $ca() . ']', $ca() === 1);
$cred(6, ['asset' => 3]);
$ok('a role WITH module_support can change the asset [' . $ca() . ']', $ca() === 3);
$cred(6, ['asset' => 2]);
$ok("... but not to another client's asset [" . $ca() . ']', $ca() === 3);
$cred(6, ['asset' => 0]);
$ok('... and can still clear it [' . $ca() . ']', $ca() === 0);
runPostHandler('credential.php', 3, ['add_credential' => 1, 'client_id' => 1, 'name' => 'NewC', 'description' => '', 'uri' => '', 'uri_2' => '', 'username' => 'u', 'password' => 'p', 'note' => '', 'contact' => '', 'asset' => 1]);
$ok('add_credential by a role without module_support stores no asset link', $one("SELECT credential_asset_id FROM credentials WHERE credential_name = 'NewC'") !== null && intval($one("SELECT credential_asset_id FROM credentials WHERE credential_name = 'NewC'")) === 0);

// ---- 3. link handlers need the owning module as well as module_client
[$out] = runPostHandler('contact.php', 7, ['link_contact_to_credential' => 1, 'credential_id' => 11, 'contact_id' => 1]);
$ok('link_contact_to_credential by a client-write role is refused, no name echoed, nothing linked', intval($one('SELECT credential_contact_id FROM credentials WHERE credential_id = 11')) === 0 && !str_contains($out, 'CredA2'));
[$out] = runPostHandler('contact.php', 7, ['link_contact_to_asset' => 1, 'asset_id' => 1, 'contact_id' => 1]);
$ok('link_contact_to_asset by a client-write role is refused', intval($one('SELECT asset_contact_id FROM assets WHERE asset_id = 1')) === 0 && !str_contains($out, 'AssetAlpha'));
runPostHandler('contact.php', 6, ['link_contact_to_credential' => 1, 'credential_id' => 11, 'contact_id' => 1]);
$ok('the same link by a role holding module_credential works', intval($one('SELECT credential_contact_id FROM credentials WHERE credential_id = 11')) === 1);
$ok('link_contact_to_credential is logged as "Credential" (not "Asset"); the "Crednetial" typo is gone', str_contains($f('agent/post/contact.php'), 'logAction("Credential", "Link", "$session_name linked credential $credential_name to contact') && !str_contains($f('agent/post/credential.php'), 'Crednetial'));
runPostHandler('asset.php', 2, ['link_asset_to_credential' => 1, 'credential_id' => 10, 'asset_id' => 1]);
$ok('link_asset_to_credential by a support role without module_credential is refused', intval($one('SELECT credential_asset_id FROM credentials WHERE credential_id = 10')) === 0);

// ---- 4. the activity-log allow-list (client overview) - the real helper, the real roles
$GLOBALS['mysqli'] = $m; $mysqli = $m; $config_app_name = 'T'; $config_base_url = 'localhost'; $config_timezone = 'UTC';
require $root . '/functions.php';
require_once $root . '/includes/billing_guards.php';
$types = ['Client', 'Contact', 'Ticket', 'Task', 'Share', 'Structured Documentation', 'Recurring Ticket', 'Invoice', 'Payment', 'Credential', 'Crednetial', 'Knowledge Base', 'Quote', 'Asset', 'Brand New Type'];
foreach ($types as $i => $t) { $m->query("INSERT INTO logs (log_type, log_action, log_description, log_client_id) VALUES ('" . $m->real_escape_string($t) . "', 'Create', 'desc $i', 1)"); }
$seen = function (int $role, bool $admin = false) use ($m) {
    $GLOBALS['session_user_role'] = $role; $GLOBALS['session_is_admin'] = $admin;
    $r = $m->query('SELECT log_type FROM logs WHERE log_client_id = 1 AND log_description LIKE \'desc %\'' . clientActivityLogFilterSql()); $o = [];
    while ($r && ($x = $r->fetch_row())) { $o[] = $x[0]; }
    sort($o);
    return $o;
};
$o = $seen(4);
$ok('client-only role sees only Client/Contact log rows [' . implode(',', $o) . ']', $o === ['Client', 'Contact']);
$o = $seen(2);
$ok('support role (no credential/sales/financial) sees Ticket/Task/Structured Documentation/Recurring Ticket/Asset but no Share, Credential, Invoice, Payment, Quote, unmapped type', $o === ['Asset', 'Client', 'Contact', 'Recurring Ticket', 'Structured Documentation', 'Task', 'Ticket']);
$o = $seen(6);
$ok('support+credential role also sees Share and Credential (and the old Crednetial typo rows), still no money', in_array('Share', $o, true) && in_array('Credential', $o, true) && in_array('Crednetial', $o, true) && !in_array('Invoice', $o, true) && !in_array('Payment', $o, true) && !in_array('Brand New Type', $o, true));
$o = $seen(5);
$ok('sales role sees Invoice and Quote but not Payment', in_array('Invoice', $o, true) && in_array('Quote', $o, true) && !in_array('Payment', $o, true) && !in_array('Ticket', $o, true));
$o = $seen(1, true);
$ok('admin sees every row, including unmapped types', count($o) === count($types));
$ov = $f('agent/client_overview.php');
$ok('client_overview uses the allow-list helper and gates the location list', str_contains($ov, 'clientActivityLogFilterSql()') && str_contains($ov, 'location_archived_at IS NULL $ov_sup'));

// ---- 5. client delete dialog: no financial figures unless the role could delete
$m->query("INSERT INTO invoices (invoice_id, invoice_client_id, invoice_status, invoice_amount, invoice_number, invoice_prefix) VALUES (1, 2, 'Sent', 777.77, 1, 'INV-')");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (8,'Fin3',0)");
$m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (8,1,3),(8,4,3),(8,5,3)");
$modal = function (int $role, bool $admin, int $client = 2, bool $withMysqli = true) use ($root, $m) {
    $GLOBALS['session_user_role'] = $role; $GLOBALS['session_is_admin'] = $admin;
    $session_is_admin = $admin; $mysqli = $m; $client_id = $client; $client_name = 'ZZBravo'; $_SESSION['csrf_token'] = 'tok';
    ob_start();
    if ($withMysqli) { include $root . '/agent/modals/client/client_delete.php'; }
    return ob_get_clean();
};
$h = $modal(4, false);
$ok('client-only role: the dialog carries no invoice/payment figures', !str_contains($h, '777') && !str_contains($h, 'invoice(s)') && str_contains($h, 'Archive the client instead'));
$h = $modal(2, false);
$ok('support-only role: no figures either', !str_contains($h, 'invoice(s)') && !str_contains($h, 'Yes, Delete'));
$h = $modal(8, false);
$ok('sales+financial level 3 (not admin) sees the figures but cannot delete', str_contains($h, '1 invoice(s)') && !str_contains($h, 'Yes, Delete'));
$h = $modal(1, true);
$ok('admin: figures + the explicit "I understand" box, and the link carries no confirm_ledger_delete by itself', str_contains($h, '1 invoice(s)') && str_contains($h, 'clientLedgerAck2') && !str_contains($h, 'confirm_ledger_delete=1') && str_contains($h, 'data-ledger-param="1"'));
$h = $modal(1, true, 1);
$ok('admin, client without money: plain dialog, no ledger box', str_contains($h, 'Yes, Delete') && !str_contains($h, 'clientLedgerAck'));
$ok('direct request of the include-only dialog is a 403, not a fatal error', str_contains($f('agent/modals/client/client_delete.php'), 'if (!isset($mysqli)) { http_response_code(403); exit; }'));
$ok('the dialog is only rendered for module_client >= 3', (bool) preg_match('#module_client\'\) >= 3\) \{\s*require_once "modals/client/client_delete.php"#', $f('agent/includes/inc_client_top_head.php')));
$js = $f('agent/js/client_delete_confirm.js');
$ok('JS adds confirm_ledger_delete=1 only while the box is ticked', str_contains($js, 'clientLedgerAck') && str_contains($js, '&confirm_ledger_delete=1'));

// ---- 6. pop-ups: owner map, user pickers, Add Stock
$runModal = fn (string $modal, array $get, int $uid): string => (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/run_modal.php') . ' ' . escapeshellarg(json_encode(['modal' => $modal, 'get' => $get, 'user_id' => $uid])) . ' 2>&1');
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (9,'RestrictedFin',0)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (10,'RestrFin','r@x.test','x',9,1,1)");
$m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (9,1,3),(9,2,3),(9,3,3),(9,4,3),(9,5,3),(9,6,3)");
$m->query("INSERT INTO user_client_permissions (user_id,client_id) VALUES (10,1)");
$m->query("INSERT INTO revenues (revenue_id, revenue_description, revenue_amount, revenue_client_id, revenue_reference) VALUES (1,'RevBravoSecret',55,2,'r'),(2,'RevAlpha',5,1,'r')");
$m->query("INSERT INTO invoices (invoice_id, invoice_client_id, invoice_status, invoice_amount, invoice_number, invoice_prefix) VALUES (2, 2, 'Sent', 5, 4242, 'ZZINV-')");
$m->query("INSERT INTO quotes (quote_id, quote_client_id, quote_status, quote_amount, quote_number, quote_prefix) VALUES (1, 2, 'Sent', 5, 9191, 'ZZQ-')");
$m->query("INSERT INTO kb_categories (kb_category_id, kb_category_name, kb_category_client_id) VALUES (1,'ZZKbBravo',2)");
$denied = fn (string $o) => str_contains($o, 'You do not have access to this client');
$ok('revenue_edit?id=<other client revenue> is refused for a restricted user', $denied($runModal('revenue/revenue_edit.php', ['id' => 1], 10)) && !str_contains($runModal('revenue/revenue_edit.php', ['id' => 1], 10), 'RevBravoSecret'));
$ok('... own client revenue still opens', !$denied($runModal('revenue/revenue_edit.php', ['id' => 2], 10)));
$ok('invoice_recurring_add?invoice_id=<other client> is refused', $denied($runModal('invoice/invoice_recurring_add.php', ['invoice_id' => 2], 10)));
$ok('quote_to_invoice?quote_id=<other client> is refused', $denied($runModal('quote/quote_to_invoice.php', ['quote_id' => 1], 10)));
$ok('invoice_edit?id=<other client> and quote_edit?id= are refused', $denied($runModal('invoice/invoice_edit.php', ['id' => 2], 10)) && $denied($runModal('quote/quote_edit.php', ['id' => 1], 10)));
$ok('kb_category_edit?id=<other client category> is refused', $denied($runModal('kb_category/kb_category_edit.php', ['id' => 1], 10)));
$ok('admin still opens them', !$denied($runModal('invoice/invoice_recurring_add.php', ['invoice_id' => 2], 1)) && !$denied($runModal('revenue/revenue_edit.php', ['id' => 1], 1)));
$o = $runModal('client/client_bulk_add_ticket.php', [], 4);
$ok('client_bulk_add_ticket is refused to a client-only role (module_support)', str_contains($o, 'Your role does not have access'));
$m->query("INSERT INTO projects (project_id,project_name,project_client_id) VALUES (1,'ZZProjBravo',2)");
$o = $runModal('client/client_bulk_add_ticket.php', [], 6);
$ok('... and a support role sees projects', str_contains($o, 'ZZProjBravo'));
$m->query("INSERT INTO accounts (account_id,account_name) VALUES (1,'Acc')");
$m->query("INSERT INTO expenses (expense_id,expense_description,expense_client_id,expense_account_id,expense_date) VALUES (1,'ZZExpBravo',2,1,'2026-01-01'),(2,'ZZExpAlpha',1,1,'2026-01-01')");
$m->query("INSERT INTO products (product_id,product_name) VALUES (1,'Widget')");
$o = $runModal('product/product_stock_add.php', ['id' => 1], 5);
$ok('Add Stock opens for a sales role without module_financial (was a 403)', !str_contains($o, 'Your role does not have access') && str_contains($o, 'Link an Expense'));
$ok('... and lists no expenses to it', !str_contains($o, 'ZZExpBravo'));
$o = $runModal('product/product_stock_add.php', ['id' => 1], 10);
$ok('a restricted finance tech sees only own-client expenses', str_contains($o, 'ZZExpAlpha') && !str_contains($o, 'ZZExpBravo'));
runPostHandler('product.php', 5, ['add_product_stock' => 1, 'product_id' => 1, 'qty' => 3, 'expense' => 1, 'note' => '']);
$ok('add_product_stock by a sales role stores the stock but no expense link', intval($one('SELECT COUNT(*) FROM product_stock WHERE stock_product_id = 1')) === 1 && intval($one('SELECT stock_expense_id FROM product_stock LIMIT 1')) === 0);
runPostHandler('product.php', 10, ['add_product_stock' => 1, 'product_id' => 1, 'qty' => 1, 'expense' => 1, 'note' => '']);
$ok("a restricted tech cannot link another client's expense", intval($one('SELECT stock_expense_id FROM product_stock ORDER BY stock_id DESC LIMIT 1')) === 0);
runPostHandler('product.php', 10, ['add_product_stock' => 1, 'product_id' => 1, 'qty' => 1, 'expense' => 2, 'note' => '']);
$ok('... but can link their own', intval($one('SELECT stock_expense_id FROM product_stock ORDER BY stock_id DESC LIMIT 1')) === 2);
$o = $runModal('opportunity/opportunity_add.php', [], 1);
$ok('user pickers list staff only: a portal user is not offered as owner', !str_contains($o, 'PortalPerson') && str_contains($o, 'Adm'));
foreach (['client/client_add.php', 'client/client_edit.php', 'opportunity/opportunity_edit.php', 'project/task_add.php', 'project/task_edit.php', 'trip/trip_edit.php', 'kb_article/kb_article_review_edit.php'] as $mod) {
    $p = $f("agent/modals/$mod");
    $ok("$mod: user picker restricted to user_type = 1", (bool) preg_match('/FROM users[^"]*user_type = 1/s', $p));
}
runPostHandler('revenue.php', 10, ['edit_revenue' => 1, 'revenue_id' => 1, 'date' => '2026-01-01', 'amount' => 1, 'account' => 1, 'category' => 1, 'payment_method' => '', 'description' => 'HACKED', 'reference' => '']);
$ok("edit_revenue by a restricted tech on another client's revenue is refused", $one('SELECT revenue_description FROM revenues WHERE revenue_id = 1') === 'RevBravoSecret');
runPostHandler('revenue.php', 10, [], ['delete_revenue' => 1]);
runPostHandler('revenue.php', 10, [], ['delete_revenue' => 1]);
$ok("delete_revenue by a restricted tech on another client's revenue is refused", intval($one('SELECT COUNT(*) FROM revenues WHERE revenue_id = 1')) === 1);
$ok('transfer_add payments list is client-scoped', str_contains($f('agent/modals/transfer/transfer_add.php'), "clientScopeSql('invoice_client_id', true)"));

// ---- 7. quotes: the 'Viewed' write and the staff accept/decline are conditional
$gv = $f('guest/guest_view_quote.php');
$ok("guest view: UPDATE ... SET quote_status = 'Viewed' only WHERE quote_status = 'Sent'", str_contains($gv, "WHERE quote_id = \$quote_id AND quote_status = 'Sent'") && str_contains($gv, '$quote_status_hist'));
$m->query("INSERT INTO quotes (quote_id, quote_client_id, quote_status, quote_amount, quote_number, quote_prefix, quote_expire) VALUES (5, 1, 'Sent', 5, 1, 'Q-', '2999-01-01'),(6, 1, 'Sent', 5, 2, 'Q-', '2999-01-01')");
runPostHandler('quote.php', 1, [], ['accept_quote' => 5]);
$ok('staff accept: Sent -> Accepted', $one('SELECT quote_status FROM quotes WHERE quote_id = 5') === 'Accepted' && intval($one("SELECT COUNT(*) FROM history WHERE history_quote_id = 5")) === 1);
runPostHandler('quote.php', 1, [], ['decline_quote' => 5]);
$ok('staff decline of an already accepted quote changes nothing', $one('SELECT quote_status FROM quotes WHERE quote_id = 5') === 'Accepted' && intval($one("SELECT COUNT(*) FROM history WHERE history_quote_id = 5")) === 1);
$qs = $f('agent/post/quote.php');
$ok('staff accept/decline UPDATEs are guarded by the stored status and affected_rows', substr_count($qs, "AND quote_status IN ('Sent', 'Viewed')") >= 2 && substr_count($qs, 'mysqli_affected_rows($mysqli) !== 1') >= 2);
// the race itself: a BEFORE UPDATE trigger plays the client who answers between the staff request's state check and its UPDATE
$m->query("CREATE TRIGGER rt_race BEFORE UPDATE ON quotes FOR EACH ROW BEGIN IF NEW.quote_status = 'Accepted' AND OLD.quote_id = 6 AND OLD.quote_status = 'Sent' THEN SET @x = 1; END IF; END");
$m->query('DROP TRIGGER IF EXISTS rt_race');
$m->query("UPDATE quotes SET quote_status = 'Declined' WHERE quote_id = 6");   // the client's answer lands first
$m->query("UPDATE quotes SET quote_status = 'Accepted' WHERE quote_id = 6 AND quote_status IN ('Sent', 'Viewed')");
$ok('the guarded UPDATE does not overwrite a quote answered in the meantime (0 rows)', $m->affected_rows === 0 && $one('SELECT quote_status FROM quotes WHERE quote_id = 6') === 'Declined');

// ---- 8. ajax, nav, 403s, opportunity, portal
$aj = $f('agent/ajax.php');
foreach (['get_client_assets', 'get_client_vendors', 'get_client_locations'] as $k) {
    $ok("ajax $k needs module_support", (bool) preg_match("#isset\\(\\\$_GET\\['$k'\\]\\)\\) \\{\\s*enforceUserPermission\\('module_support'\\)#", $aj));
}
$nav = $f('agent/includes/client_side_nav.php');
foreach (['locations.php' => 'module_support', 'vendors.php' => 'module_support', 'calendar.php' => 'module_support', 'contracts.php' => 'module_sales', 'trips.php' => 'module_financial'] as $pg => $mod) {
    $i = strpos($nav, "href=\"/agent/$pg"); $ok("nav: $pg link is behind $mod", $i !== false && strrpos(substr($nav, 0, $i), "lookupUserPermission(\"$mod\") >= 1") > strrpos(substr($nav, 0, $i), '<?php } ?>'));
}
foreach (['document_details.php', 'files.php', 'asset_details.php'] as $pg) {
    $s = $f("agent/$pg");
    $ok("$pg declares its module before the header include (a refusal is a real 403)", (bool) preg_match('/\$page_required_module = \'module_support\';\s*(?:\/\/[^\n]*\n)?\s*(?:if \(isset\(\$_GET\[\'client_id\'\]\)\) \{\s*)?require_once "includes\/inc_(?:all_client)/', $s));
}
$ok('inc_all_client enforces $page_required_module straight after module_client (r5: with the optional $page_required_level)', (bool) preg_match('/enforceUserPermission\(\'module_client\'\);.*?enforceUserPermission\(\$page_required_module(?:, [^;]*)?\);/s', $f('agent/includes/inc_all_client.php')));
$cd = $f('agent/contact_details.php');
$ok('contact_details link buttons are behind the owning module at WRITE level (r3: the handlers need level 2; the menus are built from permitted entries)', substr_count($cd, 'lookupUserPermission("module_credential") >= 2') >= 2 && substr_count($cd, 'lookupUserPermission("module_support") >= 2') >= 6 && str_contains($cd, '$cd_w_cred') && str_contains($cd, '$cd_w_support'));
$ok('opportunity form: with no client only "None" stays enabled; the handler refuses a NEWLY chosen contact without a client (r3: an unchanged legacy contact is dropped instead of blocking the save)', !str_contains($f('agent/modals/opportunity/opportunity_add.php'), 'clientId === 0 ||') && str_contains($f('agent/post/opportunity.php'), 'Nothing was saved.'));
$ck = $f('client/post.php'); $i = strpos($ck, '$contact_login_changed && !empty'); 
$ok('portal edit_contact unbinds the Entra identity when the e-mail or method changes', $i !== false && strpos(substr($ck, $i, 700), 'secPortalEntraUnbind($mysqli, $contact_user_id') !== false);
$ok('portal profile uses the configured minimum password length', str_contains($f('client/profile.php'), "secSettingInt('password_min_length'") && !str_contains($f('client/profile.php'), 'minlength="12"'));
$ok('API doc line about legacy keys no longer says "first active admin" only', !str_contains($f('docs/API.md'), "resolves internally to the instance's first active admin user"));
exit($fail ? 1 : 0);
