<?php

/*
 * Administration > Endpoint agent > Security module > Connections: everything an administrator sets up to connect a security tool, per client or company-wide (a super administrator; a client's own connection overrides it): the Wazuh manager and indexer
 * URLs, the API credentials (stored sealed, never shown again), the CA or pin, the networks a manager may live in, "Test connection" and "Remove connection".
 * The Security menu pages only show what these connections report. Every call goes through RivetCore's technician API as the signed-in user (includes/security_ui.php), which applies the
 * switches, the client scope and security.manage / wazuh.manager.edit; agent/post/security.php additionally requires an administrator. Secrets are only sent, never read back.
 */

ob_start();   // buffered: a switched-off notice can still answer 403 after the shell has started
require_once "includes/inc_all_admin.php";
require_once dirname(__DIR__) . '/includes/rmm_bootstrap.php';
require_once dirname(__DIR__) . '/includes/security_ui.php';

mysqli_report(MYSQLI_REPORT_OFF);
$GLOBALS['rmm_auto_scripts'] = true;   // js/rmm_automation.js: the in-page confirmation dialog of "Remove connection"
$modulePage = '/admin/settings_endpoint_agent.php';
$switchHint = 'Turn it on under Administration > Endpoint agent > Security module.';
$secBack = '<p class="mb-3"><a href="' . $modulePage . '#secmodule" class="small"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Endpoint agent: Security module</a></p>';

if (empty($config_core_rmm_enabled) || !rivetRmmEnabled($mysqli)) {
    echo $secBack;
    rivetRmmAutoDenied('The endpoint agent (RMM) module is switched off. ' . $switchHint, 'RMM module off');
    require_once "../includes/footer.php";
    return;
}
foreach (['security_config' => 'Security', 'security_providers' => 'Provider connections and findings', 'wazuh' => 'Wazuh'] as $sw => $label) {
    if (!rivetRmmFeatureOn($sw, $mysqli)) {
        echo $secBack;
        rivetRmmAutoDenied($label . ' is switched off. ' . $switchHint, 'Switched off');
        require_once "../includes/footer.php";
        return;
    }
}
$ctx = ['uid' => (int) $session_user_id, 'name' => (string) $session_name, 'csrf' => (string) ($_SESSION['csrf_token'] ?? ''), 'perm' => rivetRmmAutoPerm($mysqli, (int) $session_user_id), 'mysqli' => $mysqli];
echo $secBack;
$sel = rivetSecClient($ctx, $_GET);
// Company-wide is the default scope for a super administrator (RivetCore rc.88): no client chosen, or client_id=0. Anyone else works per client.
if (rivetSecIsSuperAdmin($mysqli, (int) $session_user_id) && (!isset($_GET['client_id']) || $_GET['client_id'] === '0')) {
    $sel['id'] = 0;
}
$view = isset($_GET['view']) && is_string($_GET['view']) && (isset(RIVET_SEC_WAZUH_VIEWS[$_GET['view']]) || $_GET['view'] === 'bulk') ? $_GET['view'] : 'connection';
if ($sel['id'] === 0 && $view !== 'connection' && rivetSecIsSuperAdmin($mysqli, (int) $session_user_id)) {
    echo $view === 'bulk' ? rivetSecWazuhBulkPage($ctx, $sel['clients']) : rivetSecWazuhDecisionsPage($ctx, $sel['clients'], $view);
} else {
    echo ($sel['id'] === 0 ? rivetSecWazuhViewTabs('connection') : '') . rivetSecWazuhAdminPage(rivetSecWazuhView($ctx, $sel['id']), $ctx, $sel['clients']);
}

require_once "../includes/footer.php";
