<?php
/*
 * Who may use the Configuration management pages: a super administrator (an administrator role) or a manager (RivetCore's SecurityRoles: an RMM-scripts level 3 role while
 * script approval by level 3 is on). Technicians and viewers never. The pages and agent/post/config_mgmt.php use this; RivetCore still decides every action by its own abilities.
 */

require_once __DIR__ . '/event_bus.php';   // rivetCoreDb()

/** 'super_admin' | 'manager' | 'technician' for a signed-in staff user (no client scope: role only). */
function rivetSecConfigRole(\mysqli $mysqli, int $userId): string
{
    return (new \RivetMSP\Core\Adapter\Security\SecurityRoles(rivetCoreDb($mysqli)))->roleOf($userId, 0);
}

function rivetSecConfigAllowed(\mysqli $mysqli, int $userId): bool
{
    return in_array(rivetSecConfigRole($mysqli, $userId), ['super_admin', 'manager'], true);
}
