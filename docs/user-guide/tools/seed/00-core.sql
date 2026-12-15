-- Core demo data for the RivetMSP user-guide screenshots: the three technicians, nine client companies (plus one
-- archived client) with their contacts, locations and referral sources, and the portal login of Hannah Brooks.
-- Everything here is invented: addresses use the reserved .example domain and the 555-01xx phone range.
--
-- Run AFTER scripts/setup_cli.php has created the company "Lakeshore Managed IT" and the administrator Morgan Reyes.
-- Later seeds look these rows up by NAME (client name, contact name, user e-mail), never by numeric id, so they keep
-- working whatever AUTO_INCREMENT values the database started at. Safe to run again (every insert is guarded).
-- Dates are relative to NOW(); the build gives the session the company's UTC offset.

-- ---- Technicians (password for every demo login except the administrator: DemoPass#2026) --------------------------
INSERT INTO users (user_name, user_title, user_email, user_password, user_type, user_status, user_role_id, user_color, user_created_at)
SELECT x.n, x.t, x.e, '$2y$12$W.TLNA5HWkI38uveTbtJquCC9klTULnJRB5QRCqUpB1XDQ1ugUrL6', 1, 1,
       (SELECT role_id FROM user_roles WHERE role_name = 'Technician' LIMIT 1), x.c, NOW() - INTERVAL x.d DAY
FROM (
  SELECT 'Devon Park' AS n, 'Senior Technician' AS t, 'devon.park@lakeshoremsp.example' AS e, '#2f80ed' AS c, 520 AS d
  UNION ALL SELECT 'Sam Ortiz', 'Service Desk Technician', 'sam.ortiz@lakeshoremsp.example', '#27ae60', 410
  UNION ALL SELECT 'Jules Whitaker', 'Billing and Office Administrator', 'jules.whitaker@lakeshoremsp.example', '#9b51e0', 380
) x
WHERE NOT EXISTS (SELECT 1 FROM users u WHERE u.user_email = x.e);

INSERT INTO user_settings (user_id)
SELECT user_id FROM users
WHERE user_email IN ('devon.park@lakeshoremsp.example', 'sam.ortiz@lakeshoremsp.example', 'jules.whitaker@lakeshoremsp.example')
  AND user_id NOT IN (SELECT user_id FROM user_settings);

-- ---- Referral sources (Administration > Categories > Referral; "Friend" and "Search Engine" ship with the app) -----
INSERT INTO categories (category_name, category_type, category_color)
SELECT x.n, 'Referral', x.c
FROM (
  SELECT 'Client referral' AS n, 'green' AS c
  UNION ALL SELECT 'Chamber of Commerce', 'orange'
  UNION ALL SELECT 'Trade show', 'purple'
  UNION ALL SELECT 'Website form', 'teal'
  UNION ALL SELECT 'Cold call', 'gray'
) x
WHERE NOT EXISTS (SELECT 1 FROM categories c WHERE c.category_type = 'Referral' AND c.category_name = x.n);

-- ---- Clients (created in this order, so the first nine ids are the customers) --------------------------------------
-- Rate, terms and tax id are what the Billing tab shows. Old Mill Hardware Co. is the archived client.
INSERT INTO clients (client_name, client_type, client_website, client_referral, client_rate, client_currency_code, client_net_terms,
                     client_tax_id_number, client_abbreviation, client_notes, client_favorite, client_created_at, client_archived_at, client_accessed_at)
SELECT x.n, x.t, x.w, x.r, x.rate, 'USD', x.nt, x.tax, x.ab, x.notes, x.fav, NOW() - INTERVAL x.d DAY,
       IF(x.arch = 1, NOW() - INTERVAL 150 DAY, NULL), NOW() - INTERVAL x.acc HOUR
FROM (
  SELECT 'Northshore Dental Group' AS n, 'Healthcare' AS t, 'https://northshoredental.example' AS w, 'Chamber of Commerce' AS r, 135.00 AS rate, 30 AS nt,
         '39-5550101' AS tax, 'NSD' AS ab, 'Four-chair dental practice. HIPAA-regulated; imaging PCs must never be rebooted during business hours.' AS notes, 1 AS fav, 820 AS d, 0 AS arch, 1 AS acc
  UNION ALL SELECT 'Birchwood Law Partners', 'Legal', 'https://birchwoodlaw.example', 'Client referral', 150.00, 30, '39-5550102', 'BLP', 'Eight-lawyer firm. Matter files live on the document server; the partners travel and use iPads.', 0, 790, 0, 30
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Manufacturing', 'https://granitepeakmfg.example', 'Trade show', 125.00, 30, '39-5550103', 'GPM', 'Metal fabrication plant with two buildings. Line 3 never restarts during a shift.', 0, 760, 0, 5
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Finance', 'https://lakeviewfcu.example', 'Chamber of Commerce', 165.00, 15, '39-5550104', 'LFCU', 'Two branches. Examiner reports are due quarterly; every change inside the card network needs an approved change ticket.', 1, 730, 0, 20
  UNION ALL SELECT 'Cedar & Pine Architects', 'Architecture', 'https://cedarpinearch.example', 'Search Engine', 120.00, 30, '39-5550105', 'CPA', 'Small studio with CAD workstations and a large-format plotter.', 0, 700, 0, 48
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'Healthcare', 'https://maplestvet.example', 'Friend', 115.00, 30, '39-5550106', 'MSVC', 'One clinic, six exam-room PCs and a practice-management server.', 0, 650, 0, 72
  UNION ALL SELECT 'Ironwood Logistics', 'Transportation', 'https://ironwoodlogistics.example', 'Trade show', 130.00, 30, '39-5550107', 'IWL', 'Regional freight carrier. Warehouse scanners must stay connected during loading hours.', 0, 600, 0, 9
  UNION ALL SELECT 'Bluebird Early Learning', 'Education', 'https://bluebirdlearning.example', 'Client referral', 95.00, 30, '39-5550108', 'BEL', 'Non-profit preschool. Discounted rate; classroom Chromebooks and one office.', 0, 560, 0, 96
  UNION ALL SELECT 'Kestrel Property Management', 'Real Estate', 'https://kestrelproperties.example', 'Website form', 125.00, 30, '39-5550109', 'KPM', 'Manages six buildings; the lobby kiosk and guest Wi-Fi are the frequent requests.', 0, 520, 0, 120
  UNION ALL SELECT 'Old Mill Hardware Co.', 'Retail', 'https://oldmillhardware.example', 'Friend', 95.00, 30, '39-5550110', 'OMH', 'Archived: closed the store and ended the service agreement.', 0, 900, 1, 2000
) x
WHERE NOT EXISTS (SELECT 1 FROM clients c WHERE c.client_name = x.n);

-- ---- Locations (a client's primary location is the lowest-numbered one, so the primary is created first) ----------
INSERT INTO locations (location_name, location_description, location_country, location_address, location_city, location_state, location_zip,
                       location_phone_country_code, location_phone, location_hours, location_primary, location_client_id, location_created_at, location_archived_at)
SELECT x.ln, x.descr, 'United States', x.a, x.c, 'WI', x.z, '1', x.ph, x.h, x.pr, cl.client_id, NOW() - INTERVAL x.d DAY,
       IF(x.cn = 'Old Mill Hardware Co.', NOW() - INTERVAL 150 DAY, NULL)
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Main Office' AS ln, 'Four operatories, front desk and the server closet' AS descr, '410 Lake Drive' AS a, 'Madison' AS c, '53704' AS z, '6085550120' AS ph, 'Mon-Thu 7:30-17:00' AS h, 1 AS pr, 820 AS d
  UNION ALL SELECT 'Northshore Dental Group', 'Sun Prairie Satellite', 'Two-chair satellite office', '1480 Columbus Street', 'Sun Prairie', '53590', '6085550121', 'Tue-Fri 8:00-16:00', 0, 500
  UNION ALL SELECT 'Birchwood Law Partners', 'Downtown Office', 'Eighth floor suite on the Capitol Square', '22 Capitol Square, Suite 600', 'Madison', '53703', '6085550122', 'Mon-Fri 8:00-17:30', 1, 790
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Plant 1', 'Production floor, CNC cells and the OT network cabinet', '3300 Industrial Parkway', 'Janesville', '53546', '6085550123', 'Mon-Fri 6:00-22:00', 1, 760
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Administration Building', 'Offices, finance and the main server room', '3290 Industrial Parkway', 'Janesville', '53546', '6085550124', 'Mon-Fri 8:00-17:00', 0, 740
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Main Branch', 'Head office, teller line and the branch server', '150 State Street', 'Madison', '53703', '6085550125', 'Mon-Fri 9:00-17:00, Sat 9:00-12:00', 1, 730
  UNION ALL SELECT 'Lakeview Family Credit Union', 'West Branch', 'Drive-through branch', '7710 Mineral Point Road', 'Madison', '53717', '6085550126', 'Mon-Fri 9:00-17:00', 0, 690
  UNION ALL SELECT 'Cedar & Pine Architects', 'Studio', 'Drafting studio, plotter and meeting room', '915 Williamson Street', 'Madison', '53703', '6085550127', 'Mon-Fri 8:30-17:30', 1, 700
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'Clinic', 'Reception, six exam rooms and the lab', '640 Maple Street', 'Middleton', '53562', '6085550128', 'Mon-Sat 8:00-18:00', 1, 650
  UNION ALL SELECT 'Ironwood Logistics', 'Dispatch Office', 'Dispatch, accounting and the network closet', '5200 Commerce Court', 'Fitchburg', '53711', '6085550129', 'Mon-Fri 5:00-19:00', 1, 600
  UNION ALL SELECT 'Ironwood Logistics', 'Distribution Center', 'Warehouse, loading docks and scanners', '5210 Commerce Court', 'Fitchburg', '53711', '6085550130', 'Mon-Sat 5:00-21:00', 0, 590
  UNION ALL SELECT 'Bluebird Early Learning', 'Main Campus', 'Classrooms, office and playground', '28 Orchard Lane', 'Verona', '53593', '6085550131', 'Mon-Fri 6:30-18:00', 1, 560
  UNION ALL SELECT 'Kestrel Property Management', 'Management Office', 'Leasing office and the building lobby', '1010 Regent Street', 'Madison', '53715', '6085550132', 'Mon-Fri 8:00-17:00', 1, 520
  UNION ALL SELECT 'Old Mill Hardware Co.', 'Store', 'Closed', '18 Mill Road', 'Stoughton', '53589', '6085550139', NULL, 1, 900
) x
JOIN clients cl ON cl.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM locations l WHERE l.location_client_id = cl.client_id AND l.location_name = x.ln);

