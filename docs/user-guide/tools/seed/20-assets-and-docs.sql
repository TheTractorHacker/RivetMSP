-- Documentation, group 5 (guide pages 11 and 12): the assets, vendors, licenses, domains, certificates, networks, racks, printers,
-- network drives, services, documents and files that sit beside the endpoint devices seeds 65-69 add. Northshore Dental Group is the
-- star client (ten assets once seed 65 has run, three licenses, two certificates, three services, five files...).
-- Other seeds look these rows up by NAME: asset names in seed 21 (credentials), the vendor "Keystone ERP Software", the documents
-- "Office Wi-Fi and Printer Guide" and file "NSD-Network-Diagram-v3.pdf" (seed 72), the domain birchwoodlaw.example.
-- Files are database rows only: the capture needs the list, not the downloads.
-- Depends on 00-core.sql. Everything is invented (.example domains, 192.0.2.x / 10.x addresses, made-up serials). Safe to run again.

-- ---- Asset tag (tag_type 5) ---------------------------------------------------------------------------------------------------
INSERT INTO tags (tag_name, tag_type, tag_color, tag_icon)
SELECT 'HIPAA scope', 5, '#198754', 'shield-alt' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tags WHERE tag_name = 'HIPAA scope' AND tag_type = 5);

-- ---- Vendors of the clients (the MSP's own suppliers are in seed 55) -------------------------------------------------------------
INSERT INTO vendors (vendor_name, vendor_description, vendor_contact_name, vendor_phone_country_code, vendor_phone, vendor_email, vendor_website, vendor_hours, vendor_sla, vendor_account_number,
                     vendor_client_id, vendor_created_at)
SELECT x.vn, x.d, x.cn2, '1', x.ph, x.em, x.w, x.h, x.sla, x.acct, c.client_id, NOW() - INTERVAL x.age DAY
FROM (
  SELECT 'Northshore Dental Group' AS cl, 'Apex Dental Imaging Support' AS vn, 'Imaging software and X-ray sensor support' AS d, 'Dana Kimura' AS cn2, '8005550141' AS ph, 'support@apexdentalimaging.example' AS em, 'https://apexdentalimaging.example' AS w, 'Mon-Fri 7am-6pm Central' AS h, '4 business hours' AS sla, 'NSD-4471' AS acct, 700 AS age
  UNION ALL SELECT 'Northshore Dental Group', 'Meridian Business Internet', 'Fiber and static IP block for the Main Office', 'Carrier NOC', '8005550142', 'noc@meridian-bi.example', 'https://meridian-bi.example/support', '24x7', '4 hours', 'MBI-FIB-0412', 690
  UNION ALL SELECT 'Northshore Dental Group', 'DentalPlan Claims Services', 'Insurance claims portal for the front desk', 'Provider relations', '8005550143', 'providers@dentalplan.example', 'https://claims.dentalplan.example', 'Mon-Fri 8am-5pm', NULL, 'NSD-FD-90', 600
  UNION ALL SELECT 'Northshore Dental Group', 'Cascade Copier and Print', 'Leases and services the two office printers', 'Service desk', '8005550144', 'service@cascadecopier.example', 'https://cascadecopier.example', 'Mon-Fri 8am-5pm', 'Next business day', 'CCP-2208', 500
  UNION ALL SELECT 'Birchwood Law Partners', 'Practice Manager Cloud', 'Matter and billing system', 'Support desk', '8005550151', 'help@practicemanager.example', 'https://app.practicemanager.example', 'Mon-Fri 7am-7pm', NULL, 'BLP-2001', 650
  UNION ALL SELECT 'Birchwood Law Partners', 'Capitol Telecom', 'Office phone system', 'Account team', '8005550152', 'accounts@capitoltelecom.example', 'https://capitoltelecom.example', 'Mon-Fri 8am-5pm', NULL, 'CT-77310', 640
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Keystone ERP Software', 'ERP for production, inventory and orders', 'Support desk', '8005550161', 'support@keystone-erp.example', 'https://support.keystone-erp.example', 'Mon-Fri 6am-6pm Central', '2 hours for line-down cases', 'GPM-KE-0042', 700
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Plainfield Controls Integrator', 'PLC and HMI programming partner', 'Field service', '8005550162', 'service@plainfieldcontrols.example', 'https://plainfieldcontrols.example', 'On call', 'Same day', 'PCI-318', 600
  UNION ALL SELECT 'Lakeview Family Credit Union', 'SummitCore Banking Systems', 'Core banking platform', 'Client services', '8005550171', 'clients@summitcore.example', 'https://core.summitcore.example', '24x7', '1 hour for outages', 'LFCU-5500', 720
  UNION ALL SELECT 'Cedar & Pine Architects', 'Plotline Large Format', 'Plotter supplies and service', 'Service', '8005550181', 'service@plotline.example', 'https://plotline.example', 'Mon-Fri 8am-5pm', 'Next business day', 'CPA-120', 500
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'PawTrack Practice Software', 'Practice management and imaging', 'Support', '8005550191', 'support@pawtrack.example', 'https://pawtrack.example', 'Mon-Sat 7am-7pm', '4 business hours', 'MSV-8812', 640
  UNION ALL SELECT 'Ironwood Logistics', 'RoadScan Systems', 'Warehouse management and handheld scanners', 'Support', '8005550201', 'support@roadscan.example', 'https://roadscan.example', '24x7', '2 hours', 'IWL-3320', 580
) x
JOIN clients c ON c.client_name = x.cl
WHERE NOT EXISTS (SELECT 1 FROM vendors v WHERE v.vendor_client_id = c.client_id AND v.vendor_name = x.vn);

-- ---- Assets --------------------------------------------------------------------------------------------------------------------
-- Endpoint devices (DT-, LT-, WS-, SRV-, AP-, ...) are added by seeds 65 and 69; these are the documented core: servers, network
-- gear, printers, the shop-floor panel and a few named workstations.
CREATE TEMPORARY TABLE tmp_assets (
  cn VARCHAR(200), nm VARCHAR(200), ty VARCHAR(50), descr VARCHAR(250), make VARCHAR(100), model VARCHAR(200), serial VARCHAR(100), os VARCHAR(150), st VARCHAR(50),
  ip VARCHAR(50), mac VARCHAR(50), loc VARCHAR(200), phys VARCHAR(200), contact VARCHAR(200), vendor VARCHAR(200), purch INT, warr INT, inst INT, fav INT, tag INT, arch INT);
INSERT INTO tmp_assets VALUES
 ('Northshore Dental Group','NSD-SRV-01','Server','Imaging and practice-data server','Dell','PowerEdge T350','NSD350A1','Windows Server 2022 Standard','Deployed','10.40.2.10','a4:bb:6d:40:20:10','Main Office','Server closet',NULL,NULL,1100,380,1090,1,1,0),
 ('Northshore Dental Group','NSD-FW-01','Firewall/Router','FortiGate 60F edge firewall','Fortinet','FortiGate 60F','FGT60FTK21NSD01','FortiOS 7.2','Deployed','10.40.1.1','00:09:0f:40:01:01','Main Office','Server closet',NULL,NULL,700,330,690,0,0,0),
 ('Northshore Dental Group','NSD-SW-01','Switch','24-port PoE core switch','Ubiquiti','UniFi Switch 24 PoE','U24POE-NSD01','UniFi OS 7.1','Deployed','10.40.1.2','78:45:58:40:01:02','Main Office','Server closet',NULL,NULL,700,700,690,0,0,0),
 ('Northshore Dental Group','NSD-AP-01','Access Point','Wi-Fi for the Sun Prairie satellite office','Ubiquiti','UniFi U6 Pro','U6PRO-3320B','UniFi OS 7.1','Deployed','10.40.1.5','78:45:58:40:03:05','Sun Prairie Satellite','Ceiling, waiting room',NULL,NULL,500,500,490,0,0,0),
 ('Northshore Dental Group','NSD-FRONT-01','Desktop','Front desk PC: scheduling and billing','Dell','OptiPlex 7010 Small Form Factor','7K2RV93','Windows 11 Pro','Deployed','10.40.1.101','a4:bb:6d:40:01:65','Main Office','Front desk','Hannah Brooks',NULL,400,60,410,0,1,0),
 ('Northshore Dental Group','NSD-IMG-01','Desktop','Dental imaging workstation','HP','Z2 Tower G9','CZC34210WX','Windows 11 Pro','Deployed','10.40.20.101','3c:a8:2a:40:14:65','Main Office','Operatory 2','Luis Ferreira',NULL,380,80,390,0,1,0),
 ('Northshore Dental Group','NSD-DR-LT01','Laptop','Owner laptop','Lenovo','ThinkPad T14 Gen 4','PF4M7X21','Windows 11 Pro','Deployed','DHCP','e0:2e:0b:40:09:21','Main Office','Private office','Dr. Priya Raman',NULL,300,130,310,0,0,0),
 ('Northshore Dental Group','NSD-PRN-01','Printer','Front office multifunction printer','HP','Color LaserJet Pro MFP M479','CNB9K4R31Z','',  'Deployed','10.40.1.60','94:57:a5:40:06:01','Main Office','Front desk',NULL,'Cascade Copier and Print',1300,-71,1290,0,0,0),
 ('Birchwood Law Partners','BLP-SRV-01','Server','Document and matter server','Dell','PowerEdge T350','BLP350B7','Windows Server 2022 Standard','Deployed','10.41.1.10','a4:bb:6d:41:01:10','Downtown Office','Server closet',NULL,NULL,900,380,890,1,0,0),
 ('Birchwood Law Partners','BLP-FW-01','Firewall/Router','FortiGate 40F edge firewall','Fortinet','FortiGate 40F','FGT40FTK21BLP01','FortiOS 7.2','Deployed','10.41.1.1','00:09:0f:41:01:01','Downtown Office','Server closet',NULL,NULL,600,-30,590,0,0,0),
 ('Birchwood Law Partners','BLP-SW-01','Switch','24-port PoE switch','Ubiquiti','UniFi Switch 24 PoE','U24POE-BLP01','UniFi OS 7.1','Deployed','10.41.1.2','78:45:58:41:01:02','Downtown Office','Server closet',NULL,NULL,600,600,590,0,0,0),
 ('Birchwood Law Partners','BLP-DT-02','Desktop','Firm administrator desktop','Dell','OptiPlex 7010 Tower','2R6PD73','Windows 11 Pro','Deployed','10.41.1.101','a4:bb:6d:41:01:65','Downtown Office','Admin office','Theo Lindqvist',NULL,450,200,460,0,0,0),
 ('Birchwood Law Partners','BLP-DT-01','Desktop','Reception desktop (replaced)','Dell','OptiPlex 7000 Tower','8R2QD13','Windows 10 Pro','Retired','10.41.1.100','a4:bb:6d:41:01:64','Downtown Office','Reception',NULL,NULL,1500,-200,1490,0,0,1),
 ('Granite Peak Manufacturing','GPM-SRV-01','Server','Hyper-V host for the ERP and file servers','Dell','PowerEdge R450','GPM450C2','Windows Server 2022 Datacenter','Deployed','10.42.1.10','a4:bb:6d:42:01:10','Administration Building','Server room, rack A',NULL,NULL,800,400,790,1,0,0),
 ('Granite Peak Manufacturing','GPM-HMI-03','Other','Line 3 operator touch panel','Siemens','SIMATIC HMI TP1500','6AV2-GPM03','WinCC Runtime','Deployed','10.42.20.13','00:1b:1b:42:20:13','Plant 1','Line 3 operator station','Marcus Webb','Plainfield Controls Integrator',900,300,890,0,0,0),
 ('Granite Peak Manufacturing','GPM-DT-ADM1','Desktop','Accounting workstation','HP','EliteDesk 800 G9','CZC33401AA','Windows 11 Pro','Deployed','10.42.1.101','3c:a8:2a:42:01:65','Administration Building','Accounts payable','Denise Hargrove',NULL,300,200,310,0,0,0),
 ('Granite Peak Manufacturing','GPM-VM-ERP01','Virtual Machine','Keystone ERP application server (VM on GPM-SRV-01)','Microsoft','Hyper-V virtual machine','VM-GPM-ERP01','Windows Server 2022 Standard','Deployed','10.42.1.20','00:15:5d:42:01:20','Administration Building','VM on GPM-SRV-01',NULL,'Keystone ERP Software',700,NULL,690,0,0,0),
 ('Lakeview Family Credit Union','LFCU-SRV-01','Server','Branch server (card network scope)','Dell','PowerEdge T350','LFC350D3','Windows Server 2022 Standard','Deployed','10.0.1.10','a4:bb:6d:43:01:10','Main Branch','Server closet','Gordon Pike',NULL,1000,380,990,1,0,0),
 ('Lakeview Family Credit Union','LFCU-SW-01','Switch','Branch core switch','Ubiquiti','UniFi Switch 24 PoE','U24POE-LFC01','UniFi OS 7.1','Deployed','10.0.1.2','78:45:58:43:01:02','Main Branch','Server closet',NULL,NULL,800,800,790,0,0,0),
 ('Lakeview Family Credit Union','LFCU-DT-01','Desktop','Teller line workstation 1','HP','EliteDesk 800 G9','CZC33402BB','Windows 11 Pro','Deployed','10.0.1.101','3c:a8:2a:43:01:65','Main Branch','Teller line','Camille Dubois',NULL,350,150,360,0,0,0),
 ('Cedar & Pine Architects','CPA-PLOT-01','Printer','Large-format plotter','HP','DesignJet T850 36-in','CPA850E4','',  'Deployed','10.44.1.50','94:57:a5:44:01:50','Studio','Drafting corner','Wen Li','Plotline Large Format',600,100,590,0,0,0),
 ('Cedar & Pine Architects','CPA-DT-01','Desktop','CAD workstation in the drafting corner','Dell','Precision 3660 Tower','CPA3660F5','Windows 11 Pro','Deployed','10.44.1.101','a4:bb:6d:44:01:65','Studio','Drafting corner','Oliver Cedar',NULL,500,200,510,0,0,0),
 ('Cedar & Pine Architects','CPA-DT-02','Desktop','Drafting workstation 2','Dell','Precision 3660 Tower','CPA3660G6','Windows 11 Pro','Deployed','10.44.1.102','a4:bb:6d:44:01:66','Studio','Drafting corner','Rosa Martinelli',NULL,500,200,510,0,0,0),
 ('Maple Street Veterinary Clinic','MSVC-SRV-01','Server','Practice-management server','Dell','PowerEdge T350','MSV350G6','Windows Server 2022 Standard','Deployed','10.60.1.10','a4:bb:6d:60:01:10','Clinic','Back office',NULL,'PawTrack Practice Software',700,100,690,0,0,0),
 ('Maple Street Veterinary Clinic','MSVC-DT-01','Desktop','Reception desktop','HP','ProDesk 400 G9','CZC33403CC','Windows 11 Pro','Deployed','10.60.1.101','3c:a8:2a:60:01:65','Clinic','Reception','Beth Nakamura',NULL,400,100,410,0,0,0),
 ('Maple Street Veterinary Clinic','MSVC-XR-01','Other','Digital X-ray workstation','HP','Z2 Tower G9','CZC34211XR','Windows 11 Pro','Deployed','10.60.1.120','3c:a8:2a:60:01:78','Clinic','Treatment room',NULL,'PawTrack Practice Software',350,150,360,0,0,0),
 ('Ironwood Logistics','IWL-SCN-01','Other','Handheld scanner charging cradle bank (12 units)','Zebra','TC52 cradle rack','ZB-CRD-12','Android 11','Deployed','10.30.20.50','00:a0:f8:30:20:50','Distribution Center','Dock 2',NULL,'RoadScan Systems',500,200,510,0,0,0),
 ('Bluebird Early Learning','BEL-DT-01','Desktop','Director office PC','Dell','OptiPlex 3000 Tower','5BEL3000','Windows 11 Pro','Deployed','10.80.1.101','a4:bb:6d:80:01:65','Main Campus','Director office','Sunita Patel',NULL,350,150,360,0,0,0),
 ('Kestrel Property Management','KPM-DT-KIOSK','Desktop','Lobby check-in kiosk PC','Dell','OptiPlex 3000 Micro','4KPM3000','Windows 11 Pro','Deployed','10.50.1.150','a4:bb:6d:50:01:50','Management Office','Building lobby','Paul Gustafson',NULL,300,200,310,0,0,0),
 ('Kestrel Property Management','KPM-SW-01','Switch','Office switch','Ubiquiti','UniFi Switch Lite 16 PoE','U16LITE-KPM01','UniFi OS 7.1','Deployed','10.50.1.2','78:45:58:50:01:02','Management Office','Network closet',NULL,NULL,300,300,290,0,0,0);

INSERT INTO assets (asset_type, asset_name, asset_description, asset_make, asset_model, asset_serial, asset_os, asset_status, asset_purchase_date, asset_warranty_expire, asset_install_date,
                    asset_physical_location, asset_favorite, asset_created_at, asset_archived_at, asset_vendor_id, asset_location_id, asset_contact_id, asset_client_id)
SELECT a.ty, a.nm, a.descr, a.make, a.model, a.serial, a.os, a.st,
       DATE_SUB(CURDATE(), INTERVAL a.purch DAY), IF(a.warr IS NULL, NULL, DATE_ADD(CURDATE(), INTERVAL a.warr DAY)), DATE_SUB(CURDATE(), INTERVAL a.inst DAY),
       a.phys, a.fav, NOW() - INTERVAL a.inst DAY, IF(a.arch = 1, NOW() - INTERVAL 60 DAY, NULL),
       COALESCE((SELECT v.vendor_id FROM vendors v WHERE v.vendor_client_id = c.client_id AND v.vendor_name = a.vendor LIMIT 1), 0),
       COALESCE((SELECT l.location_id FROM locations l WHERE l.location_client_id = c.client_id AND l.location_name = a.loc LIMIT 1), 0),
       COALESCE((SELECT ct.contact_id FROM contacts ct WHERE ct.contact_client_id = c.client_id AND ct.contact_name = a.contact LIMIT 1), 0),
       c.client_id
FROM tmp_assets a
JOIN clients c ON c.client_name = a.cn
WHERE NOT EXISTS (SELECT 1 FROM assets x WHERE x.asset_client_id = c.client_id AND x.asset_name = a.nm);

-- Primary interface of each asset
INSERT INTO asset_interfaces (interface_name, interface_type, interface_mac, interface_ip, interface_primary, interface_asset_id)
SELECT 'Ethernet', IF(a.ty = 'Access Point', 'WiFi', 'Ethernet'), t.mac, t.ip, 1, x.asset_id
FROM tmp_assets t
JOIN clients c ON c.client_name = t.cn
JOIN assets x ON x.asset_client_id = c.client_id AND x.asset_name = t.nm
JOIN tmp_assets a ON a.cn = t.cn AND a.nm = t.nm
WHERE NOT EXISTS (SELECT 1 FROM asset_interfaces i WHERE i.interface_asset_id = x.asset_id AND i.interface_primary = 1);

-- Asset tag HIPAA scope
INSERT IGNORE INTO asset_tags (asset_tag_asset_id, asset_tag_tag_id)
SELECT x.asset_id, g.tag_id
FROM tmp_assets t
JOIN clients c ON c.client_name = t.cn
JOIN assets x ON x.asset_client_id = c.client_id AND x.asset_name = t.nm
JOIN tags g ON g.tag_name = 'HIPAA scope' AND g.tag_type = 5
WHERE t.tag = 1;
DROP TEMPORARY TABLE tmp_assets;

-- ---- Licenses (software) -------------------------------------------------------------------------------------------------------------
INSERT INTO software (software_name, software_description, software_version, software_type, software_license_type, software_seats, software_purchase, software_expire,
                      software_favorite, software_created_at, software_vendor_id, software_client_id)
SELECT x.sn, x.d, x.v, x.ty, x.lt, x.seats, DATE_SUB(CURDATE(), INTERVAL x.pa DAY), IF(x.ex IS NULL, NULL, DATE_ADD(CURDATE(), INTERVAL x.ex DAY)), 0, NOW() - INTERVAL x.pa DAY,
       COALESCE((SELECT v.vendor_id FROM vendors v WHERE v.vendor_client_id = c.client_id AND v.vendor_name = x.vn LIMIT 1), 0), c.client_id
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Dental Imaging Suite' AS sn, 'Imaging and X-ray capture software' AS d, '12.4' AS v, 'Desktop Application' AS ty, 'Subscription' AS lt, 4 AS seats, 345 AS pa, 20 AS ex, 'Apex Dental Imaging Support' AS vn
  UNION ALL SELECT 'Northshore Dental Group', 'Microsoft 365 Business Premium', 'Mail, Teams and device management', NULL, 'Productivity Suite', 'Subscription', 12, 700, 340, NULL
  UNION ALL SELECT 'Northshore Dental Group', 'Endpoint protection', 'Managed antivirus and EDR', '24.2', 'Security Software', 'Subscription', 12, 365, 200, NULL
  UNION ALL SELECT 'Birchwood Law Partners', 'Microsoft 365 Business Premium', 'Mail, Teams and device management', NULL, 'Productivity Suite', 'Subscription', 14, 700, 340, NULL
  UNION ALL SELECT 'Birchwood Law Partners', 'Practice Manager Cloud', 'Matter and billing system', '5.1', 'Software as a Service (SaaS)', 'Subscription', 14, 650, 120, 'Practice Manager Cloud'
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Keystone ERP', 'ERP for production and inventory', '9.3', 'Web Application', 'Perpetual', 22, 900, NULL, 'Keystone ERP Software'
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Windows Server 2022 Datacenter', 'Hyper-V host licence', '2022', 'Operating System', 'Perpetual', 2, 800, NULL, NULL
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Core banking platform', 'SummitCore core banking', '14.2', 'Web Application', 'Subscription', 18, 720, 150, 'SummitCore Banking Systems'
  UNION ALL SELECT 'Cedar & Pine Architects', 'CAD design suite', 'Drafting and rendering', '2026', 'Desktop Application', 'Subscription', 6, 300, 65, NULL
  UNION ALL SELECT 'Maple Street Veterinary Clinic', 'PawTrack practice software', 'Practice management and imaging', '8.0', 'Desktop Application', 'Subscription', 6, 640, 200, 'PawTrack Practice Software'
) x
JOIN clients c ON c.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM software s WHERE s.software_client_id = c.client_id AND s.software_name = x.sn);

