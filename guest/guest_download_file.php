<?php
// Not including the full guest header as we don't want any HTML output,
// but still apply the same security headers as the rest of the guest/ surface.
$csp_nonce = base64_encode(random_bytes(16));
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");

require_once "../config.php";
// MSP-DS-183: installation-specific CSP sources come from config.php ($config_csp_img_src, $config_csp_cloudflare_insights)
require_once __DIR__ . '/../includes/csp_policies.php';
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$csp_nonce'" . cspCloudflareScript() . "; style-src 'self' 'unsafe-inline'; " . cspImgSrc() . "; connect-src 'self'" . cspCloudflareConnect());


// Set Timezone
require_once "../includes/inc_set_timezone.php";

require_once "../functions.php";


$session_ip = sanitizeInput(getIP());
$session_user_agent = sanitizeInput($_SERVER['HTTP_USER_AGENT']);

if (isset($_GET['id']) && isset($_GET['key'])) {
    $item_id = intval($_GET['id']);
    $item_key = sanitizeInput($_GET['key']);

    $sql = mysqli_query($mysqli, "SELECT * FROM shared_items WHERE item_id = $item_id AND item_key = BINARY '$item_key' AND (item_expire_at IS NULL OR item_expire_at > NOW()) LIMIT 1");
    $row = mysqli_fetch_assoc($sql);

    $item_active = intval($row['item_active']);
    $item_type = sanitizeInput($row['item_type']);
    $item_views = intval($row['item_views']);
    $item_view_limit = intval($row['item_view_limit']);
    $item_related_id = intval($row['item_related_id']);
    $client_id = intval($row['item_client_id']);

    // Check result
    if (mysqli_num_rows($sql) !== 1 || !$row) {
        exit("Item cannot be viewed at this time (disabled or invalid).");
    }

    // Check it is a file
    if ($item_type !== "File") {
        exit("Item cannot be viewed at this time (Bad item type: expected File but got $item_type).");
    }

    // Check item sharing link is active
    if ($item_active != "1") {
        exit("Item cannot be viewed at this time (disabled).");
    }

    // Check view limit (if not unlimited)
    if ($item_view_limit !== 0) {
        // Not unlimited
        if ($item_views >= $item_view_limit) {
            // Views exceed
            exit("Item cannot be viewed at this time (view limit exceeded).");
        }
    }

    $file_sql = mysqli_query($mysqli, "SELECT * FROM files WHERE file_id = $item_related_id AND file_client_id = $client_id LIMIT 1");
    $file_row = mysqli_fetch_assoc($file_sql);

    if (mysqli_num_rows($file_sql) !== 1 || !$file_row) {
        exit("Item cannot be viewed at this time (No file, may have been deleted).");
    }

    $file_name = sanitizeInput($file_row['file_name']);
    $file_reference_name = sanitizeInput($file_row['file_reference_name']);
    $client_id = intval($file_row['file_client_id']);
    $file_path = "../uploads/clients/$client_id/" . basename($file_reference_name);

    // MSP-DS-104: claim the view atomically before the file is streamed
    require_once __DIR__ . '/../includes/share_views.php';
    if (!claimSharedItemView($mysqli, $item_id)) {
        exit("Item cannot be viewed at this time (view limit exceeded).");
    }

    // Display file as download
    $mime_type = mime_content_type($file_path);
    header('Content-type: '.$mime_type);
    header('Content-Disposition: attachment; filename=' . $file_name);
    readfile($file_path);

    //Logging
    logAction("Share", "View", "Downloaded shared file $file_name via link", $client_id);

}
