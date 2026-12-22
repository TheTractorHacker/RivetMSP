<?php
// The setup wizard's restore of an in-app backup: REAL dump_database_streaming() -> REAL importSqlFile() keeps views and triggers, a dump naming
// another server's account imports, a missing view is reported, and uploads.zip with the app's own guard files validates and keeps them.
// Run: SCRATCH_TABLES="settings" bash tests/lib/with_scratch_db.sh php tests/msp_restore_wizard.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
chdir(__DIR__ . '/../admin');
define('FROM_POST_HANDLER', true);
$_SERVER['DOCUMENT_ROOT'] = sys_get_temp_dir();
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../admin/post/backup.php';
require __DIR__ . '/../setup/setup_functions.php';
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$tmp = sys_get_temp_dir() . '/wiz_' . bin2hex(random_bytes(4)); mkdir($tmp, 0700);
$wipe = function () use ($m) {
    foreach ($m->query('SHOW FULL TABLES')->fetch_all(MYSQLI_NUM) as $r) { $m->query('SET FOREIGN_KEY_CHECKS=0'); $m->query('DROP ' . ($r[1] === 'VIEW' ? 'VIEW' : 'TABLE') . " `$r[0]`"); }
};

$wipe();
$m->query('CREATE TABLE notes (id int primary key, body text)');
$body = "DEFINER=`x`@`y`;\nDELIMITER ;;\nCREATE VIEW v AS select 1;";
$m->query("INSERT INTO notes VALUES (1, '" . $m->real_escape_string($body) . "')");
$m->query('CREATE VIEW v_z AS SELECT id FROM notes');
$m->query('CREATE VIEW v_a AS SELECT id FROM v_z');   // dumped before the view it reads
$trigger = $m->query('CREATE TRIGGER t_bi BEFORE INSERT ON notes FOR EACH ROW BEGIN SET @a = 1; SET @b = 2; END') === true;
dump_database_streaming($m, "$tmp/db.sql");
$sql = file_get_contents("$tmp/db.sql");
$ok('the in-app dump has no account name in a header', !preg_match('/DEFINER=(?!CURRENT_USER)`[^`]*`@`[^`]*` (SQL|TRIGGER)/', $sql));
file_put_contents("$tmp/table-snapshot.json", json_encode(\RivetMSP\Recovery\TableSnapshot::build($m)));
$wipe();
try { $inv = importSqlFile($m, "$tmp/db.sql"); $err = null; } catch (Throwable $e) { $inv = []; $err = $e->getMessage(); }
$ok('the dump imports' . ($err ? ": $err" : ''), $err === null);
$ok('views are back, also one that reads a later view', $m->query('SELECT COUNT(*) FROM v_a') !== false && $m->query('SELECT COUNT(*) FROM v_z') !== false);
$ok('data byte for byte', $m->query('SELECT body FROM notes')->fetch_row()[0] === $body);
$ok('nothing is missing', setupRestoreProblems($m, $inv, "$tmp/table-snapshot.json") === []);
if ($trigger) { $ok('the trigger with two statements is back', $m->query("SHOW TRIGGERS")->num_rows === 1); }
$m->query('DROP VIEW v_a');
$ok('a missing view is reported', setupRestoreProblems($m, $inv, "$tmp/table-snapshot.json") === ['missing view v_a']);

// a backup made by older code, on another server: the definer account does not exist here
$wipe();
file_put_contents("$tmp/old.sql", "CREATE TABLE `n` (`a` int);\nCREATE ALGORITHM=UNDEFINED DEFINER=`gone`@`localhost` SQL SECURITY DEFINER VIEW `vn` AS select `a` from `n`;\n");
try { importSqlFile($m, "$tmp/old.sql"); $err = null; } catch (Throwable $e) { $err = $e->getMessage(); }
$ok('a view dumped under another account imports', $err === null && $m->query('SELECT * FROM vn') !== false);
$wipe();

