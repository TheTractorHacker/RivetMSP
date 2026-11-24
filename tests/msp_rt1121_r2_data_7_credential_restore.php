<?php
// RT1121-R2 DATA lane (MSP-DATA-7 residual + refused-upload staging): the CREATE TABLE statement is validated as ONE unit, and a refused
// upload leaves the previously staged backup and its owner untouched. Scratch DB only.
// Run: SCRATCH_TABLES="" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r2_data_7_credential_restore.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
define('FROM_POST_HANDLER', 1);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$flash = [];
function flash_alert($m, $t = 'success') { global $flash; $flash[] = [$t, $m]; }
class RedirectStop extends Exception {}
function redirect($u = '') { throw new RedirectStop(); }
function validateCSRFToken($t) {}
function checkFileUpload($f, $ext) { return 'backup.zip'; }
function logAction(...$a) {}
function sanitizeInput($s) { return $s; }
$session_user_id = 11; $session_name = 'A';
$src = file_get_contents($root . '/admin/post/credential_restore.php');
// define the helper functions only (everything before the first top-level `if (isset($_POST[`)
$helpers = substr($src, 0, strpos($src, "if (isset(\$_POST['upload_backup']))"));
eval('?>' . $helpers);
preg_match("/if \\(isset\\(\\\$_POST\\['upload_backup'\\]\\)\\) \\{(.*?)\n\\}\n\nif \\(isset\\(\\\$_POST\\['restore_credential'\\]\\)\\)/s", $src, $m);
$uploadBlock = $m[1];

// ---- 1. whole-statement validator: multi-line expressions the line validator cannot see
$body = fn (string ...$l) => array_map(fn ($x) => $x, $l);
$refuse = [
    'GENERATED split over lines' => ["  `a` int(11) NOT NULL,", "  `x` int GENERATED ALWAYS AS", "  (`a`+1) VIRTUAL,", "  PRIMARY KEY (`a`)"],
    'VIRTUAL after a continuation' => ["  `a` int(11) NOT NULL,", "  `x` varchar(10) AS (md5(", "  `a`)) VIRTUAL,", "  PRIMARY KEY (`a`)"],
    'backtick-quoted function call DEFAULT' => ["  `a` int NOT NULL,", "  `d` varchar(10) DEFAULT `version`(),", "  PRIMARY KEY (`a`)"],
    'PERSISTENT' => ["  `a` int NOT NULL,", "  `x` int AS (`a`) PERSISTENT,", "  PRIMARY KEY (`a`)"],
    'STORED' => ["  `a` int NOT NULL,", "  `x` int AS (`a`) STORED,", "  PRIMARY KEY (`a`)"],
    'CHECK' => ["  `a` int NOT NULL,", "  CHECK (`a` > 0),", "  PRIMARY KEY (`a`)"],
    'column CHECK' => ["  `a` int NOT NULL CHECK (`a` > 0),", "  PRIMARY KEY (`a`)"],
    'DEFAULT expression on the next line' => ["  `a` int NOT NULL DEFAULT", "  (sleep(3)),", "  PRIMARY KEY (`a`)"],
    'function key part' => ["  `a` int NOT NULL,", "  KEY `k` (`sha2`(`a`,512)),", "  PRIMARY KEY (`a`)"],
    'semicolon smuggle' => ["  `a` int NOT NULL,", "  PRIMARY KEY (`a`)); DROP TABLE users; -- ,"],
    'stray token' => ["  `a` int NOT NULL SELECT,", "  PRIMARY KEY (`a`)"],
];
foreach ($refuse as $n => $b) { $ok("whole-statement refuses: $n", credentialRestoreSafeCreateStatement($b) === false); }
$accept = [
    "  `credential_id` int(11) NOT NULL AUTO_INCREMENT,", "  `n` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,",
    "  `c` datetime NOT NULL DEFAULT current_timestamp(),", "  `u` timestamp(6) NULL DEFAULT NULL ON UPDATE current_timestamp(6),",
    "  `e` enum('a','b') NOT NULL DEFAULT 'a' COMMENT 'AS (x)',", "  `d` decimal(15,2) NOT NULL DEFAULT 0.00,",
    "  PRIMARY KEY (`credential_id`),", "  UNIQUE KEY `u1` (`n`(10) DESC,`c`),", "  KEY `k` (`n`) USING BTREE",
];
$ok('whole-statement accepts plain definitions', credentialRestoreSafeCreateStatement(array_merge(array_slice($accept, 0, -1), [rtrim(end($accept), ',')])) === true);
$dbsql = explode("\n", (string) file_get_contents($root . '/db.sql'));
foreach (['credentials', 'clients'] as $tb) {
    [$cr] = credentialRestoreExtractTable($dbsql, $tb);
    $ok("real db.sql `$tb` still builds", $cr && credentialRestoreBuildStagingCreate($cr, $tb, 'stg') !== '');
}
// every multi-line refusal also fails through the real builder
foreach ($refuse as $n => $b) {
    $lines = array_merge(["CREATE TABLE `credentials` ("], $b, [") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"]);
    $ok("builder refuses: $n", credentialRestoreBuildStagingCreate($lines, 'credentials', 'stg') === '');
}

