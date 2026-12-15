<?php
/*
 * Demo data for "Execution control" and "Execution audit" (RMM execution hardening, RivetCore rc.80). Lakeshore Managed IT.
 * EXAMPLE DATA, NOT A LIVE CONNECTION. Needs 65-endpoint-agent.php (the devices).
 *
 * One emergency suspension of one device ("DT-KPM-34") that was lifted again after a short while, so the audit shows the "Execution suspended" and "Execution resumed" events. Nothing stays suspended.
 *
 * Also the Linux server "SRV-IWL-LNX01" announces the Restricted and Current User contexts (capabilities exec:restricted and exec:current_user), so the Run as selector
 * shows on the script dialogs. Windows devices announce neither (the Windows contexts stay off in this edition).
 *
 * Idempotent: the capabilities are added only when missing; the suspension is skipped when any suspension (lifted ones included) already exists. The Suspensions list of the page shows only suspensions that are still active, so the page itself reads "Nothing is suspended".
 */

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$app = getenv('RIVETIT_APP_DIR') ?: (getenv('RIVETMSP_APP_DIR') ?: '/tmp/rivetmsp-user-guide-demo');
chdir($app . '/scripts');
require_once $app . '/config.php';
require_once $app . '/functions.php';
mysqli_report(MYSQLI_REPORT_OFF);
require_once $app . '/includes/inc_set_timezone.php';
require_once $app . '/includes/rmm_bootstrap.php';
require_once $app . '/includes/rmm_automation.php';

function one68(string $sql): ?array
{
    global $mysqli;
    $r = mysqli_query($mysqli, $sql);
    $row = $r ? mysqli_fetch_assoc($r) : null;
    return $row ?: null;
}

$uid = (int) (one68("SELECT user_id u FROM users WHERE user_email = 'morgan.reyes@lakeshoremsp.example'")['u'] ?? 0);
$dev = (int) (one68("SELECT device_id d FROM endpoint_agent_devices WHERE hostname = 'DT-KPM-34'")['d'] ?? 0);
if ($uid === 0 || $dev === 0) {
    fwrite(STDERR, "68: run 65-endpoint-agent.php first\n");
    exit(1);
}
$lin = (int) (one68("SELECT device_id d FROM endpoint_agent_devices WHERE hostname = 'SRV-IWL-LNX01'")['d'] ?? 0);
if ($lin > 0) {
    $st = one68("SELECT capabilities_json c FROM rmm_device_state WHERE device_id = $lin");
    $caps = $st && $st['c'] !== null ? (json_decode((string) $st['c'], true) ?: []) : [];
    $new = array_values(array_unique(array_merge($caps, ['exec:restricted', 'exec:current_user'])));
    sort($new);
    if ($st && $new !== $caps) {
        mysqli_query($mysqli, "UPDATE rmm_device_state SET capabilities_json = '" . mysqli_real_escape_string($mysqli, (string) json_encode($new)) . "' WHERE device_id = $lin");
        echo "68: SRV-IWL-LNX01 announces the Restricted and Current User contexts\n";
    }
}
$api = static fn (string $m, array $seg, array $q = [], ?array $b = null): array => rivetRmmAutoApi($mysqli, $uid, 'Morgan Reyes', $m, $seg, $q, $b);

$have = $api('GET', ['suspensions'], ['limit' => '5', 'include_lifted' => '1']);
if (!$have['ok']) {
    echo '68: suspensions not readable (' . $have['error'] . "), skipped\n";
    exit(0);
}
if (($have['data']['data'] ?? []) !== []) {
    echo "68: a suspension already exists, nothing to do\n";
    exit(0);
}
$s = $api('POST', ['suspensions'], [], ['scope_type' => 'device', 'scope_id' => $dev, 'reason' => 'Suspected tampering on this desktop: stop scripts until a technician has looked at it']);
echo '68: suspend: ' . ($s['ok'] ? 'ok' : 'NOT OK ' . $s['error']) . "\n";
if ($s['ok']) {
    $id = (int) ($s['data']['suspension']['suspension_id'] ?? $s['data']['suspension_id'] ?? 0);
    if ($id === 0) { $l = $api('GET', ['suspensions'], ['limit' => '1']); $id = (int) ($l['data']['data'][0]['suspension_id'] ?? 0); }
    $r = $api('POST', ['suspensions', $id, 'resume'], [], ['reason' => 'Checked on site, the desktop is clean']);
    echo '68: resume: ' . ($r['ok'] ? 'ok' : 'NOT OK ' . $r['error']) . "\n";
}