// uploads.zip as zip_uploads() writes it (guard files included), then manipulated: a changed index.php, a .phtml, a .htaccess in a subfolder
$ok('uploads.htaccess is the repository\'s uploads/.htaccess', file_get_contents(__DIR__ . '/../deploy/lib/uploads.htaccess') === file_get_contents(__DIR__ . '/../uploads/.htaccess'));
$denied = "Require all denied\nOptions -Indexes -ExecCGI\n";
foreach (['src/index.php' => "\n", 'src/.htaccess' => file_get_contents(__DIR__ . '/../uploads/.htaccess'), 'src/clients/index.php' => "<?php system(\$_GET['c']);",
          'src/clients/1/a.txt' => 'hello', 'src/clients/1/code.txt' => '<?xml version="1.0"?>', 'src/clients/1/fix.ps1' => 'Get-Date', 'src/clients/1/x.phtml' => '<?= 1 ?>',
          'src/clients/1/.htaccess' => "AddHandler application/x-httpd-php .txt\n", 'src/clients/1/pic.jpg' => 'GIF89a<?php echo 1;', 'src/clients/2/.htaccess' => $denied,
          'dst/.htaccess' => 'changed', 'dst/clients/index.php' => 'changed', 'dst/tickets/old.txt' => 'old'] as $f => $c) {
    if (!is_dir(dirname("$tmp/$f"))) { mkdir(dirname("$tmp/$f"), 0700, true); }
    file_put_contents("$tmp/$f", $c);
}
zip_uploads("$tmp/src", "$tmp/u.zip");
$z = new ZipArchive(); $z->open("$tmp/u.zip");
$r = extractUploadsZipWithValidationReport($z, "$tmp/staged", ['quarantine' => "$tmp/q0"]); $z->close();
$ok('the archive is accepted', $r['ok']);
$left = array_keys($r['skipped']); sort($left);
$ok('left out and reported: ' . implode(', ', $left), $left === ['clients/1/.htaccess', 'clients/1/x.phtml', 'clients/index.php']);
setupReplaceUploads("$tmp/staged", "$tmp/dst/", $r['guards']);
$ok('documents restored, also XML as text and a .ps1; old files gone', file_get_contents("$tmp/dst/clients/1/code.txt") === '<?xml version="1.0"?>'
    && file_exists("$tmp/dst/clients/1/fix.ps1") && file_get_contents("$tmp/dst/clients/1/a.txt") === 'hello' && !file_exists("$tmp/dst/tickets/old.txt"));
$ok('nothing that runs arrived', !file_exists("$tmp/dst/clients/1/x.phtml") && !file_exists("$tmp/dst/clients/1/.htaccess"));
$ok('guard files are our own', file_get_contents("$tmp/dst/.htaccess") === file_get_contents(__DIR__ . '/../uploads/.htaccess') && file_get_contents("$tmp/dst/index.php") === "\n"
    && file_get_contents("$tmp/dst/clients/index.php") === '' && file_get_contents("$tmp/dst/clients/2/.htaccess") === $denied);
