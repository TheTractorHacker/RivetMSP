<?php

/*
 * ITFlow - GET/POST request handler for user profiles (tech/agent)
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

require_once __DIR__ . '/../../../includes/security_crypto.php';
require_once __DIR__ . '/../../../includes/security_policy.php';
require_once __DIR__ . '/../../../includes/security_sessions.php';

if (isset($_POST['edit_your_user_details'])) {

    validateCSRFToken($_POST['csrf_token']);

    $name = sanitizeInput($_POST['name']);
    $email = sanitizeInput($_POST['email']);
    $title = mysqli_real_escape_string($mysqli, sanitizeInput($_POST['title'] ?? ''));
    $phone = mysqli_real_escape_string($mysqli, sanitizeInput($_POST['phone'] ?? ''));
    $signature = mysqli_escape_string($mysqli,$_POST['signature']);

    $existing_file_name = sanitizeInput(getFieldById('users', $session_user_id, 'user_avatar'));

    // MSP-WEB-3: the sign-in email is a recovery path, so changing it needs the current password.
    $email_before = (string) (mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_email FROM users WHERE user_id = $session_user_id"))['user_email'] ?? '');
    if (strcasecmp(trim((string) $_POST['email']), $email_before) !== 0 && !secReauthPassword($mysqli, (int) $session_user_id, (string) ($_POST['current_password'] ?? ''))) {
        flash_alert('To change your email address, enter your current password.', 'error');
        redirect();
    }

    // MSP-DS-141 / review R18+R19: a real email, and a CHANGED name or email may not equal another staff member's name or email (the mobile API
    // login looks users up by either). An unchanged name that another agent happens to share must not block a save, and this validation runs
    // BEFORE any side effect (email-change notice, avatar replacement).
    $email_plain = trim((string) $_POST['email']);
    $name_plain = trim((string) $_POST['name']);
    if (!filter_var($email_plain, FILTER_VALIDATE_EMAIL)) {
        flash_alert('Enter a valid email address.', 'error');
        redirect();
    }
    $name_before = (string) (mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_name FROM users WHERE user_id = $session_user_id"))['user_name'] ?? '');
    $name_changed = ($name_plain !== trim($name_before)) ? 1 : 0;
    $email_changed = ($email_plain !== trim($email_before)) ? 1 : 0;
    if ($name_changed || $email_changed) {
        $taken = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM users WHERE user_id != $session_user_id AND user_type = 1 AND user_archived_at IS NULL
            AND (($email_changed AND (user_email = '$email' OR user_name = '$email')) OR ($name_changed AND (user_email = '$name' OR user_name = '$name')))"));
        if ($taken && intval($taken[0]) > 0) {
            flash_alert('That name or email is already used by another user.', 'error');
            redirect();
        }
    }

    $logout = false;
    $extended_log_description = '';

    // Email notification when password or email is changed
    $user_old_email_sql = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_email FROM users WHERE user_id = $session_user_id"));
    $user_old_email = sanitizeInput($user_old_email_sql['user_email']);

    // Sanitize Config Vars from get_settings.php and Session Vars from check_login.php
    $config_mail_from_name = sanitizeInput($config_mail_from_name);
    $config_mail_from_email = sanitizeInput($config_mail_from_email);
    $config_app_name = sanitizeInput($config_app_name);

    if (!empty($config_smtp_host) && ($user_old_email !== $email)) {

        $details = "Your email address was changed. New email: $email.";

        $subject = "$config_app_name account update confirmation for $name";
        $body = "Hi $name, <br><br>Your $config_app_name account has been updated, details below: <br><br> <b>$details</b> <br><br> If you did not perform this change, contact your $config_app_name administrator immediately. <br><br>Thanks, <br>RivetMSP<br>$session_company_name";

        $data = [
            [
                'from' => $config_mail_from_email,
                'from_name' => $config_mail_from_name,
                'recipient' => $user_old_email,
                'recipient_name' => $name,
                'subject' => $subject,
                'body' => $body
            ]
        ];
        $mail = addToMailQueue($data);
    }

    // Photo
    if (isset($_FILES['avatar']['tmp_name'])) {
        if ($new_file_name = checkImageUpload($_FILES['avatar'], array('jpg', 'jpeg', 'gif', 'png', 'webp'))) {

            $file_tmp_path = $_FILES['avatar']['tmp_name'];

            // directory in which the uploaded file will be moved
            $upload_file_dir = "../../uploads/users/$session_user_id/";
            $dest_path = $upload_file_dir . $new_file_name;

            if (!file_exists("$upload_file_dir")) {
                mkdir("$upload_file_dir");
            }

            move_uploaded_file($file_tmp_path, $dest_path);

            // Delete old file
            unlink("../../uploads/users/$session_user_id/$existing_file_name");

            // Set Avatar
            mysqli_query($mysqli,"UPDATE users SET user_avatar = '$new_file_name' WHERE user_id = $session_user_id");

            // Extended Logging
            $extended_log_description .= ", avatar updated";

        }
    }

    mysqli_query($mysqli,"UPDATE users SET user_name = '$name', user_email = '$email', user_title = '$title', user_phone = '$phone' WHERE user_id = $session_user_id");

    mysqli_query($mysqli,"UPDATE user_settings SET user_config_signature = '$signature' WHERE user_id = $session_user_id");

    logAction("User Account", "Edit", "$session_name edited their account $extended_log_description");

    flash_alert("User details updated");

    if ($logout) {
        $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
    } else {
        redirect();
    }

}

if (isset($_GET['clear_your_user_avatar'])) {

    validateCSRFToken($_GET['csrf_token']);

    $user_avatar = sanitizeInput(getFieldById('users', $session_user_id, 'user_avatar'));

    unlink("../../uploads/users/$session_user_id/$user_avatar");

    mysqli_query($mysqli,"UPDATE users SET user_avatar = NULL WHERE user_id = $session_user_id");

    logAction("User Account", "Edit", "$session_name cleared their avatar");

    flash_alert("Avatar cleared", 'error');

    redirect();

}

if (isset($_POST['edit_your_user_password'])) {

    validateCSRFToken($_POST['csrf_token']);

    $new_password = trim($_POST['new_password']);
    $current_password = $_POST['current_password'] ?? '';

    if (empty($new_password) || empty($current_password)) {
        redirect('user_security.php');
    }

    // Verify current password before allowing change
    if (!secReauthPassword($mysqli, (int) $session_user_id, (string) $current_password)) {   // MSP-DS-140: counted and limited
        flash_alert('Current password is incorrect', 'error');
        redirect('user_security.php');
    }

    // Staff password policy (length, not the name / email, optional breach check)
    $policy_error = secPasswordPolicyError($new_password, ['name' => $session_name, 'email' => $session_email, 'username' => $session_email], $mysqli);
    if ($policy_error !== null) {
        flash_alert($policy_error, 'error');
        redirect('user_security.php');
    }

    // Email notification when password or email is changed
    $user_sql = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_name, user_email FROM users WHERE user_id = $session_user_id"));
    $name = sanitizeInput($user_sql['user_name']);
    $user_email = sanitizeInput($user_sql['user_email']);

    // Sanitize Config Vars from get_settings.php and Session Vars from check_login.php
    $config_mail_from_name = sanitizeInput($config_mail_from_name);
    $config_mail_from_email = sanitizeInput($config_mail_from_email);
    $config_app_name = sanitizeInput($config_app_name);

    if (!empty($config_smtp_host)){

        $details = "Your password was changed.";

        $subject = "$config_app_name account update confirmation for $name";
        $body = "Hi $name, <br><br>Your $config_app_name account has been updated, details below: <br><br> <b>$details</b> <br><br> If you did not perform this change, contact your $config_app_name administrator immediately. <br><br>Thanks, <br>$config_app_name";

        $data = [
            [
                'from' => $config_mail_from_email,
                'from_name' => $config_mail_from_name,
                'recipient' => $user_email,
                'recipient_name' => $name,
                'subject' => $subject,
                'body' => $body
            ]
        ];
        $mail = addToMailQueue($data);
    }

    $plain_new_password = $new_password;
    $new_password = mysqli_real_escape_string($mysqli, secPasswordHash($plain_new_password));
    $user_specific_encryption_ciphertext = encryptUserSpecificKey($plain_new_password, (int) $session_user_id, $current_password);
    mysqli_query($mysqli,"UPDATE users SET user_password = '$new_password', user_specific_encryption_ciphertext = '$user_specific_encryption_ciphertext' WHERE user_id = $session_user_id");
    mysqli_query($mysqli, "DELETE FROM api_tokens WHERE token_user_id = $session_user_id");

    // A changed password signs the user out everywhere (this browser too: the page below logs out) and ends remember-me cookies.
    $sessions_ended = secSessionsOnPasswordChange($mysqli, $session_user_id, null);
    secAudit('auth.password_changed', $session_user_id, 'user', $session_user_id, 'success', "$session_name changed their password", ['sessions_revoked' => $sessions_ended]);

    logAction("User Account", "Edit", "$session_name changed their password");

    flash_alert("Your password was updated");

    $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
}

if (isset($_POST['edit_your_user_preferences'])) {

    validateCSRFToken($_POST['csrf_token']);

    $calendar_first_day = intval($_POST['calendar_first_day']);
    $dark_mode = intval($_POST['dark_mode'] ?? 0);
    $extended_log_description = '';

    // Calendar
    $records_per_page = in_array(intval($_POST['records_per_page'] ?? 10), [10,25,50,100])
        ? intval($_POST['records_per_page'])
        : 10;

    if (isset($calendar_first_day)) {
        mysqli_query($mysqli, "UPDATE user_settings SET user_config_calendar_first_day = $calendar_first_day, user_config_theme_dark = $dark_mode, user_config_records_per_page = $records_per_page WHERE user_id = $session_user_id");
    }

    // Enable extension access, only if it isn't already setup (user doesn't have cookie)
    if (isset($_POST['extension']) && $_POST['extension'] == 'Yes') {
        if (!isset($_COOKIE['user_extension_key'])) {
            $extension_key = randomString(32);
            mysqli_query($mysqli, "UPDATE users SET user_extension_key = '$extension_key' WHERE user_id = $session_user_id");

            $extended_log_description .= "enabled browser extension access";
            $logout = true;
        }
    }

    // Disable extension access
    // Only when the submitting form actually has the extension control; the preferences form does not, and used to wipe the key on every save.
    if (isset($_POST['extension_form']) && !isset($_POST['extension'])) {
        mysqli_query($mysqli, "UPDATE users SET user_extension_key = '' WHERE user_id = $session_user_id");
        $extended_log_description .= "disabled browser extension access";
    }

    logAction("User Account", "Edit", "$session_name $extended_log_description");

    flash_alert("User preferences updated");

    redirect();

}

if (isset($_POST['enable_mfa'])) {

    validateCSRFToken($_POST['csrf_token']);

    // MSP-WEB-3: a live session alone must not be able to attach an authenticator to the account.
    if (!secReauthPassword($mysqli, (int) $session_user_id, (string) ($_POST['current_password'] ?? ''))) {
        flash_alert('Current password is incorrect', 'error');
        redirect('user_security.php');
    }

    require_once "../../plugins/totp/totp.php";

    // Grab the code from the user
    $verify_code = trim($_POST['verify_code']);
    // Ensure it's numeric
    if (!ctype_digit($verify_code)) {
        $verify_code = '';
    }

    // Grab the secret from the session
    $token = $_SESSION['mfa_token'] ?? '';

    // Verify
    if (TokenAuth6238::verify($token, $verify_code)) {

        // SUCCESS - the seed is stored wrapped (encryptSetting); never in plaintext
        try {
            $token_stored = mysqli_real_escape_string($mysqli, secUserTotpStore($token, (int) $session_user_id));
        } catch (\Throwable $e) {
            flash_alert('Two-factor authentication could not be saved securely: the server has no settings encryption key.', 'error');
            redirect('user_security.php');
        }
        mysqli_query($mysqli,"UPDATE users SET user_token = '$token_stored' WHERE user_id = $session_user_id");

        // Ten single-use recovery codes, shown once on the Security page
        $_SESSION['new_recovery_codes'] = secRecoveryCodesGenerate($mysqli, $session_user_id);
        secAudit('auth.recovery_codes_generated', $session_user_id, 'user', $session_user_id, 'success', "$session_name turned on MFA and received recovery codes");

        // Delete any existing MFA tokens - these browsers should be re-validated
        mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $session_user_id");

        logAction("User Account", "Edit", "$session_name enabled MFA on their account");

        flash_alert("Multi-Factor authentication enabled");

        // Clear the mfa_token from the session to avoid re-use.
        unset($_SESSION['mfa_token']);

        // The recovery codes are shown once on the Security page, including after the enrolment page.
        redirect("user_security.php");

    } else {
        // FAILURE
        flash_alert("Verification code invalid, please try again.", 'error');

        // Set a flag to automatically open the MFA modal again
        $_SESSION['show_mfa_modal'] = true;

        // Check if the previous page is mfa_enforcement.php
        if (isset($_SERVER['HTTP_REFERER'])) {
            $previousPage = basename(parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PATH));
            if ($previousPage === 'mfa_enforcement.php') {
                // Redirect back to mfa_enforcement.php
                redirect();
            }
        }
    }

    redirect("user_security.php");

}

if (isset($_POST['disable_mfa'])) {

    // Required for this account by its own flag or by the global MFA policy: it cannot be turned off.
    if ($session_user_config_force_mfa || secMfaEnforcementState($mysqli, $session_user_id)['applies']) {
        flash_alert("Multi-Factor authentication cannot be disabled for your account", 'error');
        redirect();
    }

    validateCSRFToken($_POST['csrf_token']);

    // MSP-WEB-3: turning off the second factor needs the password again (it was a one-click GET link before).
    if (!secReauthPassword($mysqli, (int) $session_user_id, (string) ($_POST['current_password'] ?? ''))) {
        flash_alert('Current password is incorrect', 'error');
        redirect();
    }

    mysqli_query($mysqli,"UPDATE users SET user_token = '' WHERE user_id = $session_user_id");
    secTrustMarkersClear((int) $session_user_id);   // round 7: a second-factor reset ends "trusted address"
    secRecoveryCodesDelete($mysqli, $session_user_id);
    secAudit('auth.mfa_disabled', $session_user_id, 'user', $session_user_id, 'success', "$session_name turned off MFA");

    // API tokens minted under the old second factor are revoked too (nightly MSP-4)
    mysqli_query($mysqli, "DELETE FROM api_tokens WHERE token_user_id = $session_user_id");

    // Delete any existing MFA tokens - these browsers should be re-validated
    mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $session_user_id");

    // Sanitize Config Vars from get_settings.php and Session Vars from check_login.php
    $config_mail_from_name = sanitizeInput($config_mail_from_name);
    $config_mail_from_email = sanitizeInput($config_mail_from_email);
    $config_app_name = sanitizeInput($config_app_name);

    // Email notification
    if (!empty($config_smtp_host)) {
        $subject = "$config_app_name account update confirmation for $session_name";
        $body = "Hi $session_name, <br><br>Your $config_app_name account has been updated, details below: <br><br> <b>2FA was disabled.</b> <br><br> If you did not perform this change, contact your $config_app_name administrator immediately. <br><br>Thanks, <br>RivetMSP<br>$session_company_name";

        $data = [
            [
                'from' => $config_mail_from_email,
                'from_name' => $config_mail_from_name,
                'recipient' => $session_email,
                'recipient_name' => $session_name,
                'subject' => $subject,
                'body' => $body
            ]
            ];
        $mail = addToMailQueue($data);
    }

    logAction("User Account", "Edit", "$session_name disabled MFA on their account");

    flash_alert("Multi-Factor authentication disabled", 'error');

    redirect();

}

// New set of recovery codes (the old ones stop working). The password is asked again.
if (isset($_POST['regenerate_recovery_codes'])) {

    validateCSRFToken($_POST['csrf_token']);

    $own = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_password, user_token FROM users WHERE user_id = $session_user_id"));
    if (!$own || !secReauthPassword($mysqli, (int) $session_user_id, (string) ($_POST['current_password'] ?? ''))) {   // MSP-DS-140
        flash_alert('Current password is incorrect', 'error');
        redirect('user_security.php');
    }
    if (empty($own['user_token'])) {
        flash_alert('Turn on two-factor authentication first; recovery codes belong to it.', 'error');
        redirect('user_security.php');
    }

    $_SESSION['new_recovery_codes'] = secRecoveryCodesGenerate($mysqli, $session_user_id);
    logAction("User Account", "Edit", "$session_name regenerated their MFA recovery codes");
    secAudit('auth.recovery_codes_generated', $session_user_id, 'user', $session_user_id, 'regenerated', "$session_name regenerated their MFA recovery codes");

    redirect('user_security.php');
}

// Active sessions: sign out one other browser
if (isset($_POST['revoke_session'])) {

    validateCSRFToken($_POST['csrf_token']);

    $row_id = intval($_POST['session_row_id'] ?? 0);
    if ($row_id === intval($_SESSION['sec_row'] ?? 0)) {
        flash_alert('That is this browser. Use Sign out to end it.', 'error');
        redirect('user_security.php');
    }
    if (secSessionRevoke($mysqli, $session_user_id, $row_id, 'revoked_by_user')) {
        logAction("User Account", "Edit", "$session_name signed out one of their sessions");
        secAudit('auth.session_revoked', $session_user_id, 'user', $session_user_id, 'success', "$session_name signed out session #$row_id");
        flash_alert('Session signed out');
    }
    redirect('user_security.php');
}

// Active sessions: sign out everywhere, this browser included
if (isset($_POST['sign_out_everywhere'])) {

    validateCSRFToken($_POST['csrf_token']);

    $ended = secSessionRevokeAll($mysqli, $session_user_id, null, 'sign_out_everywhere');
    mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $session_user_id");
    // MSP-DS-142: mobile API bearer tokens never expire, so "sign out everywhere" has to revoke them too.
    mysqli_query($mysqli, "DELETE FROM api_tokens WHERE token_user_id = $session_user_id");
    // MSP-DS-140: and registered passkeys: an intruder's passkey must not survive "sign out everywhere".
    secPasskeysRevoke($mysqli, (int) $session_user_id);
    logAction("User Account", "Edit", "$session_name signed out of every session ($ended)");
    secAudit('auth.sign_out_everywhere', $session_user_id, 'user', $session_user_id, 'success', "$session_name signed out of every session", ['sessions' => $ended]);

    $_SESSION['force_logout'] = time(); redirect('post.php?logout');   // one-time flag, no token in the URL (secLogoutAuthorized)
}

if (isset($_POST['revoke_your_2fa_remember_tokens'])) {

    validateCSRFToken($_POST['csrf_token']);

    // Delete tokens
    mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $session_user_id");

    logAction("User Account", "Edit", "$session_name revoked all their remember-me tokens");

    flash_alert("Remember me tokens revoked", 'error');

    redirect();

}

if (isset($_POST['save_user_color'])) {
    validateCSRFToken($_POST['csrf_token']);

    $color = sanitizeInput($_POST['user_color']);
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        $color = '#3498db';
    }

    mysqli_query($mysqli, "UPDATE users SET user_color = '$color' WHERE user_id = $session_user_id");

    logAction("User Account", "Edit", "$session_name updated their calendar color");
    flash_alert("Calendar color saved.");
    redirect();
}

// MSP-DS-75: the GET delete_passkey handler was removed; passkeys are removed through agent/user/passkey_delete.php, which re-checks the password.

require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/firebase.php';

if (isset($_POST['test_push_notification'])) {
    validateCSRFToken($_POST['csrf_token']);

    $sent = false;
    $sql_tokens = mysqli_query($mysqli, "SELECT token_fcm_token FROM api_tokens WHERE token_user_id = $session_user_id AND token_fcm_token IS NOT NULL");
    while ($tok = mysqli_fetch_assoc($sql_tokens)) {
        if (firebase_send_push($tok['token_fcm_token'], 'RivetMSP Test', 'Push notifications are working!', ['type' => 'test'])) {
            $sent = true;
        }
    }

    if ($sent) {
        flash_alert('<i class="fas fa-bell me-2"></i>Test push notification sent to your registered devices.');
    } else {
        flash_alert('No registered devices found, or push delivery failed. Make sure the app is logged in with push enabled.', 'error');
    }

    redirect();
}

if (isset($_POST['save_my_push_categories'])) {
    validateCSRFToken($_POST['csrf_token']);

    $valid_keys = array_keys(push_notification_categories());
    $selected   = array_values(array_intersect($_POST['push_categories'] ?? [], $valid_keys));
    $json_esc   = mysqli_real_escape_string($mysqli, json_encode($selected));

    mysqli_query($mysqli, "UPDATE user_settings SET user_config_push_types = '$json_esc' WHERE user_id = $session_user_id");

    flash_alert('Push notification preferences updated.');
    redirect();
}

if (isset($_POST['save_my_inapp_categories'])) {
    validateCSRFToken($_POST['csrf_token']);

    // A switch that is on posts its key; every mutable category that did not post is muted. Locked categories are never stored.
    $posted = $_POST['inapp_categories'] ?? [];
    $enabled = is_array($posted) ? array_filter($posted, 'is_string') : [];
    $muted = array_values(array_diff(inapp_mutable_category_keys(), $enabled));
    $muted_sql = $muted ? "'" . mysqli_real_escape_string($mysqli, json_encode($muted)) . "'" : "NULL";

    mysqli_query($mysqli, "INSERT INTO user_settings SET user_id = $session_user_id, user_config_inapp_muted_types = $muted_sql
        ON DUPLICATE KEY UPDATE user_config_inapp_muted_types = $muted_sql");

    logAction('User Account', 'Edit', "$session_name updated in-app notification preferences" . ($muted ? ' (muted: ' . implode(', ', $muted) . ')' : ' (all on)'));

    flash_alert('In-app notification preferences updated.');
    redirect();
}
