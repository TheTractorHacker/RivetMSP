<?php
// POST   /api/v1/auth  -> login (returns token, or requires_2fa: true)
// DELETE /api/v1/auth  -> logout (revoke token)
defined('FROM_API') || die();

require_once $DOCUMENT_ROOT . '/plugins/totp/totp.php';
require_once $DOCUMENT_ROOT . '/includes/redis_guards.php';

// ── Passkey begin (GET) ──────────────────────────────────────────────────────
// Returns a WebAuthn assertion challenge stored in api_passkey_challenges.
// No authentication required — anyone can request a challenge; identity is
// proven during the completion step.
if ($method === 'GET') {
    require_once $DOCUMENT_ROOT . '/includes/webauthn.php';
    require_once $DOCUMENT_ROOT . '/includes/load_global_settings.php';

    // MSP-AUTH-15c: an anonymous call stores one short-lived row; a tighter per-address cap than the endpoint's 30/min (fails closed without Redis), and
    // the purge DELETE runs at most once a minute (Redis claim) instead of on every call.
    if (!api_rate_limit('auth_challenge_ip:' . rivetIpKey((string) getIP()), 10, 60, true)) {
        header('Retry-After: 60');
        api_error(429, 'Rate limit exceeded');
    }
    // The table is not in db.sql (created lazily). Self-healing instead of a Redis claim: a claim key can outlive the table (another install on the same
    // Redis took it, a restore, a failed CREATE) and then every call was an HTTP 500. The purge ignores a missing table; the INSERT creates it and retries once.
    $passkeyChallengeCreate = static function () use ($mysqli): void {
        mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS api_passkey_challenges (
            challenge_token VARCHAR(64)  NOT NULL PRIMARY KEY,
            challenge_b64u  VARCHAR(100) NOT NULL,
            created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    };
    if (rivetFailClaim('api-passkey-challenges-purge', 60) !== false) {
        try {
            mysqli_query($mysqli, "DELETE FROM api_passkey_challenges
                                   WHERE created_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
        } catch (\Throwable $e) {
            // table not created yet: the INSERT below creates it
        }
    }

    $challenge       = random_bytes(32);
    $challenge_b64u  = wa_b64u_encode($challenge);
    $challenge_token = bin2hex(random_bytes(32));
    $esc_token       = mysqli_real_escape_string($mysqli, $challenge_token);
    $esc_challenge   = mysqli_real_escape_string($mysqli, $challenge_b64u);

    $passkeyChallengeInsert = "INSERT INTO api_passkey_challenges
                           (challenge_token, challenge_b64u) VALUES ('$esc_token', '$esc_challenge')";
    try {
        mysqli_query($mysqli, $passkeyChallengeInsert);
    } catch (\Throwable $e) {
        if ((int) $e->getCode() !== 1146 && stripos($e->getMessage(), "doesn't exist") === false) {
            throw $e;
        }
        $passkeyChallengeCreate();
        mysqli_query($mysqli, $passkeyChallengeInsert);
    }

    api_response(200, [
        'challenge'        => $challenge_b64u,
        'timeout'          => 60000,
        'rpId'             => wa_rp_id(),
        'allowCredentials' => [],
        'userVerification' => !empty($config_passkey_mobile_require_uv) ? 'required' : 'preferred',   // MSP-DS-77 (config.php switch, off = shipped behaviour)
        'challengeToken'   => $challenge_token,
    ]);
}

// ── Logout ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    $authH = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (function_exists('getallheaders')) {
        $h = getallheaders();
        $authH = $authH ?: ($h['Authorization'] ?? $h['authorization'] ?? '');
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', $authH, $bm)) {
        $hash = mysqli_real_escape_string($mysqli, hash('sha256', $bm[1]));
        mysqli_query($mysqli, "DELETE FROM api_tokens WHERE token_hash = '$hash'");
    }
    api_response(200, ['ok' => true]);
}

if ($method !== 'POST') api_error(405, 'Method not allowed');

$body = json_decode(file_get_contents('php://input'), true) ?? [];

