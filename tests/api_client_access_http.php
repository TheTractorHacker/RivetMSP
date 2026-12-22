<?php
// API reports and lists follow the same client access as the pages. SCRATCH database only.
// Run: bash tests/lib/with_scratch_db.sh php tests/api_client_access_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
$pw = 'Correct-Horse-9-Battery';
$year = (int) date('Y');

// Roles: administrator, technician with every report's module, technician without report rights
$mods = [];
foreach (['module_reporting', 'module_support', 'module_financial', 'module_sales', 'module_rmm_alerts', 'module_rmm_alerts_ack'] as $name) {
    $row = $m->query("SELECT module_id FROM modules WHERE module_name = '$name'")->fetch_row();
    if (!$row) { $q("INSERT INTO modules SET module_name = '$name', module_description = ''"); $mods[$name] = (int) $m->insert_id; } else { $mods[$name] = (int) $row[0]; }
}
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 4, role_name = 'NoReports', role_is_admin = 0, role_description = ''");
foreach ($mods as $name => $id) {
    $q("REPLACE INTO user_role_permissions SET user_role_id = 2, module_id = $id, user_role_permission_level = 2");
    if ($name !== 'module_reporting') { $q("REPLACE INTO user_role_permissions SET user_role_id = 4, module_id = $id, user_role_permission_level = 2"); }
}
$mk = function (string $name, int $role) use (&$app, $pw, $q): int {
    $id = scratchMkUser($app, $name, strtolower($name) . '@scratch.test', $pw);
    $q("UPDATE users SET user_role_id = $role WHERE user_id = $id");
    return $id;
};
$admin = $mk('Ada', 3); $free = $mk('Finn', 2); $lim = $mk('Lee', 2); $noRep = $mk('Nora', 4);
$q("INSERT INTO user_client_permissions SET user_id = $lim, client_id = 1");
$q("INSERT INTO user_client_permissions SET user_id = $noRep, client_id = 1");
$q("INSERT INTO user_client_permissions SET user_id = $admin, client_id = 1");   // an administrator is never limited

// Two clients; everything of the second one is named Bravo and is bigger
foreach ([1 => ['Alpha', 1], 2 => ['Bravo', 2]] as $c => [$n, $k]) {
    $q("INSERT INTO clients SET client_id = $c, client_name = '$n Co', client_created_at = NOW()");
    for ($i = 0; $i < $k; $i++) {
        $q("INSERT INTO tickets SET ticket_number = " . ($c * 100 + $i) . ", ticket_subject = '$n ticket', ticket_details = '', ticket_priority = 'High', ticket_status = 1, ticket_client_id = $c, ticket_assigned_to = $free, ticket_created_by = $free, ticket_billable = 1, ticket_invoice_id = 0, ticket_closed_at = NOW(), ticket_resolved_at = NOW(), ticket_csat_rating = 5, ticket_csat_comment = '$n comment', ticket_csat_rated_at = NOW()");
        $t = (int) $m->insert_id;
        $q("INSERT INTO ticket_replies SET ticket_reply = 'x', ticket_reply_type = 'Internal', ticket_reply_time_worked = '01:00:00', ticket_reply_by = $free, ticket_reply_ticket_id = $t");
        $q("INSERT INTO tickets SET ticket_number = " . ($c * 100 + 50 + $i) . ", ticket_subject = '$n open', ticket_details = '', ticket_priority = 'High', ticket_status = 1, ticket_client_id = $c, ticket_assigned_to = $free");
    }
    $q("INSERT INTO domains SET domain_name = '" . strtolower($n) . ".test', domain_expire = CURRENT_DATE + INTERVAL 10 DAY, domain_client_id = $c");
    $q("INSERT INTO certificates SET certificate_name = '$n cert', certificate_issued_by = 'x', certificate_expire = CURRENT_DATE + INTERVAL 10 DAY, certificate_client_id = $c");
    $q("INSERT INTO domains SET domain_name = '" . strtolower($n) . "-far.test', domain_expire = CURRENT_DATE + INTERVAL 900 DAY, domain_client_id = $c");
    $q("INSERT INTO recurring_invoices SET recurring_invoice_number = $c, recurring_invoice_frequency = 'month', recurring_invoice_next_date = CURRENT_DATE, recurring_invoice_status = 1, recurring_invoice_amount = " . (100 * $k) . ", recurring_invoice_currency_code = 'USD', recurring_invoice_category_id = 0, recurring_invoice_client_id = $c");
    $q("INSERT INTO invoices SET invoice_number = $c, invoice_status = 'Sent', invoice_date = CURRENT_DATE, invoice_due = CURRENT_DATE, invoice_amount = " . (1000 * $k) . ", invoice_currency_code = 'USD', invoice_category_id = 0, invoice_client_id = $c, invoice_url_key = 'k$c'");
    $q("INSERT INTO rmm_alerts SET client_id = $c, integration_id = 1, severity = 'error', status = 'new', message = '$n alert'");
    $q("INSERT INTO notifications SET notification_type = 'Ticket', notification = '$n note', notification_client_id = $c, notification_user_id = $admin");
    $q("INSERT INTO notifications SET notification_type = 'Ticket', notification = '$n note', notification_client_id = $c, notification_user_id = $lim");
}
$q("INSERT INTO rmm_alerts SET client_id = NULL, integration_id = 1, severity = 'error', status = 'new', message = 'Unmatched Bravo-laptop alert'");
$orphan = (int) $m->insert_id;
$alphaAlert = (int) $m->query("SELECT id FROM rmm_alerts WHERE client_id = 1")->fetch_row()[0];
$bravoAlert = (int) $m->query("SELECT id FROM rmm_alerts WHERE client_id = 2")->fetch_row()[0];