-- ---- Domains and certificates -----------------------------------------------------------------------------------------------------------
INSERT INTO domains (domain_name, domain_description, domain_expire, domain_ip, domain_name_servers, domain_mail_servers, domain_txt, domain_notes, domain_created_at, domain_client_id)
SELECT x.dn, x.d, DATE_ADD(CURDATE(), INTERVAL x.ex DAY), x.ip, 'ns1.hostline.example, ns2.hostline.example', CONCAT('0 ', x.dn, '.mail.protection.outlook.example'),
       CONCAT('v=spf1 include:spf.protection.outlook.example -all'), x.notes, NOW() - INTERVAL 600 DAY, c.client_id
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'northshoredental.example' AS dn, 'Practice website and e-mail' AS d, 200 AS ex, '192.0.2.18' AS ip, 'Registered by the practice; DNS at Hostline.' AS notes
  UNION ALL SELECT 'Birchwood Law Partners', 'birchwoodlaw.example', 'Firm website and e-mail', 95, '192.0.2.27', 'Renewal handled by Theo Lindqvist.'
  UNION ALL SELECT 'Granite Peak Manufacturing', 'granitepeakmfg.example', 'Company website and e-mail', 310, '192.0.2.35', NULL
  UNION ALL SELECT 'Lakeview Family Credit Union', 'lakeviewfcu.example', 'Member site and e-mail', 140, '192.0.2.44', 'Registrar lock is on.'
  UNION ALL SELECT 'Cedar & Pine Architects', 'cedarpinearch.example', 'Studio website', 60, '192.0.2.52', NULL
  UNION ALL SELECT 'Ironwood Logistics', 'ironwoodlogistics.example', 'Dispatch portal and e-mail', 230, '192.0.2.61', NULL
) x
JOIN clients c ON c.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM domains d WHERE d.domain_client_id = c.client_id AND d.domain_name = x.dn);