// ── Passkey complete (POST with passkey_response) ─────────────────────────────
if (!is_array($body)) {
    api_error(400, 'Invalid JSON body');
}
if (isset($body['passkey_response'], $body['challenge_token'])) {
    // MSP-AUTH-15d: wrong-typed JSON fields are a 400, not an uncaught TypeError (HTTP 500)
    if (!is_array($body['passkey_response']) || !is_string($body['challenge_token']) || !is_string($body['passkey_response']['id'] ?? '')
        || !is_array($body['passkey_response']['response'] ?? []) || !is_string($body['passkey_response']['response']['userHandle'] ?? '')) {
        api_error(400, 'Invalid passkey request');
    }
    require_once $DOCUMENT_ROOT . '/includes/webauthn.php';
    require_once $DOCUMENT_ROOT . '/includes/load_global_settings.php';

    $challenge_token = $body['challenge_token'];
    $esc_token = mysqli_real_escape_string($mysqli, $challenge_token);
    try {
        $row = mysqli_fetch_assoc(mysqli_query($mysqli,
            "SELECT challenge_b64u FROM api_passkey_challenges
             WHERE challenge_token = '$esc_token'
               AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE) LIMIT 1"
        ));
    } catch (\Throwable $e) {
        $row = null;   // the table does not exist yet (no challenge was ever requested): the same answer as an unknown challenge
    }
    if (!$row) api_error(400, 'Challenge not found or expired — please try again');
    mysqli_query($mysqli, "DELETE FROM api_passkey_challenges WHERE challenge_token = '$esc_token'");

    $pr = $body['passkey_response'];
    $credId = $pr['id'] ?? '';
    if (empty($credId)) api_error(400, 'Missing credential ID');

    $userHandleB64 = $pr['response']['userHandle'] ?? '';
    if (empty($userHandleB64)) api_error(400, 'No user handle — passkey may need re-registration');
    $userHandleBytes = wa_b64u_decode($userHandleB64);
    if (strlen($userHandleBytes) < 4) api_error(400, 'Invalid user handle');
    $userId = intval(unpack('N', substr($userHandleBytes, 0, 4))[1]);
    if ($userId <= 0) api_error(400, 'Could not identify user from passkey');

    $credSafe = mysqli_real_escape_string($mysqli, $credId);
    $pkRow = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT * FROM user_passkeys
         WHERE passkey_credential_id = '$credSafe' AND passkey_user_id = $userId LIMIT 1"
    ));
    if (!$pkRow) api_error(401, 'Passkey not found');

    $userRow = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT * FROM users
         WHERE user_id = $userId AND user_type = 1 AND user_status = 1
           AND user_archived_at IS NULL LIMIT 1"
    ));
    if (!$userRow) api_error(401, 'Account not found or inactive');

    // Android clients send origin as android:apk-key-hash:<base64url>
    // Build the allowed list from global config (set in config.php or admin settings)
    global $config_passkey_android_origins;
    $androidOrigins = is_array($config_passkey_android_origins ?? null)
        ? $config_passkey_android_origins : [];

    try {
        $newSignCount = wa_verify_assertion(
            $credId,
            $pr['response']['clientDataJSON']    ?? '',
            $pr['response']['authenticatorData'] ?? '',
            $pr['response']['signature']         ?? '',
            $pkRow['passkey_public_key'],
            intval($pkRow['passkey_sign_count']),
            $row['challenge_b64u'],
            $androidOrigins,
            !empty($config_passkey_mobile_require_uv)   // MSP-DS-77: true refuses presence-only assertions; default false keeps shipped apps working
        );

        $passkey_id = intval($pkRow['passkey_id']);
        mysqli_query($mysqli,
            "UPDATE user_passkeys SET passkey_sign_count = $newSignCount,
             passkey_last_used_at = NOW() WHERE passkey_id = $passkey_id"
        );

        // Issue API token
        $uid        = $userId;
        $raw_token  = bin2hex(random_bytes(32));
        $token_hash = hash('sha256', $raw_token);
        $esc_hash   = mysqli_real_escape_string($mysqli, $token_hash);
        $esc_device = mysqli_real_escape_string($mysqli, 'RivetMSP Android (passkey)');

        // Recover master key via passkey bootstrap key if available
        $master_key = null;
        $bootstrap_key = $userRow['user_passkey_bootstrap_key'] ?? null;
        if ($bootstrap_key && !empty($userRow['user_passkey_enc_ciphertext'])) {
            $pk_iv      = base64_decode($userRow['user_passkey_enc_iv']);
            $master_key = openssl_decrypt($userRow['user_passkey_enc_ciphertext'], 'aes-128-cbc', $bootstrap_key, 0, $pk_iv);
        }
        if (empty($master_key)) {
            $master_key = getCanonicalVaultKey($mysqli) ?? '';
        }

        $enc_key     = substr(hash('sha256', $raw_token . 'itflow_enc', true), 0, 16);
        $enc_iv      = random_bytes(16);
        $enc_key_str = openssl_encrypt($master_key, 'aes-128-cbc', $enc_key, 0, $enc_iv);
        $esc_enc_key = mysqli_real_escape_string($mysqli, $enc_key_str);
        $esc_enc_iv  = mysqli_real_escape_string($mysqli, bin2hex($enc_iv));

        mysqli_query($mysqli,
            "INSERT INTO api_tokens
             (token_user_id, token_hash, token_name, token_enc_master_key, token_enc_master_iv, token_created_at)
             VALUES ($uid, '$esc_hash', '$esc_device', '$esc_enc_key', '$esc_enc_iv', NOW())"
        );

        // Credential vault v3 (flag off: no-op): the token also carries the data key, wrapped with a key derived from the raw token.
        if (\RivetMSP\Crypto\VaultV3::enabled($mysqli) && ($vault_dek = \RivetMSP\Crypto\VaultV3::instanceDek($mysqli)) !== null) {
            $esc_tok_dek = mysqli_real_escape_string($mysqli, \RivetMSP\Crypto\VaultV3::wrapForToken($vault_dek, $raw_token));
            mysqli_query($mysqli, "UPDATE api_tokens SET token_enc_dek = '$esc_tok_dek' WHERE token_hash = '$esc_hash'");
        }

        logAction('Login', 'Success', "{$userRow['user_name']} logged in via passkey (mobile API)");

        api_response(200, [
            'token' => $raw_token,
            'user'  => [
                'id'    => $uid,
                'name'  => $userRow['user_name'],
                'email' => $userRow['user_email'],
                'type'  => intval($userRow['user_type']),
            ],
        ]);
    } catch (Throwable $e) {
        $err = preg_replace("/['\\']/", '', $e->getMessage());
        logAction('Login', 'Failed', "Mobile passkey auth failed for user $userId: $err");
        api_error(401, 'Passkey authentication failed');
    }
}

