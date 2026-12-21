<?php
/*
 * Administration > Configuration > Drift. Administrators and managers. Needs the RMM module, `security_config` and `config_management`. Everything goes through RivetCore's technician API as the signed-in user (includes/security_ui.php).
 */

define('RIVET_ADMIN_OR_MANAGER', true);   // administrators and managers (not technicians)
ob_start();   // buffer the page: a denial can then still answer 403 after the app shell has started

require_once "includes/inc_all_admin.php";   // administrators and managers (denyAccess otherwise), inside the Administration shell and sidebar
require_once dirname(__DIR__) . '/includes/rmm_bootstrap.php';
require_once dirname(__DIR__) . '/includes/security_ui.php';

mysqli_report(MYSQLI_REPORT_OFF);
$GLOBALS['rmm_auto_scripts'] = true;   // js/rmm_automation.js: the confirmation dialogs of the buttons

$ctx = rivetSecPage($mysqli, (int) $session_user_id, (string) $session_name, 'config_management');   // renders the notice and returns null when off or not allowed
if ($ctx === null) {
    require_once "../includes/footer.php";
    return;
}
$sel = rivetSecClient($ctx, $_GET);
$int = static fn (string $k): int => isset($_GET[$k]) && is_string($_GET[$k]) && ctype_digit($_GET[$k]) ? (int) $_GET[$k] : 0;
echo rivetSecCfgDriftPage($ctx, $sel['clients'], $sel['id'], is_string($_GET['status'] ?? null) ? $_GET['status'] : 'open');

require_once "../includes/footer.php";