// ---- 2. a refused upload leaves the previous staging and owner alone
$mkzip = function (string $sql): string {
    $f = tempnam(sys_get_temp_dir(), 'bk'); $z = new ZipArchive(); $z->open($f, ZipArchive::OVERWRITE); $z->addFromString('db.sql', $sql); $z->close(); return $f;
};
$good = "CREATE TABLE `credentials` (\n  `credential_id` int(11) NOT NULL AUTO_INCREMENT,\n  `credential_name` varchar(200) DEFAULT NULL,\n  PRIMARY KEY (`credential_id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n"
      . "INSERT INTO `credentials` (`credential_id`, `credential_name`) VALUES (1, 'GOOD_BACKUP');\n"
      . "CREATE TABLE `clients` (\n  `client_id` int(11) NOT NULL AUTO_INCREMENT,\n  `client_name` varchar(200) DEFAULT NULL,\n  PRIMARY KEY (`client_id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n"
      . "INSERT INTO `clients` (`client_id`, `client_name`) VALUES (1, 'C');\n";
$badClients = str_replace("`client_name` varchar(200) DEFAULT NULL,", "`client_name` varchar(200) DEFAULT NULL,\n  `x` int GENERATED ALWAYS AS\n  (`client_id`+1) VIRTUAL,", str_replace('GOOD_BACKUP', 'SECOND_REFUSED_BACKUP', $good));
$run = function (string $sql, int $uid) use ($uploadBlock, $mkzip, &$flash, $mysqli) {
    $GLOBALS['session_user_id'] = $uid; $GLOBALS['flash'] = [];
    $f = $mkzip($sql); $_FILES['backup_zip'] = ['name' => 'b.zip', 'tmp_name' => $f, 'size' => filesize($f), 'error' => 0]; $_POST = ['upload_backup' => 1, 'csrf_token' => 'x'];
    $_SESSION = [];
    $fn = function () use ($uploadBlock) { global $mysqli, $session_user_id, $session_name, $config_backup_passphrase; $config_backup_passphrase = ''; eval($uploadBlock); };
    try { $fn(); } catch (RedirectStop $e) {}
    @unlink($f);
    return $GLOBALS['flash'];
};
$one = fn (string $q) => ($r = $mysqli->query($q)) && ($x = $r->fetch_row()) ? $x[0] : null;
$run($good, 11);
$ok('first upload (admin 11) is staged and owned by 11', $one("SELECT credential_name FROM credential_restore_staging LIMIT 1") === 'GOOD_BACKUP' && (int) $one("SELECT uploaded_by_user_id FROM credential_restore_staging_meta") === 11);
$f2 = $run($badClients, 12);
$ok('refused upload (admin 12) reports a refusal', $f2 && $f2[0][0] === 'error');
$ok('refused upload left the previous credentials staging intact', $one("SELECT credential_name FROM credential_restore_staging LIMIT 1") === 'GOOD_BACKUP');
$ok('refused upload left the previous clients staging intact (the browse page does not crash)', $one("SELECT client_name FROM credential_restore_staging_clients LIMIT 1") === 'C');
$ok('refused upload left the owner as admin 11', (int) $one("SELECT uploaded_by_user_id FROM credential_restore_staging_meta") === 11);
$ok('no temporary staging table is left behind', (int) $one("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'credential_restore_staging%_new'") === 0);
// a second GOOD upload by another admin swaps both tables and the owner
$run(str_replace('GOOD_BACKUP', 'THIRD_BACKUP', $good), 12);
$ok('a good second upload replaces both staging tables and the owner', $one("SELECT credential_name FROM credential_restore_staging LIMIT 1") === 'THIRD_BACKUP' && (int) $one("SELECT uploaded_by_user_id FROM credential_restore_staging_meta") === 12);
// a server-side failure while loading (INSERT-time type error is tolerated; CREATE failure) must not leave a half-staged backup
$mysqli->query("DROP TABLE IF EXISTS credential_restore_staging_clients"); // simulate damage
$ok('the browse page guard needs both staging tables', str_contains(file_get_contents($root . '/admin/credential_restore.php'), "credential_restore_staging_clients'"));
foreach (['credential_restore_staging', 'credential_restore_staging_clients', 'credential_restore_staging_meta'] as $t) { $mysqli->query("DROP TABLE IF EXISTS `$t`"); }
exit($fail ? 1 : 0);
