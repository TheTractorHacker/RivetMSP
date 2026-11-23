<?php
// RT-1121 MSP-MONEY-3: GET agent/post.php?delete_client needed only module_client 3 and then hard-deleted the client's invoices, payments, history and logs with no
// trace. Now: module_sales AND module_financial level 3 as well (admin has all); a client with a financial record is refused unless an administrator adds the
// explicit confirmation; the activity log is no longer purged; a chained audit event with counts and totals is written BEFORE the delete (and the delete is
// refused when it cannot be written). The REAL handler (agent/post/client.php) runs in child processes against a scratch DB.
// Run: SCRATCH_TABLES="calendars clients api_keys certificates documents contacts assets domains calendar_events files folders invoices invoice_items payments history locations credentials logs networks notifications quotes quote_items recurring_invoices recurring_invoice_items revenues recurring_tickets services shared_items software tickets ticket_replies ticket_views trips vendors audit_events platform_settings settings modules user_role_permissions user_client_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_money_3.php
if (($argv[1] ?? '') === 'child') {
    // ---- child: the handler exactly as post.php runs it, with the session set from argv ----
    [, , $role, $cid, $confirm] = $argv;
    if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
    mysqli_report(MYSQLI_REPORT_OFF);
    $mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
    $mysqli->query("SET SESSION sql_mode=''");
    chdir(dirname(__DIR__) . '/agent');
    $session_name = 'Tester'; $session_user_id = 7; $session_ip = '127.0.0.1'; $session_user_agent = 'test';
    $session_is_admin = $role === 'admin'; $session_user_role = $role === 'admin' ? 1 : 5;
    $config_base_url = 'x.test'; $GLOBALS['config_settings_enc_key'] = bin2hex(random_bytes(32));
    $_SESSION = ['csrf_token' => 'tok']; $_GET = ['delete_client' => $cid, 'csrf_token' => 'tok'] + ($confirm === '1' ? ['confirm_ledger_delete' => '1'] : []);
    define('FROM_POST_HANDLER', 1);
    require dirname(__DIR__) . '/vendor/autoload.php';
    require dirname(__DIR__) . '/functions.php';
    register_shutdown_function(function () { echo "\nFLASH " . json_encode($_SESSION['alert_message'] ?? ''); });
    require dirname(__DIR__) . '/agent/post/client.php';
    exit;
}
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$db = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$db->query("SET SESSION sql_mode=''");
$run = function (string $role, int $cid, bool $confirm = false) { $o = []; exec('php ' . escapeshellarg(__FILE__) . ' child ' . $role . ' ' . $cid . ' ' . ($confirm ? 1 : 0) . ' 2>&1', $o); return implode("\n", $o); };
$one = fn (string $q) => (int) $db->query($q)->fetch_row()[0];
$db->query("INSERT INTO modules (module_id, module_name) VALUES (1,'module_client'),(2,'module_sales'),(3,'module_financial')");
$db->query("INSERT INTO user_role_permissions (user_role_id, module_id, user_role_permission_level) VALUES (5,1,3)");   // role 5: module_client 3 only (the attacker's custom role)
$seed = function (int $cid, bool $money) use ($db) {
    $db->query("INSERT INTO clients (client_id, client_name) VALUES ($cid, 'Client $cid')");
    $db->query("INSERT INTO invoices (invoice_id, invoice_client_id, invoice_status, invoice_amount) VALUES ($cid" . "1, $cid, '" . ($money ? 'Paid' : 'Draft') . "', 100)");
    $db->query("INSERT INTO invoice_items (item_id, item_invoice_id, item_total) VALUES ($cid" . "1, $cid" . "1, 100)");
    if ($money) { $db->query("INSERT INTO payments (payment_id, payment_invoice_id, payment_amount, payment_date) VALUES ($cid" . "1, $cid" . "1, 100, '2026-01-01')"); $db->query("INSERT INTO history (history_status, history_description, history_invoice_id) VALUES ('Paid','x', $cid" . "1)"); }
    $db->query("INSERT INTO logs (log_type, log_action, log_description, log_client_id) VALUES ('Invoice','Payment','Payment of 100 added', $cid)");
};
$state = fn (int $cid) => ['client' => $one("SELECT COUNT(*) FROM clients WHERE client_id = $cid"), 'invoices' => $one("SELECT COUNT(*) FROM invoices WHERE invoice_client_id = $cid"), 'payments' => $one("SELECT COUNT(*) FROM payments WHERE payment_invoice_id = $cid" . "1"), 'logs' => $one("SELECT COUNT(*) FROM logs WHERE log_client_id = $cid AND log_type <> 'Client'")];

