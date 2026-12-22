<?php
// Document prefixes may contain an apostrophe: create and copy through the real pages' handlers on a SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/prefix_apostrophe_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$m->query("INSERT INTO clients SET client_id = 5, client_name = 'Alpha Co', client_created_at = NOW()");
$p = $m->real_escape_string("O'B-");
$m->query("UPDATE settings SET config_invoice_prefix = '$p', config_quote_prefix = '$p', config_ticket_prefix = '$p', config_project_prefix = '$p', config_recurring_invoice_prefix = '$p', config_module_enable_accounting = 1, config_module_enable_ticketing = 1, config_invoice_next_number = 1, config_quote_next_number = 1, config_ticket_next_number = 1, config_project_next_number = 1, config_recurring_invoice_next_number = 1");
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'ada@scratch.test', 'password' => $pw], 'ada');
[, , $pb] = scratchHttp($app, 'GET', '/agent/clients.php', null, 'ada');
preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); $csrf = $cc[1] ?? '';
if ($csrf === '') { preg_match('/csrf_token=([A-Za-z0-9_\-]+)/', $pb, $cc); $csrf = $cc[1] ?? ''; }
$post = function (string $from, array $f) use (&$app, $csrf) { return scratchHttp($app, 'POST', '/agent/post.php', ['csrf_token' => $csrf] + $f, 'ada', '127.0.0.1', ['Referer: ' . $app['base'] . "/agent/$from.php"]); };
$prefixes = function (string $table, string $col) use ($m): array { return array_map(static fn (array $r): string => (string) $r[0], $m->query("SELECT $col FROM $table ORDER BY 1")->fetch_all()); };
$flash = function () use (&$app): string { return scratchHttp($app, 'GET', '/agent/clients.php', null, 'ada')[2]; };

$post('invoices', ['add_invoice' => 1, 'client' => 5, 'client_id' => 5, 'date' => '2026-01-05', 'category' => 0, 'scope' => 'first', 'invoice_discount' => 0]);
$seen = $flash();
$ok('a new invoice is created with the prefix as typed', $prefixes('invoices', 'invoice_prefix') === ["O'B-"]);
$ok('and the message about it has no backslash', !str_contains($seen, "O\\'B-") && !str_contains($seen, "O\\\\'B-"));
$post('quotes', ['add_quote' => 1, 'client' => 5, 'client_id' => 5, 'date' => '2026-01-05', 'expire' => '2026-02-05', 'category' => 0, 'scope' => 'q']);
$seen = $flash();
$ok('a new quote too', $prefixes('quotes', 'quote_prefix') === ["O'B-"]);
$ok('and its message has no backslash', !str_contains($seen, "O\\'B-"));
$iid = (int) $m->query('SELECT invoice_id FROM invoices LIMIT 1')->fetch_row()[0]; $qid = (int) $m->query('SELECT quote_id FROM quotes LIMIT 1')->fetch_row()[0];
$post('invoices', ['add_invoice_copy' => 1, 'invoice_id' => $iid, 'date' => '2026-01-06']);
$ok('a copied invoice', $prefixes('invoices', 'invoice_prefix') === ["O'B-", "O'B-"]);
$post('quotes', ['add_quote_copy' => 1, 'quote_id' => $qid, 'client_id' => 5, 'date' => '2026-01-06', 'expire' => '2026-02-06']);
$ok('a copied quote', $prefixes('quotes', 'quote_prefix') === ["O'B-", "O'B-"]);
$m->query("UPDATE quotes SET quote_status = 'Accepted' WHERE quote_id = $qid");
$post('quotes', ['add_quote_to_invoice' => 1, 'quote_id' => $qid, 'date' => '2026-01-07', 'client_net_terms' => 30]);
$ok('an invoice made from a quote', count($prefixes('invoices', 'invoice_prefix')) === 3 && array_unique($prefixes('invoices', 'invoice_prefix')) === ["O'B-"]);
$post('tickets', ['add_ticket' => 1, 'client_id' => 5, 'assigned_to' => 0, 'contact_id' => 0, 'category_id' => 0, 'subject' => 's', 'priority' => 'Low', 'details' => 'd', 'vendor_ticket_number' => '', 'vendor_id' => 0, 'asset_id' => 0, 'location_id' => 0, 'ticket_template_id' => 0]);
$ok('a new ticket', $prefixes('tickets', 'ticket_prefix') === ["O'B-"]);
$post('projects', ['add_project' => 1, 'name' => 'p', 'description' => '', 'due_date' => '2026-03-01', 'project_manager' => 0, 'client_id' => 5, 'project_template_id' => 0]);
$ok('a new project', $prefixes('projects', 'project_prefix') === ["O'B-"]);
$post('recurring_invoices', ['add_recurring_invoice' => 1, 'client_id' => 5, 'frequency' => 'month', 'start_date' => '2026-02-01', 'category' => 0, 'scope' => 'r']);
$ok('a new recurring invoice', $prefixes('recurring_invoices', 'recurring_invoice_prefix') === ["O'B-"]);
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
