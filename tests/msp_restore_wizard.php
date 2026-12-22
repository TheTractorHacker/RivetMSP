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
$r = extractUploadsZipWithValidationReport($z, "$tmp/staged"); $z->close();
$ok('the archive is accepted', $r['ok']);
$left = array_keys($r['skipped']); sort($left);
$ok('left out and reported: ' . implode(', ', $left), $left === ['clients/1/.htaccess', 'clients/1/pic.jpg', 'clients/1/x.phtml', 'clients/index.php']);
setupReplaceUploads("$tmp/staged", "$tmp/dst/", $r['guards']);
$ok('documents restored, also XML as text and a .ps1; old files gone', file_get_contents("$tmp/dst/clients/1/code.txt") === '<?xml version="1.0"?>'
    && file_exists("$tmp/dst/clients/1/fix.ps1") && file_get_contents("$tmp/dst/clients/1/a.txt") === 'hello' && !file_exists("$tmp/dst/tickets/old.txt"));
$ok('nothing that runs arrived', !file_exists("$tmp/dst/clients/1/x.phtml") && !file_exists("$tmp/dst/clients/1/.htaccess") && !file_exists("$tmp/dst/clients/1/pic.jpg"));
$ok('guard files are our own', file_get_contents("$tmp/dst/.htaccess") === file_get_contents(__DIR__ . '/../uploads/.htaccess') && file_get_contents("$tmp/dst/index.php") === "\n"
    && file_get_contents("$tmp/dst/clients/index.php") === '' && file_get_contents("$tmp/dst/clients/2/.htaccess") === $denied);
// a new server, uploads/ empty: a guard in every upload folder, also in those the backup had no file for
preg_match('/^UPLOAD_SUBDIRS=\(([^)]*)\)/m', file_get_contents(__DIR__ . '/../deploy/install.sh'), $mm);
$ok('the folder list is install.sh\'s', explode(' ', $mm[1]) === RIVET_UPLOAD_FOLDERS);
mkdir("$tmp/empty/a", 0700, true); mkdir("$tmp/new", 0700); file_put_contents("$tmp/empty/a/f.txt", 'x');
setupReplaceUploads("$tmp/empty", "$tmp/new/", []);
$ok('every upload folder has its guard', array_filter(array_merge(RIVET_UPLOAD_FOLDERS, ['a', '.']), fn($f) => !is_file("$tmp/new/$f/index.php")) === []);
// the backup passphrase opens the encrypted manifest, a wrong or empty one does not
file_put_contents("$tmp/man.json", '{"settings_enc_key":"ab"}'); file_put_contents("$tmp/pass", 'correct horse battery staple 1');
exec('openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -in ' . escapeshellarg("$tmp/man.json") . ' -out ' . escapeshellarg("$tmp/man.enc") . ' -pass file:' . escapeshellarg("$tmp/pass"));
$opened = setupDecryptManifest("$tmp/man.enc", 'correct horse battery staple 1');
$ok('manifest opens with the passphrase only', $opened !== null && setupDecryptManifest("$tmp/man.enc", 'wrong') === null && setupDecryptManifest("$tmp/man.enc", '') === null);
$index = file_get_contents(__DIR__ . '/../setup/index.php');
$ok('the wizard checks it before it drops anything', strpos($index, 'setupDecryptManifest($manifestEnc') < strpos($index, '"DROP $kind IF EXISTS'));
$z = new ZipArchive(); $z->open("$tmp/bad.zip", ZipArchive::CREATE); $z->addFromString('ok.txt', 'a'); $z->addFromString('../up.txt', 'a'); $z->close();
$z = new ZipArchive(); $z->open("$tmp/bad.zip"); $r = extractUploadsZipWithValidationReport($z, "$tmp/staged2"); $z->close();
$ok('a path outside uploads fails the whole archive, nothing unpacked', !$r['ok'] && !file_exists("$tmp/staged2/ok.txt"));
// names and contents that could run, against ones that only look alike
$cases = ['x.php.jpg' => 'a', 'x.PhTmL.png' => 'a', 'y.php .jpg' => 'a', 'z.pHp. ' => 'a', 'note.txt' => '<?= system($_GET["c"]) ?>', 'short.txt' => "<?\nsystem('id');",
    'photo.jpg' => "\xff\xd8\x00<?php echo 1;"];
$kept = ['data.xml' => '<?xml version="1.0"?><a/>', 'logo.svg' => '<?xml version="1.0"?><?xml-stylesheet href="a.css"?><svg/>',
    'meta.jpg' => "\xff\xd8\x00<?xpacket begin='' id='W5M0'?>", 'www.acme.com.pdf' => '%PDF', 'noise.png' => "\x89PNG\x00<?=\x00\x01<? \x02"];
mkdir("$tmp/names", 0700);
foreach ($cases + $kept as $n => $c) { file_put_contents("$tmp/names/$n", $c); }
$r = rivetUploadSanitize("$tmp/names");
$left = array_keys($r['skipped']); sort($left); $want = array_keys($cases); sort($want);
$ok('left out: ' . implode(', ', $left), $left === $want);
$ok('XML, SVG, metadata and picture bytes are kept', array_filter(array_keys($kept), fn($n) => !is_file("$tmp/names/$n")) === []);
deleteDir($tmp);
exit($fail ? 1 : 0);
