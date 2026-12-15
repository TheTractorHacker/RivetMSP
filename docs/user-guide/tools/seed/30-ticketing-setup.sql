-- Ticketing setup for the user-guide demo (Administration > Ticketing and Templates): ticket boards and categories, ticket
-- tags, the service catalog behind Request Something, three ticket templates with their tasks and the SLA targets of the
-- default policy. Seed 31 (tickets), 32 (recurring tickets and requests) and 40-44 (field work) look all of this up by NAME.
-- Everything is invented. Safe to run again (every insert is guarded).

-- ---- Boards (top-level categories) and the three catalog sub-categories --------------------------------------------
-- "Projects" and "Remote Support" are added later by seed 40, which is why the list shows both spellings.
INSERT INTO categories (category_name, category_description, category_type, category_color, category_parent, category_sla_exempt, category_non_billable, category_order)
SELECT x.n, x.d, 'Ticket', x.c, 0, x.ex, x.nb, x.o
FROM (
  SELECT 'Remote' AS n, 'Fixes and questions handled over the phone or remote tools' AS d, '#2f80ed' AS c, 0 AS ex, 0 AS nb, 1 AS o
  UNION ALL SELECT 'On-Site', 'Visits to the client site', '#27ae60', 0, 0, 2
  UNION ALL SELECT 'Project', 'Larger planned work', '#9b51e0', 0, 0, 3
  UNION ALL SELECT 'Maintenance', 'Scheduled upkeep and monitoring follow-up', '#f2994a', 1, 1, 4
  UNION ALL SELECT 'Service Requests', 'Catalog requests: people, equipment, software', '#17a2b8', 0, 0, 5
) x
WHERE NOT EXISTS (SELECT 1 FROM categories c WHERE c.category_type = 'Ticket' AND c.category_name = x.n AND c.category_parent = 0);

INSERT INTO categories (category_name, category_description, category_type, category_color, category_parent, category_order)
SELECT x.n, x.d, 'Ticket', '#17a2b8', p.category_id, x.o
FROM (
  SELECT 'Hardware Request' AS n, 'Laptops, monitors, phones and peripherals' AS d, 1 AS o
  UNION ALL SELECT 'New User Setup', 'Accounts, mailbox and a workstation for a new hire', 2
  UNION ALL SELECT 'Software Install', 'Licensed or approved software on a workstation', 3
) x
JOIN categories p ON p.category_type = 'Ticket' AND p.category_name = 'Service Requests' AND p.category_parent = 0
WHERE NOT EXISTS (SELECT 1 FROM categories c WHERE c.category_type = 'Ticket' AND c.category_name = x.n AND c.category_parent = p.category_id);

-- ---- Ticket tags (tag_type 6) ---------------------------------------------------------------------------------------
INSERT INTO tags (tag_name, tag_type, tag_color, tag_icon)
SELECT x.n, 6, x.c, x.i
FROM (
  SELECT 'After hours' AS n, '#6f42c1' AS c, 'moon' AS i
  UNION ALL SELECT 'Compliance', '#007bff', 'clipboard-check'
  UNION ALL SELECT 'Security', '#dc3545', 'shield-alt'
  UNION ALL SELECT 'VIP', '#e83e8c', 'star'
  UNION ALL SELECT 'Waiting on parts', '#fd7e14', 'box'
) x
WHERE NOT EXISTS (SELECT 1 FROM tags g WHERE g.tag_name = x.n AND g.tag_type = 6);

-- ---- Service catalog (Request Something) ------------------------------------------------------------------------------
INSERT INTO service_catalog_items (name, description, icon, ticket_subject_template, ticket_category_id, default_priority, price, is_active, sort_order, requires_approval)
SELECT x.n, x.d, x.i, x.s, (SELECT c.category_id FROM categories c WHERE c.category_type = 'Ticket' AND c.category_name = x.cat ORDER BY c.category_parent DESC LIMIT 1),
       x.p, x.price, 1, x.o, x.ra
FROM (
  SELECT 'New hire setup' AS n, 'Accounts, mailbox and a ready workstation for a new employee.' AS d, 'fa-user-plus' AS i, 'New hire setup' AS s, 'New User Setup' AS cat, 'Medium' AS p, 175.00 AS price, 1 AS o, 0 AS ra
  UNION ALL SELECT 'New laptop or desktop', 'Quote and order a new computer. Needs approval before any purchase.', 'fa-laptop', 'New computer request', 'Hardware Request', 'Medium', 1450.00, 2, 1
  UNION ALL SELECT 'Install software', 'Ask for an approved application to be installed on a workstation.', 'fa-download', 'Software install request', 'Software Install', 'Low', NULL, 3, 0
  UNION ALL SELECT 'Password reset or locked account', 'Regain access to a work account.', 'fa-key', 'Password reset or locked account', 'Remote', 'High', NULL, 4, 0
  UNION ALL SELECT 'Report a problem', 'Something is broken or slow. Tell us what you see.', 'fa-exclamation-circle', 'Problem report', 'Remote', 'Medium', NULL, 5, 0
  UNION ALL SELECT 'Guest Wi-Fi access', 'Temporary Wi-Fi credentials for a visitor.', 'fa-wifi', 'Guest Wi-Fi access', 'On-Site', 'Low', NULL, 6, 0
) x
WHERE NOT EXISTS (SELECT 1 FROM service_catalog_items s WHERE s.name = x.n);