// ── Password login ────────────────────────────────────────────────────────────
// MSP-AUTH-15d: fields of the wrong JSON type are the same 400 as missing ones (trim() on an array used to throw, an HTTP 500).
$username = is_string($body['username'] ?? '') ? trim($body['username'] ?? '') : '';
$password = is_string($body['password'] ?? '') ? trim($body['password'] ?? '') : '';
$totp     = is_string($body['totp_code'] ?? '') ? trim($body['totp_code'] ?? '') : '';
$device   = is_string($body['device_name'] ?? 'Mobile App') ? trim($body['device_name'] ?? 'Mobile App') : 'Mobile App';

if (!$username || !$password) api_error(400, 'username and password required');

$api_t0 = microtime(true);   // MSP-AUTH-7: a failed sign-in takes a constant minimum time
require_once $DOCUMENT_ROOT . '/includes/redis_guards.php';
$api_ip = (string) getIP();

$esc_user = mysqli_real_escape_string($mysqli, $username);
$sql      = mysqli_query($mysqli,
    "SELECT user_id, user_name, user_email, user_type, user_password,
            user_specific_encryption_ciphertext, user_token,
            user_failed_login_count, user_failed_login_at
     FROM users
     WHERE (user_name = '$esc_user' OR user_email = '$esc_user')
     AND user_type = 1
     AND user_status = 1
     AND user_archived_at IS NULL
     ORDER BY (user_email = '$esc_user') DESC, user_id ASC
     LIMIT 1"   /* MSP-DS-141: a row whose email matches wins over one that merely carries the same display name */
);
$user = mysqli_fetch_assoc($sql);

