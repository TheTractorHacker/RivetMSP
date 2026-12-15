-- Money, part 1 (guide pages 17 and 18): accounts, vendors, expense and income categories, the recent expenses, recurring
-- expenses, revenues, transfers and mileage trips. Seed 91 adds the older months of the same series, so everything here is
-- dated within the last three months (months back 0 to 2); seed 56 adds the client invoices and the Stripe fees.
-- Depends on 00-core.sql, 50-billing-catalog.sql. Everything is invented. Dates are relative to today; safe to run again.

-- ---- Accounts ("Lakeshore Business Checking" keeps the name and values seed 54 uses) ------------------------------------
INSERT INTO accounts (account_name, account_description, opening_balance, account_currency_code, account_notes, account_type, account_created_at)
SELECT x.n, x.d, x.ob, 'USD', x.notes, x.t, NOW() - INTERVAL 430 DAY
FROM (
  SELECT 'Cash' AS n, 'Petty cash drawer' AS d, 0.00 AS ob, 'Small cash purchases only.' AS notes, 0 AS t
  UNION ALL SELECT 'Company Credit Card', 'Card used for fuel, supplies and hardware orders', 0.00, 'Paid off from the business checking account at the start of each month.', 0
  UNION ALL SELECT 'Lakeshore Business Checking', 'Main operating account', 18500.00, 'Main operating account. Client ACH and cheque payments land here.', 0
  UNION ALL SELECT 'Operating Reserve (Savings)', 'Savings account holding the operating reserve', 28000.00, 'Topped up every month; earns interest.', 0
  UNION ALL SELECT 'Stripe', 'Card payments collected through Stripe', 0.00, 'Example data, not a live Stripe account. Payouts are transferred to the checking account.', 0
) x
WHERE NOT EXISTS (SELECT 1 FROM accounts a WHERE a.account_name = x.n);

-- Payment method used by the Stripe provider ("Cash", "Check", "ACH" and "Credit Card" ship with the app)
INSERT INTO payment_methods (payment_method_name, payment_method_description)
SELECT 'Stripe', 'Card payment collected through Stripe' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM payment_methods WHERE payment_method_name = 'Stripe');

-- ---- Categories ------------------------------------------------------------------------------------------------------------
INSERT INTO categories (category_name, category_type, category_color)
SELECT x.n, 'Expense', x.c
FROM (
  SELECT 'Rent and Utilities' AS n, 'teal' AS c
  UNION ALL SELECT 'Software and Licensing', 'blue'
  UNION ALL SELECT 'Telecom and Internet', 'purple'
  UNION ALL SELECT 'Vehicle and Fuel', 'orange'
  UNION ALL SELECT 'Insurance', 'gray'
  UNION ALL SELECT 'Hardware and Equipment', 'red'
  UNION ALL SELECT 'Training', 'green'
  UNION ALL SELECT 'Processing Fee', 'pink'
) x
WHERE NOT EXISTS (SELECT 1 FROM categories c WHERE c.category_type = 'Expense' AND c.category_name = x.n);

INSERT INTO categories (category_name, category_type, category_color)
SELECT x.n, 'Income', x.c
FROM (
  SELECT 'Interest' AS n, 'green' AS c
  UNION ALL SELECT 'Vendor Rebate', 'blue'
  UNION ALL SELECT 'Referral Commission', 'orange'
) x
WHERE NOT EXISTS (SELECT 1 FROM categories c WHERE c.category_type = 'Income' AND c.category_name = x.n);