// Callers
$tok = function (int $uid) use ($q): array { $raw = bin2hex(random_bytes(16)); $q("INSERT INTO api_tokens SET token_user_id = $uid, token_hash = '" . hash('sha256', $raw) . "'"); return ["Authorization: Bearer $raw"]; };
$key = function (int $client) use ($q): array { $raw = bin2hex(random_bytes(24)); $q("INSERT INTO api_keys SET api_key_name = 'k$client', api_key_secret = '" . hash('sha256', $raw) . "', api_key_decrypt_hash = '', api_key_expire = CURRENT_DATE + INTERVAL 30 DAY, api_key_client_id = $client, api_key_permission = 'write'"); return ["X-Api-Key: $raw"]; };
$H = ['admin' => $tok($admin), 'free' => $tok($free), 'lim' => $tok($lim), 'norep' => $tok($noRep), 'key_all' => $key(0), 'key_one' => $key(1)];
$api = function (string $who, string $path, string $method = 'GET', array|string|null $body = null) use (&$app, $H): array {
    [$s, , $b] = scratchHttp($app, $method, "/api/v1/$path", $body, "api-$who", '127.0.0.1', $H[$who] ?? []);
    return [$s, json_decode($b, true), $b];
};

$sum = static fn (array $rows, string $k) => array_sum(array_column($rows, $k));
$ids = static function (array $rows): array { $i = array_map('intval', array_column($rows, 'client_id')); sort($i); return $i; };
// What each report says, reduced to one comparable value: [full view, one-client view]
$reports = [
    'time' => [fn ($d) => $ids($d['entries']), [1, 2], [1]],
    'tickets' => [fn ($d) => $sum($d['months'], 'count'), 6, 2],
    'tickets-by-client' => [fn ($d) => $ids($d['clients']), [1, 2], [1]],
    'time-by-tech' => [fn ($d) => $sum($d['technicians'], 'seconds_worked'), 10800, 3600],
    'tech-performance' => [fn ($d) => $sum($d['technicians'], 'open_tickets'), 3, 1],
    'technician-performance' => [fn ($d) => [$d['totals']['total_seconds'], $d['totals']['tickets_closed']], [10800, 3], [3600, 1]],
    'service-desk' => [fn ($d) => $sum(array_map(fn ($n) => ['n' => $n], $d['volume']['opened']), 'n'), 6, 2],
    'csat' => [fn ($d) => count($d['feedback']), 3, 1],
    'mrr' => [fn ($d) => (int) $d['mrr'], 300, 100],
    'rmm-health' => [fn ($d) => $d['totals']['total'], 3, 1],
    'unbilled-tickets' => [fn ($d) => $ids($d['clients']), [1, 2], [1]],
    'clients-with-balance' => [fn ($d) => $ids($d['clients']), [1, 2], [1]],
    'overview' => [fn ($d) => $sum($d['by_priority'], 'count'), 3, 1],
    'expiring?type=domains' => [fn ($d) => array_column($d['items'], 'name'), ['alpha.test', 'bravo.test'], ['alpha.test']],
    'expiring?type=certificates' => [fn ($d) => array_column($d['items'], 'name'), ['Alpha cert', 'Bravo cert'], ['Alpha cert']],
];
foreach (['admin' => false, 'free' => false, 'key_all' => false, 'lim' => true, 'key_one' => true] as $who => $limited) {
    foreach ($reports as $path => [$pick, $full, $one]) {
        // the scratch database clock is UTC, so the range runs a little past the server's today
        [$s, $d, $raw] = $api($who, "reports/$path" . (str_contains($path, '?') ? '&' : '?') . "from=$year-01-01&to=" . ($year + 1) . '-01-31');
        $got = $s === 200 ? $pick($d) : "HTTP $s $raw";
        if (is_array($got) && str_starts_with($path, 'expiring')) { sort($got); }
        $want = $limited ? $one : $full;
        $good = $got === $want && (!$limited || !str_contains($raw, 'Bravo'));
        $ok("$who reports/$path" . ($good ? '' : ' got ' . json_encode($got)), $good);
    }
}

