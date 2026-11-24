<?php
// RT-1121 round 3 MONEY: bulk payment currency (M2), stock read without a table lock, binlog STATEMENT fallback, inactive-provider card limit, gateway status
// written once under the lock, charge attempt settled after the payment is recorded, cron late-fee lock timeout, client scoping of revenue lists, no webhook
// fan-out of stripe./accounting. audit events, Pax8 gated to sales, parsePositiveMoney cap. The real bulk handler runs on a scratch DB.
// Run: SCRATCH_TABLES="users user_roles user_settings user_client_permissions logs clients contacts invoices payments accounts history companies settings email_queue product_stock products payment_providers" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r3_money_misc.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$src = fn (string $f) => file_get_contents(dirname(__DIR__) . '/' . $f);
$hash = password_hash('x', PASSWORD_DEFAULT);
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','$hash',1,1,1)");
$m->query("INSERT INTO clients (client_id, client_name, client_currency_code) VALUES (1,'EUR client','EUR')");
$m->query("INSERT INTO accounts (account_id, account_name, account_currency_code) VALUES (1,'Checking','USD')");
// invoice #11 USD 30 (older), invoice #12 EUR 50; company currency in the session is whatever the harness has (not relied on)
$m->query("INSERT INTO invoices (invoice_id, invoice_client_id, invoice_status, invoice_amount, invoice_prefix, invoice_number, invoice_currency_code, invoice_url_key, invoice_date, invoice_due) VALUES
    (11,1,'Sent',30,'INV-',1,'USD','k1','2026-01-01','2026-02-01'), (12,1,'Sent',50,'INV-',2,'EUR','k2','2026-01-02','2026-02-01')");
$bulk = fn (array $p) => runPostHandler('../post/payment.php', 1, ['add_bulk_payment' => 1, 'client_id' => 1, 'date' => date('Y-m-d'), 'account' => 1, 'payment_method' => 'Cash', 'reference' => 'r', 'email_receipt' => 0] + $p);

[$o, $a] = $bulk(['amount' => '20', 'currency_code' => 'EUR']);   // what the old modal posted: no "currency" field
$ok("several open currencies and no currency chosen: refused, nothing applied ($a)", str_contains($a, 'choose the currency') && (int) $one('SELECT COUNT(*) FROM payments') === 0);
[$o, $a] = $bulk(['amount' => '20', 'currency' => 'EUR']);
$ok("a EUR payment lands on the EUR invoice in EUR ($a)", $one('SELECT CONCAT(payment_invoice_id,\'/\',payment_currency_code,\'/\',payment_amount) FROM payments') === '12/EUR/20.00' && $one('SELECT invoice_status FROM invoices WHERE invoice_id = 12') === 'Partial' && $one('SELECT invoice_status FROM invoices WHERE invoice_id = 11') === 'Sent');
[$o, $a] = $bulk(['amount' => '40', 'currency' => 'EUR']);
$ok("40 EUR exceeds the 30 EUR still open: refused, not spilled onto the USD invoice ($a)", str_contains($a, 'exceeds') && (int) $one('SELECT COUNT(*) FROM payments') === 1);
[$o, $a] = $bulk(['amount' => '10', 'currency' => 'GBP']);
$ok("a currency with no open invoice is refused and named (escaped) ($a)", str_contains($a, 'no open invoice in GBP') && (int) $one('SELECT COUNT(*) FROM payments') === 1);
[$o, $a] = $bulk(['amount' => '10', 'currency' => '<b>x</b>']);
$ok('a hostile currency value is escaped in the message', !str_contains($a, '<b>'));
[$o, $a] = $bulk(['amount' => '30', 'currency' => 'USD']);
$ok("a USD payment settles the USD invoice ($a)", $one('SELECT invoice_status FROM invoices WHERE invoice_id = 11') === 'Paid' && $one("SELECT payment_currency_code FROM payments WHERE payment_invoice_id = 11") === 'USD');
$m->query("UPDATE invoices SET invoice_status = 'Paid' WHERE invoice_id = 11");
[$o, $a] = $bulk(['amount' => '5']);   // one currency open now: an old form with no currency field still works
$ok("a client with ONE open currency and no posted currency still works ($a)", (int) $one('SELECT COUNT(*) FROM payments WHERE payment_invoice_id = 12') === 2);
$modal = $src('agent/modals/payment/payment_bulk_add.php');
$ok('the modal has a currency select named "currency" listing the open currencies, with per-currency balances, and no summed hidden balance', str_contains($modal, 'name="currency"') && str_contains($modal, 'data-balance') && str_contains($modal, '$balances[$cur]') && !str_contains($modal, 'SUM(invoice_amount) AS invoice_amounts'));

// ---- parsePositiveMoney cap / interpolation
require_once dirname(__DIR__) . '/includes/billing_guards.php';
$ok('parsePositiveMoney: 99,999,999,999.99 is accepted and prints exactly', (string) parsePositiveMoney('99999999999.99') === '99999999999.99');
$ok('parsePositiveMoney: 1.0E+13 (the 500 on POST /api/v1/expenses) and every wrap-around value are refused', parsePositiveMoney('9999999999999.99') === null && parsePositiveMoney('1e19') === null && parsePositiveMoney('18446744073709551617') === null && parsePositiveMoney('9.3e18') === null && parsePositiveMoney('-1e19') === null);

// ---- cardPaymentAllowedForInvoice: an inactive / unknown provider is not "no limit"
$m->query("INSERT INTO payment_providers (payment_provider_id, payment_provider_name, payment_provider_active, payment_provider_threshold) VALUES (1,'Stripe',1,100),(2,'Old',0,50),(3,'Other',1,0)");
$ok('active provider with a threshold: below it allowed, above refused', cardPaymentAllowedForInvoice($m, 99.0, 1) && !cardPaymentAllowedForInvoice($m, 150.0, 1));
$ok('an INACTIVE provider id no longer means "no limit": refused', cardPaymentAllowedForInvoice($m, 10.0, 2) === false);
$ok('an unknown provider id is refused', cardPaymentAllowedForInvoice($m, 10.0, 99) === false);
$ok('threshold 0 on an active provider is still "no limit"; no provider id uses the active Stripe provider', cardPaymentAllowedForInvoice($m, 9999.0, 3) === true && cardPaymentAllowedForInvoice($m, 150.0) === false);

// ---- stock read: plain at READ COMMITTED, locking otherwise; no deadlock-prone table lock
$m->query("INSERT INTO products (product_id, product_name, product_type, product_price) VALUES (1,'P1','product',1),(2,'P2','product',1)");
$m->query("INSERT INTO product_stock (stock_qty, stock_note, stock_product_id) VALUES (5,'o',1),(5,'o',2)");
$b = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$b->query("SET SESSION sql_mode=''"); $m->query('SET SESSION innodb_lock_wait_timeout = 2'); $b->query('SET SESSION innodb_lock_wait_timeout = 2');
beginMoneyTransaction($b); productStockMove($b, 2, -1.0, 'B takes P2 and does not commit');   // B holds an uncommitted row for product 2
beginMoneyTransaction($m); $t = microtime(true);
$moved = productStockMove($m, 1, -1.0, 'A takes P1');
$ok('a stock move for product 1 does not wait for an uncommitted move of product 2 (it used to lock the whole table)', $moved === true && microtime(true) - $t < 1.5);
mysqli_commit($m); mysqli_commit($b);
beginMoneyTransaction($m); beginMoneyTransaction($b);
$ok('the same product is still serialised and cannot oversell: 4 left, two moves of 3', productStockMove($m, 1, -3.0, 'first') === true && (productStockMove($b, 1, -3.0, 'second') === false));
mysqli_rollback($m); mysqli_rollback($b);
$ok('the plain read is only used inside a transaction beginMoneyTransaction() opened at READ COMMITTED (a plain mysqli transaction keeps the locking read)', str_contains($src('includes/billing_guards.php'), "empty(\$GLOBALS['__money_tx_read_committed'])"));
$ok('productStockMove turns a lock timeout / deadlock exception into false instead of throwing', str_contains($src('includes/billing_guards.php'), '} catch (\Throwable $e) {' . "\n" . '        return false;   // mysqli throws (STRICT)'));

// ---- binlog STATEMENT fallback and READ COMMITTED for the charge attempt claim
$g = $src('includes/billing_guards.php');
$ok('beginMoneyTransaction stays at the session default with log_bin on and binlog_format=STATEMENT', str_contains($g, 'SELECT @@log_bin, @@binlog_format') && str_contains($g, "=== 'STATEMENT'") && preg_match('/if \(\$rc_ok\) \{\s*try \{\s*@mysqli_query\(\$mysqli, .SET TRANSACTION ISOLATION LEVEL READ COMMITTED/', $g) === 1);
$ok('chargeAttemptClaim opens a READ COMMITTED money transaction', str_contains($src('includes/charge_attempts.php'), "beginMoneyTransaction(\$mysqli);   // R3") && !str_contains($src('includes/charge_attempts.php'), "mysqli_begin_transaction(\$mysqli);\n        \$inv ="));

// ---- gateway status is written once, under the invoice lock
$h = $src('guest/payment_webhook.php'); $gp = $src('guest/guest_pay_invoice_stripe.php'); $cr = $src('cron/cron.php');
$ok('webhook and guest return page no longer recompute and UPDATE the invoice status after the locked recording', !str_contains($h, "UPDATE invoices SET invoice_status = '\$invoice_status'") && !str_contains($gp, "UPDATE invoices SET invoice_status = '\$invoice_status'") && str_contains($h, 'stripePaymentFinalStatus($mysqli, $invoice_id, $pi_id)') && str_contains($gp, 'stripePaymentFinalStatus($mysqli, $invoice_id, $pi_id)'));
$ok('autopay does not write the status a second time either', !str_contains($cr, "UPDATE invoices SET invoice_status = '\$autopay_status'") && str_contains($cr, 'stripePaymentFinalStatus($mysqli, $invoice_id, $pi_id)'));
$m->query("INSERT INTO invoices (invoice_id, invoice_client_id, invoice_status, invoice_amount, invoice_prefix, invoice_number, invoice_currency_code, invoice_url_key) VALUES (20,1,'Cancelled',100,'INV-',20,'USD','k20'),(21,1,'Sent',100,'INV-',21,'USD','k21')");
foreach ([20, 21] as $iv) { $GLOBALS['__stripe_payment_state'] = null; $id = insertStripePaymentOnce($m, '2026-11-23', 100, 'USD', 1, 'Stripe', "pi_r3_$iv", $iv); }
$st20 = (string) $one('SELECT invoice_status FROM invoices WHERE invoice_id = 20'); $st21 = (string) $one('SELECT invoice_status FROM invoices WHERE invoice_id = 21');
$ok('insertStripePaymentOnce leaves a Cancelled invoice Cancelled and settles a Sent one as Paid', $st20 === 'Cancelled' && $st21 === 'Paid');
$GLOBALS['__stripe_payment_state'] = null; insertStripePaymentOnce($m, '2026-11-23', 10, 'USD', 1, 'Stripe', 'pi_r3_20b', 20);
$final = stripePaymentFinalStatus($m, 20, 'pi_r3_20b');
$ok('stripePaymentFinalStatus on a late payment to a Cancelled invoice: status stays Cancelled, billing gets a review row', $final === 'Cancelled' && $one('SELECT invoice_status FROM invoices WHERE invoice_id = 20') === 'Cancelled' && (int) $one("SELECT COUNT(*) FROM history WHERE history_invoice_id = 20 AND history_status = 'Payment needs review'") === 1);   // R4: the label (the money IS recorded)
$m->query("UPDATE invoices SET invoice_status = 'Partial' WHERE invoice_id = 21");   // a concurrent locked edit sets Partial after the commit
$GLOBALS['__stripe_payment_state'] = ['status' => 'Paid', 'status_before' => 'Sent', 'overpaid_cents' => 0] + ($GLOBALS['__stripe_payment_state'] ?? []);
$stripe_final = stripePaymentFinalStatus($m, 21, 'pi_r3_21');
$ok('...and it does not overwrite a status a concurrent locked edit set after the commit (Partial stays Partial)', $one('SELECT invoice_status FROM invoices WHERE invoice_id = 21') === 'Partial');

// ---- settle after record; cron lock timeout; scoping; fan-out; Pax8
$ok('the webhook settles the charge attempt only AFTER insertStripePaymentOnce', strpos($h, 'insertStripePaymentOnce(') < strrpos($h, "chargeAttemptSettleIntent(\$mysqli, \$pi_id, \$invoice_id, moneyToCents(\$pi_amount_paid), 'succeeded')") && substr_count($h, "chargeAttemptSettleIntent(\$mysqli, \$pi_id, \$invoice_id") === 1);
$ok('cron late fee: invoiceLockForUpdate is wrapped in try/catch, the claim marker is taken back and the loop continues', preg_match('/try \{\s*\$late_locked = invoiceLockForUpdate\(\$mysqli, \$invoice_id\);\s*\} catch \(\\\\Throwable \$e\) \{.*?DELETE FROM history WHERE history_invoice_id = \$invoice_id AND history_description = \'\$overdue_marker\'.*?continue;/s', $cr) === 1);
$ok('revenues, recurring expenses and the expenses vendor filter are client-scoped', str_contains($src('agent/revenues.php'), "clientScopeSql('revenue_client_id', true)") && str_contains($src('agent/recurring_expenses.php'), "clientScopeSql('recurring_expense_client_id', true)") && str_contains($src('agent/expenses.php'), "clientScopeSql('expense_client_id', true)"));
$ok('stripe. and accounting. audit events are not fanned out to webhooks / event rules', preg_match("/NO_FANOUT_PREFIXES = \[[^\]]*'stripe\.'[^\]]*'accounting\.'/", $src('src/Core/CoreBridge.php')) === 1);
$f = $src('functions.php');
preg_match("/'module_support'\s+=> \[(.*?)\],\s*'module_credential'/s", $f, $ms); preg_match("/'module_sales'\s+=> \[(.*?)\],/", $f, $sl);
$ok('Pax8 log rows (prices) belong to module_sales, not module_support', !str_contains($ms[1] ?? '', 'Pax8') && str_contains($sl[1] ?? '', 'Pax8'));
$ok('the client delete refusal keeps the invoice / payment counts out of the activity-log text', !str_contains($src('agent/post/client.php'), '{$money[\'invoices\']} invoices, {$money[\'payments\']} payments); archive'));
exit($fail ? 1 : 0);