INSERT INTO certificates (certificate_name, certificate_description, certificate_domain, certificate_issued_by, certificate_expire, certificate_created_at, certificate_domain_id, certificate_client_id)
SELECT x.n, x.d, x.dom, x.iss, DATE_ADD(CURDATE(), INTERVAL x.ex DAY), NOW() - INTERVAL 300 DAY,
       COALESCE((SELECT d.domain_id FROM domains d WHERE d.domain_client_id = c.client_id AND d.domain_name = x.dom LIMIT 1), 0), c.client_id
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Patient intake form' AS n, 'TLS certificate for the online intake form' AS d, 'intake.northshoredental.example' AS dom, 'Lets Encrypt Example CA' AS iss, 5 AS ex
  UNION ALL SELECT 'Northshore Dental Group', 'Practice website', 'TLS certificate for the practice website', 'northshoredental.example', 'Lets Encrypt Example CA', 160
  UNION ALL SELECT 'Birchwood Law Partners', 'Client portal host', 'Secure client portal', 'portal.birchwoodlaw.example', 'Example Trust Services', 75
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Supplier EDI gateway', 'Inbound EDI gateway', 'edi.granitepeakmfg.example', 'Example Trust Services', 110
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Member site', 'Online banking front end', 'www.lakeviewfcu.example', 'Example Trust Services', 40
) x
JOIN clients c ON c.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM certificates k WHERE k.certificate_client_id = c.client_id AND k.certificate_name = x.n);

