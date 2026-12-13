<?php
/*
 * Script schedules: the list, one schedule (definition, last runs, per-device history) and the create/edit form.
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

$ctx = rivetRmmAutoPage($mysqli, 'scripts', (int) $session_user_id, (string) $session_name);   // renders the module-off / switch-off / no-access notice and returns null
if ($ctx === null) {
    require_once "../includes/footer.php";   // the notice is printed; close the page
    return;
}
$rmm_auto_extra_js = ['rmm_scr.js'];
if (isset($_GET['schedule_id']) || isset($_GET['new'])) {
    echo rivetRmmScrScheduleDetailPage(rivetRmmScrScheduleDetail($ctx, $_GET), $ctx);
} else {
    echo rivetRmmScrSchedulesPage(rivetRmmScrSchedulesView($ctx, $_GET), $ctx);
}

require_once "../includes/footer.php";
