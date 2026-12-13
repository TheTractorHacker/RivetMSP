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
    // projects). Those pop-ups need the owning module of the records they list as well. Pop-ups that only mix in a few names (service_*, credential_*,
    // contact_details, asset_details, product_stock_add - its optional expense list is filtered by module_financial, so a sales role can still add stock) filter
    // those queries in place with moduleDenySql() instead, so the pop-up itself keeps working.
    $mh_also = [
        'contact_link_credential' => 'module_credential', 'asset_link_credential' => 'module_credential',
        'contact_link_asset' => 'module_support', 'contact_link_document' => 'module_support', 'contact_link_file' => 'module_support',
        'contact_link_service' => 'module_support', 'contact_link_software' => 'module_support',
        'client_bulk_add_ticket' => 'module_support',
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
    // MSP-DS-30 / MSP-TENANT-2: a client-restricted user may only name their own clients. Besides ?client_id= and (ticket folder) ?ticket_id=, a pop-up can name a
    // record that belongs to a client - ?asset_id=, ?project_id=, ?contact_id=, or ?id= in the folders where id is that folder's own record - so the OWNING client
    // of that record is resolved here and checked the same way. A record that does not exist resolves to nothing and falls through to the pop-up's own checks.
    if (empty($session_is_admin)) {
        $mh_get_client = isset($_GET['client_id']) ? (int) $_GET['client_id'] : 0;
        $mh_perm_rows = null;
        $mh_allowed = static function (int $client) use (&$mh_perm_rows, $mysqli, $session_user_id): bool {
            if ($client <= 0) {
                return true;
            }
            if ($mh_perm_rows === null) {
                $mh_perm_rows = [];
                $mh_res = mysqli_query($mysqli, 'SELECT client_id FROM user_client_permissions WHERE user_id = ' . (int) $session_user_id);
                while ($mh_res && ($mh_r = mysqli_fetch_row($mh_res))) {
                    $mh_perm_rows[] = (int) $mh_r[0];
                }
            }
            return $mh_perm_rows === [] || in_array($client, $mh_perm_rows, true);
        };
        $mh_owner = static function (string $table, string $idcol, string $clientcol, $id) use ($mysqli): int {
            $id = (int) $id;
            if ($id <= 0) {
                return 0;
            }
            $mh_q = mysqli_query($mysqli, "SELECT $clientcol FROM $table WHERE $idcol = $id LIMIT 1");
            $mh_row = $mh_q ? mysqli_fetch_row($mh_q) : null;
            return (int) ($mh_row[0] ?? 0);
        };
        $mh_candidates = [];
        $mh_candidates[] = $mh_get_client;
        if ($mh_dir === 'ticket' && isset($_GET['ticket_id'])) {
            $mh_candidates[] = $mh_owner('tickets', 'ticket_id', 'ticket_client_id', $_GET['ticket_id']);
        }
        foreach (['asset_id' => ['assets', 'asset_id', 'asset_client_id'], 'project_id' => ['projects', 'project_id', 'project_client_id'], 'contact_id' => ['contacts', 'contact_id', 'contact_client_id'],
                  'invoice_id' => ['invoices', 'invoice_id', 'invoice_client_id'], 'quote_id' => ['quotes', 'quote_id', 'quote_client_id'], 'contract_id' => ['contracts', 'contract_id', 'contract_client_id'],
                  'kb_article_id' => ['kb_articles', 'kb_article_id', 'kb_article_client_id'],
                  // MSP-TENANT-2 (r3): folder and the other record ids a pop-up reads as a plain GET param (folder_add?current_folder_id=)
                  'current_folder_id' => ['folders', 'folder_id', 'folder_client_id'], 'folder_id' => ['folders', 'folder_id', 'folder_client_id'], 'parent_folder' => ['folders', 'folder_id', 'folder_client_id'],
                  'vendor_id' => ['vendors', 'vendor_id', 'vendor_client_id'], 'location_id' => ['locations', 'location_id', 'location_client_id']] as $mh_param => $mh_def) {
            if (isset($_GET[$mh_param])) {
                $mh_candidates[] = $mh_owner($mh_def[0], $mh_def[1], $mh_def[2], $_GET[$mh_param]);
            }
        }
        // ?id= is the folder's own record only for these folders, and only in files named <folder>_*; asset_interface_* (interface id) and document_version_* are excluded
        $mh_id_tables = [
            'asset' => ['assets', 'asset_id', 'asset_client_id'], 'contact' => ['contacts', 'contact_id', 'contact_client_id'], 'network' => ['networks', 'network_id', 'network_client_id'],
            'document' => ['documents', 'document_id', 'document_client_id'], 'domain' => ['domains', 'domain_id', 'domain_client_id'], 'certificate' => ['certificates', 'certificate_id', 'certificate_client_id'],
            'software' => ['software', 'software_id', 'software_client_id'], 'vendor' => ['vendors', 'vendor_id', 'vendor_client_id'], 'location' => ['locations', 'location_id', 'location_client_id'],
            'rack' => ['racks', 'rack_id', 'rack_client_id'], 'printer' => ['printers', 'printer_id', 'printer_client_id'], 'network_drive' => ['network_drives', 'network_drive_id', 'network_drive_client_id'],
            'credential' => ['credentials', 'credential_id', 'credential_client_id'], 'service' => ['services', 'service_id', 'service_client_id'], 'file' => ['files', 'file_id', 'file_client_id'],
            'project' => ['projects', 'project_id', 'project_client_id'], 'folder' => ['folders', 'folder_id', 'folder_client_id'], 'client' => ['clients', 'client_id', 'client_id'],
            // MSP-TENANT-2 (r2): money and KB folders (an item file such as invoice_item_edit takes the ITEM id and is excluded below)
            'revenue' => ['revenues', 'revenue_id', 'revenue_client_id'], 'invoice' => ['invoices', 'invoice_id', 'invoice_client_id'], 'quote' => ['quotes', 'quote_id', 'quote_client_id'],
            'recurring_invoice' => ['recurring_invoices', 'recurring_invoice_id', 'recurring_invoice_client_id'], 'expense' => ['expenses', 'expense_id', 'expense_client_id'],
            'trip' => ['trips', 'trip_id', 'trip_client_id'], 'opportunity' => ['opportunities', 'opportunity_id', 'opportunity_client_id'],
            'kb_category' => ['kb_categories', 'kb_category_id', 'kb_category_client_id'], 'kb_article' => ['kb_articles', 'kb_article_id', 'kb_article_client_id'],
        ];
        $mh_base = basename((string) $_SERVER['SCRIPT_NAME'], '.php');
        if (isset($_GET['id']) && isset($mh_id_tables[$mh_dir]) && strpos($mh_base, $mh_dir . '_') === 0
            && strpos($mh_base, 'asset_interface') !== 0 && strpos($mh_base, 'document_version') !== 0 && strpos($mh_base, 'kb_article_version') !== 0 && strpos($mh_base, '_item_') === false) {
            $mh_def = $mh_id_tables[$mh_dir];
            $mh_candidates[] = $mh_owner($mh_def[0], $mh_def[1], $mh_def[2], $_GET['id']);
        }
        foreach ($mh_candidates as $mh_client) {
            if (!$mh_allowed($mh_client)) {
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
