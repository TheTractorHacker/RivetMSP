<?php
/*
 * Demo data for the Security module (guide page 38), added to what 65-security-overview.php stores for Granite Peak Manufacturing (connection health, tool state, findings):
 * the sealed Wazuh connection settings, quarantine records, ClamAV scan history and one configuration profile. EXAMPLE DATA, NOT A LIVE CONNECTION: no Wazuh manager or ClamAV exists; the rows
 * are written directly as a tool would have reported them, so the pages have something to show. The "Managed agents" tab calls the manager live and
 * therefore shows its unreachable state in the demo.
 *
 *   RIVETMSP_APP_DIR=/path/to/app-copy php docs/user-guide/tools/seed/69-z-security-module.php
 *
 * Idempotent. Runs after 65-endpoint-agent.php (the five switches) and 65-security-overview.php.
 */
$app = getenv('RIVETIT_APP_DIR') ?: (getenv('RIVETMSP_APP_DIR') ?: '/tmp/rivetmsp-user-guide-demo');
chdir($app . '/scripts');
require_once $app . '/config.php';
require_once $app . '/functions.php';
$_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';   // the API records the caller's address
if (!defined('CONST_GET_IP_METHOD')) { define('CONST_GET_IP_METHOD', 'REMOTE_ADDR'); }
mysqli_report(MYSQLI_REPORT_OFF);
require_once $app . '/includes/inc_set_timezone.php';
require_once $app . '/includes/rmm_bootstrap.php';
require_once $app . '/includes/security_ui.php';

$u = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_id FROM users WHERE user_email = 'morgan.reyes@lakeshoremsp.example' LIMIT 1"));
if (!$u) { fwrite(STDERR, "69-z: the demo administrator does not exist yet\n"); exit(1); }
$uid = (int) $u['user_id'];
$ctx = ['mysqli' => $mysqli, 'uid' => $uid, 'name' => 'Morgan Reyes'];
$C = 3;   // Granite Peak Manufacturing
$q = static fn (string $s): string => mysqli_real_escape_string($GLOBALS['mysqli'], $s);
$ago = static fn (int $sec): string => gmdate('Y-m-d H:i:s', time() - $sec);

// The Wazuh connection of Granite Peak: 65-security-overview.php stores a bare row (so the Overview has a connection to report on); this saves the settings and the sealed
// password through the same call the Administration form makes, so the connection form shows a real address and "Set" for the password.
$have = rivetSecApi($ctx, 'GET', ['security_integrations', 'wazuh'], ['client_id' => (string) $C]);
$body = ['client_id' => $C, 'enabled' => true,
    'settings' => ['manager_url' => 'https://wazuh.granitepeak.example:55000', 'api_user' => 'rivet-readonly', 'dashboard_url' => 'https://wazuh.granitepeak.example'],
    'secrets' => ['api_password' => 'Demo-Not-A-Real-Password-1']];
$r = $have['ok'] ? rivetSecApi($ctx, 'PUT', ['security_integrations', 'wazuh'], [], $body) : rivetSecApi($ctx, 'POST', ['security_integrations'], [], $body + ['provider' => 'wazuh']);
if (!$r['ok']) { fwrite(STDERR, '69-z: connection not saved: ' . $r['error'] . "\n"); exit(1); }
$fid = [];
// Quarantine records and ClamAV job history.
$Qs = [
    [7, md5('demo-q1'), 'C:\\Users\\Public\\Downloads\\invoice-viewer.exe', 482304, 'Win.Trojan.Agent-9981', 'quarantined', null, 86400],
    [6, md5('demo-q2'), 'C:\\Users\\Public\\Downloads\\scanner-tool.exe', 91136, 'Win.Test.EICAR_HDB-1', 'false_positive', null, 86400 * 5],
];
foreach ($Qs as [$dev, $item, $path, $size, $threat, $st, $ext, $age]) {
    $f = $ext !== null ? $fid[$ext] : 'NULL';
    mysqli_query($mysqli, "INSERT INTO clamav_quarantine (client_id, device_id, item_id, original_path, sha256, size_bytes, threat, status, finding_id, quarantined_by, quarantined_at, status_by, status_at) VALUES ($C, $dev, '$item', '" . $q($path) . "', '" . hash('sha256', $item) . "', $size, '" . $q($threat) . "', '$st', $f, $uid, '" . $ago($age) . "', " . ($st === 'quarantined' ? 'NULL' : $uid) . ", " . ($st === 'quarantined' ? 'NULL' : "'" . $ago($age - 600) . "'") . ") ON DUPLICATE KEY UPDATE status = VALUES(status)");
}
$J = [['scan', 'manual', 6, 'succeeded', 18422, 1, 3 * 3600], ['scan', 'scheduled', 7, 'succeeded', 20118, 0, 86400], ['status', 'manual', 9, 'succeeded', null, null, 7200],
      ['scan', 'manual', 9, 'failed', null, null, 86400 * 2], ['quarantine', 'manual', 7, 'succeeded', null, null, 86400 + 60]];
