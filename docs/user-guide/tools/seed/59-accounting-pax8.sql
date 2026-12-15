-- Money, part 3 (guide page 20): QuickBooks Online accounting sync and the Pax8 integration, shown with example rows.
-- EXAMPLE DATA, NOT A LIVE CONNECTION. There are no tokens and no secrets here: the accounting connection stays "Not connected"
-- (it needs a refresh token), the Pax8 connection has no access token, and every remote id, company name and cost below is
-- invented. The sync log and queue only show what those screens look like.
-- Depends on 00-core.sql, 50-52 (products, contracts, recurring invoices), 54 and 56 (invoices, payments). Safe to run again.

-- ---- Accounting connection (QuickBooks Online, sandbox, not connected) ---------------------------------------------------------
INSERT INTO accounting_integrations (accounting_provider, accounting_realm_id, accounting_client_id, accounting_environment, accounting_auto_push, accounting_enabled, accounting_created_at)
SELECT 'quickbooks_online', '9130350000000001', 'EXAMPLE-intuit-app-client-id', 'sandbox', 1, 0, NOW() - INTERVAL 60 DAY
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM accounting_integrations);

SET @acc := (SELECT accounting_id FROM accounting_integrations ORDER BY accounting_id LIMIT 1);
SET @prov := (SELECT accounting_provider FROM accounting_integrations WHERE accounting_id = @acc);
SET @realm := (SELECT accounting_realm_id FROM accounting_integrations WHERE accounting_id = @acc);

-- Client mapping: seven of the nine clients are linked to a QuickBooks customer (Bluebird and Kestrel are not)
INSERT INTO accounting_entity_map (map_accounting_id, map_local_type, map_local_id, map_remote_id, map_remote_name, map_last_synced_at, map_provider, map_realm_id)
SELECT @acc, 'client', c.client_id, x.rid, x.rname, NOW() - INTERVAL 30 DAY, @prov, @realm
FROM (
  SELECT 'Northshore Dental Group' AS cn, '58' AS rid, 'Northshore Dental Group' AS rname
  UNION ALL SELECT 'Birchwood Law Partners', '59', 'Birchwood Law Partners'
  UNION ALL SELECT 'Granite Peak Manufacturing', '60', 'Granite Peak Manufacturing'
  UNION ALL SELECT 'Lakeview Family Credit Union', '61', 'Lakeview Family Credit Union'
  UNION ALL SELECT 'Cedar & Pine Architects', '62', 'Cedar and Pine Architects LLC'
  UNION ALL SELECT 'Maple Street Veterinary Clinic', '63', 'Maple Street Vet Clinic'
  UNION ALL SELECT 'Ironwood Logistics', '64', 'Ironwood Logistics Inc.'
) x
JOIN clients c ON c.client_name = x.cn
WHERE @acc IS NOT NULL AND NOT EXISTS (SELECT 1 FROM accounting_entity_map m WHERE m.map_accounting_id = @acc AND m.map_local_type = 'client' AND m.map_local_id = c.client_id);

-- Item mapping: the managed-service items are linked to QuickBooks items (an "item" row and the "product" row the worker reads)
INSERT INTO accounting_entity_map (map_accounting_id, map_local_type, map_local_id, map_local_subtype, map_remote_id, map_remote_name, map_last_synced_at, map_provider, map_realm_id)
SELECT @acc, t.ty, p.product_id, p.product_type, x.rid, x.rname, NOW() - INTERVAL 30 DAY, @prov, @realm
FROM (
  SELECT 'Managed Workstation' AS pn, '21' AS rid, 'Managed services:Workstation' AS rname
  UNION ALL SELECT 'Managed Server', '22', 'Managed services:Server'
  UNION ALL SELECT 'Network Monitoring (per site)', '23', 'Managed services:Network'
  UNION ALL SELECT 'Cloud Backup (per 100 GB)', '24', 'Managed services:Backup'
  UNION ALL SELECT 'Remote Support (per hour)', '25', 'Support:Remote hourly'
  UNION ALL SELECT 'Project Labor (per hour)', '26', 'Projects:Labor hourly'
) x
JOIN products p ON p.product_name = x.pn
JOIN (SELECT 'item' AS ty UNION ALL SELECT 'product') t
WHERE @acc IS NOT NULL AND NOT EXISTS (SELECT 1 FROM accounting_entity_map m WHERE m.map_accounting_id = @acc AND m.map_local_type = t.ty AND m.map_local_id = p.product_id);

