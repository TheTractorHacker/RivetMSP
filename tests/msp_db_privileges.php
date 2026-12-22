<?php
// includes/db_privileges.php and deploy/lib/common.sh db_grants_allow_views(): the view privileges are detected from SHOW GRANTS. No database.
require dirname(__DIR__) . '/includes/db_privileges.php';

$fail = 0;
$ok = static function (string $name, bool $cond) use (&$fail): void { echo ($cond ? 'ok   ' : 'FAIL ') . $name . "\n"; $fail += $cond ? 0 : 1; };

$old = ["GRANT USAGE ON *.* TO `app_db`@`localhost`", "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP ON `app_db`.* TO `app_db`@`localhost`"];
$new = ["GRANT SELECT, CREATE VIEW, SHOW VIEW ON `app\\_db`.* TO `app_db`@`localhost`"];
$all = ["GRANT ALL PRIVILEGES ON *.* TO `root`@`localhost` WITH GRANT OPTION"];
$other = ["GRANT ALL PRIVILEGES ON `elsewhere`.* TO `app_db`@`localhost`"];

$ok('old installer grants: both missing', dbMissingPrivileges($old, 'app_db') === ['CREATE VIEW', 'SHOW VIEW']);
$ok('escaped database name', dbMissingPrivileges($new, 'app_db') === []);
$ok('ALL PRIVILEGES on *.*', dbMissingPrivileges($all, 'app_db') === []);
$ok('a grant on another database does not count', count(dbMissingPrivileges($other, 'app_db')) === 2);

$shell = static function (array $grants): bool {
    $cmd = 'bash -c ' . escapeshellarg('source ' . escapeshellarg(dirname(__DIR__) . '/deploy/lib/common.sh') . '; db_grants_allow_views app_db');
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $io);
    fwrite($io[0], implode("\n", $grants) . "\n");
    fclose($io[0]);
    stream_get_contents($io[1]);
    stream_get_contents($io[2]);

    return proc_close($p) === 0;
};
$ok('shell: old grants refused', !$shell($old));
$ok('shell: new grants accepted', $shell($new));
$ok('shell: root accepted', $shell($all));
$ok('shell: other database refused', !$shell($other));

exit($fail ? 1 : 0);