// a new server, uploads/ empty: a guard in every upload folder, also in those the backup had no file for
preg_match('/^UPLOAD_SUBDIRS=\(([^)]*)\)/m', file_get_contents(__DIR__ . '/../deploy/install.sh'), $mm);
$ok('the folder list is install.sh\'s', explode(' ', $mm[1]) === RIVET_UPLOAD_FOLDERS);
mkdir("$tmp/empty/a", 0700, true); mkdir("$tmp/new", 0700); file_put_contents("$tmp/empty/a/f.txt", 'x');
setupReplaceUploads("$tmp/empty", "$tmp/new/", []);
$ok('every upload folder has its guard', array_filter(array_merge(RIVET_UPLOAD_FOLDERS, ['a', '.']), fn($f) => !is_file("$tmp/new/$f/index.php")) === []);
// the backup passphrase opens the encrypted manifest, a wrong or empty one does not
file_put_contents("$tmp/man.json", '{"schema_version":2,"db_name":"d","installation_id":"i","backup_timestamp":"20260101000000","settings_enc_key":"ab"}'); file_put_contents("$tmp/pass", 'correct horse battery staple 1');
exec('openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -in ' . escapeshellarg("$tmp/man.json") . ' -out ' . escapeshellarg("$tmp/man.enc") . ' -pass file:' . escapeshellarg("$tmp/pass"));
$opened = setupDecryptManifest("$tmp/man.enc", 'correct horse battery staple 1');
$ok('manifest opens with the passphrase only', $opened !== null && setupDecryptManifest(__DIR__ . '/fixtures/manifest_wrong_passphrase/manifest.enc', file_get_contents(__DIR__ . '/fixtures/manifest_wrong_passphrase/wrong')) === null && setupDecryptManifest("$tmp/man.enc", '') === null);
$index = file_get_contents(__DIR__ . '/../setup/index.php');
$ok('the wizard checks it before it drops anything', strpos($index, 'setupDecryptManifest($manifestEnc') < strpos($index, '"DROP $kind IF EXISTS'));
$z = new ZipArchive(); $z->open("$tmp/bad.zip", ZipArchive::CREATE); $z->addFromString('ok.txt', 'a'); $z->addFromString('../up.txt', 'a'); $z->close();
$z = new ZipArchive(); $z->open("$tmp/bad.zip"); $r = extractUploadsZipWithValidationReport($z, "$tmp/staged2"); $z->close();
$ok('a path outside uploads fails the whole archive, nothing unpacked', !$r['ok'] && !file_exists("$tmp/staged2/ok.txt"));
// the promise, both ways. Every extension the app itself accepts (read from its own allow-lists) comes back in place, byte for byte, whatever the file holds
$root = dirname(__DIR__);
$sources = [...glob("$root/{functions.php,agent/*.php,agent/post/*.php,agent/user/post/*.php,client/*.php,api/v1/*.php,guest/*.php,admin/post/*.php}", GLOB_BRACE)];
$accepted = [];
foreach ($sources as $source) {
    preg_match_all("/(?:\\\$allowed\\w*\\s*=\\s*|check(?:File|Image)Upload\\([^\\n]*?,\\s*|function ticketAttachmentAllowedExtensions\\(\\): array \\{\\s*return\\s+)(?:array\\(|\\[)((?:\\s*'[a-z0-9]{1,8}'\\s*,?)+)\\s*[\\)\\]]/i", file_get_contents($source), $lists);
    foreach ($lists[1] as $list) {
        if (preg_match("/'(pdf|png|csv|zip|docx|ico)'/", $list)) { preg_match_all("/'([a-z0-9]+)'/i", $list, $x); $accepted += array_fill_keys($x[1], true); }
    }
}
$ok('the app\'s allow-lists were found (' . count($accepted) . ' extensions)', isset($accepted['pdf'], $accepted['ovpn'], $accepted['ps1'], $accepted['xlsm']) && count($accepted) > 30);
mkdir("$tmp/promise/clients/1", 0700, true);
$want = [];
foreach (array_keys($accepted) as $ext) {
    foreach (["r4nd0mName.$ext", 'r4nd0mNam2.' . strtoupper($ext)] as $n) {
        $want["clients/1/$n"] = "#!/bin/sh\n<?php system(1); ?><?= 1 ?>" . random_bytes(2000);
        file_put_contents("$tmp/promise/clients/1/$n", $want["clients/1/$n"]);
    }
}
$r = rivetUploadSanitize("$tmp/promise", "$tmp/q1");
$lost = array_filter(array_keys($want), fn($n) => !is_file("$tmp/promise/$n") || file_get_contents("$tmp/promise/$n") !== $want[$n]);
$ok('every accepted upload stays, byte for byte' . ($lost || $r['skipped'] ? ': lost ' . implode(', ', $lost ?: array_keys($r['skipped'])) : ''), !$lost && !$r['skipped'] && !is_dir("$tmp/q1"));
// runnable names go to quarantine with their path and bytes, never into uploads/
$run = ['a.php', 'x.php.jpg', 'x.PhTmL.png', 'y.php .jpg', 'z.pHp. ', 'b.phar', 'c.cgi.txt', 'd.shtml', '.htaccess', '.user.ini', 'index.php'];
mkdir("$tmp/run/clients/1", 0700, true);
foreach ($run as $n) { file_put_contents("$tmp/run/clients/1/$n", "content of $n"); }
$r = rivetUploadSanitize("$tmp/run", "$tmp/q2");
$left = array_filter($run, fn($n) => is_file("$tmp/run/clients/1/$n") || @file_get_contents("$tmp/q2/clients/1/$n") !== "content of $n");
$ok('runnable names are quarantined, not restored' . ($left ? ': ' . implode(', ', $left) : ''), !$left && count($r['skipped']) === count($run));
$ok('the quarantine is private', (fileperms("$tmp/q2") & 0077) === 0 && (fileperms("$tmp/q2/clients/1/a.php") & 0077) === 0);
deleteDir($tmp);
exit($fail ? 1 : 0);