-- ---- Contacts -------------------------------------------------------------------------------------------------------
-- 26 active contacts at the nine clients (the ten lead contacts come with seed 60) and two archived ones.
INSERT INTO contacts (contact_name, contact_title, contact_email, contact_phone_country_code, contact_phone, contact_extension, contact_mobile_country_code, contact_mobile, contact_department,
                      contact_primary, contact_important, contact_billing, contact_technical, contact_client_id, contact_location_id, contact_created_at, contact_archived_at)
SELECT x.n, x.t, x.e, '1', x.ph, x.ext, IF(x.mob IS NULL, NULL, '1'), x.mob, x.dept, x.pri, x.imp, x.bil, x.tech, cl.client_id,
       COALESCE((SELECT l.location_id FROM locations l WHERE l.location_client_id = cl.client_id AND l.location_name = x.loc LIMIT 1), 0),
       NOW() - INTERVAL x.d DAY, IF(x.arch = 1, NOW() - INTERVAL 90 DAY, NULL)
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Dr. Priya Raman' AS n, 'Owner and Lead Dentist' AS t, 'priya.raman@northshoredental.example' AS e, '6085550140' AS ph, '101' AS ext, '6085550240' AS mob, 'Clinical' AS dept, 'Main Office' AS loc, 1 AS pri, 1 AS imp, 0 AS bil, 0 AS tech, 820 AS d, 0 AS arch
  UNION ALL SELECT 'Northshore Dental Group', 'Hannah Brooks', 'Office Manager', 'hannah.brooks@northshoredental.example', '6085550141', '102', '6085550241', 'Administration', 'Main Office', 0, 1, 1, 1, 790, 0
  UNION ALL SELECT 'Northshore Dental Group', 'Luis Ferreira', 'Dental Hygienist', 'luis.ferreira@northshoredental.example', '6085550142', '110', NULL, 'Clinical', 'Sun Prairie Satellite', 0, 0, 0, 0, 480, 0
  UNION ALL SELECT 'Birchwood Law Partners', 'Margaret Birchwood', 'Managing Partner', 'margaret.birchwood@birchwoodlaw.example', '6085550143', '201', '6085550243', 'Partners', 'Downtown Office', 1, 1, 0, 0, 790, 0
  UNION ALL SELECT 'Birchwood Law Partners', 'Theo Lindqvist', 'Firm Administrator', 'theo.lindqvist@birchwoodlaw.example', '6085550144', '202', NULL, 'Administration', 'Downtown Office', 0, 1, 1, 1, 780, 0
  UNION ALL SELECT 'Birchwood Law Partners', 'Anika Desai', 'Senior Paralegal', 'anika.desai@birchwoodlaw.example', '6085550145', '210', NULL, 'Legal Support', 'Downtown Office', 0, 0, 0, 0, 400, 0
  UNION ALL SELECT 'Birchwood Law Partners', 'Pat Lindgren', 'Former Receptionist', 'pat.lindgren@birchwoodlaw.example', '6085550168', '211', NULL, 'Administration', 'Downtown Office', 0, 0, 0, 0, 700, 1
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Robert Kowalski', 'Plant Manager', 'robert.kowalski@granitepeakmfg.example', '6085550146', '301', '6085550246', 'Operations', 'Plant 1', 1, 1, 0, 0, 760, 0
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Marcus Webb', 'Controls Technician', 'marcus.webb@granitepeakmfg.example', '6085550147', '310', NULL, 'Maintenance', 'Plant 1', 0, 0, 0, 1, 700, 0
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Denise Hargrove', 'Office Manager', 'denise.hargrove@granitepeakmfg.example', '6085550148', '320', NULL, 'Administration', 'Administration Building', 0, 0, 1, 0, 690, 0
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Elena Voss', 'Chief Executive Officer', 'elena.voss@lakeviewfcu.example', '6085550149', '401', '6085550249', 'Executive', 'Main Branch', 1, 1, 0, 0, 730, 0
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Gordon Pike', 'Compliance Manager', 'gordon.pike@lakeviewfcu.example', '6085550150', '410', NULL, 'Compliance', 'Main Branch', 0, 1, 0, 1, 720, 0
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Camille Dubois', 'Branch Operations Manager', 'camille.dubois@lakeviewfcu.example', '6085550151', '420', NULL, 'Operations', 'West Branch', 0, 0, 1, 0, 600, 0
  UNION ALL SELECT 'Cedar & Pine Architects', 'Oliver Cedar', 'Principal Architect', 'oliver.cedar@cedarpinearch.example', '6085550152', '501', '6085550252', 'Principals', 'Studio', 1, 1, 1, 0, 700, 0
  UNION ALL SELECT 'Cedar & Pine Architects', 'Wen Li', 'Studio Manager', 'wen.li@cedarpinearch.example', '6085550153', '510', NULL, 'Administration', 'Studio', 0, 0, 0, 1, 640, 0
  UNION ALL SELECT 'Cedar & Pine Architects', 'Rosa Martinelli', 'Project Architect', 'rosa.martinelli@cedarpinearch.example', '6085550154', '520', NULL, 'Design', 'Studio', 0, 0, 0, 0, 420, 0
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'Dr. Alan Whitcomb', 'Veterinarian and Owner', 'alan.whitcomb@maplestvet.example', '6085550155', '601', '6085550255', 'Clinical', 'Clinic', 1, 1, 0, 0, 650, 0
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'Beth Nakamura', 'Practice Manager', 'beth.nakamura@maplestvet.example', '6085550156', '610', NULL, 'Administration', 'Clinic', 0, 1, 1, 1, 640, 0
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'Carlos Ibarra', 'Veterinary Technician', 'carlos.ibarra@maplestvet.example', '6085550157', '620', NULL, 'Clinical', 'Clinic', 0, 0, 0, 0, 380, 0
  UNION ALL SELECT 'Ironwood Logistics', 'Frank Delaney', 'Operations Director', 'frank.delaney@ironwoodlogistics.example', '6085550158', '701', '6085550258', 'Operations', 'Dispatch Office', 1, 1, 1, 0, 600, 0
  UNION ALL SELECT 'Ironwood Logistics', 'Tara Okonkwo', 'Warehouse Manager', 'tara.okonkwo@ironwoodlogistics.example', '6085550159', '710', NULL, 'Warehouse', 'Distribution Center', 0, 0, 0, 1, 590, 0
  UNION ALL SELECT 'Ironwood Logistics', 'Nate Fairbanks', 'Dispatcher', 'nate.fairbanks@ironwoodlogistics.example', '6085550160', '720', NULL, 'Operations', 'Dispatch Office', 0, 0, 0, 0, 300, 0
  UNION ALL SELECT 'Bluebird Early Learning', 'Sunita Patel', 'Executive Director', 'sunita.patel@bluebirdlearning.example', '6085550161', '801', '6085550261', 'Administration', 'Main Campus', 1, 1, 1, 0, 560, 0
  UNION ALL SELECT 'Bluebird Early Learning', 'Jill Anderson', 'Lead Teacher', 'jill.anderson@bluebirdlearning.example', '6085550162', '810', NULL, 'Classrooms', 'Main Campus', 0, 0, 0, 0, 450, 0
  UNION ALL SELECT 'Bluebird Early Learning', 'Kevin Moreau', 'Facilities Coordinator', 'kevin.moreau@bluebirdlearning.example', '6085550163', '820', NULL, 'Facilities', 'Main Campus', 0, 0, 0, 1, 300, 0
  UNION ALL SELECT 'Kestrel Property Management', 'Imani Carter', 'Director of Property Operations', 'imani.carter@kestrelproperties.example', '6085550164', '901', '6085550264', 'Operations', 'Management Office', 1, 1, 1, 1, 520, 0
  UNION ALL SELECT 'Kestrel Property Management', 'Paul Gustafson', 'Building Engineer', 'paul.gustafson@kestrelproperties.example', '6085550165', '910', NULL, 'Operations', 'Management Office', 0, 0, 0, 0, 380, 0
  UNION ALL SELECT 'Old Mill Hardware Co.', 'Walt Henderson', 'Owner', 'walt.henderson@oldmillhardware.example', '6085550166', NULL, NULL, 'Management', 'Store', 1, 1, 1, 0, 900, 1
) x
JOIN clients cl ON cl.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM contacts c WHERE c.contact_client_id = cl.client_id AND c.contact_name = x.n);