-- ---- Networks ------------------------------------------------------------------------------------------------------------------------------
INSERT INTO networks (network_name, network_description, network_vlan, network, network_subnet, network_gateway, network_primary_dns, network_secondary_dns, network_dhcp_range,
                      network_created_at, network_location_id, network_client_id)
SELECT x.n, x.d, x.vlan, x.net, x.mask, x.gw, x.dns1, x.dns2, x.dhcp, NOW() - INTERVAL 600 DAY,
       COALESCE((SELECT l.location_id FROM locations l WHERE l.location_client_id = c.client_id AND l.location_name = x.loc LIMIT 1), 0), c.client_id
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Main Office LAN' AS n, 'Staff PCs, printers and phones' AS d, 10 AS vlan, '10.40.1.0/24' AS net, '255.255.255.0' AS mask, '10.40.1.1' AS gw, '10.40.2.10' AS dns1, '1.1.1.1' AS dns2, '10.40.1.100-10.40.1.200' AS dhcp, 'Main Office' AS loc
  UNION ALL SELECT 'Northshore Dental Group', 'Imaging VLAN', 'Operatory imaging PCs and the imaging server; internet only from the server', 20, '10.40.20.0/24', '255.255.255.0', '10.40.20.1', '10.40.2.10', NULL, '10.40.20.100-10.40.20.150', 'Main Office'
  UNION ALL SELECT 'Birchwood Law Partners', 'Downtown LAN', 'Everything in the Capitol Square office', 10, '10.41.1.0/24', '255.255.255.0', '10.41.1.1', '10.41.1.10', '1.1.1.1', '10.41.1.100-10.41.1.200', 'Downtown Office'
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Administration LAN', 'Office staff and the server room', 10, '10.42.1.0/24', '255.255.255.0', '10.42.1.1', '10.42.1.10', '1.1.1.1', '10.42.1.100-10.42.1.200', 'Administration Building'
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Plant Floor', 'CNC cells, HMIs and the OT cabinet; no internet access', 20, '10.42.20.0/24', '255.255.255.0', '10.42.20.1', NULL, NULL, NULL, 'Plant 1'
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Branch LAN', 'Teller line, back office and the card network segment', 10, '10.0.1.0/24', '255.255.255.0', '10.0.1.1', '10.0.1.10', '1.1.1.1', '10.0.1.100-10.0.1.200', 'Main Branch'
) x
JOIN clients c ON c.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM networks n WHERE n.network_client_id = c.client_id AND n.network_name = x.n);

