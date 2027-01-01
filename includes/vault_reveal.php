<?php

/*
 * Wave 1 security - credential vault list: reveal and copy on demand.
 *
 * agent/credentials.php no longer decrypts every row into the page. It draws a mask, and the eye / copy buttons ask
 * agent/credential_reveal.php for ONE field of ONE credential. Each call that returns a value:
 *   - writes a "Credential" log line (Reveal / Copy; the legacy activity log is always on, and CoreBridge::recordAction mirrors it into the
 *     structured audit trail as credential.reveal / credential.copy when the Core audit module is switched on)
 *   - counts against a per-user limit (security_settings.vault_reveal_limit per 10 minutes, counted from the activity log so it holds
 *     even while the Core audit module is off); past it the request is refused, a "Reveal Limit" entry is recorded and the
 *     administrators are notified
 *   - may need the password again (step-up): when the last password entry is older than security_settings.vault_stepup_minutes
 *     (default 15, 0 = never). Accounts without a local password (SSO) are exempt.
 *
 * vaultReveal() holds all of that and takes the session as an array, so tests can drive it without HTTP.
 */

if (!function_exists('vaultReveal')) {

    define('VAULT_REVEAL_WINDOW_SECONDS', 600);
    define('VAULT_STEPUP_MAX_FAILURES', 5);
    define('VAULT_STEPUP_LOCK_SECONDS', 300);

    /** Reveals and copies recorded for the user in the last 10 minutes (from the activity log, which is always on). */
    function vaultRevealCount(mysqli $mysqli, int $userId): int
    {
        $r = mysqli_fetch_row(mysqli_query(
            $mysqli,
            "SELECT COUNT(*) FROM logs WHERE log_type = 'Credential' AND log_action IN ('Reveal', 'Copy') AND log_user_id = $userId AND log_created_at > (NOW() - INTERVAL " . VAULT_REVEAL_WINDOW_SECONDS . ' SECOND)'
        ));

        return (int) ($r[0] ?? 0);
    }

    /** Is a (re)entry of the password due before the next reveal? */
    function vaultStepUpDue(array $session, int $minutes, bool $hasLocalPassword, ?int $now = null): bool
    {
        if ($minutes <= 0 || !$hasLocalPassword) {
            return false;
        }
        $now ??= time();

        return ($now - (int) ($session['vault_stepup_at'] ?? 0)) > $minutes * 60;
    }

    /**
     * May this user reach this client's credentials? Administrators always; otherwise a user with no client rows may reach all, and a user with
     * rows only those clients. MSP-DS-109: client 0 (MSP-internal credentials) is NOT a free pass: a client-restricted user has no row for it, exactly as
     * on every other path (credentials list, credential_view.php, LinkActor::canAccessClient()).
     */
    function vaultUserCanAccessClient(mysqli $mysqli, int $userId, bool $isAdmin, int $clientId): bool
    {
        if ($isAdmin) {
            return true;
        }
        $rows = [];
        $res  = mysqli_query($mysqli, "SELECT client_id FROM user_client_permissions WHERE user_id = $userId");
        while ($res && ($r = mysqli_fetch_row($res))) {
            $rows[] = (int) $r[0];
        }

        return $rows === [] || ($clientId > 0 && in_array($clientId, $rows, true));
    }

    /** Tell the administrators that a user hit the reveal limit. Never throws. */
    function vaultNotifyRateLimited(mysqli $mysqli, int $userId, string $userName, int $limit): void
    {
        try {
            $msg = "$userName hit the credential reveal limit ($limit in 10 minutes) and was blocked.";
            $res = mysqli_query($mysqli, "SELECT u.user_id FROM users u JOIN user_roles r ON r.role_id = u.user_role_id WHERE r.role_is_admin = 1 AND u.user_type = 1 AND u.user_status = 1 AND u.user_archived_at IS NULL");
            while ($res && ($a = mysqli_fetch_assoc($res))) {
                if (function_exists('notifyUser')) {
                    notifyUser((int) $a['user_id'], 'Vault', $msg, '/admin/audit_log.php', 0, $userId);
                }
            }
        } catch (\Throwable $e) {
            error_log('vault rate-limit notification failed: ' . $e->getMessage());
        }
    }

    /**
     * MSP-WEB-1: every OTHER place that puts decrypted credential values in front of a user (CSV export, client PDF, global search, asset and
     * contact pages, the credential edit form, share links, the TOTP code) used to skip the reveal limit and the step-up. Each one now calls this
     * once per request, BEFORE it decrypts. It
     *   - refuses when the user already used up the reveal limit (and tells the administrators, like vaultReveal),
     *   - for $bulk disclosures (an export or a PDF of many credentials) also needs a recent password entry (the step-up from the reveal button),
     *   - records one "Reveal" activity line that names the path and how many values it may disclose, so the limit sees it.
     * $countsAsReveal false (the TOTP getter, which already logs its own entry and is called on hover) only checks the limit.
     * Returns null when allowed, otherwise a short sentence for the person.
     */
    function vaultDisclosureCheck(mysqli $mysqli, string $path, int $values = 1, bool $bulk = false, bool $countsAsReveal = true): ?string
    {
        global $session_user_id, $session_name, $session_is_admin;
        $userId = (int) ($session_user_id ?? 0);
        if ($userId <= 0) {
            return 'Sign in again.';
        }
        // MSP-DS-26: no per-path/per-request shortcut any more. Pages that decrypt several credentials call this once per credential, so each
        // one is counted against the reveal limit and logged; a bulk caller passes $values and gets that many log lines.
        $limit = secSettingInt('vault_reveal_limit', $mysqli);
        if ($limit > 0 && vaultRevealCount($mysqli, $userId) >= $limit) {
            if (function_exists('logAction')) {
                logAction('Credential', 'Reveal Limit', ($session_name ?? 'A user') . " exceeded $limit credential reveals in 10 minutes and was blocked ($path)", 0, 0);
            }
            vaultNotifyRateLimited($mysqli, $userId, (string) ($session_name ?? ''), $limit);

            return "You reached the credential reveal limit ($limit in 10 minutes). Try again in a few minutes.";
        }
        if ($bulk) {
            $own = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_auth_method FROM users WHERE user_id = $userId"));
            $hasPassword = strtolower((string) ($own['user_auth_method'] ?? 'local')) === 'local';
            if (vaultStepUpDue($_SESSION ?? [], secSettingInt('vault_stepup_minutes', $mysqli), $hasPassword)) {
                return 'Exporting or printing credentials needs your password again: reveal any credential on the Credentials page (it asks for your password), then repeat this.';
            }
        }
        if ($countsAsReveal && function_exists('logAction')) {
            // The limit counts log lines, so a disclosure of $values credentials writes $values lines (capped so one export cannot flood the log).
            $lines = max(1, min($values, 500));
            for ($i = 0; $i < $lines; $i++) {
                logAction('Credential', 'Reveal', ($session_name ?? 'A user') . ($lines > 1 ? " viewed credential value $i of $values" : ' viewed 1 credential value') . " through $path", 0, 0);
            }
        }

        return null;
    }

    /** vaultDisclosureCheck() for a page or handler: on a refusal, stop with the sentence (JSON-safe plain text for ajax, an access-denied page for a document). */
    function vaultDisclosureRequire(mysqli $mysqli, string $path, int $values = 1, bool $bulk = false, bool $countsAsReveal = true): void
    {
        $why = vaultDisclosureCheck($mysqli, $path, $values, $bulk, $countsAsReveal);
        if ($why !== null) {
            denyAccess($why);
            exit;
        }
    }

    /**
     * MSP-DS-26 (review R9): vaultDisclosureCheck() for ONE row of a list page that is already printing HTML. Same counting (one reveal per credential,
     * one log line each), but a refusal returns false so the caller renders that row masked, instead of denyAccess()+exit mid-table. Only the FIRST
     * refusal in a request logs "Reveal Limit" and notifies the administrators; later rows are refused without more log lines or notifications.
     * $GLOBALS['vault_row_refused'] holds the per-request state.
     */
    function vaultDisclosureRow(mysqli $mysqli, string $path, int $values = 1): bool
    {
        if (!empty($GLOBALS['vault_row_refused'])) {
            return false;
        }
        if (vaultDisclosureCheck($mysqli, $path, $values, false, true) !== null) {
            $GLOBALS['vault_row_refused'] = true;

            return false;
        }

        return true;
    }

    /**
     * Reveal or copy one field of one credential.
     *
     * @param array $session  the session array ($_SESSION); vault_stepup_at / vault_stepup_fail* are read and written here
     * @param array $actor    ['id'=>int, 'name'=>string, 'is_admin'=>bool, 'perm'=>int module_credential level, 'has_password'=>bool]
     * @param array $req      ['credential_id'=>int, 'field'=>'username'|'password', 'mode'=>'reveal'|'copy', 'stepup_password'=>?string]
     * @return array{status:int, body:array} HTTP status and the JSON body
     */
    function vaultReveal(mysqli $mysqli, array &$session, array $actor, array $req, ?int $now = null): array
    {
        global $session_user_id;   // logAction() attributes entries to this
        $now ??= time();
        $userId = (int) $actor['id'];
        $session_user_id = $userId;
        $field  = (string) ($req['field'] ?? '');
        $mode   = (string) ($req['mode'] ?? 'reveal');
        $credId = (int) ($req['credential_id'] ?? 0);
        if (!in_array($field, ['username', 'password'], true) || !in_array($mode, ['reveal', 'copy'], true) || $credId <= 0) {
            return ['status' => 400, 'body' => ['ok' => false, 'error' => 'bad_request']];
        }
        if (empty($actor['is_admin']) && (int) ($actor['perm'] ?? 0) < 1) {
            return ['status' => 403, 'body' => ['ok' => false, 'error' => 'denied']];
        }

        $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT credential_id, credential_name, credential_client_id, credential_username, credential_password FROM credentials WHERE credential_id = $credId AND credential_archived_at IS NULL"));
        if (!$row) {
            return ['status' => 404, 'body' => ['ok' => false, 'error' => 'not_found']];
        }
        $clientId = (int) $row['credential_client_id'];
        if (!vaultUserCanAccessClient($mysqli, $userId, !empty($actor['is_admin']), $clientId)) {
            return ['status' => 403, 'body' => ['ok' => false, 'error' => 'denied']];
        }

        // Step-up: the password again after N minutes without one
        $stepMinutes = secSettingInt('vault_stepup_minutes', $mysqli);
        if (vaultStepUpDue($session, $stepMinutes, !empty($actor['has_password']), $now)) {
            if ($now < (int) ($session['vault_stepup_locked_until'] ?? 0)) {
                return ['status' => 429, 'body' => ['ok' => false, 'error' => 'stepup_locked']];
            }
            $pw = (string) ($req['stepup_password'] ?? '');
            if ($pw === '') {
                return ['status' => 401, 'body' => ['ok' => false, 'error' => 'stepup_required', 'stepup' => true]];
            }
            // MSP-AUTH-11: the password check goes through the account's counted re-authentication (5 per 5 minutes per ACCOUNT, in the database,
            // audited), not only a counter inside this PHP session that a second session or a new login resets. The session lock stays alongside.
            require_once __DIR__ . '/security_policy.php';
            $reauth = secReauthPasswordResult($mysqli, $userId, $pw, 1);
            if ($reauth === 'locked') {
                return ['status' => 429, 'body' => ['ok' => false, 'error' => 'stepup_locked']];
            }
            if ($reauth !== 'ok') {
                $session['vault_stepup_fail'] = (int) ($session['vault_stepup_fail'] ?? 0) + 1;
                if ($session['vault_stepup_fail'] >= VAULT_STEPUP_MAX_FAILURES) {
                    $session['vault_stepup_locked_until'] = $now + VAULT_STEPUP_LOCK_SECONDS;
                    $session['vault_stepup_fail'] = 0;
                }
                if (function_exists('logAction')) {
                    logAction('Credential', 'Step-up Failed', $actor['name'] . ' entered a wrong password to reveal vault credentials', $clientId, $credId);
                }

                return ['status' => 401, 'body' => ['ok' => false, 'error' => 'stepup_invalid', 'stepup' => true]];
            }
            $session['vault_stepup_at']   = $now;
            $session['vault_stepup_fail'] = 0;
        }

        // Rate limit
        $limit = secSettingInt('vault_reveal_limit', $mysqli);
        if (vaultRevealCount($mysqli, $userId) >= $limit) {
            $already = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM logs WHERE log_type = 'Credential' AND log_action = 'Reveal Limit' AND log_user_id = $userId AND log_created_at > (NOW() - INTERVAL " . VAULT_REVEAL_WINDOW_SECONDS . ' SECOND)'));
            if ((int) ($already[0] ?? 0) === 0) {
                if (function_exists('logAction')) {
                    logAction('Credential', 'Reveal Limit', $actor['name'] . " exceeded $limit credential reveals in 10 minutes and was blocked", $clientId, $credId);
                }
                vaultNotifyRateLimited($mysqli, $userId, (string) $actor['name'], $limit);
            }

            return ['status' => 429, 'body' => ['ok' => false, 'error' => 'rate_limited']];
        }

        // Decrypt. A locked vault (no vault key in this session) is reported, never turned into an empty value.
        $stored = $field === 'username' ? $row['credential_username'] : $row['credential_password'];
        // An empty field has nothing to decrypt: it reveals as empty (decryptCredentialEntry('') would report a failure).
        $plain  = ((string) $stored === '') ? '' : decryptCredentialEntry($stored, $credId, $field);
        if ($plain === null) {
            return ['status' => 409, 'body' => ['ok' => false, 'error' => 'vault_locked']];
        }
        if ($plain === false) {
            return ['status' => 409, 'body' => ['ok' => false, 'error' => 'decrypt_failed']];
        }

        if (function_exists('logAction')) {
            logAction('Credential', $mode === 'copy' ? 'Copy' : 'Reveal', $actor['name'] . ' ' . ($mode === 'copy' ? 'copied' : 'revealed') . " the $field of credential " . $row['credential_name'], $clientId, $credId);
        }

        return ['status' => 200, 'body' => ['ok' => true, 'value' => (string) $plain, 'field' => $field]];
    }
}
