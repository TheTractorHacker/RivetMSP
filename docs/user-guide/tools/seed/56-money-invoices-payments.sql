-- Money, part 2 (guide page 17): the client invoices behind the Payments, AutoPay and guest-invoice screens, their payments
-- (ACH, check and Stripe card payments) and the Stripe processing fees they cause.
--
-- Scope text is "Support and project services, <Month> <Year>" on purpose: the monthly managed-services invoices are produced by
-- the recurring invoices of seed 52 (see seed 54), so these must not read "Managed services, <Month>" and duplicate them.
-- Months are relative to today: "1 back" is last month, "2 back" the month before. Invoice numbers continue the counter.
-- Two invoices carry fixed guest-link keys (MD5 of 'ug-invoice-A6' and 'ug-invoice-A14') because the capture scripts and
-- seed 57 find them that way: A6 is an unpaid, already Viewed invoice (guest page with Pay Now); A14 is the open invoice of an
-- AutoPay client (Lakeview).
-- Example data: payments are ledger rows, nothing was charged anywhere.
-- Depends on 00-core.sql, 50-billing-catalog.sql and 55-money-accounts-expenses.sql. Safe to run again.

CREATE TEMPORARY TABLE tmp_inv (seq INT AUTO_INCREMENT PRIMARY KEY, cn VARCHAR(200), mb INT, amt DECIMAL(15,2), st VARCHAR(20), pay DECIMAL(15,2),
                                meth VARCHAR(30), ref VARCHAR(100), pref VARCHAR(100), ukey VARCHAR(40), viewed INT, pay_after INT);
INSERT INTO tmp_inv (cn, mb, amt, st, pay, meth, ref, pref, ukey, viewed, pay_after) VALUES
  ('Granite Peak Manufacturing', 2, 3180.00, 'Paid', 3180.00, 'ACH', 'ACH 5530-GPM', NULL, NULL, NULL, 9),
  ('Lakeview Family Credit Union', 2, 4275.00, 'Paid', 4275.00, 'Stripe', 'Stripe - pi_ex_lfc01', 'pi_ex_lfc01', NULL, NULL, 3),
  ('Birchwood Law Partners', 1, 2420.00, 'Paid', 2420.00, 'Stripe', 'Stripe - pi_ex_bwd03', 'pi_ex_bwd03', NULL, NULL, 15),
  ('Cedar & Pine Architects', 1, 1150.00, 'Partial', 500.00, 'Check', 'Check #1182', NULL, NULL, NULL, 21),
  ('Ironwood Logistics', 1, 2640.00, 'Paid', 2640.00, 'ACH', 'ACH 7712-IRL', NULL, NULL, NULL, 32),
  ('Bluebird Early Learning', 1, 620.00, 'Paid', 620.00, 'Stripe', 'Stripe - pi_ex_blb02', 'pi_ex_blb02', NULL, NULL, 28),
  ('Lakeview Family Credit Union', 1, 4275.00, 'Sent', 0, NULL, NULL, NULL, 'ug-invoice-A14', NULL, 0),
  ('Maple Street Veterinary Clinic', 1, 1940.00, 'Viewed', 0, NULL, NULL, NULL, 'ug-invoice-A6', 12, 0),
  ('Northshore Dental Group', 1, 1865.50, 'Viewed', 0, NULL, NULL, NULL, NULL, 9, 0);

CREATE TEMPORARY TABLE tmp_inv_new AS
  SELECT t.*, c.client_id, c.client_net_terms,
         DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL t.mb MONTH) AS idate,
         CONCAT('Support and project services, ', MONTHNAME(DATE_SUB(CURDATE(), INTERVAL t.mb MONTH)), ' ', YEAR(DATE_SUB(CURDATE(), INTERVAL t.mb MONTH))) AS scope
  FROM tmp_inv t
  JOIN clients c ON c.client_name = t.cn
  WHERE NOT EXISTS (SELECT 1 FROM invoices i WHERE i.invoice_client_id = c.client_id
                      AND i.invoice_scope = CONCAT('Support and project services, ', MONTHNAME(DATE_SUB(CURDATE(), INTERVAL t.mb MONTH)), ' ', YEAR(DATE_SUB(CURDATE(), INTERVAL t.mb MONTH)))
                      AND i.invoice_date = DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL t.mb MONTH));

SET @n := (SELECT config_invoice_next_number FROM settings WHERE company_id = 1) - 1;
SET @pfx := (SELECT config_invoice_prefix FROM settings WHERE company_id = 1);
SET @cat := (SELECT category_id FROM categories WHERE category_type = 'Income' AND category_name = 'Service' LIMIT 1);

INSERT INTO invoices (invoice_prefix, invoice_number, invoice_scope, invoice_status, invoice_date, invoice_due, invoice_discount_amount, invoice_amount, invoice_currency_code,
                      invoice_note, invoice_url_key, invoice_created_at, invoice_category_id, invoice_recurring_invoice_id, invoice_client_id)
SELECT @pfx, (@n := @n + 1), n.scope, n.st, n.idate, DATE_ADD(n.idate, INTERVAL IF(n.client_net_terms > 0, n.client_net_terms, 30) DAY), 0, n.amt, 'USD',
       '', MD5(COALESCE(n.ukey, CONCAT('ug-invoice-56-', n.seq))), CONCAT(n.idate, ' 09:00:00'), @cat, 0, n.client_id
