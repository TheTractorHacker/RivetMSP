<?php
// MSP-AUTH-14: logout is no longer a state-changing GET without CSRF. The REAL post/logout.php runs in a child process: a bare GET (or a GET with a wrong
// token) shows a confirm page and ends nothing; POST + the session's token, or a server-built GET that carries the token, ends the session.
// Run: SCRATCH_TABLES="users logs user_sessions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_auth_14_logout_csrf.php
$root = dirname(__DIR__);
if (($argv[1] ?? '') === 'child') {
    $in = json_decode($argv[2], true);
    $_SERVER['DOCUMENT_ROOT'] = $root; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['SCRIPT_NAME'] = '/agent/post.php'; $_SERVER['REQUEST_METHOD'] = $in['method'];
    $_GET = $in['get']; $_POST = $in['post'];
    mysqli_report(MYSQLI_REPORT_OFF);
    $mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
    $mysqli->query("SET SESSION sql_mode=''");
    $GLOBALS['mysqli'] = $mysqli;
    $config_app_name = 'Test'; $config_base_url = 'localhost'; $config_timezone = 'UTC'; $config_login_key_required = 0; $config_login_key_secret = '';
    require $root . '/functions.php';
    $session_name = 'Tech'; $session_user_id = 1; $session_ip = '127.0.0.1'; $session_user_agent = 't';
    $_SESSION = ['csrf_token' => 'tok-abc123', 'logged' => true, 'user_id' => 1];
    ob_start();
    register_shutdown_function(function () use ($mysqli) {   // the confirm page and the redirect both exit(): report from the shutdown hook
        $out = ob_get_clean();
        echo json_encode(['out' => $out, 'logged_out' => (int) $mysqli->query("SELECT COUNT(*) FROM logs WHERE log_type = 'Logout'")->fetch_row()[0]]);
    });
    try { require $root . '/post/logout.php'; } catch (Throwable $e) { echo 'EXC:' . $e->getMessage(); }
    exit;
}
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status) VALUES (1, 'Tech', 't@x.test', 'x', 1, 1)");
$run = function (string $method, array $get, array $post) use ($m) {
    $m->query("DELETE FROM logs WHERE log_type = 'Logout'");
    $p = proc_open([PHP_BINARY, __FILE__, 'child', json_encode(['method' => $method, 'get' => $get, 'post' => $post])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $o = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);
    return json_decode($o, true) ?: ['out' => $o, 'logged_out' => -1];
};
$r = $run('GET', ['logout' => ''], []);
$ok('bare GET ?logout (cross-site image/link): the session is NOT ended, a confirm page is shown', $r['logged_out'] === 0 && str_contains($r['out'], 'Sign out?') && str_contains($r['out'], 'name="logout"'));
$ok('the confirm page carries the token for its POST, never in a link', str_contains($r['out'], 'value="tok-abc123"') && !str_contains($r['out'], 'href="/agent/post.php?logout'));
$r = $run('GET', ['logout' => '', 'csrf_token' => 'wrong'], []);
$ok('GET with a WRONG token: still not ended', $r['logged_out'] === 0);
$r = $run('POST', [], ['logout' => '1']);
$ok('POST without a token: not ended', $r['logged_out'] === 0);
$r = $run('POST', [], ['logout' => '1', 'csrf_token' => ['x']]);
$ok('POST with an array token: not ended, no error', $r['logged_out'] === 0 && !str_contains($r['out'], 'EXC'));
$r = $run('POST', [], ['logout' => '1', 'csrf_token' => 'tok-abc123']);
$ok('POST with the session token: signed out', $r['logged_out'] === 1);
$r = $run('GET', ['logout' => '', 'csrf_token' => 'tok-abc123'], []);
$ok('server-built GET carrying the token (forced sign-out redirects): signed out', $r['logged_out'] === 1);

// every logout link/button in the app is converted
$bad = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
    $p = $f->getPathname();
    if (!str_ends_with($p, '.php') || preg_match('#/(vendor|plugins|tests|docs|\.git)/#', $p)) { continue; }
    foreach (file($p) as $i => $line) {
        if (preg_match('#href=["\'][^"\']*\?logout["\']#', $line) || preg_match('#redirect\(["\'](?:/?\w+/)?post\.php\?logout["\']\)#', $line)) { if (!str_contains($line, 'force_logout')) { $bad[] = str_replace($root . '/', '', $p) . ':' . ($i + 1); } }
    }
}
$ok('no <a href="...?logout"> link and no bare redirect to post.php?logout remains (' . implode(', ', $bad) . ')', $bad === []);
$ok('agent and portal menus POST the token', str_contains(file_get_contents($root . '/includes/top_nav.php'), 'name="logout"') && str_contains(file_get_contents($root . '/client/includes/header.php'), 'name="logout"'));
$ok('the portal handler uses the same gate', str_contains(file_get_contents($root . '/client/post.php'), 'secLogoutAuthorized()'));
exit($fail ? 1 : 0);
