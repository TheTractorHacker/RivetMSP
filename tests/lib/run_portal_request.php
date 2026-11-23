<?php
declare(strict_types=1);
// Runs client/post.php in a child process against the SCRATCH database with a chosen method, query string, body and $_SESSION (unlike run_portal_gate.php it does NOT add a CSRF token).
// Input: JSON in $argv[1] {session, get?, post?, method?}. Prints the body, then "::END::<http status>:<alert>:<states left in session>".
if (PHP_SAPI !== 'cli') { exit; }
$in = json_decode((string) ($argv[1] ?? ''), true);
$root = dirname(__DIR__, 2);
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$stub = $root . '/config.php';
$made = !file_exists($stub);
if ($made) {
    file_put_contents($stub, "<?php\n\$config_https_only = false; \$config_base_url = 'localhost'; \$config_enable_setup = 0; \$repo_branch = 'test';\n");
    register_shutdown_function(static function () use ($stub, $made) { if ($made) { @unlink($stub); } });
}
chdir($root . '/client');
$_SERVER['DOCUMENT_ROOT'] = $root; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['SCRIPT_NAME'] = '/client/post.php'; $_SERVER['REQUEST_METHOD'] = $in['method'] ?? 'GET';
$_SERVER['HTTP_USER_AGENT'] = 'test';
$_GET = $in['get'] ?? []; $_POST = $in['post'] ?? [];
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = new mysqli('localhost', (string) getenv('RIVETMSP_TEST_DB_USER'), (string) getenv('RIVETMSP_TEST_DB_PASS'), (string) getenv('RIVETMSP_TEST_DB_NAME'));
$mysqli->query("SET SESSION sql_mode=''");
$GLOBALS['mysqli'] = $mysqli;
$config_app_name = 'Test'; $config_base_url = 'localhost'; $config_timezone = 'UTC'; $config_https_only = false;
require $root . '/functions.php';
$_SESSION = $in['session'] ?? [];
register_shutdown_function(static function () {
    $alert = isset($_SESSION['alert_type']) ? $_SESSION['alert_type'] . ':' . strip_tags((string) ($_SESSION['alert_message'] ?? '')) : 'none';
    echo "\n::END::", http_response_code() ?: 200, ":", $alert, ":", count($_SESSION['stripe_setup_states'] ?? []), "\n";
});
ob_start();
try {
    require $root . '/client/post.php';
} catch (Throwable $e) {
    echo 'EXC:' . $e->getMessage();
}
