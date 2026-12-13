<?php
// RT-1121 MSP-MONEY-2: money events (Invoice, Payment, Quote, Credit, Revenue, Expense, Payroll, Recurring Invoice, Auto Payment, Refund, Client ...) were not in
// CoreBridge::AUDITED_TYPES, so they lived only in the purgeable `logs` table. They now reach the hash-chained audit trail, with old/new values where the call
// site passes them (logAction's 6th argument), and the client delete writes its own event. Real CoreBridge + ChainedAudit on a scratch DB.
// Run: SCRATCH_TABLES="audit_events platform_settings settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_money_2.php
require __DIR__ . '/lib/audit_chain_m3.php';
use RivetMSP\Core\CoreBridge;

$GLOBALS["mysqli"] = $db; $GLOBALS["config_audit_anchor_file"] = $anchor;   // ChainedAudit builds its own AuditChain: point it at the throwaway anchor
$db->query("INSERT INTO settings (company_id, config_current_database_version, config_core_audit_enabled) VALUES (1, '0', 1)");
CoreBridge::reset();
$types = (new ReflectionClassConstant(CoreBridge::class, 'AUDITED_TYPES'))->getValue();
foreach (['Invoice', 'Payment', 'Quote', 'Credit', 'Revenue', 'Expense', 'Payroll', 'Recurring Invoice', 'Auto Payment', 'Refund', 'Client'] as $t) {
    $ok("AUDITED_TYPES contains $t", in_array($t, $types, true));
}
$rows = fn () => $db->query('SELECT event_type, action, summary, metadata_json FROM audit_events ORDER BY audit_id')->fetch_all(MYSQLI_ASSOC);
$fresh(1);   // a keyed chain with an anchor, so the events are sealed as they are written
$set('audit_chain_seal_enabled', '1'); \RivetMSP\Audit\ChainedAudit::reset(); CoreBridge::reset();   // (fresh() clears platform_settings)
$n0 = count($rows());
CoreBridge::recordAction('Payment', 'Edit', 'Payment edited amount of $50.00', 1, 12, 5, ['payment_id' => 3, 'old' => ['amount' => 100.0], 'new' => ['amount' => 50.0]]);
$r = $rows(); $last = end($r);
$ok('a Payment edit adds an audit event', count($r) === $n0 + 1 && $last['event_type'] === 'payment.edit');
$meta = json_decode((string) $last['metadata_json'], true) ?: [];
$ok('the event keeps the client id and the old and new values', ($meta['client_id'] ?? 0) === 5 && ($meta['old']['amount'] ?? null) == 100 && ($meta['new']['amount'] ?? null) == 50);
CoreBridge::recordAction('Invoice', 'Edit', 'edited invoice', 1, 9, 5);
CoreBridge::recordAction('Client', 'Deleted', 'deleted client', 1, 5, 5);
CoreBridge::recordAction('Recurring Invoice', 'Auto Payment', 'autopay', 1, 4, 5);
CoreBridge::recordAction('Ticket', 'Edit', 'not audited', 1, 4, 5);
$ev = array_column($rows(), 'event_type');
$ok('Invoice, Client and Recurring Invoice Auto Payment events are recorded, a Ticket edit is not', in_array('invoice.edit', $ev, true) && in_array('client.deleted', $ev, true) && in_array('recurring_invoice.auto_payment', $ev, true) && !in_array('ticket.edit', $ev, true));
$c = $chain(); $v = $c->verify();
$ok('the new events are sealed into the chain and it verifies', $v['status'] === 'ok' && $v['unsealed'] === 0);

// the client delete handler and the money edit sites
$cl = file_get_contents(dirname(__DIR__) . '/agent/post/client.php');
$del = substr($cl, strpos($cl, "isset(\$_GET['delete_client'])"), 9000);
$ok('delete_client writes a chained audit event BEFORE the first DELETE', strpos($del, "CoreBridge::audit(true)") !== false && strpos($del, "->log('client.delete'") < strpos($del, 'DELETE FROM api_keys'));
$ok('...with the financial counts and totals', str_contains($del, "'financial' => \$money"));
$p = file_get_contents(dirname(__DIR__) . '/agent/post/payment.php');
$ok('payment edit and delete pass old values to the audit trail', str_contains($p, "'old' => ['amount' => (float) \$payment_row['payment_amount']") && str_contains($p, "logAction(\"Payment\", \"Delete\""));
$inv = file_get_contents(dirname(__DIR__) . '/agent/post/invoice.php');
$ok('edit_invoice passes old and new amount, discount and dates', str_contains($inv, "'old' => ['amount' => (float) (\$before['invoice_amount']"));
// consumers of the audit stream: webhooks / event rules / reports list event types dynamically from audit_events, none keeps a fixed list that the new names break
$wh = file_get_contents(dirname(__DIR__) . '/admin/includes/webhook_events.php');
$ok('webhook / event-rule event pickers read the types from audit_events (no fixed list to extend)', str_contains($wh, 'SELECT DISTINCT event_type FROM audit_events'));
$db->query('DELETE FROM settings');
$reset();
exit($fail ? 1 : 0);
