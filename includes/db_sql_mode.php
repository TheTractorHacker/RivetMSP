<?php

/*
 * The queries are written for MariaDB's default SQL mode. MySQL also has ONLY_FULL_GROUP_BY on, which rejects grouped list queries
 * (Clients, Assets, Credentials, Network and others stopped with an error), and NO_ZERO_DATE / NO_ZERO_IN_DATE, which MariaDB does not set.
 * Each connection to a MySQL server drops those three for itself; the server's own setting is not changed. MariaDB is left alone.
 */

function dbSqlModeStatement(string $serverInfo): string
{
    if (stripos($serverInfo, 'mariadb') !== false) {
        return '';
    }

    return "SET SESSION sql_mode = TRIM(BOTH ',' FROM REPLACE(REPLACE(REPLACE(CONCAT(',', @@SESSION.sql_mode, ','), "
        . "',ONLY_FULL_GROUP_BY,', ','), ',NO_ZERO_DATE,', ','), ',NO_ZERO_IN_DATE,', ','))";
}

function dbUseAppSqlMode(mysqli $db): void
{
    try {
        $statement = dbSqlModeStatement((string) $db->server_info);
        if ($statement !== '') {
            mysqli_query($db, $statement);
        }
    } catch (Throwable $e) {
        error_log('The SQL mode of the database connection could not be set: ' . $e->getMessage());
    }
}