-- The Primary badge on a client's list comes from contact_primary; a client's primary location is flagged on the location.

-- ---- Client portal login for Hannah Brooks (Northshore Dental; billing + technical contact) ---------------------------
INSERT INTO users (user_name, user_email, user_password, user_auth_method, user_type, user_status, user_created_at)
SELECT c.contact_name, c.contact_email, '$2y$12$W.TLNA5HWkI38uveTbtJquCC9klTULnJRB5QRCqUpB1XDQ1ugUrL6', 'local', 2, 1, NOW() - INTERVAL 400 DAY
FROM contacts c
WHERE c.contact_email = 'hannah.brooks@northshoredental.example'
  AND NOT EXISTS (SELECT 1 FROM users u WHERE u.user_email = c.contact_email AND u.user_type = 2);

UPDATE contacts c JOIN users u ON u.user_email = c.contact_email AND u.user_type = 2
   SET c.contact_user_id = u.user_id
 WHERE c.contact_email = 'hannah.brooks@northshoredental.example' AND c.contact_user_id = 0;

-- The company's own phone number is shown formatted, like the clients' (the setup wizard leaves the country code empty)
UPDATE companies SET company_phone_country_code = '1' WHERE company_id = 1 AND (company_phone_country_code IS NULL OR company_phone_country_code = '');
