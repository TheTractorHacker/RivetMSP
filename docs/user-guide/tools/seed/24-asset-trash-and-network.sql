-- Documentation, group 5 (guide page 11), added for 26.10.53: the asset Trash, the asset Network card, a location WAN IP and
-- the interface subnet / gateway / DNS fields. Depends on 20-assets-and-docs.sql (and 65 for the agent devices). Safe to run again.

-- ---- A location's WAN IP, and the public address one asset reports (the Network card compares the two) -----------------------------
UPDATE locations l JOIN clients c ON c.client_id = l.location_client_id
   SET l.location_wan_ip = '192.0.2.18'
 WHERE c.client_name = 'Northshore Dental Group' AND l.location_name = 'Main Office' AND (l.location_wan_ip IS NULL OR l.location_wan_ip = '');
UPDATE assets SET asset_public_ip = '192.0.2.18' WHERE asset_name = 'NSD-SRV-01' AND (asset_public_ip IS NULL OR asset_public_ip = '');

-- ---- Interface subnet mask, default gateway and DNS servers --------------------------------------------------------------------
UPDATE asset_interfaces i JOIN assets a ON a.asset_id = i.interface_asset_id
   SET i.interface_subnet = '255.255.255.0', i.interface_gateway = '10.40.2.1', i.interface_dns = '10.40.2.10, 1.1.1.1'
 WHERE a.asset_name = 'NSD-SRV-01' AND i.interface_ip = '10.40.2.10' AND i.interface_subnet IS NULL;

-- ---- Assets in the Trash (deleted 3, 12 and 29 days ago; the last one has a reason the daily job could not finish) ------------------
INSERT INTO assets (asset_type, asset_name, asset_description, asset_make, asset_model, asset_serial, asset_status, asset_client_id,
                    asset_archived_at, asset_trashed_at, asset_lc_wait, asset_lc_wait_at)
SELECT x.ty, x.nm, x.descr, x.mk, x.md, x.sn, 'Retired', c.client_id, NOW() - INTERVAL x.d DAY, NOW() - INTERVAL x.d DAY, x.wt, IF(x.wt IS NULL, NULL, NOW() - INTERVAL 1 DAY)
FROM (
  SELECT 'Northshore Dental Group' AS cl, 'NSD-OLD-PRN-02' AS nm, 'Printer' AS ty, 'Second-floor printer, replaced' AS descr, 'HP' AS mk, 'LaserJet Pro M404' AS md, 'CNB7K2R004' AS sn, 3 AS d, NULL AS wt
  UNION ALL SELECT 'Birchwood Law Partners', 'BLP-OLD-LT-03', 'Laptop', 'Associate laptop, returned at the end of a lease', 'Lenovo', 'ThinkPad T14 Gen 2', 'PF3K9X03', 12, NULL
  UNION ALL SELECT 'Granite Peak Manufacturing', 'GPM-OLD-SRV-02', 'Server', 'Old file server, replaced by SRV-GPM-FILE01', 'Dell', 'PowerEdge T340', 'GPM340F2', 29, 'RivetCore refused: remote management is turned off'
) x
JOIN clients c ON c.client_name = x.cl
WHERE NOT EXISTS (SELECT 1 FROM assets a WHERE a.asset_name = x.nm AND a.asset_client_id = c.client_id);

INSERT INTO asset_history (asset_history_status, asset_history_description, asset_history_asset_id, asset_history_created_at)
SELECT 'Trashed', CONCAT('Morgan Reyes moved ', a.asset_name, ' to the Trash'), a.asset_id, a.asset_trashed_at
FROM assets a
WHERE a.asset_name IN ('NSD-OLD-PRN-02', 'BLP-OLD-LT-03', 'GPM-OLD-SRV-02') AND a.asset_trashed_at IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM asset_history h WHERE h.asset_history_asset_id = a.asset_id AND h.asset_history_status = 'Trashed');
