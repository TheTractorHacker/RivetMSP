<?php

/*
 * Does the app's database account hold what the schema needs? RivetCore's migration 0047 and db.sql create the rpt_* views, and
 * deploy/backup.sh dumps them. Accounts made by an earlier deploy/install.sh lack CREATE VIEW and SHOW VIEW, so an update would stop
 * halfway through Update Database. Plain PHP with no dependencies (it runs before any app code is loaded). Roles are not followed.
 */

/**
 * The privileges from $needed that the SHOW GRANTS lines do not give on database $database.
 *
 * @param list<string> $grants
 * @param list<string> $needed
 * @return list<string>
 */
function dbMissingPrivileges(array $grants, string $database, array $needed = ['CREATE VIEW', 'SHOW VIEW']): array
{
    $held = [];
    foreach ($grants as $line) {
        if (!preg_match('/^GRANT (.+?) ON (\*\.\*|`((?:[^`]|``)+)`\.\*) TO /', (string) $line, $m)) {
            continue;
        }
        if ($m[2] !== '*.*') {
            // a database-level grant may be a LIKE pattern: \_ and \% are literal, _ and % are wildcards
            $re = '';
            preg_match_all('/\\\\.|./su', str_replace('``', '`', $m[3]), $chars);
            foreach ($chars[0] as $c) {
                $re .= $c === '%' ? '.*' : ($c === '_' ? '.' : preg_quote(strlen($c) > 1 && $c[0] === '\\' ? substr($c, 1) : $c, '/'));
            }
            if (!preg_match('/^' . $re . '$/u', $database)) {
                continue;
            }
        }
        foreach (explode(',', $m[1]) as $priv) {
            $held[strtoupper(trim($priv))] = true;
        }
    }

    return isset($held['ALL PRIVILEGES']) ? [] : array_values(array_filter($needed, static fn($p) => !isset($held[$p])));
}

/** '' when the connected account is good (or cannot be asked), otherwise what is missing and the exact GRANT to run. */
function dbPrivilegeProblem(mysqli $db): string
{
    try {
        $row = mysqli_fetch_row(mysqli_query($db, 'SELECT DATABASE(), CURRENT_USER()'));
        $grants = array_column(mysqli_fetch_all(mysqli_query($db, 'SHOW GRANTS FOR CURRENT_USER()')), 0);
    } catch (\Throwable $e) {
        return '';
    }
    [$database, $account] = $row;
    $missing = dbMissingPrivileges($grants, (string) $database);
    if (!$missing) {
        return '';
    }
    $at = strrpos((string) $account, '@');
    $quote = static fn(string $v): string => "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $v) . "'";
    $who = $quote(substr((string) $account, 0, $at)) . '@' . $quote(substr((string) $account, $at + 1));

    return "Update stopped, nothing was changed: the database account $account lacks " . implode(' and ', $missing) . " on $database.\n"
        . "On the server, run \"sudo mysql\" and enter this, then run the update again:\n"
        . '  GRANT CREATE VIEW, SHOW VIEW ON `' . str_replace('`', '``', (string) $database) . "`.* TO $who;";
}