-- ---- Vendors (the company's own suppliers: vendor_client_id = 0) ----------------------------------------------------------
INSERT INTO vendors (vendor_name, vendor_description, vendor_website, vendor_client_id, vendor_created_at)
SELECT x.n, x.d, x.w, 0, NOW() - INTERVAL 430 DAY
FROM (
  SELECT 'Badger State Wireless' AS n, 'Office internet and mobile lines' AS d, 'https://badgerstatewireless.example' AS w
  UNION ALL SELECT 'Capital City Office Supply', 'Paper, toner and break-room supplies', 'https://capitalcityoffice.example'
  UNION ALL SELECT 'Dell Technologies', 'Workstations, laptops and servers', 'https://www.dell.com'
  UNION ALL SELECT 'Hawthorne Properties', 'Landlord for the Madison office', 'https://hawthorneproperties.example'
  UNION ALL SELECT 'Microsoft', 'Microsoft 365 and Azure licensing', 'https://www.microsoft.com'
  UNION ALL SELECT 'Midwest Business Insurance', 'Cyber, liability and vehicle cover', 'https://midwestbizinsurance.example'
  UNION ALL SELECT 'Northern Fuel Card Services', 'Fleet fuel card', 'https://northernfuelcard.example'
  UNION ALL SELECT 'Pax8', 'Cloud marketplace for client subscriptions', 'https://www.pax8.com'
  UNION ALL SELECT 'SkillForge Training', 'Certification courses and exam vouchers', 'https://skillforge.example'
  UNION ALL SELECT 'Stripe', 'Card payment processing', 'https://stripe.com'
) x
WHERE NOT EXISTS (SELECT 1 FROM vendors v WHERE v.vendor_name = x.n AND v.vendor_client_id = 0);

-- ---- Expenses -----------------------------------------------------------------------------------------------------------------
-- months back (0 = this month), day of the month, vendor, category, account, method, amount, description, reference, client (or NULL)
CREATE TEMPORARY TABLE tmp_exp (mb INT, dom INT, vn VARCHAR(200), cat VARCHAR(200), acct VARCHAR(200), meth VARCHAR(50), amt DECIMAL(15,2), descr VARCHAR(500), ref VARCHAR(200), cn VARCHAR(200));
INSERT INTO tmp_exp VALUES
  (0, 2, 'Hawthorne Properties', 'Rent and Utilities', 'Lakeshore Business Checking', 'ACH', 2350.00, 'Office rent, this month', 'Rent current', NULL),
  (0, 3, 'Microsoft', 'Software and Licensing', 'Lakeshore Business Checking', 'ACH', 1284.00, 'Microsoft 365 partner licensing, this month', 'MS-INV-current', NULL),
  (1, 1, 'Hawthorne Properties', 'Rent and Utilities', 'Lakeshore Business Checking', 'ACH', 2350.00, 'Office rent, last month', 'Rent last', NULL),
  (1, 3, 'Microsoft', 'Software and Licensing', 'Lakeshore Business Checking', 'ACH', 1284.00, 'Microsoft 365 partner licensing, last month', 'MS-INV-last', NULL),
  (1, 8, 'Pax8', 'Software and Licensing', 'Lakeshore Business Checking', 'ACH', 2161.35, 'Pax8 subscriptions, last month', 'PAX8-LAST', NULL),
  (1, 12, 'Badger State Wireless', 'Telecom and Internet', 'Lakeshore Business Checking', 'ACH', 389.00, 'Office internet, last month', 'BSW-last', NULL),
  (1, 14, 'Capital City Office Supply', 'Office Supplies', 'Company Credit Card', 'Credit Card', 63.20, 'Break-room supplies', 'CCOS-57121', NULL),
  (1, 16, 'Capital City Office Supply', 'Office Supplies', 'Company Credit Card', 'Credit Card', -63.20, 'Refund: Break-room supplies', 'CCOS-57121-R', NULL),
  (1, 19, 'Northern Fuel Card Services', 'Vehicle and Fuel', 'Company Credit Card', 'Credit Card', 398.10, 'Fuel card, last month', 'NFC-last', NULL),
  (1, 20, 'Microsoft', 'Software and Licensing', 'Company Credit Card', 'Credit Card', 59.00, 'Cloud backup storage subscription', 'MS-AZ-last', NULL),
  (1, 21, 'Capital City Office Supply', 'Advertising', 'Company Credit Card', 'Credit Card', 215.00, 'Local business expo booth', 'CCOS-57190', NULL),
  (1, 23, 'Dell Technologies', 'Hardware and Equipment', 'Company Credit Card', 'Credit Card', 1496.00, 'Dell Latitude 7450 loaner laptops (2)', 'DELL-9851122', NULL),
  (1, 25, 'Dell Technologies', 'Hardware and Equipment', 'Company Credit Card', 'Credit Card', 1314.00, 'Wireless access points (6) for the Ironwood Wi-Fi project', 'DELL-9851377', 'Ironwood Logistics'),
  (1, 27, 'Dell Technologies', 'Hardware and Equipment', 'Company Credit Card', 'Credit Card', 689.00, 'Replacement firewall licence for Lakeview Family Credit Union', 'DELL-9851511', 'Lakeview Family Credit Union'),
  (2, 1, 'Hawthorne Properties', 'Rent and Utilities', 'Lakeshore Business Checking', 'ACH', 2350.00, 'Office rent, two months ago', 'Rent two', NULL),
  (2, 3, 'Microsoft', 'Software and Licensing', 'Lakeshore Business Checking', 'ACH', 1284.00, 'Microsoft 365 partner licensing, two months ago', 'MS-INV-two', NULL),
  (2, 8, 'Pax8', 'Software and Licensing', 'Lakeshore Business Checking', 'ACH', 2118.30, 'Pax8 subscriptions, two months ago', 'PAX8-TWO', NULL),
  (2, 12, 'Badger State Wireless', 'Telecom and Internet', 'Lakeshore Business Checking', 'ACH', 389.00, 'Office internet, two months ago', 'BSW-two', NULL),
  (2, 19, 'Northern Fuel Card Services', 'Vehicle and Fuel', 'Company Credit Card', 'Credit Card', 372.40, 'Fuel card, two months ago', 'NFC-two', NULL),
  (2, 20, 'Microsoft', 'Software and Licensing', 'Company Credit Card', 'Credit Card', 59.00, 'Cloud backup storage subscription', 'MS-AZ-two', NULL),
  (2, 24, 'SkillForge Training', 'Training', 'Company Credit Card', 'Credit Card', 495.00, 'Firewall vendor certification exam (Devon Park)', 'SF-76118', NULL);

INSERT INTO expenses (expense_description, expense_amount, expense_currency_code, expense_date, expense_reference, expense_payment_method,
                      expense_vendor_id, expense_client_id, expense_category_id, expense_account_id, expense_created_at)
SELECT d.descr2, e.amt, 'USD', d.dt, e.ref, e.meth, v.vendor_id, COALESCE(cl.client_id, 0), c.category_id, a.account_id, CONCAT(d.dt, ' 10:00:00')
FROM tmp_exp e
JOIN (SELECT t.*, DATE_ADD(DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL t.mb MONTH), INTERVAL t.dom - 1 DAY) AS dt,
             REPLACE(REPLACE(REPLACE(t.descr, 'this month', MONTHNAME(DATE_SUB(CURDATE(), INTERVAL t.mb MONTH))), 'last month', MONTHNAME(DATE_SUB(CURDATE(), INTERVAL t.mb MONTH))),
                     'two months ago', MONTHNAME(DATE_SUB(CURDATE(), INTERVAL t.mb MONTH))) AS descr2 FROM tmp_exp t) d
     ON d.mb = e.mb AND d.dom = e.dom AND d.descr = e.descr
