<?php
// The setup wizard's restore accepts every guard file the release ships under uploads/ and the one the app writes, and no other PHP file.
// Run: php tests/msp_restore_release_guards.php
$root = dirname(__DIR__);
require $root . '/setup/setup_functions.php';

$fail = 0;
$ok = static function (string $what, bool $pass) use (&$fail): void { echo ($pass ? 'ok   ' : 'FAIL ') . "$what\n"; if (!$pass) $fail = 1; };
$tmp = sys_get_temp_dir() . '/guards_' . bin2hex(random_bytes(6));
mkdir($tmp, 0700);

exec('git -C ' . escapeshellarg($root) . ' ls-files uploads', $tracked, $rc);
$ok('the tracked files under uploads/ can be listed', $rc === 0 && count($tracked) > 1);

// 1. the list is the release's: every tracked index.php, byte for byte, and nothing else
$release = [];
$other = [];
foreach ($tracked as $file) {
    $path = substr($file, strlen('uploads/'));
    if (basename($path) === 'index.php') $release[$path] = (string) file_get_contents("$root/$file");
    elseif ($path !== '.htaccess') $other[] = $path;
}
$known = uploadReleaseGuards();
ksort($release);
ksort($known);
$ok('uploadReleaseGuards() matches the tracked index.php files under uploads/ by path and content', $known === $release);
$ok('nothing else but .htaccess is tracked under uploads/ (a new kind of guard needs the restore to know it)', $other === []);

// 2. a zip of the tracked files as a clean clone has them: nothing is refused
$stage = static function (array $entries) use ($tmp): array {
    $name = "$tmp/" . bin2hex(random_bytes(4));
    $zip = new ZipArchive();
    $zip->open("$name.zip", ZipArchive::CREATE);
    foreach ($entries as $path => $content) $zip->addFromString($path, $content);
    $zip->close();
    $zip->open("$name.zip");
    $result = setupStageUploads($zip, "$name.stage");
    $zip->close();

    return $result + ['dir' => "$name.stage"];
};
$entries = [];
foreach ($tracked as $file) $entries[substr($file, strlen('uploads/'))] = (string) file_get_contents("$root/$file");
$result = $stage($entries);
$ok('a zip of the release\'s uploads/ is restored with nothing refused', $result['error'] === null && $result['blocked'] === []);
$same = true;
foreach ($release as $path => $content) $same = $same && is_file("{$result['dir']}/$path") && file_get_contents("{$result['dir']}/$path") === $content;
$ok('each guard is staged with the release\'s content', $same);

// 3. the stub the running app writes: taken from the real mkdirMissing(), in folders made the way the app makes them
preg_match('/^function mkdirMissing\(.*?^}/ms', (string) file_get_contents("$root/functions.php"), $m);
eval($m[0] ?? 'function mkdirMissing($dir) {}');
$guard = $release['mail_requests/index.php'] ?? '';
$folders = ['clients/7', 'contracts/3', 'kb', 'kb/12', 'mail_requests/4', 'tickets', 'tickets/41', 'tmp', 'users/1'];
$written = [];
foreach ($folders as $folder) {
    foreach (explode('/', $folder) as $i => $part) {
        $dir = "$tmp/app/" . implode('/', array_slice(explode('/', $folder), 0, $i + 1));
        if (!is_dir(dirname($dir))) mkdir(dirname($dir), 0700, true);
        mkdirMissing($dir);
    }
    $written["$folder/index.php"] = (string) file_get_contents("$tmp/app/$folder/index.php");
}
$written['index.php'] = $guard;
$result = $stage($written);
$ok('the app\'s own folder stubs are restored with nothing refused', $guard !== '' && $result['blocked'] === [] && count($result['files']) === count($written));

// every other place the app writes an index.php uses nothing, or that same stub
$sources = [];
$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    static fn ($f) => !in_array($f->getFilename(), ['vendor', 'plugins', 'tests', 'libs', '.git', 'uploads'], true)));
foreach ($files as $f) {
    if ($f->getExtension() === 'php') $sources[] = (string) file_get_contents($f->getPathname());
}
preg_match_all('/file_put_contents\([^;]*index\.php[\'"]\s*,\s*("(?:[^"\\\\]|\\\\.)*"|\'[^\']*\')/', implode("\n", $sources), $writes);
$contents = array_unique(array_map(static fn ($l) => stripcslashes(substr($l, 1, -1)), $writes[1]));
$ok('the app writes no other index.php content', $contents !== [] && array_diff($contents, ['', $guard]) === []);
preg_match_all('/(?:_dir\s*=|_folder\s*=|mkdirMissing\()[^;\n]*uploads\/([a-z_]+)/', implode("\n", $sources), $used);
$unknown = array_filter(array_unique($used[1]), static fn ($folder) => uploadFolderStub("$folder/index.php") === null);
$ok('every upload folder the code makes is one the restore knows' . ($unknown ? ': ' . implode(', ', $unknown) : ''), $used[1] !== [] && $unknown === []);

// 4. only that exact content, and only where the app puts it
$refused = [
    'clients/7/docs/index.php' => $guard,
    'clients/abc/index.php'    => $guard,
    'other/index.php'          => $guard,
    'clients/7/INDEX.php'      => $guard,
    'clients/7/x.php'          => $guard,
    'documents/1/index.php'    => "<?php echo 1;\n",
];
foreach ($refused as $path => $content) {
    $result = $stage([$path => $content]);
    $ok("refused: $path", isset($result['blocked'][$path]) && !is_file("{$result['dir']}/$path"));
}
foreach (['more after it' => $guard . 'phpinfo();', 'a changed statement' => "<?php\nhttp_response_code(200);\n", 'no final newline' => rtrim($guard)] as $what => $content) {
    $result = $stage(['tickets/5/index.php' => $content]);
    $ok("refused in an upload folder: $what", isset($result['blocked']['tickets/5/index.php']));
}
$result = $stage(['clients/9/index.php' => '']);
$ok('an empty index.php is still restored at any path', $result['blocked'] === [] && $result['files'] === ['clients/9/index.php']);

// 5. the server's own guard survives publishing a backup that does not carry it
mkdir("$tmp/target/mail_requests", 0700, true);
mkdir("$tmp/target/other", 0700, true);
file_put_contents("$tmp/target/mail_requests/index.php", $guard);
$ok('the stub counts as the server\'s own', setupUploadGuard("$tmp/target/mail_requests/index.php", "$tmp/target"));
file_put_contents("$tmp/target/other/index.php", $guard);
$ok('the same text elsewhere does not', !setupUploadGuard("$tmp/target/other/index.php", "$tmp/target"));

exec('rm -rf ' . escapeshellarg($tmp));
exit($fail);
