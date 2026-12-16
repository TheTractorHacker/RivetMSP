<?php
/*
 * Linux fleet: read-only cluster health for Linux servers, one card per RMM group (up or down, patch state, failing checks, PostgreSQL, restart pending).
 * Needs the RMM module and the `patching` sub-switch. Reads go through RivetCore's technician API as the signed-in user (includes/rmm_linux_fleet.php), which applies the abilities and the department scope.
 */

ob_start();   // buffer the page: a denial can then still answer 403 after the app shell has started
// RT1121-R5: declared before the layout include so a role without the module gets a real HTTP 403, not a 200 page after the header
$page_required_module = 'module_rmm';

require_once "includes/inc_all.php";
if (lookupUserPermission('module_rmm') < 1) {
    http_response_code(403);
}
enforceUserPermission('module_rmm');
require_once dirname(__DIR__) . '/includes/rmm_patch_ui.php';
require_once dirname(__DIR__) . '/includes/rmm_linux_fleet.php';

mysqli_report(MYSQLI_REPORT_OFF);

$ctx = rivetRmmPatchPage($mysqli, (int) $session_user_id, (string) $session_name);   // renders the module-off / switch-off / no-access notice and returns null
if ($ctx === null) {
    require_once "../includes/footer.php";   // the notice is printed; close the page
    return;
}
echo rivetLinuxFleetPage(rivetLinuxFleetView($ctx, $_GET));

require_once "../includes/footer.php";