JOIN vendors v ON v.vendor_name = e.vn AND v.vendor_client_id = 0
JOIN categories c ON c.category_type = 'Expense' AND c.category_name = e.cat
JOIN accounts a ON a.account_name = e.acct
LEFT JOIN clients cl ON cl.client_name = e.cn
WHERE d.dt <= CURDATE()
  AND NOT EXISTS (SELECT 1 FROM expenses x WHERE x.expense_description = d.descr2 AND x.expense_date = d.dt AND x.expense_vendor_id = v.vendor_id);
DROP TEMPORARY TABLE tmp_exp;

-- ---- Recurring expenses (frequency 1 = monthly, 2 = annually; day and, for yearly ones, month) -------------------------
-- next date offset from today, description, vendor, category, account, amount, frequency
CREATE TEMPORARY TABLE tmp_rec (nxt INT, descr VARCHAR(255), vn VARCHAR(200), cat VARCHAR(200), acct VARCHAR(200), meth VARCHAR(50), amt DECIMAL(15,2), freq INT);
INSERT INTO tmp_rec VALUES
  (3, 'Pax8 subscriptions', 'Pax8', 'Software and Licensing', 'Lakeshore Business Checking', 'ACH', 2161.35, 1),
  (7, 'Office internet', 'Badger State Wireless', 'Telecom and Internet', 'Lakeshore Business Checking', 'ACH', 389.00, 1),
  (15, 'Cloud backup storage subscription', 'Microsoft', 'Software and Licensing', 'Company Credit Card', 'Credit Card', 59.00, 1),
  (26, 'Office rent', 'Hawthorne Properties', 'Rent and Utilities', 'Lakeshore Business Checking', 'ACH', 2350.00, 1),
  (28, 'Microsoft 365 partner licensing', 'Microsoft', 'Software and Licensing', 'Lakeshore Business Checking', 'ACH', 1284.00, 1),
  (130, 'Cyber and general liability insurance', 'Midwest Business Insurance', 'Insurance', 'Lakeshore Business Checking', 'ACH', 4860.00, 2);

