<?php
// MSP-DATA-4 (red team 2026-11-21): the Apache rules (.htaccess) must refuse everything the nginx rules refuse (MSP-DS-182).
// Evaluates the real .htaccess RedirectMatch / RewriteRule patterns (no Apache needed) and the real nginx template's deny regexes
// against the same URL corpus, and fails if nginx refuses a path Apache would serve. Run: php tests/msp_rt1121_data_4_htaccess_parity.php
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$ht = file_get_contents($root . '/.htaccess');
$tpl = file_get_contents($root . '/deploy/templates/itflow-locations.conf');
$dock = file_get_contents($root . '/docker/nginx.conf');

// ---- Apache model: RedirectMatch <code> <regex> (URL with leading slash) and RewriteRule <regex> - [F] (no leading slash), in file order,
// with the mcp RewriteRules ([END]) taking an internal hop that is never re-checked.
$denyApache = [];   // [kind, compiled pattern]
$mcpRules = [];
foreach (preg_split('/\R/', $ht) as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') { continue; }
    if (preg_match('/^RedirectMatch\s+(\d+)\s+(?:"(.*)"|(\S+))\s*$/', $line, $m)) {
        $re = $m[2] !== '' ? $m[2] : $m[3];
        $denyApache[] = ['redirect', '#' . str_replace('#', '\#', $re) . '#'];
    } elseif (preg_match('/^RewriteRule\s+(\S+)\s+-\s+\[F\]\s*$/', $line, $m)) {
        $denyApache[] = ['rewrite', '#' . $m[1] . '#'];
    } elseif (preg_match('/^RewriteRule\s+(\S+)\s+(\S+)\s+\[END\]\s*$/', $line, $m)) {
        $mcpRules[] = ['#' . $m[1] . '#', $m[2]];
    }
}
$apacheDenies = function (string $url) use ($denyApache, $mcpRules): bool {
    foreach ($mcpRules as [$re, $to]) { if (preg_match($re, ltrim($url, '/'))) { return false; } }   // rewritten internally and [END]: served
    foreach ($denyApache as [$kind, $re]) {
        $subject = $kind === 'rewrite' ? ltrim($url, '/') : $url;
        if (@preg_match($re, $subject) === 1) { return true; }
    }
    return false;
};

// ---- nginx model: the top-level deny regexes of the shipped template, plus the ^~ prefixes that the template restates them in.
$nginxRegexes = [];
foreach ([$tpl, $dock] as $conf) {
    $indent = $conf === $tpl ? '' : ' {4}';   // top-level locations only (nested ones belong to a ^~ prefix)
    preg_match_all('/^' . $indent . 'location (~\*?) (\S+) \{\s*(?:#[^\n]*\n\s*)?(?:deny all|return 40[34])/m', $conf, $mm, PREG_SET_ORDER);
    foreach ($mm as $m) { $nginxRegexes[$conf === $tpl ? 'tpl' : 'dock'][] = [$m[1] === '~*' ? 'i' : '', $m[2]]; }
}
$ok('parsed deny regexes from both nginx files', count($nginxRegexes['tpl'] ?? []) >= 5 && count($nginxRegexes['dock'] ?? []) >= 5);
$nginxDenies = function (string $url, array $set): bool {
    if (str_starts_with($url, '/uploads/') || str_starts_with($url, '/.well-known/')) { return false; }   // ^~ prefixes: their own nested rules
    if ($url === '/api/v1/openapi.yaml') { return false; }   // location = /api/v1/openapi.yaml beats every regex
    foreach ($set as [$flag, $re]) { if (preg_match('#' . str_replace('#', '\#', $re) . '#' . $flag, $url) === 1) { return true; } }
    return $url === '/composer.json';
};
$ok('apache deny rules parsed', count($denyApache) >= 5);

