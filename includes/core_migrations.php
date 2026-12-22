<?php

/**
 * RivetCore migrations waiting to be applied (RivetIT issue #95). The catch-up at the end of admin/database_updates.php applies them on every
 * "Update Database" run; this answers "is anything waiting?" so the Update page can offer the button when the version number has not changed.
 */

if (!function_exists('rivetmspCoreMigrationsPending')) {
    /** @return ?list<string> ids of Core migrations not yet applied; null when Core is not installed or the question cannot be answered */
    function rivetmspCoreMigrationsPending(mysqli $db): ?array
    {
        try {
            if (!class_exists(\RivetCore\Migration\MigrationRunner::class) || !class_exists(\RivetCore\Migration\CoreMigrations::class)) {
                return null;
            }

            return (new \RivetCore\Migration\MigrationRunner(
                new \RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($db),
                \RivetCore\Migration\CoreMigrations::all(),
                new \RivetCore\Support\SystemClock()
            ))->pending();
        } catch (\Throwable $e) {
            error_log('Could not check for pending RivetCore migrations: ' . $e->getMessage());

            return null;
        }
    }
}
