<?php
defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

// Master on/off switch only. Deliberately touches nothing but config_comet_enabled, so it can be flipped
// without the URL/user/password/TOTP fields and never wipes saved credentials or mappings.
if (isset($_POST['save_comet_module_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    $enabled = isset($_POST['config_comet_enabled']) ? 1 : 0;
    mysqli_query($mysqli, "UPDATE settings SET config_comet_enabled=$enabled WHERE company_id=1");
    logAction('Settings', 'Edit', "$session_name " . ($enabled ? 'enabled' : 'disabled') . " Comet Backup integration");
    flash_alert($enabled ? 'Comet Backup integration enabled' : 'Comet Backup integration disabled');
    redirect();
}

if (isset($_POST['save_comet_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    $url        = sanitizeInput($_POST['config_comet_server_url']);
    $user       = sanitizeInput($_POST['config_comet_admin_user']);
    $auto_ticket= isset($_POST['config_comet_auto_ticket']) ? 1 : 0;
    $verify_ssl = isset($_POST['config_comet_verify_ssl']) ? 1 : 0;

    // RT1121-R2 (MSP-DATA-2): a NEW server address must be a public host unless this integration is switched to allow a private (LAN) one;
    // an unchanged stored address is kept as is. The response body is never echoed back (includes/comet.php).
    $comet_url = trim($url);
    if ($comet_url !== '' && !preg_match('#^https?://#i', $comet_url)) {
        $comet_url = 'http://' . $comet_url;
    }
    $comet_problem = rivetOutboundUrlProblem($mysqli, 'comet', $comet_url, rivetOutboundNormalizeUrl($url) === rivetOutboundNormalizeUrl((string) ($config_comet_server_url ?? '')) ? $comet_url : (string) ($config_comet_server_url ?? ''), false, rivetOutboundPostedToggle($mysqli, 'comet'));
    if ($comet_problem !== null) {
        flash_alert(nullable_htmlentities($comet_problem), 'error');
        redirect();
    }
    rivetOutboundSavePostedToggle($mysqli, 'comet');

    // Webhook secret is shown/edited as plain text (the admin needs to copy it into
    // Comet Server's webhook config), so it's always saved as submitted - encrypted
    // at rest, unlike password/TOTP which are write-only (blank = keep existing).
    $webhook_secret = mysqli_real_escape_string($mysqli, encryptSetting(sanitizeInput($_POST['config_comet_webhook_secret'] ?? '')));

    // Build SET clause — only update password/totp if provided (blank = keep existing)
    $set = "config_comet_server_url='$url', config_comet_admin_user='$user', config_comet_auto_ticket=$auto_ticket, config_comet_verify_ssl=$verify_ssl, config_comet_webhook_secret='$webhook_secret'";

    if (!empty(trim($_POST['config_comet_admin_pass']))) {
        $pass = mysqli_real_escape_string($mysqli, encryptSetting(trim($_POST['config_comet_admin_pass'])));
        $set .= ", config_comet_admin_pass='$pass'";
    }
    if (!empty(trim($_POST['config_comet_totp_secret']))) {
        $totp = mysqli_real_escape_string($mysqli, encryptSetting(trim($_POST['config_comet_totp_secret'])));
        $set .= ", config_comet_totp_secret='$totp'";
    }
    mysqli_query($mysqli, "UPDATE settings SET $set WHERE company_id=1");
    // Clear cached session key so it's re-fetched with new credentials
    mysqli_query($mysqli, "DELETE FROM comet_session_cache WHERE id=1");
    logAction('Settings', 'Edit', "$session_name updated Comet Backup settings");
    flash_alert('Comet settings saved');
    redirect();
}

if (isset($_POST['save_comet_maps'])) {
    validateCSRFToken($_POST['csrf_token']);
    // Delete all existing maps then re-insert
    mysqli_query($mysqli, "DELETE FROM comet_client_map");
    foreach (($_POST['comet_map'] ?? []) as $client_id => $comet_username) {
        $cid  = intval($client_id);
        $uname = sanitizeInput($comet_username);
        if ($cid > 0 && !empty($uname)) {
            mysqli_query($mysqli, "INSERT INTO comet_client_map SET map_client_id=$cid, map_comet_username='$uname' ON DUPLICATE KEY UPDATE map_comet_username='$uname'");
        }
    }
    logAction('Settings', 'Edit', "$session_name updated Comet client mappings");
    flash_alert('Client mappings saved');
    redirect();
}
