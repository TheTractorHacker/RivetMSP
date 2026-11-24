<?php
// MSP-DATA-7 (red team 2026-11-21): the Credential Restore CREATE TABLE line validator must not accept expressions after DEFAULT / AS.
// Run: php tests/msp_rt1121_data_7_credential_restore_grammar.php   (no database)
define('FROM_POST_HANDLER', 1);
require __DIR__ . '/../admin/post/credential_restore.php';
$fail = 0;
function t($n, $c) { global $fail; echo ($c ? 'ok' : 'FAIL') . " - $n\n"; if (!$c) $fail = 1; }
$refuse = [
    "  `x` int(11) NOT NULL DEFAULT (sleep(30)),",
    "  `x` int(11) NOT NULL DEFAULT(sleep(30)),",
    "  `x` int(11) NOT NULL default   (sleep(30)),",
    "  `x` int(11) GENERATED ALWAYS AS (benchmark(100000000,md5('a'))) VIRTUAL,",
    "  `x` int(11) AS(benchmark(100000000,md5('a'))) PERSISTENT,",
    "  `x` varchar(10) DEFAULT (load_file('/etc/passwd')),",
    "  `x` int DEFAULT (SELECT 1),",
    "  `x` int NOT NULL DEFAULT 0 CHECK (sleep(5)),",
    "  `x` int DEFAULT 1, KEY `k` (`x`) USING HASH WITH (sleep(1)),",
    "  `x` int(11) NOT NULL DEFAULT\t(sleep(30)),",
];
foreach ($refuse as $l) { t('refused: ' . trim($l), credentialRestoreSafeCreateLine($l, false) === false); }
$accept = [
    "  `credential_id` int(11) NOT NULL AUTO_INCREMENT,",
    "  `credential_name` varchar(200) NOT NULL DEFAULT '',",
    "  `a` varchar(10) DEFAULT 'sleep(30)',",
    "  `a` varchar(10) DEFAULT 'x' COMMENT 'AS (y)',",
    "  `created` datetime NOT NULL DEFAULT current_timestamp(),",
    "  `upd` datetime DEFAULT NULL ON UPDATE current_timestamp(),",
    "  `price` decimal(15,2) NOT NULL DEFAULT 0.00,",
    "  `e` enum('a','b') NOT NULL DEFAULT 'a',",
    "  `t` tinyint(1) NOT NULL DEFAULT 0,",
    "  PRIMARY KEY (`credential_id`),",
    "  UNIQUE KEY `uniq` (`credential_name`),",
    "  KEY `k` (`credential_name`(10)),",
    "  FULLTEXT KEY `ft` (`credential_name`),",
    "  `s` varchar(10) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,",
];
foreach ($accept as $l) { t('accepted: ' . trim($l), credentialRestoreSafeCreateLine($l, false) === true); }
// every table of the real schema still passes line by line (the validator is only applied to credentials/clients, but a regression there
// would surface as "unexpected SQL" for any dump)
$dbsql = explode("\n", (string) file_get_contents(__DIR__ . '/../db.sql'));
$bad = [];
foreach (['credentials', 'clients'] as $tb) {
    [$cr] = credentialRestoreExtractTable($dbsql, $tb);
    t("real db.sql `$tb` definition still accepted", $cr && credentialRestoreBuildStagingCreate($cr, $tb, 'stg') !== '');
}
// a hostile definition is refused as a whole by the real builder
$evil = ["CREATE TABLE `credentials` (", "  `credential_id` int(11) NOT NULL AUTO_INCREMENT,", "  `x` int NOT NULL DEFAULT (sleep(30)),", "  PRIMARY KEY (`credential_id`)", ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"];
t('builder refuses a table whose column default is an expression', credentialRestoreBuildStagingCreate($evil, 'credentials', 'stg') === '');
// an exception from the server must not escape the handler (HTTP 500) nor reflect server text
$src = file_get_contents(__DIR__ . '/../admin/post/credential_restore.php');
t('staging load is wrapped in try/catch Throwable (RT1121-R2: loaded under temporary names, swapped in together)', (bool) preg_match('/try \\{\\s*foreach \\(\\$prepared as .*?\\} catch \\(\\\\Throwable \\$e\\)/s', $src));
t('the failure message does not echo mysqli_error()', !str_contains($src, 'mysqli_error($mysqli)'));
exit($fail);
