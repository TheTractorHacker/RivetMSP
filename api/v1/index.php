<?php
define('FROM_API', true);
// RT1121-R3: only this front controller defines it. The legacy api/v1/<resource>/<verb>.php scripts (validate_api_key.php) refuse to run without it,
// whatever the web server does with PATH_INFO URLs such as /api/v1/clients/update.php/x.
define('API_VIA_ROUTER', true);

// Module switch: while the RMM module is off (the default), device and technician endpoints are answered here, before config.php and any database work.
require __DIR__ . '/rmm_gate.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Biometric, X-Api-Key');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$DOCUMENT_ROOT = realpath(__DIR__ . '/../../');
$_SERVER['DOCUMENT_ROOT'] = $DOCUMENT_ROOT;

require_once $DOCUMENT_ROOT . '/config.php';
require_once $DOCUMENT_ROOT . '/includes/db.php';
require_once $DOCUMENT_ROOT . '/functions.php';
require_once $DOCUMENT_ROOT . '/includes/load_company_settings.php';
require_once $DOCUMENT_ROOT . '/includes/load_global_settings.php';
require_once $DOCUMENT_ROOT . '/includes/redis_functions.php';
require_once __DIR__ . '/includes/api_db.php';
require_once __DIR__ . '/includes/api_ratelimit.php';

