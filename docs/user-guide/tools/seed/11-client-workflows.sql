-- Client workflows (Organization > Onboarding & Offboarding and Administration > Templates > Client workflows).
-- Five checklist templates and four runs in four different states (in progress, cancelled, completed, completed with
-- exceptions). Runs copy their tasks from the template, as the app does when a run is started.
-- Depends on 00-core.sql (clients, contacts, users). Everything is invented. Safe to run again.

-- ---- Templates -----------------------------------------------------------------------------------------------------
INSERT INTO workflow_templates (name, type, description, is_active, created_by, created_at)
SELECT x.n, x.t, x.d, x.a, (SELECT user_id FROM users WHERE user_email = 'morgan.reyes@lakeshoremsp.example'), NOW() - INTERVAL x.age DAY
FROM (
  SELECT 'Legacy server cut-over checklist' AS n, 'onboarding' AS t, 'Retired: the old on-premises server migration checklist. Kept for reference and no longer used.' AS d, 0 AS a, 300 AS age
  UNION ALL SELECT 'New client onboarding', 'onboarding', 'Everything we do in the first month with a new managed client: agreements, access, documentation and the first health check.', 1, 400
  UNION ALL SELECT 'New starter setup', 'onboarding', 'A new person joins a client: account, licences, computer and a first-day check.', 1, 380
  UNION ALL SELECT 'Client offboarding', 'offboarding', 'A client leaves: final invoice, removing our tools, handing over what belongs to them and archiving the record.', 1, 370
  UNION ALL SELECT 'Leaver offboarding', 'offboarding', 'A person leaves a client: stop access, keep the mail, collect hardware and remove licences.', 1, 360
) x
WHERE NOT EXISTS (SELECT 1 FROM workflow_templates t WHERE t.name = x.n);

-- ---- Template tasks (title, instructions, category, owner, required) ------------------------------------------------
INSERT INTO workflow_template_tasks (workflow_template_id, title, instructions, category, default_owner, required, sort_order)
SELECT t.workflow_template_id, x.title, x.ins, x.cat, x.own, x.req, x.ord
FROM (
  SELECT 'New client onboarding' AS tn, 'Signed service agreement on file' AS title, 'Attach the signed agreement to the client record (Contracts).' AS ins, 'Paperwork' AS cat, 'Account manager' AS own, 1 AS req, 1 AS ord
  UNION ALL SELECT 'New client onboarding', 'Primary, billing and technical contacts entered', 'Tick the matching boxes on each contact so invoices and portal access go to the right people.', 'Paperwork', 'Account manager', 1, 2
  UNION ALL SELECT 'New client onboarding', 'Administrator access to the Microsoft 365 tenant', 'Record the delegated admin or a break-glass account in Credentials.', 'Identity', 'Service desk', 1, 3
  UNION ALL SELECT 'New client onboarding', 'Network and device inventory documented', 'Walk each site, add assets and networks, take photos of the rack.', 'Documentation', 'Field technician', 1, 4
  UNION ALL SELECT 'New client onboarding', 'Endpoint protection and patching enrolled', 'Install the agent on every workstation and server.', 'Security', 'Service desk', 1, 5
  UNION ALL SELECT 'New client onboarding', 'Backups verified with a test restore', 'Restore one file and one mailbox item and note the result.', 'Resilience', 'Field technician', 1, 6
  UNION ALL SELECT 'New client onboarding', 'Recurring invoice created', 'Create the monthly recurring invoice from the agreed price list.', 'Billing', 'Billing', 1, 7
  UNION ALL SELECT 'New client onboarding', 'Welcome call with the primary contact', 'Explain how to raise a ticket and what the portal offers.', 'Relationship', 'Account manager', 0, 8
  UNION ALL SELECT 'New client onboarding', 'Schedule the 30-day health check', 'Add a calendar appointment for a month from the start date.', 'Relationship', 'Account manager', 0, 9
  UNION ALL SELECT 'New starter setup', 'Create the user account and mailbox', 'Use the starter form from the client; copy the licence set of a similar role.', 'Identity', 'Service desk', 1, 1
  UNION ALL SELECT 'New starter setup', 'Assign licences and security groups', 'Microsoft 365, line-of-business apps and shared folders.', 'Identity', 'Service desk', 1, 2
  UNION ALL SELECT 'New starter setup', 'Prepare and deliver the computer', 'Image, enrol in monitoring, label and hand over.', 'Hardware', 'Field technician', 1, 3
  UNION ALL SELECT 'New starter setup', 'Set up multi-factor sign-in', 'Walk the person through the authenticator app on their phone.', 'Security', 'Service desk', 1, 4
  UNION ALL SELECT 'New starter setup', 'First-day check-in', 'Call after lunch on the first day to catch anything missing.', 'Relationship', 'Service desk', 0, 5
  UNION ALL SELECT 'Client offboarding', 'Final invoice issued', 'Include any unbilled time and cancel the recurring invoice.', 'Billing', 'Billing', 1, 1
  UNION ALL SELECT 'Client offboarding', 'Remove our remote access tools', 'Uninstall the agent and remote tool from every device.', 'Access', 'Service desk', 1, 2
  UNION ALL SELECT 'Client offboarding', 'Hand over administrator credentials', 'Give the client their admin passwords in person or by secure link.', 'Access', 'Account manager', 1, 3
  UNION ALL SELECT 'Client offboarding', 'Export documentation for the client', 'Use Export Data on the client page.', 'Documentation', 'Service desk', 1, 4
  UNION ALL SELECT 'Client offboarding', 'Archive the client', 'Last step, after the final invoice is paid.', 'Records', 'Account manager', 1, 5
  UNION ALL SELECT 'Leaver offboarding', 'Disable sign-in and reset the password', 'Do this at the time agreed with the client, not before.', 'Identity', 'Service desk', 1, 1
  UNION ALL SELECT 'Leaver offboarding', 'Convert or forward the mailbox', 'Ask the client who should receive the mail.', 'Identity', 'Service desk', 1, 2
  UNION ALL SELECT 'Leaver offboarding', 'Collect the computer and phone', 'Record the return on the asset and wipe the device.', 'Hardware', 'Field technician', 1, 3
  UNION ALL SELECT 'Leaver offboarding', 'Remove licences and group membership', 'Return unused licences to the pool.', 'Identity', 'Service desk', 0, 4
) x
JOIN workflow_templates t ON t.name = x.tn
WHERE NOT EXISTS (SELECT 1 FROM workflow_template_tasks k WHERE k.workflow_template_id = t.workflow_template_id AND k.title = x.title);

