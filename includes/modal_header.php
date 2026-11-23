<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

// check_login.php only verifies the session is logged in (any role) - admin/modals/*.php
// files are meant to be admin-only (mirroring admin/includes/inc_all_admin.php's own gate),
// but unlike full admin pages they don't go through that include, so a logged-in non-admin
// agent could otherwise load them directly and read admin-only config/secrets. Gate on the
// actually-requested script's path (not this included file's own path) so agent/modals/*.php
// is unaffected.
if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/admin/modals/') !== false && (!isset($session_is_admin) || !$session_is_admin)) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Your role does not have admin access.']);
    exit;
}

// MSP-INJ-9: agent/modals/* only needed a login. Add the module gate each folder's page already has, and for ticket modals the client check of the ticket's
// own client, so a support-only role cannot read payments/accounts/revenue and a client-restricted user cannot read another client's ticket data.
if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/agent/modals/') !== false) {
    // Folder (or, for a file directly in agent/modals/, its name) -> the module that folder's pages already require. FAIL CLOSED: a folder that is not listed
    // needs module_support, and tests/security_msp_cross_client.php fails when a new agent/modals/ folder is added without an entry here.
    $mh_dir = basename(dirname((string) $_SERVER['SCRIPT_NAME']));
    if ($mh_dir === 'modals') {
        $mh_dir = basename((string) $_SERVER['SCRIPT_NAME'], '.php');
    }
    $mh_module = [
        'account' => 'module_financial', 'expense' => 'module_financial', 'recurring_expense' => 'module_financial', 'revenue' => 'module_financial',
        'transfer' => 'module_financial', 'payment' => 'module_financial', 'trip' => 'module_financial',
        'invoice' => 'module_sales', 'quote' => 'module_sales', 'recurring_invoice' => 'module_sales', 'product' => 'module_sales',
        'contract' => 'module_sales', 'crm' => 'module_sales', 'opportunity' => 'module_sales',
        'client' => 'module_client', 'contact' => 'module_client', 'workflow_run' => 'module_client',
        'credential' => 'module_credential', 'kb_article' => 'module_kb', 'kb_category' => 'module_kb',
        'ticket' => 'module_support', 'recurring_ticket' => 'module_support', 'asset' => 'module_support', 'calendar' => 'module_support',
        'certificate' => 'module_support', 'change' => 'module_support', 'document' => 'module_support', 'domain' => 'module_support', 'file' => 'module_support',
        'folder' => 'module_support', 'location' => 'module_support', 'mail_request' => 'module_support', 'network' => 'module_support',
        'network_drive' => 'module_support', 'printer' => 'module_support', 'problem' => 'module_support', 'project' => 'module_support', 'rack' => 'module_support',
        'relationships' => 'module_support', 'service' => 'module_support', 'share_modal' => 'module_support', 'software' => 'module_support',
        'structured_doc' => 'module_support', 'top_nav_tickets_modal' => 'module_support', 'vendor' => 'module_support',
    ][$mh_dir] ?? 'module_support';
    // MSP-TENANT-1: the folder map above assigns a whole folder to ONE module, but a few pop-ups list another module's records (contact/*_link_* offer
    // the client's credentials / assets / documents / files / services / software; asset_link_credential lists credentials; product_stock_add lists
    // expenses). Those pop-ups need the owning module of the records they list as well. Pop-ups that only mix in a few names (service_*, credential_*,
    // contact_details, asset_details) filter those queries in place with moduleDenySql() instead, so the pop-up itself keeps working.
    $mh_also = [
        'contact_link_credential' => 'module_credential', 'asset_link_credential' => 'module_credential',
        'contact_link_asset' => 'module_support', 'contact_link_document' => 'module_support', 'contact_link_file' => 'module_support',
        'contact_link_service' => 'module_support', 'contact_link_software' => 'module_support',
        'product_stock_add' => 'module_financial',
    ][basename((string) $_SERVER['SCRIPT_NAME'], '.php')] ?? null;
    $mh_deny = static function (string $why): void {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['error' => $why]);
        exit;
    };
    if (empty($session_is_admin) && (int) lookupUserPermission($mh_module) < 1) {
        $mh_deny('Your role does not have access to this.');
    }
    if ($mh_also !== null && empty($session_is_admin) && (int) lookupUserPermission($mh_also) < 1) {
        $mh_deny('Your role does not have access to this.');
    }
    // MSP-DS-30: most add / bulk / import pop-ups take ?client_id= and list that client's records; a client-restricted user may only name their own clients
    if (isset($_GET['client_id']) && (int) $_GET['client_id'] > 0 && empty($session_is_admin)) {
        $mh_get_client = (int) $_GET['client_id'];
        $mh_perm_rows = [];
        $mh_res = mysqli_query($mysqli, 'SELECT client_id FROM user_client_permissions WHERE user_id = ' . (int) $session_user_id);
        while ($mh_res && ($mh_r = mysqli_fetch_row($mh_res))) {
            $mh_perm_rows[] = (int) $mh_r[0];
        }
        if ($mh_perm_rows !== [] && !in_array($mh_get_client, $mh_perm_rows, true)) {
            $mh_deny('You do not have access to this client.');
        }
    }
    if ($mh_dir === 'ticket' && isset($_GET['ticket_id']) && empty($session_is_admin)) {
        $mh_ticket_client = (int) (mysqli_fetch_row(mysqli_query($mysqli, 'SELECT ticket_client_id FROM tickets WHERE ticket_id = ' . (int) $_GET['ticket_id'] . ' LIMIT 1'))[0] ?? 0);
        if ($mh_ticket_client > 0) {
            $mh_rows = [];
            $mh_res = mysqli_query($mysqli, 'SELECT client_id FROM user_client_permissions WHERE user_id = ' . (int) $session_user_id);
            while ($mh_res && ($mh_r = mysqli_fetch_row($mh_res))) {
                $mh_rows[] = (int) $mh_r[0];
            }
            if ($mh_rows !== [] && !in_array($mh_ticket_client, $mh_rows, true)) {
                $mh_deny('You do not have access to this client.');
            }
        }
    }
}

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
// IT-WEB-1: per-response script token. js/ajax_modal.js re-runs a pop-up's <script> elements (innerHTML-inserted scripts are inert)
// with the page CSP nonce, and ONLY those stamped with this response's token, which it reads from the X-Rivet-Modal-Token header.
// A static file (an upload) or any other same-origin response cannot carry the header, so it can never get its scripts executed.
// The stamping happens in an output callback so every pop-up that ends in json_encode(['content' => ...]) is covered, whether it
// uses modal_footer.php or not; any data-modal-script the content already carried is removed first.
$GLOBALS['rivet_modal_script_token'] = bin2hex(random_bytes(16));
header('X-Rivet-Modal-Token: ' . $GLOBALS['rivet_modal_script_token']);
require_once __DIR__ . '/modal_script_token.php';
ob_start(static fn (string $out): string => rivet_modal_stamp_scripts($out, $GLOBALS['rivet_modal_script_token']));
