-- Clients, group 4: tags on clients, contacts and locations, contact notes, and a few Contact notes (call / email /
-- meeting log) so the Clients, Contacts and Locations pages have something to filter and read.
-- Depends on 00-core.sql (clients, contacts, locations, users by name / e-mail). Everything is invented. Safe to run again.

-- ---- Tags ---------------------------------------------------------------------------------------------------------
-- tag_type: 1 = client, 2 = location, 3 = contact. The colour is used as a CSS colour, the icon is a Font Awesome name.
INSERT INTO tags (tag_name, tag_type, tag_color, tag_icon)
SELECT x.n, x.t, x.c, x.i
FROM (
  SELECT 'Managed services' AS n, 1 AS t, 'blue' AS c, 'shield-alt' AS i
  UNION ALL SELECT 'Regulated', 1, 'orange', 'balance-scale'
  UNION ALL SELECT 'Co-managed', 1, 'purple', 'handshake'
  UNION ALL SELECT 'Server room', 2, 'teal', 'server'
  UNION ALL SELECT 'Decision maker', 3, 'red', 'user-tie'
  UNION ALL SELECT 'After-hours contact', 3, '#5a189a', 'moon'
  UNION ALL SELECT 'Security newsletter', 3, 'teal', 'envelope'
) x
WHERE NOT EXISTS (SELECT 1 FROM tags g WHERE g.tag_name = x.n AND g.tag_type = x.t);

-- Client tags: Regulated is on three clients (the filter screenshot shows three rows).
INSERT IGNORE INTO client_tags (client_id, tag_id)
SELECT c.client_id, g.tag_id
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Managed services' AS tn
  UNION ALL SELECT 'Northshore Dental Group', 'Regulated'
  UNION ALL SELECT 'Birchwood Law Partners', 'Managed services'
  UNION ALL SELECT 'Birchwood Law Partners', 'Regulated'
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Managed services'
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Regulated'
  UNION ALL SELECT 'Cedar & Pine Architects', 'Managed services'
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'Managed services'
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Co-managed'
  UNION ALL SELECT 'Ironwood Logistics', 'Co-managed'
) x
JOIN clients c ON c.client_name = x.cn
JOIN tags g ON g.tag_name = x.tn AND g.tag_type = 1;

-- Contact tags (the Security newsletter tag on ten contacts is applied by seed 62).
INSERT IGNORE INTO contact_tags (contact_id, tag_id)
SELECT ct.contact_id, g.tag_id
FROM (
  SELECT 'Dr. Priya Raman' AS n, 'Decision maker' AS tn
  UNION ALL SELECT 'Elena Voss', 'Decision maker'
  UNION ALL SELECT 'Hannah Brooks', 'After-hours contact'
) x
JOIN contacts ct ON ct.contact_name = x.n
JOIN tags g ON g.tag_name = x.tn AND g.tag_type = 3;

-- Location tags
INSERT IGNORE INTO location_tags (location_id, tag_id)
SELECT l.location_id, g.tag_id
FROM locations l
JOIN clients c ON c.client_id = l.location_client_id
JOIN tags g ON g.tag_name = 'Server room' AND g.tag_type = 2
WHERE (c.client_name = 'Granite Peak Manufacturing' AND l.location_name = 'Administration Building')
   OR (c.client_name = 'Northshore Dental Group' AND l.location_name = 'Main Office')
   OR (c.client_name = 'Ironwood Logistics' AND l.location_name = 'Dispatch Office');

-- ---- Contact notes (the Notes log on a contact's page; type is Call, Email, Meeting, In Person or Note) -------------
INSERT INTO contact_notes (contact_note_type, contact_note, contact_note_created_by, contact_note_created_at, contact_note_contact_id)
SELECT x.t, x.note, u.user_id, NOW() - INTERVAL x.d DAY, ct.contact_id
FROM (
  SELECT 'Hannah Brooks' AS cn, 'Call' AS t, 'Called about the front desk printer. She prefers a text message before we touch the front desk PC during patient hours.' AS note, 'devon.park@lakeshoremsp.example' AS ue, 42 AS d
  UNION ALL SELECT 'Hannah Brooks', 'Meeting', 'Quarterly review in the office: two stale accounts removed, spare laptop for the hygiene room approved.', 'morgan.reyes@lakeshoremsp.example', 70
  UNION ALL SELECT 'Dr. Priya Raman', 'Email', 'Confirmed the imaging server is never rebooted before 6 pm. Any maintenance goes through Hannah first.', 'morgan.reyes@lakeshoremsp.example', 95
  UNION ALL SELECT 'Theo Lindqvist', 'Note', 'Approves password and mail changes for the firm. Partners must be told before anything happens to their iPads.', 'sam.ortiz@lakeshoremsp.example', 60
  UNION ALL SELECT 'Robert Kowalski', 'In Person', 'Walked the plant with Robert. Line 3 can only be touched on Sunday evenings.', 'sam.ortiz@lakeshoremsp.example', 33
  UNION ALL SELECT 'Gordon Pike', 'Call', 'Examiner visit is in six weeks; he wants the compliance snapshot refreshed two weeks before.', 'morgan.reyes@lakeshoremsp.example', 21
) x
JOIN contacts ct ON ct.contact_name = x.cn
JOIN users u ON u.user_email = x.ue
WHERE NOT EXISTS (SELECT 1 FROM contact_notes n WHERE n.contact_note_contact_id = ct.contact_id AND n.contact_note = x.note);

-- ---- Client notes (client note log) --------------------------------------------------------------------------------
INSERT INTO client_notes (client_note_type, client_note, client_note_created_by, client_note_created_at, client_note_client_id)
SELECT x.t, x.note, u.user_id, NOW() - INTERVAL x.d DAY, c.client_id
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Meeting' AS t, 'Business review: renewed the Fully Managed IT Agreement for another year and agreed to add the Sun Prairie office to monitoring.' AS note, 'morgan.reyes@lakeshoremsp.example' AS ue, 120 AS d
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Note', 'Plant IT is co-managed: their controls technician owns the PLC network, we own everything with an Ethernet cable and a user.', 'morgan.reyes@lakeshoremsp.example', 200
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Meeting', 'Agreed a quarterly examiner report; Gordon Pike signs off every change ticket in the card network.', 'morgan.reyes@lakeshoremsp.example', 150
  UNION ALL SELECT 'Bluebird Early Learning', 'Note', 'Non-profit rate approved by Morgan: $100.00 off every monthly invoice.', 'jules.whitaker@lakeshoremsp.example', 180
  UNION ALL SELECT 'Old Mill Hardware Co.', 'Note', 'Store closed. Agreement ended and the client archived.', 'jules.whitaker@lakeshoremsp.example', 150
) x
JOIN clients c ON c.client_name = x.cn
JOIN users u ON u.user_email = x.ue
WHERE NOT EXISTS (SELECT 1 FROM client_notes n WHERE n.client_note_client_id = c.client_id AND n.client_note = x.note);
