<?php
// Agent binaries card: whole-version actions (admin/post/settings_endpoint_agent.php, version_action) against the REAL handler and RivetCore on a scratch DB.
// Windows+Linux builds (x64+arm64) of one version: Make current (Windows only), Offer as update (ring, %), Deactivate, Reactivate, a wrong CSRF token, an unknown version, an unknown action,
// and the audit rows written by Core for each build.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_agent_binaries_version_action.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
$m->query("INSERT INTO user_roles SET role_name = 'AdminT', role_is_admin = 1, role_description = ''");
$role = (int) $m->insert_id;
$m->query("INSERT INTO users SET user_name = 'Admin T', user_email = 'a@t.test', user_password = 'x', user_role_id = $role, user_status = 1");
$uid = (int) $m->insert_id;
$m->query("INSERT INTO endpoint_agent_settings SET id = 1, enabled = 1, service_url = 'https://scratch.example.test'") || $m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://scratch.example.test' WHERE id = 1");
$ins = function (string $v, string $arch, string $os, int $cur = 0) use ($m): int {
    $sha = bin2hex(random_bytes(32));
    $m->query("INSERT INTO endpoint_agent_binaries SET version = '$v', arch = '$arch', os = '$os', sha256 = '$sha', size_bytes = 9000000, storage_name = 'x', active = 1, is_current = $cur, uploaded_by = 1, created_at = UTC_TIMESTAMP()")
        || print('INSERT ERR ' . $m->error . "\n");
    return (int) $m->insert_id;
};
$wx = $ins('9.9.1', 'amd64', 'windows'); $wa = $ins('9.9.1', 'arm64', 'windows'); $lx = $ins('9.9.1', 'amd64', 'linux'); $la = $ins('9.9.1', 'arm64', 'linux');
$other = $ins('9.9.0', 'amd64', 'windows', 1);   // another version, current: must be untouched except by its own arch swap
$run = function (array $post, bool $goodCsrf = true) use ($uid): string {
    $csrf = $goodCsrf ? 'tok' : 'WRONG';
    $in = json_encode(['handler' => 'settings_endpoint_agent.php', 'base' => 'admin', 'user_id' => $uid, 'csrf' => $csrf, 'post' => $post]);
    return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lib/run_post_handler.php') . ' ' . escapeshellarg($in) . ' 2>&1');
};
$row = fn (int $id) => $m->query("SELECT active, is_current FROM endpoint_agent_binaries WHERE binary_id = $id")->fetch_assoc();
$audits = fn (string $like) => (int) $one("SELECT COUNT(*) FROM logs WHERE log_description LIKE '" . $m->real_escape_string($like) . "'");
// the handler's $_POST['csrf_token'] is forced to the harness token ('tok') by run_post_handler, so the wrong-token case posts through the same override only when goodCsrf
$o = $run(['version_action' => 'make_current', 'version' => '9.9.1']);
$ok('make_current: windows builds current, linux not, other version swapped only for its arch', (int) $row($wx)['is_current'] === 1 && (int) $row($wa)['is_current'] === 1 && (int) $row($lx)['is_current'] === 0 && (int) $row($la)['is_current'] === 0 && (int) $row($other)['is_current'] === 0);
$ok('make_current: message names the version and 2 builds', str_contains($o, 'Version 9.9.1: 2 build(s) made current') );
$ok('make_current: audit row per windows build', $audits("%ran 'make_current' on agent binary #$wx %") === 1 && $audits("%ran 'make_current' on agent binary #$wa %") === 1 && $audits("%ran 'make_current' on agent binary #$lx %") === 0);
$o = $run(['version_action' => 'offer_update', 'version' => '9.9.1', 'release_ring' => 'pilot', 'rollout_pct' => '25']);
$rel = $m->query("SELECT os, arch, ring, rollout_pct, binary_id FROM endpoint_agent_releases WHERE version = '9.9.1' ORDER BY os, arch");
$rels = []; while ($rel && ($x = $rel->fetch_assoc())) { $rels[] = $x; }
$ok('offer_update: one release per build (4), ring pilot, 25%', count($rels) === 4 && count(array_filter($rels, fn ($r) => $r['ring'] === 'pilot' && (int) $r['rollout_pct'] === 25)) === 4);
$ok('offer_update: message', str_contains($o, 'Version 9.9.1: 4 build(s) offered to the pilot ring'));
$ok('offer_update: Core audit rows for linux and windows', $audits('%Release 9.9.1 (amd64, linux, pilot, 25%%)%') >= 1 && $audits('%Release 9.9.1 (arm64, windows, pilot, 25%%)%') >= 1);
$o = $run(['version_action' => 'offer_update', 'version' => '9.9.1', 'release_ring' => 'bogus', 'rollout_pct' => '10']);
$ok('offer_update with an unknown ring: every build refused, nothing changed', str_contains($o, '4 failed') && (int) $one("SELECT COUNT(*) FROM endpoint_agent_releases WHERE version='9.9.1' AND ring='bogus'") === 0);
$o = $run(['version_action' => 'deactivate', 'version' => '9.9.1']);
$ok('deactivate: all 4 builds inactive', array_sum(array_map(fn ($i) => (int) $row($i)['active'], [$wx, $wa, $lx, $la])) === 0 && str_contains($o, '4 build(s) deactivated'));
$ok('deactivate: other version untouched', (int) $row($other)['active'] === 1);
$ok('deactivate: audit row per build', $audits("%ran 'deactivate' on agent binary #%") === 4);
$o = $run(['version_action' => 'deactivate', 'version' => '9.9.1']);
$ok('deactivate again: nothing to change, no new audit rows', str_contains($o, 'nothing to change') && $audits("%ran 'deactivate' on agent binary #%") === 4);
$o = $run(['version_action' => 'activate', 'version' => '9.9.1']);
$ok('reactivate: all 4 active again', array_sum(array_map(fn ($i) => (int) $row($i)['active'], [$wx, $wa, $lx, $la])) === 4 && str_contains($o, '4 build(s) reactivated'));
$before = (int) $one("SELECT COUNT(*) FROM logs");
$o = $run(['version_action' => 'deactivate', 'version' => '9.9.1'], false);
$ok('wrong CSRF token: nothing changed', array_sum(array_map(fn ($i) => (int) $row($i)['active'], [$wx, $wa, $lx, $la])) === 4 && (int) $one("SELECT COUNT(*) FROM logs WHERE log_description LIKE '%ran ''deactivate''%'") === 4);
echo "  (wrong-csrf output: " . substr(trim(preg_replace('/\s+/', ' ', strip_tags($o))), 0, 160) . ")\n";
$o = $run(['version_action' => 'deactivate', 'version' => '0.0.0-nope']);
$ok('unknown version: nothing to change', str_contains($o, 'nothing to change') && (int) $row($other)['active'] === 1);
$o = $run(['version_action' => 'delete_everything', 'version' => '9.9.1']);
$ok('unknown action refused', str_contains($o, 'Nothing changed') && (int) $row($wx)['active'] === 1);
$o = $run(['version_action' => 'deactivate', 'version' => '']);
$ok('empty version refused', str_contains($o, 'Nothing changed'));
// per-build path still works
$o = $run(['binary_action' => 'deactivate', 'binary_id' => (string) $lx]);
$ok('per-build deactivate still acts on one build only', (int) $row($lx)['active'] === 0 && (int) $row($wx)['active'] === 1 && (int) $row($la)['active'] === 1);
echo $fail === 0 ? "ALL PASS\n" : "FAILURES: $fail\n"; exit($fail === 0 ? 0 : 1);
