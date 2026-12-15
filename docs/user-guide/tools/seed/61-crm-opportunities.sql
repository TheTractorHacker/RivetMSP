-- CRM, part 2 (guide page 21): the sales pipeline. Eight opportunities: six open (two each in Qualification, Proposal and
-- Negotiation: 81,300.00 open, 41,740.00 weighted), one Won this month (18,900.00) and one Lost (9,400.00). Each belongs to a
-- client or lead and to that company's primary contact; close dates are relative to today.
-- Depends on 00-core.sql, 60-crm-leads.sql. Everything is invented. Safe to run again.

CREATE TEMPORARY TABLE tmp_opp (n VARCHAR(255), cn VARCHAR(200), stage VARCHAR(40), amt DECIMAL(12,2), prob INT, close_off INT, st VARCHAR(12), owner_email VARCHAR(200), notes TEXT, age INT);
INSERT INTO tmp_opp VALUES
 ('Backup and disaster recovery upgrade', 'Northshore Dental Group', 'Qualification', 4800.00, 20, 44, 'open', 'devon.park@lakeshoremsp.example', 'Off-site copy of the imaging server and a tested restore plan.', 20),
 ('Warehouse Wi-Fi survey and install', 'Ironwood Logistics', 'Qualification', 3200.00, 20, 59, 'open', 'sam.ortiz@lakeshoremsp.example', 'Follow-on to the dock 2 scanner dropouts.', 14),
 ('Annual security assessment', 'Lakeview Family Credit Union', 'Proposal', 12000.00, 40, 13, 'open', 'devon.park@lakeshoremsp.example', 'Proposal sent after the examiner findings.', 35),
 ('Microsoft 365 security bundle', 'Birchwood Law Partners', 'Proposal', 7200.00, 40, 20, 'open', 'morgan.reyes@lakeshoremsp.example', 'Conditional access, mail filtering and awareness training for fourteen users.', 25),
 ('Plant network refresh', 'Granite Peak Manufacturing', 'Negotiation', 38500.00, 60, 29, 'open', 'morgan.reyes@lakeshoremsp.example', 'Switches, access points and the plant firewall; waiting for the capital budget.', 50),
 ('Managed services agreement', 'Lodestar Freight Brokers', 'Negotiation', 15600.00, 60, 9, 'open', 'devon.park@lakeshoremsp.example', 'Twelve-month term with a 60-day opt-out. Signature date to be agreed.', 40),
 ('Workstation refresh (CAD seats)', 'Cedar & Pine Architects', 'Won', 18900.00, 100, -1, 'won', 'sam.ortiz@lakeshoremsp.example', 'Nine CAD workstations, delivered and billed.', 60),
 ('Practice server replacement', 'Maple Street Veterinary Clinic', 'Lost', 9400.00, 0, -11, 'lost', 'devon.park@lakeshoremsp.example', 'Dr. Whitcomb chose to move the practice software to the vendor cloud instead.', 75);

INSERT INTO opportunities (opportunity_name, opportunity_client_id, opportunity_contact_id, opportunity_stage, opportunity_amount, opportunity_probability,
                           opportunity_close_date, opportunity_status, opportunity_owner, opportunity_notes, opportunity_created_at, opportunity_updated_at)
SELECT o.n, c.client_id,
       COALESCE((SELECT ct.contact_id FROM contacts ct WHERE ct.contact_client_id = c.client_id AND ct.contact_primary = 1 AND ct.contact_archived_at IS NULL ORDER BY ct.contact_id LIMIT 1), 0),
       o.stage, o.amt, o.prob, DATE_ADD(CURDATE(), INTERVAL o.close_off DAY), o.st, u.user_id, o.notes, NOW() - INTERVAL o.age DAY,
       -- a Won deal counts for "Won this month" when it was last updated this month
       IF(o.st = 'won', NOW() - INTERVAL LEAST(1, DAY(CURDATE()) - 1) DAY, NOW() - INTERVAL GREATEST(0, o.age - 10) DAY)
FROM tmp_opp o
JOIN clients c ON c.client_name = o.cn
JOIN users u ON u.user_email = o.owner_email
WHERE NOT EXISTS (SELECT 1 FROM opportunities x WHERE x.opportunity_name = o.n AND x.opportunity_client_id = c.client_id);
DROP TEMPORARY TABLE tmp_opp;
