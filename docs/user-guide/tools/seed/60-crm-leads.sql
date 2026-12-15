-- CRM, part 1 (guide page 21): ten sales leads. A lead is a row in the clients table with client_lead = 1; each has one primary
-- location and one contact, a source, an owner (one of the technicians or the administrator), a score and a stage
-- (client_lead_status). The board shows nine open leads in six stages and one Lost lead.
-- Seeds 62 (segments, campaigns) and 63 (activities) look the contacts up by NAME, so the names below must not change.
-- Depends on 00-core.sql (users). Everything is invented: .example domains, 555-01xx phones. Safe to run again.

CREATE TEMPORARY TABLE tmp_leads (
  ln VARCHAR(200), industry VARCHAR(100), site VARCHAR(200), src VARCHAR(60), st VARCHAR(40), owner_email VARCHAR(200), score INT, age INT,
  addr VARCHAR(200), city VARCHAR(100), zip VARCHAR(10), phone VARCHAR(20),
  cname VARCHAR(200), ctitle VARCHAR(200), cemail VARCHAR(200));
INSERT INTO tmp_leads VALUES
 ('Lodestar Freight Brokers', 'Transportation', 'https://lodestarfreight.example', 'Client referral', 'Negotiation', 'devon.park@lakeshoremsp.example', 90, 75, '2100 Freight Way', 'DeForest', '53532', '6085550179', 'Vivian Tran', 'Operations Manager', 'vivian.tran@lodestarfreight.example'),
 ('Harborview Chiropractic', 'Healthcare', 'https://harborviewchiro.example', 'Website form', 'New', 'devon.park@lakeshoremsp.example', 35, 12, '210 Harbor Street', 'Madison', '53703', '6085550171', 'Dr. Naomi Estrada', 'Owner', 'naomi.estrada@harborviewchiro.example'),
 ('Redfern Insurance Agency', 'Insurance', 'https://redferninsurance.example', 'Chamber event', 'New', 'sam.ortiz@lakeshoremsp.example', 42, 9, '48 Capitol Square', 'Madison', '53703', '6085550172', 'Calvin Redfern', 'Agency Principal', 'calvin.redfern@redferninsurance.example'),
 ('Summit Ridge Brewing Co.', 'Food and Beverage', 'https://summitridgebrewing.example', 'Trade show', 'Contacted', 'devon.park@lakeshoremsp.example', 55, 30, '905 Ridge Road', 'Middleton', '53562', '6085550173', 'Josie Marchetti', 'General Manager', 'josie.marchetti@summitridgebrewing.example'),
 ('Willow Creek Pediatrics', 'Healthcare', 'https://willowcreekpeds.example', 'Client referral', 'Contacted', 'morgan.reyes@lakeshoremsp.example', 61, 28, '77 Willow Creek Lane', 'Verona', '53593', '6085550174', 'Dr. Aaron Whitfield', 'Managing Partner', 'aaron.whitfield@willowcreekpeds.example'),
 ('Tamarack Engineering', 'Engineering', 'https://tamarackeng.example', 'Client referral', 'Qualified', 'morgan.reyes@lakeshoremsp.example', 78, 45, '620 Tamarack Trail', 'Waunakee', '53597', '6085550175', 'Priscilla Okafor', 'Office Manager', 'priscilla.okafor@tamarackeng.example'),
 ('Eastgate Auto Group', 'Automotive', 'https://eastgateauto.example', 'Website form', 'Qualified', 'sam.ortiz@lakeshoremsp.example', 72, 38, '4100 Eastgate Plaza', 'Madison', '53718', '6085550176', 'Dale Hutchins', 'Controller', 'dale.hutchins@eastgateauto.example'),
 ('Fairmont Title and Escrow', 'Financial Services', 'https://fairmonttitle.example', 'Chamber event', 'Proposal', 'morgan.reyes@lakeshoremsp.example', 85, 55, '12 Fairmont Avenue', 'Sun Prairie', '53590', '6085550177', 'Renata Solis', 'Closing Manager', 'renata.solis@fairmonttitle.example'),
 ('Meridian Lakes Realty', 'Real Estate', 'https://meridianlakesrealty.example', 'Website form', 'Proposal', 'devon.park@lakeshoremsp.example', 66, 33, '300 Lakeshore Drive', 'Monona', '53716', '6085550178', 'Noor Hadley', 'Broker and Owner', 'noor.hadley@meridianlakesrealty.example'),
 ('Prairie Hearth Bakery', 'Food and Beverage', 'https://prairiehearth.example', 'Cold call', 'Lost', 'sam.ortiz@lakeshoremsp.example', 20, 62, '15 Mill Street', 'Stoughton', '53589', '6085550170', 'Hollis Brandt', 'Owner', 'hollis.brandt@prairiehearth.example');

INSERT INTO clients (client_lead, client_name, client_type, client_website, client_currency_code, client_net_terms, client_lead_source, client_lead_status,
                     client_lead_owner, client_lead_score, client_created_at, client_notes)
SELECT 1, l.ln, l.industry, l.site, 'USD', 30, l.src, l.st, u.user_id, l.score, NOW() - INTERVAL l.age DAY, NULL
FROM tmp_leads l
JOIN users u ON u.user_email = l.owner_email
WHERE NOT EXISTS (SELECT 1 FROM clients c WHERE c.client_name = l.ln);

INSERT INTO locations (location_name, location_country, location_address, location_city, location_state, location_zip, location_phone_country_code, location_phone, location_primary, location_client_id, location_created_at)
SELECT 'Primary', 'United States', l.addr, l.city, 'WI', l.zip, '1', l.phone, 1, c.client_id, NOW() - INTERVAL l.age DAY
FROM tmp_leads l
JOIN clients c ON c.client_name = l.ln AND c.client_lead = 1
WHERE NOT EXISTS (SELECT 1 FROM locations x WHERE x.location_client_id = c.client_id AND x.location_primary = 1);

INSERT INTO contacts (contact_name, contact_title, contact_email, contact_phone_country_code, contact_phone, contact_primary, contact_important, contact_client_id, contact_location_id, contact_created_at)
SELECT l.cname, l.ctitle, l.cemail, '1', l.phone, 1, 1, c.client_id,
       COALESCE((SELECT x.location_id FROM locations x WHERE x.location_client_id = c.client_id AND x.location_primary = 1 LIMIT 1), 0), NOW() - INTERVAL l.age DAY
FROM tmp_leads l
JOIN clients c ON c.client_name = l.ln AND c.client_lead = 1
WHERE NOT EXISTS (SELECT 1 FROM contacts x WHERE x.contact_client_id = c.client_id AND x.contact_name = l.cname);

DROP TEMPORARY TABLE tmp_leads;
