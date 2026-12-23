<?php

/**
 * Adds the columns and indexes a table does not have yet, in one ALTER TABLE. Database steps use this instead of
 * "ADD COLUMN IF NOT EXISTS" / "ADD INDEX IF NOT EXISTS", which only MariaDB has. Names come from the step itself, never from input.
 *
 * @param array<string,string>       $columns column name => definition (may end in AFTER `x`, also one added by the same call)
 * @param array<string,list<string>> $indexes index name => its columns
 */
function dbAddMissing(mysqli $db, string $table, array $columns, array $indexes = []): void
{
    $names = static function (string $view, string $column) use ($db, $table): array {
        $t = mysqli_real_escape_string($db, $table);
        $r = mysqli_query($db, "SELECT $column FROM information_schema.$view WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t'");

        return array_map('strtolower', array_column(mysqli_fetch_all($r), 0));
    };
    $haveColumns = $names('COLUMNS', 'COLUMN_NAME');
    $haveIndexes = $indexes === [] ? [] : $names('STATISTICS', 'INDEX_NAME');

    $changes = [];
    foreach ($columns as $name => $definition) {
        if (!in_array(strtolower($name), $haveColumns, true)) {
            $changes[] = "ADD COLUMN `$name` $definition";
        }
    }
    foreach ($indexes as $name => $on) {
        if (!in_array(strtolower($name), $haveIndexes, true)) {
            $changes[] = "ADD INDEX `$name` (`" . implode('`,`', $on) . '`)';
        }
    }
    if ($changes !== []) {
        mysqli_query($db, "ALTER TABLE `$table` " . implode(', ', $changes));
    }
}
