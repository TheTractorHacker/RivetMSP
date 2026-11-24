<?php
// End-to-end harness for the sign-in tests: a hard-linked copy of this worktree in its own temp docroot, a scratch config.php that points at the
// throwaway schema-only database made by tests/lib/with_scratch_db.sh, its own Redis on a random high port, and php -S on a random high port.
// It never reads the real config.php. Usage in a test: $app = scratchAppStart(); ...; scratchAppStop($app);
function scratchFreePort(): int
{
    // RT1121-R3: other agents/lanes share this machine; SCRATCH_PORT_MIN / SCRATCH_PORT_MAX pick a range of your own
    // RT1121-R6: the default windows (1000 ports each) all lie BELOW the kernel's ephemeral range (32768+), where outgoing connections and docker take
    // ports; the window comes from the checkout path AND the process id, so lanes in one checkout and parallel tests spread over 12 windows.
    // With only SCRATCH_PORT_MIN set, the range is MIN..MIN+999 (never a swapped or lane-spanning range).
    $win = ((crc32((string) (realpath(dirname(__DIR__, 2)) ?: dirname(__DIR__, 2))) + getmypid()) % 12) * 1000;
    $lo = (int) (getenv('SCRATCH_PORT_MIN') ?: 20000 + $win);
    $hi = (int) (getenv('SCRATCH_PORT_MAX') ?: $lo + 999);
    if ($hi < $lo) { [$lo, $hi] = [$hi, $lo]; }
    for ($i = 0; $i < 80; $i++) {
        $p = random_int($lo, $hi);
        $s = @stream_socket_server("tcp://127.0.0.1:$p", $en, $es);
        if ($s) { fclose($s); return $p; }
    }
    throw new RuntimeException('no free port');
}

// RT1121-R4: the suite exports RIVETMSP_REDIS_HOST/PORT/ENV_FILE pointing at a closed port so no test reaches the host Redis.
// RT1121-R5: the php -S child gets an EXPLICIT environment instead of having the overrides unset (unset = the settings row falls back to the host's
// 127.0.0.1:6380 default and /etc/rivetmsp/redis.env is read): its own Redis port when it has one, port 1 (closed) when it has none.
function scratchAppStart(bool $withRedis = true): array
{
    $root = getenv('SCRATCH_APP_SRC') ?: dirname(__DIR__, 2);   // SCRATCH_APP_SRC = a git-archive of another commit, to prove a test fails on the old code
    $dir = dirname($root) . '/.scratch_app_' . bin2hex(random_bytes(4));
    exec('cp -al ' . escapeshellarg($root) . ' ' . escapeshellarg($dir) . ' 2>&1 && rm -rf ' . escapeshellarg($dir . '/.git') . ' ' . escapeshellarg($dir . '/config.php'));
    $app = ['dir' => $dir, 'port' => 0, 'redis_port' => 0, 'pids' => [], 'jar' => []];
    $db = getenv('RIVETMSP_TEST_DB_NAME'); $u = getenv('RIVETMSP_TEST_DB_USER'); $pw = getenv('RIVETMSP_TEST_DB_PASS');
    $encKey = bin2hex(random_bytes(16));
    $writeConfig = function (int $port) use ($dir, $u, $pw, $db, $encKey): void {
        file_put_contents($dir . '/config.php', "<?php\n\$dbhost='localhost';\n\$dbusername='$u';\n\$dbpassword='$pw';\n\$database='$db';\n"
            . "\$mysqli = mysqli_connect('localhost','$u','$pw','$db') or die('Database Connection Failed');\n\$config_app_name='RivetMSP';\n"
            . "\$config_base_url='127.0.0.1:$port';\n\$config_https_only=FALSE;\n\$repo_branch='master';\n\$installation_id='scratchinstallation000000000000001';\n"
            . "\$config_settings_enc_key='$encKey';\n\$config_enable_setup=1;\n");   // RT1121-R6: the key ring is the throwaway RIVETMSP_KEYFILE of with_scratch_db.sh (inherited by this php -S child), never the host key ring
    };
    if ($withRedis) {
        $app['redis_port'] = scratchFreePort();
        $app['pids'][] = (int) shell_exec('redis-server --port ' . $app['redis_port'] . ' --bind 127.0.0.1 --save "" --appendonly no --daemonize no >/dev/null 2>&1 & echo $!');
    }
    file_put_contents($dir . '/.router.php', "<?php\n\$root=\$_SERVER['DOCUMENT_ROOT'];\$p=parse_url(\$_SERVER['REQUEST_URI'],PHP_URL_PATH);\n"
        . "if(preg_match('#^/api/v1/#',\$p)&&!is_file(\$root.\$p)){\$_SERVER['SCRIPT_NAME']='/api/v1/index.php';require \$root.'/api/v1/index.php';return true;}\nreturn false;\n");
    // RT1121-R7: a port that was free when probed can be taken before php -S binds it (probe, close, bind is a gap). The server is therefore started, and PROVEN to be ours
    // by fetching a random token file from its own docroot; a foreign listener (or a php -S that failed to bind) does not serve it, and the next port is tried.
    $token = bin2hex(random_bytes(8));
    file_put_contents($dir . '/.scratch_ready', $token);
    $ready = false;
    for ($attempt = 0; $attempt < 5 && !$ready; $attempt++) {
        $app['port'] = scratchFreePort();
        $writeConfig($app['port']);
        $pid = (int) shell_exec('cd ' . escapeshellarg($dir) . ' && env RIVETMSP_REDIS_HOST=127.0.0.1 RIVETMSP_REDIS_PORT=' . ($app['redis_port'] ?: 1) . ' RIVETMSP_REDIS_ENV_FILE=/nonexistent PHP_CLI_SERVER_WORKERS=4 ' . escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -S 127.0.0.1:' . $app['port'] . ' -t ' . escapeshellarg($dir) . ' ' . escapeshellarg($dir . '/.router.php') . ' >/dev/null 2>&1 & echo $!');
        $app['pids'][] = $pid;
        for ($i = 0; $i < 50 && !$ready; $i++) {
            $c = @file_get_contents('http://127.0.0.1:' . $app['port'] . '/.scratch_ready', false, stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true]]));
            if ($c === $token) { $ready = true; break; }
            if ($c !== false && $c !== '') { break; }   // somebody else answers on this port: try another
            usleep(100000);
        }
        if (!$ready && $pid > 0) { @posix_kill($pid, SIGTERM); }
    }
    if (!$ready) { throw new RuntimeException('the scratch php -S did not come up on any of 5 ports'); }
    $app['base'] = 'http://127.0.0.1:' . $app['port'];
    file_put_contents($dir . '/config.php', str_replace('$config_enable_setup=1;', '$config_enable_setup=0;', file_get_contents($dir . '/config.php')));
    // the minimal rows a sign-in needs (the schema is loaded table by table, SCRATCH_TABLES, so the setup wizard is not used)
    $m = new mysqli('localhost', $u, $pw, $db);
    $m->query("SET SESSION sql_mode=''");
    $rp = (int) $app['redis_port'];
    $m->query("INSERT INTO companies (company_id, company_name, company_locale, company_currency, company_country) VALUES (1, 'ScratchMSP', 'en_US', 'USD', 'US')");
    $m->query("INSERT INTO settings (company_id, config_client_portal_enable, config_redis_host, config_redis_port, config_core_redis_enabled, config_login_remember_me_expire, config_theme, config_timezone) VALUES (1, 1, " . ($withRedis ? "'127.0.0.1'" : "''") . ", $rp, " . ($withRedis ? 1 : 0) . ", 30, 'teal', 'UTC')");   // RT1121-R3: no Redis wanted = Redis OFF, never the host's 127.0.0.1:6380 default
    $m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (2, 'Technician', 0)");
    $app['db'] = $m;

    return $app;
}

