<?php
/*
 * The Security tab of a computer (asset page, RMM panel). One read of RivetCore's technician API (GET endpoint_devices/{id}/security) as the signed-in user; the tab and pane are
 * drawn only while the `security_config` switch is on, the viewer may see the computer, and the API answers. Read-only: acting on findings stays on the Security pages.
 */

function rivetRmmSecurityPanelSection(array $vm, \mysqli $mysqli, string $csrf): string
{
    if (!rivetRmmEnabled($mysqli) || !rivetRmmFeatureOn('security_config', $mysqli)) {
        return '';
    }
    require_once __DIR__ . '/security_ui.php';
    $uid = (int) $vm['user_id'];
    $dev = (int) $vm['device_id'];
    $r = rivetSecApi(['mysqli' => $mysqli, 'uid' => $uid, 'name' => (string) ($GLOBALS['session_name'] ?? '')], 'GET', [(string) $dev, 'security'], ['limit' => '25']);
    if (!$r['ok']) {
        return '';   // off, not allowed, not found or unavailable: no tab
    }
    $d = $r['data'];
    $client = (int) ($d['device']['client_id'] ?? $vm['client_id']);
    $f = (array) ($d['findings'] ?? []);
    $items = is_array($f['items'] ?? null) ? $f['items'] : [];
    $provs = (array) ($d['providers'] ?? []);
    $bad = 0;
    $staleN = 0;
    foreach ($provs as $p) {
        $bad += in_array((string) ($p['service_health'] ?? ''), ['ok', 'healthy'], true) ? 0 : 1;
        $staleN += (!empty($p['signatures_stale']) || !empty($p['rules_stale'])) ? 1 : 0;
    }
    $crit = count(array_filter($items, static fn (array $x): bool => in_array((string) ($x['severity'] ?? ''), ['critical', 'high'], true) && (string) ($x['status'] ?? '') === 'open'));
    $o = '<div id="rmm-security"><p class="small text-muted">What the security tools report for this computer. Read-only here; the Security pages are where findings are handled.</p>';
    if (empty($d['covered'])) {
        $o .= rmmxEmpty('shield-alt', 'No security tool reports for this computer yet', 'Connect the client to Wazuh or switch on ClamAV; results appear here after the next sync.', '<a class="btn btn-sm btn-outline-secondary" href="/agent/security.php?client_id=' . $client . '">Open Security</a>');
    } else {
        $o .= rmmxKpiGrid([
            ['icon' => 'fa-shield-alt', 'label' => 'Tools reporting', 'value' => count(array_filter($provs, static fn (array $p): bool => ($p['provider'] ?? '') !== 'clamav' || !empty($p['installed_version']))), 'tone' => 'info'],
            ['icon' => 'fa-exclamation-triangle', 'label' => 'Need attention', 'value' => $bad + $staleN, 'sub' => 'Not healthy or stale', 'tone' => 'warn'],
            ['icon' => 'fa-bug', 'label' => 'Open findings', 'value' => (int) ($f['open_total'] ?? 0), 'sub' => $crit . ' critical or high', 'tone' => $crit > 0 ? 'danger' : 'neutral'],
        ]);
        $rows = [];
        foreach ($provs as $p) {
            $age = !empty($p['signatures_updated_at']) ? $p['signatures_updated_at'] : ($p['rules_updated_at'] ?? null);
            $stale = !empty($p['signatures_stale']) || !empty($p['rules_stale']);
            $hl = (string) ($p['service_health'] ?? '');
            $rows[] = ['cells' => [rmmH(rivetSecProvLabel((string) $p['provider'])), rmmH((string) ($p['installed_version'] ?? '')), rivetSecHealthPill($hl), ($age ? rivetRmmUiTime((string) $age) : '-') . ($stale ? ' ' . rivetRmmUiPill('warn', 'Stale') : ''), !empty($p['last_seen']) ? rivetRmmUiTime((string) $p['last_seen']) : '-'],
                'sort' => [(string) $p['provider'], (string) ($p['installed_version'] ?? ''), $hl, $age ? strtotime((string) $age) : 0, !empty($p['last_seen']) ? strtotime((string) $p['last_seen']) : 0],
                'detail' => rivetSecDl(['Tool' => rmmH(rivetSecProvLabel((string) $p['provider'])), 'Version' => rmmH((string) ($p['installed_version'] ?? '')), 'Health' => rivetSecHealthPill($hl), 'Updated' => $age ? rivetRmmUiTime((string) $age) : '', 'Last seen' => !empty($p['last_seen']) ? rivetRmmUiTime((string) $p['last_seen']) : ''])
                    . rivetSecExtraFields($p, ['provider', 'installed_version', 'service_health', 'signatures_updated_at', 'rules_updated_at', 'last_seen']), 'title' => rivetSecProvLabel((string) $p['provider'])];
        }
        $o .= '<h4 class="h5">Security tools</h4>' . rmmxDataTable(['toolbar' => false, 'id' => 'dev-sec-tools-' . (int) $vm['device_id'], 'label' => 'tools', 'rows' => $rows, 'per_page' => 10, 'search' => 'Search tools...',
            'cols' => [['label' => 'Tool', 'sort' => 'text'], ['label' => 'Version', 'sort' => 'text', 'hide' => true], ['label' => 'Health', 'sort' => 'text'], ['label' => 'Updated', 'sort' => 'date', 'hide' => true], ['label' => 'Last seen', 'sort' => 'date', 'hide' => true]]]);
    }
    $o .= '<h4 class="h5 mt-3">Findings <span class="text-muted small">' . (int) ($f['open_total'] ?? 0) . ' open</span></h4>';
    if ($items === []) {
        $o .= rmmxEmpty('check-circle', 'No open findings', 'Nothing is reported for this computer right now.');
    } else {
        $rank = array_flip(array_reverse(RIVET_SEC_SEVERITIES));
        $rows = [];
        foreach ($items as $x) {
            $sev = (string) $x['severity'];
            $rows[] = ['cells' => [rivetSecSevPill($sev), rmmH(mb_substr((string) $x['title'], 0, 200)) . rivetSecRefLink((string) ($x['ref'] ?? '')), rmmH(rivetSecProvLabel((string) $x['provider'])), rivetSecStatusPill((string) $x['status']), !empty($x['last_seen']) ? rivetRmmUiTime((string) $x['last_seen']) : '-'],
                'sort' => [$rank[$sev] ?? 0, (string) $x['title'], (string) $x['provider'], (string) $x['status'], !empty($x['last_seen']) ? strtotime((string) $x['last_seen']) : 0], 'filters' => ['severity' => $sev, 'status' => (string) $x['status'], 'tool' => (string) $x['provider']],
                'detail' => '<div class="mb-3">' . rivetSecSevPill($sev) . ' ' . rivetSecStatusPill((string) $x['status']) . '</div><p class="fw-semibold">' . rmmH((string) $x['title']) . '</p>'
                    . rivetSecDl(['Tool' => rmmH(rivetSecProvLabel((string) $x['provider'])), 'Kind' => rmmH((string) ($x['kind'] ?? '')), 'First seen' => !empty($x['first_seen']) ? rivetRmmUiTime((string) $x['first_seen']) : '', 'Last seen' => !empty($x['last_seen']) ? rivetRmmUiTime((string) $x['last_seen']) : '', 'In the tool' => rivetSecRefLink((string) ($x['ref'] ?? ''))])
                    . rivetSecExtraFields($x, ['title', 'severity', 'status', 'provider', 'kind', 'ref', 'first_seen', 'last_seen', 'client_id', 'device_id']), 'title' => (string) $x['title']];
        }
        $o .= rmmxDataTable(['id' => 'dev-sec-findings-' . (int) $vm['device_id'], 'label' => 'findings', 'rows' => $rows, 'per_page' => 10, 'search' => 'Search findings...',
            'cols' => [['label' => 'Severity', 'sort' => 'num'], ['label' => 'Finding', 'sort' => 'text', 'class' => 'rmmx-msg'], ['label' => 'Tool', 'sort' => 'text', 'hide' => true], ['label' => 'State', 'sort' => 'text'], ['label' => 'Last seen', 'sort' => 'date', 'hide' => true]],
            'filters' => [['key' => 'severity', 'label' => 'Severity', 'options' => array_combine(RIVET_SEC_SEVERITIES, array_map('ucfirst', RIVET_SEC_SEVERITIES))], ['key' => 'status', 'label' => 'Status'], ['key' => 'tool', 'label' => 'Tool']]]);
    }
    $o .= '<p class="mt-3 mb-0"><a class="btn btn-sm btn-outline-secondary" href="/agent/security_findings.php?client_id=' . $client . '">All findings of this client</a></p>';

    return $o . '</div>';
}