-- ---- Rack (Granite Peak server room) -------------------------------------------------------------------------------------------------------
INSERT INTO racks (rack_name, rack_description, rack_model, rack_depth, rack_type, rack_units, rack_physical_location, rack_created_at, rack_location_id, rack_client_id)
SELECT 'Server room rack A', 'Main rack: firewall, switch, Hyper-V host and the UPS', 'StarTech 42U', '1000 mm', '4-Post Enclosed Cabinet', 42, 'Administration Building, server room', NOW() - INTERVAL 600 DAY,
       (SELECT l.location_id FROM locations l WHERE l.location_client_id = c.client_id AND l.location_name = 'Administration Building' LIMIT 1), c.client_id
FROM clients c WHERE c.client_name = 'Granite Peak Manufacturing'
  AND NOT EXISTS (SELECT 1 FROM racks r WHERE r.rack_client_id = c.client_id AND r.rack_name = 'Server room rack A');

INSERT INTO rack_units (unit_start_number, unit_end_number, unit_device, unit_asset_id, unit_rack_id)
SELECT x.s, x.e, x.dev, (SELECT a.asset_id FROM assets a WHERE a.asset_client_id = c.client_id AND a.asset_name = x.an LIMIT 1), r.rack_id
FROM (
  SELECT 1 AS s, 2 AS e, 'Patch panel 48-port' AS dev, NULL AS an
  UNION ALL SELECT 3, 3, 'Core switch', 'SW-GPM-02'
  UNION ALL SELECT 5, 5, 'Edge firewall', 'FW-GPM-01'
  UNION ALL SELECT 7, 8, 'Hyper-V host', 'GPM-SRV-01'
  UNION ALL SELECT 40, 42, 'UPS 3000VA', NULL
) x
JOIN clients c ON c.client_name = 'Granite Peak Manufacturing'
JOIN racks r ON r.rack_client_id = c.client_id AND r.rack_name = 'Server room rack A'
WHERE NOT EXISTS (SELECT 1 FROM rack_units u WHERE u.unit_rack_id = r.rack_id AND u.unit_start_number = x.s);

