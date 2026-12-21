<?php

/*
 * Wave 1 security - policy settings, staff password rules, MFA enforcement and recovery codes.
 *
 * Settings live in the small key/value table `security_settings` (not in `settings`, which is at MariaDB's row-size limit).
 * Every key has a default here, so a missing table (before the database update has run) or a missing row reads as the default.
 *
 *   password_min_length     12     shortest password that can be set (12..128)
 *   password_hibp_check     0      1 = reject passwords found in the Have I Been Pwned range data (k-anonymity; fails OPEN)
 *   mfa_policy              off    off | admins | all  (who must have TOTP two-factor)
 *   mfa_grace_days          7      days a user who is required but not enrolled may still sign in
 *   mfa_policy_since        ''     when the policy was last switched on (grace starts there, or at account creation if later)
 *   session_idle_minutes    480    idle timeout (includes/security_sessions.php)
 *   remember_me_skips_mfa   0      1 = a remember-me cookie may skip the second factor even for admins and vault users
 *   vault_stepup_minutes    15     re-enter the password for a vault reveal after this many minutes without one (0 = never ask)
 *   vault_reveal_limit      30     reveals per user per 10 minutes before they are blocked and an alert is raised
 */

if (!function_exists('secSetting')) {

    /** Defaults for every key. @return array<string,string> */
    function secSettingDefaults(): array
    {
        return [
            'password_min_length'   => '12',
            'password_hibp_check'   => '0',
            'mfa_policy'            => 'off',
            'mfa_grace_days'        => '7',
            'mfa_policy_since'      => '',
            'session_idle_minutes'  => '480',
            'remember_me_skips_mfa' => '0',
            'vault_stepup_minutes'  => '15',
            'vault_reveal_limit'    => '30',
            'portal_entra_tenant'   => '',
            'portal_entra_allowed_tids' => '',
            'calendar_legacy_links' => '1',
        ];
    }

    /** Keys whose value can outgrow security_settings.setting_value (varchar(255)): stored in platform_settings (TEXT) instead. */
    function secSettingWideKeys(): array
    {
        return ['portal_entra_allowed_tids'];
    }

    /** All stored values merged over the defaults; cached for the request. @param bool $reload drop the cache first */
    function secSettingsAll(?mysqli $mysqli = null, bool $reload = false): array
    {
        static $cache = null;
        if ($reload) {
            $cache = null;
        }
        if ($cache !== null) {
            return $cache;
        }
        $mysqli ??= $GLOBALS['mysqli'] ?? null;
        $cache = secSettingDefaults();
        if ($mysqli instanceof mysqli) {
            try {
                $res = @mysqli_query($mysqli, 'SELECT setting_key, setting_value FROM security_settings');
                while ($res && ($r = mysqli_fetch_assoc($res))) {
                    if (array_key_exists($r['setting_key'], $cache)) {
                        $cache[$r['setting_key']] = (string) $r['setting_value'];
                    }
                }
            } catch (\Throwable $e) {
                // table not there yet (before the database update): defaults apply
            }
            // Round 4 (MSP-AUTH-12): values too long for security_settings.setting_value (varchar(255), 6 tenant GUIDs) live in platform_settings (TEXT).
            // A row there wins over a legacy security_settings value; without one the legacy value still applies.
            try {
                $in  = "'" . implode("','", array_map('addslashes', secSettingWideKeys())) . "'";
                $res = @mysqli_query($mysqli, "SELECT setting_key, setting_value FROM platform_settings WHERE setting_key IN ($in)");
                while ($res && ($r = mysqli_fetch_assoc($res))) {
                    if (array_key_exists($r['setting_key'], $cache)) {
                        $cache[$r['setting_key']] = (string) $r['setting_value'];
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return $cache;
    }

    function secSetting(string $key, ?mysqli $mysqli = null): string
    {
        return secSettingsAll($mysqli)[$key] ?? (secSettingDefaults()[$key] ?? '');
    }

    function secSettingInt(string $key, ?mysqli $mysqli = null): int
    {
        $v = (int) secSetting($key, $mysqli);

        // a row stored before the floor rose still reads as the floor, so hints and checks agree
        return $key === 'password_min_length' ? max(secBaselineMinPasswordLength(), $v) : $v;
    }

    /** The baseline's password length floor (RivetCore SecurityBaseline::MIN_PASSWORD_LENGTH); 12 when Core is not loaded. */
    function secBaselineMinPasswordLength(): int
    {
        return class_exists(\RivetCore\Security\SecurityBaseline::class) ? \RivetCore\Security\SecurityBaseline::MIN_PASSWORD_LENGTH : 12;
    }

    /** Clamp / validate a value for a key; returns the string to store. */
    function secSettingNormalize(string $key, $value): string
    {
        switch ($key) {
            // RivetCore security baseline: the floor is SecurityBaseline::MIN_PASSWORD_LENGTH (12), never lower; a value above 128 is clamped.
            case 'password_min_length':   return (string) max(secBaselineMinPasswordLength(), min(128, (int) $value));
            case 'password_hibp_check':
            case 'calendar_legacy_links':
            case 'remember_me_skips_mfa': return ((int) $value) === 1 ? '1' : '0';
            case 'mfa_policy':            return in_array((string) $value, ['off', 'admins', 'all'], true) ? (string) $value : 'off';
            case 'mfa_grace_days':        return (string) max(0, min(90, (int) $value));
            case 'session_idle_minutes':  return (string) max(5, min(129600, (int) $value));
            case 'vault_stepup_minutes':  return (string) max(0, min(1440, (int) $value));
            case 'vault_reveal_limit':    return (string) max(1, min(1000, (int) $value));
            case 'mfa_policy_since':      return (string) $value;
            case 'portal_entra_tenant':   return secPortalEntraTenantNormalize((string) $value);
            case 'portal_entra_allowed_tids': return implode(',', secPortalEntraTidList((string) $value));
        }

        return (string) $value;
    }

    /**
     * MSP-DS-146: the Microsoft Entra tenant the client portal's Microsoft sign-in is pinned to: a tenant id (GUID) or a verified domain name.
     * Empty (the default) keeps the multi-tenant 'organizations' authority. 'common', 'organizations' and 'consumers' are not tenants and read as empty.
     */
    function secPortalEntraTenantNormalize(string $value): string
    {
        $v = strtolower(trim($value));
        if (in_array($v, ['', 'common', 'organizations', 'consumers'], true)) {
            return '';
        }

        return preg_match('/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+)$/D', $v) === 1 ? $v : '';
    }

    /** The path segment of the Entra authority the portal's Microsoft sign-in uses: the pinned tenant, or 'organizations' when none is set. */
    function secPortalEntraAuthority(?mysqli $mysqli = null): string
    {
        $t = secPortalEntraTenantNormalize(secSetting('portal_entra_tenant', $mysqli));

        return $t !== '' ? $t : 'organizations';
    }

    /** Round 3: a list of Entra directory ids (GUIDs; comma, space or newline separated) as a sorted, unique, lower-case array. */
    function secPortalEntraTidList(string $value): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', strtolower($value)) ?: [] as $t) {
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $t)) {
                $out[$t] = $t;
            }
        }
        ksort($out);

        return array_values($out);
    }

    /**
     * Round 3 (MSP-AUTH-12, no first-use-wins): may an account FIRST bind to Entra directory $tid? Only when the directory is one the administrator has
     * approved: the portal's Microsoft sign-in is pinned to a tenant (a GUID pin must equal $tid; a domain pin is enforced by the Entra authority itself),
     * or $tid is in the administrator's approved directory list (security_settings.portal_entra_allowed_tids). Whichever tenant happens to sign in first
     * can no longer claim a contact, or a whole client.
     */
    function secPortalEntraTidApproved(string $tid, ?mysqli $mysqli = null): bool
    {
        $tid = strtolower(trim($tid));
        $pin = secPortalEntraTenantNormalize(secSetting('portal_entra_tenant', $mysqli));
        if ($pin !== '') {
            return preg_match('/^[0-9a-f]{8}-/', $pin) === 1 ? hash_equals($pin, $tid) : true;
        }

        return in_array($tid, secPortalEntraTidList(secSetting('portal_entra_allowed_tids', $mysqli)), true);
    }

    /**
     * MSP-AUTH-12: bind a portal account that signs in with Microsoft to one Entra identity: issuer 'entra:<tid>', subject = the Graph object id.
     * Returns true when the account is (now) bound to exactly this identity, false for an identity that differs from the bound one, a directory the
     * administrator has not approved (first bind only, secPortalEntraTidApproved), a missing tid/oid, or a claim race that was lost.
     * Not bound yet: the first caller claims it with one conditional UPDATE. An account whose sign-in method is Microsoft but whose link is not an
     * 'entra:' one (it was a generic-OIDC account) is treated as not bound.
     */
    function secPortalEntraBind(mysqli $mysqli, int $userId, string $tid, string $oid): bool
    {
        $tid = strtolower(trim($tid));
        $oid = strtolower(trim($oid));
        if ($userId <= 0 || !preg_match('/^[0-9a-f-]{32,40}$/', $tid) || !preg_match('/^[0-9a-f-]{32,40}$/', $oid)) {
            return false;
        }
        $issuer = 'entra:' . $tid;
        $st = $mysqli->prepare("SELECT user_oidc_issuer, user_oidc_subject FROM users WHERE user_id = ? AND user_type = 2 LIMIT 1");
        $st->bind_param('i', $userId);
        $st->execute();
        $cur = $st->get_result()->fetch_assoc();
        if (!$cur) {
            return false;
        }
        $bound = (string) ($cur['user_oidc_subject'] ?? '') !== '' && str_starts_with((string) ($cur['user_oidc_issuer'] ?? ''), 'entra:');
        if ($bound) {
            return hash_equals((string) $cur['user_oidc_issuer'], $issuer) && hash_equals((string) $cur['user_oidc_subject'], $oid);
        }
        if (!secPortalEntraTidApproved($tid, $mysqli)) {
            return false;
        }
        try {
            $up = $mysqli->prepare("UPDATE users SET user_oidc_issuer = ?, user_oidc_subject = ? WHERE user_id = ? AND user_type = 2 AND (user_oidc_subject IS NULL OR user_oidc_subject = '' OR user_oidc_issuer NOT LIKE 'entra:%' OR user_oidc_issuer IS NULL)");
            $up->bind_param('ssi', $issuer, $oid, $userId);
            $up->execute();

            return $up->affected_rows === 1;
        } catch (\Throwable $e) {
            return false;   // the unique (issuer, subject) key: that identity is already bound to another account
        }
    }

    /**
     * MSP-AUTH-12: forget a portal account's Entra binding. $newMethod = the sign-in method the account is being switched to (null = it did not change,
     * for example an e-mail correction): an account that signs in with a generic OIDC provider (user_oidc_issuer = the provider URL) keeps that link
     * when only its e-mail changed, but ANY link is cleared when the method changes to something other than 'oidc' (a contact moved from OIDC to
     * Microsoft would otherwise keep a link that can never match an Entra identity).
     */
    function secPortalEntraUnbind(mysqli $mysqli, int $userId, ?string $newMethod = null, bool $emailChanged = false): void
    {
        $userId = (int) $userId;
        // RT1121-R4: a changed e-mail means the account now belongs to someone else, so ANY identity link (generic OIDC included) is cleared: the previous
        // person's (issuer, subject) must not keep signing into the new person's account. The next sign-in can re-link through the verified-e-mail path.
        if ($emailChanged || ($newMethod !== null && $newMethod !== 'oidc')) {
            mysqli_query($mysqli, "UPDATE users SET user_oidc_issuer = NULL, user_oidc_subject = NULL WHERE user_id = $userId AND user_type = 2 AND (user_oidc_issuer IS NOT NULL OR user_oidc_subject IS NOT NULL)");

            return;
        }
        mysqli_query($mysqli, "UPDATE users SET user_oidc_issuer = NULL, user_oidc_subject = NULL WHERE user_id = $userId AND user_type = 2 AND user_oidc_issuer LIKE 'entra:%'");
    }

    /** Round 3: the Entra directories portal accounts are bound to, for the admin page. @return array<int,array{tid:string,n:int}> */
    function secPortalEntraBoundDirectories(mysqli $mysqli): array
    {
        $out = [];
        $r = @mysqli_query($mysqli, "SELECT SUBSTRING(user_oidc_issuer, 7) AS tid, COUNT(*) AS n FROM users WHERE user_type = 2 AND user_oidc_issuer LIKE 'entra:%' GROUP BY user_oidc_issuer ORDER BY n DESC LIMIT 100");
        while ($r && ($row = mysqli_fetch_assoc($r))) {
            $out[] = ['tid' => (string) $row['tid'], 'n' => (int) $row['n']];
        }

        return $out;
    }

    /** Round 3: reset (unbind) every portal account bound to one Entra directory. Returns how many were reset. */
    function secPortalEntraResetDirectory(mysqli $mysqli, string $tid): int
    {
        $tid = strtolower(trim($tid));
        if (!preg_match('/^[0-9a-f-]{32,40}$/', $tid)) {
            return 0;
        }
        $st = $mysqli->prepare("UPDATE users SET user_oidc_issuer = NULL, user_oidc_subject = NULL WHERE user_type = 2 AND user_oidc_issuer = ?");
        $issuer = 'entra:' . $tid;
        $st->bind_param('s', $issuer);
        $st->execute();

        return max(0, (int) $st->affected_rows);
    }

    /**
     * MSP-DS-146 (re-review MRR-13): number of active portal accounts that sign in with Microsoft, are NOT yet bound to an Entra directory, and no Entra tenant is pinned (0 when a tenant
     * is set, so the warning only shows while the multi-tenant 'organizations' authority is actually in use). The default is not changed.
     */
    function secPortalEntraUnpinnedAzureUsers(?mysqli $mysqli = null): int
    {
        $mysqli ??= $GLOBALS['mysqli'] ?? null;
        if (!($mysqli instanceof mysqli) || secPortalEntraTenantNormalize(secSetting('portal_entra_tenant', $mysqli)) !== '') {
            return 0;
        }
        $r = @mysqli_query($mysqli, "SELECT COUNT(*) FROM users WHERE user_type = 2 AND user_status = 1 AND user_archived_at IS NULL AND user_auth_method = 'azure' AND (user_oidc_subject IS NULL OR user_oidc_subject = '' OR user_oidc_issuer IS NULL OR user_oidc_issuer NOT LIKE 'entra:%')");   // round 5: only contacts NOT yet bound to a directory (a bound one cannot change tenant)

        return $r ? (int) mysqli_fetch_row($r)[0] : 0;
    }

    /** MSP-DS-77 (re-review MRR-8): is the mobile passkey login set to require user verification? Reads $config_passkey_mobile_require_uv (config.php), the same switch api/v1/auth.php uses. Default off. */
    function secMobilePasskeyUvRequired(): bool
    {
        return !empty($GLOBALS['config_passkey_mobile_require_uv']);
    }

    /** Store one setting. Unknown keys are ignored (returns false). */
    function secSettingSet(mysqli $mysqli, string $key, $value): bool
    {
        if (!array_key_exists($key, secSettingDefaults())) {
            return false;
        }
        $v    = secSettingNormalize($key, $value);
        if (in_array($key, secSettingWideKeys(), true)) {
            try {
                $stmt = mysqli_prepare($mysqli, 'INSERT INTO platform_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
                if (!$stmt) {
                    return false;
                }
                mysqli_stmt_bind_param($stmt, 'ss', $key, $v);
                $okay = mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            } catch (\Throwable $e) {
                $okay = false;
            }
            secSettingsAll($mysqli, true);

            return (bool) $okay;
        }
        $stmt = mysqli_prepare($mysqli, 'INSERT INTO security_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, 'ss', $key, $v);
        $okay = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        secSettingsAll($mysqli, true);

        return (bool) $okay;
    }

    /**
     * Record an audit event. RivetMSP routes it through the Core bridge (rivetAudit() in includes/event_bus.php); never throws.
     */
    function secAudit(string $event, ?int $actor, ?string $entityType, $entityId, string $action, ?string $summary = null, array $metadata = []): void
    {
        try {
            if (!function_exists('rivetAudit')) {
                require_once __DIR__ . '/event_bus.php';
            }
            rivetAudit($event, $actor, $entityType, $entityId, $action, $summary, $metadata);
        } catch (\Throwable $e) {
            error_log('security audit event not recorded: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------------------------------------------------------------------
    // Staff passwords
    // ------------------------------------------------------------------------------------------------------------------------------

    /** Argon2id options for new hashes: 64 MiB, 3 passes, 1 lane. */
    function secPasswordHashOptions(): array
    {
        return ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 1];
    }

    /** A new password hash: Argon2id when this PHP has it, else the platform default (bcrypt). Old bcrypt hashes keep verifying. */
    function secPasswordHash(string $password): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($password, PASSWORD_ARGON2ID, secPasswordHashOptions());
        }

        return password_hash($password, PASSWORD_DEFAULT);
    }

    /** True when a stored hash should be replaced at the next successful login (older algorithm or weaker parameters). */
    function secPasswordNeedsRehash(string $hash): bool
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            return password_needs_rehash($hash, PASSWORD_DEFAULT);
        }

        return password_needs_rehash($hash, PASSWORD_ARGON2ID, secPasswordHashOptions());
    }

    /**
     * After a successful password check, upgrade the stored hash if it is out of date. Never fails a login.
     */
    function secPasswordRehashIfNeeded(mysqli $mysqli, int $userId, string $password, string $storedHash): bool
    {
        if (!secPasswordNeedsRehash($storedHash)) {
            return false;
        }
        try {
            $new = mysqli_real_escape_string($mysqli, secPasswordHash($password));
            mysqli_query($mysqli, "UPDATE users SET user_password = '$new' WHERE user_id = $userId AND user_password = '" . mysqli_real_escape_string($mysqli, $storedHash) . "'");

            return mysqli_affected_rows($mysqli) > 0;
        } catch (\Throwable $e) {
            error_log('password rehash failed: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Fetch the Have I Been Pwned range body for a 5 character SHA-1 prefix, or null when it cannot be had (fail open).
     * SSRF-safe: the URL is vetted by RivetCore's UrlPolicy (public addresses only, TLS, no redirects) and the connection is
     * pinned to the vetted addresses. Only the 5 character prefix ever leaves the server.
     */
    function secHibpFetchRange(string $prefix): ?string
    {
        if (!preg_match('/^[0-9A-F]{5}$/', $prefix) || !function_exists('curl_init') || !class_exists(\RivetCore\Webhooks\UrlPolicy::class)) {
            return null;
        }
        $url    = 'https://api.pwnedpasswords.com/range/' . $prefix;
        $target = (new \RivetCore\Webhooks\UrlPolicy(false))->vet($url);
        if ($target === null) {
            return null;
        }
        $ch  = curl_init($url);
        $opt = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS      => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_PROXY          => '',
            CURLOPT_NOPROXY        => '*',
            CURLOPT_HTTPHEADER     => ['Add-Padding: true', 'User-Agent: RivetMSP-password-check'],
            CURLOPT_MAXFILESIZE    => 1048576,
        ];
        if (!filter_var($target['host'], FILTER_VALIDATE_IP) && $target['ips'] !== []) {
            $opt[CURLOPT_RESOLVE] = [$target['host'] . ':' . $target['port'] . ':' . implode(',', $target['ips'])];
        }
        curl_setopt_array($ch, $opt);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ($body !== false && $code === 200) ? (string) $body : null;
    }

    /**
     * Has this password appeared in a public breach? true = found, false = not found, null = could not check (fail open).
     * $fetcher(prefix): ?string replaces the network call (tests). The password and its full hash are never sent anywhere.
     */
    function secPasswordIsPwned(string $password, ?callable $fetcher = null): ?bool
    {
        $sha = strtoupper(sha1($password));
        try {
            $body = $fetcher !== null ? $fetcher(substr($sha, 0, 5)) : secHibpFetchRange(substr($sha, 0, 5));
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_string($body) || $body === '') {
            return null;
        }
        $suffix = substr($sha, 5);
        foreach (preg_split('/\R/', $body) as $line) {
            [$s, $count] = array_pad(explode(':', trim($line), 2), 2, '0');
            if (hash_equals($suffix, strtoupper(trim($s))) && (int) $count > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Staff password rules. Returns an error message, or null when the password is acceptable.
     * $who: name / email / username of the account (any may be missing). $fetcher: HIBP fetch override (tests).
     */
    function secPasswordPolicyError(string $password, array $who = [], ?mysqli $mysqli = null, ?callable $fetcher = null): ?string
    {
        // Only new passwords are checked: an existing shorter one keeps signing in.
        $min = max(secBaselineMinPasswordLength(), secSettingInt('password_min_length', $mysqli));
        if (mb_strlen($password) < $min) {
            return "The password must be at least $min characters long.";
        }
        if (strlen($password) > 1024) {
            return 'The password is too long (1024 characters at most).';
        }
        $lower = mb_strtolower($password);
        $forbidden = [];
        foreach (['email', 'username', 'name'] as $k) {
            $v = mb_strtolower(trim((string) ($who[$k] ?? '')));
            if ($v !== '') {
                $forbidden[] = $v;
            }
        }
        $email = mb_strtolower(trim((string) ($who['email'] ?? '')));
        if ($email !== '' && str_contains($email, '@')) {
            $forbidden[] = substr($email, 0, (int) strpos($email, '@'));
        }
        foreach ($forbidden as $f) {
            if ($f !== '' && $lower === $f) {
                return 'The password must not be the same as your name, username or email address.';
            }
        }
        if (secSetting('password_hibp_check', $mysqli) === '1') {
            if (secPasswordIsPwned($password, $fetcher) === true) {
                return 'That password appears in a public data breach. Choose a different one.';
            }
        }

        return null;
    }

    // ------------------------------------------------------------------------------------------------------------------------------
    // MFA enforcement
    // ------------------------------------------------------------------------------------------------------------------------------

    /** Is the user an administrator role? */
    function secUserIsAdmin(mysqli $mysqli, int $userId): bool
    {
        $r = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_roles.role_is_admin FROM users LEFT JOIN user_roles ON user_roles.role_id = users.user_role_id WHERE users.user_id = $userId"));

        return $r && (int) ($r['role_is_admin'] ?? 0) === 1;
    }

    /** Does the user's role grant any access to the credential vault (module_credential)? Admins always do. */
    function secUserHasVaultAccess(mysqli $mysqli, int $userId): bool
    {
        if (secUserIsAdmin($mysqli, $userId)) {
            return true;
        }
        $r = mysqli_fetch_assoc(mysqli_query(
            $mysqli,
            "SELECT MAX(p.user_role_permission_level) AS lvl
             FROM users u
             JOIN user_role_permissions p ON p.user_role_id = u.user_role_id
             JOIN modules m ON m.module_id = p.module_id AND m.module_name = 'module_credential'
             WHERE u.user_id = $userId"
        ));

        return $r && (int) ($r['lvl'] ?? 0) >= 1;
    }

    /**
     * Where does this user stand against the MFA rules?
     *   applies      true when the user must have two-factor (the per-user "require MFA" flag, or the global policy)
     *   enrolled     true when a TOTP seed is saved (accounts that sign in through an identity provider are exempt: applies = false)
     *   grace_ends   unix time until which an unenrolled user may still sign in (null = no grace, e.g. the per-user flag)
     *   blocked      applies, not enrolled, and out of grace: the app sends the user to enrolment and nothing else
     *
     * @return array{applies:bool, enrolled:bool, grace_ends:?int, in_grace:bool, blocked:bool, reason:string}
     */
    function secMfaEnforcementState(mysqli $mysqli, int $userId, ?int $now = null): array
    {
        $now ??= time();
        $none = ['applies' => false, 'enrolled' => false, 'grace_ends' => null, 'in_grace' => false, 'blocked' => false, 'reason' => ''];
        $u = mysqli_fetch_assoc(mysqli_query(
            $mysqli,
            "SELECT users.user_type, users.user_token, users.user_auth_method, users.user_created_at,
                    COALESCE(user_roles.role_is_admin, 0) AS role_is_admin, COALESCE(user_settings.user_config_force_mfa, 0) AS force_mfa
             FROM users
             LEFT JOIN user_roles ON user_roles.role_id = users.user_role_id
             LEFT JOIN user_settings ON user_settings.user_id = users.user_id
             WHERE users.user_id = $userId"
        ));
        if (!$u || (int) $u['user_type'] !== 1) {
            return $none;
        }
        if (strtolower((string) $u['user_auth_method']) !== 'local') {
            return $none; // the identity provider does the second factor
        }
        $enrolled = (string) $u['user_token'] !== '';
        $policy   = secSetting('mfa_policy', $mysqli);
        $byPolicy = $policy === 'all' || ($policy === 'admins' && (int) $u['role_is_admin'] === 1);
        $byFlag   = (int) $u['force_mfa'] === 1;
        if (!$byPolicy && !$byFlag) {
            return $none;
        }
        $graceEnds = null;
        if (!$byFlag) {
            // both stamps are DATETIMEs written in the COMPANY zone; read them in that zone whatever date.timezone PHP runs with (the web and
            // the mobile sign-in set the company zone, api/v1/index.php, api/v2, KB media and push did not, so the grace end moved by hours between them)
            $tzRow = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT config_timezone FROM settings WHERE company_id = 1'));
            try {
                $zone = new DateTimeZone((string) ($tzRow['config_timezone'] ?? '') !== '' ? (string) $tzRow['config_timezone'] : 'UTC');
            } catch (Throwable $e) {
                $zone = new DateTimeZone('UTC');
            }
            $parse = static function (string $v) use ($zone): int {
                if ($v === '' || str_starts_with($v, '0000')) {
                    return 0;
                }
                try {
                    return (new DateTimeImmutable($v, $zone))->getTimestamp();
                } catch (Throwable $e) {
                    return 0;
                }
            };
            $since = $parse((string) secSetting('mfa_policy_since', $mysqli));
            $start = max($since, $parse((string) $u['user_created_at']));
            $graceEnds = $start + secSettingInt('mfa_grace_days', $mysqli) * 86400;
        }
        $inGrace = !$enrolled && $graceEnds !== null && $now < $graceEnds;

        return [
            'applies'    => true,
            'enrolled'   => $enrolled,
            'grace_ends' => $graceEnds,
            'in_grace'   => $inGrace,
            'blocked'    => !$enrolled && !$inGrace,
            'reason'     => $byFlag ? 'user' : $policy,
        ];
    }

    /**
     * MSP-DS-121: tell the account's owner (at the address that was on file BEFORE the change) that an administrator changed their sign-in
     * email, password, role or two-factor, like the profile page does for self-service changes. $changes = plain-text list. Returns true if queued.
     */
    function secNotifyAccountChange(string $oldEmail, string $userName, array $changes, string $actingAdmin): bool
    {
        global $config_smtp_host, $config_mail_from_email, $config_mail_from_name, $config_app_name;
        if ($changes === [] || empty($config_smtp_host) || !filter_var($oldEmail, FILTER_VALIDATE_EMAIL) || !function_exists('addToMailQueue')) {
            return false;
        }
        $e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $list = implode('', array_map(fn ($c) => '<li>' . $e((string) $c) . '</li>', $changes));
        $app = $e((string) ($config_app_name ?? 'RivetMSP'));
        addToMailQueue([[
            'from'           => (string) $config_mail_from_email,
            'from_name'      => (string) $config_mail_from_name,
            'recipient'      => $oldEmail,
            'recipient_name' => $userName,
            'subject'        => (string) ($config_app_name ?? 'RivetMSP') . ' account update for ' . $userName,
            'body'           => 'Hi ' . $e($userName) . ',<br><br>An administrator (' . $e($actingAdmin) . ') changed your ' . $app . ' account:<ul>' . $list . '</ul>If you did not expect this, contact your ' . $app . ' administrator immediately.<br><br>Thanks,<br>' . $app,
        ]]);

        return true;
    }

    /**
     * The ACCOUNT SECOND-FACTOR counter (users.user_failed_login_count; MSP-DS-37 / -140 / red-team MSP-AUTH-1, -2): reserve one attempt,
     * atomically, BEFORE a second factor (or re-authentication password) is checked: 5 per 5 minutes per account, window measured by the
     * database in UTC. Returns false when the account is out of attempts. Callers must only use it after the password was proven or from
     * a signed-in session, never for an unauthenticated guess, so nobody who lacks the password can spend an account's attempts.
     * A correct check resets it (UPDATE users SET user_failed_login_count = 0).
     */
    function secSecondFactorReserve(mysqli $mysqli, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        mysqli_query($mysqli, "UPDATE users SET
                user_failed_login_count = IF(user_failed_login_at IS NULL OR user_failed_login_at <= UTC_TIMESTAMP() - INTERVAL 300 SECOND, 1, user_failed_login_count + 1),
                user_failed_login_at = UTC_TIMESTAMP()
            WHERE user_id = $userId
              AND (user_failed_login_count < 5 OR user_failed_login_at IS NULL OR user_failed_login_at <= UTC_TIMESTAMP() - INTERVAL 300 SECOND)");

        return mysqli_affected_rows($mysqli) >= 1;
    }

    /**
     * MSP-WEB-3: re-confirm the signed-in user's own password before a change that can take the account over (email, two-factor, passkeys).
     * A stolen session cookie alone must not be enough. Failures are audited and counted like a failed sign-in.
     */
    function secReauthPassword(mysqli $mysqli, int $userId, string $password, int $userType = 1): bool
    {
        return secReauthPasswordResult($mysqli, $userId, $password, $userType) === 'ok';
    }

    /**
     * Round 2 (vault step-up and other re-checks share the account's second-factor counter): when it locks, the owner is told once an hour (activity log and
     * e-mail), because the signed-in session that spent the attempts may be a stolen one, and, without Redis (the database counter is shared), the same lock also pauses the owner's own two-factor
     * sign-in for 5 minutes. Needs Redis for the once-an-hour claim; without it nothing is sent (never a mail per request).
     */
    function secNotifyReauthLocked(mysqli $mysqli, int $userId): void
    {
        try {
            if (!function_exists('rivetFailClaim') && is_file(__DIR__ . '/redis_guards.php')) {
                require_once __DIR__ . '/redis_guards.php';
            }
            if (!function_exists('rivetFailClaim') || rivetFailClaim('reauth-locked-alert:' . $userId, 3600) !== true) {
                return;
            }
            global $config_smtp_host, $config_smtp_provider, $config_mail_from_email, $config_mail_from_name, $config_app_name, $session_user_id;
            $u = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_name, user_email FROM users WHERE user_id = $userId LIMIT 1"));
            if (!$u) {
                return;
            }
            $session_user_id = $userId;
            if (function_exists('logAction')) {
                logAction('Login', 'Re-authentication Locked', "Too many wrong password re-checks for {$u['user_name']} (vault step-up or an account change): they are paused for 5 minutes", 0, $userId);
            }
            if ((!empty($config_smtp_host) || !empty($config_smtp_provider)) && function_exists('addToMailQueue') && filter_var((string) $u['user_email'], FILTER_VALIDATE_EMAIL)) {
                $app = htmlspecialchars((string) ($config_app_name ?? 'RivetMSP'), ENT_QUOTES, 'UTF-8');
                addToMailQueue([[
                    'from'           => (string) $config_mail_from_email,
                    'from_name'      => (string) $config_mail_from_name,
                    'recipient'      => (string) $u['user_email'],
                    'recipient_name' => (string) $u['user_name'],
                    'subject'        => (string) ($config_app_name ?? 'RivetMSP') . ': several wrong password checks in your session',
                    'body'           => 'Hi ' . htmlspecialchars((string) $u['user_name'], ENT_QUOTES, 'UTF-8') . ',<br><br>A signed-in session of your ' . $app . ' account entered a wrong password several times (to reveal vault credentials or change account security). Further checks, and your own two-factor sign-in, are paused for 5 minutes. If this was not you, sign out everywhere under Account > Security and change your password.<br><br>Thanks,<br>' . $app,
                ]]);
            }
        } catch (\Throwable $e) {
            // a notification must never break the re-check itself
        }
    }

    /**
     * The same check, telling a wrong password ('wrong') from an account that is out of attempts ('locked'); 'ok' when the password is right.
     * The counter is the account second-factor counter (secSecondFactorReserve), which only a signed-in session or someone holding the password can
     * spend (MSP-AUTH-2: the mobile API sign-in no longer touches it before its password check).
     */
    function secReauthPasswordResult(mysqli $mysqli, int $userId, string $password, int $userType = 1): string
    {
        $userType = $userType === 2 ? 2 : 1;   // 1 = agent (default), 2 = client-portal login (MSP-DS-150)
        // MSP-DS-140: an attempt is reserved atomically BEFORE the password is checked (5 per 5 minutes per account, the same counter
        // as the sign-in and the mobile API), so a stolen session cannot guess the password in a loop. A correct password resets it.
        // Round 3: with Redis the re-check has its OWN counter (5 per 5 minutes, one atomic increment), so a stolen session that spends it on wrong
        // passwords no longer also locks the owner's own two-factor sign-in (users.user_failed_login_count). Without Redis the account's database
        // counter is used as before. Only a signed-in session or someone holding the password reaches here.
        if (!function_exists('rivetFailAdd') && is_file(__DIR__ . '/redis_guards.php')) {
            require_once __DIR__ . '/redis_guards.php';
        }
        $reauth_key = 'reauth:' . $userType . ':' . $userId;
        $reauth_n = (function_exists('rivetFailAdd') && function_exists('rivetRedisGuardsOn') && rivetRedisGuardsOn()) ? rivetFailAdd($reauth_key, 300) : null;   // only when the Redis module is ON (never a default-host fallback)
        if ($reauth_n !== null) {
            $reserved = $reauth_n <= 5;
        } else {
            mysqli_query($mysqli, "UPDATE users SET
                    user_failed_login_count = IF(user_failed_login_at IS NULL OR user_failed_login_at <= UTC_TIMESTAMP() - INTERVAL 300 SECOND, 1, user_failed_login_count + 1),
                    user_failed_login_at = UTC_TIMESTAMP()
                WHERE user_id = $userId AND user_type = $userType AND user_status = 1 AND user_archived_at IS NULL
                  AND (user_failed_login_count < 5 OR user_failed_login_at IS NULL OR user_failed_login_at <= UTC_TIMESTAMP() - INTERVAL 300 SECOND)");
            $reserved = mysqli_affected_rows($mysqli) >= 1;
        }
        if (!$reserved) {
            secAudit('auth.reauth_locked', $userId, 'user', $userId, 'failure', 'Password re-check refused: too many attempts');
            secNotifyReauthLocked($mysqli, $userId);

            return 'locked';
        }
        $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_password FROM users WHERE user_id = $userId AND user_type = $userType AND user_status = 1 AND user_archived_at IS NULL LIMIT 1"));
        $ok = $row && $password !== '' && password_verify($password, (string) $row['user_password']);
        if ($ok) {
            if ($reauth_n !== null) {
                rivetFailClear($reauth_key);
            } else {
                mysqli_query($mysqli, "UPDATE users SET user_failed_login_count = 0 WHERE user_id = $userId");
            }
        } else {
            secAudit('auth.reauth_failed', $userId, 'user', $userId, 'failure', 'Wrong current password on a security change');
        }

        return $ok ? 'ok' : 'wrong';
    }

    /** May a remember-me cookie stand in for the second factor for this user? Never for admins or vault users unless the setting allows it. */
    function secRememberMeMaySkipMfa(mysqli $mysqli, int $userId): bool
    {
        if (secSetting('remember_me_skips_mfa', $mysqli) === '1') {
            return true;
        }

        return !secUserHasVaultAccess($mysqli, $userId);
    }

    /**
     * Hard gate for an authenticated agent request: an account that must have two-factor, has not, and is out of grace may use only
     * the account pages needed to enrol (/agent/user/*). Everything else redirects there. In grace, a one-time notice names the deadline.
     * Call from includes/check_login.php after the user session is loaded.
     */
    function secMfaGate(mysqli $mysqli, int $userId, string $script): void
    {
        $st = secMfaEnforcementState($mysqli, $userId);
        if (!$st['applies'] || $st['enrolled']) {
            return;
        }
        if ($st['in_grace']) {
            if (empty($_SESSION['mfa_grace_notice'])) {
                $_SESSION['mfa_grace_notice'] = 1;
                $_SESSION['alert_message'] = 'Two-factor authentication is required on your account. Set it up under Account > Security before ' . date('Y-m-d', (int) $st['grace_ends']) . '.';
                $_SESSION['alert_type'] = 'warning';
            }

            return;
        }
        // Only the account pages (their own post.php included): the shared /agent/post.php and ajax.php handlers stay closed.
        if (str_starts_with($script, '/agent/user/')) {
            return;
        }
        if (function_exists('redirect')) {
            redirect('/agent/user/mfa_enforcement.php');
        }
        header('Location: /agent/user/mfa_enforcement.php');
        exit;
    }

    // ------------------------------------------------------------------------------------------------------------------------------
    // Recovery codes
    // ------------------------------------------------------------------------------------------------------------------------------

    define('SEC_RECOVERY_CODE_COUNT', 10);
    define('SEC_RECOVERY_CODE_LENGTH', 10);
    define('SEC_RECOVERY_CODE_ALPHABET', 'abcdefghjkmnpqrstuvwxyz23456789'); // no i, l, o, 0, 1

    /** Reduce user input to the bare code characters: lower case, no dashes or spaces. */
    function secRecoveryCodeNormalize(string $input): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($input)) ?? '';
    }

    /** Does the input have the shape of a recovery code (so it is not tried as a six digit TOTP code)? */
    function secLooksLikeRecoveryCode(string $input): bool
    {
        $n = secRecoveryCodeNormalize($input);

        return strlen($n) === SEC_RECOVERY_CODE_LENGTH && strspn($n, SEC_RECOVERY_CODE_ALPHABET) === strlen($n);
    }

    /**
     * Replace the user's recovery codes with ten new single-use ones. Returns the plaintext codes (xxxxx-xxxxx) - the only time they
     * exist in clear: only password_hash() values are stored. Old codes, used or not, are removed.
     *
     * @return string[]
     */
    function secRecoveryCodesGenerate(mysqli $mysqli, int $userId): array
    {
        mysqli_query($mysqli, "DELETE FROM user_recovery_codes WHERE code_user_id = $userId");
        $alphabet = SEC_RECOVERY_CODE_ALPHABET;
        $codes    = [];
        for ($i = 0; $i < SEC_RECOVERY_CODE_COUNT; $i++) {
            $raw = '';
            for ($j = 0; $j < SEC_RECOVERY_CODE_LENGTH; $j++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $hash = mysqli_real_escape_string($mysqli, password_hash($raw, PASSWORD_BCRYPT, ['cost' => 10]));
            mysqli_query($mysqli, "INSERT INTO user_recovery_codes (code_user_id, code_hash) VALUES ($userId, '$hash')");
            $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
        }

        return $codes;
    }

    /** How many unused recovery codes the user has left. */
    function secRecoveryCodesRemaining(mysqli $mysqli, int $userId): int
    {
        $r = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM user_recovery_codes WHERE code_user_id = $userId AND code_used_at IS NULL"));

        return (int) ($r[0] ?? 0);
    }

    /** Remove all of a user's recovery codes (two-factor switched off). */
    function secRecoveryCodesDelete(mysqli $mysqli, int $userId): void
    {
        mysqli_query($mysqli, "DELETE FROM user_recovery_codes WHERE code_user_id = $userId");
    }

    /**
     * Try a recovery code. True only if it matches an unused code of this user; that code is then marked used, atomically, so the same
     * code can never be accepted twice (not even by two simultaneous requests).
     */
    function secRecoveryCodeConsume(mysqli $mysqli, int $userId, string $input, string $ip = ''): bool
    {
        if (!secLooksLikeRecoveryCode($input)) {
            return false;
        }
        $code = secRecoveryCodeNormalize($input);
        $res  = mysqli_query($mysqli, "SELECT code_id, code_hash FROM user_recovery_codes WHERE code_user_id = $userId AND code_used_at IS NULL");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            if (password_verify($code, (string) $r['code_hash'])) {
                $id    = (int) $r['code_id'];
                $ipEsc = mysqli_real_escape_string($mysqli, substr($ip, 0, 45));
                mysqli_query($mysqli, "UPDATE user_recovery_codes SET code_used_at = NOW(), code_used_ip = '$ipEsc' WHERE code_id = $id AND code_used_at IS NULL");

                return mysqli_affected_rows($mysqli) === 1;
            }
        }

        return false;
    }
}