-- Sync queue: 18 delivered (the oldest invoices), 1 failed, 3 pending payments (written once: skipped when the queue already has rows)
CREATE TEMPORARY TABLE tmp_q AS
  SELECT invoice_id, @r := @r + 1 AS rn FROM (SELECT invoice_id FROM invoices ORDER BY invoice_date ASC, invoice_id ASC LIMIT 19) i, (SELECT @r := 0) v;
INSERT INTO accounting_sync_queue (queue_accounting_id, queue_local_type, queue_local_id, queue_op, queue_status, queue_attempts, queue_last_error, queue_created_at, queue_next_attempt_at, queue_delivered_at)
SELECT @acc, 'invoice', q.invoice_id, 'upsert', IF(q.rn = 19, 'failed', 'delivered'), IF(q.rn = 19, 5, 1),
       IF(q.rn = 19, 'Example failure: QuickBooks reported a validation fault for this invoice (the customer record is inactive).', NULL),
       NOW() - INTERVAL 40 DAY, IF(q.rn = 19, NOW() + INTERVAL 1 DAY, NOW() - INTERVAL 39 DAY), IF(q.rn = 19, NULL, NOW() - INTERVAL 39 DAY)
FROM tmp_q q
WHERE @acc IS NOT NULL AND NOT EXISTS (SELECT 1 FROM accounting_sync_queue s WHERE s.queue_accounting_id = @acc AND s.queue_local_type = 'invoice');
DROP TEMPORARY TABLE tmp_q;

INSERT INTO accounting_sync_queue (queue_accounting_id, queue_local_type, queue_local_id, queue_op, queue_status, queue_attempts, queue_created_at, queue_next_attempt_at)
SELECT @acc, 'payment', p.payment_id, 'upsert', 'pending', 0, NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 1 HOUR
FROM (SELECT payment_id FROM payments ORDER BY payment_date DESC, payment_id DESC LIMIT 3) p
WHERE @acc IS NOT NULL AND NOT EXISTS (SELECT 1 FROM accounting_sync_queue s WHERE s.queue_accounting_id = @acc AND s.queue_local_type = 'payment');

-- Recent sync activity shown at the bottom of the Connection tab
INSERT INTO accounting_sync_log (log_accounting_id, log_local_type, log_local_id, log_status, log_message, log_created_at)
SELECT @acc, x.ty, x.lid, x.st, x.msg, x.at
FROM (
  SELECT 'invoice' AS ty, (SELECT invoice_id FROM invoices ORDER BY invoice_date, invoice_id LIMIT 1 OFFSET 21) AS lid, 'failed' AS st,
         'Example failure: QuickBooks reported a validation fault for this invoice (the customer record is inactive).' AS msg, NOW() - INTERVAL 35 DAY AS at
  UNION ALL SELECT 'payment', (SELECT payment_id FROM payments ORDER BY payment_date, payment_id LIMIT 1 OFFSET 5), 'delivered', 'Example data: payment pushed to QuickBooks.', NOW() - INTERVAL 3 DAY
  UNION ALL SELECT 'invoice', (SELECT invoice_id FROM invoices ORDER BY invoice_date, invoice_id LIMIT 1 OFFSET 3), 'delivered', 'Example data: invoice pushed to QuickBooks (remote Id 1008).', NOW() - INTERVAL 35 DAY
) x
WHERE @acc IS NOT NULL AND x.lid IS NOT NULL AND NOT EXISTS (SELECT 1 FROM accounting_sync_log l WHERE l.log_accounting_id = @acc);

-- ---- Pax8 (pull-only cost reconciliation; the connection has no token, so it shows as not connected) ---------------------------
INSERT INTO pax8_integrations (client_id, enabled, billing_sync_enabled, last_synced_at, created_at)
SELECT 'EXAMPLE-pax8-client-id', 1, 1, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 90 DAY FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM pax8_integrations);