-- ---- Printers and network drives (Northshore Dental Group) ---------------------------------------------------------------------------------------
INSERT INTO printers (printer_client_id, printer_location_id, printer_name, printer_ip_address, printer_physical_location, printer_model, printer_serial_number, printer_mac_address,
                      printer_notes, printer_created_at, printer_created_by, printer_updated_by)
SELECT c.client_id, COALESCE((SELECT l.location_id FROM locations l WHERE l.location_client_id = c.client_id AND l.location_name = 'Main Office' LIMIT 1), 0),
       x.n, x.ip, x.phys, x.model, x.serial, x.mac, x.notes, NOW() - INTERVAL 500 DAY,
       (SELECT user_id FROM users WHERE user_email = 'devon.park@lakeshoremsp.example'), (SELECT user_id FROM users WHERE user_email = 'devon.park@lakeshoremsp.example')
FROM (
  SELECT 'Front Office MFP' AS n, '10.40.1.60' AS ip, 'Front desk' AS phys, 'HP Color LaserJet Pro MFP M479' AS model, 'CNB9K4R31Z' AS serial, '94:57:a5:40:06:01' AS mac, 'Scan to e-mail uses the shared mailbox. Toner from Cascade Copier and Print.' AS notes
  UNION ALL SELECT 'Clinical Label Printer', '10.40.1.61', 'Sterilisation room', 'Brother QL-1110NWB', 'U63877D4F123456', '00:80:77:40:06:02', 'Prints sterilisation pouch labels. Driver is the vendor package, not the Windows one.'
) x
JOIN clients c ON c.client_name = 'Northshore Dental Group'
WHERE NOT EXISTS (SELECT 1 FROM printers p WHERE p.printer_client_id = c.client_id AND p.printer_name = x.n);

