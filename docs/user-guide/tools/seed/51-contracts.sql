-- Contracts for the user-guide demo (Billing > Contracts): one agreement per client, with SLA hours or an included-hours
-- allowance, an expired Break/Fix agreement, two that are due for renewal, one Pending agreement waiting for a signature,
-- and the three contract templates. A contract's value equals the monthly total of the recurring invoice that bills it (seed 52).
-- Dates are relative to today (the dates on the pictures were taken as "today" = 5 November).
-- Depends on 00-core.sql. Everything is invented. Safe to run again.

INSERT INTO contracts (contract_name, contract_status, contract_type, contract_details, contract_client_id, contract_client_name, contract_client_address,
                       contract_client_email, contract_client_phone, contract_contact_name, contract_agent_name,
                       contract_sla_low_response_time, contract_sla_low_resolution_time, contract_sla_medium_response_time, contract_sla_medium_resolution_time,
                       contract_sla_high_response_time, contract_sla_high_resolution_time,
                       contract_rate_standard, contract_rate_after_hours, contract_net_terms, contract_support_hours,
                       contract_support_hours_included_remote, contract_support_hours_included_onsite,
                       contract_start_date, contract_end_date, contract_renewal_frequency, contract_renewal_date, contract_value, contract_created_by, contract_created_at)
SELECT x.n, x.st, x.ty, x.det, c.client_id, c.client_name,
       (SELECT CONCAT(l.location_address, ', ', l.location_city, ' ', l.location_state, ' ', l.location_zip) FROM locations l WHERE l.location_client_id = c.client_id AND l.location_primary = 1 LIMIT 1),
       (SELECT ct.contact_email FROM contacts ct WHERE ct.contact_client_id = c.client_id AND ct.contact_primary = 1 LIMIT 1),
       (SELECT l.location_phone FROM locations l WHERE l.location_client_id = c.client_id AND l.location_primary = 1 LIMIT 1),
       (SELECT ct.contact_name FROM contacts ct WHERE ct.contact_client_id = c.client_id AND ct.contact_primary = 1 LIMIT 1),
       'Morgan Reyes',
       x.sl, x.sr, x.sm, x.smr, x.sh, x.shr,
       x.rate, x.rate_ah, CONCAT('Net ', c.client_net_terms), x.hours, x.inc_r, x.inc_o,
       DATE_ADD(CURDATE(), INTERVAL x.so DAY), DATE_ADD(CURDATE(), INTERVAL x.eo DAY), x.freq, DATE_ADD(CURDATE(), INTERVAL x.ro DAY), x.val,
       (SELECT user_id FROM users WHERE user_email = 'morgan.reyes@lakeshoremsp.example'), NOW() - INTERVAL (-x.so) DAY
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Fully Managed IT Agreement' AS n, 'Active' AS st, 'Fully Managed' AS ty, 'All-inclusive support for every workstation, server and network device at both offices, with monitoring, patching, backup checks and the help desk. Imaging systems are only restarted outside patient hours.' AS det,
         8 AS sl, 48 AS sr, 4 AS sm, 24 AS smr, 1 AS sh, 4 AS shr, NULL AS rate, NULL AS rate_ah, 'Mon-Fri 7am-6pm' AS hours, NULL AS inc_r, NULL AS inc_o, -426 AS so, 299 AS eo, 'Monthly' AS freq, 299 AS ro, 2520.00 AS val
  UNION ALL SELECT 'Birchwood Law Partners', 'Partially Managed IT Agreement', 'Active', 'Partially Managed', 'Managed workstations and Microsoft 365 for the firm. The document server vendor keeps its own support contract.', 8, 48, 4, 24, 1, 4, NULL, NULL, 'Mon-Fri 8am-5pm', NULL, NULL, -341, 24, 'Monthly', 24, 1464.60
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Managed Services and Plant Network Agreement', 'Active', 'Managed Services', 'Managed office and server estate plus the plant network. The plant controls technician owns the PLC network.', 8, 48, 4, 24, 1, 4, NULL, NULL, 'Mon-Fri 6am-10pm', NULL, NULL, -246, 199, 'Monthly', 199, 3890.00
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Compliance and Security SLA', 'Active', 'SLA', 'Managed IT with quarterly compliance reporting for the examiner. Every change inside the card network follows the change approval rules.', 4, 24, 2, 12, 1, 4, NULL, NULL, 'Mon-Sat 8am-6pm', NULL, NULL, -151, 329, 'Monthly', 329, 4200.00
  UNION ALL SELECT 'Cedar & Pine Architects', 'Break/Fix Support Agreement', 'Expired', 'Break/Fix', 'Prepaid retainer of four remote hours per month; everything else is billed at the standard hourly rate. Expired: the studio has not signed the renewal.', NULL, NULL, NULL, NULL, NULL, NULL, 120.00, 180.00, 'Mon-Fri 8am-5pm', NULL, NULL, -791, -41, 'Monthly', -41, 500.00
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'Support Plan with Included Hours', 'Active', 'Managed Services', 'Managed workstations and cloud backup with a monthly allowance of support hours.', NULL, NULL, NULL, NULL, NULL, NULL, 115.00, 172.50, 'Mon-Sat 8am-6pm', 4.00, 2.00, -91, 274, 'Monthly', 274, 695.00
  UNION ALL SELECT 'Ironwood Logistics', 'Managed Services Agreement', 'Active', 'Managed Services', 'Managed workstations, servers and the warehouse and dispatch networks.', 8, 48, 4, 24, 1, 4, NULL, NULL, 'Mon-Sat 5am-9pm', NULL, NULL, -691, 37, 'Monthly', 37, 2824.00
  UNION ALL SELECT 'Bluebird Early Learning', 'Nonprofit Support Plan', 'Active', 'Managed Services', 'Discounted plan for a non-profit: managed workstations and Microsoft 365 with a monthly allowance of support hours.', NULL, NULL, NULL, NULL, NULL, NULL, 95.00, 142.50, 'Mon-Fri 6:30am-6pm', 3.00, 1.00, -211, 159, 'Monthly', 159, 1155.20
  UNION ALL SELECT 'Kestrel Property Management', 'Property Management IT Agreement', 'Active', 'Partially Managed', 'Managed workstations and network monitoring for the leasing office. Building systems are managed by the property vendors.', 8, 48, 4, 24, 2, 8, NULL, NULL, 'Mon-Fri 8am-5pm', NULL, NULL, -61, 304, 'Monthly', 304, 640.00
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Annual Penetration Test Engagement', 'Pending', 'Project', 'External and internal penetration test with one retest, from the accepted quote. Waiting for the signed agreement.', NULL, NULL, NULL, NULL, NULL, NULL, 150.00, NULL, NULL, NULL, NULL, 14, 379, 'Other', 379, 7800.00
) x
JOIN clients c ON c.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM contracts k WHERE k.contract_client_id = c.client_id AND k.contract_name = x.n);

