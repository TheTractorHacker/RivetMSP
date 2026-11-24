<?php
// Run: php tests/msp_rt1121_r6_htaccess_lint.php
// RT1121-R6: every repo .htaccess line must be blank, a comment, or start with a known Apache directive / container tag. A stray non-directive line (the R5
// leftover "Options -Indexes ... in the vhost instead") makes Apache answer HTTP 500 for every request, and no PHP test notices.
$root = dirname(__DIR__);
$fails = 0;
$ok = function (string $name, bool $cond) use (&$fails) { echo ($cond ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$cond) { $fails++; } };
$known = ['Options', 'Require', 'Header', 'RedirectMatch', 'Redirect', 'RewriteEngine', 'RewriteRule', 'RewriteCond', 'RewriteBase', 'Order', 'Deny', 'Allow', 'Satisfy',
    'DirectoryIndex', 'AddType', 'RemoveType', 'RemoveHandler', 'AddHandler', 'RemoveHandler', 'SetHandler', 'ErrorDocument', 'ForceType', 'FileETag', 'ExpiresActive', 'ExpiresByType', 'ExpiresDefault',
    'php_flag', 'php_value', 'php_admin_flag', 'php_admin_value', 'SetEnv', 'SetEnvIf', 'BrowserMatch', 'AddDefaultCharset', 'IndexIgnore', 'LimitRequestBody', 'AuthType', 'AuthName', 'AuthUserFile'];
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $p = $f->getPathname();
    if ($f->getFilename() === '.htaccess' && !str_contains($p, '/vendor/') && !str_contains($p, '/node_modules/') && !str_contains($p, '/.scratch_app_') && !str_contains($p, '/.git/')) { $files[] = $p; }
}
$ok('found the repo .htaccess files (' . count($files) . ')', count($files) >= 3);
foreach ($files as $p) {
    $rel = substr($p, strlen($root) + 1);
    $open = [];
    $bad = [];
    foreach (preg_split('/\R/', (string) file_get_contents($p)) as $n => $line) {
        $t = trim($line);
        if ($t === '' || $t[0] === '#') { continue; }
        if (preg_match('#^</(\w+)>#', $t, $m)) { if (array_pop($open) !== strtolower($m[1])) { $bad[] = ($n + 1) . ': unbalanced </' . $m[1] . '>'; } continue; }
        if (preg_match('#^<(\w+)[\s>]#', $t, $m)) { if (in_array(strtolower($m[1]), ['ifmodule', 'files', 'filesmatch', 'limit', 'limitexcept', 'ifdefine', 'directory', 'location', 'locationmatch', 'if', 'elseif', 'else', 'requireall', 'requireany', 'requirenone'], true)) { $open[] = strtolower($m[1]); continue; } $bad[] = ($n + 1) . ': unknown container'; continue; }
        $word = preg_split('/\s+/', $t, 2)[0];
        if (!in_array($word, $known, true)) { $bad[] = ($n + 1) . ': "' . substr($t, 0, 60) . '"'; }
        if (preg_match('/`/', $t) && !preg_match('/^(RewriteRule|RewriteCond|Header)\b/', $t)) { $bad[] = ($n + 1) . ': stray backtick'; }
    }
    if ($open) { $bad[] = 'unclosed container ' . end($open); }
    $ok("$rel has only directives, containers, comments and blanks" . ($bad ? ' [' . implode('; ', $bad) . ']' : ''), !$bad);
}
exit($fails ? 1 : 0);
