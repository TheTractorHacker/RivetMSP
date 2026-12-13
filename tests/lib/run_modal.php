<?php
declare(strict_types=1);
// Runs ONE agent/modals/<folder>/<file>.php pop-up in a child process as a given user against the SCRATCH database named in the environment.
// Input: JSON in $argv[1] {modal: "invoice/invoice_add.php", get: {...}, user_id: N}. Prints the pop-up's raw response (JSON or the 403 JSON).
// includes/check_login.php (session + auth) is replaced by a stub in a throwaway document root; everything else (functions.php, modal_header.php, the pop-up) is the real file.
if (PHP_SAPI !== 'cli') { exit; }
$in = json_decode((string) ($argv[1] ?? ''), true);
$root = dirname(__DIR__, 2);
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$doc = sys_get_temp_dir() . '/rt_modal_' . bin2hex(random_bytes(4));
mkdir("$doc/includes", 0777, true);
file_put_contents("$doc/config.php", "<?php\n\$config_base_url = 'localhost'; \$config_enable_setup = 0; \$repo_branch = 'test'; \$config_https_only = false;\n");
symlink("$root/functions.php", "$doc/functions.php");
file_put_contents("$doc/includes/check_login.php", <<<'PHP'
<?php
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = new mysqli('localhost', (string) getenv('RIVETMSP_TEST_DB_USER'), (string) getenv('RIVETMSP_TEST_DB_PASS'), (string) getenv('RIVETMSP_TEST_DB_NAME'));
$GLOBALS['mysqli'] = $mysqli;
$config_app_name = 'Test'; $config_timezone = 'UTC';
$uid = (int) $GLOBALS['rt_user_id'];
$u = $mysqli->query("SELECT u.user_name, u.user_role_id, r.role_is_admin FROM users u JOIN user_roles r ON r.role_id = u.user_role_id WHERE u.user_id = $uid")->fetch_assoc();
$session_user_id = $uid; $session_name = $u['user_name']; $session_user_role = (int) $u['user_role_id']; $session_is_admin = (int) $u['role_is_admin'] === 1;
$session_user_type = 1; $session_ip = '127.0.0.1'; $session_user_agent = 'test'; $session_email = 'x@x.test'; $session_company_name = 'T';
$_SESSION = ['csrf_token' => 'tok', 'logged' => true, 'user_id' => $uid];
$client_access_array = [];
$r = $mysqli->query("SELECT client_id FROM user_client_permissions WHERE user_id = $uid"); while ($r && ($x = $r->fetch_row())) { $client_access_array[] = $x[0]; }
$client_access_string = implode(',', $client_access_array);
$access_permission_query = ($client_access_string && !$session_is_admin) ? "AND clients.client_id IN ($client_access_string)" : '';
PHP);
$GLOBALS['rt_user_id'] = (int) $in['user_id'];
register_shutdown_function(static function () use ($doc) { @unlink("$doc/config.php"); @unlink("$doc/functions.php"); @unlink("$doc/includes/check_login.php"); @rmdir("$doc/includes"); @rmdir($doc); });
[$folder, $file] = explode('/', (string) $in['modal'], 2);
$path = "$root/agent/modals/$folder/$file";
chdir(dirname($path));
$_SERVER['DOCUMENT_ROOT'] = $doc; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['SCRIPT_NAME'] = "/agent/modals/$folder/$file"; $_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = $in['get'] ?? [];
try { require $path; } catch (Throwable $e) { echo 'EXC:' . $e->getMessage(); }
