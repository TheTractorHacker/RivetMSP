<?php

/*
 * Does this server's PHP satisfy the release about to be installed? Read from the INCOMING composer.json (a fetched git ref), so an
 * update can stop with instructions before any file or the database changes. vendor/ is tracked here: pulling a release that needs a
 * newer PHP than the site runs takes the site down at once (vendor/composer/platform_check.php).
 *
 * Deliberately plain PHP with no dependencies: it has to run on the OLD PHP it is complaining about. Needs release_channel.php.
 */

require_once __DIR__ . '/release_channel.php';

/** The lowest PHP version composer.json's "require.php" allows ("8.5" from ">=8.5"), or null when it says nothing readable. */
function phpRequirementMinimum(string $composerJson): ?string
{
    $data = json_decode($composerJson, true);
    $constraint = is_array($data) ? (string) ($data['require']['php'] ?? '') : '';
    if (!preg_match_all('/(?:>=|\^|~)\s*(\d+\.\d+(?:\.\d+)?)/', $constraint, $m)) {
        return null;
    }
    usort($m[1], 'version_compare');

    return $m[1][0];
}

/** Whether PHP version $have satisfies $minimum, compared only as precisely as $have is known ("8.5" from a socket name). */
function phpRequirementMet(string $have, string $minimum): bool
{
    $parts = min(count(explode('.', $have)), count(explode('.', $minimum)));
    $cut = static fn(string $v): string => implode('.', array_slice(explode('.', $v), 0, $parts));

    return version_compare($cut($have), $cut($minimum), '>=');
}

/**
 * The PHP-FPM version(s) that serve the site in $appDir: from the socket the nginx site with "root $appDir;" passes to, otherwise from
 * the running php*-fpm services. 'certain' is true only for the first.
 *
 * @param list<string>|null $units running php*-fpm unit names (tests); null asks systemctl
 * @return array{versions:list<string>, certain:bool, source:string}
 */
function phpRequirementServingFpm(string $appDir, string $nginxDir = '/etc/nginx', ?array $units = null): array
{
    $roots = array_values(array_unique(array_filter([rtrim($appDir, '/'), rtrim((string) realpath($appDir), '/')])));
    $rootRe = '#^\s*root\s+["\']?(?:' . implode('|', array_map(static fn($r) => preg_quote($r, '#'), $roots)) . ')/?["\']?\s*;#m';
    $read = static fn(string $f): string => (string) preg_replace('/(^|\s)#.*$/m', '$1', (string) @file_get_contents($f));
    $version = static function (string $name): ?string {
        return preg_match('/php(\d+\.\d+(?:\.\d+)?)-fpm/', $name, $m) ? $m[1] : null;
    };

    foreach (array_merge(glob($nginxDir . '/sites-enabled/*') ?: [], glob($nginxDir . '/conf.d/*.conf') ?: []) as $site) {
        $text = $read($site);
        if (!preg_match($rootRe, $text)) {
            continue;
        }
        preg_match_all('/^\s*include\s+([^;]+);/m', $text, $inc);
        foreach ($inc[1] as $pattern) {
            $pattern = trim($pattern, " \t\"'");
            foreach (glob($pattern[0] === '/' ? $pattern : $nginxDir . '/' . $pattern) ?: [] as $file) {
                $text .= "\n" . $read($file);
            }
        }
        preg_match_all('/fastcgi_pass\s+unix:([^;\s]+)\s*;/', $text, $socks);
        $found = [];
        foreach ($socks[1] as $sock) {
            // /run/php/php-fpm.sock is a link to the current default's socket
            $v = $version($sock) ?? $version((string) realpath($sock));
            if ($v !== null) {
                $found[$v] = $v;
            }
        }
        if ($found) {
            return ['versions' => array_values($found), 'certain' => true, 'source' => $site];
        }
    }

    if ($units === null) {
        $units = [];
        if (function_exists('exec')) {
            @exec("systemctl list-units --type=service --state=active --plain --no-legend 'php*-fpm.service' 2>/dev/null", $units);
        }
    }
    $found = [];
    foreach ($units as $unit) {
        $v = $version((string) $unit);
        if ($v !== null) {
            $found[$v] = $v;
        }
    }

    return ['versions' => array_values($found), 'certain' => false, 'source' => 'running PHP-FPM services'];
}

