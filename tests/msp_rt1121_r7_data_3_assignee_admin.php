<?php
// RT1121-R7 data lane: an Administrator role with client-access rows is offered by the assignee picker and accepted by the MCP assignment rule, like staffMayWorkClient().
// Run: SCRATCH_TABLES="users user_roles user_client_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r7_data_3_assignee_admin.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (3, 'Administrator', 1), (2, 'Technician', 0)");
foreach ([[10, 'admin', 3], [11, 'techfree', 2], [12, 'techrestricted', 2]] as [$id, $n, $role]) { $m->query("INSERT INTO users SET user_id=$id, user_name='$n', user_email='$n@x.test', user_type=1, user_role_id=$role, user_status=1"); }
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES (10, 2), (12, 2)");
require_once $root . '/functions.php';
$r = $m->query("SELECT user_id FROM users WHERE user_type = 1 " . assigneePickerClientSql(1)); $ids = []; while ($r && ($x = $r->fetch_row())) { $ids[] = (int) $x[0]; }
$ok('picker for client 1 lists the admin (rows for client 2) and the unrestricted tech', in_array(10, $ids, true) && in_array(11, $ids, true));
$ok('...and still hides the restricted technician', !in_array(12, $ids, true));
require_once $root . '/vendor/autoload.php';
$rf = new ReflectionMethod(\RivetMSP\Mcp\McpWriteActions::class, 'agentMayWorkClient');
$rf->setAccessible(true);
$ok('MCP agentMayWorkClient: the admin may work client 1', (function () use ($rf, $m) { try { return $rf->invoke(null, $m, 10, 1) === true; } catch (\Throwable $e) { echo "  ($e)\n"; return false; } })());
$ok('MCP agentMayWorkClient: the restricted technician may not', $rf->invoke(null, $m, 12, 1) === false);
$ok('MCP agentMayWorkClient: the unrestricted technician may', $rf->invoke(null, $m, 11, 1) === true);
exit($fail ? 1 : 0);
