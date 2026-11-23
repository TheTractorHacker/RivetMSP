<?php

// Keep PHP sessions alive
// Receives requests via AJAX in the background every 8 mins to prevent PHP garbage collection ending sessions
//  See footer.php & js/keepalive.js

// MSP-AUTH-15e: strict mode (an id the server did not issue is never adopted), cookie-only, HttpOnly, SameSite=Lax like the rest of the app,
// and no session at all for a caller who sent no session cookie (this endpoint must not mint sessions for anonymous requests).
if (empty($_COOKIE[session_name()]) || !is_string($_COOKIE[session_name()])) {
    exit;
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
$keepalive_https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['path' => '/', 'httponly' => true, 'secure' => $keepalive_https, 'samesite' => 'Lax']);
session_start();
session_write_close();