INSERT INTO network_drives (network_drive_client_id, network_drive_name, network_drive_letter, network_drive_path, network_drive_purpose, network_drive_notes, network_drive_created_at,
                            network_drive_created_by, network_drive_updated_by)
SELECT c.client_id, x.n, x.l, x.p, x.purpose, x.notes, NOW() - INTERVAL 500 DAY,
       (SELECT user_id FROM users WHERE user_email = 'devon.park@lakeshoremsp.example'), (SELECT user_id FROM users WHERE user_email = 'devon.park@lakeshoremsp.example')
FROM (
  SELECT 'Practice Shared' AS n, 'S:' AS l, '\\\\NSD-SRV-01\\Practice' AS p, 'Forms, policies and scanned paperwork' AS purpose, 'Front office and clinical staff have modify rights.' AS notes
  UNION ALL SELECT 'Imaging Archive', 'I:', '\\\\NSD-SRV-01\\Imaging', 'X-ray and imaging studies', 'Imaging PCs only. Never moved or compressed during business hours.'
) x
JOIN clients c ON c.client_name = 'Northshore Dental Group'
WHERE NOT EXISTS (SELECT 1 FROM network_drives d WHERE d.network_drive_client_id = c.client_id AND d.network_drive_name = x.n);

-- ---- Services (what the client's business runs on) ---------------------------------------------------------------------------------------------
INSERT INTO services (service_name, service_description, service_category, service_importance, service_backup, service_notes, service_review_due, service_created_at, service_client_id)
SELECT x.n, x.d, x.cat, x.imp, x.bk, x.notes, DATE_ADD(CURDATE(), INTERVAL x.rv DAY), NOW() - INTERVAL 500 DAY, c.client_id
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Imaging and X-ray' AS n, 'Capture and store dental X-rays' AS d, 'Clinical' AS cat, 'High' AS imp, 'Nightly image to the cloud backup' AS bk, 'Runs on NSD-SRV-01. Vendor: Apex Dental Imaging Support.' AS notes, 60 AS rv
  UNION ALL SELECT 'Northshore Dental Group', 'Practice management', 'Scheduling, charting and billing', 'Clinical', 'High', 'Nightly database dump', 'Front desk PCs connect to NSD-SRV-01.', 90
  UNION ALL SELECT 'Northshore Dental Group', 'E-mail and Microsoft 365', 'Mail, Teams and OneDrive', 'Business', 'Medium', 'Microsoft 365 backup', 'Break-glass admin is in the credential vault.', 120
  UNION ALL SELECT 'Granite Peak Manufacturing', 'ERP', 'Orders, inventory and production scheduling', 'Operations', 'High', 'Nightly VM backup', 'Keystone ERP on GPM-VM-ERP01.', 45
) x
JOIN clients c ON c.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM services s WHERE s.service_client_id = c.client_id AND s.service_name = x.n);

-- ---- Documents (documentation records) -----------------------------------------------------------------------------------------------------------
INSERT INTO documents (document_name, document_description, document_content, document_content_raw, document_client_visible, document_favorite, document_created_at,
                       document_review_at, document_folder_id, document_created_by, document_updated_by, document_client_id)
SELECT x.n, x.d, x.html, x.raw, x.vis, x.fav, NOW() - INTERVAL x.age DAY, DATE_ADD(CURDATE(), INTERVAL x.rv DAY), 0,
       (SELECT user_id FROM users WHERE user_email = x.by_email), (SELECT user_id FROM users WHERE user_email = x.by_email), c.client_id