-- ---- Runs ----------------------------------------------------------------------------------------------------------
-- client, person (NULL = whole client), template, status, started days ago, completed days ago, tasks done (the first n)
CREATE TEMPORARY TABLE tmp_runs (cn VARCHAR(200), pn VARCHAR(200), tn VARCHAR(200), st VARCHAR(40), started INT, finished INT, done INT);
INSERT INTO tmp_runs VALUES
  ('Kestrel Property Management', NULL, 'New client onboarding', 'in_progress', 7, NULL, 5),
  ('Cedar & Pine Architects', 'Rosa Martinelli', 'Leaver offboarding', 'cancelled', 15, 15, 0),
  ('Bluebird Early Learning', 'Kevin Moreau', 'New starter setup', 'completed', 22, 20, 5),
  ('Old Mill Hardware Co.', NULL, 'Client offboarding', 'completed_with_exceptions', 53, 42, 5);

INSERT INTO workflow_runs (workflow_template_id, client_id, contact_id, type, status, started_by, started_at, completed_at, notes)
SELECT t.workflow_template_id, c.client_id, COALESCE(ct.contact_id, 0), t.type, r.st,
       (SELECT user_id FROM users WHERE user_email = 'morgan.reyes@lakeshoremsp.example'),
       NOW() - INTERVAL r.started DAY, IF(r.finished IS NULL, NULL, NOW() - INTERVAL r.finished DAY),
       IF(r.st = 'cancelled', 'Rosa stayed on; the leaver request was withdrawn.', NULL)
FROM tmp_runs r
JOIN clients c ON c.client_name = r.cn
JOIN workflow_templates t ON t.name = r.tn
LEFT JOIN contacts ct ON ct.contact_client_id = c.client_id AND ct.contact_name = r.pn
WHERE NOT EXISTS (SELECT 1 FROM workflow_runs w WHERE w.client_id = c.client_id AND w.workflow_template_id = t.workflow_template_id);

INSERT INTO workflow_run_tasks (run_id, title, instructions, category, default_owner, required, sort_order, status, completed_by, completed_at, skip_reason)
SELECT w.run_id, k.title, k.instructions, k.category, k.default_owner, k.required, k.sort_order,
       CASE WHEN r.st = 'completed_with_exceptions' AND k.title = 'Hand over administrator credentials' THEN 'skipped'
            WHEN k.sort_order <= r.done THEN 'completed' ELSE 'pending' END,
       IF(k.sort_order <= r.done, (SELECT user_id FROM users WHERE user_email = 'morgan.reyes@lakeshoremsp.example'), NULL),
       IF(k.sort_order <= r.done, w.started_at + INTERVAL k.sort_order DAY, NULL),
       IF(r.st = 'completed_with_exceptions' AND k.title = 'Hand over administrator credentials', 'Owner collected the password sheet in person when the store closed.', NULL)
FROM tmp_runs r
JOIN clients c ON c.client_name = r.cn
JOIN workflow_templates t ON t.name = r.tn
JOIN workflow_runs w ON w.client_id = c.client_id AND w.workflow_template_id = t.workflow_template_id
JOIN workflow_template_tasks k ON k.workflow_template_id = t.workflow_template_id
WHERE NOT EXISTS (SELECT 1 FROM workflow_run_tasks x WHERE x.run_id = w.run_id);

DROP TEMPORARY TABLE tmp_runs;
