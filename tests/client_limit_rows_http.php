<?php
// What a user may see follows their client rows: none = every client; rows naming no real client = no client; otherwise the named ones;
// an administrator always every client. Real sign-ins on a SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/client_limit_rows_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
$pw = 'Correct-Horse-9-Battery';
$year = (int) date('Y');

$q("UPDATE settings SET config_module_enable_accounting = 1, config_module_enable_ticketing = 1, config_module_enable_itdoc = 1");
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
foreach (['module_reporting', 'module_support', 'module_financial', 'module_sales', 'module_client', 'module_credential', 'module_rmm_alerts', 'module_kb', 'module_assets'] as $name) {
    $row = $m->query("SELECT module_id FROM modules WHERE module_name = '$name'")->fetch_row();
    if (!$row) { $q("INSERT INTO modules SET module_name = '$name', module_description = ''"); $row = [$m->insert_id]; }
    $q("REPLACE INTO user_role_permissions SET user_role_id = 2, module_id = {$row[0]}, user_role_permission_level = 2");
}
// who => [role, client rows, clients they may see]
$people = [
    'norows' => [2, [], ['Alpha', 'Bravo']],
    'zero' => [2, [0], []],
    'one' => [2, [1], ['Alpha']],
    'zeroone' => [2, [0, 1], ['Alpha']],
    'admin' => [3, [0], ['Alpha', 'Bravo']],
    'adminone' => [3, [1], ['Alpha', 'Bravo']],
];
$uid = [];
foreach ($people as $who => [$role, $rows]) {
    $uid[$who] = scratchMkUser($app, "U$who", "$who@scratch.test", $pw);
    $q("UPDATE users SET user_role_id = $role WHERE user_id = {$uid[$who]}");
    foreach ($rows as $c) { $q("INSERT INTO user_client_permissions SET user_id = {$uid[$who]}, client_id = $c"); }
}
// two clients, everything named after its client
foreach ([1 => 'Alpha', 2 => 'Bravo'] as $c => $n) {
    $q("INSERT INTO clients SET client_id = $c, client_name = '$n Co', client_created_at = NOW(), client_accessed_at = NOW()");
    $q("INSERT INTO contacts SET contact_name = '$n person', contact_email = 'p$c@scratch.test', contact_client_id = $c, contact_primary = 1");
    $q("INSERT INTO assets SET asset_name = '$n-pc', asset_type = 'Desktop', asset_client_id = $c");
    $q("INSERT INTO tickets SET ticket_number = $c, ticket_subject = '$n ticket', ticket_details = '', ticket_priority = 'High', ticket_status = 1, ticket_client_id = $c, ticket_billable = 1, ticket_csat_rating = 5, ticket_csat_comment = '$n comment', ticket_csat_rated_at = NOW()");
    $q("INSERT INTO tickets SET ticket_number = 1$c, ticket_subject = '$n ticket', ticket_details = '', ticket_priority = 'Low', ticket_status = 5, ticket_client_id = $c, ticket_billable = 1, ticket_invoice_id = 0, ticket_closed_at = NOW()");
    $q("INSERT INTO domains SET domain_name = '" . $n . "-domain.test', domain_expire = CURRENT_DATE + INTERVAL 10 DAY, domain_client_id = $c");
    $q("INSERT INTO invoices SET invoice_number = $c, invoice_scope = '$n invoice', invoice_status = 'Sent', invoice_date = CURRENT_DATE, invoice_due = CURRENT_DATE, invoice_amount = " . (100 * $c) . ", invoice_currency_code = 'USD', invoice_category_id = 0, invoice_client_id = $c, invoice_url_key = 'k$c'");
    $q("INSERT INTO recurring_invoices SET recurring_invoice_number = $c, recurring_invoice_frequency = 'month', recurring_invoice_next_date = CURRENT_DATE, recurring_invoice_status = 1, recurring_invoice_amount = " . (100 * $c) . ", recurring_invoice_currency_code = 'USD', recurring_invoice_category_id = 0, recurring_invoice_client_id = $c");
    $q("INSERT INTO rmm_alerts SET client_id = $c, integration_id = 1, severity = 'error', status = 'new', message = '$n alert'");
    $q("INSERT INTO projects SET project_prefix = 'P', project_number = $c, project_name = '$n project', project_description = '', project_client_id = $c");
}
$q("INSERT INTO expenses SET expense_description = 'Company expense', expense_date = CURRENT_DATE, expense_amount = 4321, expense_currency_code = 'USD', expense_category_id = 0, expense_account_id = 0, expense_vendor_id = 0, expense_client_id = 0");