/** What the administrator has to do. $old is the version the site runs now, $min the one the release needs. */
function phpRequirementSteps(string $appDir, string $min, string $old): string
{
    $mm = implode('.', array_slice(explode('.', $min), 0, 2));
    $packages = implode(' ', array_map(static fn($p) => "php$mm-$p", ['fpm', 'cli', 'mysql', 'curl', 'gd', 'mbstring', 'intl', 'xml', 'zip', 'bcmath']));
    $oldmm = implode('.', array_slice(explode('.', $old), 0, 2));

    return "Install PHP $mm first, then run the update again (as root; details in docs/UPDATING.md):\n"
        . "  1. Ubuntu 24.04 only (26.04 ships PHP 8.5 itself): add the https://packages.sury.org/php/ source, or move to it from the frozen\n"
        . "     ppa:ondrej/php (commands: docs/UPDATING.md, \"PHP package source\"); then: apt-get update\n"
        . "  2. apt-get install $packages\n"
        . "  3. cp $appDir/deploy/templates/php-hardening.ini /etc/php/$mm/fpm/conf.d/99-itflow-hardening.ini\n"
        . "  4. systemctl enable --now php$mm-fpm   and   update-alternatives --set php /usr/bin/php$mm\n"
        . "  5. In this site's nginx files (usually /etc/nginx/snippets/itflow-locations.conf) change php$oldmm-fpm.sock to php$mm-fpm.sock,\n"
        . "     then: nginx -t && systemctl reload nginx";
}

/**
 * Check the release at git ref $ref against the command-line PHP and the PHP that serves the site.
 * $opts: 'cli' and 'fpm' override detection (versions), 'nginx' the nginx config folder, 'units' the running unit names.
 *
 * @return array{ok:bool, required:?string, message:string, warning:string}
 */
function phpRequirementCheck(string $appDir, string $ref, array $opts = []): array
{
    $res = ['ok' => true, 'required' => null, 'message' => '', 'warning' => ''];
    [$code, $out] = releaseGit($appDir, ['show', $ref . ':composer.json']);
    $min = $code === 0 ? phpRequirementMinimum(implode("\n", $out)) : null;
    if ($min === null) {
        $res['warning'] = "Could not read the PHP version $ref needs (composer.json); check it against this server yourself before updating.";

        return $res;
    }
    $res['required'] = $min;

    $web = PHP_SAPI !== 'cli';
    $cli = $opts['cli'] ?? null;
    if ($cli === null) {
        $cli = PHP_VERSION;
        if ($web) {   // the cron jobs run /usr/bin/php, not the PHP serving this page
            $o = [];
            $rc = 1;
            @exec('/usr/bin/php -r ' . escapeshellarg('echo PHP_VERSION;') . ' 2>/dev/null', $o, $rc);
            $cli = $rc === 0 && preg_match('/^\d+\.\d+/', (string) ($o[0] ?? '')) ? (string) $o[0] : null;
        }
    }
    if (isset($opts['fpm'])) {
        $fpm = ['versions' => [$opts['fpm']], 'certain' => true, 'source' => 'given'];
    } elseif ($web) {
        $fpm = ['versions' => [PHP_VERSION], 'certain' => true, 'source' => 'this page'];
    } else {
        $fpm = phpRequirementServingFpm($appDir, $opts['nginx'] ?? '/etc/nginx', $opts['units'] ?? null);
    }

    $bad = [];
    if ($cli !== null && !phpRequirementMet($cli, $min)) {
        $bad[] = "command-line PHP is $cli";
    }
    $old = array_values(array_filter($fpm['versions'], static fn($v) => !phpRequirementMet($v, $min)));
    // Only the running services to go by: they block when none of them is new enough.
    if ($old && ($fpm['certain'] || count($old) === count($fpm['versions']))) {
        $bad[] = 'PHP-FPM serving this site is ' . implode(', ', $old) . ' (' . $fpm['source'] . ')';
    } elseif (!$fpm['versions']) {
        $res['warning'] = "Could not tell which PHP-FPM serves this site; make sure it is PHP $min or newer before updating.";
    } elseif ($old) {
        $res['warning'] = 'More than one PHP-FPM is running (' . implode(', ', $fpm['versions']) . "); make sure this site uses PHP $min or newer.";
    }

    if ($bad) {
        $res['ok'] = false;
        $res['message'] = "Update stopped, nothing was changed: the new release needs PHP $min or newer, but " . implode(' and ', $bad) . ".\n"
            . phpRequirementSteps($appDir, $min, $old[0] ?? (string) $cli);
    }

    return $res;
}
