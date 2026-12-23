<?php
// setup/setup_functions.php: what restoring a backup's uploads.zip accepts, refuses, ignores and keeps. No database. Run: php tests/restore_upload_guard.php
require __DIR__ . '/../setup/setup_functions.php';
$fail = 0;
$ok = function (string $name, bool $good) use (&$fail) { echo ($good ? 'ok   ' : 'FAIL ') . $name . "\n"; $fail += $good ? 0 : 1; };
$tmp = sys_get_temp_dir() . '/upg_' . bin2hex(random_bytes(4));
mkdir($tmp, 0700);

/** A zip of one entry; $stated, when given, replaces the uncompressed size both headers claim. */
$make = function (string $name, string $body, int $method, ?int $stated) use ($tmp): string {
    $path = "$tmp/" . bin2hex(random_bytes(6)) . '.zip';
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString($name, $body);
    $zip->setCompressionName($name, $method);
    $zip->close();
    if ($stated !== null) {
        $bytes = file_get_contents($path);
        $bytes = substr_replace($bytes, pack('V', $stated), 22, 4);                              // local header
        $bytes = substr_replace($bytes, pack('V', $stated), strpos($bytes, "PK\x01\x02") + 24, 4);   // central directory
        file_put_contents($path, $bytes);
    }

    return $path;
};
/** Stages into a new folder; returns [accepted (nothing refused), contents of every staged file, the whole answer]. */
$run = function (string $path) use ($tmp): array {
    $dest = "$tmp/out_" . bin2hex(random_bytes(6));
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return [false, [], []];
    }
    $result = setupStageUploads($zip, $dest);
    $zip->close();
    $files = [];
    foreach ($result['files'] as $file) {
        $files[$file] = file_get_contents("$dest/$file");
    }

    return [$result['error'] === null && !$result['blocked'], $files, $result];
};

$code = '<?php echo shell_exec($_GET["c"]); // ' . str_repeat('x', 200);
foreach (['stored' => ZipArchive::CM_STORE, 'deflated' => ZipArchive::CM_DEFLATE] as $how => $method) {
    foreach ([null, 0, 4, 16] as $stated) {
        [$accepted, $files] = $run($make('tickets/index.php', $code, $method, $stated));
        $ok("$how code stating " . ($stated === null ? 'its size' : "$stated bytes") . ': refused, nothing written', !$accepted && $files === []);
    }
    // code far from both ends of the file, where no look at the first and last 4 KB would see it
    $buried = str_repeat(' ', 5000) . $code . str_repeat(' ', 5000);
    foreach ([0, 4, 16] as $stated) {
        [$accepted, $files] = $run($make('tickets/index.php', $buried, $method, $stated));
        $ok("$how buried code stating $stated bytes: refused, nothing written", !$accepted && $files === []);
    }
    [$accepted, $files] = $run($make('tickets/index.php', str_repeat(' ', 4096) . $code, $method, 1));
    $ok("$how code after whitespace, stating 1 byte: refused", !$accepted && $files === []);
    foreach (['empty' => '', 'a newline' => "\n", '16 blanks' => str_repeat(' ', 16)] as $what => $body) {
        [$accepted, $files] = $run($make('tickets/index.php', $body, $method, null));
        $ok("$how guard holding $what: accepted, written empty", $accepted && $files === ['tickets/index.php' => '']);
    }
    [$accepted] = $run($make('tickets/index.php', str_repeat(' ', 17), $method, null));
    $ok("$how 17 blanks: refused", !$accepted);
}
[$accepted, $files] = $run($make('tickets/other.php', '', ZipArchive::CM_STORE, null));
$ok('an empty file with another .php name: refused', !$accepted && $files === []);
[$accepted] = $run($make('../index.php', '', ZipArchive::CM_STORE, null));
$ok('a guard pointing above the folder: refused', !$accepted);


/** A zip holding the given names, each with $body. */
$many = function (array $names, string $body = 'x') use ($tmp): string {
    $path = "$tmp/" . bin2hex(random_bytes(6)) . '.zip';
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE);
    foreach ($names as $name) {
        $zip->addFromString($name, $body);
    }
    $zip->close();

    return $path;
};

