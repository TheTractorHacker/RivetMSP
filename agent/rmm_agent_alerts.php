<?php
/*
 * Agent alerts (RMM Phase 3): the alerts of the RivetMSP endpoint agent with state, severity, escalation and ticket, a grouped view, and acknowledge / resolve /
 * create-ticket for people allowed to manage alerts. Reads and writes go through RivetCore's technician API as the signed-in user (includes/rmm_alr_ui.php).
 * The older page agent/rmm_alerts.php lists the alerts of every RMM integration and stays.
 */

ob_start();   // buffer the page: a denial can then still answer 403 after the app shell has started
// RT1121-R5: declared before the layout include so a role without the module gets a real HTTP 403, not a 200 page after the header
$page_required_module = 'module_rmm';

require_once "includes/inc_all.php";
if (lookupUserPermission('module_rmm') < 1) {
    http_response_code(403);
}
enforceUserPermission('module_rmm');
require_once dirname(__DIR__) . '/includes/rmm_alr_ui.php';

mysqli_report(MYSQLI_REPORT_OFF);

$ctx = rivetRmmAutoPage($mysqli, 'alerting', (int) $session_user_id, (string) $session_name);
if ($ctx === null) {
    require_once "../includes/footer.php";   // the notice is printed; close the page
    return;
}
$rmm_auto_extra_js = ['rmm_alr.js'];
$vm = rivetRmmAlrAlertsView($ctx, $_GET);
echo rivetRmmAlrAlertsPage($vm);

require_once "../includes/footer.php";
