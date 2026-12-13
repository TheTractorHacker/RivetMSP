<?php
// Run: php tests/msp_rt1121_r6_htaccess_lint.php
// RT1121-R6/R7: a small argument-aware .htaccess checker (not only the first word). Every tracked .htaccess must pass it, and a set of crafted lines that make Apache
// answer HTTP 500 for every request (the R5 stray "Options ... in the vhost instead" leftover with and without its backtick, mixed +/- Options, trailing comments,
// <Directory>, unguarded php_flag, unbalanced quotes, a RedirectMatch with no regex ...) must each be refused by it. Directive names are case-insensitive.
// It is a model, not httpd: `apache2 -t` on a docroot copy remains the final word where available.

function htaccessLint(string $text): array
{
    $errs = [];
    $stack = [];
    $lines = preg_split('/\r\n|\n|\r/', $text);
    foreach ($lines as $i => $raw) {
        $n = $i + 1;
        $t = trim($raw);
        if ($t === '' || $t[0] === '#') { if ($t !== '' && str_ends_with($raw, '\\')) { $errs[] = "$n: comment ends in a backslash (joins the next line)"; } continue; }
        if (str_ends_with($t, '\\')) { $errs[] = "$n: trailing backslash continuation"; continue; }
        // closing tag
        if (preg_match('#^</([A-Za-z]+)\s*>$#', $t, $m)) { if (strtolower(explode(':', (string) array_pop($stack))[0]) !== strtolower($m[1])) { $errs[] = "$n: unbalanced </{$m[1]}>"; } continue; }
        // tokenise honouring quotes
        $tokens = [];
        $len = strlen($t);
        $pos = 0;
        $badQuote = false;
        while ($pos < $len) {
            if (ctype_space($t[$pos])) { $pos++; continue; }
            $tok = '';
            if ($t[$pos] === '"' || $t[$pos] === "'") {
                $q = $t[$pos]; $pos++;
                $closed = false;
                while ($pos < $len) {
                    if ($t[$pos] === '\\' && $pos + 1 < $len) { $tok .= $t[$pos + 1]; $pos += 2; continue; }
                    if ($t[$pos] === $q) { $closed = true; $pos++; break; }
                    $tok .= $t[$pos++];
                }
                if (!$closed) { $badQuote = true; break; }
            } else {
                while ($pos < $len && !ctype_space($t[$pos])) {
                    if ($t[$pos] === '"' || $t[$pos] === "'") { $q = $t[$pos]; $tok .= $t[$pos++]; while ($pos < $len && $t[$pos] !== $q) { if ($t[$pos] === '\\') { $tok .= $t[$pos++]; } if ($pos < $len) { $tok .= $t[$pos++]; } } if ($pos < $len) { $tok .= $t[$pos++]; } else { $badQuote = true; } continue; }
                    if ($t[$pos] === '\\' && $pos + 1 < $len) { $tok .= $t[$pos] . $t[$pos + 1]; $pos += 2; continue; }
                    $tok .= $t[$pos++];
                }
            }
            $tokens[] = $tok;
        }
        if ($badQuote) { $errs[] = "$n: unbalanced quote"; continue; }
        if (!$tokens) { continue; }
        // container open
        if ($t[0] === '<') {
            if (!str_ends_with($t, '>')) { $errs[] = "$n: container tag does not end with >"; continue; }
            if (!preg_match('#^<([A-Za-z]+)(\s+(.*))?>$#', $t, $m)) { $errs[] = "$n: malformed container"; continue; }
            $name = strtolower($m[1]); $arg = trim($m[3] ?? '');
            if (!in_array($name, ['ifmodule', 'files', 'filesmatch', 'limit', 'limitexcept', 'ifdefine', 'if', 'requireall', 'requireany', 'requirenone', 'ifversion'], true)) { $errs[] = "$n: <{$m[1]}> is not allowed in .htaccess"; continue; }
            if (in_array($name, ['ifmodule', 'files', 'filesmatch', 'limit', 'limitexcept', 'ifdefine', 'if'], true) && $arg === '') { $errs[] = "$n: <{$m[1]}> needs an argument"; }
            if ($name === 'ifmodule' && !preg_match('/^!?(mod_[A-Za-z0-9_]+\.c|[A-Za-z0-9_]+_module)$/', trim($arg, "\"'"))) { $errs[] = "$n: IfModule argument"; }
            $stack[] = ($name === 'ifmodule' ? 'ifmodule:' . trim($arg, "\"'") : $name);
            continue;
        }
        $d = strtolower(array_shift($tokens));
        $a = $tokens;
        $na = count($a);
        foreach ($a as $tk) { if ($tk !== '' && $tk[0] === '#') { $errs[] = "$n: trailing comment on a directive line (Apache does not allow it)"; continue 2; } }
        $need = function (int $min, ?int $max = null) use (&$errs, $n, $d, $na): bool { if ($na < $min || ($max !== null && $na > $max)) { $errs[] = "$n: $d takes " . ($max === null ? "at least $min" : ($min === $max ? "$min" : "$min-$max")) . " argument(s), has $na"; return false; } return true; };
        switch ($d) {
            case 'options':
                if (!$need(1)) { break; }
                $signed = 0; $bare = 0;
                foreach ($a as $w) {
                    if (!preg_match('/^([+-]?)(indexes|includes|includesnoexec|followsymlinks|symlinksifownermatch|execcgi|multiviews|all|none)$/i', $w, $m)) { $errs[] = "$n: illegal Options word '$w'"; continue; }
                    if ($m[1] === '') { $bare++; } else { $signed++; }
                }
                if ($signed && $bare) { $errs[] = "$n: Options mixes +/- and plain words"; }
                break;
            case 'require':
                if (!$need(1)) { break; }
                $w = $a;
                if (strtolower($w[0]) === 'not') { array_shift($w); }
                $prov = strtolower($w[0] ?? '');
                if (!in_array($prov, ['all', 'env', 'method', 'expr', 'user', 'group', 'valid-user', 'ip', 'host', 'local', 'forward-dns'], true)) { $errs[] = "$n: unknown Require provider '$prov'"; break; }
                if ($prov === 'all' && !(count($w) === 2 && in_array(strtolower($w[1]), ['granted', 'denied'], true))) { $errs[] = "$n: Require all needs granted|denied"; }
                if (in_array($prov, ['env', 'method', 'expr', 'user', 'group', 'ip', 'host', 'forward-dns'], true) && count($w) < 2) { $errs[] = "$n: Require $prov needs an argument"; }
                if (in_array($prov, ['valid-user', 'local'], true) && count($w) !== 1) { $errs[] = "$n: Require $prov takes no argument"; }
                break;
            case 'order':
                if ($need(1, 1) && !in_array(strtolower($a[0]), ['allow,deny', 'deny,allow', 'mutual-failure'], true)) { $errs[] = "$n: Order argument"; }
                break;
            case 'allow': case 'deny':
                if ($need(2) && strtolower($a[0]) !== 'from') { $errs[] = "$n: $d needs 'from'"; }
                break;
            case 'satisfy':
                if ($need(1, 1) && !in_array(strtolower($a[0]), ['all', 'any'], true)) { $errs[] = "$n: Satisfy argument"; }
                break;
            case 'redirect': case 'redirectmatch':
                if (!$need(2, 3)) { break; }
                $st = strtolower($a[0]);
                $isStatus = ctype_digit($a[0]) || in_array($st, ['permanent', 'temp', 'seeother', 'gone'], true);
                if ($isStatus) {
                    $code = ctype_digit($a[0]) ? (int) $a[0] : ['permanent' => 301, 'temp' => 302, 'seeother' => 303, 'gone' => 410][$st];
                    if ($code < 100 || $code > 599) { $errs[] = "$n: status $code"; }
                    $isRedirectCode = $code >= 300 && $code <= 399;
                    if ($na < 2) { $errs[] = "$n: $d status without a path/regex"; }
                    elseif ($isRedirectCode && $na !== 3) { $errs[] = "$n: $d with a 3xx status needs a target URL"; }
                    elseif (!$isRedirectCode && $na !== 2) { $errs[] = "$n: $d with a non-redirect status takes no target URL"; }
                    $rx = $a[1] ?? '';
                } else {
                    if ($na !== 2) { $errs[] = "$n: $d without a status takes path and URL"; }
                    $rx = $a[0];
                }
                if ($d === 'redirectmatch' && @preg_match('~' . str_replace('~', '\~', $rx) . '~', '') === false) { $errs[] = "$n: RedirectMatch regex does not compile"; }
                break;
            case 'header': case 'requestheader':
                $w = $a;
                if ($d === 'header' && $w && in_array(strtolower($w[0]), ['always', 'onsuccess'], true)) { array_shift($w); }
                if (!$w) { $errs[] = "$n: $d needs an action"; break; }
                $act = strtolower(array_shift($w));
                $min = ['set' => 2, 'setifempty' => 2, 'append' => 2, 'merge' => 2, 'add' => 2, 'unset' => 1, 'echo' => 1, 'edit' => 3, 'edit*' => 3];
                if (!isset($min[$act])) { $errs[] = "$n: $d action '$act'"; break; }
                if (count($w) < $min[$act] || count($w) > $min[$act] + 1) { $errs[] = "$n: $d $act argument count"; }
                break;
            case 'rewriteengine':
                if ($need(1, 1) && !in_array(strtolower($a[0]), ['on', 'off'], true)) { $errs[] = "$n: RewriteEngine argument"; }
                break;
            case 'rewritecond':
                $need(2, 3);
                break;
            case 'rewriterule':
                if (!$need(2, 3)) { break; }
                if ($na === 3 && !preg_match('/^\[(?:(?:B|BNP|BNE|C|CO|DPI|E|END|F|G|H|L|N|NC|NE|NS|NV|P|PT|QSA|QSD|QSL|R|S|T|UnsafeAllow3F|UnsafePrefixStat)(?:=[^,\]\s]*)?)(?:,(?:B|BNP|BNE|C|CO|DPI|E|END|F|G|H|L|N|NC|NE|NS|NV|P|PT|QSA|QSD|QSL|R|S|T|UnsafeAllow3F|UnsafePrefixStat)(?:=[^,\]\s]*)?)*\]$/i', $a[2])) { $errs[] = "$n: RewriteRule flags '{$a[2]}'"; }
                break;
            case 'rewritebase': $need(1, 1); break;
            case 'php_flag':
                if ($need(2, 2) && !in_array(strtolower($a[1]), ['on', 'off', '1', '0', 'true', 'false'], true)) { $errs[] = "$n: php_flag value"; }
                if (!preg_grep('/^ifmodule:!?mod_php\d*\.c$/', $stack)) { $errs[] = "$n: php_flag outside <IfModule mod_php*.c> (Invalid command under PHP-FPM)"; }
                break;
            case 'php_value':
                $need(2);
                if (!preg_grep('/^ifmodule:!?mod_php\d*\.c$/', $stack)) { $errs[] = "$n: php_value outside <IfModule mod_php*.c> (Invalid command under PHP-FPM)"; }
                break;
            case 'removehandler': case 'removetype': case 'addtype': case 'addhandler': case 'sethandler': case 'directoryindex': case 'indexignore': case 'forcetype':
            case 'errordocument': case 'setenv': case 'setenvif': case 'browsermatch': case 'adddefaultcharset': case 'limitrequestbody': case 'fileetag': case 'authtype': case 'authname': case 'authuserfile':
            case 'expiresactive': case 'expiresbytype': case 'expiresdefault':
                $need(1);
                break;
            default:
                $errs[] = "$n: unknown or not-allowed directive '$d'";
        }
    }
    if ($stack) { $errs[] = 'unclosed container ' . end($stack); }
    return $errs;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) { return; }   // included by another test: only the function

