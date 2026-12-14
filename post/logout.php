<?php

/*
 * ITFlow - Logout
 */

if (isset($_GET['logout']) || isset($_POST['logout'])) {

    // MSP-AUTH-14: a logout needs the session's CSRF token (POST from the Sign out button, or a server-built link that carries it); a bare GET shows a confirm page
    require_once __DIR__ . '/../includes/security_sessions.php';
    if (!secLogoutAuthorized()) {
        secLogoutConfirmPage();
    }

    // Logging
    logAction("Logout", "Success", "$session_name logged out");
    
    mysqli_query($mysqli, "UPDATE users SET user_php_session = '' WHERE user_id = $session_user_id");

    // "Stay signed in" leaves a rememberme cookie + remember_tokens row that
    // includes/auth_check.php uses to silently re-establish a full session -
    // without this, logging out wouldn't actually end the session.
    if (!empty($_COOKIE['rememberme'])) {
        if (is_string($_COOKIE['rememberme'])) {
            secRememberMeSignOut($mysqli, $_COOKIE['rememberme'], (int) $session_user_id);   // round 4: also the chain's "used" markers, so an older rotated value cannot bring the session back
        }
        setcookie('rememberme', '', time() - 3600, '/', null, true, true);
        unset($_COOKIE['rememberme']);
    }

    // Mark this browser's Active sessions row as ended (the row is kept for the history until the nightly purge).
    if (!empty($_SESSION['sec_row'])) {
        $sec_row_id = intval($_SESSION['sec_row']);
        @mysqli_query($mysqli, "UPDATE user_sessions SET session_revoked_at = NOW(), session_revoked_reason = 'signed_out' WHERE session_row_id = $sec_row_id AND session_revoked_at IS NULL");
    }

    setcookie("PHPSESSID", '', time() - 3600, "/");
    unset($_COOKIE['PHPSESSID']);

    setcookie("user_encryption_session_key", '', time() - 3600, "/");
    unset($_COOKIE['user_encryption_session_key']);

    // MSP-DS-97: the long-lived passkey vault-key cookie goes too (a shared browser must not keep the unwrap key after Logout).
    clearPasskeyEncKeyCookie();

    setcookie("user_extension_key", '', time() - 3600, "/");
    unset($_COOKIE['user_extension_key']);

    session_unset();
    session_destroy();

    if ($config_login_key_required == 1) {
        header('Location: ../../login.php?key=' . $config_login_key_secret);
    } else {
        header('Location: ../../login.php');
    }
}

?>
