<?php
/*
 * Demo data for the Security overview (Lakeshore Managed IT).
 * EXAMPLE DATA, NOT A LIVE CONNECTION: nothing here came from a real Wazuh manager or ClamAV agent. The rows are what the
 * Wazuh sync and the health check would have stored (security_integration, security_provider_health, security_device_state,
 * security_finding); the Overview only reads those tables. Needs 65-endpoint-agent.php (the devices).
 *
 * Idempotent: every row is keyed (client, provider, device / external id) and replaced on a re-run.
 */
$app = getenv('RIVETIT_APP_DIR') ?: (getenv('RIVETMSP_APP_DIR') ?: '/tmp/rivetmsp-user-guide-demo');
chdir($app . '/scripts');
require_once $app . '/config.php';
mysqli_report(MYSQLI_REPORT_OFF);

function q(string $sql) { global $mysqli; $r = mysqli_query($mysqli, $sql); if ($r === false) { fwrite(STDERR, 'SQL error: ' . mysqli_error($mysqli) . "\n" . substr($sql, 0, 200) . "\n"); } return $r; }
function e($v): string { global $mysqli; return mysqli_real_escape_string($mysqli, (string) $v); }
function cid(string $name): int { $r = q("SELECT client_id FROM clients WHERE client_name = '" . e($name) . "'"); $x = $r ? mysqli_fetch_row($r) : null; return $x ? (int) $x[0] : 0; }
function did(string $host): int { $r = q("SELECT device_id FROM endpoint_agent_devices WHERE hostname = '" . e($host) . "'"); $x = $r ? mysqli_fetch_row($r) : null; return $x ? (int) $x[0] : 0; }

$gpm = cid('Granite Peak Manufacturing'); $lfc = cid('Lakeview Family Credit Union'); $iwl = cid('Ironwood Logistics');
if (!$gpm || !$lfc || !$iwl) { fwrite(STDERR, "clients missing\n"); exit(1); }

// Connections: Wazuh for the three clients, health as the five-minute check would have stored it
$health = [[$gpm, 'ok', 'Manager and indexer answered.', '5 MINUTE'], [$lfc, 'degraded', 'The indexer answered slowly (4.2 s).', '12 MINUTE'], [$iwl, 'down', 'The Wazuh manager did not answer.', '20 MINUTE']];
foreach ($health as [$c, $st, $msg, $ago]) {
    q("REPLACE INTO security_integration (client_id, provider, enabled, settings_json, created_at, updated_at) VALUES ($c, 'wazuh', 1, '{}', NOW() - INTERVAL 60 DAY, NOW() - INTERVAL 1 DAY)");
    q("REPLACE INTO security_provider_health (client_id, provider, status, message, checked_at) VALUES ($c, 'wazuh', '$st', '" . e($msg) . "', NOW() - INTERVAL $ago)");
}

// Which devices report to a provider: [host, client, provider, version, health, signatures age (hours) or null, rules age (hours) or null]
$state = [
    ['WS-GPM-36', $gpm, 'wazuh', '4.9.2', 'ok', null, 20], ['WS-GPM-37', $gpm, 'wazuh', '4.9.2', 'ok', null, 30], ['SRV-GPM-DC01', $gpm, 'wazuh', '4.9.2', 'ok', null, 9 * 24],
    ['WS-GPM-36', $gpm, 'clamav', '1.4.1', 'ok', 5, null], ['WS-GPM-37', $gpm, 'clamav', '1.4.1', 'ok', 6 * 24, null],
    ['LT-LFC-35', $lfc, 'wazuh', '4.9.2', 'ok', null, 12], ['HV-LFC-01', $lfc, 'wazuh', '4.9.2', 'degraded', null, 40],
    ['DT-IWL-38', $iwl, 'wazuh', '4.8.0', 'ok', null, 15 * 24], ['SRV-IWL-LNX01', $iwl, 'wazuh', '4.8.0', 'ok', null, 20],
];
foreach ($state as [$h, $c, $p, $v, $hs, $sig, $rul]) {
    $d = did($h); if (!$d) { continue; }
    $s = $sig === null ? 'NULL' : "NOW() - INTERVAL $sig HOUR"; $r = $rul === null ? 'NULL' : "NOW() - INTERVAL $rul HOUR";
    q("REPLACE INTO security_device_state (client_id, device_id, provider, installed_version, service_health, signatures_updated_at, rules_updated_at, last_seen, updated_at) VALUES ($c, $d, '$p', '$v', '$hs', $s, $r, NOW() - INTERVAL 10 MINUTE, NOW())");
}