$corpus = [
    '/db.sql', '/composer.lock', '/CHANGELOG.md', '/README.md', '/SECURITY.md', '/docker-compose.yml', '/docs/x.md', '/sub/dir/notes.md', '/agent/x.sql',
    '/scripts/run.sh', '/deploy/x.sh', '/a/b.bak', '/a/b.dist', '/a/B.SQL', '/a/b.YAML', '/composer.json', '/.env', '/.env.example', '/agent/.env', '/.git/config', '/.gitignore',
    '/config/firebase.json', '/config.php', '/backups/rmm-state/x', '/restore/passphrase', '/restore/backup.tar.gz.enc', '/tests/x.php', '/vendor/autoload.php', '/vendor/a/b.js', '/src/Mail/SenderAuth.php', '/includes/functions.php',
    '/odoo_addons/x/a.py', '/mcp_server/index.php', '/setup/setup_functions.php', '/plugins/x/a.php', '/plugins/x/readme.md', '/css/app.md',
    // served
    '/index.php', '/login.php', '/agent/index.php', '/agent/includes/x.php', '/css/app.css', '/js/a.js', '/fonts/a.woff2', '/plugins/DataTables/a.js', '/img/logo.png', '/robots.txt',
    '/api/v1/openapi.yaml', '/api/v1/index.php', '/uploads/clients/1/abc.pdf', '/uploads/tickets/2/notes.md', '/.well-known/acme-challenge/token', '/.well-known/security.txt',
    '/mcp', '/.well-known/oauth-protected-resource', '/setup/index.php',
    // RT1121-R2: legacy per-verb API scripts (nginx 403s them; Apache used to execute them, bypassing the read-only-key gate)
    '/api/v1/clients/create.php', '/api/v1/contacts/update.php', '/api/v1/tickets/delete.php', '/api/v1/assets/read.php', '/api/v1/credentials/create.php', '/api/v1/a/b/c.php',
    '/api/v1/tickets.php', '/api/v1/clients', '/api/v1/clients/5', '/api/v1/docs.php',
    // RT1121-R3: PATH_INFO forms of the legacy scripts
    '/api/v1/clients/create.php/x', '/api/v1/clients/archive.php/', '/api/v1/x/y.php/z', '/api/v1/assets/update.php/..%2f',
];
$must = [];   // paths nginx refuses that Apache must refuse too
$known = [    // deliberate differences: nginx has a nested/^~ rule that Apache expresses elsewhere
    '/plugins/x/a.php' => 'apache: RedirectMatch 403 for php under plugins/',
];
foreach ($corpus as $u) {
    $ng = $nginxDenies($u, $nginxRegexes['tpl'] ?? []);
    $ngDock = $nginxDenies($u, $nginxRegexes['dock'] ?? []);
    $ap = $apacheDenies($u);
    if ($u === '/plugins/x/a.php') { $ok("$u: nginx nested block / apache RedirectMatch both refuse", $ap); continue; }
    if ($ng) { $ok("$u: nginx refuses, so Apache must (apache " . ($ap ? 'refuses' : 'SERVES') . ')', $ap); }
    else { $ok("$u: served by nginx, still served by Apache (apache " . ($ap ? 'REFUSES' : 'serves') . ')', !$ap); }
    $ok("$u: docker/nginx.conf agrees with the deploy template", $ng === $ngDock);
}
// the .well-known and openapi exceptions and the mcp rewrite are explicit in the rules
$ok('.htaccess keeps the api/v1/openapi.yaml exception', str_contains($ht, 'api/v1/openapi\.yaml'));
$ok('.htaccess mcp rewrite rules come BEFORE the source-tree refusal (so [END] lets the internal hop through)', strpos($ht, 'RewriteRule ^mcp$') < strpos($ht, 'RewriteRule ^(tests|vendor|src'));
// RT1121-R2: no directory listings, no MultiViews negotiation; the api/v1 sub-config refuses the legacy scripts itself too.
$ok('.htaccess disables directory listings and MultiViews', (bool) preg_match('/^Options\s+.*-Indexes/m', $ht) && (bool) preg_match('/^Options\s+.*-MultiViews/m', $ht));
$ok('uploads/.htaccess disables directory listings', (bool) preg_match('/^Options\s+.*-Indexes/m', (string) file_get_contents($root . '/uploads/.htaccess')));
$apiHt = (string) file_get_contents($root . '/api/v1/.htaccess');
$apiRule = preg_match('/^RewriteRule\s+(\S+)\s+-\s+\[F\]\s*$/m', $apiHt, $am) ? '#' . $am[1] . '#' : '#never#';
$ok('api/v1/.htaccess refuses <resource>/<verb>.php (PATH_INFO forms too) before the front controller', $apiRule !== '#never#' && str_contains($am[1], '(/|$)') && strpos($apiHt, '[F]') < strpos($apiHt, 'index.php [QSA,L]'));
// the in-directory rule, evaluated against the per-directory path (the real rule text, not a copy)
foreach (['clients/create.php' => true, 'tickets/delete.php' => true, 'clients/create.php/x' => true, 'clients/archive.php/' => true, 'x/y.php/z' => true,
          'tickets.php' => false, 'clients/5' => false, 'index.php' => false, 'tickets.php/x' => false] as $rel => $deny) {
    $ok("api/v1/.htaccess rule on $rel: " . ($deny ? 'refused' : 'passed'), (preg_match($apiRule, $rel) === 1) === $deny);
}
// RT1121-R3 (M1): refused in code too, independent of the web server. Only the router defines API_VIA_ROUTER; every legacy script gets in through validate_api_key.php.
$vk = (string) file_get_contents($root . '/api/v1/validate_api_key.php');
$ok('api/v1/index.php defines API_VIA_ROUTER, nothing else does', str_contains((string) file_get_contents($root . '/api/v1/index.php'), "define('API_VIA_ROUTER', true)")
    && trim((string) shell_exec('grep -rl "define(.API_VIA_ROUTER" ' . escapeshellarg($root . '/api') . ' ' . escapeshellarg($root . '/includes') . ' | wc -l')) === '1');
$ok('validate_api_key.php refuses with 403 before any include unless API_VIA_ROUTER', preg_match("/^if \(!defined\('API_VIA_ROUTER'\)\) \{\s+http_response_code\(403\);/m", $vk) === 1 && strpos($vk, 'API_VIA_ROUTER') < strpos($vk, 'require_once'));
$bad = [];
foreach (glob($root . '/api/v1/*/*.php') as $f) {
    $c = (string) file_get_contents($f);
    if (!str_contains($c, 'validate_api_key') && !str_contains($c, "defined('FROM_API')") && !str_contains($c, 'API_VIA_ROUTER') && basename($f) !== 'readme.php') { $bad[] = basename($f); }
}
$ok('every legacy sub-directory script is guarded (validate_api_key / FROM_API / API_VIA_ROUTER): ' . implode(',', $bad), $bad === []);
// runtime: running a legacy script as its own request (what Apache does for create.php/x) answers 403 and never reaches the key check
$out = (string) shell_exec('cd ' . escapeshellarg($root . '/api/v1/clients') . ' && php -r ' . escapeshellarg('$_SERVER["REQUEST_METHOD"]="POST"; include "create.php";') . ' 2>&1');
$ok('a legacy script run standalone answers Forbidden', str_contains($out, '"error":"Forbidden"'));
exit($fail ? 1 : 0);