// Income, expense and profit and loss follow the same limit; money without a client is company money
$q("INSERT INTO categories SET category_id = 901, category_name = 'Sales', category_type = 'Income', category_color = 'blue'");
$q("INSERT INTO categories SET category_id = 902, category_name = 'Costs', category_type = 'Expense', category_color = 'red'");
$q("UPDATE invoices SET invoice_category_id = 901");
foreach ([1 => 10, 2 => 20] as $c => $v) {
    $inv = (int) $m->query("SELECT invoice_id FROM invoices WHERE invoice_client_id = $c")->fetch_row()[0];
    $q("INSERT INTO payments SET payment_date = CURRENT_DATE, payment_amount = $v, payment_currency_code = 'USD', payment_account_id = 1, payment_invoice_id = $inv");
}
foreach ([0 => [5000, 7000], 1 => [1, 3], 2 => [2, 4]] as $c => [$rev, $cost]) {
    $q("INSERT INTO revenues SET revenue_date = CURRENT_DATE, revenue_amount = $rev, revenue_currency_code = 'USD', revenue_category_id = 901, revenue_account_id = 1, revenue_client_id = $c");
    $q("INSERT INTO expenses SET expense_description = 'x', expense_date = CURRENT_DATE, expense_amount = $cost, expense_currency_code = 'USD', expense_category_id = 902, expense_account_id = 1, expense_vendor_id = 1, expense_client_id = $c");
}
$statements = [   // [every client, client 1 only]
    'income-summary' => [fn ($d) => (int) $d['grand_total'], 5033, 11],
    'expense-summary' => [fn ($d) => (int) $d['grand_total'], 7007, 3],
    'profit-loss' => [fn ($d) => [(int) array_sum(array_column($d['months'], 'income')), (int) array_sum(array_column($d['months'], 'expense'))], [5033, 7007], [11, 3]],
];
foreach (['admin' => false, 'free' => false, 'key_all' => false, 'lim' => true, 'key_one' => true] as $who => $limited) {
    foreach ($statements as $path => [$pick, $full, $one]) {
        [$s, $d, $raw] = $api($who, "reports/$path?year=$year");
        $got = $s === 200 ? $pick($d) : "HTTP $s $raw";
        $good = $got === ($limited ? $one : $full) && ($d['scope'] ?? null) === ($limited ? 'limited' : 'all');
        $ok("$who reports/$path" . ($good ? '' : ' got ' . json_encode($got) . ' scope ' . json_encode($d['scope'] ?? null)), $good);
    }
}
$denied = true;
foreach (array_merge(array_keys($reports), ['income-summary', 'expense-summary', 'profit-loss']) as $path) { [$s] = $api('norep', "reports/$path"); $denied = $denied && $s === 403; }
$ok('without report rights every report is refused', $denied);
[$s] = scratchHttp($app, 'GET', '/api/v1/reports/mrr', null, 'anon');
$ok('no sign-in: refused', $s === 401);
[$s, $d] = $api('admin', 'reports/expiring?type=domains&days=100000');
$ok('days has a maximum', $s === 200 && $d['days'] === 365 && !in_array('alpha-far.test', array_column($d['items'], 'name'), true));

// The same people on the web pages
$web = function (string $email, string $page) use (&$app, $pw): string {
    static $in = [];
    if (empty($in[$email])) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw], $email); $in[$email] = true; }
    [$s, , $b] = scratchHttp($app, 'GET', "/agent/$page", null, $email);
    return $s === 200 ? $b : "HTTP $s";
};
foreach (['reports/ticket_by_client.php', 'reports/tickets_unbilled.php', 'reports/mrr.php', 'reports/csat.php', 'reports/rmm_health.php', 'rmm_alerts.php?status=all'] as $page) {
    $a = $web('ada@scratch.test', $page); $l = $web('lee@scratch.test', $page);
    $ok("web $page: administrator sees the second client, the one-client user does not", str_contains($a, 'Bravo') && str_contains($l, '<') && !str_contains($l, 'Bravo'));
}

