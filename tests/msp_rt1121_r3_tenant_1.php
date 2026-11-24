<?php
// Round 3, TENANT lane (red team 2026-11-21, peer review of the round-2 fixes). Real handlers / pop-ups / SQL in a scratch DB; each assertion failed on rt1121-r2.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r3_tenant_1.php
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
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'SupportW',0),(3,'CredW',0),(4,'ClientOnly',0),(5,'SalesW',0),(6,'SupCredW',0),(7,'ClientWrite',0),(8,'ReadOnlyLinks',0),(9,'FinW',0),(10,'RestrictedSup',0)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'Sup','s@x.test','x',2,1,1),(3,'Cred','c@x.test','x',3,1,1),(4,'CliOnly','co@x.test','x',4,1,1),(5,'Sales','sa@x.test','x',5,1,1),(6,'SupCred','sc@x.test','x',6,1,1),(7,'CliW','cw@x.test','x',7,1,1),(8,'RO','ro@x.test','x',8,1,1),(9,'PortalPerson','p@x.test','x',0,2,1),(10,'Fin','f@x.test','x',9,1,1),(11,'RestrSup','rs@x.test','x',10,1,1),(12,'Gone','g@x.test','x',2,1,1)");
$m->query("UPDATE users SET user_archived_at = NOW() WHERE user_id = 12");
$m->query("INSERT INTO modules (module_id,module_name) VALUES (1,'module_client'),(2,'module_support'),(3,'module_credential'),(4,'module_sales'),(5,'module_financial'),(6,'module_kb')");
$grant = function (int $role, array $levels) use ($m) { foreach ($levels as $mod => $lvl) { $m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES ($role,$mod,$lvl)"); } };
$grant(2, [1 => 2, 2 => 2]); $grant(3, [1 => 2, 3 => 2]); $grant(4, [1 => 1]); $grant(5, [1 => 1, 4 => 2]); $grant(6, [1 => 2, 2 => 2, 3 => 2]); $grant(7, [1 => 2]); $grant(8, [1 => 2, 2 => 1, 3 => 1]); $grant(9, [1 => 1, 5 => 2]); $grant(10, [1 => 1, 2 => 2]);
$m->query("INSERT INTO user_client_permissions (user_id,client_id) VALUES (11,1)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO contacts (contact_id,contact_name,contact_client_id) VALUES (1,'ContactAlpha',1),(2,'ContactBravoSECRET',2)");
$m->query("INSERT INTO assets (asset_id,asset_name,asset_client_id) VALUES (1,'AssetAlpha',1),(2,'AssetBravo',2),(3,'AssetAlpha2',1)");
$m->query("INSERT INTO credentials (credential_id,credential_name,credential_client_id,credential_asset_id) VALUES (10,'CredA',1,1),(11,'CredA2',1,0)");
$m->query("INSERT INTO folders (folder_id,folder_name,folder_client_id) VALUES (1,'ZZAlphaFolder',1),(2,'ZZBravoFolderSECRET',2)");

// ---- 1. global search: the three module_support sections are gated in BOTH the page and the live dropdown (MSP-TENANT-1 equivalent path)
$gs = $f('agent/global_search.php'); $aj = $f('agent/ajax.php');
require_once $root . '/includes/search_scope.php';
foreach (['vendors' => 'FROM vendors', 'domains' => 'FROM domains', 'assets' => 'FROM assets'] as $k => $needle) {
    $i = strpos($gs, '$sql_' . $k . ' = mysqli_query'); $j = strpos($gs, 'LIMIT', (int) $i);
    $ok("global_search.php: the $k query carries \$gs_deny_support", $i !== false && str_contains(substr($gs, $i, $j - $i), '$gs_deny_support'));
}
$i = strpos($aj, '// Assets'); $j = strpos($aj, 'LIMIT 5', (int) $i);
$ok('ajax.php live search: the assets query carries $gs_deny_support', $i !== false && str_contains(substr($aj, $i, $j - $i), '$gs_deny_support'));
$deny = searchModuleDeny(0);
$cnt = (int) $one("SELECT COUNT(*) FROM assets WHERE asset_archived_at IS NULL AND asset_name LIKE '%Asset%' $deny");
$ok('the fragment really empties an asset search for a role below module_support', $cnt === 0 && (int) $one("SELECT COUNT(*) FROM assets WHERE asset_name LIKE '%Asset%' " . searchModuleDeny(1)) === 3);
$ok('search changes are scoped to the viewer clients', str_contains($gs, "clientScopeSql('client_id', true)") && str_contains($f('agent/problem_details.php'), "clientScopeSql('c.client_id', true)"));
$ok('clients.php / contacts.php count queries run only with the owning module', str_contains($f('agent/clients.php'), '$perm_support_count >= 1 ? mysqli_fetch_assoc') && str_contains($f('agent/clients.php'), '$perm_credential_count >= 1 ? mysqli_fetch_assoc')
    && str_contains($f('agent/contacts.php'), '$perm_support_count >= 1 ? mysqli_fetch_assoc') && str_contains($f('agent/contacts.php'), '$perm_credential_count >= 1 ? mysqli_fetch_assoc'));
$ok('credentials.php hides the asset name/pop-up without module_support', str_contains($f('agent/credentials.php'), "\$asset_visible = lookupUserPermission('module_support') >= 1") && str_contains($f('agent/credentials.php'), "\$credential_asset_id && \$asset_visible"));
$ok('revenues / recurring_expenses / expenses vendor filter apply the client scope', str_contains($f('agent/revenues.php'), "clientScopeSql('revenue_client_id', true)") && str_contains($f('agent/recurring_expenses.php'), "clientScopeSql('recurring_expense_client_id', true)") && str_contains($f('agent/expenses.php'), "clientScopeSql('vendor_client_id', true)"));
$ok('calendar.php ticket_schedules query no longer aliases clients (no "Unknown column clients.client_id")', !str_contains($f('agent/calendar.php'), 'FROM clients c') && str_contains($f('agent/calendar.php'), 'FROM clients' . "\n"));

// ---- 2. real 403: module pages declare their module before the layout include; inc_all.php enforces it
$ia = $f('agent/includes/inc_all.php');
$ok('inc_all.php enforces $page_required_module before any output', (bool) preg_match('/\$page_required_module\)\) \{\s*enforceUserPermission\(\$page_required_module(?:, [^;]*)?\);[^\n]*\s*\}.*page_title\.php/s', $ia));
foreach (['locations' => 'module_support', 'vendors' => 'module_support', 'calendar' => 'module_support', 'contracts' => 'module_sales', 'trips' => 'module_financial', 'invoices' => 'module_sales', 'credentials' => 'module_credential', 'tickets' => 'module_support', 'payments' => 'module_financial', 'quotes' => 'module_sales', 'services' => 'module_support'] as $pg => $mod) {
    $s = $f("agent/$pg.php"); $a = strpos($s, "\$page_required_module = '$mod';"); $b = strpos($s, 'includes/inc_all');
    $ok("$pg.php declares $mod before its layout include", $a !== false && $b !== false && $a < $b);
}

// ---- 3. modal owner map: folders (folder_add?current_folder_id=)
$runModal = fn (string $modal, array $get, int $uid): string => (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/run_modal.php') . ' ' . escapeshellarg(json_encode(['modal' => $modal, 'get' => $get, 'user_id' => $uid])) . ' 2>&1');
$o = $runModal('folder/folder_add.php', ['client_id' => 1, 'current_folder_id' => 2], 11);
$ok('folder_add?client_id=<own>&current_folder_id=<other client folder> is refused and leaks no name', str_contains($o, 'You do not have access to this client') && !str_contains($o, 'SECRET'));
$o = $runModal('folder/folder_add.php', ['client_id' => 1, 'current_folder_id' => 1], 11);
$ok('... own folder still names itself', str_contains($o, 'ZZAlphaFolder'));
$o = $runModal('folder/folder_add.php', ['client_id' => 1, 'current_folder_id' => 2], 2);
$ok('an unrestricted tech asking for a folder of another client still never gets its name here (client mismatch -> "/")', !str_contains($o, 'SECRET'));

// ---- 4. contact link handlers: write level, and the contact must belong to the record's client
$ca = fn () => intval($one('SELECT asset_contact_id FROM assets WHERE asset_id = 1'));
[$out] = runPostHandler('contact.php', 6, ['link_contact_to_asset' => 1, 'asset_id' => 1, 'contact_id' => 2]);
$ok('link_contact_to_asset with ANOTHER client contact is refused, no name echoed, nothing linked', $ca() === 0 && !str_contains($out, 'SECRET'));
[$out] = runPostHandler('contact.php', 6, ['link_contact_to_credential' => 1, 'credential_id' => 11, 'contact_id' => 2]);
$ok('link_contact_to_credential with another client contact is refused', intval($one('SELECT credential_contact_id FROM credentials WHERE credential_id = 11')) === 0 && !str_contains($out, 'SECRET'));
runPostHandler('contact.php', 6, ['link_contact_to_asset' => 1, 'asset_id' => 1, 'contact_id' => 1]);
$ok('the same link with the right client contact still works (write role)', $ca() === 1);
runPostHandler('contact.php', 8, ['link_contact_to_asset' => 1, 'asset_id' => 3, 'contact_id' => 1]);
$ok('a READ-only support role cannot link a contact to an asset', intval($one('SELECT asset_contact_id FROM assets WHERE asset_id = 3')) === 0);
runPostHandler('contact.php', 8, ['link_contact_to_credential' => 1, 'credential_id' => 11, 'contact_id' => 1]);
$ok('a READ-only credential role cannot link a contact to a credential', intval($one('SELECT credential_contact_id FROM credentials WHERE credential_id = 11')) === 0);
runPostHandler('contact.php', 8, [], ['unlink_asset_from_contact' => 1, 'asset_id' => 1, 'contact_id' => 1]);
$ok('a READ-only support role cannot unlink an asset either', $ca() === 1);
runPostHandler('contact.php', 6, [], ['unlink_asset_from_contact' => 1, 'asset_id' => 1, 'contact_id' => 2]);
$ok('unlink with a foreign contact id changes nothing for a write role', $ca() === 1);
runPostHandler('asset.php', 8, ['link_asset_to_credential' => 1, 'credential_id' => 11, 'asset_id' => 3]);
$ok('a READ-only credential role cannot link an asset to a credential', intval($one('SELECT credential_asset_id FROM credentials WHERE credential_id = 11')) === 0);
$as = $f('agent/post/asset.php');
$ok('asset.php: no $crdential_name / "errpr" typos left', !str_contains($as, '$crdential_name') && !str_contains($as, "'errpr'"));
$cd = $f('agent/contact_details.php');
$ok('contact_details: New / Link menus are built from the permitted entries only (no empty Link dropdown)', str_contains($cd, '$cd_link = [];') && str_contains($cd, '<?php if ($cd_link) { ?>') && str_contains($cd, '$cd_w_support = lookupUserPermission("module_support") >= 2;'));

// ---- 5. credential edit never clears the asset link of a role that cannot see assets
$cred = fn (int $uid, array $extra, array $drop = []) => runPostHandler('credential.php', $uid, array_diff_key($extra + ['edit_credential' => 1, 'credential_id' => 10, 'name' => 'CredA', 'description' => '', 'uri' => '', 'uri_2' => '', 'username' => 'u', 'password' => 'p', 'note' => '', 'contact' => ''], array_flip($drop)));
$m->query('UPDATE credentials SET credential_asset_id = 1 WHERE credential_id = 10');
$cas = fn () => intval($one('SELECT credential_asset_id FROM credentials WHERE credential_id = 10'));
$cred(3, [], ['asset']);
$ok('credential edit by a credential-only role with NO asset field keeps the link [' . $cas() . ']', $cas() === 1);
$cred(6, [], ['asset']);
$ok('... also for a role with module_support when the form sent no asset field [' . $cas() . ']', $cas() === 1);
$m->query('UPDATE assets SET asset_archived_at = NOW() WHERE asset_id = 1');
// RT1121-R4: the edit modal now LISTS the archived linked asset, so a posted 0 is a deliberate detach (the r3 "keep it when archived" special case made detaching impossible).
// Keeping the link on a save is covered by posting the asset itself (the modal keeps it selected).
$cred(6, ['asset' => 1]);
$ok('a credential linked to an ARCHIVED asset keeps it when the form posts it back (the modal lists it) [' . $cas() . ']', $cas() === 1);
$cred(6, ['asset' => 0]);
$ok('... and asset=0 detaches it on purpose [' . $cas() . ']', $cas() === 0);
$m->query('UPDATE credentials SET credential_asset_id = 1 WHERE credential_id = 10');
$m->query('UPDATE assets SET asset_archived_at = NULL WHERE asset_id = 1');
$cred(6, ['asset' => 0]);
$ok('a support role can still clear a live link on purpose [' . $cas() . ']', $cas() === 0);
$ce = $f('agent/modals/credential/credential_edit.php');
$ok('credential_edit omits the asset select for a role without module_support', str_contains($ce, "<?php if (lookupUserPermission('module_support') >= 1) {"));

// ---- 6. staff-only pickers are enforced by the handlers
$m->query("INSERT INTO tickets (ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_client_id, ticket_status, ticket_assigned_to, ticket_details) VALUES (1,'TCK-',3,'Subj A',1,2,0,'d')");
$m->query("INSERT INTO projects (project_id, project_name, project_client_id) VALUES (1,'P1',1)");
$m->query("DELETE FROM email_queue");
runPostHandler('ticket.php', 2, ['assign_ticket' => 1, 'ticket_id' => 1, 'assigned_to' => 9, 'ticket_status' => 2]);
$ok('assign_ticket to a client PORTAL login is refused: unassigned, nothing queued for them', intval($one('SELECT ticket_assigned_to FROM tickets WHERE ticket_id = 1')) === 0 && intval($one('SELECT COUNT(*) FROM email_queue')) === 0);
runPostHandler('ticket.php', 2, ['assign_ticket' => 1, 'ticket_id' => 1, 'assigned_to' => 12, 'ticket_status' => 2]);
$ok('... and an ARCHIVED staff account is refused too', intval($one('SELECT ticket_assigned_to FROM tickets WHERE ticket_id = 1')) === 0);
runPostHandler('ticket.php', 2, ['assign_ticket' => 1, 'ticket_id' => 1, 'assigned_to' => 6, 'ticket_status' => 2]);
$ok('... a normal staff assignee still works', intval($one('SELECT ticket_assigned_to FROM tickets WHERE ticket_id = 1')) === 6);
$GLOBALS['mysqli'] = $m; $mysqli = $m; $config_app_name = 'T'; $config_base_url = 'localhost'; $config_timezone = 'UTC';
require $root . '/functions.php';
$ok('staffUserIdOrZero: staff yes, portal / archived / unknown / 0 no', staffUserIdOrZero($m, 2) === 2 && staffUserIdOrZero($m, 9) === 0 && staffUserIdOrZero($m, 12) === 0 && staffUserIdOrZero($m, 999) === 0 && staffUserIdOrZero($m, 0) === 0);
$ok('resolveTicketAssignee never returns a portal login (explicit id)', resolveTicketAssignee(9, 1) === 0 && resolveTicketAssignee(2, 1) === 2);
runPostHandler('task.php', 2, ['add_project_task' => 1, 'project_id' => 1, 'name' => 'T1', 'assigned_to' => 9]);
$ok('add_task with a portal login as assignee stores NULL', $one("SELECT task_assigned_to FROM tasks WHERE task_name = 'T1'") === null && intval($one("SELECT COUNT(*) FROM tasks WHERE task_name = 'T1'")) === 1);
runPostHandler('opportunity.php', 5, ['add_opportunity' => 1, 'name' => 'O1', 'client_id' => 1, 'owner' => 9, 'stage' => 'Qualification']);
$ok('add_opportunity with a portal login as owner stores NULL', $one("SELECT opportunity_owner FROM opportunities WHERE opportunity_name = 'O1'") === null && intval($one("SELECT COUNT(*) FROM opportunities WHERE opportunity_name = 'O1'")) === 1);
runPostHandler('trip.php', 10, ['add_trip' => 1, 'date' => '2026-01-01', 'source' => 'a', 'destination' => 'b', 'miles' => 3, 'purpose' => 'p', 'user' => 9, 'client_id' => 1]);
$ok('add_trip for a portal login is refused', intval($one('SELECT COUNT(*) FROM trips')) === 0);
foreach (['agent/post/client_model.php' => "staffUserIdOrZero(\$mysqli, intval(\$_POST['lead_owner']", 'agent/post/kb_article_review.php' => "staffUserIdOrZero(\$mysqli, intval(\$_POST['reviewer_user_id']", 'agent/post/recurring_ticket_model.php' => "staffUserIdOrZero(\$mysqli, intval(\$_POST['assigned_to']"] as $p => $needle) {
    $ok("$p validates the staff id", str_contains($f($p), $needle));
}
$rt = $f('agent/post/recurring_ticket.php'); $tk = $f('agent/post/ticket.php');
$ok('bulk assign (tickets, recurring tickets) and quick_assign only accept active staff', substr_count($tk, 'user_type = 1 AND user_archived_at IS NULL') >= 3 && str_contains($rt, 'users.user_id = $assign_to AND user_type = 1 AND user_archived_at IS NULL'));

// ---- 7. Add stock: only positive, bounded quantities
$m->query("INSERT INTO products (product_id, product_name) VALUES (1,'Widget')");
foreach ([-5, 0, 2000000, '9999999999999999999'] as $q) { runPostHandler('product.php', 5, ['add_product_stock' => 1, 'product_id' => 1, 'qty' => $q, 'expense' => 0, 'note' => '']); }
$ok('add_product_stock rejects negative, zero and absurd quantities (no stock rows)', intval($one('SELECT COUNT(*) FROM product_stock WHERE stock_product_id = 1')) === 0);
runPostHandler('product.php', 5, ['add_product_stock' => 1, 'product_id' => 1, 'qty' => 4, 'expense' => 0, 'note' => '']);
$ok('... a normal positive quantity still adds', intval($one('SELECT COALESCE(SUM(stock_qty),0) FROM product_stock WHERE stock_product_id = 1')) === 4);
runPostHandler('product.php', 5, ['add_product_stock' => 1, 'product_id' => 999, 'qty' => 4, 'expense' => 0, 'note' => '']);
$ok('... and an unknown product gets no orphan stock row', intval($one('SELECT COUNT(*) FROM product_stock WHERE stock_product_id = 999')) === 0);
$ok('the Add Stock input is a bounded number field', str_contains($f('agent/modals/product/product_stock_add.php'), 'type="number" min="1" max="1000000"'));

// ---- 8. refused client delete does not log financial figures under the module_client-visible "Client" type
$m->query("INSERT INTO invoices (invoice_id, invoice_client_id, invoice_status, invoice_amount, invoice_number, invoice_prefix) VALUES (1, 2, 'Sent', 777.77, 1, 'INV-')");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (11,'Fin3',0)");
$m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (11,1,3),(11,4,3),(11,5,3)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (13,'Fin3','f3@x.test','x',11,1,1)");
runPostHandler('client.php', 13, [], ['delete_client' => 2]);
$d = (string) $one("SELECT log_description FROM logs WHERE log_type = 'Client' AND log_action = 'Delete Refused' LIMIT 1");
$ok('"Delete Refused" log text carries no invoice/payment counts [' . $d . ']', $d !== '' && !preg_match('/\d+ invoices|\d+ payments/', $d));

// ---- 9. opportunity with a contact but no client (legacy data) stays editable
$m->query("INSERT INTO opportunities (opportunity_id, opportunity_name, opportunity_client_id, opportunity_contact_id, opportunity_stage, opportunity_status) VALUES (50,'Legacy',NULL,1,'Qualification','Open')");
runPostHandler('opportunity.php', 5, ['edit_opportunity' => 1, 'opportunity_id' => 50, 'name' => 'Legacy renamed', 'client_id' => 0, 'contact_id' => 1, 'stage' => 'Qualification']);
$ok('renaming a legacy contact-without-client opportunity works; the orphan contact is dropped', $one('SELECT opportunity_name FROM opportunities WHERE opportunity_id = 50') === 'Legacy renamed' && $one('SELECT opportunity_contact_id FROM opportunities WHERE opportunity_id = 50') === null);
runPostHandler('opportunity.php', 5, ['edit_opportunity' => 1, 'opportunity_id' => 50, 'name' => 'Sneaky', 'client_id' => 0, 'contact_id' => 2, 'stage' => 'Qualification']);
$ok('... but a NEWLY chosen contact with no client is still refused, nothing saved', $one('SELECT opportunity_name FROM opportunities WHERE opportunity_id = 50') === 'Legacy renamed');
$ok('the refusal text says nothing was saved', str_contains($f('agent/post/opportunity.php'), 'Nothing was saved.') && !str_contains($f('agent/post/opportunity.php'), '(the contact was not saved)'));

exit($fail ? 1 : 0);