// Findings: [client, provider, external id, host, severity, kind, title, minutes since last seen, status]
$f = [
    [$gpm, 'wazuh', 'gp-1', 'SRV-GPM-DC01', 'critical', 'vulnerability', 'CVE-2026-1188: remote code execution in the print spooler', 90, 'open'],
    [$gpm, 'wazuh', 'gp-2', 'SRV-GPM-DC01', 'high', 'vulnerability', 'CVE-2026-0734: privilege escalation in the Windows kernel', 90, 'open'],
    [$gpm, 'wazuh', 'gp-3', 'SRV-GPM-DC01', 'medium', 'sca', 'Password history is shorter than 24 passwords', 300, 'open'],
    [$gpm, 'clamav', 'gp-4', 'WS-GPM-37', 'high', 'malware', 'Win.Trojan.Agent-9981 found in Downloads', 35, 'open'],
    [$gpm, 'wazuh', 'gp-5', 'WS-GPM-36', 'low', 'sca', 'Screen saver does not lock the screen', 700, 'open'],
    [$gpm, 'wazuh', 'gp-6', 'WS-GPM-36', 'medium', 'vulnerability', 'CVE-2026-0412: outdated PDF reader', 700, 'resolved'],
    [$lfc, 'wazuh', 'lf-1', 'HV-LFC-01', 'critical', 'intrusion', 'Repeated failed sign-ins followed by a success from an unusual address', 15, 'open'],
    [$lfc, 'wazuh', 'lf-2', 'HV-LFC-01', 'high', 'detection', 'Suspicious PowerShell command line (encoded command)', 50, 'open'],
    [$lfc, 'wazuh', 'lf-3', 'LT-LFC-35', 'medium', 'vulnerability', 'CVE-2026-0993: outdated browser', 400, 'open'],
    [$lfc, 'wazuh', 'lf-4', 'LT-LFC-35', 'low', 'sca', 'Guest account is enabled', 800, 'acknowledged'],
    [$iwl, 'wazuh', 'iw-1', 'DT-IWL-38', 'high', 'vulnerability', 'CVE-2026-0551: outdated remote desktop client', 1200, 'open'],
    [$iwl, 'wazuh', 'iw-2', 'SRV-IWL-LNX01', 'medium', 'vulnerability', 'CVE-2026-0220: outdated OpenSSH', 1300, 'open'],
    [$iwl, 'wazuh', 'iw-3', 'SRV-IWL-LNX01', 'low', 'sca', 'SSH root login is allowed', 1300, 'open'],
];
foreach ($f as [$c, $p, $x, $h, $sev, $k, $t, $min, $st]) {
    $d = did($h); if (!$d) { continue; }
    q("REPLACE INTO security_finding (client_id, provider, external_id, device_id, severity, kind, title, ref_url, first_seen, last_seen, status) VALUES ($c, '$p', '$x', $d, '$sev', '$k', '" . e($t) . "', '" . ($p === 'wazuh' ? 'https://wazuh.example/app/findings?id=' . $x : '') . "', NOW() - INTERVAL " . ($min + 4000) . " MINUTE, NOW() - INTERVAL $min MINUTE, '$st')");
}
echo "security overview demo data: done\n";
