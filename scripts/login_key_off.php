<?php
// Turns off "require a login key" for the staff sign-in page, for when the stored key cannot be read (lost key file) or nobody
// has it. The stored key is left as it is. Set a new one under Administration > Security after signing in.
// Run: sudo -u www-data php scripts/login_key_off.php
if (php_sapi_name() !== 'cli') { die("This script can only be run from the command line.\n"); }
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db_sql_mode.php';
dbUseAppSqlMode($mysqli);
require_once __DIR__ . '/../functions.php';

if (!mysqli_query($mysqli, 'UPDATE settings SET config_login_key_required = 0 WHERE company_id = 1')) {
    fwrite(STDERR, "Could not turn the login key off: " . mysqli_error($mysqli) . "\n");
    exit(1);
}
logAction('Settings', 'Edit', 'The required login key was turned off from the command line');
echo "The login key is no longer required. Sign in, then set a new one under Administration > Security.\n";