// Alerts follow the web list: a limited caller sees only their clients' alerts
foreach (['admin' => 3, 'free' => 3, 'key_all' => 3, 'lim' => 1, 'key_one' => 1] as $who => $n) {
    [$s, $d, $raw] = $api($who, 'alerts?status=all&source=rmm');
    $ok("$who alerts list has $n" . (($d['total'] ?? null) === $n ? '' : " (got $s " . ($d['total'] ?? '?') . ')'), ($d['total'] ?? null) === $n && ($n === 3 || !str_contains($raw, 'Bravo')));
}
foreach (['lim', 'key_one'] as $who) {
    foreach (['orphan' => $orphan, 'other client' => $bravoAlert] as $label => $aid) {
        [$s] = $api($who, 'alerts', 'POST', (string) json_encode(['source' => 'rmm', 'id' => $aid, 'action' => 'resolve']));
        $ok("$who cannot resolve the $label alert", $s === 403);
    }
    [$s] = $api($who, 'alerts', 'POST', (string) json_encode(['source' => 'rmm', 'id' => $alphaAlert, 'action' => 'acknowledge']));
    $ok("$who can acknowledge their own client's alert", $s === 200);
}
[$s] = $api('free', 'alerts', 'POST', (string) json_encode(['source' => 'rmm', 'id' => $orphan, 'action' => 'resolve']));
$ok('an unlimited user can still resolve an alert with no client', $s === 200);

// Notifications: marking read reaches only what the list shows (the lists do not exempt an administrator with client rows, so drop Ada's)
$q("DELETE FROM user_client_permissions WHERE user_id = $admin");
$open = fn (int $uid, int $client): int => (int) $m->query("SELECT COUNT(*) FROM notifications WHERE notification_user_id = $uid AND notification_client_id = $client AND notification_dismissed_at IS NULL")->fetch_row()[0];
$nid = (int) $m->query("SELECT notification_id FROM notifications WHERE notification_user_id = $admin AND notification_client_id = 2")->fetch_row()[0];
$api('key_one', "notifications/$nid/read", 'POST', '');
$ok('a limited key cannot mark another client\'s notification read', $open($admin, 2) === 1);
$api('key_one', 'notifications/read-all', 'POST', '');
$ok('read-all with a limited key leaves other clients\' notifications', $open($admin, 2) === 1 && $open($admin, 1) === 0);
$api('lim', 'notifications/read-all', 'POST', '');
$ok('read-all by a limited user likewise', $open($lim, 2) === 1 && $open($lim, 1) === 0);
$api('key_all', 'notifications/read-all', 'POST', '');
$ok('an unlimited key still marks all', $open($admin, 2) === 0);
[$s] = $api('key_one', 'notifications/stream');
$ok('the live stream is refused for a limited key', $s === 403);
foreach (['key_all', 'lim'] as $who) { [$s] = $api($who, 'notifications/stream'); $ok("$who still opens the stream", $s === 200); }

// Expenses: a limited key must name its client
$exp = ['description' => 'e', 'amount' => '5', 'date' => date('Y-m-d')];
[$s] = $api('key_one', 'expenses', 'POST', $exp);
$ok('limited key: expense without a client refused', $s === 403);
[$s] = $api('key_one', 'expenses', 'POST', $exp + ['client_id' => 2]);
$ok('limited key: expense for another client refused', $s === 403);
[$s] = $api('key_one', 'expenses', 'POST', $exp + ['client_id' => 1]);
$ok('limited key: expense for its client saved', $s === 201);
[$s] = $api('key_all', 'expenses', 'POST', $exp);
$ok('unlimited key: expense without a client saved', $s === 201);
$ok('nothing else was written', (int) $m->query('SELECT COUNT(*) FROM expenses WHERE expense_description = \'e\'')->fetch_row()[0] === 2);

// The helper itself, for callers the router should never produce
define('FROM_API', true);
require_once __DIR__ . '/../api/v1/includes/api_permissions.php';
$GLOBALS['mysqli'] = $m;
$as = function (?int $uid, bool $token, bool $legacy, ?int $keyClient) { $GLOBALS['api_user_id'] = $uid; $GLOBALS['api_token_row'] = $token ? ['token_id' => 1] : null; $GLOBALS['legacy_api_key_auth'] = $legacy; $GLOBALS['api_key_client_id'] = $keyClient; return function_exists('api_report_clients') ? api_report_clients() : 'missing'; };
$ok('unknown kind of caller: nothing', $as($free, false, false, null) === []);
$ok('no user: nothing', $as(null, true, false, null) === []);
$ok('a user that cannot be read: nothing', $as(999999, true, false, null) === []);
$ok('key limited to a client its user may not see: nothing', $as($lim, false, true, 2) === []);
$ok('unlimited key acting as a limited user keeps the user limit', $as($lim, false, true, null) === [1]);

echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