function api_response(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function api_error(int $code, string $message): void {
    api_response($code, ['error' => $message]);
}

// Parse route
$uri      = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base     = '/api/v1';
$path     = preg_replace('#^' . preg_quote($base, '#') . '#', '', $uri);
$segments = array_values(array_filter(explode('/', $path)));
$method   = $_SERVER['REQUEST_METHOD'];
$resource = $segments[0] ?? '';
if (isset($segments[1]) && is_numeric($segments[1])) {
    // resource/{id} or resource/{id}/{sub}, e.g. tickets/5/chat
    $id  = intval($segments[1]);
    $sub = $segments[2] ?? null;
} elseif (isset($segments[1]) && isset($segments[2]) && is_numeric($segments[2])) {
    // resource/{sub}/{id}, e.g. kb/articles/57
    $id  = intval($segments[2]);
    $sub = $segments[1];
} else {
    // resource or resource/{sub}, e.g. kb/categories
    $id  = null;
    $sub = $segments[1] ?? null;
}

// Normalize legacy-style URLs (e.g. /clients/read.php → resource=clients, sub=null)
$resource = preg_replace('/\.php$/', '', $resource);
if (is_string($sub)) {
    $sub = preg_replace('/\.php$/', '', $sub);
    if ($sub === '') {
        $sub = null;
    } elseif ($sub === 'read' && $id === null) {
        // Only the legacy resource/read.php shape (no numeric id) means "no
        // sub-resource" — resource/{id}/read is a distinct action route (e.g.
        // notifications/{id}/read) and must keep 'read' as a real sub-value,
        // or that route becomes permanently unreachable.
        $sub = null;
    }
}

// Public company identity: the same name/logo already displayed on the login page.
if ($resource === 'branding') {
    if ($method !== 'GET') api_error(405, 'Method not allowed');
    if (!api_rate_limit('branding_ip:' . getIP(), 60, 60)) {
        header('Retry-After: 60');
        api_error(429, 'Rate limit exceeded');
    }
    $logo = !empty($session_company_logo) ? basename($session_company_logo) : null;
    header('Cache-Control: public, max-age=300');
    api_response(200, [
        'name' => $session_company_name ?: APP_NAME,
        'logo_path' => $logo ? '/uploads/settings/' . rawurlencode($logo) : null,
    ]);
}

// Public endpoint: auth
if ($resource === 'auth') {
    // Tight per-IP limit on the unauthenticated login path. FAILS CLOSED if Redis is
    // down (logout stays available) so the throttle can't be lifted by taking Redis
    // away. auth.php also enforces a per-user failed-login lockout.
    require_once $DOCUMENT_ROOT . '/includes/redis_guards.php';
    $auth_ip = rivetIpKey((string) getIP());   // an IPv6 caller is limited per /64, not per address (a /64 holds 2^64 of them)
    if (!api_rate_limit('auth_ip:' . $auth_ip, 30, 60, ($_SERVER['REQUEST_METHOD'] ?? '') !== 'DELETE')) {
        header('Retry-After: 60');
        api_error(429, 'Rate limit exceeded');
    }
    require __DIR__ . '/auth.php';
    exit;
}

// Public endpoints: API documentation (OpenAPI spec + human-readable page).
// Read-only and contain no secrets — just the shape of the API — so they are
// served without a token, the same way `auth` is. This keeps GET /api/v1/docs
// browsable in a plain browser (which sends no Bearer token) and the spec
// fetchable by tooling (Swagger/Postman/CI). Light per-IP rate limit that
// fails open when Redis is down. The docs page is 100% self-contained (inline
// CSS, no JS, no external assets), so it renders safely under a strict
// `default-src 'self'` CSP.
if ($resource === 'openapi' || $resource === 'docs') {
    if (!api_rate_limit('docs_ip:' . getIP(), 60, 60)) {
        header('Retry-After: 60');
        api_error(429, 'Rate limit exceeded');
    }
    if ($method !== 'GET') api_error(405, 'Method not allowed');

    if ($resource === 'openapi') {
        $spec_path = __DIR__ . '/openapi.yaml';
        if (!is_readable($spec_path)) api_error(404, 'Spec not found');
        header('Content-Type: application/yaml; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        readfile($spec_path);
        exit;
    }

    require __DIR__ . '/docs.php';
    exit;
}

// Device-credential endpoints: the built-in endpoint agent (enroll / check-in / jobs / update download, file transfer chunks, log batches, plus the token-gated installer download,
// the Linux file download credential, and the hosted-installer download). Routed here, above the Bearer parsing and above the pre-auth JSON body read below, because a device
// credential is not an api_tokens row and that body read has no size ceiling. Each handler authenticates its caller, bounds its own body read and rate-limits itself
// (agent_device_api.php for the Core-protocol ones; agent_linux_file.php and agent_software.php are edition-mounted, not part of Core's frozen DeviceApi protocol -
// agent_linux_file.php authenticates with X-Install-Key/Bearer rvdl1..., agent_software.php with the job-bound secret in its own path segments). The RMM module is off by
// default: with the gate in front (rmm_gate.php) and the module switch off they answer 503 module_disabled (agent_software.php: 404, same as every other refusal there).
if ($resource === 'agent_enroll' || $resource === 'agent_checkin' || $resource === 'agent_jobs' || $resource === 'agent_installer' || $resource === 'agent_update' || $resource === 'agent_transfer' || $resource === 'agent_logs' || $resource === 'agent_changes' || $resource === 'agent_build_host' || $resource === 'agent_linux_file' || $resource === 'agent_software') {
    require __DIR__ . '/' . $resource . '.php';
    exit;
}

// RivetPanel device-token API (GitHub roadmap "Prompt 2"). Twin of the agent_* block above and routed here for the
// same reason: a panel device credential is not an api_tokens row, and PanelApi bounds and rate-limits its own
// body read. The module is off by default (settings.config_core_panel_enabled): PanelApi itself answers
// 503 module_disabled while off (see includes/panel_bootstrap.php, api/v1/includes/panel_device_api.php).
if ($resource === 'panel_enroll' || $resource === 'panel_me' || $resource === 'panel_categories' || $resource === 'panel_tickets' || $resource === 'panel_ticket_chat') {
    require __DIR__ . '/' . $resource . '.php';
    exit;
}

// All other endpoints require Bearer token
$api_token_row  = null;
$api_user_id    = null;

// Apache often strips Authorization header — try multiple sources
$authHeader = $_SERVER['HTTP_AUTHORIZATION']
           ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
           ?? '';
if (empty($authHeader) && function_exists('getallheaders')) {
    $hdrs = getallheaders();
    $authHeader = $hdrs['Authorization'] ?? $hdrs['authorization'] ?? '';
}

if (preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $m)) {
    $raw_token  = $m[1];
    $token_hash = hash('sha256', $raw_token);
    $esc        = mysqli_real_escape_string($mysqli, $token_hash);
    $sql        = mysqli_query($mysqli,
        "SELECT t.*, u.user_id, u.user_name, u.user_email, u.user_type
         FROM api_tokens t
         JOIN users u ON t.token_user_id = u.user_id
         WHERE t.token_hash = '$esc'
           AND u.user_status = 1
           AND u.user_archived_at IS NULL
           AND u.user_type = 1
         LIMIT 1"
    );
    $api_token_row = mysqli_fetch_assoc($sql);
    if ($api_token_row) {
        // Expire tokens inactive for more than 90 days
        $last_used = $api_token_row['token_last_used_at'] ?? $api_token_row['token_created_at'];
        if ($last_used && (time() - strtotime($last_used)) > 90 * 86400) {
            mysqli_query($mysqli, "DELETE FROM api_tokens WHERE token_hash = '$esc'");
            api_error(401, 'Session expired. Please log in again.');
        }
        $api_user_id        = intval($api_token_row['user_id']);
        $session_user_id    = $api_user_id;
        $session_name       = $api_token_row['user_name'];
        $session_company_id = 1;
        mysqli_query($mysqli, "UPDATE api_tokens SET token_last_used_at = NOW() WHERE token_hash = '$esc'");
    }
}

// Legacy api_key auth: accept header (preferred — keeps key out of server logs) or ?api_key= query param
$legacy_api_key_auth = false;
$legacy_key_raw = null;
$legacy_key_in_url_or_body = false;
if (!empty($_SERVER['HTTP_X_API_KEY'])) {
    $legacy_key_raw = $_SERVER['HTTP_X_API_KEY'];
} elseif (isset($_GET['api_key'])) {
    $legacy_key_raw = $_GET['api_key'];
    $legacy_key_in_url_or_body = true;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Some clients send the api_key in the JSON body instead of the query string
    $json_body = json_decode(file_get_contents('php://input'), true);
    if (is_array($json_body) && isset($json_body['api_key'])) {
        $legacy_key_raw = $json_body['api_key'];
        $legacy_key_in_url_or_body = true;
    }
}
// api_key_client_id, when non-zero, is the "Client Access" restriction an admin
// picked when creating this legacy key (0/NULL = "ALL CLIENTS"). This used to be
// stored but never actually read/enforced anywhere - every legacy key granted
// full instance-wide access regardless of this setting. api_client_scope_sql()/
// api_client_scope_ok() in includes/api_permissions.php now fold this in.
$api_key_client_id = null;
if (!$api_user_id && $legacy_key_raw !== null) {
    // MSP-AUTH-15a / -15d: a failed legacy key is counted per address (Redis, 20 per 5 minutes, then 429) and logged as API / Failed; a key that
    // is not a plain string (api_key[]=x, a JSON array) is just a wrong key, not a TypeError (HTTP 500).
    // Round 2: the key is looked up FIRST. A valid key is never refused because its address has failed before (shared egress, NAT, an integration
    // platform); only a value that is not a live key is counted, and the count is the atomic
    // increment itself (parallel guesses cannot overshoot 20). Rows in `logs` are bounded: the first failure and the one that reaches the limit,
    // per address and window (without Redis: one per address per minute through APCu, or 1 in 50).
    require_once $DOCUMENT_ROOT . '/includes/redis_guards.php';
    $legacy_ip  = (string) getIP();
    $legacy_ipk = rivetIpAggregateKey($legacy_ip);   // round 5: counted and logged per IPv6 /48 (IPv4: the address), so rotating /64s cannot write a row per request or reset the count
    if ($legacy_key_in_url_or_body) {
        header('Deprecation: true');   // keys in a URL or a request body end up in access logs and proxies: send X-Api-Key instead
    }
    // Round 3: an EXPIRED key is answered exactly like an unknown one (same 401, and it is counted), so the response cannot confirm that a leaked old value was
    // once a key; the difference is in the server-side log row only.
    $legacy_key_row = null;
    $legacy_key_expired = false;
    // Round 4: a LIVE key is never counted and never refused for its address's history (the 1-hour "good address" marker lapsed under continuous use and
    // locked a working integration out with 429, and any valid key from an address lifted the bound for every other value from it). The key is looked up FIRST
    // (one equality lookup on its SHA-256: keys are at least 32 random characters, enforced when one is created, so it is no guessing oracle); only a value
    // that is NOT a live key is counted (the atomic increment is the count, 20 per 5 minutes, then 429 for further wrong values). There is deliberately no
    // pre-lookup refusal: any such bound would be a way for a same-egress attacker to lock the real key holder out. Without Redis an APCu counter does the job.
    if (is_string($legacy_key_raw) && $legacy_key_raw !== '') {
        $legacy_key = mysqli_real_escape_string($mysqli, hash('sha256', $legacy_key_raw));
        $legacy_sql = mysqli_query($mysqli, "SELECT *, (api_key_expire > NOW()) AS legacy_live FROM api_keys WHERE api_key_secret = '$legacy_key' LIMIT 1");
        $legacy_found = $legacy_sql ? mysqli_fetch_assoc($legacy_sql) : null;
        if ($legacy_found) {
            if (!empty($legacy_found['legacy_live'])) {
                $legacy_key_row = $legacy_found;
            } else {
                $legacy_key_expired = true;
            }
        }
    }
    if (!$legacy_key_row) {
        $legacy_n = rivetFailAdd('apikey:ip:' . $legacy_ipk, 300);
        if ($legacy_n === null && function_exists('apcu_add') && function_exists('apcu_enabled') && apcu_enabled()) {
            $apk = 'rivet_apikey_ip:' . rivetFailScope() . $legacy_ipk;
            @apcu_add($apk, 0, 300);
            $legacy_n = (int) @apcu_inc($apk);
        }
        // log rows are bounded: the first failure and the one that reaches the soft limit per address and window; without any counter one per address key per minute
        $legacy_log = $legacy_n === null ? rivetLogOnce('apikey:' . $legacy_ipk, 60) : ($legacy_n === 1 || $legacy_n === 20);
        if ($legacy_log) {
            $session_ip = $legacy_ip;
            logAction('API', 'Failed', ($legacy_key_expired ? 'Rejected EXPIRED API key presented from ' : 'Rejected API key presented from ') . $legacy_ip);
        }
        if ($legacy_n !== null && $legacy_n > 20) {
            header('Retry-After: 300');
            api_error(429, 'Too many failed attempts');
        }
        api_error(401, 'Unauthorized');
    }
    if ($legacy_key_row) {
        // MSP-TENANT-7: a legacy key has no identity of its own - it acts as the lowest-id active staff user (documented in docs/API.md). A per-key user needs a schema change.
        $admin = mysqli_fetch_assoc(mysqli_query($mysqli,
            "SELECT user_id, user_name FROM users
             WHERE user_type = 1 AND user_status = 1 AND user_archived_at IS NULL
             ORDER BY user_id LIMIT 1"
        ));
        if ($admin) {
            $api_user_id        = intval($admin['user_id']);
            $session_user_id    = $api_user_id;
            $session_name       = $admin['user_name'];
            $session_company_id = 1;
            $legacy_api_key_auth = true;
            $api_key_client_id  = intval($legacy_key_row['api_key_client_id'] ?? 0) ?: null;
            $legacy_key_permission = ($legacy_key_row['api_key_permission'] ?? 'write') === 'read' ? 'read' : 'write';
        }
    }
}

// A 'read' legacy key (admin/api_keys.php "Permission" setting) may only GET -
// blocked here, once, before routing, rather than trusting every individual
// resource handler to check it. Bearer-token (per-user) auth is unaffected;
// this only restricts the instance-wide legacy X-Api-Key mechanism.
if ($legacy_api_key_auth && ($legacy_key_permission ?? 'write') === 'read' && $method !== 'GET') {
    api_error(403, 'This API key is read-only');
}

// Semi-public endpoint: crash-reports. Bearer/legacy-key parsing above already ran
// and set $api_user_id opportunistically when a valid token was presented, but this
// must not be blocked by the hard 401 gate below - the crash we most need visibility
// into is exactly the one that happens before login succeeds or while a token is
// invalid/expired, when there is no way for the client to authenticate.
if ($resource === 'crash-reports') {
    if (!api_rate_limit('crash_ip:' . getIP(), 20, 300)) {
        header('Retry-After: 300');
        api_error(429, 'Rate limit exceeded');
    }
    require __DIR__ . '/crash_reports.php';
    exit;
}

// Public endpoint: csat. Aggregate rating summary only - meant to be embedded
// directly on the MSP's own public marketing site as a rating/testimonial
// widget, so no login is possible or expected. Deliberately exposes nothing
// beyond what a Google review badge already would (no client/contact names,
// no ticket subjects) - see csat.php.
if ($resource === 'csat') {
    if ($method !== 'GET') {
        api_error(405, 'Method not allowed');
    }
    if (!api_rate_limit('csat_ip:' . getIP(), 60, 300)) {
        header('Retry-After: 300');
        api_error(429, 'Rate limit exceeded');
    }
    require __DIR__ . '/csat.php';
    exit;
}

if (!$api_user_id) {
    api_error(401, 'Unauthorized');
}

// ── Per-caller rate limit ────────────────────────────────────────────────────
// Best-effort abuse guard; fails open when Redis is unavailable. Keyed per
// token (or per legacy key / per user) so one caller can't starve others.
// Long-lived SSE streams are excluded so a held-open connection
// (notifications/stream, tickets/{id}/chat?stream=1) never trips the limiter —
// this counts connections, not stream duration.
$is_sse_stream = ($resource === 'notifications' && $sub === 'stream')
              || ($resource === 'tickets' && $sub === 'chat' && isset($_GET['stream']));
if (!$is_sse_stream) {
    if ($api_token_row) {
        $rl_bucket = 'tok:' . substr($token_hash, 0, 40);
        $rl_label = 'token:' . intval($api_token_row['token_id'] ?? 0);
    } elseif ($legacy_api_key_auth) {
        $rl_bucket = 'key:' . substr($legacy_key, 0, 40);
        $rl_label = 'api_key:' . intval($legacy_key_row['api_key_id'] ?? 0);
    } else {
        $rl_bucket = 'usr:' . intval($api_user_id);
        $rl_label = 'user:' . intval($api_user_id);
    }
    // Per key (or token) and per address; the limit is Administration > API Keys > Rate limit (0 = off). 429 + Retry-After.
    api_enforce_rate_limit($rl_bucket, $rl_label, $api_user_id ? intval($api_user_id) : null, getIP());
}

// Route
switch ($resource) {
    case 'dashboard':     require __DIR__ . '/dashboard.php';     break;
    case 'tickets':
        if ($sub === 'charges' || $sub === 'worksheets') {
            require __DIR__ . '/worksheets.php';
        } elseif ($sub === 'outtake' || $sub === 'outtakes') {
            require __DIR__ . '/outtakes.php';
        } elseif ($sub === 'attachments') {
            require __DIR__ . '/tickets.php';
        } else {
            require __DIR__ . '/tickets.php';
        }
        break;
    case 'statuses':      require __DIR__ . '/tickets.php';      break;
    case 'alerts':        require __DIR__ . '/alerts.php';       break;
    case 'endpoint_devices': require __DIR__ . '/endpoint_devices.php'; break;
    case 'ticket-categories':
    case 'ticket_categories':
        require __DIR__ . '/ticket_categories.php';
        break;
    case 'clients':
        if ($sub !== null && !is_numeric($sub ?? '')) {
            require __DIR__ . '/client_tabs.php';
        } else {
            require __DIR__ . '/clients.php';
        }
        break;
    case 'contacts':      require __DIR__ . '/contacts.php';      break;
    case 'assets':        require __DIR__ . '/assets.php';        break;
    case 'relationships': require __DIR__ . '/relationships.php'; break;
    case 'credentials':
        if ($legacy_api_key_auth) { api_error(403, 'Credentials endpoint requires a user API token'); }
        require __DIR__ . '/credentials.php'; break;
    case 'quotes':        require __DIR__ . '/quotes.php';        break;
    case 'invoices':      require __DIR__ . '/invoices.php';      break;
    case 'expenses':      require __DIR__ . '/expenses.php';      break;
    case 'worksheets':        require __DIR__ . '/worksheets.php'; break;
    case 'outtakes':          require __DIR__ . '/outtakes.php';  break;
    case 'worksheet-templates': require __DIR__ . '/worksheets.php'; break;
    case 'products':    require __DIR__ . '/products.php'; break;
    case 'search':      require __DIR__ . '/search.php';   break;
    case 'reports':     require __DIR__ . '/reports.php';  break;
    case 'kb':          require __DIR__ . '/kb.php';        break;
    case 'ticket-views':
    case 'ticket_views':
        require __DIR__ . '/ticket_views.php';
        break;
    case 'me':
        if ($legacy_api_key_auth) { api_error(403, 'Profile endpoint requires a user API token'); }
        require __DIR__ . '/me.php';
        break;
    case 'appointments': require __DIR__ . '/appointments.php'; break;
    case 'notifications':
        if ($sub === 'stream') {
            require __DIR__ . '/notifications_stream.php';
        } else {
            require __DIR__ . '/notifications.php';
        }
        break;
    case 'validate_api_key': api_response(200, ['success' => 'True', 'message' => 'API key is valid']); break;
    default:              api_error(404, 'Not found');
}
