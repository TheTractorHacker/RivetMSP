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
    // The connection fields sit in a fieldset that is disabled while the integration is off, and a disabled control is not submitted.
    // Saving then must not blank the saved URL, user, webhook secret and TLS setting, so only fields that were actually posted are written.
    $set_parts = [];
    $comet_secrets_dropped = false;
    if (isset($_POST['config_comet_server_url'])) {
        $url = sanitizeInput($_POST['config_comet_server_url']);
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

        $set_parts[] = "config_comet_server_url='" . $url . "'";

        // The stored admin password / 2FA secret were entered for the old server; a new address never receives them. Type them again.
        require_once __DIR__ . '/../../includes/integration_retarget.php';
        $old_comet = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT config_comet_server_url, config_comet_admin_pass, config_comet_totp_secret FROM settings WHERE company_id = 1")) ?: [];
        $old_url = trim((string) ($old_comet['config_comet_server_url'] ?? ''));
        if ($old_url !== '' && !preg_match('#^https?://#i', $old_url)) {
            $old_url = 'http://' . $old_url;
        }
        if (integrationRetargeted($old_url, $comet_url)) {
            foreach (['config_comet_admin_pass', 'config_comet_totp_secret'] as $secret_field) {
                if (trim((string) ($_POST[$secret_field] ?? '')) === '' && (string) ($old_comet[$secret_field] ?? '') !== '') {
                    $set_parts[] = "$secret_field=''";
                    $comet_secrets_dropped = true;
                }
            }
        }
    }
    if (isset($_POST['config_comet_admin_user'])) {
        $set_parts[] = "config_comet_admin_user='" . sanitizeInput($_POST['config_comet_admin_user']) . "'";
    }
    if (isset($_POST['config_comet_server_url'])) {
        // checkboxes: unchecked is simply absent, so they are only trusted when the rest of the connection form was submitted too
        $set_parts[] = 'config_comet_auto_ticket=' . (isset($_POST['config_comet_auto_ticket']) ? 1 : 0);
        $set_parts[] = 'config_comet_verify_ssl=' . (isset($_POST['config_comet_verify_ssl']) ? 1 : 0);
    }
    if (isset($_POST['config_comet_webhook_secret'])) {
        // Webhook secret is shown/edited as plain text (the admin needs to copy it into Comet Server's webhook config), so it's always saved as
        // submitted - encrypted at rest, unlike password/TOTP which are write-only (blank = keep existing).
        // a secret that can't be read was shown as an empty field: empty keeps it
        require_once __DIR__ . '/../../includes/security_crypto.php';
        $stored_hook = (string) (mysqli_fetch_row(mysqli_query($mysqli, 'SELECT config_comet_webhook_secret FROM settings WHERE company_id = 1'))[0] ?? '');
        if (trim((string) $_POST['config_comet_webhook_secret']) !== '' || !secUnreadable($stored_hook)) {
            $set_parts[] = "config_comet_webhook_secret='" . mysqli_real_escape_string($mysqli, encryptSetting(sanitizeInput($_POST['config_comet_webhook_secret']))) . "'";
        }
    }

    if (!empty(trim($_POST['config_comet_admin_pass'] ?? ''))) {
        $set_parts[] = "config_comet_admin_pass='" . mysqli_real_escape_string($mysqli, encryptSetting(trim($_POST['config_comet_admin_pass']))) . "'";
    }
    if (!empty(trim($_POST['config_comet_totp_secret'] ?? ''))) {
        $set_parts[] = "config_comet_totp_secret='" . mysqli_real_escape_string($mysqli, encryptSetting(trim($_POST['config_comet_totp_secret']))) . "'";
    }
    $set = implode(', ', $set_parts);
    if ($set === '') {
        flash_alert('Nothing to save: turn the integration on to edit its connection settings', 'warning');
        redirect();
    }
    mysqli_query($mysqli, "UPDATE settings SET $set WHERE company_id=1");
    // Clear cached session key so it's re-fetched with new credentials
    mysqli_query($mysqli, "DELETE FROM comet_session_cache WHERE id=1");
    logAction('Settings', 'Edit', "$session_name updated Comet Backup settings");
    flash_alert($comet_secrets_dropped ? 'Comet settings saved. The server address changed, so the stored admin password and 2FA secret were removed. Enter them again.' : 'Comet settings saved', $comet_secrets_dropped ? 'warning' : 'success');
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
