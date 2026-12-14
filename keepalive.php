<?php

// Keep PHP sessions alive
// Receives requests via AJAX in the background every 8 mins to prevent PHP garbage collection ending sessions
//  See footer.php & js/keepalive.js

// MSP-AUTH-15e: strict mode (an id the server did not issue is never adopted), cookie-only, HttpOnly, SameSite=Lax like the rest of the app,
// and no session at all for a caller who sent no session cookie, or one the server does not know (this endpoint must not mint sessions for anonymous
// requests: with the files handler an unknown or malformed id used to get a brand-new session file and a Set-Cookie).
if (empty($_COOKIE[session_name()]) || !is_string($_COOKIE[session_name()]) || !preg_match('/^[A-Za-z0-9,-]{22,256}$/', $_COOKIE[session_name()])) {
    exit;
}
if (ini_get('session.save_handler') === 'files') {
    $keepalive_path  = (string) session_save_path();
    $keepalive_depth = 0;
    if (($semi = strrpos($keepalive_path, ';')) !== false) {
        // "N;/path" (or "N;MODE;/path"): the files live in N levels of sub-directories named by the first N characters of the session id (mod_files.sh)
        $keepalive_depth = max(0, (int) explode(';', $keepalive_path)[0]);
        $keepalive_path  = substr($keepalive_path, $semi + 1);
    }
    $keepalive_path = $keepalive_path !== '' ? $keepalive_path : sys_get_temp_dir();
    $keepalive_id   = (string) $_COOKIE[session_name()];
    $keepalive_dir  = rtrim($keepalive_path, '/') . '/' . ($keepalive_depth > 0 ? implode('/', str_split(substr($keepalive_id, 0, $keepalive_depth))) . '/' : '');
    if (!is_file($keepalive_dir . 'sess_' . $keepalive_id)) {
        exit;
    }
}
// this request only touches the session file; it must not run the garbage collector with PHP's default (24 minute) lifetime, which is shorter than the
// app's session lifetime (the other entry points set it) and could delete other users' sessions
ini_set('session.gc_probability', '0');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
$keepalive_https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['path' => '/', 'httponly' => true, 'secure' => $keepalive_https, 'samesite' => 'Lax']);
session_start();
session_write_close();