INSERT INTO recurring_expenses (recurring_expense_frequency, recurring_expense_day, recurring_expense_month, recurring_expense_last_sent, recurring_expense_next_date,
                                recurring_expense_status, recurring_expense_description, recurring_expense_amount, recurring_expense_payment_method, recurring_expense_currency_code,
                                recurring_expense_vendor_id, recurring_expense_client_id, recurring_expense_category_id, recurring_expense_account_id, recurring_expense_created_at)
SELECT r.freq, DAY(DATE_ADD(CURDATE(), INTERVAL r.nxt DAY)), IF(r.freq = 2, MONTH(DATE_ADD(CURDATE(), INTERVAL r.nxt DAY)), 0),
       IF(r.freq = 1, DATE_SUB(DATE_ADD(CURDATE(), INTERVAL r.nxt DAY), INTERVAL 1 MONTH), DATE_SUB(DATE_ADD(CURDATE(), INTERVAL r.nxt DAY), INTERVAL 1 YEAR)),
       DATE_ADD(CURDATE(), INTERVAL r.nxt DAY), 1, r.descr, r.amt, r.meth, 'USD', v.vendor_id, 0, c.category_id, a.account_id, NOW() - INTERVAL 380 DAY
FROM tmp_rec r
JOIN vendors v ON v.vendor_name = r.vn AND v.vendor_client_id = 0
JOIN categories c ON c.category_type = 'Expense' AND c.category_name = r.cat
JOIN accounts a ON a.account_name = r.acct
WHERE NOT EXISTS (SELECT 1 FROM recurring_expenses x WHERE x.recurring_expense_description = r.descr AND x.recurring_expense_vendor_id = v.vendor_id);
DROP TEMPORARY TABLE tmp_rec;

-- ---- Revenues that are not invoice payments (interest, vendor rebate, referral commission) ---------------------------------
CREATE TEMPORARY TABLE tmp_rev (mb INT, dom INT, cat VARCHAR(100), acct VARCHAR(200), meth VARCHAR(50), amt DECIMAL(15,2), descr VARCHAR(200), ref VARCHAR(200), eom INT);
INSERT INTO tmp_rev VALUES
  (2, 31, 'Interest', 'Operating Reserve (Savings)', 'ACH', 96.18, 'Interest on operating reserve, @M', 'INT-M2', 1),
  (1, 31, 'Interest', 'Operating Reserve (Savings)', 'ACH', 98.77, 'Interest on operating reserve, @M', 'INT-M1', 1),
  (1, 9, 'Referral Commission', 'Lakeshore Business Checking', 'Check', 250.00, 'Referral commission from a hardware reseller', 'Check 30418', 0),
  (4, 15, 'Vendor Rebate', 'Lakeshore Business Checking', 'ACH', 412.50, 'Pax8 partner rebate, second quarter', 'PAX8-REB-Q2', 0);
INSERT INTO revenues (revenue_date, revenue_amount, revenue_currency_code, revenue_payment_method, revenue_reference, revenue_description, revenue_category_id, revenue_account_id, revenue_created_at)
SELECT d.dt, r.amt, 'USD', r.meth, r.ref, REPLACE(r.descr, '@M', MONTHNAME(d.dt)), c.category_id, a.account_id, CONCAT(d.dt, ' 10:00:00')
FROM tmp_rev r
JOIN (SELECT t.ref AS rref, IF(t.eom = 1, LAST_DAY(DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL t.mb MONTH)),
                               DATE_ADD(DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL t.mb MONTH), INTERVAL t.dom - 1 DAY)) AS dt FROM tmp_rev t) d ON d.rref = r.ref
JOIN categories c ON c.category_type = 'Income' AND c.category_name = r.cat
JOIN accounts a ON a.account_name = r.acct
WHERE d.dt <= CURDATE() AND NOT EXISTS (SELECT 1 FROM revenues x WHERE x.revenue_reference = r.ref AND x.revenue_date = d.dt);
DROP TEMPORARY TABLE tmp_rev;

-- ---- Transfers (an expense on the source account plus a revenue on the destination, joined by the transfers row) -----------
CREATE TEMPORARY TABLE tmp_tr (ago INT, fa VARCHAR(200), ta VARCHAR(200), meth VARCHAR(50), amt DECIMAL(15,2), notes VARCHAR(255));
INSERT INTO tmp_tr VALUES
  (4, 'Lakeshore Business Checking', 'Company Credit Card', 'ACH', 2400.00, 'Credit card payoff for last month'),
  (16, 'Stripe', 'Lakeshore Business Checking', 'ACH', 3200.00, 'Stripe payout for the week of the 12th'),
  (35, 'Lakeshore Business Checking', 'Operating Reserve (Savings)', 'ACH', 5000.00, 'Monthly top-up of the operating reserve');