$root = dirname(__DIR__);
$fails = 0;
$ok = function (string $name, bool $cond) use (&$fails) { echo ($cond ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$cond) { $fails++; } };

// 1. every tracked .htaccess passes (git ls-files; a tree without .git is walked with a pruned, unreadable-directory-tolerant iterator; plugins/vendor stays in scope)
$files = [];
$ls = [];
exec('git -C ' . escapeshellarg($root) . ' ls-files -z -- ' . escapeshellarg('*.htaccess') . ' ' . escapeshellarg('.htaccess') . ' 2>/dev/null', $ls);
if ($ls) { foreach (explode("\0", implode("\n", $ls)) as $r) { $r = trim($r, "\n"); if ($r !== '' && is_file("$root/$r")) { $files[] = "$root/$r"; } } }
if (!$files) {
    $dirs = new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), function ($f) use ($root) {
        $b = $f->getFilename();
        if ($f->isDir()) { return !in_array($b, ['.git', 'node_modules'], true) && !str_starts_with($b, '.scratch_app_') && !($f->getPath() === $root && $b === 'vendor'); }
        return $b === '.htaccess';
    });
    foreach (new RecursiveIteratorIterator($dirs, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD) as $f) { $files[] = $f->getPathname(); }
}
$ok('found the repo .htaccess files (' . count($files) . ')', count($files) >= 3);
foreach ($files as $p) {
    $rel = substr($p, strlen($root) + 1);
    $bad = htaccessLint((string) file_get_contents($p));
    $ok("$rel passes the .htaccess checker" . ($bad ? ' [' . implode('; ', $bad) . ']' : ''), !$bad);
}