$sign = function (string $who) use (&$app, $pw): void { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$who@scratch.test", 'password' => $pw], $who); };
$web = function (string $who, string $page) use (&$app): array { [$s, , $b] = scratchHttp($app, 'GET', "/agent/$page", null, $who); return [$s, $b]; };
$pages = [
    'clients.php', 'tickets.php', 'contacts.php?', 'assets.php?', 'domains.php?', 'invoices.php', 'recurring_invoices.php', 'projects.php', 'rmm_alerts.php?status=all',
    'global_search.php?query=a', 'reports/ticket_by_client.php', 'reports/tickets_unbilled.php', 'reports/mrr.php', 'reports/csat.php', 'reports/rmm_health.php', 'reports/clients_with_balance.php',
];
$marks = static fn (string $body): array => array_values(array_filter(['Alpha', 'Bravo'], static fn (string $n): bool => (bool) preg_match("/$n(?: Co| person|-pc| ticket|-domain| invoice| alert| comment| project)/", $body)));
foreach (array_keys($people) as $who) { $sign($who); }
foreach ($pages as $page) {
    $wrong = [];
    foreach ($people as $who => [, , $may]) {
        [$s, $b] = $web($who, $page);
        $seen = $marks($b);
        // nobody may see more than their clients; who may see everything must see it (so the page really lists something)
        if ($s >= 500 || array_diff($seen, $may) !== [] || (count($may) === 2 && $seen !== $may && $s === 200 && $page !== 'global_search.php?query=a')) {
            $wrong[] = "$who:$s:" . implode('+', $seen);
        }
    }
    $ok("web $page" . ($wrong ? ' wrong for ' . implode(' ', $wrong) : ''), $wrong === []);
}
foreach ($people as $who => [, , $may]) {
    foreach ([1 => 'Alpha', 2 => 'Bravo'] as $c => $n) {
        [, $b] = $web($who, "client_overview.php?client_id=$c");
        $good = str_contains($b, "$n person") === in_array($n, $may, true);
        $ok("$who " . (in_array($n, $may, true) ? 'opens' : 'cannot open') . " the $n client", $good);
    }
}

// The API, with a sign-in token for the same people
foreach ($people as $who => [, , $may]) {
    $raw = bin2hex(random_bytes(16));
    $q("INSERT INTO api_tokens SET token_user_id = {$uid[$who]}, token_hash = '" . hash('sha256', $raw) . "'");
    $got = '';
    foreach (['clients', 'tickets', 'alerts?status=all&source=rmm', 'expenses', 'reports/tickets-by-client', 'reports/mrr', 'reports/csat?from=' . $year . '-01-01&to=' . ($year + 1) . '-01-31', 'reports/expiring', 'reports/clients-with-balance', "reports/expense-summary?year=$year", 'search?q=a'] as $path) {
        [$s, , $b] = scratchHttp($app, 'GET', "/api/v1/$path", null, "api-$who", '127.0.0.1', ["Authorization: Bearer $raw"]);
        $extra = array_diff($marks($b), $may);
        if ($s >= 500 || $extra !== [] || (count($may) < 2 && str_contains($b, 'Company expense'))) { $got .= " $path:$s:" . implode('+', $extra); }
    }
    $ok("API $who gets nothing outside their clients$got", $got === '');
}

// The shared checks that are not reached through those pages
define('FROM_API', true);
$GLOBALS['mysqli'] = $m;
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../api/v1/includes/api_permissions.php';
require_once __DIR__ . '/../includes/vault_reveal.php';
foreach ($people as $who => [$role, , $may]) {
    $GLOBALS['api_user_id'] = $uid[$who]; $GLOBALS['api_token_row'] = ['token_id' => 1]; $GLOBALS['legacy_api_key_auth'] = false; $GLOBALS['api_key_client_id'] = null;
    $want = count($may) === 2 ? null : ($may === [] ? [] : [1]);
    $ok("API report limit for $who", api_report_clients() === $want);
    $limited = $want !== null;
    $link = \RivetMSP\Links\LinkActor::forUser($m, $uid[$who]);
    $ok("links limit for $who", $link->restrictedClientIds() === $want && $link->canAccessClient(2) === in_array('Bravo', $may, true));
    $mcp = array_column(\RivetMSP\Mcp\McpAccess::rows($m, 'SELECT x.c FROM (SELECT 0 AS c UNION SELECT 1 UNION SELECT 2) x WHERE ' . \RivetMSP\Mcp\McpAccess::clientScope('x.c') . ' ORDER BY x.c', 'ii', [$uid[$who], $uid[$who]]), 'c');
    if ($role !== 3) { $ok("MCP scope for $who", array_map('intval', $mcp) === ($limited ? $want : [0, 1, 2])); }
    $ok("vault check for $who", vaultUserCanAccessClient($m, $uid[$who], $role === 3, 2) === in_array('Bravo', $may, true) && vaultUserCanAccessClient($m, $uid[$who], $role === 3, 0) === !$limited);
}
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
