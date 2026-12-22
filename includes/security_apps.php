<?php
/*
 * Security > Apps to update: one list of what needs updating, from every source Rivet has. Today: missing operating system updates the agent reports (Core's `patches`
 * route) and software with known vulnerabilities (Core's `vulnerabilities` route). Core's per-computer Wazuh package list becomes a third source in
 * rivetSecAppsData(); the page reads only the rows built there. Both routes apply the switch, the ability and the user's clients.
 */

require_once __DIR__ . '/security_ui.php';
require_once __DIR__ . '/rmm_patch_ui.php';

const RIVET_SEC_APP_SOURCES = ['updates' => 'System update', 'vulns' => 'Known vulnerability'];
const RIVET_SEC_APP_SEVERITY = [4 => 'critical', 3 => 'high', 2 => 'medium', 1 => 'low', 0 => 'info'];

/**
 * @return array{items:list<array<string,mixed>>,notes:list<string>,errors:list<string>,capped:bool,sources:int} sources = how many are switched on
 */
function rivetSecAppsData(array $ctx, int $clientId): array
{
    $out = ['items' => [], 'notes' => [], 'errors' => [], 'capped' => false, 'sources' => 0];
    $client = $clientId > 0 ? ['client_id' => (string) $clientId] : [];

    if (!rivetRmmFeatureOn('patching', $ctx['mysqli'])) {
        $out['notes'][] = 'System updates are not listed: patch management is switched off.';
    } else {
        ++$out['sources'];
        $r = rivetRmmPatchApi($ctx, 'GET', ['patches'], ['status' => 'available', 'limit' => '500'] + $client);
        if (!$r['ok']) {
            $out['errors'][] = 'System updates could not be read. ' . (string) $r['error'];
        } else {
            $rows = (array) ($r['data']['items'] ?? []);
            $out['capped'] = (int) ($r['data']['total'] ?? 0) > count($rows);
            $severity = ['critical' => 4, 'important' => 3, 'moderate' => 2, 'low' => 1];
            foreach ($rows as $x) {
                $kind = (string) ($x['kind'] ?? '');
                $out['items'][] = ['source' => 'updates', 'key' => (string) $x['update_id'], 'name' => (string) $x['title'], 'ref' => (string) ($x['kb'] ?? ''),
                    'rank' => $severity[(string) ($x['severity'] ?? '')] ?? ($kind === 'critical' ? 4 : ($kind === 'security' ? 3 : 0)), 'exploited' => false,
                    'computers' => (int) $x['devices'], 'reboot' => !empty($x['reboot_required'])];
            }
        }
    }

    if (!rivetRmmFeatureOn('vulnerability_scan', $ctx['mysqli'])) {
        // no note: this edition has no administration switch for it yet
    } else {
        ++$out['sources'];
        $r = rivetRmmAutoApi($ctx['mysqli'], $ctx['uid'], $ctx['name'], 'GET', ['vulnerabilities'], ['limit' => '100'] + $client);
        if (!$r['ok']) {
            $out['errors'][] = 'Vulnerable applications could not be read. ' . (string) $r['error'];
        } else {
            foreach ((array) ($r['data']['top_software'] ?? []) as $x) {
                $out['items'][] = ['source' => 'vulns', 'key' => (string) $x['software_name'], 'name' => (string) $x['software_name'], 'ref' => '',
                    'rank' => (int) ($x['severity_rank'] ?? 0), 'exploited' => !empty($x['exploited']), 'computers' => (int) $x['devices'], 'reboot' => false];
            }
        }
    }
    // what a person should do first: exploited, then severity, then how many computers
    usort($out['items'], static fn (array $a, array $b): int => [$b['exploited'], $b['rank'], $b['computers'], $a['name']] <=> [$a['exploited'], $a['rank'], $a['computers'], $b['name']]);

    return $out;
}

