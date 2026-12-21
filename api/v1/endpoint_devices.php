<?php
// Technician API for the built-in endpoint agent (user API token required; the legacy shared X-Api-Key is refused).
//   GET  /api/v1/endpoint_devices                      list devices in the caller's clients   (module_rmm >= 1)
//   GET  /api/v1/endpoint_devices/{id}                 device detail, checks, recent jobs
//   GET  /api/v1/endpoint_devices/{id}/jobs            job history (output only with module_rmm_scripts >= 2)
//   POST /api/v1/endpoint_devices/{id}/jobs            {type: powershell|reboot|collect, script|script_id, params, timeout_s, destructive, confirm}
//   POST /api/v1/endpoint_devices/{id}/jobs/{job}/cancel
//   POST /api/v1/endpoint_devices/{id}/remote          {force?} -> {url, session_id}              (module_rmm_remote_connect >= 1)
// Routing, authorization (role, then client scope, decided on every call) and the responses are RivetCore\Rmm\Http\TechnicianApi in rivet/rivet-core;
// this file authenticates the user token and hands the principal over.
defined('FROM_API') || die();
require_once $DOCUMENT_ROOT . '/vendor/autoload.php';
require_once $DOCUMENT_ROOT . '/includes/rmm_bootstrap.php';

mysqli_report(MYSQLI_REPORT_OFF);
// A device list and device jobs are per-user decisions (role, then client scope), so the instance-wide legacy X-Api-Key is refused.
if (!empty($legacy_api_key_auth)) {
    api_error(403, 'This endpoint requires a user API token');
}
// The same rule as the Configuration management pages: only an administrator or a manager reads or changes anything there.
if (($segments[1] ?? '') === 'security_config') {
    require_once $DOCUMENT_ROOT . '/includes/security_roles_guard.php';
    if (!rivetSecConfigAllowed($mysqli, intval($api_user_id))) {
        api_error(403, 'Configuration management is for administrators and managers');
    }
    // A revision whose profile was deleted can be rejected, not approved (the same answer as the Pending approvals page).
    if (($segments[2] ?? '') === 'revisions' && ($segments[4] ?? '') === 'approve') {
        $approveBody = json_decode((string) file_get_contents('php://input'), true);
        $approveClient = intval((is_array($approveBody) ? ($approveBody['client_id'] ?? null) : null) ?? $_GET['client_id'] ?? 0);
        if (rivetSecRevisionProfileGone($mysqli, $approveClient, intval($segments[3] ?? 0))) {
            api_error(409, 'The profile of this revision has been deleted, so it cannot be approved');
        }
    }
}
// A ClamAV request makes a computer do something (a status check included), so read-only RMM users may only read.
require_once __DIR__ . '/includes/api_permissions.php';
if (($segments[1] ?? '') === 'clamav' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' && !api_module_permission_ok($mysqli, intval($api_user_id), 'module_rmm', 2)) {
    api_error(403, 'Your role can read ClamAV results but not send requests to computers');
}
$session_ip = getIP();
$session_user_agent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);

$ea_response = rivetRmmModule()->technicianApi()->handle(
    rivetRmmRequest('endpoint_devices', array_slice($segments, 1)),
    rivetRmmPrincipal(intval($api_user_id), (string) $session_name)
);
(new \RivetCore\Rmm\Http\SapiEmitter())->emit($ea_response);
exit;