foreach ($J as $i => [$type, $source, $dev, $res, $scanned, $inf, $age]) {
    $jid = sprintf('00000000-0000-4000-8000-%012d', 9100 + $i);
    $jtype = 'clamav_' . $type;
    mysqli_query($mysqli, "DELETE FROM clamav_job WHERE job_id = '$jid'");
    mysqli_query($mysqli, "DELETE FROM endpoint_agent_jobs WHERE job_id = '$jid'");
    // The history reads the state of the signed job from the endpoint job table, so a finished job is written there as well.
    mysqli_query($mysqli, "INSERT INTO endpoint_agent_jobs (job_id, device_id, client_id, type, state, issued_at, expires_at, started_at, finished_at, exit_code, created_by, created_at) VALUES ('$jid', $dev, $C, '$jtype', '$res', '" . $ago($age) . "', '" . $ago($age - 86400) . "', '" . $ago($age - 30) . "', '" . $ago($age - 300) . "', " . ($res === 'succeeded' ? 0 : 1) . ", $uid, '" . $ago($age) . "')");
    mysqli_query($mysqli, "INSERT INTO clamav_job (job_id, client_id, device_id, type, source, intent, requested_by, created_at, applied_at, result, scanned_files, infected_files, ended_at) VALUES ('$jid', $C, $dev, '$jtype', '$source', '', $uid, '" . $ago($age) . "', '" . $ago($age - 30) . "', '$res', " . ($scanned ?? 'NULL') . ', ' . ($inf ?? 'NULL') . ", '" . $ago($age - 300) . "')");
}
// One configuration profile with a published revision.
$list = rivetSecApi($ctx, 'GET', ['security_config', 'profiles'], ['client_id' => (string) $C]);
if ($list['ok'] && empty($list['data']['items'])) {
    $p = rivetSecApi($ctx, 'POST', ['security_config', 'profiles'], [], ['client_id' => $C, 'provider' => 'clamav', 'name' => 'Granite Peak scan limits', 'format' => 'json', 'layer' => 'client', 'layer_ref' => '', 'body' => "{\n  \"clamd.MaxThreads\": 8\n}"]);
    if ($p['ok']) {
        $pid = (int) $p['data']['id'];
        rivetSecApi($ctx, 'POST', ['security_config', 'profiles', $pid, 'validate'], [], ['client_id' => $C]);
        rivetSecApi($ctx, 'POST', ['security_config', 'profiles', $pid, 'publish'], [], ['client_id' => $C]);
    } else { fwrite(STDERR, '69-z: profile not created: ' . $p['error'] . "\n"); }
}