/**
 * The computers behind the rows Core returned, limited to the clients this user sees.
 *
 * @param list<array<string,mixed>> $items
 * @return array<string,array<int,array{device_id:int,client_id:int,hostname:string,asset_id:int,version:string}>> "source|key" => device id => computer
 */
function rivetSecAppsComputers(\mysqli $mysqli, array $items, array $clientIds): array
{
    $ids = implode(',', array_map('intval', $clientIds));
    $out = [];
    if ($ids === '') {
        return $out;
    }
    foreach (['updates' => ['rmm_patch_available', 'update_id', "p.status = 'available'", 'p.current_version'], 'vulns' => ['rmm_vuln_finding', 'software_name', "p.status = 'open'", 'p.installed_version']] as $source => [$table, $col, $where, $version]) {
        $keys = [];
        foreach ($items as $i) {
            if ($i['source'] === $source) {
                $keys[] = "'" . mysqli_real_escape_string($mysqli, $i['key']) . "'";
            }
        }
        if ($keys === []) {
            continue;
        }
        $r = mysqli_query($mysqli, "SELECT p.$col AS k, $version AS v, d.device_id, d.client_id, d.hostname, d.asset_id FROM $table p JOIN endpoint_agent_devices d ON d.device_id = p.device_id
            WHERE $where AND p.$col IN (" . implode(',', $keys) . ") AND d.client_id IN ($ids) AND d.revoked_at IS NULL AND d.retired_at IS NULL ORDER BY d.hostname LIMIT 20000");
        while ($r && ($x = mysqli_fetch_assoc($r))) {
            $out[$source . '|' . $x['k']][(int) $x['device_id']] = ['device_id' => (int) $x['device_id'], 'client_id' => (int) $x['client_id'], 'hostname' => (string) $x['hostname'],
                'asset_id' => (int) $x['asset_id'], 'version' => (string) $x['v']];
        }
    }

    return $out;
}

function rivetSecAppsPage(array $ctx, array $clients, int $clientId): string
{
    $page = '/agent/security_apps.php';
    $o = rivetSecPageHead('arrow-circle-up', 'Apps to update', 'What needs updating on your computers: missing system updates the agent reports, and applications with known vulnerabilities. Installing follows your patch policy and its maintenance window.',
        rivetRmmFeatureOn('patching', $ctx['mysqli']) ? '<a class="btn btn-sm btn-outline-secondary" href="/agent/rmm_patch_approvals.php"><i class="fas fa-check-double me-1" aria-hidden="true"></i>Approve updates</a>' : '');
    if ($clients === []) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $o .= rivetSecClientPicker($page, $clients, $clientId, true);
    $data = rivetSecAppsData($ctx, $clientId);
    if ($data['sources'] === 0) {   // nothing feeds the list: say what to switch on, never an empty table that reads as "all up to date"
        $admin = !empty($GLOBALS['session_is_admin']);

        return $o . rmmxEmpty('arrow-circle-up', 'Nothing can be listed yet', 'Switch on patch management to list missing system updates.' . ($admin ? '' : ' An administrator can do that.'),
            $admin ? '<a class="btn btn-primary" href="/admin/settings_endpoint_agent.php">Endpoint agent settings</a>' : '');
    }
    foreach ($data['errors'] as $e) {
        $o .= rivetSecError($e);
    }
    foreach ($data['notes'] as $n) {
        $o .= '<div class="alert alert-info py-2" role="status">' . rmmH($n) . (!empty($GLOBALS['session_is_admin']) ? ' <a href="/admin/settings_endpoint_agent.php">Endpoint agent settings</a>' : '') . '</div>';
    }
    if ($data['items'] === []) {
        return $o . ($data['errors'] === [] ? rmmxEmpty('check-circle', 'Nothing reported', 'No computer has reported a missing update or a vulnerable application. A computer that has not been scanned yet is not counted, so this does not mean every computer is up to date.') : '');
    }
    $computers = rivetSecAppsComputers($ctx['mysqli'], $data['items'], $clientId > 0 ? [$clientId] : array_keys($clients));
    $all = [];
    $rows = [];
    $crit = 0;
    foreach ($data['items'] as $i) {
        $behind = $computers[$i['source'] . '|' . $i['key']] ?? [];
        $all += $behind;
        $crit += $i['rank'] === 4 ? 1 : 0;
        $sev = RIVET_SEC_APP_SEVERITY[$i['rank']] ?? 'info';
        $pill = $i['rank'] > 0 ? rivetSecSevPill($sev) : '<span class="text-muted">-</span>';
        $li = '';
        foreach (array_slice($behind, 0, 100, true) as $d) {
            $li .= '<li>' . rivetSecDeviceLink([$d['device_id'] => $d], $d['device_id']) . '<span class="small text-muted">' . rmmH(implode(' · ', array_filter([(string) ($clients[$d['client_id']] ?? ''), $d['version'] !== '' ? 'has ' . $d['version'] : '']))) . '</span></li>';
        }
        $more = count($behind) - 100;
        $hosts = $li === '' ? '<p class="text-muted mb-0">No computer to show.</p>' : '<ul class="secx-hosts">' . $li . '</ul>' . ($more > 0 ? '<p class="small text-muted mb-0">And ' . $more . ' more.</p>' : '');
        $name = rmmH($i['name']) . ($i['exploited'] ? ' <span class="badge text-bg-danger">Exploited now</span>' : '') . '<div class="small text-muted">' . rmmH(implode(' · ', array_filter([$i['ref'], $i['reboot'] ? 'Needs a restart' : '']))) . '</div>';
        $name .= '<span hidden>' . rmmH(implode(' ', array_column($behind, 'hostname'))) . '</span>';   // the table search reads the row's text: a computer name finds its rows
        $rows[] = ['cells' => [$pill, $name, '<strong>' . (int) $i['computers'] . '</strong>', rmmH(RIVET_SEC_APP_SOURCES[$i['source']])],
            'sort' => [($i['exploited'] ? 10 : 0) + $i['rank'], $i['name'], $i['computers'], $i['source']], 'filters' => ['severity' => $sev, 'source' => $i['source']],
            'detail' => '<div class="mb-2">' . $pill . '</div><p class="fw-semibold">' . rmmH($i['name']) . '</p><h3 class="h6">Computers</h3>' . $hosts, 'title' => $i['name'],
            'class' => $i['exploited'] || $i['rank'] === 4 ? 'rmmx-row-crit' : ''];
    }
    $o .= '<p class="secx-headline">' . count($rows) . (count($rows) === 1 ? ' item needs' : ' items need') . ' updating on ' . count($all) . (count($all) === 1 ? ' computer' : ' computers')
        . ($crit > 0 ? ', <span class="text-danger">' . $crit . ' critical</span>' : '') . '.</p>';
    $o .= rmmxDataTable(['stack' => true, 'id' => 'sec-apps', 'label' => 'items', 'per_page' => 25, 'rows' => $rows, 'search' => 'Search apps, updates, computers...',
        'cols' => [['label' => 'Severity', 'sort' => 'num'], ['label' => 'App or update', 'sort' => 'text', 'class' => 'rmmx-msg'], ['label' => 'Computers', 'sort' => 'num'], ['label' => 'Source', 'sort' => 'text', 'hide' => true]],
        'filters' => [['key' => 'severity', 'label' => 'Severity', 'options' => array_combine(RIVET_SEC_SEVERITIES, array_map('ucfirst', RIVET_SEC_SEVERITIES))], ['key' => 'source', 'label' => 'Source', 'options' => RIVET_SEC_APP_SOURCES]]]);

    return $o . ($data['capped'] ? '<p class="small text-muted">Only the first 500 system updates are shown.</p>' : '');
}