function scratchAppStop(array $app): void
{
    foreach ($app['pids'] as $pid) { if ($pid > 0) { @posix_kill($pid, SIGTERM); } }
    usleep(200000);
    // RT1121-R3: the cookie jars (and the session files php -S wrote) live in the temp dir; with_scratch_db.sh gives each run its own, removed on exit, and this
    // removes the jars when a test is run another way
    foreach (array_keys($app['jars'] ?? []) as $jar) { @unlink($jar); }
    if (str_contains($app['dir'], '.scratch_app_')) { exec('rm -rf ' . escapeshellarg($app['dir'])); }
}

/** One request. $jar is a string key naming a cookie jar; $ip picks the loopback source address (127.0.0.x). Returns [status, headers, body]. */
function scratchHttp(array &$app, string $method, string $path, array|string|null $body = null, string $jar = 'a', string $ip = '127.0.0.1', array $headers = []): array
{
    $ch = curl_init($app['base'] . $path);
    $cj = sys_get_temp_dir() . '/scratch_jar_' . md5($app['dir'] . $jar);
    $app['jars'][$cj] = true;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $cj, CURLOPT_COOKIEFILE => $cj,
        CURLOPT_INTERFACE => $ip, CURLOPT_TIMEOUT => 60, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($body) ? http_build_query($body) : $body); }
    $r = (string) curl_exec($ch);
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE); $st = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);

    return [$st, substr($r, 0, $hs), substr($r, $hs)];
}

function scratchMkUser(array $app, string $name, string $email, string $pw, int $type = 1, ?string $totpSecret = null): int
{
    require_once dirname(__DIR__, 2) . '/includes/security_policy.php';
    require_once dirname(__DIR__, 2) . '/includes/security_crypto.php';
    $m = $app['db'];
    $h = $m->real_escape_string(secPasswordHash($pw));
    $role = $type === 1 ? 2 : 0;
    $m->query("INSERT INTO users SET user_name='" . $m->real_escape_string($name) . "', user_email='$email', user_password='$h', user_type=$type, user_role_id=$role, user_status=1, user_auth_method='local'");
    $id = (int) $m->insert_id;
    if ($type === 1) { $m->query("INSERT INTO user_settings SET user_id=$id"); }
    if ($totpSecret !== null) {
        $tok = $m->real_escape_string(secUserTotpStore($totpSecret, $id));
        $m->query("UPDATE users SET user_token='$tok' WHERE user_id=$id");
    }

    return $id;
}

function scratchTotp(string $secret, int $offset = 0): string
{
    $b32 = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567')); $bits = '';
    foreach (str_split(rtrim($secret, '=')) as $c) { $bits .= str_pad(decbin($b32[$c]), 5, '0', STR_PAD_LEFT); }
    $key = ''; foreach (str_split($bits, 8) as $b) { if (strlen($b) === 8) { $key .= chr(bindec($b)); } }
    $h = hash_hmac('sha1', pack('J', intdiv(time(), 30) + $offset), $key, true);
    $o = ord($h[19]) & 15;

    return sprintf('%06d', (unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000);
}
