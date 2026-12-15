-- Billing catalog for the user-guide demo (Billing > Products): the Sales Tax rate, the income categories, eleven services
-- and six stocked products with their locations and opening stock. Quotes, recurring invoices and invoices (seeds 52-54)
-- take their lines from this price list by product NAME.
-- Everything is invented. Safe to run again.

INSERT INTO taxes (tax_name, tax_percent)
SELECT 'Sales Tax', 5.5 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM taxes WHERE tax_name = 'Sales Tax');

-- Income categories ("Service" ships with the app); expense categories used by the money seeds are added by seed 55.
INSERT INTO categories (category_name, category_type, category_color)
SELECT x.n, 'Income', x.c
FROM (
  SELECT 'Managed Services' AS n, 'green' AS c
  UNION ALL SELECT 'Hardware', 'orange'
  UNION ALL SELECT 'Projects', 'purple'
  UNION ALL SELECT 'Software and Licensing', 'teal'
  UNION ALL SELECT 'Consulting', 'red'
) x
WHERE NOT EXISTS (SELECT 1 FROM categories c WHERE c.category_type = 'Income' AND c.category_name = x.n);

-- ---- Services (untaxed) ----------------------------------------------------------------------------------------------
INSERT INTO products (product_name, product_type, product_description, product_code, product_price, product_currency_code, product_tax_id, product_category_id, product_created_at)
SELECT x.n, 'service', x.d, x.code, x.p, 'USD', 0, c.category_id, NOW() - INTERVAL 420 DAY
FROM (
  SELECT 'After-hours Emergency Support (per hour)' AS n, 'Evenings, weekends and holidays. Two-hour minimum.' AS d, 'SUP-AFT' AS code, 210.00 AS p, 'Service' AS cat
  UNION ALL SELECT 'Cloud Backup (per 100 GB)', 'Encrypted off-site backup with 30-day retention, billed per 100 GB per month.', 'MS-BKP', 22.00, 'Managed Services'
  UNION ALL SELECT 'Managed Server', 'Monitoring, patching, backup checks and priority support for one physical or virtual server, billed per month.', 'MS-SRV', 185.00, 'Managed Services'
  UNION ALL SELECT 'Managed Workstation', 'Monitoring, patching, endpoint protection and help desk for one workstation, billed per month.', 'MS-WKS', 65.00, 'Managed Services'
  UNION ALL SELECT 'Microsoft 365 Business Premium (per user)', 'Licence resale, per user per month. Includes mailbox, Teams and device management.', 'SW-M365', 26.40, 'Software and Licensing'
  UNION ALL SELECT 'Network Monitoring (per site)', 'Firewall, switch and Wi-Fi monitoring with configuration backups for one location, billed per month.', 'MS-NET', 120.00, 'Managed Services'
  UNION ALL SELECT 'On-site Support (per hour)', 'Technician on site. Billed from arrival; travel time within 30 miles is not charged.', 'SUP-ONS', 165.00, 'Service'
  UNION ALL SELECT 'Project Labor (per hour)', 'Planned project work: installs, migrations and upgrades.', 'PRJ-LAB', 150.00, 'Projects'
  UNION ALL SELECT 'Remote Support (per hour)', 'Remote help desk and troubleshooting outside a managed agreement.', 'SUP-REM', 125.00, 'Service'
  UNION ALL SELECT 'Security Awareness Training (per user, year)', 'Annual phishing simulations and short training modules for one user.', 'SEC-SAT', 36.00, 'Software and Licensing'
  UNION ALL SELECT 'Virtual CIO Review (quarterly)', 'Quarterly technology review with a written roadmap and budget outlook.', 'VCIO-Q', 450.00, 'Consulting'
) x
JOIN categories c ON c.category_type = 'Income' AND c.category_name = x.cat
WHERE NOT EXISTS (SELECT 1 FROM products p WHERE p.product_name = x.n);

-- ---- Stocked products (taxed) -----------------------------------------------------------------------------------------
INSERT INTO products (product_name, product_type, product_description, product_code, product_location, product_price, product_currency_code, product_tax_id, product_category_id, product_created_at)
SELECT x.n, 'product', x.d, x.code, x.loc, x.p, 'USD', (SELECT tax_id FROM taxes WHERE tax_name = 'Sales Tax' LIMIT 1), c.category_id, NOW() - INTERVAL 420 DAY
FROM (
  SELECT '24-port Managed Switch' AS n, 'Gigabit managed switch with PoE+, rack mount kit included.' AS d, 'HW-SW24' AS code, 'Shelf B1' AS loc, 389.00 AS p
  UNION ALL SELECT 'Business Laptop 14 in', 'Business-class laptop, 16 GB memory, 512 GB SSD, 3-year warranty.', 'HW-LAP14', 'Shelf A2', 1149.00
  UNION ALL SELECT 'Cat6 Patch Cable 3 ft (10-pack)', 'Snagless Cat6 patch cables, assorted colours.', 'HW-CAB3', 'Bin D4', 39.00
  UNION ALL SELECT 'Firewall Appliance (small office)', 'Next-generation firewall for up to 50 users, 1-year subscription.', 'HW-FW1', 'Shelf B2', 749.00
  UNION ALL SELECT 'UPS 1500VA', 'Line-interactive battery backup, 8 outlets.', 'HW-UPS15', 'Shelf C1', 329.00
  UNION ALL SELECT 'Wi-Fi 6 Access Point', 'Ceiling or wall mount access point, controller managed.', 'HW-AP6', 'Shelf B3', 219.00
) x
JOIN categories c ON c.category_type = 'Income' AND c.category_name = 'Hardware'
WHERE NOT EXISTS (SELECT 1 FROM products p WHERE p.product_name = x.n);

-- Opening stock (what the shelves held a year ago; invoices from seeds 54 and 91 take units out, so the list ends at 3 switches,
-- 3 laptops, 57 cable packs, 4 firewalls, 4 UPS units and 8 access points)
INSERT INTO product_stock (stock_qty, stock_note, stock_product_id, stock_created_at)
SELECT x.q, x.note, p.product_id, NOW() - INTERVAL x.d DAY
FROM (
  SELECT '24-port Managed Switch' AS n, 6 AS q, 'Opening stock' AS note, 400 AS d
  UNION ALL SELECT 'Business Laptop 14 in', 10, 'Opening stock', 400
  UNION ALL SELECT 'Cat6 Patch Cable 3 ft (10-pack)', 60, 'Opening stock', 400
  UNION ALL SELECT 'Firewall Appliance (small office)', 5, 'Opening stock', 400
  UNION ALL SELECT 'UPS 1500VA', 4, 'Opening stock', 400
  UNION ALL SELECT 'Wi-Fi 6 Access Point', 14, 'Opening stock', 400
) x
JOIN products p ON p.product_name = x.n
WHERE NOT EXISTS (SELECT 1 FROM product_stock s WHERE s.stock_product_id = p.product_id AND s.stock_note = 'Opening stock');