-- ---- Contract templates (Administration > Templates > Contract templates) ----------------------------------------------
INSERT INTO contract_templates (contract_template_name, contract_template_description, contract_template_type, contract_template_net_terms,
                                contract_template_support_hours, contract_template_renewal_frequency, contract_template_details, contract_template_created_at,
                                contract_template_rate_standard, contract_template_rate_after_hours,
                                contract_template_sla_low_response_time, contract_template_sla_medium_response_time, contract_template_sla_high_response_time,
                                contract_template_sla_low_resolution_time, contract_template_sla_medium_resolution_time, contract_template_sla_high_resolution_time)
SELECT x.n, x.d, x.t, x.nt, x.h, x.f, x.det, NOW() - INTERVAL 320 DAY, x.r1, x.r2, x.s1, x.s2, x.s3, x.s4, x.s5, x.s6
FROM (
  SELECT 'Break/Fix - Pay As You Go' AS n, 'No monthly fee. Time and materials with a one-hour minimum.' AS d, 'Break/Fix' AS t, 'Net 15' AS nt, 'Mon-Fri 8am-5pm' AS h, 'Manual' AS f, 'Work is billed at the standard hourly rate. Parts are billed at cost plus handling.' AS det, 150.00 AS r1, 225.00 AS r2, 0 AS s1, 0 AS s2, 0 AS s3, 0 AS s4, 0 AS s5, 0 AS s6
  UNION ALL SELECT 'Fully Managed - Standard', 'Our standard all-inclusive agreement for offices of 10 to 50 users.', 'Fully Managed', 'Net 30', 'Mon-Fri 7am-6pm', 'Annually', 'Monitoring, patching, endpoint protection, backup checks, help desk and on-site visits for every covered device.', 125.00, 187.50, 8, 4, 1, 48, 24, 4
  UNION ALL SELECT 'Partially Managed - Standard', 'Managed workstations and Microsoft 365 for clients that keep some vendors in-house.', 'Partially Managed', 'Net 30', 'Mon-Fri 8am-5pm', 'Annually', 'Covers the listed workstations and the Microsoft 365 tenant. Line-of-business servers stay with their vendor.', 135.00, 202.50, 12, 8, 2, 72, 48, 8
) x
WHERE NOT EXISTS (SELECT 1 FROM contract_templates t WHERE t.contract_template_name = x.n);
