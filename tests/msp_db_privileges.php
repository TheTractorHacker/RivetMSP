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

$d = sys_get_temp_dir() . '/pre_' . bin2hex(random_bytes(4));
mkdir("$d/.git/logs", 0777, true);
file_put_contents("$d/composer.json", '{"require":{"php":">=8.5"}}');
file_put_contents("$d/composer.lock", '{"packages":[{"require":{"php":"^7.4 || ^8.0"}}]}');
$ok('old PHP is named with the packages to install', str_contains(updatePhpProblem($d, '8.4.2'), 'php8.5-fpm'));
$ok('new enough PHP passes', updatePhpProblem($d, '8.5.0') === '');
$ok('no recorded previous version: no go-back text', updateGoBack($d, false) === '');
$line = static fn(string $from, string $to): string => str_repeat($from, 40) . ' ' . str_repeat($to, 40) . " A <a@example.test> 1 +0000\tx\n";
file_put_contents("$d/.git/logs/HEAD", $line('0', 'a') . $line('a', 'b') . $line('b', 'b'));
$ok('go back names the previous commit', str_contains(updateGoBack($d, false), 'reset --keep ' . str_repeat('a', 40)) && !str_contains(updateGoBack($d, false), 'composer install'));
shell_exec('rm -rf ' . escapeshellarg($d));

$ok('missing privilege is never "Up to date"', updateDatabaseHeadline([], 'x')[0] === 'crit');
$ok('unanswerable migration question is not "Up to date"', updateDatabaseHeadline(null, '')[1] === 'Could not check for pending migrations');
$ok('waiting migration is not "Up to date"', updateDatabaseHeadline(['0047'], '')[1] === 'Database update needed');
$ok('clean database leaves the headline to the page', updateDatabaseHeadline([], '') === null);
$page = (string) file_get_contents(dirname(__DIR__) . '/admin/update.php');
$ok('the Update page asks before it says "Up to date"', ($a = strpos($page, "updateDatabaseHeadline(\$core_check, ''")) !== false && $a < strpos($page, "'ok', 'Up to date'"));

exit($fail ? 1 : 0);