// ── Password-guess limit (MSP-AUTH-2 / -5, red-team 2026-11-21; round 2) ──────────────────────────────────────────────
// The account is resolved FIRST and the attempt is reserved on the RESOLVED account (rivetAuthFail*, "api" channel), so every spelling the
// database matches (accents, case, display name, e-mail) shares ONE bucket; an unknown identifier gets a folded-text bucket that behaves the same,
// so a lockout cannot be used to find out which names are accounts. The reservation is atomic (parallel guesses cannot overshoot), made BEFORE the
// password is checked and given back when it was right. It never touches users.user_failed_login_count: that counter guards the account's second
// factor and re-authentication (web MFA step, secReauthPassword), and it used to be incremented here before the password was checked, so an
// unauthenticated caller could lock any MFA agent out of web sign-in. Five per address (IPv6: /64) per account per 5 minutes; 40 per account
// (from anywhere, one address adds at most 3) per 10 minutes. This endpoint already fails closed without Redis.
$api_identity = rivetAuthIdentityKey($user ? (int) $user['user_id'] : null, $username, $mysqli);
// Round 5: an address that already signed this account in lives in a Redis marker (30 days), so an owner is not locked out by a neighbour spraying the same
// IPv6 /48, and a failure-only per-/48 bucket bounds identity-independent spraying. Round 6: the bucket also covers an IPv4 address; the marker is keyed on the /48
// (a phone that changes /64 inside its carrier's /48 stays trusted), is written only after a COMPLETE sign-in (password, TOTP, MFA policy), and lives under its own
// prefix so "Clear rate-limit counters" does not wipe it.
// Round 7: trust is a LEVEL as on the web form: the exact address (IPv6: /64) skips the per-identity /48 cap and the /48 bucket; the same /48 alone skips only the /48 bucket.
$api_trusted = static fn (bool $net = false): bool => rivetTrustHas('api', $api_identity, $api_ip, $net);
[$api_n48, $api_w48] = rivetIp48Add('api', $api_ip);
if ($api_n48 > 60 && !$api_trusted(true)) {
    rivetIp48Refund('api', $api_ip);   // round 6: a request this bucket refuses never reached a password check, so it is not counted
    // Round 7: ONE admin-visible event per trip (the bucket counts attempts that did not end in a sign-in, so a shared address or /48 trips it only after 60 FAILED attempts in 5 minutes)
    if (rivetLogOnce('api-ip48-trip:' . rivetIpAggregateKey($api_ip), 300)) {
        $session_user_id = 0;
        logAction('API', 'Network Throttled', 'Mobile sign-in from devices not previously signed in on ' . sanitizeInput(rivetIpAggregateKey($api_ip)) . ' is paused for a few minutes: more than 60 failed attempts from that network');
    }
    $api_res = ['wait' => $api_w48, 'by' => 'agg', 'contributed' => false, 'agg_added' => false];
} else {
    $api_res = rivetAuthFailReserve('api', $api_identity, $api_ip, 5, 40, 3);
}
if ($api_res['wait'] > 0 && $api_res['by'] === 'agg' && $api_trusted()) {
    $api_res = rivetAuthFailReserve('api', $api_identity, $api_ip, 5, 40, 3, true);
}
if ($api_res['wait'] > 0) {
    // Round 7: a refusal by the /48 bucket or the account ceiling depends on whether this client is trusted for THAT account, so it is answered exactly like a wrong
    // password (401, same body, at once: no sleep, a refused request must not hold a worker). Only the per-address refusals keep the 429.
    if (in_array($api_res['by'], ['agg', 'acct'], true)) {
        rivetLoginRefusalFloor($api_t0, (string) $api_ip, 'api');   // Round 8: same minimum latency as a wrong password, capped per /48
        api_error(401, 'Invalid credentials');
    }
    api_error(429, 'Too many failed attempts. Try again in 5 minutes.');
}