FROM tmp_inv_new n ORDER BY n.mb DESC, n.seq;

UPDATE settings SET config_invoice_next_number = GREATEST(config_invoice_next_number, @n + 1) WHERE company_id = 1;

-- One line per invoice
INSERT INTO invoice_items (item_name, item_description, item_quantity, item_price, item_subtotal, item_tax, item_total, item_order, item_tax_id, item_invoice_id)
SELECT 'Support and project services', CONCAT('Remote support, small projects and hardware add-ons for ', MONTHNAME(n.idate), ' ', YEAR(n.idate), '.'), 1, n.amt, n.amt, 0, n.amt, 1, 0, i.invoice_id
FROM tmp_inv_new n
JOIN invoices i ON i.invoice_client_id = n.client_id AND i.invoice_scope = n.scope AND i.invoice_date = n.idate;

-- History (the same lines the app writes)
INSERT INTO history (history_status, history_description, history_invoice_id, history_created_at)
SELECT 'Draft', 'Invoice created by Jules Whitaker', i.invoice_id, CONCAT(n.idate, ' 09:05:00') FROM tmp_inv_new n
JOIN invoices i ON i.invoice_client_id = n.client_id AND i.invoice_scope = n.scope AND i.invoice_date = n.idate;
INSERT INTO history (history_status, history_description, history_invoice_id, history_created_at)
SELECT 'Sent', 'Invoice marked sent by Jules Whitaker', i.invoice_id, CONCAT(n.idate, ' 09:10:00') FROM tmp_inv_new n
JOIN invoices i ON i.invoice_client_id = n.client_id AND i.invoice_scope = n.scope AND i.invoice_date = n.idate;
INSERT INTO history (history_status, history_description, history_invoice_id, history_created_at)
SELECT 'Viewed', CONCAT('Invoice viewed - 198.51.100.', 60 + n.seq, ' - Windows - Chrome'), i.invoice_id, DATE_SUB(NOW(), INTERVAL n.viewed DAY) FROM tmp_inv_new n
JOIN invoices i ON i.invoice_client_id = n.client_id AND i.invoice_scope = n.scope AND i.invoice_date = n.idate
WHERE n.viewed IS NOT NULL;

-- Payments (Stripe payments land in the Stripe account, everything else in the checking account)
INSERT INTO payments (payment_date, payment_amount, payment_currency_code, payment_method, payment_reference, payment_provider_ref, payment_created_at, payment_account_id, payment_invoice_id)
SELECT LEAST(CURDATE(), DATE_ADD(n.idate, INTERVAL n.pay_after DAY)), n.pay, 'USD', n.meth, n.ref, n.pref, CONCAT(LEAST(CURDATE(), DATE_ADD(n.idate, INTERVAL n.pay_after DAY)), ' 10:00:00'),
       (SELECT account_id FROM accounts WHERE account_name = IF(n.meth = 'Stripe', 'Stripe', 'Lakeshore Business Checking') LIMIT 1), i.invoice_id
FROM tmp_inv_new n
JOIN invoices i ON i.invoice_client_id = n.client_id AND i.invoice_scope = n.scope AND i.invoice_date = n.idate
WHERE n.pay > 0;
INSERT INTO history (history_status, history_description, history_invoice_id, history_created_at)
SELECT n.st, 'Payment added', i.invoice_id, CONCAT(LEAST(CURDATE(), DATE_ADD(n.idate, INTERVAL n.pay_after DAY)), ' 10:00:00') FROM tmp_inv_new n
JOIN invoices i ON i.invoice_client_id = n.client_id AND i.invoice_scope = n.scope AND i.invoice_date = n.idate
WHERE n.pay > 0;

-- Stripe processing fees (2.9 percent + 0.30, as set on the provider in seed 57) booked as expenses on the Stripe account
INSERT INTO expenses (expense_description, expense_amount, expense_currency_code, expense_date, expense_reference, expense_payment_method,
                      expense_vendor_id, expense_client_id, expense_category_id, expense_account_id, expense_created_at)
SELECT CONCAT('Stripe Transaction for Invoice ', i.invoice_prefix, i.invoice_number, ' In the Amount of ', FORMAT(n.pay, 1)),
       ROUND(n.pay * 0.029 + 0.30, 2), 'USD', LEAST(CURDATE(), DATE_ADD(n.idate, INTERVAL n.pay_after DAY)), n.ref, 'Stripe',
       (SELECT vendor_id FROM vendors WHERE vendor_name = 'Stripe' AND vendor_client_id = 0 LIMIT 1), n.client_id,
       (SELECT category_id FROM categories WHERE category_type = 'Expense' AND category_name = 'Processing Fee' LIMIT 1),
       (SELECT account_id FROM accounts WHERE account_name = 'Stripe' LIMIT 1), CONCAT(LEAST(CURDATE(), DATE_ADD(n.idate, INTERVAL n.pay_after DAY)), ' 10:05:00')
FROM tmp_inv_new n
JOIN invoices i ON i.invoice_client_id = n.client_id AND i.invoice_scope = n.scope AND i.invoice_date = n.idate
WHERE n.meth = 'Stripe' AND n.pay > 0;

DROP TEMPORARY TABLE tmp_inv_new;
DROP TEMPORARY TABLE tmp_inv;