-- ---- Ticket templates and their tasks ---------------------------------------------------------------------------------
INSERT INTO ticket_templates (ticket_template_name, ticket_template_description, ticket_template_subject, ticket_template_details)
SELECT x.n, x.d, x.s, x.det
FROM (
  SELECT 'New hire setup' AS n, 'Everything needed before a new employee starts' AS d, 'New hire setup' AS s, '<p>Set up the account, mailbox, licences and workstation for the new employee. Start date and role are in the ticket.</p>' AS det
  UNION ALL SELECT 'Employee offboarding', 'Disable access and recover equipment', 'Employee offboarding', '<p>Stop access at the agreed time, keep the mailbox as the client asks and collect the equipment.</p>'
  UNION ALL SELECT 'Workstation replacement', 'Swap an end-of-life PC', 'Workstation replacement', '<p>Replace the old PC with a prepared one and move the user data across.</p>'
) x
WHERE NOT EXISTS (SELECT 1 FROM ticket_templates t WHERE t.ticket_template_name = x.n AND t.ticket_template_archived_at IS NULL);

INSERT INTO task_templates (task_template_name, task_template_order, task_template_completion_estimate, task_template_ticket_template_id)
SELECT x.task, x.o, x.mins, t.ticket_template_id
FROM (
  SELECT 'New hire setup' AS tn, 'Create the user account and mailbox' AS task, 1 AS o, 20 AS mins
  UNION ALL SELECT 'New hire setup', 'Assign licenses and add to groups', 2, 15
  UNION ALL SELECT 'New hire setup', 'Prepare and label the workstation', 3, 60
  UNION ALL SELECT 'New hire setup', 'Hand over equipment and confirm sign-in', 4, 30
  UNION ALL SELECT 'Employee offboarding', 'Disable sign-in and reset the password', 1, 10
  UNION ALL SELECT 'Employee offboarding', 'Forward or convert the mailbox', 2, 15
  UNION ALL SELECT 'Employee offboarding', 'Collect and wipe the equipment', 3, 45
  UNION ALL SELECT 'Workstation replacement', 'Image and enrol the new PC', 1, 60
  UNION ALL SELECT 'Workstation replacement', 'Move user data and printers', 2, 45
  UNION ALL SELECT 'Workstation replacement', 'Retire the old PC and update the asset record', 3, 20
) x
JOIN ticket_templates t ON t.ticket_template_name = x.tn AND t.ticket_template_archived_at IS NULL
WHERE NOT EXISTS (SELECT 1 FROM task_templates k WHERE k.task_template_ticket_template_id = t.ticket_template_id AND k.task_template_name = x.task);

-- ---- SLA targets of the default policy (minutes of business time: response / resolution) ------------------------------
UPDATE sla_policies
   SET policy_low_response = 480, policy_low_resolution = 4320,
       policy_medium_response = 240, policy_medium_resolution = 1440,
       policy_high_response = 60, policy_high_resolution = 480
 WHERE policy_is_default = 1 AND policy_low_response IS NULL;

-- ---- Example support mailbox (Administration > Ticketing > Mailboxes) --------------------------------------------------------
-- EXAMPLE DATA, NOT A LIVE CONNECTION: the mailbox is inactive and is never polled; the password is a placeholder, not a secret.
-- Seeds 32 (unmatched e-mail requests) and 96 (mail log, quarantine) attach their rows to it.
INSERT INTO mailboxes (mailbox_name, mailbox_email, mailbox_from_name, mailbox_type, mailbox_imap_host, mailbox_imap_port, mailbox_imap_encryption, mailbox_imap_username,
                       mailbox_imap_password_enc, mailbox_parse_unknown_senders, mailbox_default_client_id, mailbox_active, mailbox_order, mailbox_created_at)
SELECT 'Support inbox', 'support@lakeshoremsp.example', 'Lakeshore Managed IT', 'standard_imap', 'imap.lakeshoremsp.example', 993, 'ssl', 'support@lakeshoremsp.example',
       'EXAMPLE-placeholder-not-a-real-secret', 0, NULL, 0, 1, NOW() - INTERVAL 60 DAY
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM mailboxes WHERE mailbox_email = 'support@lakeshoremsp.example');
