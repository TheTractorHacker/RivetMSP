<?php
// Every CSV export runs, with and without a client, and a ticket that is missing or not allowed answers 404 with one text. Real pages, SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/csv_export_and_missing_ticket_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
$pw = 'Correct-Horse-9-Battery';

$q("UPDATE settings SET config_module_enable_accounting = 1, config_module_enable_ticketing = 1, config_module_enable_itdoc = 1");
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
$row = $m->query("SELECT module_id FROM modules WHERE module_name = 'module_support'")->fetch_row();
if (!$row) { $q("INSERT INTO modules SET module_name = 'module_support', module_description = ''"); $row = [$m->insert_id]; }
$q("REPLACE INTO user_role_permissions SET user_role_id = 2, module_id = {$row[0]}, user_role_permission_level = 2");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $q("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$lim = scratchMkUser($app, 'Lee', 'lee@scratch.test', $pw); $q("UPDATE users SET user_role_id = 2 WHERE user_id = $lim");
$q("INSERT INTO user_client_permissions SET user_id = $lim, client_id = 5");

// two clients with one of everything that can be exported
foreach ([5 => 'Alpha', 6 => 'Bravo'] as $c => $n) {
    $q("INSERT INTO clients SET client_id = $c, client_name = '$n Co', client_created_at = NOW(), client_accessed_at = NOW()");
    $q("INSERT INTO contacts SET contact_name = '$n person', contact_client_id = $c");
    $q("INSERT INTO locations SET location_name = '$n site', location_client_id = $c");
    $q("INSERT INTO vendors SET vendor_name = '$n vendor', vendor_client_id = $c");
    $q("INSERT INTO assets SET asset_id = $c, asset_name = '$n-pc', asset_type = 'Desktop', asset_client_id = $c");
    $q("INSERT INTO asset_interfaces SET interface_name = '$n nic', interface_asset_id = $c, interface_primary = 1");
    $q("INSERT INTO software SET software_name = '$n app', software_type = 'x', software_client_id = $c");
    $q("INSERT INTO credentials SET credential_name = '$n login', credential_client_id = $c");
    $q("INSERT INTO networks SET network_name = '$n net', network = '10.0.0.0/24', network_client_id = $c");
    $q("INSERT INTO domains SET domain_name = '$n.test', domain_client_id = $c");
    $q("INSERT INTO certificates SET certificate_name = '$n cert', certificate_issued_by = 'x', certificate_client_id = $c");
    $q("INSERT INTO tickets SET ticket_id = $c, ticket_number = $c, ticket_subject = '$n ticket', ticket_details = '', ticket_priority = 'Low', ticket_status = 1, ticket_client_id = $c");
    $q("INSERT INTO quotes SET quote_number = $c, quote_scope = '$n', quote_status = 'Sent', quote_date = CURRENT_DATE, quote_amount = 5, quote_currency_code = 'USD', quote_category_id = 0, quote_client_id = $c, quote_url_key = 'q$c'");
    $q("INSERT INTO invoices SET invoice_id = $c, invoice_number = $c, invoice_scope = '$n', invoice_status = 'Sent', invoice_date = CURRENT_DATE, invoice_due = CURRENT_DATE, invoice_amount = 5, invoice_currency_code = 'USD', invoice_category_id = 0, invoice_client_id = $c, invoice_url_key = 'i$c'");
    $q("INSERT INTO recurring_invoices SET recurring_invoice_number = $c, recurring_invoice_frequency = 'month', recurring_invoice_next_date = CURRENT_DATE, recurring_invoice_status = 1, recurring_invoice_amount = 5, recurring_invoice_currency_code = 'USD', recurring_invoice_category_id = 0, recurring_invoice_client_id = $c");
    $q("INSERT INTO payments SET payment_date = CURRENT_DATE, payment_amount = 1, payment_currency_code = 'USD', payment_account_id = 1, payment_invoice_id = $c");
    $q("INSERT INTO trips SET trip_date = CURRENT_DATE, trip_purpose = '$n trip', trip_source = 'a', trip_destination = 'b', trip_miles = 1, trip_user_id = $admin, trip_client_id = $c");
    $q("INSERT INTO expenses SET expense_description = '$n cost', expense_date = CURRENT_DATE, expense_amount = 1, expense_currency_code = 'USD', expense_category_id = 1, expense_account_id = 1, expense_vendor_id = 1, expense_client_id = $c");
}
$q("INSERT INTO vendors SET vendor_name = 'Own vendor', vendor_client_id = 0");
$q("INSERT INTO accounts SET account_id = 1, account_name = 'Cash', account_currency_code = 'USD'");
$q("REPLACE INTO categories SET category_id = 1, category_name = 'Misc', category_type = 'Expense', category_color = 'blue'");
$q("INSERT INTO products SET product_name = 'Widget', product_price = 1, product_currency_code = 'USD', product_category_id = 1");

$sign = function (string $who) use (&$app, $pw): string {
    scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$who@scratch.test", 'password' => $pw], $who);
    preg_match('/name="csrf_token" value="([^"]+)"/', scratchHttp($app, 'GET', '/agent/clients.php', null, $who)[2], $cc);
    return $cc[1] ?? '';
};
$csrf = ['ada' => $sign('ada')];
$sign('lee');
$ok('signed in', $csrf['ada'] !== '');

// name => [fields, client: 'both' | 'client' (needs one) | 'none']
$dates = ['date_from' => '', 'date_to' => ''];
$exports = [
    'export_contacts_csv' => [[], 'both'], 'export_vendor_contacts_csv' => [[], 'client'], 'export_credentials_csv' => [[], 'both'], 'export_quotes_csv' => [[], 'both'],
    'export_expenses_csv' => [$dates + ['account' => 0, 'vendor' => 0, 'category' => 0], 'none'], 'export_clients_csv' => [[], 'none'], 'export_invoices_csv' => [$dates, 'both'], 'export_networks_csv' => [[], 'both'],
    'export_payments_csv' => [[], 'both'], 'export_trips_csv' => [$dates, 'both'], 'export_software_csv' => [[], 'both'], 'export_client_recurring_invoice_csv' => [[], 'client'], 'export_locations_csv' => [[], 'both'],
    'export_products_csv' => [[], 'none'], 'export_domains_csv' => [[], 'both'], 'export_certificates_csv' => [[], 'both'], 'export_vendors_csv' => [[], 'both'], 'export_assets_csv' => [[], 'both'],
    'export_client_asset_interfaces_csv' => [['asset_id' => 5], 'client'], 'export_tickets_csv' => [[], 'both'],
];
// the list above is every export there is
preg_match_all('/\$_(?:POST|GET)\[[\'"](export_\w*csv)[\'"]\]/', implode('', array_map('file_get_contents', array_merge(glob(dirname(__DIR__) . '/agent/post/*.php'), glob(dirname(__DIR__) . '/admin/post/*.php')))), $found);
$known = array_merge(array_keys($exports), ['export_users_csv']);
$missing = array_diff(array_unique($found[1]), $known);
$ok('every export handler is tested here' . ($missing ? ': missing ' . implode(' ', $missing) : ''), $missing === []);

$send = function (string $area, string $name, array $fields) use (&$app, $csrf): array {
    return scratchHttp($app, 'POST', "/$area/post.php", ['csrf_token' => $csrf['ada'], $name => 1] + $fields, 'ada', '127.0.0.1', ['Referer: ' . $app['base'] . "/$area/users.php"]);
};
$isCsv = fn (array $r): bool => $r[0] === 200 && stripos($r[1], 'Content-Type: text/csv') !== false && substr_count($r[2], "\n") >= 2;
foreach ($exports as $name => [$fields, $needs]) {
    $runs = $needs === 'none' ? [0] : ($needs === 'client' ? [5] : [0, 5]);
    foreach ($runs as $client) {
        $r = $send('agent', $name, $fields + ['client_id' => $client]);
        $good = $isCsv($r);
        // a client's export never carries the other client's rows
        if ($good && $client === 5 && $name !== 'export_products_csv') { $good = !str_contains($r[2], 'Bravo'); }
        $ok("$name " . ($client ? 'for a client' : 'without a client') . ($good ? '' : " (HTTP {$r[0]})"), $good);
    }
}
foreach (['export_invoices_csv', 'export_trips_csv', 'export_expenses_csv'] as $name) {
    foreach ([0, 5] as $client) {
        $r = $send('agent', $name, ['date_from' => '2000-01-01', 'date_to' => '2100-01-01', 'client_id' => $client, 'account' => 0, 'vendor' => 0, 'category' => 0]);
        $ok("$name with dates, client $client" . ($isCsv($r) ? '' : " (HTTP {$r[0]})"), $isCsv($r));
    }
}
$r = $send('admin', 'export_users_csv', []);
$ok('export_users_csv' . ($isCsv($r) ? '' : " (HTTP {$r[0]})"), $isCsv($r));

// A ticket that does not exist and one of a client the user may not see: the same answer
$page = fn (string $who, string $url) => scratchHttp($app, 'GET', $url, null, $who);
$main = static fn (string $b): string => (string) preg_replace('/\s+/', ' ', preg_match('/<div[^>]*data-ticket-unavailable.*?<\/div>/s', $b, $x) ? $x[0] : '');
$gone = $page('lee', '/agent/ticket.php?ticket_id=99999');
$denied = $page('lee', '/agent/ticket.php?ticket_id=6');
$ok("a missing ticket: 404 with the message and a way back (HTTP {$gone[0]})", $gone[0] === 404 && str_contains($gone[2], 'This ticket doesn&#039;t exist or you don&#039;t have access') && str_contains($main($gone[2]), 'href="tickets.php"'));
$ok("a ticket that is not allowed answers exactly the same (HTTP {$denied[0]})", $denied[0] === 404 && $main($denied[2]) === $main($gone[2]) && !str_contains($denied[2], 'Bravo'));
$ok('the page is complete', str_contains($gone[2], '</html>') && str_contains($denied[2], '</html>'));
$r = $page('ada', '/agent/ticket.php?client_id=5&ticket_id=99999');
$ok("inside a client too, with the way back to its tickets (HTTP {$r[0]})", $r[0] === 404 && str_contains($main($r[2]), 'href="tickets.php?client_id=5"'));
$r = $page('ada', '/agent/ticket.php');
$ok("no ticket named: the same (HTTP {$r[0]})", $r[0] === 404);
$r = $page('lee', '/agent/ticket.php?ticket_id=5');
$ok("an allowed ticket still opens (HTTP {$r[0]})", $r[0] === 200 && str_contains($r[2], 'Alpha ticket') && str_contains($r[2], '</html>'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
