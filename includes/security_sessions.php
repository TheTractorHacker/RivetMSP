<?php

/*
 * Wave 1 security - sessions.
 *
 *   - idle timeout (security_settings.session_idle_minutes, default 8 h) and absolute lifetime (settings.config_login_session_lifetime,
 *     default 7 days, floor 60 minutes, cap 90 days) enforced on the server, per request, from includes/auth_check.php
 *   - session.use_strict_mode, HttpOnly and (on HTTPS) Secure cookies, SameSite=Lax session cookie
 *   - user_sessions: one row per signed-in browser (sha256 of the session id, IP, user agent, created, last seen), listed on the
 *     profile page, revocable one by one, all at once, and on every password change. A revoked session is signed out on its next request.
 *
 * Requests that are only a background poll (an EventSource stream, or an XHR sent with ?_bg=1 / X-Rivet-Background: 1) never extend
 * the idle timer, so a tab left open does not keep a session alive for ever.
 */

if (!function_exists('secSessionLimits')) {

    /** Absolute lifetime in seconds from settings.config_login_session_lifetime (minutes): default 7 days, floor 1 hour, cap 90 days. */
    function secSessionAbsoluteSeconds(?mysqli $mysqli = null): int
    {
        $minutes = 10080;
        $mysqli ??= $GLOBALS['mysqli'] ?? null;
        if ($mysqli instanceof mysqli) {
            try {
                $r = @mysqli_query($mysqli, 'SELECT config_login_session_lifetime FROM settings WHERE company_id = 1 LIMIT 1');
                $row = $r ? mysqli_fetch_assoc($r) : null;
                if ($row && (int) $row['config_login_session_lifetime'] > 0) {
                    $minutes = (int) $row['config_login_session_lifetime'];
                }
            } catch (\Throwable $e) {
                // keep the default
            }
        }

        return max(60, min(129600, $minutes)) * 60;
    }

    /** @return array{idle:int, absolute:int} seconds */
    function secSessionLimits(?mysqli $mysqli = null): array
    {
        if (!function_exists('secSettingInt')) {
            require_once __DIR__ . '/security_policy.php';
        }

        return [
            'idle'     => max(5, secSettingInt('session_idle_minutes', $mysqli)) * 60,
            'absolute' => secSessionAbsoluteSeconds($mysqli),
        ];
    }

    /**
     * Apply the session cookie / ini settings. Call BEFORE session_start(). Used by includes/session_init.php and login.php.
     */
    function secSessionIniApply(?mysqli $mysqli, bool $httpsOnly): int
    {
        $absolute = secSessionAbsoluteSeconds($mysqli);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.use_only_cookies', '1');
        if ($httpsOnly) {
            ini_set('session.cookie_secure', '1');
        }
        ini_set('session.gc_maxlifetime', (string) $absolute);
        session_set_cookie_params(['lifetime' => $absolute, 'path' => '/', 'httponly' => true, 'secure' => $httpsOnly, 'samesite' => 'Lax']);

        return $absolute;
    }

    /** Is this request a background poll that must not count as user activity? */
    function secSessionIsBackground(): bool
    {
        if (defined('RIVET_BACKGROUND_REQUEST')) {
            return true;
        }
        if (($_GET['_bg'] ?? '') === '1' || ($_SERVER['HTTP_X_RIVET_BACKGROUND'] ?? '') === '1') {
            return true;
        }

        return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/event-stream');
    }

    /** sha256 of the current session id - the only form of it that is stored. */
    function secSessionHash(?string $id = null): string
    {
        return hash('sha256', $id ?? session_id());
    }

    /**
     * Make sure the current browser session has a user_sessions row, keep it current, and report whether it is still allowed.
     * False = the row was revoked (sign-out everywhere, password change, revoke from the profile page).
     * Fails open when the table is missing (before the database update runs).
     */
    function secSessionTrack(mysqli $mysqli, int $userId, bool $touch = true): bool
    {
        $hash  = secSessionHash();
        $rowId = (int) ($_SESSION['sec_row'] ?? 0);
        try {
            if ($rowId > 0) {
                $res = @mysqli_query($mysqli, "SELECT session_user_id, session_hash, session_revoked_at FROM user_sessions WHERE session_row_id = $rowId");
                if ($res === false) {
                    return true; // table missing
                }
                $r = mysqli_fetch_assoc($res);
                if ($r && (int) $r['session_user_id'] === $userId) {
                    if ($r['session_revoked_at'] !== null) {
                        return false;
                    }
                    if (!hash_equals((string) $r['session_hash'], $hash)) {
                        // the session id was rotated (session_regenerate_id): follow it
                        mysqli_query($mysqli, "UPDATE user_sessions SET session_hash = '$hash' WHERE session_row_id = $rowId");
                    }
                    if (!empty($_SESSION['rm_pending_seen']) && is_array($_SESSION['rm_pending_seen']) && (string) ($_SESSION['rm_pending_seen']['req'] ?? '') !== (string) ($_SERVER['REQUEST_TIME_FLOAT'] ?? '0')) {
                        // Round 7: a later request of a session that a remember-me rotation/recovery minted: its token's response arrived. Unthrottled marker 'used:<time>:seen:<token hash>'.
                        $ps = $_SESSION['rm_pending_seen'];
                        unset($_SESSION['rm_pending_seen']);
                        if (preg_match('/^[0-9a-f]{64}$/', (string) ($ps['hash'] ?? '')) && (int) ($ps['uid'] ?? 0) === $userId) {
                            $sm = mysqli_real_escape_string($mysqli, 'used:' . time() . ':seen:' . $ps['hash']);
                            $sc = mysqli_real_escape_string($mysqli, (string) ($ps['created'] ?? ''));
                            @mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$sm', remember_token_user_id = $userId, remember_token_created_at = '$sc'");
                        }
                    }
                    // Round 8: the COOKIE is the proof of receipt, not the session that minted it. After a multi-tab restore the browser may keep a different session than the one the
                    // rotation created (which then never makes a second request); any logged-in request that presents a live token which is the successor in a 'succ' marker writes the
                    // 'seen' marker for it (checked once per session, only for a token that has none yet).
                    if (empty($_SESSION['rm_cookie_seen']) && !empty($_COOKIE['rememberme']) && is_string($_COOKIE['rememberme'])) {
                        $_SESSION['rm_cookie_seen'] = 1;
                        $ch = mysqli_real_escape_string($mysqli, hash('sha256', $_COOKIE['rememberme']));
                        $live = mysqli_fetch_row(@mysqli_query($mysqli, "SELECT remember_token_created_at FROM remember_tokens WHERE remember_token_user_id = $userId AND remember_token_token = '$ch' LIMIT 1") ?: null);
                        if ($live) {
                            $is_succ = mysqli_fetch_row(@mysqli_query($mysqli, "SELECT 1 FROM remember_tokens WHERE remember_token_user_id = $userId AND remember_token_token LIKE 'used:%:succ:$ch:%' LIMIT 1") ?: null);
                            $has_seen = mysqli_fetch_row(@mysqli_query($mysqli, "SELECT 1 FROM remember_tokens WHERE remember_token_user_id = $userId AND remember_token_token LIKE 'used:%:seen:$ch' LIMIT 1") ?: null);
                            if ($is_succ && !$has_seen) {
                                $sm = mysqli_real_escape_string($mysqli, 'used:' . time() . ':seen:' . hash('sha256', $_COOKIE['rememberme']));
                                $sc = mysqli_real_escape_string($mysqli, (string) $live[0]);
                                @mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$sm', remember_token_user_id = $userId, remember_token_created_at = '$sc'");
                            }
                        }
                    }
                    $seen = (int) ($_SESSION['sec_seen_db'] ?? 0);
                    if ($touch && time() - $seen >= 60) {
                        mysqli_query($mysqli, "UPDATE user_sessions SET session_last_seen_at = NOW() WHERE session_row_id = $rowId");
                        $_SESSION['sec_seen_db'] = time();
                    }

                    return true;
                }
                // MSP-DS-169: a session that already had a row must not come back to life when that row is gone (purged) or
                // belongs to someone else; the only safe answer is to end it (sign in again registers a fresh row).
                return false;
            }

            secSessionRegister($mysqli, $userId);

            return true;
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** Create the user_sessions row for the current session; returns its id (0 when the table is missing). */
    function secSessionRegister(mysqli $mysqli, int $userId): int
    {
        $hash = secSessionHash();
        $ip   = mysqli_real_escape_string($mysqli, substr((string) (function_exists('getIP') ? getIP() : ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 64));
        $ua   = mysqli_real_escape_string($mysqli, substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255));
        $ok   = @mysqli_query(
            $mysqli,
            "INSERT INTO user_sessions (session_user_id, session_hash, session_ip, session_user_agent)
             VALUES ($userId, '$hash', '$ip', '$ua')
             ON DUPLICATE KEY UPDATE session_user_id = VALUES(session_user_id), session_last_seen_at = NOW(), session_revoked_at = NULL, session_revoked_reason = NULL"
        );
        if (!$ok) {
            return 0;
        }
        $r = mysqli_fetch_row(mysqli_query($mysqli, "SELECT session_row_id FROM user_sessions WHERE session_hash = '$hash'"));
        $id = (int) ($r[0] ?? 0);
        $_SESSION['sec_row']     = $id;
        $_SESSION['sec_seen_db'] = time();

        return $id;
    }

    /** Start the clocks for a session that has just been signed in (login.php, remember-me restore). */
    function secSessionStart(mysqli $mysqli, int $userId): void
    {
        $_SESSION['sec_created'] = time();
        $_SESSION['sec_last']    = time();
        $_SESSION['vault_stepup_at'] = time();
        unset($_SESSION['sec_row']);
        secSessionRegister($mysqli, $userId);
    }

    /**
     * Per-request check for a signed-in session: idle timeout, absolute lifetime, revocation. On failure the session is emptied
     * (not destroyed, so a valid remember-me cookie can still restore it) and false is returned.
     */
    function secSessionEnforce(mysqli $mysqli, ?int $now = null): bool
    {
        if (empty($_SESSION['logged'])) {
            return true;
        }
        $now ??= time();
        $lim = secSessionLimits($mysqli);
        if (!isset($_SESSION['sec_created'])) {
            // a session that predates this feature: its clocks start now
            $_SESSION['sec_created'] = $now;
            $_SESSION['sec_last']    = $now;
        }
        $reason = null;
        if ($now - (int) ($_SESSION['sec_last'] ?? $now) > $lim['idle']) {
            $reason = 'idle';
        } elseif ($now - (int) $_SESSION['sec_created'] > $lim['absolute']) {
            $reason = 'absolute';
        } elseif (!secSessionTrack($mysqli, (int) ($_SESSION['user_id'] ?? 0), !secSessionIsBackground())) {
            $reason = 'revoked';
        }
        if ($reason !== null) {
            secSessionEnd($mysqli, $reason);

            return false;
        }
        if (!secSessionIsBackground()) {
            $_SESSION['sec_last'] = $now;
        }

        return true;
    }

    /** End the current session: mark its row, empty the session, rotate the id, drop the vault-key cookie. */
    function secSessionEnd(mysqli $mysqli, string $reason): void
    {
        $rowId = (int) ($_SESSION['sec_row'] ?? 0);
        if ($rowId > 0) {
            $why = mysqli_real_escape_string($mysqli, substr($reason, 0, 40));
            @mysqli_query($mysqli, "UPDATE user_sessions SET session_revoked_at = COALESCE(session_revoked_at, NOW()), session_revoked_reason = COALESCE(session_revoked_reason, '$why') WHERE session_row_id = $rowId");
        }
        $notice = ['idle' => 'You were signed out after a period of inactivity.', 'absolute' => 'Your session reached its maximum length. Please sign in again.', 'revoked' => 'This session was signed out from another place.'][$reason] ?? '';
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        if ($notice !== '') {
            $_SESSION['login_notice'] = $notice;
        }
        if (!headers_sent()) {
            setcookie('user_encryption_session_key', '', time() - 3600, '/');
        }
        unset($_COOKIE['user_encryption_session_key']);
        if (function_exists('clearPasskeyEncKeyCookie')) {
            clearPasskeyEncKeyCookie();   // MSP-DS-97
        }
    }

    /** Revoke one of the user's own sessions. True if a live row was revoked. */
    function secSessionRevoke(mysqli $mysqli, int $userId, int $rowId, string $reason = 'revoked'): bool
    {
        $why = mysqli_real_escape_string($mysqli, substr($reason, 0, 40));
        mysqli_query($mysqli, "UPDATE user_sessions SET session_revoked_at = NOW(), session_revoked_reason = '$why' WHERE session_row_id = $rowId AND session_user_id = $userId AND session_revoked_at IS NULL");

        return mysqli_affected_rows($mysqli) > 0;
    }

    /** Revoke every live session of the user, optionally keeping one row (the current browser). Returns how many were revoked. */
    function secSessionRevokeAll(mysqli $mysqli, int $userId, ?int $exceptRowId = null, string $reason = 'revoked'): int
    {
        $why    = mysqli_real_escape_string($mysqli, substr($reason, 0, 40));
        $except = $exceptRowId !== null && $exceptRowId > 0 ? " AND session_row_id <> $exceptRowId" : '';
        @mysqli_query($mysqli, "UPDATE user_sessions SET session_revoked_at = NOW(), session_revoked_reason = '$why' WHERE session_user_id = $userId AND session_revoked_at IS NULL$except");

        return max(0, mysqli_affected_rows($mysqli));
    }

    /**
     * MSP-AUTH-14: a logout is a state change, so it needs the session's CSRF token: a POST carrying csrf_token (the Sign out button), or a GET
     * that carries it (links the server builds itself, e.g. post.php?logout&csrf_token=...). A bare GET (a cross-site image or link) is not enough.
     */
    function secLogoutAuthorized(): bool
    {
        // Round 3: a logout the SERVER decided on (a password or e-mail change, a revoked session) sets a one-time flag in the session and redirects to
        // ?logout; the flag is consumed here, lives 60 seconds, and nothing secret is put in a URL (it used to be the CSRF token in the query string).
        if (isset($_SESSION['force_logout'])) {
            $fresh = time() - (int) $_SESSION['force_logout'] <= 60;
            unset($_SESSION['force_logout']);
            if ($fresh) {
                return true;
            }
        }
        $t = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? ($_POST['csrf_token'] ?? null) : ($_GET['csrf_token'] ?? null);

        return is_string($t) && is_string($_SESSION['csrf_token'] ?? null) && $_SESSION['csrf_token'] !== '' && hash_equals($_SESSION['csrf_token'], $t);
    }

    /** MSP-AUTH-14: what a bare GET .../post.php?logout gets: a confirm page whose button POSTs the logout with the token. Ends the request. */
    function secLogoutConfirmPage(): void
    {
        if (empty($_SESSION['csrf_token'])) {
            header('Location: /login.php');   // no session to end
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: DENY');
        $action = htmlspecialchars((string) ($_SERVER['SCRIPT_NAME'] ?? ''), ENT_QUOTES);
        $tok = htmlspecialchars((string) $_SESSION['csrf_token'], ENT_QUOTES);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Sign out</title>'
            . '<link rel="stylesheet" href="/plugins/tabler/css/tabler.min.css"></head><body class="d-flex flex-column"><div class="page page-center min-vh-100"><div class="container container-tight py-4"><div class="card card-md"><div class="card-body text-center">'
            . '<div class="h3 mb-3">Sign out?</div><form method="post" action="' . $action . '"><input type="hidden" name="csrf_token" value="' . $tok . '">'
            . '<button type="submit" name="logout" value="1" class="btn btn-primary">Sign out</button></form></div></div></div></div></body></html>';
        exit;
    }

    /** Seconds after a remember-me rotation during which the OLD cookie is still honoured (the browser's other in-flight requests). */
    define('SEC_REMEMBER_GRACE_SECONDS', 10);
    /**
     * Seconds during which the SAME client (address /64 + User-Agent) that rotated a cookie may present the old value again, ONCE: the rotated cookie never
     * reached it (dropped connection). Round 4: back to an hour (five minutes turned an ordinary lost response plus a later return into a full "theft" revoke
     * of every session of the account). The old value still cannot become an unlimited supply of tokens: a recovery REPLACES the chain's live token (exactly
     * one stays live), is refused once the chain has been signed out (no live token left), and logout also deletes the chain's "used" markers.
     */
    define('SEC_REMEMBER_RECOVER_SECONDS', 3600);

    /** MSP-AUTH-9 (round 2): a short fingerprint of the calling client (address, IPv6 reduced to its /64, plus User-Agent), stored in the "used" marker. */
    function secRememberClientFingerprint(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (function_exists('getIP')) {
            $ip = (string) getIP();
        }
        if (strpos($ip, ':') !== false && ($bin = @inet_pton($ip)) !== false && strlen($bin) === 16) {
            $ip = bin2hex(substr($bin, 0, 8));
        }

        return substr(hash('sha256', $ip . '|' . (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
    }

    /**
     * Round 4: sign-out of one remember-me chain: deletes the live token row for $cookieRaw AND the chain's "used:" markers, so an older rotated value can no
     * longer be recovered into a fresh token after the user signed out.
     * Round 6: $sessionUserId (the user who is signing out) bounds the action: a cookie value that belongs to ANOTHER user is ignored (a signed-in account could
     * otherwise post somebody else's old cookie value to its own logout and delete that user's live tokens), and only THIS lineage's markers are deleted (walked
     * back through the "succ" markers from the live token), never another device's markers that share the issue second; the issue-second sweep remains only for
     * markers that no successor marker links (rotated before round 5).
     */
    function secRememberMeSignOut(mysqli $mysqli, string $cookieRaw, ?int $sessionUserId = null): void
    {
        $esc = mysqli_real_escape_string($mysqli, hash('sha256', $cookieRaw));
        $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT remember_token_user_id, remember_token_created_at FROM remember_tokens WHERE remember_token_token = '$esc' LIMIT 1"));
        if ($row) {
            $uid = (int) $row['remember_token_user_id'];
            if ($sessionUserId !== null && $uid !== $sessionUserId) {
                return;
            }
            mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_token = '$esc'");
            mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token LIKE 'used:%:sess:%:$esc'");
            // this lineage: walk back from the live hash through its "succ" markers to every predecessor and delete the predecessors' markers
            $cur = $esc;
            $seen = [];
            for ($i = 0; $i < 12 && $cur !== '' && !isset($seen[$cur]); $i++) {
                $seen[$cur] = true;
                $prev = '';
                $mr = mysqli_query($mysqli, "SELECT remember_token_token FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token LIKE 'used:%:succ:$cur:%' ORDER BY remember_token_id DESC LIMIT 5");
                while ($mr && ($m = mysqli_fetch_row($mr))) {
                    $p = explode(':', (string) $m[0]);
                    if ($prev === '' && count($p) >= 5 && $p[2] === 'succ' && $p[3] === $cur && preg_match('/^[0-9a-f]{64}$/', $p[4])) {
                        $prev = $p[4];
                    }
                }
                if ($prev !== '') {
                    mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token LIKE 'used:%:$prev'");
                    mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token LIKE 'used:%:displaced:$prev'");
                }
                $cur = $prev;
            }
            // markers of this issue time that no successor marker links (rotated before round 5): the old issue-second sweep
            $cr  = mysqli_real_escape_string($mysqli, (string) $row['remember_token_created_at']);
            $mk = mysqli_query($mysqli, "SELECT remember_token_id, remember_token_token FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_created_at = '$cr' AND remember_token_token LIKE 'used:%'");
            $rows = [];
            $linked = [];
            while ($mk && ($m = mysqli_fetch_row($mk))) {
                $p = explode(':', (string) $m[1]);
                $last = (string) end($p);
                $rows[] = [(int) $m[0], $p, $last];
                if (count($p) >= 5 && $p[2] === 'succ') {
                    $linked[$p[4]] = true;   // a predecessor that a successor marker points at belongs to a (possibly other) linked lineage
                    $linked[$p[3]] = true;
                }
            }
            foreach ($rows as [$mid, $p, $last]) {
                if (!isset($linked[$last]) && !(count($p) >= 5 && $p[2] === 'succ')) {
                    mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_id = $mid");
                }
            }

            return;
        }
        // Round 5: the browser signs out holding a ROTATED-AWAY value (the rotation response was lost and a grace request gave it a session). That value is a "used:"
        // marker now: follow its successor markers to the chain's live token(s) and delete them, then the value's own markers, so the stale cookie cannot be recovered
        // after Sign out. Only the markers of THIS cookie lineage are followed, never another device's tokens that share the issue second.
        $cur = $esc;
        $seen = [];
        for ($i = 0; $i < 8 && $cur !== '' && !isset($seen[$cur]); $i++) {
            $seen[$cur] = true;
            $next = '';
            $uid = 0;
            $mr = mysqli_query($mysqli, "SELECT remember_token_user_id, remember_token_token FROM remember_tokens WHERE remember_token_token LIKE 'used:%:$cur' ORDER BY remember_token_id ASC LIMIT 20");
            while ($mr && ($m = mysqli_fetch_row($mr))) {
                $uid = (int) $m[0];
                $p = explode(':', (string) $m[1]);
                if (count($p) >= 5 && $p[2] === 'succ' && preg_match('/^[0-9a-f]{64}$/', $p[3])) {
                    $next = $p[3];   // the latest successor wins (ORDER BY id ASC)
                }
            }
            if ($uid > 0 && $sessionUserId !== null && $uid !== $sessionUserId) {
                return;   // round 6: somebody else's chain
            }
            if ($uid > 0) {
                mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token LIKE 'used:%:$cur'");
            }
            if ($next !== '') {
                $n = mysqli_real_escape_string($mysqli, $next);
                mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token = '$n'");
            }
            $cur = $next !== '' ? mysqli_real_escape_string($mysqli, $next) : '';
        }
    }

    /**
     * Round 6: remember which browser session was minted with a rotated/recovered token (a "used:<time>:sess:<session row>:<token hash>" marker with the chain's issue
     * time), so a later recovery of an OLDER value can tell that the response did arrive (the session has made requests since). Best effort; called by auth_check.php.
     */
    function secRememberMeNoteSession(mysqli $mysqli, int $userId, string $created, string $tokenHash, int $sessionRow): void
    {
        if ($userId <= 0 || $sessionRow <= 0 || !preg_match('/^[0-9a-f]{64}$/', $tokenHash) || $created === '') {
            return;
        }
        $m = mysqli_real_escape_string($mysqli, 'used:' . time() . ':sess:' . $sessionRow . ':' . $tokenHash);
        $c = mysqli_real_escape_string($mysqli, $created);
        @mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$m', remember_token_user_id = $userId, remember_token_created_at = '$c'");
        // Round 7: the session's SECOND request is the proof that the response (cookie included) reached the browser; secSessionTrack() writes it down at once (the
        // session_last_seen_at column is only touched every 60 s and could not tell).
        if (isset($_SESSION) && is_array($_SESSION)) {
            $_SESSION['rm_pending_seen'] = ['uid' => $userId, 'created' => $created, 'hash' => $tokenHash, 'req' => (string) ($_SERVER['REQUEST_TIME_FLOAT'] ?? '0')];
        }
    }

    /**
     * Does this raw remember-me cookie belong to a live (unexpired, not rotated away) token of one of these users? Read only: nothing is rotated or claimed.
     * Used by the sign-in form (MFA skip, and the trusted-client exemption from the account-wide failure ceiling).
     * @param int[] $userIds
     */
    function secRememberMeValidFor(mysqli $mysqli, array $userIds, string $cookieRaw, int $expireDays): bool
    {
        $ids = array_values(array_filter(array_map('intval', $userIds), static fn ($i) => $i > 0));
        if ($ids === [] || $cookieRaw === '') {
            return false;
        }
        $hash = mysqli_real_escape_string($mysqli, hash('sha256', $cookieRaw));
        $in   = implode(',', $ids);
        $days = max(1, $expireDays);
        $r = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id IN ($in) AND remember_token_token = '$hash' AND remember_token_created_at > (NOW() - INTERVAL $days DAY)"));

        return (int) ($r[0] ?? 0) > 0;
    }

    /**
     * MSP-AUTH-9: claim a remember-me cookie ATOMICALLY and detect reuse. The token row is rotated with one conditional UPDATE
     * (WHERE token = old); only the request that changed a row gets a session and the new cookie. The old value is kept as a "used:<time>:<hash>"
     * row (same user, original issue time, so it expires with the token). Presenting a used value
     *   - within SEC_REMEMBER_GRACE_SECONDS, from the client that rotated it (address /64 + User-Agent, kept in the marker), is the same browser's
     *     parallel request: it gets a session but no rotation and nothing is revoked;
     *   - from the same client up to SEC_REMEMBER_RECOVER_SECONDS later is a lost response (the rotated cookie never arrived): ONE fresh token
     *     (single-use: a later presentation of the same old value is reuse), nothing revoked, the caller logs it;
     *   - from ANOTHER client inside the grace window is, most likely, the same browser's parallel request over a second address (dual stack, a
     *     multi-egress proxy, iCloud Private Relay): it is refused (no session) but nothing is revoked ('refused_grace');
     *   - from another client after the grace window, or from anyone after the recovery window, is a replay of a stolen cookie: every remember-me
     *     token AND every session of the account is revoked and the event is logged and audited.
     * Returns ['uid' => int (0 = no session), 'new_token' => ?string raw cookie value to set, 'event' => 'ok'|'grace'|'recovered'|'reuse'|'refused'|'refused_grace'|'none'].
     * 'refused' = a valid token whose user may not skip the second factor (the cookie is kept and nothing is rotated, as before).
     */
    function secRememberMeClaim(mysqli $mysqli, string $cookieRaw, int $expireDays): array
    {
        $none = ['uid' => 0, 'new_token' => null, 'event' => 'none'];
        $expireDays = max(1, $expireDays);
        $fp = secRememberClientFingerprint();
        $hash = hash('sha256', $cookieRaw);
        $esc = mysqli_real_escape_string($mysqli, $hash);
        $eligible = static function (int $uid) use ($mysqli): bool {
            $r = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM users WHERE user_id = $uid AND user_status = 1 AND user_archived_at IS NULL AND user_type = 1"));
            if ((int) ($r[0] ?? 0) < 1) {
                return false;
            }
            $has_mfa = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM users WHERE user_id = $uid AND user_token IS NOT NULL AND user_token <> ''"));

            // with no password typed, a remember-me cookie never signs in an account that has two-factor unless "Allow remember-me to skip two-factor" is on
            return !((int) ($has_mfa[0] ?? 0) > 0 && secSetting('remember_me_skips_mfa', $mysqli) !== '1');
        };

        $row = mysqli_fetch_assoc(mysqli_query($mysqli, "
            SELECT rt.remember_token_id, rt.remember_token_user_id, rt.remember_token_created_at
            FROM remember_tokens rt
            INNER JOIN users u ON u.user_id = rt.remember_token_user_id
            WHERE rt.remember_token_token = '$esc'
              AND rt.remember_token_created_at > (NOW() - INTERVAL $expireDays DAY)
              AND u.user_status = 1
              AND u.user_archived_at IS NULL
              AND u.user_type = 1
            LIMIT 1"));
        if ($row) {
            $uid = (int) $row['remember_token_user_id'];
            if (!$eligible($uid)) {
                return ['uid' => 0, 'new_token' => null, 'event' => 'refused'];
            }
            $new_raw = bin2hex(random_bytes(64));
            $new_hash = mysqli_real_escape_string($mysqli, hash('sha256', $new_raw));
            // The "used" marker is written BEFORE the rotation, so a parallel request that loses the race always finds it (grace) instead of a gap
            // in which the value looks unknown. A loser leaves a duplicate marker behind, which is harmless.
            $used = mysqli_real_escape_string($mysqli, 'used:' . time() . ':' . $fp . ':' . $hash);   // time, the rotating client, the old value
            $created = mysqli_real_escape_string($mysqli, (string) $row['remember_token_created_at']);   // the original issue time: the marker expires with the token
            mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$used', remember_token_user_id = $uid, remember_token_created_at = '$created'");
            mysqli_query($mysqli, "UPDATE remember_tokens SET remember_token_token = '$new_hash' WHERE remember_token_id = " . (int) $row['remember_token_id'] . " AND remember_token_token = '$esc'");
            if (mysqli_affected_rows($mysqli) === 1) {
                // Round 5: tie the old value to the token minted from it, so a later recovery / sign-out acts on THIS lineage only (not on every row of the user with the same issue second)
                $succ = mysqli_real_escape_string($mysqli, 'used:' . time() . ':succ:' . hash('sha256', $new_raw) . ':' . $hash);
                mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$succ', remember_token_user_id = $uid, remember_token_created_at = '$created'");

                return ['uid' => $uid, 'new_token' => $new_raw, 'event' => 'ok', 'created' => (string) $row['remember_token_created_at'], 'new_hash' => hash('sha256', $new_raw)];
            }
            // another request rotated it between the SELECT and the UPDATE: this one is now a "used" value, handled below
        }

        // Every "used" marker of this value: the first one defines the time, and each carries the fingerprint of the client that used it.
        $used_res = mysqli_query($mysqli, "
            SELECT remember_token_user_id, remember_token_token, remember_token_created_at FROM remember_tokens
            WHERE remember_token_token LIKE 'used:%:$esc' AND remember_token_created_at > (NOW() - INTERVAL $expireDays DAY) ORDER BY remember_token_id ASC LIMIT 20");
        $used_row = null;
        $fps = [];
        $created_at = null;
        $recovered_at = null;   // round 3: when this old value was exchanged for a fresh token (single use)
        $recover_times = [];
        $succ_hash = null;
        $displaced = false;
        $uid_hint = 0;
        while ($used_res && ($ur = mysqli_fetch_assoc($used_res))) {
            $p = explode(':', (string) $ur['remember_token_token']);
            if (count($p) >= 4 && $p[2] === 'recover') {
                $recovered_at = $recovered_at === null ? (int) $p[1] : min($recovered_at, (int) $p[1]);
                $recover_times[] = (int) $p[1];
                continue;
            }
            if (count($p) >= 5 && $p[2] === 'succ' && preg_match('/^[0-9a-f]{64}$/', $p[3])) {
                $succ_hash = $p[3];   // the token minted from this value (the latest marker wins: ORDER BY id ASC)
                $created_at ??= (string) $ur['remember_token_created_at'];
                $uid_hint = (int) $ur['remember_token_user_id'];
                continue;
            }
            if (count($p) >= 4 && ($p[2] === 'sess' || $p[2] === 'seen')) {
                continue;   // round 6: the session row minted with a token (see secRememberMeNoteSession), never a client fingerprint
            }
            if (count($p) >= 4 && $p[2] === 'displaced') {
                $displaced = true;   // this very token was replaced by a recovery
                $uid_hint = (int) $ur['remember_token_user_id'];
                continue;
            }
            $used_row ??= $ur;
            $created_at ??= (string) $ur['remember_token_created_at'];
            if (count($p) >= 4 && preg_match('/^[0-9a-f]{16}$/', $p[2])) {
                $fps[$p[2]] = true;
            }
        }
        if (!$used_row) {
            // Round 5: a token that a recovery replaced (the real browser's own, when a holder of an older cookie exchanged it first) is told apart from an unknown one:
            // it is refused and logged (refused_grace), nothing is revoked.
            if ($displaced && $uid_hint > 0) {
                // Round 6: the token a recovery replaced is being presented, so two parties hold one lineage (the holder of an older cookie exchanged it first): that is reuse,
                // not an unknown value. Everything of the account is revoked and the event is logged and audited with the account (the owner sees it).
                // Round 7: only THIS device's lineage is cut: the token a recovery minted from the same older value and the sessions begun with it. A displaced value being
                // presented is two holders of one lineage (the usual cause is a slow response racing a recovery), not proof that the whole account is in someone else's hands,
                // so the account's other devices stay signed in. When the lineage cannot be worked out, the whole account is revoked as before (fail closed).
                $scoped = false;
                $om = mysqli_fetch_row(mysqli_query($mysqli, "SELECT remember_token_token FROM remember_tokens WHERE remember_token_user_id = $uid_hint AND remember_token_token LIKE 'used:%:succ:$esc:%' ORDER BY remember_token_id ASC LIMIT 1"));
                $op = explode(':', (string) ($om[0] ?? ''));
                if (count($op) >= 5 && preg_match('/^[0-9a-f]{64}$/', $op[4])) {
                    $old_esc = mysqli_real_escape_string($mysqli, $op[4]);
                    // Round 8: walk FORWARD from each recovery successor through its succ markers to every live descendant (a holder who rotated the recovered token once
                    // or more still holds a live token). Every hash on the path is deleted and the sessions begun with it revoked. $scoped is set only when a live token was
                    // really deleted; when nothing was, the whole account is revoked (fail closed).
                    $todo = [$old_esc];
                    $visited = [];
                    $first_hop = true;
                    while ($todo !== [] && count($visited) < 64) {
                        $cur = array_shift($todo);
                        $nres = mysqli_query($mysqli, "SELECT remember_token_token FROM remember_tokens WHERE remember_token_user_id = $uid_hint AND remember_token_token LIKE 'used:%:succ:%:$cur'");
                        while ($nres && ($nr = mysqli_fetch_row($nres))) {
                            $np = explode(':', (string) $nr[0]);
                            if (count($np) < 5 || !preg_match('/^[0-9a-f]{64}$/', $np[3]) || $np[3] === $hash || isset($visited[$np[3]])) {
                                continue;
                            }
                            $visited[$np[3]] = true;
                            $n_esc = mysqli_real_escape_string($mysqli, $np[3]);
                            mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid_hint AND remember_token_token = '$n_esc'");
                            if (mysqli_affected_rows($mysqli) > 0) {
                                $scoped = true;
                            }
                            $sres = mysqli_query($mysqli, "SELECT remember_token_token FROM remember_tokens WHERE remember_token_user_id = $uid_hint AND remember_token_token LIKE 'used:%:sess:%:$n_esc'");
                            while ($sres && ($sr = mysqli_fetch_row($sres))) {
                                $sp2 = explode(':', (string) $sr[0]);
                                if ((int) ($sp2[3] ?? 0) > 0) {
                                    secSessionRevoke($mysqli, $uid_hint, (int) $sp2[3], 'remember_me_reuse');
                                }
                            }
                            $todo[] = $n_esc;
                        }
                    }
                    // the walk hit its hard cap with branches left to follow: the lineage is longer than anything legitimate, so fail closed (revoke the whole account below)
                    if ($todo !== []) {
                        $scoped = false;
                    }
                }
                if (!$scoped) {
                    mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid_hint");
                    secSessionRevokeAll($mysqli, $uid_hint, null, 'remember_me_reuse');
                }

                return ['uid' => 0, 'new_token' => null, 'event' => 'reuse', 'reuse_uid' => $uid_hint, 'scoped' => $scoped];
            }

            return $none;
        }
        $uid = (int) $used_row['remember_token_user_id'];
        $first = explode(':', (string) $used_row['remember_token_token']);
        $used_at = (int) ($first[1] ?? 0);
        $age = time() - $used_at;
        // another client (address /64 or User-Agent) has presented this value, or this one is not the client that rotated it
        $other_client = count($fps) > 1 || ($fps !== [] && !isset($fps[$fp]));
        if (!$other_client && $age >= 0 && $age <= SEC_REMEMBER_GRACE_SECONDS) {
            return $eligible($uid) ? ['uid' => $uid, 'new_token' => null, 'event' => 'grace'] : ['uid' => 0, 'new_token' => null, 'event' => 'refused'];
        }
        if ($other_client && $age >= 0 && $age <= SEC_REMEMBER_GRACE_SECONDS && $recovered_at === null) {
            // Round 3: inside the grace window a second address is far more likely the browser's own parallel request than a thief that already holds a
            // value that was rotated seconds ago. Refuse it and keep everything; the same value presented from elsewhere AFTER the window is still reuse.
            return ['uid' => 0, 'new_token' => null, 'event' => 'refused_grace', 'hint_uid' => $uid];
        }
        if (!$other_client && $recovered_at !== null && time() - $recovered_at >= 0 && time() - $recovered_at <= SEC_REMEMBER_GRACE_SECONDS && isset($fps[$fp])) {
            // the recovery request's own parallel request: a session, no second token
            return $eligible($uid) ? ['uid' => $uid, 'new_token' => null, 'event' => 'grace'] : ['uid' => 0, 'new_token' => null, 'event' => 'refused'];
        }
        if (!$other_client && $fps !== [] && $age >= 0 && $age <= SEC_REMEMBER_RECOVER_SECONDS && isset($fps[$fp])) {
            // the SAME client that rotated this value presents it again after the grace window: the rotated cookie never reached it (a dropped
            // connection, the very outage this feature exists for). Not theft: the account's tokens are kept and this client is given a fresh one.
            if (!$eligible($uid)) {
                return ['uid' => 0, 'new_token' => null, 'event' => 'refused'];
            }
            $created  = mysqli_real_escape_string($mysqli, (string) $created_at);
            // Round 5: recover only when the token minted from THIS value is still live (it was never presented, so the browser never got it). When it was rotated again
            // (the browser holds a newer one) or deleted (sign-out, revoke), the old value is refused and the legitimate device's token is never evicted. A value
            // with no successor marker (rotated before this version) keeps the round-4 rule: the chain must still have a live token. At most 3 recoveries per value.
            $past_recoveries = 0;
            foreach ($recover_times as $rt) {
                $past_recoveries += (time() - $rt > SEC_REMEMBER_GRACE_SECONDS) ? 1 : 0;
            }
            if ($past_recoveries >= 3) {
                return ['uid' => 0, 'new_token' => null, 'event' => 'refused_grace', 'hint_uid' => $uid, 'clear' => true];
            }
            $succ_esc = $succ_hash !== null ? mysqli_real_escape_string($mysqli, $succ_hash) : null;
            if ($succ_esc !== null) {
                $live = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token = '$succ_esc'"));
            } else {
                $live = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_created_at = '$created' AND remember_token_token NOT LIKE 'used:%'"));
            }
            if ((int) ($live[0] ?? 0) < 1) {
                return ['uid' => 0, 'new_token' => null, 'event' => 'refused_grace', 'hint_uid' => $uid, 'clear' => true];
            }
            // Round 6: 'the successor is still live' is not proof that the browser never received it (a browser that got it has a session and does not present the cookie).
            // The session minted with the successor says: once it has made requests after the rotation, the response arrived, and this older value is refused instead of
            // evicting the device's current token.
            if ($succ_esc !== null) {
                $sm = mysqli_fetch_row(mysqli_query($mysqli, "SELECT remember_token_token FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token LIKE 'used:%:sess:%:$succ_esc' ORDER BY remember_token_id DESC LIMIT 1"));
                $sp = explode(':', (string) ($sm[0] ?? ''));
                $srow = (int) ($sp[3] ?? 0);
                // Round 7: the unthrottled 'seen' marker (the successor session's second request) is checked first
                $sn = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token LIKE 'used:%:seen:$succ_esc'"));
                if ((int) ($sn[0] ?? 0) > 0) {
                    return ['uid' => 0, 'new_token' => null, 'event' => 'refused_grace', 'hint_uid' => $uid, 'clear' => true];
                }
                if ($srow > 0) {
                    $sr = @mysqli_query($mysqli, "SELECT COUNT(*) FROM user_sessions WHERE session_row_id = $srow AND session_user_id = $uid AND session_last_seen_at > session_created_at");
                    if ($sr && (int) (mysqli_fetch_row($sr)[0] ?? 0) > 0) {
                        return ['uid' => 0, 'new_token' => null, 'event' => 'refused_grace', 'hint_uid' => $uid, 'clear' => true];
                    }
                }
            }
            // parallel recoveries: the marker is written first; of the markers written within the last grace window only the lowest id mints a token
            $rmark = mysqli_real_escape_string($mysqli, 'used:' . time() . ':recover:' . $hash);
            mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$rmark', remember_token_user_id = $uid, remember_token_created_at = '$created'");
            $rmark_id = (int) mysqli_insert_id($mysqli);
            $first_id = 0;
            $mres = mysqli_query($mysqli, "SELECT remember_token_id, remember_token_token FROM remember_tokens WHERE remember_token_token LIKE 'used:%:recover:$esc' ORDER BY remember_token_id ASC");
            while ($mres && ($mr = mysqli_fetch_row($mres))) {
                $mp = explode(':', (string) $mr[1]);
                if (time() - (int) ($mp[1] ?? 0) <= SEC_REMEMBER_GRACE_SECONDS) {
                    $first_id = (int) $mr[0];
                    break;
                }
            }
            if ($rmark_id <= 0 || $first_id !== $rmark_id) {
                return ['uid' => $uid, 'new_token' => null, 'event' => 'grace'];
            }
            // exactly ONE live token per chain: the successor whose cookie never arrived is replaced, not added to. Round 5: only THAT token (a tombstone marker lets its
            // holder be told apart from an unknown value), never another device's token that shares the issue second.
            if ($succ_esc !== null) {
                mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token = '$succ_esc'");
                $tomb = mysqli_real_escape_string($mysqli, 'used:' . time() . ':displaced:' . $succ_hash);
                mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$tomb', remember_token_user_id = $uid, remember_token_created_at = '$created'");
            } else {
                mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_created_at = '$created' AND remember_token_token NOT LIKE 'used:%'");
            }
            $new_raw  = bin2hex(random_bytes(64));
            $new_hash = mysqli_real_escape_string($mysqli, hash('sha256', $new_raw));
            mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$new_hash', remember_token_user_id = $uid, remember_token_created_at = '$created'");
            $succ2 = mysqli_real_escape_string($mysqli, 'used:' . time() . ':succ:' . $new_hash . ':' . $hash);
            mysqli_query($mysqli, "INSERT INTO remember_tokens SET remember_token_token = '$succ2', remember_token_user_id = $uid, remember_token_created_at = '$created'");

            return ['uid' => $uid, 'new_token' => $new_raw, 'event' => 'recovered', 'created' => (string) $created_at, 'new_hash' => hash('sha256', $new_raw)];
        }
        // Round 4: the same client presenting the value after the recovery window is NOT proof of theft (a long outage); another client is
        if (!$other_client && $fps !== [] && isset($fps[$fp])) {
            return ['uid' => 0, 'new_token' => null, 'event' => 'refused_grace', 'hint_uid' => $uid, 'clear' => true];
        }
        // a value that was already rotated, presented again by another client or too late: treat the cookie as stolen. The account's remember-me
        // tokens go, and so does every session it has (the thief may already hold one begun from this cookie).
        mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $uid");
        secSessionRevokeAll($mysqli, $uid, null, 'remember_me_reuse');

        return ['uid' => 0, 'new_token' => null, 'event' => 'reuse', 'reuse_uid' => $uid];
    }

    /** Round 7: forget the "signed in from here before" trust markers of one account (password change, portal password change/reset, second-factor reset, disable). */
    function secTrustMarkersClear(int $userId): void
    {
        if (!function_exists('rivetTrustClearForUser') && is_file(__DIR__ . '/redis_guards.php')) {
            require_once __DIR__ . '/redis_guards.php';
        }
        if (function_exists('rivetTrustClearForUser')) {
            rivetTrustClearForUser($userId);
        }
    }

    /**
     * After a password change: every other session is signed out and remember-me cookies stop working.
     * $keepRowId = the browser that made the change (null when an admin changed someone else's password).
     */
    function secSessionsOnPasswordChange(mysqli $mysqli, int $userId, ?int $keepRowId = null): int
    {
        mysqli_query($mysqli, "DELETE FROM remember_tokens WHERE remember_token_user_id = $userId");
        // Round 6: the "signed in from here before" trust markers (web and API) of the account go with its credentials
        secTrustMarkersClear($userId);
        // MSP-DS-140: a passkey is a password-less way back in, so it must not outlive the password change that was meant to lock an intruder out
        secPasskeysRevoke($mysqli, $userId);

        return secSessionRevokeAll($mysqli, $userId, $keepRowId, 'password_changed');
    }

    /**
     * MSP-DS-140: remove every passkey of the user. Used by password change, administrator password set, IR reset and sign-out-everywhere. The user
     * can enrol a new passkey (password re-check) afterwards. The passkey-wrapped vault key columns are left alone: they are the vault-repair
     * source for a broken password wrap and are useless without the (now cleared) browser cookie key.
     * Returns how many passkeys were removed. API bearer tokens are revoked by the callers (the API's own password change keeps the calling token).
     */
    function secPasskeysRevoke(mysqli $mysqli, int $userId): int
    {
        mysqli_query($mysqli, "DELETE FROM user_passkeys WHERE passkey_user_id = $userId");

        return max(0, mysqli_affected_rows($mysqli));
    }

    /** The user's live sessions, newest activity first. @return array<int,array<string,mixed>> */
    function secSessionList(mysqli $mysqli, int $userId): array
    {
        $absolute = secSessionAbsoluteSeconds($mysqli);
        $idle     = secSessionLimits($mysqli)['idle'];
        $cut      = max($absolute, $idle);
        $out      = [];
        $res      = @mysqli_query($mysqli, "SELECT * FROM user_sessions WHERE session_user_id = $userId AND session_revoked_at IS NULL AND session_last_seen_at > (NOW() - INTERVAL $idle SECOND) AND session_created_at > (NOW() - INTERVAL $cut SECOND) ORDER BY session_last_seen_at DESC");
        $cur      = (int) ($_SESSION['sec_row'] ?? 0);
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $r['is_current'] = (int) $r['session_row_id'] === $cur;
            $out[] = $r;
        }

        return $out;
    }

    /** Housekeeping (cron): forget rows that ended or went quiet long ago. */
    function secSessionPurge(mysqli $mysqli): void
    {
        // MSP-DS-169: revoked rows are kept past the longest absolute session lifetime (90 days), so a revocation cannot be purged away
        @mysqli_query($mysqli, 'DELETE FROM user_sessions WHERE (session_revoked_at IS NULL AND session_last_seen_at < (NOW() - INTERVAL 30 DAY)) OR (session_revoked_at IS NOT NULL AND session_last_seen_at < (NOW() - INTERVAL 100 DAY))');
    }

    /**
     * MSP-DS-145 (review R30): idle and absolute lifetime for a CLIENT PORTAL session (setting-free: 8 hours idle, 24 hours absolute).
     * $session is $_SESSION (by reference). Returns false when the session has run out and must be ended. A background request
     * (EventSource stream, ?_bg=1, X-Rivet-Background) is still checked but never extends the idle timer. A session that pre-dates this
     * check starts its clock on its first request.
     */
    function secPortalSessionAlive(array &$session, ?int $now = null, bool $background = false, int $idleSeconds = 28800, int $absoluteSeconds = 86400): bool
    {
        $now ??= time();
        $started = (int) ($session['portal_started_at'] ?? 0);
        $last    = (int) ($session['portal_last_activity'] ?? 0);
        if ($started <= 0) {
            $started = $now;
            $session['portal_started_at'] = $now;
        }
        if ($last <= 0) {
            $last = $now;
        }
        if ($now - $started > $absoluteSeconds || $now - $last > $idleSeconds) {
            return false;
        }
        if (!$background) {
            $session['portal_last_activity'] = $now;
        } elseif (!isset($session['portal_last_activity'])) {
            $session['portal_last_activity'] = $last;
        }

        return true;
    }

    /** Start the portal clocks and forget any password fingerprint left by an earlier sign-in in this browser (MSP-DS-145, review R30/R31). */
    function secPortalSessionBegin(array &$session, ?int $now = null, ?mysqli $mysqli = null, int $userId = 0): void
    {
        $now ??= time();
        $session['portal_started_at']    = $now;
        $session['portal_last_activity'] = $now;
        unset($session['portal_pw_fp'], $session['portal_sv']);
        // MSP-DS-145: remember the account's session version (users.user_session_version) this sign-in belongs to; a later bump revokes it.
        if ($mysqli !== null && $userId > 0) {
            $session['portal_sv'] = secPortalSessionVersion($mysqli, $userId);
        }
    }

    /** The account's current portal session version (0 when the column does not exist yet or the user is unknown). */
    function secPortalSessionVersion(mysqli $mysqli, int $userId): int
    {
        try {
            $r = mysqli_query($mysqli, "SELECT user_session_version FROM users WHERE user_id = $userId LIMIT 1");

            return $r && ($x = mysqli_fetch_row($r)) ? (int) $x[0] : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * MSP-DS-145: sign every open portal session of this account out (password change or reset, an administrator setting a new password,
     * login method change): their stored version no longer matches. Returns the new version. Silent when the column does not exist yet.
     */
    function secPortalSessionsRevoke(mysqli $mysqli, int $userId): int
    {
        secTrustMarkersClear($userId);   // round 7: a portal password change/reset or login-method change ends "trusted address" as well
        try {
            // MSP-AUTH-3 (hardening): a password, email or login-method change also kills any unused reset link of the account
            mysqli_query($mysqli, "UPDATE users SET user_session_version = user_session_version + 1, user_password_reset_token = NULL, user_password_reset_token_expire = NULL WHERE user_id = $userId AND user_type = 2");
        } catch (\Throwable $e) {
            return 0;
        }

        return secPortalSessionVersion($mysqli, $userId);
    }

    /**
     * Is this portal session still valid for the account's current version? A session that has no version yet (it began before the column
     * existed) adopts the current one; a stored version that differs from the account's means "revoked".
     */
    function secPortalSessionVersionOk(array &$session, int $currentVersion): bool
    {
        if (!isset($session['portal_sv'])) {
            $session['portal_sv'] = $currentVersion;

            return true;
        }

        return (int) $session['portal_sv'] === $currentVersion;
    }
}
