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

/** One name for one thing: case and outer spaces do not make a different app or update. */
function rivetSecAppsKey(string $key): string
{
    return mb_strtolower(trim($key));
}

/**
 * The active computers behind the rows Core returned, limited to the clients this user sees.
 *
 * @param list<array<string,mixed>> $items
 * @return array{by:array<string,array<int,array<string,mixed>>>,cut:array<string,bool>} "source|key" => device id => computer; cut = the source reached the limit
 */
function rivetSecAppsComputers(\mysqli $mysqli, array $items, array $clientIds, int $max = 20000): array
{
    $ids = implode(',', array_map('intval', $clientIds));
    $out = ['by' => [], 'cut' => []];
    if ($ids === '') {
        return $out;
    }
    foreach (['updates' => ['rmm_patch_available', 'update_id', "p.status = 'available'", 'p.current_version'], 'vulns' => ['rmm_vuln_finding', 'software_name', "p.status = 'open'", 'p.installed_version']] as $source => [$table, $col, $where, $version]) {
        $keys = [];
        foreach ($items as $i) {
            if ($i['source'] === $source) {
                // the column is compared as it is, so its index is used: the collation already ignores case and trailing spaces
                foreach (array_unique([(string) $i['key'], trim((string) $i['key'])]) as $k) {
                    $keys[] = "'" . mysqli_real_escape_string($mysqli, $k) . "'";
                }
            }
        }
        if ($keys === []) {
            continue;
        }
        $r = mysqli_query($mysqli, "SELECT p.$col AS k, $version AS v, d.device_id, d.client_id, d.hostname, d.asset_id, d.last_checkin_at FROM $table p JOIN endpoint_agent_devices d ON d.device_id = p.device_id
            WHERE $where AND p.$col IN (" . implode(',', array_unique($keys)) . ") AND d.client_id IN ($ids) AND d.revoked_at IS NULL AND d.retired_at IS NULL ORDER BY d.hostname LIMIT " . ($max + 1));
        $n = 0;
        while ($r && ($x = mysqli_fetch_assoc($r))) {
            if (++$n > $max) {
                $out['cut'][$source] = true;
                break;
            }
            $out['by'][$source . '|' . rivetSecAppsKey((string) $x['k'])][(int) $x['device_id']] = ['device_id' => (int) $x['device_id'], 'client_id' => (int) $x['client_id'], 'hostname' => (string) $x['hostname'],
                'asset_id' => (int) $x['asset_id'], 'version' => (string) $x['v'], 'seen' => $x['last_checkin_at']];
        }
    }

    return $out;
}

/**
 * The rows of the page. The number shown and the list behind it come from the same computers; "atleast" says the list stopped at its limit.
 *
 * @return list<array<string,mixed>>
 */
function rivetSecAppsRows(array $items, array $computers): array
{
    $rows = [];
    foreach ($items as $i) {
        $k = $i['source'] . '|' . rivetSecAppsKey($i['key']);
        if (isset($rows[$k])) {
            $rows[$k]['rank'] = max($rows[$k]['rank'], $i['rank']);
            $rows[$k]['exploited'] = $rows[$k]['exploited'] || $i['exploited'];
            continue;
        }
        $cut = !empty($computers['cut'][$i['source']]);
        $list = $computers['by'][$k] ?? [];
        if ($list === [] && !$cut) {
            continue;   // no active computer has it any more
        }
        $i['name'] = trim($i['name']);
        $i['atleast'] = $cut && $list !== [];
        $i['computers'] = $list === [] ? (int) $i['computers'] : count($list);
        $i['_computers'] = $list;
        $rows[$k] = $i;
    }
    $rows = array_values($rows);
    usort($rows, static fn (array $a, array $b): int => [$b['exploited'], $b['rank'], $b['computers'], $a['name']] <=> [$a['exploited'], $a['rank'], $a['computers'], $b['name']]);

    return $rows;
}

function rivetSecAppsPage(array $ctx, array $clients, int $clientId): string
{
    $page = '/agent/security_apps.php';
    $approve = rivetRmmPatchPerm($ctx['mysqli'], $ctx['uid'])['manage'] && rivetRmmFeatureOn('patching', $ctx['mysqli']);
    $return = $page . ($clientId > 0 ? '?client_id=' . $clientId : '');
    $o = rivetSecPageHead('arrow-circle-up', 'Apps to update', 'What needs updating on your computers: missing system updates the agent reports, and applications with known vulnerabilities. Installing follows your patch policy and its maintenance window.',
        $approve ? '<a class="btn btn-sm btn-outline-secondary" href="/agent/rmm_patch_approvals.php"><i class="fas fa-check-double me-1" aria-hidden="true"></i>Approve updates</a>' : '');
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
    $computers = rivetSecAppsComputers($ctx['mysqli'], $data['items'], $clientId > 0 ? [$clientId] : array_keys($clients));
    $items = rivetSecAppsRows($data['items'], $computers);
    if ($items === []) {
        return $o . ($data['errors'] === [] ? rmmxEmpty('check-circle', 'Nothing reported', 'No computer has reported a missing update or a vulnerable application. A computer that has not been scanned yet is not counted, so this does not mean every computer is up to date.') : '');
    }
    $all = [];
    $rows = [];
    $crit = 0;
    foreach ($items as $i) {
        $behind = $i['_computers'];
        $all += $behind;
        $crit += $i['rank'] === 4 ? 1 : 0;
        $sev = RIVET_SEC_APP_SEVERITY[$i['rank']] ?? 'info';
        $pill = $i['rank'] > 0 ? rivetSecSevPill($sev) : '<span class="text-muted">-</span>';
        uasort($behind, static fn (array $a, array $b): int => [strtolower((string) ($clients[$a['client_id']] ?? '')), strtolower($a['hostname'])] <=> [strtolower((string) ($clients[$b['client_id']] ?? '')), strtolower($b['hostname'])]);
        $li = '';
        foreach (array_slice($behind, 0, 100, true) as $d) {
            // a computer that is offline cannot be updated now, so say when it was last heard from
            $li .= '<li><a href="/agent/rmm_agent_device.php?device_id=' . (int) $d['device_id'] . '#rmm-patches">' . rmmH($d['hostname'] !== '' ? $d['hostname'] : 'Device ' . $d['device_id']) . '</a><span class="small text-muted">'
                . rmmH(implode(' · ', array_filter([(string) ($clients[$d['client_id']] ?? ''), $d['version'] !== '' ? 'has ' . $d['version'] : '']))) . '</span><span class="small text-muted">last seen ' . rivetRmmUiTime($d['seen']) . '</span></li>';
        }
        $more = count($behind) - 100;
        $hosts = $li === '' ? '<p class="text-muted mb-0">No computer to show.</p>' : '<ul class="secx-hosts">' . $li . '</ul>' . ($more > 0 ? '<p class="small text-muted mb-0">And ' . $more . ' more.</p>' : '');
        $name = rmmH($i['name']) . ($i['exploited'] ? ' <span class="badge text-bg-danger">Exploited now</span>' : '') . '<div class="small text-muted">' . rmmH(implode(' · ', array_filter([$i['ref'], $i['reboot'] ? 'Needs a restart' : '']))) . '</div>';
        $name .= '<span hidden>' . rmmH(implode(' ', array_column($behind, 'hostname'))) . '</span>';   // the table search reads the row's text: a computer name finds its rows
        $act = '';
        if ($approve && $i['source'] === 'updates') {
            $scope = $clientId > 0 ? 'in ' . ($clients[$clientId] ?? 'the chosen client') : 'in every client you can see';
            $act = rivetRmmAutoActionForm(RIVET_RMM_PATCH_HANDLER, 'approve', ['update_ids[]' => $i['key'], 'client_id' => $clientId, 'fleet' => 1], $ctx['csrf'], $return, 'Approve', 'btn btn-sm btn-outline-success',
                'Approve "' . $i['name'] . '" on every computer ' . $scope . ' that is missing it? A second person may be asked to confirm if a policy requires it.');
        }
        $cells = [$pill, $name, '<strong>' . ($i['atleast'] ? 'at least ' : '') . (int) $i['computers'] . '</strong><span class="d-md-none"> ' . ((int) $i['computers'] === 1 ? 'computer' : 'computers') . '</span>', rmmH(RIVET_SEC_APP_SOURCES[$i['source']])];
        if ($approve) {
            $cells[] = $act;
        }
        $rows[] = ['cells' => $cells,
            'sort' => [($i['exploited'] ? 10 : 0) + $i['rank'], $i['name'], $i['computers'], $i['source']], 'filters' => ['severity' => $sev, 'source' => $i['source']],
            'detail' => '<div class="mb-2">' . $pill . '</div><p class="fw-semibold">' . rmmH($i['name']) . '</p><h3 class="h6">Computers</h3>' . $hosts . ($act !== '' ? '<div class="mt-3">' . $act . '</div>' : ''), 'title' => $i['name'],
            'class' => $i['exploited'] || $i['rank'] === 4 ? 'rmmx-row-crit' : ''];
    }
    $o .= '<p class="secx-headline">' . count($rows) . (count($rows) === 1 ? ' item needs' : ' items need') . ' updating on ' . ($computers['cut'] !== [] ? 'at least ' : '') . count($all) . (count($all) === 1 ? ' computer' : ' computers')
        . ($crit > 0 ? ', <span class="text-danger">' . $crit . ' critical</span>' : '') . '.</p>';
    $o .= rmmxDataTable(['stack' => true, 'id' => 'sec-apps', 'label' => 'items', 'per_page' => 25, 'rows' => $rows, 'search' => 'Search apps, updates, computers...',
        'cols' => array_merge([['label' => 'Severity', 'sort' => 'num'], ['label' => 'App or update', 'sort' => 'text', 'class' => 'rmmx-msg'], ['label' => 'Computers', 'sort' => 'num'], ['label' => 'Source', 'sort' => 'text', 'hide' => true]], $approve ? [['label' => 'Actions']] : []),
        'filters' => [['key' => 'severity', 'label' => 'Severity', 'options' => array_combine(RIVET_SEC_SEVERITIES, array_map('ucfirst', RIVET_SEC_SEVERITIES))], ['key' => 'source', 'label' => 'Source', 'options' => RIVET_SEC_APP_SOURCES]]]);

    return $o . ($approve ? rivetRmmAutoConfirmModal() : '') . ($data['capped'] ? '<p class="small text-muted">Only the first 500 system updates are shown.</p>' : '');
}
