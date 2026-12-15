-- Demo data for the RMM device custom name (display name, DB 2.6.147). Lakeshore Managed IT. EXAMPLE DATA.
-- Two vendor-RMM devices get a friendly name next to the host name; the rest keep the host name. Needs 69-vendor-rmm-unifi-comet.php (the devices).
-- Idempotent: only a device that has no custom name yet is named.
UPDATE asset_rmm_links SET display_name = 'Reception desk PC' WHERE hostname = 'WS-GPM-11' AND display_name IS NULL;
UPDATE asset_rmm_links SET display_name = 'Granite Peak file server' WHERE hostname = 'SRV-GPM-FILE01' AND display_name IS NULL;