// More configuration management, for the page 38e: a second revision of the profile, a technician's profile waiting for approval, two deployments and three drift rows.
// Everything goes through the same API the pages use, except what only a computer can report (the state of each computer, the hashes of drift), which is written as an agent would have reported it.
// The pages read these times in the company's own time zone (the app sets it above), so the rows written directly use it as well.
$agoL = static fn (int $sec): string => date('Y-m-d H:i:s', time() - $sec);
$pl = rivetSecApi($ctx, 'GET', ['security_config', 'profiles'], ['client_id' => (string) $C]);
$pid1 = 0;
foreach ($pl['ok'] ? ($pl['data']['items'] ?? []) : [] as $row) { if ($row['name'] === 'Granite Peak scan limits') { $pid1 = (int) $row['id']; } }
$tech = ['mysqli' => $mysqli, 'uid' => 2, 'name' => 'Devon Park'];   // a technician: his revisions need approval
$revs = $pid1 > 0 ? rivetSecApi($ctx, 'GET', ['security_config', 'profiles', $pid1, 'revisions'], ['client_id' => (string) $C]) : ['ok' => false];
if ($pid1 > 0 && $revs['ok'] && count($revs['data']['items'] ?? []) < 2) {
    rivetSecApi($ctx, 'PUT', ['security_config', 'profiles', $pid1], [], ['client_id' => $C, 'body' => "{\n  \"clamd.MaxThreads\": 8,\n  \"clamd.MaxScanSize\": \"200M\"\n}"]);
    rivetSecApi($ctx, 'POST', ['security_config', 'profiles', $pid1, 'validate'], [], ['client_id' => $C]);
    $r2 = rivetSecApi($ctx, 'POST', ['security_config', 'profiles', $pid1, 'publish'], [], ['client_id' => $C]);
    if (!$r2['ok']) { fwrite(STDERR, '69-z: revision 2 not published: ' . $r2['error'] . "\n"); }
}
$have2 = false;
foreach ($pl['ok'] ? ($pl['data']['items'] ?? []) : [] as $row) { if ($row['name'] === 'Servers: tighter freshclam') { $have2 = true; } }
if (!$have2) {
    $p2 = rivetSecApi($tech, 'POST', ['security_config', 'profiles'], [], ['client_id' => $C, 'provider' => 'clamav', 'name' => 'Servers: tighter freshclam', 'format' => 'json', 'layer' => 'client', 'layer_ref' => '', 'body' => "{\n  \"freshclam.Checks\": 12\n}"]);
    if ($p2['ok']) {
        rivetSecApi($tech, 'POST', ['security_config', 'profiles', (int) $p2['data']['id'], 'validate'], [], ['client_id' => $C]);
        $pb = rivetSecApi($tech, 'POST', ['security_config', 'profiles', (int) $p2['data']['id'], 'publish'], [], ['client_id' => $C]);
        if (!$pb['ok']) { fwrite(STDERR, '69-z: technician revision not published: ' . $pb['error'] . "\n"); }
    } else { fwrite(STDERR, '69-z: technician profile not created: ' . $p2['error'] . "\n"); }
}
$dl = rivetSecApi($ctx, 'GET', ['security_config', 'deployments'], ['client_id' => (string) $C]);
if ($pid1 > 0 && $dl['ok'] && empty($dl['data']['items'])) {
    $rv = rivetSecApi($ctx, 'GET', ['security_config', 'profiles', $pid1, 'revisions'], ['client_id' => (string) $C])['data']['items'] ?? [];
    $byNo = [];
    foreach ($rv as $x) { $byNo[(int) $x['number']] = $x; }
    if (isset($byNo[1], $byNo[2])) {
        // A: revision 2 on three computers, WS-GPM-36 first. B: revision 1, older, one computer failed.
        $a = rivetSecApi($ctx, 'POST', ['security_config', 'deployments'], [], ['client_id' => $C, 'revision_id' => (int) $byNo[2]['id'], 'device_ids' => [6, 7, 9], 'test_device_ids' => [6]]);
        $b = rivetSecApi($ctx, 'POST', ['security_config', 'deployments'], [], ['client_id' => $C, 'revision_id' => (int) $byNo[1]['id'], 'device_ids' => [7, 9]]);
        if (!$a['ok'] || !$b['ok']) { fwrite(STDERR, '69-z: deployments not created: ' . ($a['error'] ?? '') . ' ' . ($b['error'] ?? '') . "\n"); }
        else {
            $ia = (int) $a['data']['id']; $ib = (int) $b['data']['id'];
            $h1 = (string) $byNo[1]['content_hash'];
            $set = static function (int $dep, int $dev, string $state, string $err, ?int $prev, ?string $hash, int $age) use ($mysqli, $q, $agoL): void {
                mysqli_query($mysqli, "UPDATE security_config_deployment_device SET state = '$state', error = '" . $q($err) . "', previous_revision_id = " . ($prev ?? 'NULL') . ', verified_hash = ' . ($hash !== null ? "'$hash'" : 'NULL') . ", updated_at = '" . $agoL($age) . "' WHERE deployment_id = $dep AND device_id = $dev");
            };
            mysqli_query($mysqli, "UPDATE security_config_deployment SET state = 'queued', created_at = '" . $agoL(3600) . "' WHERE id = $ia");
            mysqli_query($mysqli, "UPDATE security_config_deployment SET state = 'queued', created_at = '" . $agoL(86400 * 3) . "' WHERE id = $ib");
            $set($ia, 6, 'successful', '', (int) $byNo[1]['id'], (string) $byNo[2]['content_hash'], 1800);
            $set($ib, 7, 'successful', '', null, $h1, 86400 * 3 - 600);
            $set($ib, 9, 'failed', 'The service did not become active after the restart; the previous file was restored.', null, null, 86400 * 3 - 900);
        }
    }
}
// Drift: what the three computers report differs from what was last verified on them.
mysqli_query($mysqli, "DELETE FROM security_config_drift WHERE client_id = $C");
if ($pid1 > 0) {
    $rv = rivetSecApi($ctx, 'GET', ['security_config', 'profiles', $pid1, 'revisions'], ['client_id' => (string) $C])['data']['items'] ?? [];
    foreach ($rv as $x) {
        if ((int) $x['number'] !== 2) { continue; }
        $rid = (int) $x['id']; $h = (string) $x['content_hash'];
        foreach ([[6, 'open', 7200], [7, 'accepted', 86400 * 2], [9, 'ignored', 86400 * 4]] as [$dev, $st, $age]) {
            $rep = hash('sha256', 'demo-drift-' . $dev);
            mysqli_query($mysqli, "INSERT INTO security_config_drift (client_id, device_id, profile_id, revision_id, expected_hash, reported_hash, status, first_seen, last_seen, resolved_by, resolved_at) VALUES ($C, $dev, $pid1, $rid, '$h', '$rep', '$st', '" . $agoL($age + 3600) . "', '" . $agoL($age) . "', " . ($st === 'open' ? 'NULL' : $uid) . ', ' . ($st === 'open' ? 'NULL' : "'" . $agoL($age - 600) . "'") . ')');
        }
    }
}
echo "69-z-security-module: done\n";
