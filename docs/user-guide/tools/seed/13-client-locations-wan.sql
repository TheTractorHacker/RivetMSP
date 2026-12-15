-- Clients, group 2 (guide page 03), added for 26.10.53: WAN IP on locations and the "Seen" flag on the Locations list.
-- Depends on 00-core.sql (locations) and 20-assets-and-docs.sql (assets). Safe to run again (it only fills empty values).
--   Granite Peak > Plant 1: two lines entered (primary and backup); one device reports a third address -> amber "Seen" flag.
--   Granite Peak > Administration Building: nothing entered; a device reports an address -> blue "Seen" flag with a Use button.
UPDATE locations l JOIN clients c ON c.client_id = l.location_client_id
   SET l.location_wan_ip = '198.51.100.40, 198.51.100.41'
 WHERE c.client_name = 'Granite Peak Manufacturing' AND l.location_name = 'Plant 1' AND (l.location_wan_ip IS NULL OR l.location_wan_ip = '');
UPDATE assets SET asset_public_ip = '198.51.100.99'
 WHERE asset_name = 'GPM-HMI-03' AND (asset_public_ip IS NULL OR asset_public_ip = '');
UPDATE assets SET asset_public_ip = '203.0.113.55'
 WHERE asset_name = 'GPM-SRV-01' AND (asset_public_ip IS NULL OR asset_public_ip = '');