INSERT INTO pax8_client_map (pax8_company_id, pax8_company_name, client_id, billing_sync_enabled, updated_at)
SELECT x.cid, x.cname, (SELECT client_id FROM clients WHERE client_name = x.cn LIMIT 1), x.bs, NOW() - INTERVAL 20 DAY
FROM (
  SELECT 'p8c-0001-example' AS cid, 'Birchwood Law Partners' AS cname, 'Birchwood Law Partners' AS cn, 0 AS bs
  UNION ALL SELECT 'p8c-0002-example', 'Brightwater Clinics', NULL, 0
  UNION ALL SELECT 'p8c-0003-example', 'Granite Peak Manufacturing', 'Granite Peak Manufacturing', 0
  UNION ALL SELECT 'p8c-0004-example', 'Harbor Street Dental', NULL, 0
  UNION ALL SELECT 'p8c-0005-example', 'Lakeview Family Credit Union', 'Lakeview Family Credit Union', 0
  UNION ALL SELECT 'p8c-0006-example', 'Northshore Dental Group', 'Northshore Dental Group', 1
) x
WHERE NOT EXISTS (SELECT 1 FROM pax8_client_map m WHERE m.pax8_company_id = x.cid);

-- Active subscriptions: their costs add up to the "Pax8 cost /mo" column of the Reconciliation tab
-- Birchwood 362.60, Granite Peak 265.50, Lakeview 825.00, Northshore 452.40
INSERT INTO pax8_subscriptions (pax8_subscription_id, pax8_company_id, client_id, product_name, quantity, unit_cost, total_cost, billing_term, status, synced_at)
SELECT x.sid, x.cid, (SELECT client_id FROM clients WHERE client_name = x.cn LIMIT 1), x.pn, x.q, x.uc, ROUND(x.q * x.uc, 2), 'Monthly', 'ACTIVE', NOW() - INTERVAL 1 DAY
FROM (
  SELECT 'p8s-0001-example' AS sid, 'p8c-0001-example' AS cid, 'Birchwood Law Partners' AS cn, 'Microsoft 365 Business Premium' AS pn, 14 AS q, 22.00 AS uc
  UNION ALL SELECT 'p8s-0002-example', 'p8c-0001-example', 'Birchwood Law Partners', 'Adobe Acrobat Pro', 3, 18.20
  UNION ALL SELECT 'p8s-0003-example', 'p8c-0003-example', 'Granite Peak Manufacturing', 'Microsoft 365 Business Standard', 18, 11.00
  UNION ALL SELECT 'p8s-0004-example', 'p8c-0003-example', 'Granite Peak Manufacturing', 'Acronis Cyber Protect Cloud', 5, 13.50
  UNION ALL SELECT 'p8s-0005-example', 'p8c-0005-example', 'Lakeview Family Credit Union', 'Microsoft 365 E3', 25, 33.00
  UNION ALL SELECT 'p8s-0006-example', 'p8c-0006-example', 'Northshore Dental Group', 'Microsoft 365 Business Premium', 12, 22.00
  UNION ALL SELECT 'p8s-0007-example', 'p8c-0006-example', 'Northshore Dental Group', 'Microsoft 365 Business Basic', 20, 6.00
  UNION ALL SELECT 'p8s-0008-example', 'p8c-0006-example', 'Northshore Dental Group', 'Acronis Cyber Protect Cloud', 6, 11.40
  UNION ALL SELECT 'p8s-0009-example', 'p8c-0002-example', NULL, 'Microsoft 365 Business Standard', 9, 11.00
  UNION ALL SELECT 'p8s-0010-example', 'p8c-0004-example', NULL, 'Microsoft 365 Business Basic', 6, 6.00
) x
WHERE NOT EXISTS (SELECT 1 FROM pax8_subscriptions s WHERE s.pax8_subscription_id = x.sid);

-- Billing rules (what the client is charged per seat for each Pax8 product)
INSERT INTO pax8_billing_rules (product_name, pricing_mode, sell_price, markup_percent, enabled)
SELECT x.pn, x.m, x.sp, x.mk, x.en
FROM (
  SELECT 'Acronis Cyber Protect Cloud' AS pn, 'markup' AS m, 0.00 AS sp, 30.00 AS mk, 0 AS en
  UNION ALL SELECT 'Adobe Acrobat Pro', 'markup', 0.00, 0.00, 0
  UNION ALL SELECT 'Microsoft 365 Business Basic', 'markup', 0.00, 0.00, 0
  UNION ALL SELECT 'Microsoft 365 Business Premium', 'markup', 0.00, 20.00, 1
  UNION ALL SELECT 'Microsoft 365 Business Standard', 'fixed', 14.50, 0.00, 1
  UNION ALL SELECT 'Microsoft 365 E3', 'markup', 0.00, 0.00, 0
) x
WHERE NOT EXISTS (SELECT 1 FROM pax8_billing_rules r WHERE r.product_name = x.pn);