CREATE TEMPORARY TABLE tmp_tr_new AS
  SELECT t.*, fa.account_id AS fid, ta.account_id AS tid FROM tmp_tr t
  JOIN accounts fa ON fa.account_name = t.fa JOIN accounts ta ON ta.account_name = t.ta
  WHERE NOT EXISTS (SELECT 1 FROM transfers x WHERE x.transfer_notes = t.notes);
INSERT INTO expenses (expense_date, expense_amount, expense_currency_code, expense_vendor_id, expense_category_id, expense_account_id, expense_created_at)
SELECT DATE_SUB(CURDATE(), INTERVAL ago DAY), amt, 'USD', 0, 0, fid, NOW() - INTERVAL ago DAY FROM tmp_tr_new ORDER BY ago DESC;
INSERT INTO revenues (revenue_date, revenue_amount, revenue_currency_code, revenue_category_id, revenue_account_id, revenue_created_at)
SELECT DATE_SUB(CURDATE(), INTERVAL ago DAY), amt, 'USD', 0, tid, NOW() - INTERVAL ago DAY FROM tmp_tr_new ORDER BY ago DESC;
INSERT INTO transfers (transfer_expense_id, transfer_revenue_id, transfer_method, transfer_notes, transfer_created_at)
SELECT (SELECT MAX(e.expense_id) FROM expenses e WHERE e.expense_category_id = 0 AND e.expense_vendor_id = 0 AND e.expense_account_id = n.fid AND e.expense_amount = n.amt AND e.expense_date = DATE_SUB(CURDATE(), INTERVAL n.ago DAY)),
       (SELECT MAX(r.revenue_id) FROM revenues r WHERE r.revenue_category_id = 0 AND r.revenue_account_id = n.tid AND r.revenue_amount = n.amt AND r.revenue_date = DATE_SUB(CURDATE(), INTERVAL n.ago DAY)),
       n.meth, n.notes, NOW() - INTERVAL n.ago DAY
FROM tmp_tr_new n;
DROP TEMPORARY TABLE tmp_tr_new;
DROP TEMPORARY TABLE tmp_tr;

-- ---- Trips (mileage log; round_trip 1 doubles the miles shown on reports) -----------------------------------------------------
INSERT INTO trips (trip_date, trip_purpose, trip_source, trip_destination, trip_miles, round_trip, trip_user_id, trip_client_id, trip_created_at)
SELECT DATE_SUB(CURDATE(), INTERVAL x.ago DAY), x.purpose, 'Lakeshore Managed IT, Madison', x.dest, x.miles, x.rt,
       (SELECT user_id FROM users WHERE user_name = x.drv LIMIT 1), COALESCE(c.client_id, 0), NOW() - INTERVAL x.ago DAY
FROM (
  SELECT 2 AS ago, 'Printer and Wi-Fi survey' AS purpose, 'Cedar & Pine Architects, Studio' AS dest, 7.1 AS miles, 0 AS rt, 'Sam Ortiz' AS drv, 'Cedar & Pine Architects' AS cn
  UNION ALL SELECT 8, 'Pick up parts from supplier', 'Regional distributor, Fitchburg', 18.0, 1, 'Devon Park', NULL
  UNION ALL SELECT 14, 'Firewall swap after hours', 'Lakeview Family Credit Union, West Branch', 9.6, 1, 'Sam Ortiz', 'Lakeview Family Credit Union'
  UNION ALL SELECT 23, 'Workstation refresh for new hire', 'Birchwood Law Partners', 6.4, 1, 'Devon Park', 'Birchwood Law Partners'
  UNION ALL SELECT 29, 'Quarterly network review', 'Northshore Dental Group, Sun Prairie Satellite', 11.8, 1, 'Sam Ortiz', 'Northshore Dental Group'
  UNION ALL SELECT 31, 'On-site visit: replace failed switch', 'Granite Peak Manufacturing, Plant 1', 14.2, 1, 'Devon Park', 'Granite Peak Manufacturing'
) x
LEFT JOIN clients c ON c.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM trips t WHERE t.trip_purpose = x.purpose AND t.trip_date = DATE_SUB(CURDATE(), INTERVAL x.ago DAY));