FROM (
  SELECT 'Northshore Dental Group' AS cn, 'Office Wi-Fi and Printer Guide' AS n, 'Instructions for staff and visitors' AS d,
         '<h2>Wi-Fi</h2><p>Staff join <strong>NSD-Staff</strong> with their Microsoft 365 sign-in. Visitors join <strong>NSD-Guest</strong>; the password is on the front desk card and changes every quarter.</p><h2>Printers</h2><p>The Front Office MFP (10.40.1.60) prints and scans to e-mail. Clinical labels print on the Brother label printer in the sterilisation room. If a printer shows offline, restart the print spooler on your PC and call the service desk.</p>' AS html,
         'Wi-Fi Staff join NSD-Staff with their Microsoft 365 sign-in. Visitors join NSD-Guest; the password is on the front desk card and changes every quarter. Printers The Front Office MFP (10.40.1.60) prints and scans to e-mail. Clinical labels print on the Brother label printer in the sterilisation room.' AS raw,
         1 AS vis, 1 AS fav, 200 AS age, 90 AS rv, 'sam.ortiz@lakeshoremsp.example' AS by_email
  UNION ALL SELECT 'Northshore Dental Group', 'NSD-SRV-01 Backup and Restore Runbook', 'How the imaging server is backed up and restored',
         '<h2>Backup</h2><p>A nightly image of NSD-SRV-01 goes to the cloud backup at 22:00; the practice database is dumped at 21:30 first. A failed job raises a ticket automatically.</p><h2>Restore</h2><ol><li>Tell Dr. Raman before starting; the imaging PCs stop working during a restore.</li><li>Restore the last good image to the spare drive in the server closet.</li><li>Check the Dental Imaging Suite opens a recent study.</li><li>Record the restore time on the ticket.</li></ol>',
         'Backup A nightly image of NSD-SRV-01 goes to the cloud backup at 22:00; the practice database is dumped at 21:30 first. Restore Tell Dr. Raman before starting; the imaging PCs stop working during a restore.',
         0, 1, 150, 30, 'devon.park@lakeshoremsp.example'
  UNION ALL SELECT 'Northshore Dental Group', 'New Employee Technology Checklist', 'What a new hire at the practice receives',
         '<p>Account and mailbox, MFA on the first day, the front desk or clinical workstation profile, and a short tour of the printers and the label printer.</p>',
         'Account and mailbox, MFA on the first day, the front desk or clinical workstation profile, and a short tour of the printers and the label printer.',
         0, 0, 110, 160, 'sam.ortiz@lakeshoremsp.example'
  UNION ALL SELECT 'Birchwood Law Partners', 'Matter Server Overview', 'BLP-SRV-01 shares, backups and who may restore',
         '<p>Matter files live on BLP-SRV-01 under D:\\Matters. Nightly backup at 23:00, thirty-day retention. Restores need approval from Theo Lindqvist.</p>',
         'Matter files live on BLP-SRV-01 under D:\\Matters. Nightly backup at 23:00, thirty-day retention. Restores need approval from Theo Lindqvist.',
         0, 0, 140, 75, 'sam.ortiz@lakeshoremsp.example'
  UNION ALL SELECT 'Granite Peak Manufacturing', 'Line 3 Restart Procedure', 'What to do before touching the Line 3 HMI',
         '<ol><li>Ask Robert Kowalski for a window; Line 3 is only touched Sunday evening.</li><li>Save the recipe on the HMI.</li><li>Restart, then run the first part and confirm with the operator.</li></ol>',
         'Ask Robert Kowalski for a window; Line 3 is only touched Sunday evening. Save the recipe on the HMI. Restart, then run the first part.',
         0, 0, 100, 45, 'devon.park@lakeshoremsp.example'
  UNION ALL SELECT 'Lakeview Family Credit Union', 'Change Approval Checklist', 'Steps before any change in the card network',
         '<p>Open a change ticket, get approval from the compliance manager and a Lakeshore lead, schedule outside branch hours, record the rollback plan.</p>',
         'Open a change ticket, get approval from the compliance manager and a Lakeshore lead, schedule outside branch hours, record the rollback plan.',
         0, 1, 120, 60, 'morgan.reyes@lakeshoremsp.example'
) x
JOIN clients c ON c.client_name = x.cn
WHERE NOT EXISTS (SELECT 1 FROM documents d WHERE d.document_client_id = c.client_id AND d.document_name = x.n);

-- ---- Files (list rows only; the capture shows the table, nothing downloads) -------------------------------------------------------------------------
INSERT INTO files (file_reference_name, file_name, file_description, file_ext, file_size, file_mime_type, file_favorite, file_created_at, file_created_by, file_folder_id, file_client_id)
SELECT CONCAT(MD5(CONCAT(c.client_id, x.n)), '.', x.ext), x.n, x.d, x.ext, x.sz, x.mime, x.fav, NOW() - INTERVAL x.age DAY,
       (SELECT user_id FROM users WHERE user_email = 'devon.park@lakeshoremsp.example'), 0, c.client_id
FROM (
  SELECT 'NSD-Network-Diagram-v3.pdf' AS n, 'Network diagram, version 3' AS d, 'pdf' AS ext, 248133 AS sz, 'application/pdf' AS mime, 1 AS fav, 90 AS age
  UNION ALL SELECT 'NSD-Cabling-Photos.zip', 'Photos of the server closet and patch panel', 'zip', 5412870, 'application/zip', 0, 120
  UNION ALL SELECT 'Imaging-Vendor-Support-Contract.pdf', 'Apex Dental Imaging Support agreement', 'pdf', 183422, 'application/pdf', 0, 300
  UNION ALL SELECT 'HIPAA-Risk-Assessment-2026.xlsx', 'Annual risk analysis workbook', 'xlsx', 96211, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 0, 210
  UNION ALL SELECT 'Front-Desk-Printer-Setup.png', 'Screenshot of the printer driver settings', 'png', 51320, 'image/png', 0, 45
) x
JOIN clients c ON c.client_name = 'Northshore Dental Group'
WHERE NOT EXISTS (SELECT 1 FROM files f WHERE f.file_client_id = c.client_id AND f.file_name = x.n);