// 2. crafted lines that make Apache answer 500 are each refused (negative fixtures through the same checker)
$good = "Options -Indexes -MultiViews\nRedirectMatch 404 ^/(\\.git|x)\nRequire all denied\n";
$ok('baseline fixture is valid', htaccessLint($good) === []);
$bad = [
    'R5 leftover with backtick'     => "Options -Indexes -MultiViews in the vhost instead (docs/UPDATING.md, \"Apache\").`x`",
    'R5 leftover without backtick'  => 'Options -Indexes -MultiViews in the vhost instead (docs/UPDATING.md, "Apache").',
    'Options trailing comment'      => 'Options -Indexes -MultiViews # no listings',
    'Options mixed +/- and plain'   => 'Options Indexes -MultiViews',
    'Require unknown provider'      => 'Require a vhost-level AllowOverride',
    'Require all granteded'         => 'Require all granteded',
    'Allow without from'            => 'Allow the ACME path',
    'Allow from only'               => 'Allow from',
    'Order prose'                   => 'Order the rules carefully',
    'Redirect prose'                => 'Redirect the old paths (see docs)',
    'Header prose'                  => 'Header and redirect rules need FileInfo.',
    'Header always set one arg'     => 'Header always set X-Only-Name',
    'Directory container'           => "<Directory /var/www>\n</Directory>",
    'Location container'            => "<Location /x>\n</Location>",
    'unterminated container tag'    => "<IfModule mod_headers.c\n</IfModule>",
    'php_admin_flag'                => "<IfModule mod_php.c>\nphp_admin_flag engine off\n</IfModule>",
    'unguarded php_flag'            => 'php_flag engine off',
    'RedirectMatch without regex'   => 'RedirectMatch 404',
    'RedirectMatch 3xx no URL'      => 'RedirectMatch 301 ^/x',
    'RedirectMatch unbalanced quote' => 'RedirectMatch 404 "(?i)^/x',
    'RedirectMatch bad regex'       => 'RedirectMatch 404 ^/(x',
    'RewriteRule trailing comment'  => 'RewriteRule ^x$ y [F] # trailing comment',
    'RewriteRule bad flags'         => 'RewriteRule ^(x $1 [Q]',
    'RewriteRule backtick tail'     => 'RewriteRule ^x$ - [F] `oops`',
    'backslash continuation'        => "Options -Indexes -MultiViews \\\n# joined comment",
    'unknown directive'             => 'Frobnicate on',
];
foreach ($bad as $label => $line) { $ok("refused: $label", htaccessLint($line . "\n") !== []); }
// valid variants that must not be refused
$ok('lower-case directive names are valid', htaccessLint("options -Indexes\nrequire all denied\nredirectmatch 404 ^/x\n") === []);
$ok('IfModule-guarded php_flag is valid', htaccessLint("<IfModule mod_php7.c>\n  php_flag engine off\n</IfModule>\n") === []);
$ok('FilesMatch with Require is valid', htaccessLint("<FilesMatch \"\\.(php)\$\">\n  Require all denied\n</FilesMatch>\n") === []);
exit($fails ? 1 : 0);
