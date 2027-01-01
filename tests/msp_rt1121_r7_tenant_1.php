<?php
// Round 7, TENANT lane. Real handlers in a scratch DB. Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r7_tenant_1.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''"); $m->query('SET FOREIGN_KEY_CHECKS=0');
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$cnt = fn (string $t, string $w = '1=1') => (int) $one("SELECT COUNT(*) FROM $t WHERE $w");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1),(2,'Tech',0)");
$m->query("INSERT INTO modules (module_id,module_name) VALUES (1,'module_client'),(2,'module_support')");
$m->query("INSERT INTO user_role_permissions (user_role_id,module_id,user_role_permission_level) VALUES (2,1,2),(2,2,2)");
// 1 admin; 2 tech restricted to client 1; 3 tech restricted to client 2
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1),(2,'TechOne','t1@x.test','x',2,1,1),(3,'TechTwo','t2@x.test','x',2,1,1)");
$m->query("INSERT INTO user_client_permissions (user_id,client_id) VALUES (2,1),(3,2)");
$m->query("INSERT INTO clients (client_id,client_name) VALUES (1,'ZZAlpha'),(2,'ZZBravo')");
$m->query("INSERT INTO ticket_statuses (ticket_status_id,ticket_status_name) VALUES (1,'New'),(2,'Open')");
$m->query("INSERT INTO assets (asset_id,asset_name,asset_client_id,asset_location_id,asset_contact_id) VALUES (1,'AssetA',1,5,6),(2,'AssetBSECRET',2,5,6),(3,'AssetA3',1,0,0)");
$m->query("INSERT INTO tickets (ticket_id,ticket_prefix,ticket_number,ticket_subject,ticket_status,ticket_client_id,ticket_contact_id,ticket_asset_id) VALUES (500,'T',500,'S500',1,1,0,0),(502,'T',502,'S502',1,2,0,0)");
$m->query("INSERT INTO ticket_assets (ticket_id,asset_id) VALUES (500,2),(500,1)");
$hist = fn () => $cnt('ticket_history'); $logs = fn () => $cnt('logs');

// ---- 1. delete_ticket_additional_asset
$h0 = $hist(); $l0 = $logs();
[$out, $alert] = runPostHandler('ticket.php', 2, [], ['delete_ticket_additional_asset' => 3, 'ticket_id' => 500]);
$ok('additional asset: never-linked own asset => No such link, no history/log', str_contains($alert, 'No such link') && $hist() === $h0 && $logs() === $l0);
[$out, $alert] = runPostHandler('ticket.php', 2, [], ['delete_ticket_additional_asset' => 99999, 'ticket_id' => 502]);
$ok('additional asset: bogus asset on another tenant\'s ticket => denied, no history row on that ticket', $cnt('ticket_history', 'ticket_history_ticket_id=502') === 0 && !str_contains($out . $alert, 'SECRET'));
[$out, $alert] = runPostHandler('ticket.php', 2, [], ['delete_ticket_additional_asset' => 2, 'ticket_id' => 500]);
$ok('additional asset: legacy foreign link is removed but the foreign name is never shown', $cnt('ticket_assets', 'ticket_id=500 AND asset_id=2') === 0 && !str_contains($out . $alert, 'SECRET') && !str_contains((string) $one("SELECT GROUP_CONCAT(ticket_history_description) FROM ticket_history"), 'SECRET') && !str_contains((string) $one("SELECT GROUP_CONCAT(log_description) FROM logs"), 'SECRET'));
[$out, $alert] = runPostHandler('ticket.php', 2, [], ['delete_ticket_additional_asset' => 1, 'ticket_id' => 500]);
$ok('additional asset: a real own link is removed and named', $cnt('ticket_assets', 'ticket_id=500 AND asset_id=1') === 0 && str_contains($alert, 'AssetA'));
[$out, $alert] = runPostHandler('ticket.php', 1, [], ['delete_ticket_additional_asset' => 1, 'ticket_id' => 424242]);
$ok('additional asset: unknown ticket refused', str_contains($alert, 'not found'));

// ---- 2. watcher / tech no-ops
$h0 = $hist(); $l0 = $logs();
[$out, $alert] = runPostHandler('ticket.php', 2, [], ['delete_ticket_watcher' => 777]);
$ok('delete_ticket_watcher with an unknown id: nothing written', str_contains($alert, 'No such link') && $hist() === $h0 && $logs() === $l0);
[$out, $alert] = runPostHandler('ticket.php', 2, [], ['delete_ticket_tech' => 12345, 'ticket_id' => 500]);
$ok('delete_ticket_tech with an unknown id: no log row', str_contains($alert, 'No such link') && $logs() === $l0);

// ---- 3. assign_ticket: unassigning a New ticket keeps it New, no undefined variable
$m->query("UPDATE tickets SET ticket_assigned_to = 2 WHERE ticket_id = 500");
[$out, $alert] = runPostHandler('ticket.php', 1, ['assign_ticket' => 1, 'ticket_id' => 500, 'assigned_to' => 0, 'ticket_status' => 1]);
$ok('assign_ticket unassign keeps New and has no undefined variable', intval($one('SELECT ticket_status FROM tickets WHERE ticket_id=500')) === 1 && intval($one('SELECT ticket_assigned_to FROM tickets WHERE ticket_id=500')) === 0 && !str_contains($out, 'Undefined variable'));
[$out, $alert] = runPostHandler('ticket.php', 1, ['assign_ticket' => 1, 'ticket_id' => 500, 'assigned_to' => 2, 'ticket_status' => 1]);
$ok('assign_ticket to a tech moves New to Open', intval($one('SELECT ticket_status FROM tickets WHERE ticket_id=500')) === 2);