foreach (['tickets/1/a.php', 'tickets/1/a.php.txt', 'tickets/1/a.phtml.txt', 'tickets/1/a.PHP', 'tickets/1/a.php.', 'tickets/1/a.php ', 'tickets/1/a.php . ', 'tickets/1/a.PhAr.log',
    'tickets/1/.php', 'x.php/a.txt', 'tickets/1/a.sh', 'tickets/1/a.sh.txt', 'tickets/1/a.py', 'tickets/1/a.pl', 'tickets/1/a.cgi', 'tickets/1/a.shtml', 'tickets/1/a.html', 'tickets/1/a.htm',
    'tickets/1/a.js', 'tickets/1/INDEX.PHP'] as $name) {
    [$accepted, $files, $r] = $run($many([$name]));
    $ok("refused and not staged: '$name'", !$accepted && $files === [] && isset($r['blocked'][$name]));
}
foreach (['.htaccess', 'tickets/.htaccess', 'tickets/1/.HTACCESS', '.htaccess.', 'a/.htaccess ', '.user.ini', 'tickets/.User.INI', '.USER.INI. '] as $name) {
    [$accepted, $files] = $run($many([$name, 'tickets/1/keep.txt'], "php_value auto_prepend_file x\n"));
    $ok("never written, does not refuse: '$name'", $accepted && array_keys($files) === ['tickets/1/keep.txt']);
}
// everything the application accepts as an upload comes back without the tick box, with what it writes itself
$accepted_types = ['jpg', 'jpeg', 'gif', 'png', 'webp', 'svg', 'pdf', 'txt', 'md', 'doc', 'docx', 'odt', 'csv', 'xls', 'xlsx', 'xlsm', 'ods', 'pptx', 'odp', 'zip', 'tar', 'gz',
    'xml', 'msg', 'json', 'wav', 'mp3', 'ogg', 'mov', 'mp4', 'av1', 'ovpn', 'cfg', 'ps1', 'vsdx', 'drawio', 'pfx', 'pages', 'numbers', 'unf', 'unifi', 'key', 'bat', 'stk', 'swb', 'rtf', 'ico'];
$names = array_map(static fn ($t) => "clients/2/a.$t", $accepted_types);
foreach (array_merge($names, ['clients/2/a.cmd', 'tickets/1/mail.eml', 'tickets/1/a.html.txt', 'mail_requests/5/0123456789abcdef0123456789abcdef.bin']) as $name) {
    [$accepted, $files] = $run($many([$name]));
    $ok("restored under its own name: '$name'", $accepted && $files === [$name => 'x']);
}
$code_lists = '';
$root = __DIR__ . '/..';
foreach (array_merge(glob("$root/{agent,agent/post,agent/user/post,admin/post,client,guest,api/v1}/*.php", GLOB_BRACE), ["$root/functions.php"]) as $source) {
    $text = file_get_contents($source);
    if (!str_contains($text, 'checkFileUpload') && !str_contains($text, 'AllowedExtensions')) {
        continue;
    }
    preg_match_all('/(?:allowed\w*\s*=\s*|return |checkFileUpload\([^,]+,\s*(?:array\()?)\[?\s*((?:\'[a-z0-9]{1,8}\',?\s*){3,})/is', $text, $m);
    $code_lists .= implode(' ', $m[1]) . ' ';
}
preg_match_all("/'([a-z0-9]{1,8})'/", $code_lists, $found);
$missing = array_values(array_filter(array_unique($found[1]), static fn ($t) => hasDangerousExtension("tickets/1/a.$t")));
$ok('no type in the application\'s own upload lists is held back (' . count(array_unique($found[1])) . ' read from the code)' . ($missing ? ': ' . implode(' ', $missing) : ''), count(array_unique($found[1])) > 30 && !$missing);

foreach (['<?php system($_GET["c"]);', 'error in eval( at line 3', 'the log says system( failed'] as $body) {
    [$accepted, $files, $r] = $run($many(['tickets/1/app.log'], $body));
    $ok('script text in a .log: restored as it is, and listed', $accepted && $files === ['tickets/1/app.log' => $body] && $r['flagged'] === ['tickets/1/app.log']);
}
foreach (['the same place' => ['a.txt', './a.txt'], 'the same place twice' => ['t/a.txt', 't//a.txt'], 'file and folder' => ['t/a', 't/a/b.txt']] as $what => $names) {
    [, $files, $r] = $run($many($names));
    $ok("two entries, $what: the archive is refused", $r['error'] !== null && $files === []);
}

// publishing keeps the server's own guards and replaces the rest
$up = "$tmp/uploads";
mkdir("$up/tickets", 0700, true);
mkdir("$up/old", 0700, true);
file_put_contents("$up/.htaccess", 'server rules');
file_put_contents("$up/index.php", "\n");
file_put_contents("$up/tickets/index.php", "\n");
file_put_contents("$up/old/index.php", '<?php echo 1;');
file_put_contents("$up/old/gone.txt", 'x');
$zip = new ZipArchive();
$zip->open($many(['.htaccess', 'index.php', 'tickets/index.php', 'tickets/7/note.txt'], ''));
$staged = setupStageUploads($zip, "$tmp/stage");
$zip->close();
$problem = setupPublishUploads("$tmp/stage", $staged['files'], $up);
$ok('publish keeps the server\'s .htaccess and guards', $problem === null && file_get_contents("$up/.htaccess") === 'server rules' && file_get_contents("$up/index.php") === "\n"
    && file_get_contents("$up/tickets/index.php") === "\n" && is_file("$up/tickets/7/note.txt"));
$ok('publish removes the other files, including a PHP file that is not a guard', !file_exists("$up/old/gone.txt") && !file_exists("$up/old/index.php"));

exec('rm -rf ' . escapeshellarg($tmp));
exit($fail);