// ── Password verification (constant-time to prevent user enumeration) ─────────
// Always call password_verify — even for non-existent users — so timing is
// indistinguishable between "wrong username" and "wrong password". This must run
// unconditionally, BEFORE the `!$user ||` check below — PHP's `||` short-circuits,
// so folding the call into that condition would skip password_verify() entirely
// for a nonexistent user and reintroduce the exact timing oracle this comment
// describes preventing.
// New and rehashed staff passwords are Argon2id (64 MiB, t=3), so the dummy for an unknown user is an Argon2id hash of the same cost.
// An account still on its old bcrypt hash moves to Argon2id at its next successful sign-in. (A failure is also padded to a 400 ms floor below.)
$dummy_hash = '$argon2id$v=19$m=65536,t=3,p=1$N1VaRC5XUEdVbnU5Z2UubA$C4R2R3xEKv6O2YVS6Sq6jZL+L90lDoCQBl+nigKL/t8';
$hash_to_check = $user ? $user['user_password'] : $dummy_hash;
$password_ok = password_verify($password, $hash_to_check);

if (!$user || !$password_ok) {
    // the failure was already counted by the reservation. Round 3: the activity-log row is its OWN type ('API' / 'Login Failed', not 'Login' / 'Failed'), so mobile
    // sign-in failures no longer count toward the WEB form's per-address lockout (a misbehaving app, or anyone behind the same office NAT, could lock the web
    // sign-in out for everyone on that address), and it is written once per address key and account per 5 minutes (Redis, APCu or a marker file when neither is up).
    $session_ip = sanitizeInput($api_ip);
    // Round 4: bounded per ADDRESS KEY as well (a caller that varies the username used to write one row per request): at most 5 rows per address key per 5 minutes,
    // each also an auth.login_failed audit event (webhooks, event rules and the audit chain), which the type-separation had silently cut off.
    if (rivetLogOnce('api-login-failed:' . rivetIpKey($api_ip) . ':' . $api_identity, 300)
        && (rivetFailAdd('api-login-failed-n:' . rivetIpAggregateKey($api_ip), 300) ?? 1) <= 5) {
        $session_user_id = 0;   // round 5: the actor of a failed sign-in is nobody (as on the web path); the targeted account is the ENTITY id below, never the actor
        logAction('API', 'Login Failed', 'Failed mobile API sign-in for ' . substr(preg_replace('/[^\x20-\x7e]/', '?', $username), 0, 80), 0, $user ? (int) $user['user_id'] : 0);
        $session_user_id = 0;
    }
    rivetLoginFailFloor($api_t0);
    api_error(401, 'Invalid credentials');
}
rivetAuthFailRefund('api', $api_identity, $api_ip, $api_res['contributed'], !empty($api_res['agg_added']));
rivetIp48Refund('api', $api_ip);

// ── 2FA (TOTP) ───────────────────────────────────────────────────────────────
// The failure counter is NOT reset by a correct password alone: with 2FA enabled the
// second factor must pass first, otherwise the TOTP code could be brute-forced with no
// counting, logging or lockout.
$uid = intval($user['user_id']);
require_once __DIR__ . '/../../includes/security_crypto.php';
require_once __DIR__ . '/../../includes/security_policy.php';
$totp_secret = secUserTotpSecret($user['user_token'] ?? '', $uid);   // wrapped or legacy plaintext
// MSP-DS-143: a stored second-factor seed that cannot be decrypted must not read as "no 2FA": fail closed.
if (empty($totp_secret) && trim((string) ($user['user_token'] ?? '')) !== '') {
    logAction('Login', 'Failed', "{$user['user_name']} was refused a mobile API token: the stored two-factor seed could not be read (MFA Failed)");
    api_error(403, 'Your two-factor setup could not be read. Ask an administrator to reset it.');
}
if (!empty($totp_secret)) {
    if (empty($totp)) {
        api_response(200, ['requires_2fa' => true]);   // nothing is counted for a request that carries no code
    }
    // The password was right, so this is a second-factor guess: reserve an attempt on the account's database counter (5 per 5 minutes,
    // atomic, shared with the web code step and re-authentication). Only a caller who holds the password gets this far.
    if (!secSecondFactorReserve($mysqli, $uid)) {
        api_error(429, 'Too many failed attempts. Try again in 5 minutes.');
    }
    $api_mfa_reserved = true;
    // A single-use recovery code (xxxxx-xxxxx) is accepted in place of the six digit code.
    $totp_via_recovery = secLooksLikeRecoveryCode($totp) && !ctype_digit($totp) && secRecoveryCodeConsume($mysqli, $uid, $totp, (string) getIP());
    if ($totp_via_recovery) {
        logAction('Login', 'MFA Recovery Code', "{$user['user_name']} used a MFA recovery code on mobile API login", 0, $uid);
        secAudit('auth.recovery_code_used', $uid, 'user', $uid, 'success', "{$user['user_name']} used a MFA recovery code (mobile API)");
    }
    // +/-1 time step (30 s either side) instead of the web default of +/-3
    if (!$totp_via_recovery && !TokenAuth6238::verifyOnce($totp_secret, $totp, 1)) {
        logAction('Login', 'Failed', "{$user['user_name']} failed 2FA on mobile API login (MFA Failed)");   // already counted above
        api_error(401, 'Invalid 2FA code');
    }
}

