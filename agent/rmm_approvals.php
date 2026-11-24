<?php
/*
 * Approvals: the queue of runs and schedules waiting for a second person, with what each will do, and approve / reject / cancel.
 * Needs the RMM module and the `scripts` sub-switch (Administration > Endpoint agent). Every read and write goes through RivetCore's technician API as the
 * signed-in user; see includes/rmm_scr_ui.php.
 */

ob_start();   // buffer the page: a denial can then still answer 403 after the app shell has started
// RT1121-R5: declared before the layout include so a role without the module gets a real HTTP 403, not a 200 page after the header
$page_required_module = 'module_rmm';

require_once "includes/inc_all.php";
if (lookupUserPermission('module_rmm') < 1) {
    http_response_code(403);
}
enforceUserPermission('module_rmm');
require_once dirname(__DIR__) . '/includes/rmm_scr_ui.php';

mysqli_report(MYSQLI_REPORT_OFF);

// The queue belongs to the `scripts` switch; with the script library off but patch management (RMM Phase 4) or software deployment (RMM Phase 5) on, the page still opens, showing
// only the requests of those kinds (the one asked for when it is allowed, else the first allowed).
$altKinds = rivetRmmScrAltKinds($mysqli);   // null: the script library is on and every kind is shown
$altFeature = 'scripts';
if ($altKinds !== null && $altKinds !== []) {
    $_GET['kind'] = is_string($_GET['kind'] ?? null) && in_array($_GET['kind'], $altKinds, true) ? $_GET['kind'] : $altKinds[0];
    $altFeature = rivetRmmScrKindFeature($_GET['kind']);
}
$ctx = rivetRmmAutoPage($mysqli, $altFeature, (int) $session_user_id, (string) $session_name);   // renders the module-off / switch-off / no-access notice and returns null
if ($ctx === null) {
    require_once "../includes/footer.php";   // the notice is printed; close the page
    return;
}
$rmm_auto_extra_js = ['rmm_scr.js'];
echo rivetRmmScrApprovalsPage(rivetRmmScrApprovalsView($ctx, $_GET), $ctx);

require_once "../includes/footer.php";
