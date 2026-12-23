<?php
// deploy/lib/sql_definer.php: only statement headers are rewritten. No database. Run: php tests/restore_definer_rewrite.php
require __DIR__ . '/../deploy/lib/sql_definer.php';
$fail = 0;
$ok = function (string $name, bool $good) use (&$fail) { echo ($good ? 'ok   ' : 'FAIL ') . $name . "\n"; $fail += $good ? 0 : 1; };
$rewrite = function (string $sql): string {
    $in = tempnam(sys_get_temp_dir(), 'def');
    file_put_contents($in, $sql);
    rivetSqlRewriteDefinerFile($in, "$in.out");
    $out = file_get_contents("$in.out");
    unlink($in);
    unlink("$in.out");

    return $out;
};
$d = 'DEFINER=`old_user`@`localhost`';
$changed = [
    "CREATE ALGORITHM=UNDEFINED $d SQL SECURITY DEFINER VIEW `v` AS select 'x $d' AS `a`;\n",
    "CREATE $d TRIGGER `t` BEFORE INSERT ON `tt` FOR EACH ROW SET NEW.a = 'DEFINER=`y`@`z`';\n",
    "/*!50001 CREATE ALGORITHM=UNDEFINED */\n/*!50013 $d SQL SECURITY DEFINER */\n/*!50001 VIEW `v2` AS select 1 AS `a` */;\n",
    "DELIMITER ;;\n/*!50003 CREATE*/ /*!50020 $d*/ /*!50003 PROCEDURE `p`()\nBEGIN\n  SELECT 'CREATE $d VIEW';\nEND */;;\nDELIMITER ;\n",
    "CREATE DEFINER=`od``d`@`%` VIEW `v3` AS select 1 AS `a`;\n",
];
foreach ($changed as $i => $sql) {
    $want = preg_replace('/DEFINER=`(?:[^`]|``)*`@`[^`]*`/', 'DEFINER=CURRENT_USER', $sql, 1);
    $ok("header " . ($i + 1) . " names the importing account, nothing else changes", $rewrite($sql) === $want);
}
$kept = "CREATE TABLE `tt` (`a` text COMMENT '$d');\n"
    . "INSERT INTO `tt` (`a`) VALUES ('CREATE $d VIEW `q` AS select 1;');\n"
    . "INSERT INTO `tt` (`a`) VALUES ('line one\nCREATE $d TRIGGER x\n`back`ticks` \\' and \\\\');\n"
    . "INSERT INTO `tt` (`a`) VALUES ('$d'),(\"$d\");\n"
    . "-- CREATE $d VIEW in a comment\n/* CREATE $d VIEW */\n";
$ok('data, column comments and comments are untouched', $rewrite($kept) === $kept);
exit($fail);