// MSP-INJ-16: the sign-in MFA policy applies here too. An account that must have two-factor but has not enrolled (and is out of its grace period) must not
// get an API token by password alone: the web app refuses it the same way (secMfaGate). Enrolled accounts already passed the TOTP step above.
$mfa_state = secMfaEnforcementState($mysqli, $uid);
if ($mfa_state['applies'] && !$mfa_state['enrolled'] && !$mfa_state['in_grace']) {
    logAction('Login', 'Failed', "{$user['user_name']} was refused a mobile API token: two-factor is required but not set up (MFA Failed)");
    api_error(403, 'Two-factor authentication is required for your account. Set it up in the web app (Account > Security), then sign in again.');
}

// A stored hash that is out of date (bcrypt, or weaker Argon2 parameters) is replaced now that the password is known to be right.
secPasswordRehashIfNeeded($mysqli, $uid, $password, (string) $user['user_password']);
secUserTotpRewrap($mysqli, $uid, $user['user_token'] ?? null);

// ── Reset the second-factor counter on success (the code was reserved above and was right) ─────
if (!empty($api_mfa_reserved)) {
    mysqli_query($mysqli, "UPDATE users SET user_failed_login_count = 0 WHERE user_id = $uid");
}

// ── Issue token ───────────────────────────────────────────────────────────────
$raw_token  = bin2hex(random_bytes(32));
$token_hash = hash('sha256', $raw_token);
$esc_hash   = mysqli_real_escape_string($mysqli, $token_hash);
$esc_device = mysqli_real_escape_string($mysqli, substr($device, 0, 100));

// Derive and store master encryption key
$master_key  = vaultLoginMasterKey($mysqli, $uid, $user['user_specific_encryption_ciphertext'] ?? '', $password);
$enc_key     = substr(hash('sha256', $raw_token . 'itflow_enc', true), 0, 16);
$enc_iv      = random_bytes(16);
$enc_key_str = openssl_encrypt($master_key ?: '', 'aes-128-cbc', $enc_key, 0, $enc_iv);
$esc_enc_key = mysqli_real_escape_string($mysqli, $enc_key_str);
$esc_enc_iv  = mysqli_real_escape_string($mysqli, bin2hex($enc_iv));

mysqli_query($mysqli,
    "INSERT INTO api_tokens
     (token_user_id, token_hash, token_name, token_enc_master_key, token_enc_master_iv, token_created_at)
     VALUES ($uid, '$esc_hash', '$esc_device', '$esc_enc_key', '$esc_enc_iv', NOW())"
);

// Credential vault v3 (flag off: no-op): the token also carries the data key, wrapped with a key derived from the raw token.
if (\RivetMSP\Crypto\VaultV3::enabled($mysqli) && ($vault_dek = \RivetMSP\Crypto\VaultV3::instanceDek($mysqli)) !== null) {
    $esc_tok_dek = mysqli_real_escape_string($mysqli, \RivetMSP\Crypto\VaultV3::wrapForToken($vault_dek, $raw_token));
    mysqli_query($mysqli, "UPDATE api_tokens SET token_enc_dek = '$esc_tok_dek' WHERE token_hash = '$esc_hash'");
}

rivetTrustSet('api', $api_identity, $api_ip);   // round 6: only now (after the second factor and the MFA policy)

api_response(200, [
    'token' => $raw_token,
    'user'  => [
        'id'    => $uid,
        'name'  => $user['user_name'],
        'email' => $user['user_email'],
        'type'  => intval($user['user_type']),
    ],
]);
