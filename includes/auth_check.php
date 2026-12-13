<?php

require_once __DIR__ . '/security_policy.php';
require_once __DIR__ . '/security_sessions.php';

// Idle timeout, absolute lifetime and revocation (Admin > Settings > Security, Account > Security > Active sessions).
// A session that fails is emptied here, so the code below sends it to the sign-in page (or restores it from a valid remember-me cookie).
if (isset($mysqli) && !empty($_SESSION['logged'])) {
    secSessionEnforce($mysqli);
}

// Check user is logged in with a valid session
if (!isset($_SESSION['logged']) || !$_SESSION['logged']) {

    // Auto-restore session via remember-me cookie so internet outages don't force re-login
    if (!empty($_COOKIE['rememberme']) && is_string($_COOKIE['rememberme']) && isset($mysqli)) {
        $rm_settings = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT config_login_remember_me_expire FROM settings WHERE company_id = 1 LIMIT 1"));
        $rm_expire   = max(1, intval($rm_settings['config_login_remember_me_expire'] ?? 3));

        // MSP-AUTH-9: the token is rotated by ONE conditional UPDATE (only the request that changed the row gets a session and the new cookie);
        // an already-rotated value inside a short grace window is the browser's own parallel request, later it is a replay: all of the
        // account's remember-me tokens are revoked and the event is logged and audited. A cookie never stands in for the second factor of
        // an administrator or vault user (unless the setting allows it); the original issue time is kept, so use never extends the expiry.
        require_once __DIR__ . '/redis_guards.php';
        $rm = secRememberMeClaim($mysqli, $_COOKIE['rememberme'], $rm_expire);

        if ($rm['uid'] > 0) {
            $_SESSION['user_id']    = $rm['uid'];
            $_SESSION['logged']     = true;
            $_SESSION['csrf_token'] = randomString(32);
            session_regenerate_id(true);
            secSessionStart($mysqli, $rm['uid']);
            if (!empty($rm['new_hash']) && !empty($_SESSION['sec_row'])) {
                secRememberMeNoteSession($mysqli, (int) $rm['uid'], (string) ($rm['created'] ?? ''), (string) $rm['new_hash'], (int) $_SESSION['sec_row']);   // round 6: lets a later recovery of an older value see that this response arrived
            }
            if ($rm['new_token'] !== null) {
                setcookie('rememberme', $rm['new_token'], time() + 86400 * $rm_expire, '/', null, true, true);
            }
            if ($rm['event'] === 'recovered') {
                // round 3: a lost rotation response is exchanged for ONE fresh token, and it is visible in the activity log
                $session_user_id = (int) $rm['uid'];
                $session_ip = sanitizeInput(getIP());
                $session_user_agent = sanitizeInput($_SERVER['HTTP_USER_AGENT'] ?? '');
                logAction('Login', 'Remember-me Recovered', 'A remember-me cookie whose rotated replacement never arrived was exchanged for a fresh one (at most 3 times per value; the replacement token is retired)', 0, (int) $rm['uid']);
            }
        } elseif ($rm['event'] === 'reuse') {
            $session_user_id = (int) $rm['reuse_uid'];   // logAction() attributes the row to the account whose cookie was replayed
            // this file runs before the address and User-Agent are set for the request: set them, so the always-on activity log shows WHO replayed the cookie
            $session_ip = sanitizeInput(getIP());
            $session_user_agent = sanitizeInput($_SERVER['HTTP_USER_AGENT'] ?? '');
            $rm_scoped = !empty($rm['scoped']);   // round 7: a replaced (displaced) token was presented: only that device's lineage was revoked
            logAction('Login', 'Remember-me Reuse', $rm_scoped ? 'A remember-me cookie that a recovery had replaced was presented again; the replacement token and its sessions were revoked (the account\'s other devices are unaffected)' : 'A remember-me cookie that was already used was presented again; all remember-me tokens and sessions of this account were revoked', 0, (int) $rm['reuse_uid']);
            secAudit('auth.remember_me_reuse', (int) $rm['reuse_uid'], 'user', (int) $rm['reuse_uid'], 'failure', $rm_scoped ? 'A replaced remember-me cookie was presented; that device\'s remember-me lineage and its sessions were revoked' : 'A used remember-me cookie was replayed; the account\'s remember-me tokens and sessions were revoked', ['ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? '')]);
            setcookie('rememberme', '', time() - 3600, '/', null, true, true);
        } elseif ($rm['event'] === 'refused_grace' && rivetLogOnce('rememberme-refused:' . hash('sha256', $_COOKIE['rememberme']), 600)) {
            // round 4: a rotated value presented from another client inside the grace window, or after a sign-out, is refused without revoking anything, but it leaves a trace (one row per value per 10 minutes)
            $session_user_id = (int) ($rm['hint_uid'] ?? 0);   // round 6: attributed to the account the value belonged to (when known), so the owner's activity view shows it
            $session_ip = sanitizeInput(getIP());
            $session_user_agent = sanitizeInput($_SERVER['HTTP_USER_AGENT'] ?? '');
            logAction('Login', 'Remember-me Refused', 'A rotated, replaced or signed-out remember-me cookie was presented again and refused (nothing was revoked)', 0, (int) ($rm['hint_uid'] ?? 0));
            $session_user_id = 0;
            if (!empty($rm['clear'])) {
                setcookie('rememberme', '', time() - 3600, '/', null, true, true);   // round 6: a value that can never be exchanged again is removed from the browser (no more claim queries or rows)
            }
        } elseif ($rm['event'] === 'refused_grace' && !empty($rm['clear'])) {
            setcookie('rememberme', '', time() - 3600, '/', null, true, true);
        } elseif ($rm['event'] === 'none') {
            setcookie('rememberme', '', time() - 3600, '/', null, true, true);
        }
    }

    if (!isset($_SESSION['logged']) || !$_SESSION['logged']) {
        if ($_SERVER["REQUEST_URI"] == "/") {
            header("Location: /login.php");
        } else {
            header("Location: /login.php?last_visited=" . base64_encode($_SERVER["REQUEST_URI"]));
        }
        exit;
    }
}
