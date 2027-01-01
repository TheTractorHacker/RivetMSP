<?php
// The pre-update PHP check (includes/php_requirement.php): the requirement comes from the incoming ref's composer.json and is compared
// with the command-line PHP and the PHP-FPM serving the site. Uses a throwaway git repository and nginx folder; no database.
require dirname(__DIR__) . '/includes/php_requirement.php';

$fail = 0;
$ok = static function (string $name, bool $cond) use (&$fail): void { echo ($cond ? 'ok   ' : 'FAIL ') . $name . "\n"; $fail += $cond ? 0 : 1; };

$ok('minimum of >=8.5', phpRequirementMinimum('{"require":{"php":">=8.5"}}') === '8.5');
$ok('minimum of alternatives', phpRequirementMinimum('{"require":{"php":"^8.6 || ^8.5"}}') === '8.5');
$ok('no php requirement', phpRequirementMinimum('{"require":{}}') === null);
$ok('8.5 socket meets 8.5.1', phpRequirementMet('8.5', '8.5.1'));
$ok('8.4.20 does not meet 8.5', !phpRequirementMet('8.4.20', '8.5'));

$d = sys_get_temp_dir() . '/phpreq_' . bin2hex(random_bytes(4));
mkdir("$d/app", 0777, true);
mkdir("$d/nginx/sites-enabled", 0777, true);
mkdir("$d/nginx/snippets", 0777, true);
$git = 'git -C ' . escapeshellarg("$d/app") . ' -c user.name=t -c user.email=t@example.com ';
file_put_contents("$d/app/composer.json", '{"require":{"php":">=8.5"}}');
shell_exec("$git init -q 2>&1; $git add composer.json; $git commit -qm x 2>&1; $git branch incoming");
file_put_contents("$d/app/composer.json", '{"require":{"php":">=8.2"}}');   // the running code: must not be what is read

$vhost = static function (string $version) use ($d): void {
    file_put_contents("$d/nginx/sites-enabled/site.conf", "server {\n  root $d/app;\n  include snippets/locations.conf;\n}\n");
    file_put_contents("$d/nginx/snippets/locations.conf", "# fastcgi_pass unix:/run/php/php7.4-fpm.sock;\nlocation ~ \\.php$ { fastcgi_pass unix:/run/php/php$version-fpm.sock; }\n");
};
$check = static fn(array $o = []) => phpRequirementCheck("$d/app", 'incoming', $o + ['cli' => '8.5.1', 'nginx' => "$d/nginx", 'units' => []]);

$vhost('8.4');
$r = $check();
$ok('old FPM for this site stops the update, with steps', !$r['ok'] && $r['required'] === '8.5' && str_contains($r['message'], 'php8.5-fpm') && str_contains($r['message'], 'php8.4-fpm.sock'));
$vhost('8.5');
$ok('new CLI and FPM pass', $check()['ok'] && $check()['warning'] === '');
$r = $check(['cli' => '8.4.3']);
$ok('old CLI stops the update', !$r['ok'] && str_contains($r['message'], 'command-line PHP is 8.4.3'));

unlink("$d/nginx/sites-enabled/site.conf");
$ok('no vhost, only old FPM running: stops', !$check(['units' => ['php8.4-fpm.service loaded active running x']])['ok']);
$r = $check(['units' => ['php8.4-fpm.service', 'php8.5-fpm.service']]);
$ok('no vhost, old and new running: warns', $r['ok'] && $r['warning'] !== '');
$ok('no vhost, nothing running: warns', $check()['warning'] !== '');
$ok('unreadable ref: warns, does not block', phpRequirementCheck("$d/app", 'nope', ['cli' => '8.4.0'])['ok']);

shell_exec('rm -rf ' . escapeshellarg($d));
exit($fail ? 1 : 0);
