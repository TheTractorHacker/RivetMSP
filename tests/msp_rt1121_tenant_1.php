<?php
// MSP-TENANT-1 (red team 2026-11-21): a role holding ONLY module_client (Read) must not read support / credential / financial data through pages the
// client side-bar reaches or through pop-ups. Crawls every agent/*.php page and every modal that lists another module's records.
// Run: SCRATCH_TABLES="modules user_role_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_tenant_1.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = static fn (string $p): string => (string) file_get_contents("$root/$p");

// 1. crawl: every agent page that pulls in the client shell must demand a module other than module_client, or be one of the audited mixed pages
$allow = [
    'client_compliance.php' => 'module_client only (compliance scorecard)', 'contacts.php' => 'the contact list itself is the client module',
    'client_overview.php' => 'mixed page: every non-client query carries moduleDenySql()', 'contact_details.php' => 'mixed page: every non-client query carries moduleDenySql()',
];
$bad = [];
foreach (glob("$root/agent/*.php") as $p) {
    $n = basename($p); $s = (string) file_get_contents($p);
    if (!preg_match('#inc_all_client\.php#', $s) && $n !== 'asset_details.php') { continue; }
    $other = preg_match("#enforceUserPermission\('(module_(?!client)[a-z_]+)'#", $s);
    if (isset($allow[$n])) {
        if ($n === 'client_overview.php' || $n === 'contact_details.php') { if (!str_contains($s, "moduleDenySql('module_support')") && !str_contains($s, '$ov_sup')) { $bad[] = "$n (mixed page without module filters)"; } }
        continue;
    }
    if (!$other) { $bad[] = $n; }
}
$ok('crawl: no agent page behind the client shell is readable with module_client alone' . ($bad ? ' (open: ' . implode(', ', $bad) . ')' : ''), $bad === []);
$ok('document_details / asset_details / files need module_support', str_contains($f('agent/document_details.php'), "enforceUserPermission('module_support')") && str_contains($f('agent/asset_details.php'), "enforceUserPermission('module_support')") && str_contains($f('agent/files.php'), "enforceUserPermission('module_support')"));
$nav = $f('agent/includes/client_side_nav.php'); $i = strpos($nav, 'href="/agent/files.php');
$ok('nav: the Files link sits behind a module_support check', $i !== false && strrpos(substr($nav, 0, $i), 'lookupUserPermission("module_support")') > strrpos(substr($nav, 0, $i), '</li>') - 400);
// 2. pop-ups that list another module's records
$mh = $f('includes/modal_header.php');
foreach (['contact_link_credential' => 'module_credential', 'asset_link_credential' => 'module_credential', 'contact_link_asset' => 'module_support', 'contact_link_document' => 'module_support', 'contact_link_file' => 'module_support', 'contact_link_service' => 'module_support', 'contact_link_software' => 'module_support'] as $file => $mod) {
    $ok("modal_header: $file also needs $mod", (bool) preg_match("#'$file' => '$mod'#", $mh));
}
$ok('modal_header: product_stock_add is NOT module-gated as a whole (r2: its expense list is filtered in place, so a sales role can still add stock)', !preg_match("#'product_stock_add' => #", $mh) && str_contains($f('agent/modals/product/product_stock_add.php'), "moduleDenySql('module_financial')"));
$ok('modal_header: the extra module check denies', str_contains($mh, '$mh_also !== null && empty($session_is_admin) && (int) lookupUserPermission($mh_also) < 1'));
foreach (['agent/modals/contact/contact_details.php', 'agent/contact_details.php', 'agent/modals/asset/asset_details.php', 'agent/asset_details.php', 'agent/modals/service/service_add.php', 'agent/modals/service/service_edit.php', 'agent/modals/service/service_details.php', 'agent/modals/credential/credential_add.php', 'agent/modals/credential/credential_edit.php'] as $p) {
    $ok("$p filters other modules' rows with moduleDenySql()", str_contains($f($p), 'moduleDenySql('));
}
// 3. behaviour of the fragment itself, against a real role in the scratch DB
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("INSERT INTO modules (module_id, module_name) VALUES (1,'module_client'),(2,'module_support'),(3,'module_credential')");
$m->query("INSERT INTO user_role_permissions (user_role_id, module_id, user_role_permission_level) VALUES (5,1,1),(6,1,1),(6,2,1)");
$mysqli = $m; $GLOBALS['mysqli'] = $m;
$config_app_name = 'T'; $config_base_url = 'localhost'; $config_timezone = 'UTC';
require $root . '/functions.php';
$session_is_admin = false; $session_user_role = 5;
$ok('client-only role: module_support rows are filtered out', moduleDenySql('module_support') !== '' && moduleDenySql('module_credential') !== '');
$ok('client-only role: the filter really returns no rows', (int) ($m->query("SELECT COUNT(*) FROM modules WHERE 1 = 1" . moduleDenySql('module_support'))->fetch_row()[0]) === 0);
$session_user_role = 6;
$ok('support role: support rows are kept, credentials still filtered', moduleDenySql('module_support') === '' && moduleDenySql('module_credential') !== '');
$session_is_admin = true;
$ok('admin: nothing filtered', moduleDenySql('module_support') === '' && moduleDenySql('module_credential') === '');
exit($fail ? 1 : 0);
