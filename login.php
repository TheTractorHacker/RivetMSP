<?php

// Unified login (Agent + Client) using one email & password

$csp_nonce = base64_encode(random_bytes(16));
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");

if (!file_exists('config.php')) {
    header("Location: /setup");
    exit();
}

require_once "config.php";
// MSP-DS-183: installation-specific CSP sources come from config.php ($config_csp_img_src, $config_csp_cloudflare_insights)
require_once __DIR__ . '/includes/csp_policies.php';
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$csp_nonce'" . cspCloudflareScript() . "; style-src 'self' 'unsafe-inline'; " . cspImgSrc() . "; connect-src 'self'" . cspCloudflareConnect());

require_once "functions.php";
require_once "plugins/totp/totp.php";
require_once "includes/security_crypto.php";
require_once "includes/security_policy.php";
require_once "includes/security_sessions.php";

if (session_status() === PHP_SESSION_NONE) {
    // HttpOnly, Secure on HTTPS, strict mode, SameSite=Lax; cookie lifetime = the absolute session lifetime.
    secSessionIniApply($mysqli ?? null, ($config_https_only || !isset($config_https_only)));

    session_start();
}

if (!isset($config_enable_setup) || $config_enable_setup == 1) {
    header("Location: /setup");
    exit();
}

if (
    $config_https_only
    && (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on')
    && (!isset($_SERVER['HTTP_X_FORWARDED_PROTO']) || $_SERVER['HTTP_X_FORWARDED_PROTO'] !== 'https')
) {
    echo "Login is restricted as RivetMSP defaults to HTTPS-only for enhanced security. To login using HTTP, modify the config.php file by setting config_https_only to false. However, this is strongly discouraged, especially when accessing from potentially unsafe networks like the internet.";
    exit;
}

require_once "includes/inc_set_timezone.php";

$session_ip = sanitizeInput(getIP());
// Round 5: ONE refusal body for every 'wrong password' outcome (indentation differences used to tell a correct password for a portal-off / SSO account apart by length)
$login_refusal_html = "\n              <div class='alert alert-danger'>\n                Incorrect username or password. If you are sure your password is right, wait a few minutes and try again.\n              </div>";
$session_user_agent = sanitizeInput($_SERVER['HTTP_USER_AGENT'] ?? '');

// IMPORTANT (Option B support): ensure this exists in this scope so logAction() can use it
$session_user_id = intval($_SESSION['user_id'] ?? 0);

// Per-address lockout from the logs table (15 failed sign-ins in 10 minutes). MSP-AUTH-10 (round 2): the logs table has no index on
// (log_ip, log_type, log_created_at), so this COUNT is a table scan; with Redis up it runs at most once every 5 seconds per address (a "clean" claim)
// and a lockout it finds is remembered for a minute, so a flood of requests no longer scans the table once each. Redis down: it runs every time, as before.
require_once __DIR__ . '/includes/redis_guards.php';
$login_ip_key = rivetIpKey($session_ip);
$failed_login_count = 0;
if (rivetFailPeek('login-ip-locked:' . $login_ip_key)[0] > 0) {
    $failed_login_count = 15;
} elseif (rivetFailClaim(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 'login-ip-scan:' . $login_ip_key : 'login-ip-scan-get:' . $login_ip_key, 5) !== false) {   // round 6: a GET (any /64 can send one) has its own claim, so it can never use up the sign-in POST's full scan slot
    // Round 3: counted per address KEY (IPv6: the /64), so rotating addresses inside one /64 cannot dodge the lockout (it used to count the exact address)
    $failed_login_count = rivetLogCountByIpKey($mysqli, $session_ip, "log_type IN ('Login', 'Client Login') AND log_action IN ('Failed', 'MFA Failed') AND log_created_at > (NOW() - INTERVAL 10 MINUTE)", 500, 15, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 20 : 1);   // round 5: a plain GET (any /64 can send one) reads ONE page; the guess POSTs read up to 20
    if ($failed_login_count >= 15) {
        rivetFailAdd('login-ip-locked:' . $login_ip_key, 60);
    }
}

if ($failed_login_count >= 15) {
    // MSP-AUTH-10: ONE "Blocked" row per address KEY (IPv6: per /64, round 3) per lockout window, not one per request or per address of a /64. Redis claims the
    // window first; with Redis down the logs table itself says whether a row exists.
    $blocked_first = rivetFailClaim('login-blocked:' . $login_ip_key, 600);
    if ($blocked_first === null) {
        $blocked_first = rivetLogCountByIpKey($mysqli, $session_ip, "log_type = 'Login' AND log_action = 'Blocked' AND log_created_at > (NOW() - INTERVAL 10 MINUTE)") === 0;
    }
    if ($blocked_first) {
        logAction("Login", "Blocked", "$session_ip was blocked access to login due to IP lockout");
    }
    header("HTTP/1.1 429 Too Many Requests");
    exit("<h2>$config_app_name</h2>Your IP address has been blocked due to repeated failed login attempts. Please try again later. <br><br>This action has been logged.");
}

// Settings
$sql_settings = mysqli_query($mysqli, "
    SELECT settings.*, companies.company_name, companies.company_logo
    FROM settings
    LEFT JOIN companies ON settings.company_id = companies.company_id
    WHERE settings.company_id = 1
");
$row = mysqli_fetch_assoc($sql_settings);

$company_name          = $row['company_name'];
$company_logo          = $row['company_logo'];
$config_start_page     = nullable_htmlentities($row['config_start_page']);
$config_login_message  = nullable_htmlentities($row['config_login_message']);

$config_smtp_provider   = $row['config_smtp_provider'];
$config_smtp_host       = $row['config_smtp_host'];
$config_smtp_port       = intval($row['config_smtp_port']);
$config_smtp_encryption = $row['config_smtp_encryption'];
$config_smtp_username   = $row['config_smtp_username'];
$config_smtp_password   = decryptSetting((string) ($row['config_smtp_password'] ?? ''));
$config_mail_from_email = sanitizeInput($row['config_mail_from_email']);
$config_mail_from_name  = sanitizeInput($row['config_mail_from_name']);

$config_client_portal_enable     = intval($row['config_client_portal_enable']);
$config_login_remember_me_expire = intval($row['config_login_remember_me_expire']);

$config_login_key_required = $row['config_login_key_required'];
$config_login_key_secret   = decryptSetting((string) ($row['config_login_key_secret'] ?? ''));

$azure_client_id = $row['config_azure_client_id'] ?? null;
$oidc_portal_ready = (int) ($row['config_oidc_enabled'] ?? 0) === 1
    && !empty($row['config_oidc_issuer']) && !empty($row['config_oidc_client_id']) && !empty($row['config_oidc_client_secret']);

$config_theme = nullable_htmlentities($row['config_theme'] ?? 'teal');

// Map AdminLTE theme name → RGB for the login-page gradient
$_theme_rgb_map = [
    'teal'      => '13, 148, 136',
    'primary'   => '0, 123, 255',
    'lightblue' => '60, 141, 188',
    'blue'      => '0, 123, 255',
    'green'     => '40, 167, 69',
    'cyan'      => '23, 162, 184',
    'yellow'    => '255, 193, 7',
    'red'       => '220, 53, 69',
    'orange'    => '253, 126, 20',
    'purple'    => '111, 66, 193',
    'indigo'    => '102, 16, 242',
    'pink'      => '232, 62, 140',
    'black'     => '52, 58, 64',
    'gray-dark' => '52, 58, 64',
    'gray'      => '108, 117, 125',
];
$_login_accent_rgb = $_theme_rgb_map[$config_theme] ?? '13, 148, 136';

// The same accent as the rest of the app (Admin > Appearance: a custom hex wins over the preset). Without it this page's buttons
// kept the stylesheet's default teal whatever colour the company had chosen. Button shades match RivetIT's sign-in page.
require_once __DIR__ . '/includes/theme_accent.php';
$_login_accent_hex = itflow_theme_accent_hex($config_theme, $row['config_theme_accent_custom'] ?? null);
if ($_login_accent_hex !== '') {
    $_login_accent_rgb = hexdec(substr($_login_accent_hex, 1, 2)) . ', ' . hexdec(substr($_login_accent_hex, 3, 2)) . ', ' . hexdec(substr($_login_accent_hex, 5, 2));
}
$_login_mix = static function (string $rgb, float $k): string {
    return implode(', ', array_map(static fn($v) => (int) round((int) $v * $k), explode(',', $rgb)));
};
$_login_btn_rgb = $_login_mix($_login_accent_rgb, .72);
$_login_btn_hover_rgb = $_login_mix($_login_accent_rgb, .6);

$response         = null;
$login_notice_html = '';
if (!empty($_SESSION['login_notice'])) {
    // why the previous session ended (idle timeout, maximum length, signed out elsewhere); kept apart from $response, which gates sign-in
    $login_notice_html = "<div class='alert alert-info'>" . htmlspecialchars((string) $_SESSION['login_notice'], ENT_QUOTES) . "</div>";
    unset($_SESSION['login_notice']);
}
$token_field      = null;
$show_role_choice = false;

$email    = '';
$password = ''; // only ever used in the initial POST request

// Helpers
function pendingExpired($sess, $ttl_seconds = 120) {
    return !$sess || empty($sess['created']) || (time() - intval($sess['created']) > $ttl_seconds);
}

// POST handling
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['login']) || isset($_POST['role_choice']) || isset($_POST['mfa_login']))) {

    require_once __DIR__ . '/includes/redis_guards.php';
    $login_t0 = microtime(true);   // MSP-AUTH-7: a failed sign-in is padded to a constant minimum time (rivetLoginFailFloor)

    // MSP-AUTH-14 (login CSRF, round 2): a sign-in form posted from another site would sign the visitor in to the ATTACKER's account. Every current browser
    // says where a POST came from (Sec-Fetch-Site, Origin); a request that says it is cross-site is refused before anything is read. A request that
    // sends neither header (curl, old clients, a privacy setting that strips them) is allowed as before: the remember-me, passkey and SSO flows
    // are other scripts and are not touched.
    $csrf_origin_bad = false;
    $csrf_sfs = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    if ($csrf_sfs !== '') {
        // Round 3: when the browser says where the request came from, THAT decides (it cannot be forged by a page, and it does not depend on what Host the proxy
        // in front of the app passes on): same-origin and none (typed or bookmarked) are fine, same-site and cross-site are not.
        $csrf_origin_bad = !in_array($csrf_sfs, ['same-origin', 'none'], true);
    } elseif (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '') {
        $origin_host = strtolower((string) (parse_url((string) $_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) ?? ''));
        $origin_port = parse_url((string) $_SERVER['HTTP_ORIGIN'], PHP_URL_PORT);
        $origin_hp   = $origin_host . ($origin_port ? ':' . $origin_port : '');
        $own_hosts   = array_filter([strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')), strtolower((string) ($config_base_url ?? ''))]);
        if (!empty($_SERVER['HTTP_X_FORWARDED_HOST']) && defined('CONST_TRUSTED_PROXIES') && function_exists('ipInTrustedList')) {
            // behind a proxy that rewrites Host: the host the browser used, believed only when the peer is a listed trusted proxy
            $tp = is_string(CONST_TRUSTED_PROXIES) ? explode(',', CONST_TRUSTED_PROXIES) : (array) CONST_TRUSTED_PROXIES;
            if (ipInTrustedList((string) ($_SERVER['REMOTE_ADDR'] ?? ''), $tp)) {
                $own_hosts[] = strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_HOST'])[0]));
            }
        }
        $own_hosts   = array_merge($own_hosts, array_map(static fn ($h) => preg_replace('/:(80|443)$/', '', $h), $own_hosts));
        $csrf_origin_bad = $origin_host === '' || !in_array($origin_hp, $own_hosts, true);
    }
    if ($csrf_origin_bad) {
        // logged once per address per 10 minutes, and NOT as 'Failed' (that counts toward the visitor's own IP lockout, which a hostile page could then trigger)
        if (rivetFailClaim('login-csrf:' . $login_ip_key, 600) === true) {
            logAction('Login', 'Cross-site Refused', 'A sign-in form post from another site was refused');
        }
        header('HTTP/1.1 403 Forbidden');
        exit('<h2>' . htmlspecialchars((string) $config_app_name, ENT_QUOTES) . '</h2>This sign-in request came from another site and was refused. Open the sign-in page directly and try again.');
    }
    $role_choice = $_POST['role_choice'] ?? null;
    if (!is_string($role_choice)) {
        $role_choice = null;
    }

    $is_login_step = isset($_POST['login']);
    $is_role_step  = isset($_POST['role_choice']) && !$is_login_step && !isset($_POST['mfa_login']);
    $is_mfa_step   = isset($_POST['mfa_login']);

    // -----------------------------------
    // STEP 2: ROLE CHOICE (no email/pass)
    // -----------------------------------
    if ($is_role_step) {

        $posted_token = $_POST['pending_login_token'] ?? '';
        $sess = $_SESSION['pending_dual_login'] ?? null;

        if (pendingExpired($sess) || !is_string($posted_token) || empty($posted_token) || empty($sess['token']) || !hash_equals($sess['token'], $posted_token)) {
            unset($_SESSION['pending_dual_login']);
            header("HTTP/1.1 401 Unauthorized");
            $response = "
              <div class='alert alert-danger'>
                Your login session expired. Please sign in again.
              </div>";
        } else {
            $email = sanitizeInput($sess['email'] ?? '');
        }
    }

    // -----------------------------------
    // STEP 3: MFA SUBMIT (no email/pass)
    // -----------------------------------
    if ($is_mfa_step && empty($response)) {

        $posted_token = $_POST['pending_mfa_token'] ?? '';
        $sess = $_SESSION['pending_mfa_login'] ?? null;

        if (pendingExpired($sess) || !is_string($posted_token) || empty($posted_token) || empty($sess['token']) || !hash_equals($sess['token'], $posted_token)) {
            unset($_SESSION['pending_mfa_login']);
            header("HTTP/1.1 401 Unauthorized");
            $response = "
              <div class='alert alert-danger'>
                Your MFA session expired. Please sign in again.
              </div>";
        } else {
            // MSP-DS-37: the code step is limited per account (and per pending sign-in), not only per IP. An attempt is reserved
            // atomically before the code is checked (5 per 5 minutes per account, shared with the mobile API sign-in); a correct code
            // resets it. A pending sign-in also dies after 5 wrong codes and keeps its original expiry (it used to slide forward).
            $mfa_uid = intval($sess['agent_user_id'] ?? 0);
            $mfa_reserved = false;
            if ($mfa_uid > 0 && intval($sess['mfa_attempts'] ?? 0) < 5) {
                $mfa_reserved = secSecondFactorReserve($mysqli, $mfa_uid);
            }
            if (!$mfa_reserved) {
                unset($_SESSION['pending_mfa_login']);
                header("HTTP/1.1 429 Too Many Requests");
                $response = "
                  <div class='alert alert-danger'>
                    Too many two-factor attempts. Please wait a few minutes and sign in again.
                  </div>";
            } else {
                $email = sanitizeInput($sess['email'] ?? '');
                $role_choice = 'agent';
            }
        }
    }

    // -----------------------------------
    // STEP 1: INITIAL CREDENTIALS
    // -----------------------------------
    if ($is_login_step && empty($response)) {
        // MSP-AUTH-6: an array (email[]=x, password[]=x) is the same 401 as any other bad credential, decided BEFORE any lookup (it used to
        // reach password_verify() only for a real account and throw a TypeError, a 500 that told real accounts from unknown ones)
        $malformed_credentials = !is_string($_POST['email'] ?? '') || !is_string($_POST['password'] ?? '');
        $email    = $malformed_credentials ? '' : sanitizeInput($_POST['email'] ?? '');
        $password = $malformed_credentials ? '' : (string) ($_POST['password'] ?? '');

        if ($malformed_credentials || empty($email) || empty($password) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($malformed_credentials) {
                // Round 3: bounded like every other refusal. The per-address (IPv6: /64) rate limit counts it, and at most 3 rows (and audit events) are written per
                // address key per 5 minutes; with Redis down no row is written (a request that costs the caller nothing must not write to the database either).
                // Round 4: its own bucket (60 per 5 minutes): malformed posts no longer burn the per-address sign-in budget that real users share behind one NAT
                $malformed_rl = ['allowed' => (rivetFailAdd('login-malformed-rl:' . $login_ip_key, 300) ?? 0) <= 60, 'retry_after' => 300];
                if (!$malformed_rl['allowed']) {
                    header("HTTP/1.1 429 Too Many Requests");
                    header('Retry-After: ' . max(1, (int) $malformed_rl['retry_after']));
                    exit('Too many sign-in attempts. Please wait a few minutes and try again.');
                }
                $malformed_n = rivetFailAdd('login-malformed:' . $login_ip_key, 300);
                if ($malformed_n !== null && $malformed_n <= 3) {
                    logAction("Login", "Failed", "Failed login attempt with malformed credentials");
                }
            }
            // MSP-AUTH-10/-7 (round 2): no 0.4 s pad here. Nothing is looked up on this path, so there is no timing to hide, and a pad only
            // let an unthrottled caller hold a PHP worker per request. It returns at once, as it did before the floor existed.
            header("HTTP/1.1 401 Unauthorized");
            $response = $login_refusal_html;
        } else {
            // Password-guessing throttle (Redis through RivetCore; open if Redis is unavailable). MSP-AUTH-8: per address (IPv6: its /64) and per ACCOUNT,
            // keyed on the resolved account so every spelling of the e-mail shares one bucket; an attempt is reserved atomically here and given back
            // when the password turns out to be right. The account-wide ceiling is skipped for a trusted client (valid remember-me cookie, an address that
            // signed in to this account before), so a distributed attacker who fills it cannot keep the owner out.
            $login_ip      = (string) getIP();
            $login_ids     = [];
            $login_owner_email = '';
            $res_ids       = mysqli_query($mysqli, "SELECT user_id, user_email FROM users WHERE user_email = '$email' ORDER BY user_id LIMIT 20");
            while ($res_ids && ($rid = mysqli_fetch_row($res_ids))) {
                $login_ids[] = (int) $rid[0];
                $login_owner_email = $login_owner_email !== '' ? $login_owner_email : (string) $rid[1];   // the stored spelling, not the typed one
            }
            $login_identity = rivetAuthIdentityKey($login_ids[0] ?? null, $email, $mysqli);
            // Round 7: the answer is a trust LEVEL. 2 = a valid remember-me cookie, or the Redis marker of a complete sign-in from THIS address (IPv6: this /64): skips the
            // per-identity /48 cap, the account ceiling and the /48 bucket. 1 = the marker of a complete sign-in from elsewhere in the same /48: skips ONLY the identity-independent
            // /48 bucket (any stranger in a shared /48 has it). The logs-table fallback is gone: it scanned the unindexed `logs` table on demand, could not tell a Success row from
            // before a password change, and re-derived trust that rivetTrustClearForUser() had just ended. A client with no marker simply waits out a trip.
            $login_bypass = static function () use ($mysqli, $login_ids, $login_ip, $config_login_remember_me_expire): int {
                if ($login_ids === []) {
                    return 0;   // an unknown e-mail is never trusted and costs nothing
                }
                if (!empty($_COOKIE['rememberme']) && is_string($_COOKIE['rememberme'])
                    && secRememberMeValidFor($mysqli, $login_ids, $_COOKIE['rememberme'], max(1, (int) $config_login_remember_me_expire))) {
                    return 2;
                }
                $lvl = 0;
                foreach ($login_ids as $tid) {
                    if (rivetTrustHas('web', 'u' . $tid, $login_ip)) {
                        return 2;
                    }
                    if (rivetTrustHas('web', 'u' . $tid, $login_ip, true)) {
                        $lvl = 1;
                    }
                }

                return $lvl;
            };
            $login_res  = rivetLoginThrottle($login_identity, $login_ip, $login_bypass);
            $login_wait = $login_res['wait'];
            // Round 6: a refusal by the /48 or the account ceiling is decided by whether THIS client is trusted for that account, so a 429 for some e-mails and a normal
            // answer for others (from the same address) told an attacker which accounts the address had signed in to. Those refusals return the same 401 body as a wrong
            // password. Round 7: (a) they answer AT ONCE: the 1.0 s floor parked a PHP worker per refused request (one /48 could hold them all), and only a real password check
            // needs the floor; (b) while the /48 is over its bucket the per-address refusal ('addr') is uniform too, because a trusted request reaches it and an untrusted one is
            // refused as 'agg'; only 'ip' (the identity-independent per-address limiter) keeps the 429.
            $login_uniform = $login_wait > 0 && (in_array($login_res['by'], ['agg', 'acct'], true) || ($login_res['by'] === 'addr' && !empty($login_res['over48'])));
            if ($login_wait > 0 && !$login_uniform) {
                header("HTTP/1.1 429 Too Many Requests");
                header("Retry-After: $login_wait");
            }
            if ($login_wait > 0) {
                // MSP-AUTH-10 (round 2): ONE "Throttled" row per address per account per 5 minutes, not one per request. No Redis = no row (a refused
                // request is free for the attacker, so it must not write to the database either).
                // Round 3: when the per-ADDRESS limiter refuses (by 'ip') the attacker picks the identity, so the claim is on the address key alone; a refusal by
                // the per-address or per-account reservation keeps the per-identity claim, and at most 5 such rows are written per address key per 5 minutes.
                // Round 5: a refusal by the /48 ('agg') or the account ('acct') is keyed on the /48 (IPv4: the address), not the /64: one /48 has 65 536 /64s, and each fresh one
                // used to get its own claim and its own 5 rows, so a sprayer wrote a database row per request at line rate.
                $throttle_key = in_array($login_res['by'], ['agg', 'acct'], true) ? rivetIpAggregateKey($login_ip) : $login_ip_key;
                $throttle_claim = $login_res['by'] === 'ip'
                    ? rivetFailClaim('login-throttled-ip:' . $login_ip_key, 300)
                    : rivetFailClaim('login-throttled:' . $throttle_key . ':' . $login_identity, 300);
                if ($throttle_claim === true && ($login_res['by'] === 'ip' || (rivetFailAdd('login-throttled-n:' . $throttle_key, 300) ?? 99) <= 5)) {
                    logAction("Login", "Throttled", "Too many sign-in attempts for $email");
                }
                // Round 7: ONE admin-visible event per /48 trip (the Throttled rows above are capped at 5 per window and name the sprayed e-mail, not the network)
                if (!empty($login_res['over48']) && rivetLogOnce('login-ip48-trip:' . rivetIpAggregateKey($login_ip), 300)) {
                    $session_user_id = 0;
                    logAction("Login", "Network Throttled", "Sign-in from unrecognised devices on " . rivetIpAggregateKey($login_ip) . " is paused for a few minutes: more than 100 failed or refused attempts from that network");
                }
                // MSP-AUTH-8 (round 2): the account-wide ceiling tripped (a spread-out guess): tell the account owner, once an hour. Round 7: also when the /48 bucket refused a request
                // for a KNOWN account (a legitimate user on a new device is told why their correct password does not work).
                if (in_array($login_res['by'], ['acct', 'agg'], true) && str_starts_with($login_identity, 'u')
                    // Round 8: the per-account claim is taken FIRST (repeats against an owner whose claim is taken must not burn the network's 10 alert slots) and given back when the
                    // network is already over its cap (so a network over its cap cannot burn an owner's hourly claim either)
                    && rivetFailClaim(($login_res['by'] === 'acct' ? 'login-acct-alert:' : 'login-agg-alert:') . $login_identity, 3600) === true
                    && ($login_res['by'] === 'acct' || (rivetFailAdd('login-agg-alert-n:' . rivetIpAggregateKey($login_ip), 3600) ?? 99) <= 10 || (rivetFailRelease('login-agg-alert:' . $login_identity) ?? false))) {   // an 'agg' alert: at most 10 owners per hour per network (a sprayer must not turn this into a mail cannon)
                    $session_user_id = (int) substr($login_identity, 1);   // round 3: the row belongs to the owner's activity view (it was stored with user id 0)
                    logAction("Login", "Account Throttled", ($login_res['by'] === 'acct' ? "Sign-in for $email is refused from addresses without a trusted sign-in: too many failed attempts from many addresses" : "Sign-in for $email was refused from a network that is currently paused for unrecognised devices (no attempt against this account was needed)"), 0, (int) substr($login_identity, 1));
                    $session_user_id = 0;
                    if ((!empty($config_smtp_host) || !empty($config_smtp_provider)) && $login_owner_email !== '') {
                        addToMailQueue([[
                            'from'           => $config_mail_from_email,
                            'from_name'      => $config_mail_from_name,
                            'recipient'      => $login_owner_email,
                            'recipient_name' => $login_owner_email,
                            'subject'        => ($login_res['by'] === 'acct' ? "$config_app_name: many failed sign-in attempts on your account" : "$config_app_name: a sign-in to your account was paused"),
                            'body'           => ($login_res['by'] === 'acct' ? "Hi, <br><br>Your $config_app_name account received many failed sign-in attempts from different addresses, so sign-in from addresses it has not used before is paused for a few minutes. Your usual devices still work. If you did not do this, your password may be under attack: change it and tell your administrator.<br><br>Thanks, <br>$config_app_name" : "Hi, <br><br>A sign-in to your $config_app_name account from a device it has not used before was paused for a few minutes, because the network it came from sent a lot of failed sign-in attempts. This does not mean your password was tried. Your usual devices still work. If this was you, wait a few minutes and try again.<br><br>Thanks, <br>$config_app_name"),
                        ]]);
                    }
                }
                if ($login_uniform) {
                    // Round 8: the same minimum latency as a wrong password (capped per /48, see rivetLoginRefusalFloor), so timing does not reveal whether the account is trusted
                    rivetLoginRefusalFloor($login_t0, (string) $login_ip, 'login');
                    header("HTTP/1.1 401 Unauthorized");
                    $response = $login_refusal_html;
                } else {
                    $response = "
                  <div class='alert alert-danger'>
                    Too many sign-in attempts. Please wait a few minutes and try again.
                  </div>";
                }
            }
        }
    }

    // Continue only if no response error
    if (empty($response)) {

        // Query all possible matches for that email
        $sql = mysqli_query($mysqli, "
            SELECT users.*,
                   user_settings.*,
                   contacts.*,
                   clients.*,
                   users.user_id AS user_id
            FROM users
            LEFT JOIN user_settings ON users.user_id = user_settings.user_id
            LEFT JOIN contacts       ON users.user_id = contacts.contact_user_id
            LEFT JOIN clients        ON contacts.contact_client_id = clients.client_id
            WHERE user_email = '$email'
              AND user_archived_at IS NULL
              AND user_status = 1
              AND (
                    user_type = 1
                    OR (user_type = 2 AND client_archived_at IS NULL)
                  )
            ORDER BY users.user_type ASC, users.user_id ASC
        ");

        // MSP-DS-178 / MSP-AUTH-7 (round 2): a failed sign-in does the SAME amount of password hashing whatever the address is: exactly
        // $login_hash_budget (3) hashes (a real row each, up to the budget, then dummies of the same cost), and rows past the budget are not checked.
        // Without the cap, an address on several accounts (agent + portal, or contacts at several clients) cost more hashes than an unknown one and
        // the response time told them apart. Agent rows come first (ORDER BY), then portal rows. The pad below (0.75 s) is above the worst case.
        // Round 3: 3 is the FIXED PADDING budget (a failure for an unknown or single-row address does exactly 3 hashes), but a real row is never dropped:
        // an address on 4 or more portal accounts (one contact at several clients) verifies each of them, up to $login_hash_cap, so every account can sign in.
        // Only such addresses cost a little more than 3 hashes; the 1.0 s floor still covers up to 5 Argon2id rows.
        $login_hash_budget = 3;
        $login_hash_cap    = 10;
        $login_hashes_done = 0;
        $login_seen_ids    = [];
        $login_dummy_hash  = '$argon2id$v=19$m=65536,t=3,p=1$N1VaRC5XUEdVbnU5Z2UubA$C4R2R3xEKv6O2YVS6Sq6jZL+L90lDoCQBl+nigKL/t8';

        $agentRow  = null;
        $clientRow = null;

        // Step 1: verify password. Step 2/3: use stored allowed ids.
        $allowed_agent_id  = null;
        $allowed_client_id = null;

        if ($is_role_step) {
            $sess = $_SESSION['pending_dual_login'] ?? null;
            $allowed_agent_id  = isset($sess['agent_user_id']) ? intval($sess['agent_user_id']) : null;
            $allowed_client_id = isset($sess['client_user_id']) ? intval($sess['client_user_id']) : null;
        }

        if ($is_mfa_step) {
            $sess = $_SESSION['pending_mfa_login'] ?? null;
            $allowed_agent_id = isset($sess['agent_user_id']) ? intval($sess['agent_user_id']) : null;
        }

        while ($r = mysqli_fetch_assoc($sql)) {

            $ut = intval($r['user_type']);

            // MSP-DS-120: the login key is checked BEFORE any agent password is verified, so a wrong key looks exactly like an unknown
            // account (same 401) and cannot be used to test passwords.
            // A required key that cannot be read ('' after a lost key file) matches nothing: fail closed. Way back in: scripts/login_key_off.php
            if ($ut === 1 && $config_login_key_required
                && ((string) $config_login_key_secret === '' || !isset($_GET['key']) || !is_string($_GET['key']) || !hash_equals((string) $config_login_key_secret, $_GET['key']))) {
                continue;
            }

            if ($is_login_step) {
                // Only Step 1 checks password (a user row that the joins repeat is checked once; rows past the budget are not checked)
                if (isset($login_seen_ids[intval($r['user_id'])]) || $login_hashes_done >= $login_hash_cap) {
                    continue;
                }
                $login_seen_ids[intval($r['user_id'])] = true;
                $login_hashes_done++;
                if (!password_verify($password, $r['user_password'])) {
                    continue;
                }
                // Staff hashes move to Argon2id (and stronger parameters) on the first successful sign-in after the change. Portal hashes do NOT
                // (MSP-AUTH-7, round 2): a portal session pins sha256(user_password) (client/includes/check_login.php), so rehashing at sign-in signed
                // the contact's other open portal sessions out. The timing difference between a bcrypt and an Argon2id row is covered instead by the
                // fixed hash budget and the 0.75 s floor on every failed sign-in.
                if ($ut === 1) {
                    secPasswordRehashIfNeeded($mysqli, intval($r['user_id']), $password, (string) $r['user_password']);
                }
            } else {
                // Step 2/3: restrict to ids we previously verified
                if ($ut === 1 && $allowed_agent_id !== null && intval($r['user_id']) !== $allowed_agent_id) {
                    continue;
                }
                if ($ut === 2 && $allowed_client_id !== null && intval($r['user_id']) !== $allowed_client_id) {
                    continue;
                }
            }

            if ($ut === 1 && $agentRow === null) {
                $agentRow = $r;
            }
            if ($ut === 2 && $clientRow === null) {
                $clientRow = $r;
            }
        }

        if ($agentRow === null && $clientRow === null) {
            // (a wrong password was already counted by the reservation made before the lookup)
            if ($is_login_step) {
                for (; $login_hashes_done < $login_hash_budget; $login_hashes_done++) {
                    password_verify((string) $password, $login_dummy_hash);
                }
            }
            // Round 4: the activity-log row (and its audit event) is written BEFORE the floor, like on every other refusal, so the floor covers it and no refusal
            // path is a few milliseconds faster than another.
            // Option B not possible here (we don't know user_id reliably)
            logAction("Login", "Failed", "Failed login attempt using $email");
            rivetLoginFailFloor($login_t0);   // MSP-AUTH-7: a wrong password takes the same time whichever hash it was checked against (1.0 s floor, round 3)
            header("HTTP/1.1 401 Unauthorized");

            $response = $login_refusal_html;
        } else {

            if ($is_login_step) {
                // Round 4: only an outcome that can actually sign in forgets this address's failures. A correct password whose contact is then refused (portal off, a
                // sign-in method that is not local, no contact or client) used to reset the per-address counter as well, which confirmed the password by the counter.
                $refund_ok = $agentRow !== null
                    || ($clientRow !== null && $config_client_portal_enable == 1 && intval($clientRow['contact_client_id'] ?? 0) > 0
                        && intval($clientRow['contact_id'] ?? 0) > 0 && (string) ($clientRow['user_auth_method'] ?? '') === 'local');
                if ($refund_ok) {
                    rivetLoginAddressRefund($login_ip);
                    rivetAuthFailRefund('web', $login_identity, $login_ip, !empty($login_res['contributed']), !empty($login_res['agg_added']));   // the password was right: this address's failures are forgotten
                }
            }

            $selectedRow  = null;
            $selectedType = null; // 1 agent, 2 client

            // Dual role
            if ($agentRow !== null && $clientRow !== null) {

                if ($role_choice === 'agent') {
                    $selectedRow  = $agentRow;
                    $selectedType = 1;
                } elseif ($role_choice === 'client') {
                    $selectedRow  = $clientRow;
                    $selectedType = 2;
                } else {
                    // Show role choice screen
                    $show_role_choice = true;

                    // If this is the first time (Step 1), we need to stash allowed ids and (optional) decrypted agent encryption key
                    // WITHOUT storing password.
                    if ($is_login_step) {

                        $pending_token = bin2hex(random_bytes(32));

                        // If agent has user-specific encryption ciphertext, decrypt it NOW while password is present.
                        $agent_master_key = null;
                        $agent_cipher = $agentRow['user_specific_encryption_ciphertext'] ?? null;
                        if (!empty($agent_cipher)) {
                            $agent_master_key = vaultLoginMasterKey($mysqli, intval($agentRow['user_id']), $agent_cipher, $password);
                        }

                        $_SESSION['pending_dual_login'] = [
                            'email'            => $email,
                            'agent_user_id'    => intval($agentRow['user_id']),
                            'client_user_id'   => intval($clientRow['user_id']),
                            'agent_master_key' => $agent_master_key, // may be null
                            'token'            => $pending_token,
                            'created'          => time()
                        ];
                    }
                }

            } else {
                // Single role
                if ($agentRow !== null) {
                    $selectedRow  = $agentRow;
                    $selectedType = 1;
                } else {
                    $selectedRow  = $clientRow;
                    $selectedType = 2;
                }
            }

            // Proceed if selected
            if ($selectedRow !== null && $selectedType !== null) {

                // Cache pending sessions BEFORE unsetting anything (needed for role->MFA and MFA success)
                $pending_dual = $_SESSION['pending_dual_login'] ?? null;
                $pending_mfa  = $_SESSION['pending_mfa_login'] ?? null;

                // NOTE: do NOT unset pending_dual_login here anymore; we may still need agent_master_key for MFA or role-step agent login

                $user_id    = intval($selectedRow['user_id']);
                $user_email = sanitizeInput($selectedRow['user_email']);

                // =========================
                // AGENT FLOW
                // =========================
                if ($selectedType === 1) {

                    if ($config_login_key_required) {
                        if ((string) $config_login_key_secret === '' || !isset($_GET['key']) || !hash_equals((string) $config_login_key_secret, (string) $_GET['key'])) {
                            redirect();
                        }
                    }

                    $user_name                  = sanitizeInput($selectedRow['user_name']);
                    $token                      = secUserTotpSecret($selectedRow['user_token'] ?? null, $user_id);   // wrapped or legacy plaintext
                    $force_mfa                  = intval($selectedRow['user_config_force_mfa']);
                    $user_encryption_ciphertext = $selectedRow['user_specific_encryption_ciphertext'];

                    // MSP-AUTH-1 (round 2): a code is read only where one is counted: with the password (step 1, reserved below) or on the MFA step (reserved
                    // when the step was accepted). The role step never sends one (no password, no reservation), so a code posted there is ignored and
                    // the next screen is the MFA form: a dual-role account's second factor cannot be guessed through it.
                    $current_code = 0;
                    if (($is_login_step || $is_mfa_step) && isset($_POST['current_code']) && is_string($_POST['current_code'])) {
                        $current_code = intval($_POST['current_code']);
                    }

                    $mfa_is_complete = false;
                    $extended_log    = '';

                    // MSP-DS-143: a stored second-factor seed that cannot be decrypted must not read as "no MFA configured".
                    $mfa_seed_unreadable = empty($token) && trim((string) ($selectedRow['user_token'] ?? '')) !== '';
                    if (empty($token) && !$mfa_seed_unreadable) {
                        $mfa_is_complete = true; // no MFA configured
                    }

                    // remember-me cookie allows bypass - but never for an administrator or a user with vault access, unless
                    // the "allow remember-me to skip MFA" setting is on (Admin > Settings > Security)
                    if (isset($_COOKIE['rememberme']) && secRememberMeMaySkipMfa($mysqli, $user_id)) {
                        if (is_string($_COOKIE['rememberme']) && secRememberMeValidFor($mysqli, [$user_id], $_COOKIE['rememberme'], max(1, (int) $config_login_remember_me_expire))) {
                            $mfa_is_complete = true;
                            $extended_log    = 'with 2FA remember-me cookie';
                        }
                    }

                    // MSP-AUTH-1: a code sent WITH the password (step 1) is a second-factor guess like any other: an attempt is reserved
                    // atomically on the account's database counter (5 per 5 minutes, the same one as the code step, the API and re-authentication)
                    // before the code is checked, and a correct code resets it. This is DATABASE state, so it holds when Redis is down. It is
                    // reached only with the right password, so it cannot be used to lock someone else out. A step-1 request WITHOUT a code costs nothing.
                    $mfa_locked = false;
                    $step1_code_reserved = false;
                    if ($is_login_step && !$mfa_is_complete && !empty($token) && !empty($current_code)) {
                        $step1_code_reserved = secSecondFactorReserve($mysqli, $user_id);
                        $mfa_locked = !$step1_code_reserved;
                    }

                    // Validate MFA code
                    if (!$mfa_is_complete && !$mfa_locked && !empty($current_code) && TokenAuth6238::verifyOnce($token, $current_code)) {
                        $mfa_is_complete = true;
                        $extended_log    = 'with MFA';
                        secUserTotpRewrap($mysqli, $user_id, $selectedRow['user_token'] ?? null);   // lazily wrap a legacy plaintext seed
                    }

                    // A single-use recovery code in place of the authenticator code (only on the MFA step, only when MFA is set up)
                    $recovery_input = trim((string) ($_POST['recovery_code'] ?? ''));
                    $used_recovery_code = false;
                    if (!$mfa_is_complete && $is_mfa_step && !empty($token) && $recovery_input !== '' && secRecoveryCodeConsume($mysqli, $user_id, $recovery_input, (string) getIP())) {
                        $mfa_is_complete    = true;
                        $used_recovery_code = true;
                        $extended_log       = 'with a MFA recovery code';
                    }

                    if ($mfa_locked) {
                        header("HTTP/1.1 429 Too Many Requests");
                        logAction("Login", "MFA Failed", "$user_email was refused a code check: too many two-factor attempts", 0, $user_id);
                        unset($_SESSION['pending_mfa_login']);
                        $response = "<div class='alert alert-danger'>Too many two-factor attempts. Please wait a few minutes and sign in again.</div>";
                    } elseif ($mfa_seed_unreadable) {
                        header("HTTP/1.1 403 Forbidden");
                        logAction("Login", "Failed", "$user_name was refused: the stored two-factor seed could not be read (MFA Failed)", 0, $user_id);
                        unset($_SESSION['pending_mfa_login']);
                        $response = "<div class='alert alert-danger'>Your two-factor setup could not be read. Ask an administrator to reset it.</div>";
                    } elseif ($mfa_is_complete) {

                        // Remember me token creation
                        if (isset($_POST['remember_me'])) {
                            $newRememberToken = bin2hex(random_bytes(64));
                            setcookie('rememberme', $newRememberToken, time() + 86400 * $config_login_remember_me_expire, "/", null, true, true);

                            $hashedToken = hash('sha256', $newRememberToken);
                            mysqli_query($mysqli, "
                                INSERT INTO remember_tokens
                                SET remember_token_user_id = $user_id,
                                    remember_token_token   = '$hashedToken'
                            ");
                            $extended_log .= ", generated a new remember-me token";
                        }

                        // Suspicious login checks / email notify
                        $sql_ip_prev_logins = mysqli_fetch_assoc(mysqli_query($mysqli, "
                            SELECT COUNT(log_id) AS ip_previous_logins
                            FROM logs
                            WHERE log_type = 'Login'
                              AND log_action = 'Success'
                              AND log_ip = '$session_ip'
                              AND log_user_id = $user_id
                        "));
                        $ip_previous_logins = sanitizeInput($sql_ip_prev_logins['ip_previous_logins']);

                        $sql_ua_prev_logins = mysqli_fetch_assoc(mysqli_query($mysqli, "
                            SELECT COUNT(log_id) AS ua_previous_logins
                            FROM logs
                            WHERE log_type = 'Login'
                              AND log_action = 'Success'
                              AND log_user_agent = '$session_user_agent'
                              AND log_user_id = $user_id
                        "));
                        $ua_prev_logins = sanitizeInput($sql_ua_prev_logins['ua_previous_logins']);

                        if ((!empty($config_smtp_host) || !empty($config_smtp_provider)) && $ip_previous_logins == 0 && $ua_prev_logins == 0) {
                            $subject = "$config_app_name new login for $user_name";
                            $body    = "Hi $user_name, <br><br>A recent successful login to your $config_app_name account was considered a little unusual. If this was you, you can safely ignore this email!<br><br>IP Address: $session_ip<br> User Agent: $session_user_agent <br><br>If you did not perform this login, your credentials may be compromised. <br><br>Thanks, <br>RivetMSP";

                            $data = [[
                                'from'           => $config_mail_from_email,
                                'from_name'      => $config_mail_from_name,
                                'recipient'      => $user_email,
                                'recipient_name' => $user_name,
                                'subject'        => $subject,
                                'body'           => $body
                            ]];
                            addToMailQueue($data);
                        }

                        // Option B: set session_user_id BEFORE logAction()
                        $session_user_id = $user_id;
                        logAction("Login", "Success", "$user_name successfully logged in $extended_log", 0, $user_id);
                        rivetTrustSet('web', 'u' . (int) $user_id, (string) getIP());   // round 6: a COMPLETE sign-in (password, second factor, policy) marks this client trusted for the account (30 days, per /48)

                        $_SESSION['user_id']    = $user_id;
                        $_SESSION['csrf_token'] = randomString(32);
                        $_SESSION['logged']     = true;
                        session_regenerate_id(true);
                        secSessionStart($mysqli, $user_id);   // idle / absolute clocks and the Active sessions row

                        if ($used_recovery_code) {
                            $recovery_left = secRecoveryCodesRemaining($mysqli, $user_id);
                            logAction("Login", "MFA Recovery Code", "$user_name signed in with a MFA recovery code ($recovery_left left)", 0, $user_id);
                            secAudit('auth.recovery_code_used', $user_id, 'user', $user_id, 'success', "$user_name used a MFA recovery code", ['remaining' => $recovery_left, 'ip' => $session_ip]);
                            if ((!empty($config_smtp_host) || !empty($config_smtp_provider))) {
                                addToMailQueue([[
                                    'from'           => $config_mail_from_email,
                                    'from_name'      => $config_mail_from_name,
                                    'recipient'      => $user_email,
                                    'recipient_name' => $user_name,
                                    'subject'        => "$config_app_name: a recovery code was used to sign in as $user_name",
                                    'body'           => "Hi $user_name, <br><br>A two-factor recovery code was just used to sign in to your $config_app_name account. You have $recovery_left recovery code(s) left. If this was not you, change your password and regenerate your recovery codes now.<br><br>IP Address: $session_ip<br> User Agent: $session_user_agent<br><br>Thanks, <br>$config_app_name"
                                ]]);
                            }
                            $_SESSION['alert_message'] = $recovery_left <= 3
                                ? "You signed in with a recovery code. You have $recovery_left left - generate new ones under Account > Security."
                                : 'You signed in with a recovery code.';
                        }

                        $mfa_state = secMfaEnforcementState($mysqli, $user_id);
                        if ($mfa_state['blocked'] || ($force_mfa == 1 && $token == NULL)) {
                            // required (per-user flag or the global policy), not enrolled and out of grace: enrolment is the only page
                            $config_start_page = "user/mfa_enforcement.php";
                        }

                        // Setup encryption session key WITHOUT PASSWORD IN SESSION
                        $site_encryption_master_key = null;

                        if ($step1_code_reserved) {
                            mysqli_query($mysqli, "UPDATE users SET user_failed_login_count = 0 WHERE user_id = " . intval($user_id));   // MSP-AUTH-1: correct code sent with the password
                        }

                        if ($is_mfa_step) {
                            // Step 3: MFA submit
                            mysqli_query($mysqli, "UPDATE users SET user_failed_login_count = 0 WHERE user_id = " . intval($user_id));   // MSP-DS-37: correct code
                            $sess = $pending_mfa ?? ($_SESSION['pending_mfa_login'] ?? null);
                            if ($sess && !empty($sess['agent_master_key'])) {
                                $site_encryption_master_key = $sess['agent_master_key'];
                            }

                        } elseif ($is_role_step) {
                            // Step 2: role choice (no password available)
                            $sess = $pending_dual ?? ($_SESSION['pending_dual_login'] ?? null);
                            if ($sess && !empty($sess['agent_master_key'])) {
                                $site_encryption_master_key = $sess['agent_master_key'];
                            }

                        } else {
                            // Step 1: initial login (password available in this request)
                            if (!empty($user_encryption_ciphertext)) {
                                $site_encryption_master_key = vaultLoginMasterKey($mysqli, $user_id, $user_encryption_ciphertext, $password);
                            }

                            // The password-wrapped ciphertext exists but didn't yield a
                            // usable master key (decrypt failed, or - as with a known
                            // corruption pattern - succeeded but unwrapped to ''). Try to
                            // recover the real master key from the passkey-wrapped copy and
                            // re-wrap it under this (verified-correct) password, repairing
                            // user_specific_encryption_ciphertext in place. Existing
                            // credentials stay readable since they're encrypted under this
                            // same recovered key.
                            if (empty($site_encryption_master_key) && !empty($user_encryption_ciphertext)) {
                                $recovered_key = recoverMasterKeyFromPasskeyEnc($selectedRow);
                                if (!empty($recovered_key)) {
                                    $site_encryption_master_key = $recovered_key;
                                    repairUserSpecificKeyWithKnownKey($mysqli, $user_id, $password, $recovered_key);
                                }
                            }

                            // Self-heal only when this account has no vault at all yet.
                            // If a ciphertext exists but doesn't decrypt with the current
                            // password, leave it alone - regenerating it here would orphan
                            // every existing credential encrypted under the real master key.
                            if (empty($site_encryption_master_key) && empty($user_encryption_ciphertext)) {
                                $site_encryption_master_key = repairUserSpecificKey($mysqli, $user_id, $password);
                            }
                        }

                        if (!empty($site_encryption_master_key)) {
                            generateUserSessionKey($site_encryption_master_key);
                            storePasskeyEncKey($mysqli, $user_id, $site_encryption_master_key, $config_https_only, PASSKEY_ENC_KEY_LIFETIME);
                        }

                        // NOW safe to clear pending sessions AFTER we used them
                        unset($_SESSION['pending_mfa_login']);
                        unset($_SESSION['pending_dual_login']);

                        // Redirect
                        // MSP-AUTH-14 (round 2): never return to a sign-out or other post.php URL (after a password change or "sign out everywhere" the user
                        // used to land on a "Sign out?" page right after signing in again, with a token that is already dead), nor to anything with control characters.
                        $last_visited = isset($_GET['last_visited']) && is_string($_GET['last_visited']) ? (string) base64_decode($_GET['last_visited'], true) : '';
                        if ((str_starts_with($last_visited, '/agent') || str_starts_with($last_visited, '/admin'))
                            && !preg_match('/[\x00-\x1f\x7f]/', $last_visited) && !preg_match('/logout|post\.php/i', $last_visited)) {
                            redirect($_SERVER["REQUEST_SCHEME"] . "://" . $config_base_url . $last_visited);
                        } else {
                            redirect("agent/$config_start_page");
                        }

                    } else {

                        // MFA required — store *only what we need*, not password
                        $pending_mfa_token = bin2hex(random_bytes(32));

                        // If we arrived here from role-choice step, the agent master key may be in cached pending_dual
                        // If we arrived from initial login step, decrypt now (password in memory) and store master key.
                        $agent_master_key = null;

                        if ($is_role_step) {
                            $sess = $pending_dual ?? ($_SESSION['pending_dual_login'] ?? null);
                            if ($sess && array_key_exists('agent_master_key', $sess)) {
                                $agent_master_key = $sess['agent_master_key'];
                            }
                        } elseif ($is_mfa_step) {
                            // MFA code retry: no password in this request - keep whatever
                            // Step 1 already computed instead of recomputing (and possibly
                            // self-healing) with an empty password, which would generate a
                            // brand-new master key wrapped under an empty-string "password"
                            // and orphan every existing credential.
                            $sess = $pending_mfa ?? ($_SESSION['pending_mfa_login'] ?? null);
                            if ($sess && array_key_exists('agent_master_key', $sess)) {
                                $agent_master_key = $sess['agent_master_key'];
                            }
                        } else {
                            if (!empty($user_encryption_ciphertext)) {
                                $agent_master_key = vaultLoginMasterKey($mysqli, $user_id, $user_encryption_ciphertext, $password);
                            }

                            // See matching branch above: recover the real master key from
                            // the passkey-wrapped copy and repair
                            // user_specific_encryption_ciphertext in place if the
                            // password-wrapped copy didn't yield one.
                            if (empty($agent_master_key) && !empty($user_encryption_ciphertext)) {
                                $recovered_key = recoverMasterKeyFromPasskeyEnc($selectedRow);
                                if (!empty($recovered_key)) {
                                    $agent_master_key = $recovered_key;
                                    repairUserSpecificKeyWithKnownKey($mysqli, $user_id, $password, $recovered_key);
                                }
                            }

                            // Self-heal only when this account has no vault at all yet.
                            // If a ciphertext exists but doesn't decrypt with the current
                            // password, leave it alone - regenerating it here would orphan
                            // every existing credential encrypted under the real master key.
                            if (empty($agent_master_key) && empty($user_encryption_ciphertext)) {
                                $agent_master_key = repairUserSpecificKey($mysqli, $user_id, $password);
                            }
                        }

                        $_SESSION['pending_mfa_login'] = [
                            'email'            => $user_email,
                            'agent_user_id'    => $user_id,
                            'agent_master_key' => $agent_master_key, // may be null
                            'token'            => $pending_mfa_token,
                            // MSP-DS-37: a wrong code must not renew the pending sign-in's lifetime or reset its attempt count
                            'created'          => $is_mfa_step ? intval($pending_mfa['created'] ?? ($_SESSION['pending_mfa_login']['created'] ?? time())) : time(),
                            'mfa_attempts'     => $is_mfa_step ? intval($pending_mfa['mfa_attempts'] ?? ($_SESSION['pending_mfa_login']['mfa_attempts'] ?? 0)) + 1 : 0
                        ];

                        // Now that we've transferred what we need, it's safe to clear the dual-role pending session.
                        unset($_SESSION['pending_dual_login']);

                        $token_field = "
                            <div class='input-group mb-3'>
                                <input type='text' inputmode='numeric' pattern='[0-9]*' maxlength='6'
                                       class='form-control' placeholder='Verify your 2FA code'
                                       name='current_code' autofocus>
                                <div class='input-group-append'>
                                  <div class='input-group-text'>
                                    <span class='fas fa-key'></span>
                                  </div>
                                </div>
                            </div>
                            <details class='mb-3'>
                                <summary class='small text-muted'>Lost your authenticator? Use a recovery code</summary>
                                <input type='text' class='form-control mt-2' name='recovery_code' maxlength='24'
                                       autocomplete='off' autocapitalize='none' spellcheck='false' placeholder='xxxxx-xxxxx'>
                            </details>";

                        if (($is_login_step || $is_mfa_step) && ($current_code !== 0 || trim((string) ($_POST['recovery_code'] ?? '')) !== '')) {

                            // Option B: set session_user_id BEFORE logAction()
                            $session_user_id = $user_id;
                            logAction("Login", "MFA Failed", "$user_email failed MFA", 0, $user_id);

                            if ((!empty($config_smtp_host) || !empty($config_smtp_provider))) {
                                $subject = "Important: $config_app_name failed 2FA login attempt for $user_name";
                                $body    = "Hi $user_name, <br><br>A recent login to your $config_app_name account was unsuccessful due to an incorrect 2FA code. If you did not attempt this login, your credentials may be compromised. <br><br>Thanks, <br>RivetMSP";
                                $data    = [[
                                    'from'           => $config_mail_from_email,
                                    'from_name'      => $config_mail_from_name,
                                    'recipient'      => $user_email,
                                    'recipient_name' => $user_name,
                                    'subject'        => $subject,
                                    'body'           => $body
                                ]];
                                addToMailQueue($data);
                            }

                            $response = "
                                  <div class='alert alert-danger'>
                                    Please enter a valid 2FA code or recovery code.
                                  </div>";
                        }
                    }

                // =========================
                // CLIENT FLOW
                // =========================
                } elseif ($selectedType === 2) {

                    if ($config_client_portal_enable != 1) {
                        logAction("Client Login", "Failed", "Client portal disabled; login attempt using $email");
                        rivetLoginFailFinish($login_t0, $is_login_step ? $login_hashes_done : null, $login_hash_budget, $password ?? '', $login_dummy_hash);
                        header("HTTP/1.1 401 Unauthorized");

                        $response = $login_refusal_html;
                    } else {

                        // Client login user id can be clobbered by SELECT users.*, contacts.*, clients.* collisions.
                        // Prefer contact_user_id (ties to the portal user), fallback to user_id if present.
                        $user_id = intval($selectedRow['contact_user_id'] ?? 0);
                        if ($user_id === 0) {
                            $user_id = intval($selectedRow['user_id'] ?? 0);
                        }

                        $client_id        = intval($selectedRow['contact_client_id'] ?? 0);
                        $contact_id       = intval($selectedRow['contact_id'] ?? 0);
                        $user_auth_method = sanitizeInput($selectedRow['user_auth_method'] ?? '');

                        if ($client_id && $contact_id && $user_auth_method === 'local') {

                            $_SESSION['client_logged_in'] = true;
                            $_SESSION['client_id']        = $client_id;
                            $_SESSION['user_id']          = $user_id;
                            $_SESSION['user_type']        = 2;
                            $_SESSION['contact_id']       = $contact_id;
                            $_SESSION['login_method']     = "local";

                            // Keep consistent with agent flow (helps any shared session checks)
                            $_SESSION['logged']     = true;
                            session_regenerate_id(true);
                            secPortalSessionBegin($_SESSION, null, $mysqli, (int) $user_id);   // MSP-DS-145 (review R30/R31): start the idle/absolute clocks, drop a stale password fingerprint from an earlier sign-in in this browser
                            $_SESSION['csrf_token'] = randomString(32);

                            // Option B: set session_user_id BEFORE logAction()
                            $session_user_id = $user_id;
                            logAction("Client Login", "Success", "Client contact $user_email successfully logged in locally", $client_id, $user_id);
                            rivetTrustSet('web', 'u' . (int) $user_id, (string) getIP());

                            // Clear any pending sessions (avoid stale dual-role/MFA state)
                            unset($_SESSION['pending_dual_login']);
                            unset($_SESSION['pending_mfa_login']);

                            header("Location: client/index.php");
                            exit();

                        } else {

                            // Round 3: this refusal follows a CORRECT password, so it is padded exactly like a wrong one (a faster answer would confirm the password)
                            // if we have a users.user_id, log it
                            $session_user_id = $user_id ?: 0;
                            logAction(
                                "Client Login",
                                "Failed",
                                "Failed client portal login attempt using $email (invalid auth method or missing contact/client)",
                                $client_id ?? 0,
                                $user_id
                            );
                            rivetLoginFailFinish($login_t0, $is_login_step ? $login_hashes_done : null, $login_hash_budget, $password ?? '', $login_dummy_hash);   // round 4: after the log row, so the floor covers it

                            header("HTTP/1.1 401 Unauthorized");
                            $response = $login_refusal_html;
                        }
                    }
                }
            }
        }
    }
}

// Form state
$show_mfa_form   = (isset($token_field) && !empty($token_field));
$show_login_form = (!$show_role_choice && !$show_mfa_form);

?>
<!DOCTYPE html>
<?php
/* ---------------------------------------------------------------------------
   TABLER CENTRED-PAGE SHELL (login).

   This page is standalone: it shares no include with the agent, client or guest
   shells, so the markup below opens and closes everything itself.

   It used to depend on AdminLTE 4's .login-page / .login-box / .login-card-body
   / .login-box-msg for full-viewport centring. NO first-party CSS ever provided
   those, so dropping adminlte.min.css would have left the card glued to the top
   left. Tabler's own centred-page pattern replaces them:

       body.d-flex.flex-column
         > div.page.page-center.min-vh-100      <- .page is display:flex/column,
                                                   .page-center adds
                                                   justify-content:center,
                                                   .min-vh-100 gives it the
                                                   viewport height to centre
                                                   within (Tabler's .page uses
                                                   min-height:100%, which needs
                                                   an explicit height chain this
                                                   page does not have).
           > div.container.container-tight      <- narrow centred column

   NOTE ON <html>: data-bs-theme is deliberately NOT set, so Tabler resolves to
   its light palette and the card stays light - exactly as today. The dark look
   comes only from the page background painted in the <style> block below, which
   is the same dark backdrop + accent gradient this page has always had. Setting
   data-bs-theme="dark" here would flip the card dark too and change the page.

   The form markup, every auth branch, the CSRF/pending-token hidden fields and
   the passkey button are byte-for-byte what they were - this is a shell swap.
   .btn-block and .input-group-append are self-hosted in css/itflow_bs5_bridge.css
   (lines ~248 and ~262), not AdminLTE, so the inputs and buttons need no edit.
   --------------------------------------------------------------------------- */
?>
<html lang="en" data-accent="<?= nullable_htmlentities($config_theme) ?>">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title><?php echo nullable_htmlentities($company_name); ?> | Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">

    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">

    <?php if(file_exists('uploads/favicon.ico')) { ?>
        <link rel="icon" type="image/x-icon" href="/uploads/favicon.ico">
    <?php } else { ?>
        <link rel="icon" href="<?= nullable_htmlentities(appCompanyLogoUrl($company_logo ?? null, APP_FAVICON_URL)) ?>">
    <?php } ?>

    <!-- Core stack: Tabler 1.5 (vendored, self-contained - zero @font-face, all
         url() refs are inline data: SVGs, which matters here because this page's
         CSP is default-src 'self' with img-src 'self' data:).
         Tabler bundles its own Bootstrap 5 build, so
         plugins/bootstrap5/css/bootstrap.min.css and
         plugins/adminlte4/css/adminlte.min.css are both gone. Only the CSS is
         Tabler's - plugins/tabler/js/tabler.min.js is NOT shipped (it exports
         window.tabler, not window.bootstrap, and self-wires the data-bs-toggle
         data-api); bootstrap.bundle.min.js is kept below. -->
    <link rel="stylesheet" href="plugins/tabler/css/tabler.min.css">

    <!-- Theme: BS5 bridge (self-hosted components + app shims) THEN the custom
         theme THEN the design layer. -->
    <!-- Compatibility shims. These were split out of css/itflow_bs5_bridge.css and
         MUST be linked: 55 selectors the app still emits live only in these files
         now, so without them .info-box, .small-box, .card-tools, .form-group,
         .form-row, .input-group-prepend/-append, .btn-block and friends have no
         styling at all under Tabler. Both load anywhere after tabler.min.css, and
         both must precede css/itflow.bind-tabler.css (shim-adminlte's .small-box
         .icon rule depends on winning against bind-tabler's .icon reset). -->
    <link rel="stylesheet" href="css/itflow.shim-bs4.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow.shim-bs4.css') ?>">
    <link rel="stylesheet" href="css/itflow.shim-adminlte.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow.shim-adminlte.css') ?>">

    <link rel="stylesheet" href="css/itflow_bs5_bridge.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow_bs5_bridge.css') ?>">
    <link rel="stylesheet" href="css/itflow_custom.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow_custom.css') ?>">
    <?php if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/css/itflow_custom.edition.css')) { ?>
    <link rel="stylesheet" href="css/itflow_custom.edition.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow_custom.edition.css') ?>">
    <?php } ?>
    <link rel="stylesheet" href="css/itflow_design.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow_design.css') ?>">
    <?php if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/css/itflow_design.edition.css')) { ?>
    <link rel="stylesheet" href="css/itflow_design.edition.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow_design.edition.css') ?>">
    <?php } ?>

    <!-- Motion layer. Owns every animation in the app, including the single global
         prefers-reduced-motion guard, so no later rule can forget it. Must sit AFTER
         itflow_design.css (it reads --if-* tokens and retunes Tabler's own .card /
         .nav-link / .modal transitions, winning on cascade order) and BEFORE
         itflow.compat-color.css / itflow_metrics.css / itflow.bind-tabler.css. -->
    <link rel="stylesheet" href="css/itflow_motion.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow_motion.css') ?>">

    <!-- --color-* -> --if-* alias. MUST come after BOTH itflow_custom.css (which
         declares --color-*) and itflow_design.css (which declares --if-*): it is a
         pure alias layer and linked any earlier it silently does nothing. Keeps the
         ~500 existing var(--color-...) reads resolving to one source of truth, and
         fixes card headers rendering a different grey than their own card body in
         dark mode. -->
    <link rel="stylesheet" href="css/itflow.compat-color.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow.compat-color.css') ?>">

    <!-- Token seam: maps this app's --if-* / --color-* tokens onto Tabler's --tblr-*. -->
    <link rel="stylesheet" href="css/itflow.bind-tabler.css?v=<?= filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/itflow.bind-tabler.css') ?>">

    <?php
    /* The page-local style block, reconciled with the Tabler shell.

       Was                              Now
       -------------------------------  ------------------------------------------
       body.login-page {background}     body {background} - plus the accent radial
                                        gradient that used to be a style="" attribute
                                        on <body>. Both were always inline CSS and
                                        this page's CSP is style-src 'self'
                                        'unsafe-inline', so folding the attribute
                                        into this block changes nothing about what
                                        the policy has to allow, and keeps all the
                                        page's styling in one place.
       .login-box {width:400px}         .page-center .container-tight {max-width:25rem}
                                        Tabler's .container-tight is 32rem/512px;
                                        25rem is the same 400px the card has always
                                        been.
       .login-logo {...}                .login-brand {...} - identical declarations,
                                        renamed off the AdminLTE class name.
       .login-box .card {...}           .page-center .card {...} - unchanged rules.
       .login-box .card .card-body{...} .page-center .card .card-body {...}
       .login-box-branding {...}        unchanged - it was already page-local, never
                                        AdminLTE.
       (.login-box-msg)                 dropped. It was an AdminLTE class used once,
                                        for the optional login message; that <p> now
                                        carries plain .text-center utilities. */
    ?>
    <style>
        :root { --color-accent: rgb(<?= $_login_accent_rgb ?>); --color-accent-rgb: <?= $_login_accent_rgb ?>; }
        body {
            background-color: #343A40;
            background-image:
                radial-gradient(circle at 30% 20%, rgba(<?= $_login_accent_rgb ?>, .35), transparent 55%),
                radial-gradient(circle at 80% 90%, rgba(<?= $_login_accent_rgb ?>, .20), transparent 50%);
        }
        .page-center .container-tight {
            max-width: 25rem;
        }
        .login-brand {
            color: #fff;
            margin-bottom: 1.25rem;
            text-align: center;
        }
        .page-center .card {
            border: none;
            border-radius: var(--card-radius);
            box-shadow: 0 6px 24px -6px rgba(0,0,0,.45);
        }
        .page-center .card .card-body {
            border-radius: var(--card-radius);
            padding: 1.75rem;
        }
        .login-box-branding {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: .5rem;
        }
        .login-box-branding .brand-icon {
            width: 52px;
            height: 52px;
            border-radius: 13px;
            background: var(--color-accent);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-box-branding .brand-icon i {
            font-size: 1.5rem;
            color: #fff;
        }
        .login-box-branding .brand-logo img {
            max-height: 52px;
            max-width: 200px;
            object-fit: contain;
        }
        .login-box-branding .brand-name {
            font-size: 1.5rem;
            font-weight: 700;
            color: #fff;
            margin: 0;
            max-width: 320px;
            overflow-wrap: break-word;
        }
        .login-box-branding .brand-sub {
            font-size: .8rem;
            color: rgba(255,255,255,.6);
            margin: 0;
        }
        /* Sign in uses a deepened accent (the raw accent is glaring on a white card) and a soft focus ring. */
        .page-center .card .btn-primary {
            --tblr-btn-bg: rgb(<?= $_login_btn_rgb ?>);
            --tblr-btn-border-color: rgb(<?= $_login_btn_rgb ?>);
            --tblr-btn-hover-bg: rgb(<?= $_login_btn_hover_rgb ?>);
            --tblr-btn-hover-border-color: rgb(<?= $_login_btn_hover_rgb ?>);
            --tblr-btn-active-bg: rgb(<?= $_login_btn_hover_rgb ?>);
            --tblr-btn-active-border-color: rgb(<?= $_login_btn_hover_rgb ?>);
            background: rgb(<?= $_login_btn_rgb ?>);
            border-color: rgb(<?= $_login_btn_rgb ?>);
            color: #fff;
            font-weight: 600;
            letter-spacing: .01em;
            padding-top: .6rem;
            padding-bottom: .6rem;
            box-shadow: 0 1px 2px rgba(0,0,0,.18);
            transition: background-color .15s ease, box-shadow .15s ease;
        }
        .page-center .card .btn-primary:hover,
        .page-center .card .btn-primary:active {
            background: rgb(<?= $_login_btn_hover_rgb ?>);
            border-color: rgb(<?= $_login_btn_hover_rgb ?>);
            box-shadow: 0 2px 6px rgba(<?= $_login_btn_rgb ?>, .35);
        }
        .page-center .card .btn-primary:focus-visible,
        .page-center .card .btn-dark:focus-visible {
            box-shadow: 0 0 0 .2rem rgba(<?= $_login_accent_rgb ?>, .28);
        }
        .page-center .card .btn-dark {
            padding-top: .6rem;
            padding-bottom: .6rem;
            font-weight: 600;
        }
        .page-center .card .form-control:focus {
            border-color: rgba(<?= $_login_accent_rgb ?>, .65);
            box-shadow: none;
        }
        .page-center .card .input-group {
            border-radius: var(--tblr-border-radius, .5rem);
        }
        .page-center .card .input-group:focus-within {
            box-shadow: 0 0 0 .2rem rgba(<?= $_login_accent_rgb ?>, .16);
        }
        .page-center .card .input-group:focus-within .input-group-text {
            border-color: rgba(<?= $_login_accent_rgb ?>, .65);
        }
        .page-center .card form > .d-flex.align-items-center.mb-3 { margin-bottom: 1.25rem !important; }
        .page-center .card form > .d-flex.align-items-center hr { margin: 0; }
        .page-center .card .form-check-input:checked {
            background-color: rgb(<?= $_login_btn_rgb ?>);
            border-color: rgb(<?= $_login_btn_rgb ?>);
        }
        .page-center .card a { color: rgb(<?= $_login_btn_rgb ?>); }
    </style>
<script src="js/rivet_dialog.js"></script>
</head>
<body class="d-flex flex-column accent-<?= nullable_htmlentities($config_theme) ?>">

<div class="page page-center min-vh-100">
    <div class="container container-tight py-4">

    <div class="login-brand">
        <div class="login-box-branding">
            <?php if (!empty($company_logo)) { ?>
                <div class="brand-logo">
                    <img alt="<?= nullable_htmlentities($company_name) ?> logo" src="uploads/settings/<?= nullable_htmlentities($company_logo) ?>" height="52" style="max-height:52px;max-width:200px;width:auto;object-fit:contain;">
                </div>
            <?php } ?>
            <div class="brand-name"><?= nullable_htmlentities($company_name) ?></div>
            <?php if (empty($company_logo)) { ?>
            <div class="brand-sub" style="background:#fff;border-radius:10px;padding:0 12px;margin-top:6px;">
                <img src="<?= nullable_htmlentities(APP_LOGO_URL) ?>" alt="<?= nullable_htmlentities(APP_NAME) ?>" width="240" height="80" style="max-width:100%;height:auto;display:block;">
            </div>
            <?php } ?>
        </div>
    </div>

    <div class="card">
        <div class="card-body">

            <?php if (!empty($config_login_message)){ ?>
                <p class="text-center px-0"><?php echo nl2br($config_login_message); ?></p>
            <?php } ?>

            <?php echo $login_notice_html; ?>
            <?php if (isset($response)) { ?>
                <p><?php echo $response; ?></p>
            <?php } ?>

            <form method="post">

                <?php if ($show_login_form): ?>
                    <!-- Passkey — primary, no email needed -->
                    <button type="button" class="btn btn-dark btn-block mb-3" id="passkeySignInBtn">
                        <i class="fas fa-fingerprint mr-2"></i>Sign in with a Passkey
                    </button>

                    <div class="d-flex align-items-center mb-3">
                        <hr class="flex-grow-1">
                        <span class="px-2 text-muted small">or sign in with password</span>
                        <hr class="flex-grow-1">
                    </div>

                    <!-- STEP 1: Email + Password -->
                    <div class="input-group mb-3">
                        <input type="email" class="form-control"
                            placeholder="Email"
                            name="email"
                            value="<?php echo htmlspecialchars($email ?? '', ENT_QUOTES); ?>"
                            required autofocus
                        >
                        <div class="input-group-append">
                            <div class="input-group-text">
                                <span class="fas fa-envelope"></span>
                            </div>
                        </div>
                    </div>

                    <div class="input-group mb-3">
                        <input type="password" class="form-control" placeholder="Password" name="password" required>
                        <div class="input-group-append">
                            <div class="input-group-text">
                                <span class="fas fa-lock"></span>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="remember_me" name="remember_me">
                            <label class="form-check-label" for="remember_me">Stay signed in</label>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" name="login">Sign In</button>
                <?php endif; ?>

                <?php if ($show_role_choice): ?>
                    <!-- STEP 2: Role choice only -->
                    <input type="hidden" name="pending_login_token"
                           value="<?php echo htmlspecialchars($_SESSION['pending_dual_login']['token'] ?? '', ENT_QUOTES); ?>">

                    <div class="mb-2 text-center">
                        <button type="submit" class="btn btn-dark btn-block mb-2" name="role_choice" value="agent">
                            Log in as Agent
                        </button>
                        <button type="submit" class="btn btn-light btn-block" name="role_choice" value="client">
                            Log in as Client
                        </button>
                    </div>
                <?php endif; ?>

                <?php if ($show_mfa_form): ?>
                    <!-- STEP 3: MFA only -->
                    <?php echo $token_field; ?>

                    <input type="hidden" name="pending_mfa_token"
                           value="<?php echo htmlspecialchars($_SESSION['pending_mfa_login']['token'] ?? '', ENT_QUOTES); ?>">

                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="remember_me" name="remember_me">
                            <label class="form-check-label" for="remember_me">Remember Me</label>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-dark btn-block mb-3" name="mfa_login">Verify & Sign In</button>
                <?php endif; ?>

            </form>

            <?php if($config_client_portal_enable == 1){ ?>
                <?php if ((!empty($config_smtp_host) || !empty($config_smtp_provider)) || !empty($azure_client_id) || $oidc_portal_ready || isset($_GET['sso_error'])) { ?><hr><?php } // no empty divider when there is nothing below it ?>
                <?php if ((!empty($config_smtp_host) || !empty($config_smtp_provider))) { ?>
                    <a href="client/login_reset.php">Forgot password?</a>
                <?php } ?>
                <?php if (!empty($azure_client_id)) { ?>
                    <div class="col text-center mt-2">
                        <a href="client/login_microsoft.php">
                            <button type="button" class="btn btn-secondary">Login with Microsoft Entra</button>
                        </a>
                    </div>
                <?php } ?>
                <?php if ($oidc_portal_ready) { ?>
                    <div class="col text-center mt-2">
                        <a href="client/login_oidc.php">
                            <button type="button" class="btn btn-secondary">Single Sign-On</button>
                        </a>
                    </div>
                <?php } ?>
                <?php if (isset($_GET['sso_error'])) { ?>
                    <p class="text-center text-danger small mt-2 mb-0"><?php echo (($_GET['sso_error'] ?? '') === 'entra')
                        ? 'This Microsoft account, or its directory, is not approved for this portal login. Sign in with your usual Microsoft account, or ask your IT provider to approve your directory or reset the link.'
                        : 'Single sign-on could not complete. Please try again or contact your administrator.'; ?></p>
                <?php } ?>
            <?php } ?>

        </div>
    </div>

    </div><!-- /.container-tight -->
</div><!-- /.page.page-center -->

<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap5/js/bootstrap.bundle.min.js"></script>
<?php
/* plugins/adminlte4/js/adminlte.min.js is GONE. It only ever exported CardWidget,
   DirectChat, FullScreen, Layout, PushMenu and Treeview - none of which exist on
   a login page (no sidebar, no treeview, no cards with tools), and nothing here
   ever called the adminlte.* API. Its CSS is replaced by Tabler above. */
?>
<script src="js/login_prevent_resubmit.js"></script>
<script src="js/webauthn_signin.js"></script>

</body>
</html>