// ---- 4. edit_ticket_asset: unchanged legacy foreign link saves, a new foreign one is refused
$m->query("DELETE FROM ticket_assets"); $m->query("INSERT INTO ticket_assets (ticket_id,asset_id) VALUES (500,2)");
[$out, $alert] = runPostHandler('ticket.php', 2, ['edit_ticket_asset' => 1, 'ticket_id' => 500, 'asset' => 3, 'additional_assets' => [2]]);
$ok('edit_ticket_asset keeping a stored legacy additional asset still saves', intval($one('SELECT ticket_asset_id FROM tickets WHERE ticket_id=500')) === 3);
[$out, $alert] = runPostHandler('ticket.php', 2, ['edit_ticket_asset' => 1, 'ticket_id' => 502, 'asset' => 0, 'additional_assets' => [1]]);
$ok('edit_ticket_asset on another tenant\'s ticket is denied', intval($one('SELECT COUNT(*) FROM ticket_assets WHERE ticket_id=502')) === 0);

// ---- 5. bulk clear of location/contact: a restricted tech cannot clear another client's assets
[$out, $alert] = runPostHandler('asset.php', 2, ['bulk_assign_asset_location' => 1, 'bulk_location_id' => 0, 'clear_value' => 1, 'asset_ids' => [2]]);
$ok('bulk clear location: restricted tech cannot touch a client-2 asset', intval($one('SELECT asset_location_id FROM assets WHERE asset_id=2')) === 5);
[$out, $alert] = runPostHandler('asset.php', 2, ['bulk_assign_asset_contact' => 1, 'bulk_contact_id' => 0, 'clear_value' => 1, 'asset_ids' => [2]]);
$ok('bulk clear contact: restricted tech cannot touch a client-2 asset', intval($one('SELECT asset_contact_id FROM assets WHERE asset_id=2')) === 6);
[$out, $alert] = runPostHandler('asset.php', 2, ['bulk_assign_asset_location' => 1, 'bulk_location_id' => 0, 'clear_value' => 1, 'asset_ids' => [1]]);
$ok('bulk clear location: own asset is cleared', intval($one('SELECT asset_location_id FROM assets WHERE asset_id=1')) === 0);
[$out, $alert] = runPostHandler('asset.php', 2, ['bulk_assign_asset_contact' => 1, 'bulk_contact_id' => 0, 'clear_value' => 1, 'asset_ids' => [1]]);
$ok('bulk clear contact: own asset is cleared', intval($one('SELECT asset_contact_id FROM assets WHERE asset_id=1')) === 0);
[$out, $alert] = runPostHandler('asset.php', 1, ['bulk_assign_asset_location' => 1, 'bulk_location_id' => 0, 'clear_value' => 1, 'asset_ids' => [2]]);
$ok('bulk clear location: admin may clear any client\'s asset', intval($one('SELECT asset_location_id FROM assets WHERE asset_id=2')) === 0);

// ---- 6. bulk_assign_ticket: notification is not labelled with a skipped ticket's client
$m->query("INSERT INTO tickets (ticket_id,ticket_prefix,ticket_number,ticket_subject,ticket_status,ticket_client_id) VALUES (62,'T',62,'S62',1,1),(63,'T',63,'S63',1,2)");
[$out, $alert] = runPostHandler('ticket.php', 1, ['bulk_assign_ticket' => 1, 'assign_to' => 2, 'ticket_ids' => [62, 63]]);
$ok('bulk_assign_ticket: a selection holding a client the technician may not work is refused whole', str_starts_with($alert, 'error:') && intval($one('SELECT ticket_assigned_to FROM tickets WHERE ticket_id=62')) === 0 && intval($one('SELECT ticket_assigned_to FROM tickets WHERE ticket_id=63')) === 0);
[$out, $alert] = runPostHandler('ticket.php', 1, ['bulk_assign_ticket' => 1, 'assign_to' => 2, 'ticket_ids' => [62]]);
$ok('bulk_assign_ticket: the allowed ticket alone is assigned', intval($one('SELECT ticket_assigned_to FROM tickets WHERE ticket_id=62')) === 2);
$ok('bulk_assign_ticket: the notification carries that ticket\'s client (1)', intval($one('SELECT notification_client_id FROM notifications WHERE notification_user_id=2 ORDER BY notification_id DESC LIMIT 1')) === 1);

// ---- 7. source checks
$f = static fn (string $p): string => (string) file_get_contents("$root/$p");
$ok('calendar feed is client scoped', str_contains($f('agent/calendar_feed.php'), 'user_client_permissions'));
$ok('rack unit edit uses the rack-scoped stored asset', str_contains($f('agent/post/rack.php'), "assertSameClientUnlessUnchanged('asset', \$asset, \$stored_asset"));
exit($fail ? 1 : 0);