// 1. the attack: module_client 3 only
$seed(10, true);
$out = $run('limited', 10);
$ok('module_client 3 alone is denied (no sales/financial level)', $state(10)['client'] === 1 && $state(10)['payments'] === 1 && $state(10)['invoices'] === 1);
// 2. an administrator without the confirmation
$out = $run('admin', 10);
$ok('an administrator is refused too while the client has a financial record (no confirmation)', $state(10)['client'] === 1 && $state(10)['payments'] === 1);
$ok('...the refusal is logged', $one("SELECT COUNT(*) FROM logs WHERE log_type = 'Client' AND log_action = 'Delete Refused'") === 1);
// 3. a role with sales+financial 3 but not an administrator
$db->query("INSERT INTO user_role_permissions (user_role_id, module_id, user_role_permission_level) VALUES (5,2,3),(5,3,3)");
$run('limited', 10, true);
$ok('a non-administrator cannot override even with the confirmation parameter', $state(10)['client'] === 1 && $state(10)['payments'] === 1);
// 4. administrator with the explicit confirmation
$before = $state(10);
$out = $run('admin', 10, true);
$ok('administrator + explicit confirmation deletes the client and its ledger', $state(10)['client'] === 0 && $state(10)['payments'] === 0 && $state(10)['invoices'] === 0);
$ok('the client activity log is NOT purged with the client', $one("SELECT COUNT(*) FROM logs WHERE log_client_id = 10 AND log_type = 'Invoice'") === 1);
$ev = $db->query("SELECT summary, metadata_json FROM audit_events WHERE event_type = 'client.delete' ORDER BY audit_id DESC LIMIT 1")->fetch_assoc();
$meta = $ev ? (json_decode((string) $ev['metadata_json'], true) ?: []) : [];
$ok('a chained audit event with the counts and totals was written', $ev !== null && ($meta['financial']['payments'] ?? 0) === 1 && (float) ($meta['financial']['payments_total'] ?? 0) === 100.0 && ($meta['financial']['invoices'] ?? 0) === 1 && ($meta['client_id'] ?? 0) === 10);
$ok('the delete log line names the client id (not client 0) and the destroyed totals', $one("SELECT COUNT(*) FROM logs WHERE log_type = 'Client' AND log_action = 'Deleted' AND log_client_id = 10 AND log_description LIKE '%financial record destroyed%'") === 1);

// 5. a client with no money is still deletable by the 3/3/3 role, and the audit event is written for it too
$seed(20, false);
$run('limited', 20);
$ok('a client with only a draft invoice is deleted by the sales+financial role', $state(20)['client'] === 0 && $state(20)['invoices'] === 0);
$ok('...with an audit event as well', $one("SELECT COUNT(*) FROM audit_events WHERE event_type = 'client.delete' AND entity_id = 20") === 1);
$seed(21, false); $db->query("DELETE FROM user_role_permissions WHERE module_id = 3");
$run('limited', 21);
$ok('without module_financial 3 even a no-money client is not deleted', $state(21)['client'] === 1);

// 6. fail closed: the audit trail cannot be written -> a client with money is NOT deleted
$db->query("INSERT INTO user_role_permissions (user_role_id, module_id, user_role_permission_level) VALUES (5,3,3)");
$seed(30, true); $db->query('DROP TABLE audit_events');
$run('admin', 30, true);
$ok('when the audit event cannot be written a client with a financial record is not deleted', $state(30)['client'] === 1 && $state(30)['payments'] === 1);

// 7. the money footprint helper (modal + handler)
require dirname(__DIR__) . '/includes/billing_guards.php';
$f = clientFinancialFootprint($db, 30);
$ok('clientFinancialFootprint counts non-draft invoices and payments', $f['has_money'] && $f['invoices'] === 1 && $f['payments'] === 1 && $f['payments_total'] === 100.0);
$ok('a client with only drafts has no money', !clientFinancialFootprint($db, 21)['has_money']);
exit($fail ? 1 : 0);
