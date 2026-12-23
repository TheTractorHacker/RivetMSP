<?php

/**
 * Wazuh sync state, the held connection, the "All clients" view and the company-wide decisions (suggested matches, group mapping, hidden links).
 * Every read and write goes through RivetCore, which decides who may: the company-wide lists carry host names of every client and are administrators only.
 * Included by includes/security_ui.php.
 */

require_once __DIR__ . '/security_wazuh_bulk.php';

const RIVET_SEC_WAZUH_KINDS = ['vulnerability' => 'Vulnerabilities', 'sca' => 'Configuration checks', 'fim' => 'File changes'];
const RIVET_SEC_WAZUH_WHY = ['index_missing' => 'the Indexer has no index for it', 'read_failed' => 'the last read did not finish', 'manager_degraded' => 'the manager is not healthy'];

/** Core's sync state of one scope (a client, or 0 for the company-wide connection), or null when there is none or the user may not read it. */
function rivetSecWazuhState(array $ctx, int $clientId): ?array
{
    try {
        return rivetRmmModule($ctx['mysqli'])->wazuhSyncState($ctx['uid'], $clientId);
    } catch (\Throwable $e) {
        return null;
    }
}

/** "3 links are hidden..." in words; '' when nothing is. Numbers only, so anyone who may view the client may read it. */
function rivetSecHiddenWords(array $h): string
{
    $parts = [];
    foreach (['hidden_links' => ['agent link is hidden', 'agent links are hidden'], 'findings_hidden' => ['open finding is hidden with them', 'open findings are hidden with them'], 'missing_agents' => ['linked agent was not listed by the manager', 'linked agents were not listed by the manager']] as $k => [$one, $many]) {
        $n = (int) ($h[$k] ?? 0);
        if ($n > 0) {
            $parts[] = $n . ' ' . ($n === 1 ? $one : $many);
        }
    }

    $o = $parts === [] ? '' : ucfirst(implode('; ', $parts)) . '. They are not counted as covered.';
    $waiting = rivetSecWaitingWords((int) ($h['waiting_for_full_sync'] ?? 0));

    return trim($o . ' ' . $waiting);
}

/** Computers a run left out because the manager lists another computer under their agent's id (Core's sync state); '' for none. */
function rivetSecWaitingWords(int $n): string
{
    return $n > 0 ? $n . ($n === 1 ? ' computer is' : ' computers are') . ' waiting for a full sync: the Wazuh agent may be a different computer now, so nothing of it is shown.' : '';
}

/**
 * The warning shown while a connection is held, with the accept action for an administrator. $scope is what is accepted: 0 the company-wide connection, or a client.
 *
 * @param array<string,mixed>|null $state
 */
function rivetSecHoldWarning(array $ctx, ?array $state, string $return, string $of = ''): string
{
    $hold = $state['hold'] ?? null;
    if (!is_array($hold)) {
        return '';
    }
    $scope = ($state['scope'] ?? '') === 'global' ? 0 : (int) $state['client_id'];
    $n = (int) ($hold['count'] ?? 0);
    $o = '<div class="alert alert-danger" role="alert"><p class="mb-1"><i class="fas fa-exclamation-triangle me-2" aria-hidden="true"></i><strong>The Wazuh server looks restored or rebuilt' . ($of !== '' ? ' (' . rmmH($of) . ')' : '') . '.</strong></p>'
        . '<p class="mb-1">' . ($n > 0 ? $n . ' agent links changed at once. ' : 'Many agent links changed at once. ') . 'Since ' . rmmxWhen($hold['since'] ?? null) . ' nothing is imported, not even critical findings.</p>';
    if (!empty($GLOBALS['session_is_admin'])) {
        $o .= '<p class="mb-2">Accept only if the server was really restored or rebuilt.</p>'
            . rivetRmmAutoActionForm('security', 'wazuh_accept_rebuild', ['client_id' => $scope], $ctx['csrf'], $return, 'This is the new server: accept', 'btn btn-sm btn-danger',
                'Accept the rebuilt Wazuh server? Agents whose name matches their computer are taken over, the others are hidden with their findings until you confirm them, and importing starts again. Only accept if you rebuilt or restored the server yourself.');
    } else {
        $o .= '<p class="mb-0">An administrator has to check the server and accept it.</p>';
    }

    return $o . '</div>';
}

/** What the last sync did, what could not be read, what is hidden, and "Sync now" for those who may. */
function rivetSecWazuhSyncCard(array $ctx, int $clientId, ?array $state, bool $canSync, string $return): string
{
    $o = '<div class="card mb-3"><div class="card-header d-flex align-items-center"><h4 class="card-title mb-0 me-auto">Sync</h4>'
        . ($canSync ? rivetRmmAutoActionForm('security', 'wazuh_sync_now', ['client_id' => $clientId], $ctx['csrf'], $return, '<i class="fas fa-sync me-1" aria-hidden="true"></i>Sync now', 'btn btn-sm btn-outline-primary', '', 'Read the manager and its findings now') : '')
        . '</div><div class="card-body">';
    if ($state === null) {
        return $o . '<p class="text-muted mb-0">Not synced yet.</p></div></div>';
    }
    $rows = ['Last sync' => $state['last_success_at'] !== null ? rmmxWhen($state['last_success_at']) : '<span class="text-muted">never succeeded</span>'];
    if (($state['last_attempt_at'] ?? null) !== null && $state['last_attempt_at'] !== $state['last_success_at']) {
        $rows['Last try'] = rmmxWhen($state['last_attempt_at']);
    }
    if ($state['agents_matched'] !== null) {
        $rows['Computers matched'] = (int) $state['agents_matched'] . ($state['agents_total'] !== null ? ' of ' . (int) $state['agents_total'] . ' Wazuh agents' : '');
    }
    $not = [];
    if ((string) ($state['last_error'] ?? '') !== '') {
        $not[] = '<span class="text-danger">' . rmmH((string) $state['last_error']) . '</span>';
    }
    foreach ((array) ($state['kinds'] ?? []) as $kind => $st) {
        if ($st !== 'ok') {
            $not[] = '<span class="text-warning">' . rmmH((RIVET_SEC_WAZUH_KINDS[$kind] ?? ucfirst((string) $kind)) . ': ' . (RIVET_SEC_WAZUH_WHY[$st] ?? (string) $st)) . '</span>';
        }
    }
    if ((int) ($state['agents_ambiguous'] ?? 0) > 0 || (int) ($state['agents_unmatched'] ?? 0) > 0) {
        $not[] = rmmH((int) $state['agents_ambiguous'] . ' agents with more than one possible computer, ' . (int) $state['agents_unmatched'] . ' with none');
    }
    if ($not !== []) {
        $rows['Not complete'] = implode('<br>', $not);
    }
    $hidden = rivetSecHiddenWords($state);
    if ($hidden !== '') {
        $rows['Not shown'] = '<span class="text-warning">' . rmmH($hidden) . '</span>';
    }
    $o .= rivetSecDl($rows);

    return $o . '</div></div>';
}

/** Security > Wazuh, "All clients": one row per client the user may see. */
function rivetSecWazuhAllPage(array $ctx, array $clients): string
{
    $page = '/agent/security_wazuh.php';
    $rows = [];
    $holds = '';
    $held = [];
    foreach ($clients as $id => $name) {
        $id = (int) $id;
        $name = trim((string) $name) !== '' ? (string) $name : 'Unnamed client #' . $id;
        $now = rivetSecWazuhStatus($ctx['mysqli'], $id);
        if ($now['state'] === 'none') {
            continue;
        }
        $s = rivetSecWazuhState($ctx, $id);
        $shared = ($s['scope'] ?? '') === 'global';
        if (is_array($s['hold'] ?? null) && !isset($held[$shared ? 0 : $id])) {
            $held[$shared ? 0 : $id] = true;
            $holds .= rivetSecHoldWarning($ctx, $s, $page . '?client_id=all', $shared ? 'company-wide connection' : $name);
        }
        $hidden = (int) ($s['hidden_links'] ?? 0) + (int) ($s['missing_agents'] ?? 0) + (int) ($s['waiting_for_full_sync'] ?? 0);
        $matched = ($s['agents_matched'] ?? null) === null ? '-' : (int) $s['agents_matched'] . (($s['agents_total'] ?? null) !== null ? ' of ' . (int) $s['agents_total'] : '') . ' matched';
        $link = '<a href="' . rmmH($page . '?client_id=' . $id) . '">' . rmmH($name) . '</a>';
        $rows[] = ['cells' => [$link, $shared ? 'Company-wide' : 'Own', rivetRmmUiPill($now['kind'], $now['label']) . (is_array($s['hold'] ?? null) ? ' ' . rivetRmmUiPill('crit', 'Held') : ''), $matched,
            $hidden > 0 ? '<span class="text-warning">' . $hidden . ' hidden or missing</span>' : 'None hidden', rmmxWhen($s['last_attempt_at'] ?? null)],
            'sort' => [$name, $shared ? 'Company-wide' : 'Own', $now['label'], (int) ($s['agents_matched'] ?? -1), $hidden, strtotime((string) ($s['last_attempt_at'] ?? '')) ?: 0], 'filters' => ['state' => $now['label']]];
    }
    if ($rows === []) {
        return $holds . rmmxEmpty('plug', 'Not connected', 'None of your clients has a Wazuh connection yet.');
    }

    return $holds . rmmxDataTable(['stack' => true, 'id' => 'sec-wazuh-all', 'label' => 'clients', 'per_page' => 25, 'rows' => $rows, 'search' => 'Search clients...',
        'cols' => [['label' => 'Client', 'sort' => 'text'], ['label' => 'Connection', 'sort' => 'text'], ['label' => 'State', 'sort' => 'text'], ['label' => 'Agents matched', 'sort' => 'num'], ['label' => 'Hidden or missing', 'sort' => 'num'], ['label' => 'Last sync', 'sort' => 'date']],
        'filters' => [['key' => 'state', 'label' => 'State']]]);
}

// ---------------------------------------------------------------- company-wide decisions (administrators)

const RIVET_SEC_WAZUH_HAND_HELP = 'Computers with the same name at two clients (for example two called dc01) are never matched on their own after a rebuild: link each by hand. A link made before names were stored cannot be restored, only linked by hand.';

/** What the Wazuh server lists under this row's agent id now (Core's current_agent_* fields, administrators only). "same" means the same name only. */
function rivetSecWazuhNow(array $x): string
{
    $state = (string) ($x['current_agent_state'] ?? 'unknown');
    $name = (string) ($x['current_agent_name'] ?? '');
    $ip = (string) ($x['current_agent_ip'] ?? '');
    $agent = $name !== '' ? rmmH($name) . ' <span class="small text-muted">' . rmmH($ip !== '' ? $ip : 'no address') . '</span>' : '';
    [$class, $words] = match ($state) {
        'same' => ['text-muted', 'Same name'],
        'different' => ['text-danger fw-semibold', 'This agent is a different computer now'],
        'gone' => ['text-warning', 'Not on the server any more'],
        default => ['text-muted', 'No name to compare'],
    };

    return ($agent !== '' ? $agent . '<br>' : '') . '<span class="small ' . $class . '">' . $words . '</span>';
}

/** True when the computer already has a working link: a second one would change nothing, so it must be unlinked first. */
function rivetSecWazuhLinked(array $ctx, int $clientId, int $deviceId): bool
{
    $r = mysqli_query($ctx['mysqli'], 'SELECT 1 FROM security_wazuh_link WHERE client_id = ' . $clientId . ' AND device_id = ' . $deviceId . ' AND suspended_at IS NULL LIMIT 1');

    return $r && mysqli_num_rows($r) > 0;
}

/** "Link by hand": the administrator gives the agent id as Wazuh shows it (Core cannot list agents that are not linked yet). */
function rivetSecWazuhByHand(array $ctx, array $x, string $client, string $host, string $return): string
{
    if (rivetSecWazuhLinked($ctx, (int) $x['client_id'], (int) $x['device_id'])) {
        return ' <span class="small text-muted">This computer is linked: unlink first to link another agent.</span>';
    }
    $name = (string) ($x['current_agent_name'] ?? '');
    $ip = (string) ($x['current_agent_ip'] ?? '');
    $now = $name !== '' ? ' Now agent ' . $x['agent_id'] . ' is ' . $name . ' (' . ($ip !== '' ? $ip : 'no address') . ').' . (($x['current_agent_state'] ?? '') === 'different' ? ' That is a different computer than the one linked before.' : '') : '';
    $ask = 'Link by hand? Client: ' . $client . '. Computer: ' . $host . '. The Wazuh agent with the id in the field.' . $now . ' Only link it if it really is this computer.';
    $id = 'wz-hand-' . (int) $x['client_id'] . '-' . (int) $x['device_id'] . '-' . preg_replace('/\D/', '', (string) $x['agent_id']);

    return '<form method="post" action="/agent/post/security.php" class="d-inline-flex align-items-center mt-1" style="gap:4px">' . rivetRmmAutoHidden($ctx['csrf'], $return)
        . '<input type="hidden" name="action" value="wazuh_link_by_hand"><input type="hidden" name="client_id" value="' . (int) $x['client_id'] . '"><input type="hidden" name="device_id" value="' . (int) $x['device_id'] . '">'
        . '<label class="small text-muted mb-0" for="' . $id . '">Agent id</label><input type="number" min="1" step="1" required class="form-control form-control-sm" style="width:6rem" id="' . $id . '" name="agent_id" value="' . rmmH((string) $x['agent_id']) . '">'
        . '<button type="submit" class="btn btn-sm btn-outline-primary" data-rmm-confirm="' . rmmH($ask) . '">Link by hand</button></form>';
}

/** Link by hand for a computer that has no row in any list: one without a working link, of any client. */
function rivetSecWazuhByHandCard(array $ctx, array $clients, string $return): string
{
    $options = '';
    $r = mysqli_query($ctx['mysqli'], "SELECT d.device_id, d.client_id, d.hostname FROM endpoint_agent_devices d WHERE d.revoked_at IS NULL AND d.retired_at IS NULL AND d.link_state <> 'panel'
        AND NOT EXISTS (SELECT 1 FROM security_wazuh_link l WHERE l.client_id = d.client_id AND l.device_id = d.device_id AND l.suspended_at IS NULL) ORDER BY d.client_id, d.hostname LIMIT 2000");
    while ($r && ($x = mysqli_fetch_assoc($r))) {
        if (isset($clients[(int) $x['client_id']])) {
            $options .= '<option value="' . (int) $x['client_id'] . ':' . (int) $x['device_id'] . '">' . rmmH($clients[(int) $x['client_id']] . ' - ' . $x['hostname']) . '</option>';
        }
    }
    if ($options === '') {
        return '';
    }

    return '<div class="card mb-3 mt-3"><div class="card-header"><h3 class="card-title mb-0">Link a computer by hand</h3></div><form method="post" action="/agent/post/security.php" class="card-body row g-2 align-items-end">' . rivetRmmAutoHidden($ctx['csrf'], $return)
        . '<input type="hidden" name="action" value="wazuh_link_by_hand"><div class="col-md-6"><label class="form-label" for="wz-pick">Computer without a link</label><select class="form-select" id="wz-pick" name="computer" required><option value="">Choose a computer</option>' . $options . '</select></div>'
        . '<div class="col-md-3"><label class="form-label" for="wz-agent">Agent id from Wazuh</label><input type="number" min="1" step="1" required class="form-control" id="wz-agent" name="agent_id"></div>'
        . '<div class="col-md-3"><button type="submit" class="btn btn-primary w-100" data-rmm-confirm="Link the chosen computer to the Wazuh agent with this id? Check in Wazuh that it is the same computer.">Link by hand</button></div>'
        . '<div class="col-12 form-text">Look the agent id up in Wazuh (Agents, the ID column). Afterwards the agent\'s name and address are shown, so a wrong id is noticed at once.</div></form></div>';
}

const RIVET_SEC_WAZUH_VIEWS = ['connection' => 'Connection', 'suggestions' => 'To confirm', 'groups' => 'Group mapping', 'hidden' => 'Hidden links'];

function rivetSecWazuhViewTabs(string $current): string
{
    $o = '<ul class="nav nav-tabs mb-3">';
    foreach (RIVET_SEC_WAZUH_VIEWS as $v => $label) {
        $o .= '<li class="nav-item"><a class="nav-link' . ($v === $current ? ' active" aria-current="page' : '') . '" href="' . RIVET_SEC_ADMIN_CONNECTIONS . '?client_id=0&amp;view=' . $v . '">' . $label . '</a></li>';
    }

    return $o . '</ul>';
}

/**
 * Group names to suggest for a mapping: the mapped ones and, only when asked for, those of every client's linked agents (Core lists a client only the groups its
 * own linked agents are in, and each client is a read of the manager). This is the one place to change when Core can list them in a single stored read.
 *
 * @param list<string> $mapped
 * @return array<string,true>
 */
function rivetSecWazuhGroupNames(array $ctx, array $clients, array $mapped, bool $live): array
{
    $known = array_fill_keys($mapped, true);
    foreach ($live ? array_keys($clients) : [] as $c) {
        $r = rivetSecApi($ctx, 'GET', ['wazuh', 'groups'], ['client_id' => (string) $c]);
        foreach ($r['ok'] ? (array) ($r['data']['items'] ?? []) : [] as $g) {
            $known[(string) $g['name']] = true;
        }
    }
    ksort($known);

    return $known;
}

/** One of the three decision views of the company-wide connection, with its hold warning and sync state. */
function rivetSecWazuhDecisionsPage(array $ctx, array $clients, string $view): string
{
    $return = RIVET_SEC_ADMIN_CONNECTIONS . '?client_id=0&view=' . $view;
    $name = static fn (int $id): string => trim((string) ($clients[$id] ?? '')) !== '' ? (string) $clients[$id] : 'Client #' . $id;
    $state = rivetSecWazuhState($ctx, 0);
    $o = rivetSecPageHead('shield-alt', 'Security connections: Wazuh', 'Decisions about the company-wide connection: which Wazuh agent is which computer. These lists show computers of every client.')
        . rivetSecWazuhViewTabs($view) . rivetSecHoldWarning($ctx, $state, $return, 'company-wide connection') . rivetSecWazuhSyncCard($ctx, 0, $state, true, $return);
    $list = static fn (array $r): array => $r['ok'] ? [(array) ($r['data']['items'] ?? []), ''] : [[], $r['error'] !== '' ? $r['error'] : 'That could not be read.'];
    $read = static fn (array $segments, array $query = []): array => $list(rivetSecApi($ctx, 'GET', $segments, $query));
    if ($view === 'suggestions') {
        $o .= '<h3 class="h5">Agents and computers to confirm</h3><p>Nothing is linked until you choose Link. A pair you turned down stays here, so it can still be linked.</p><p class="text-muted small">' . RIVET_SEC_WAZUH_HAND_HELP . '</p>';
        $pending = rivetSecApi($ctx, 'GET', ['wazuh', 'suggestions'], ['state' => 'pending']);
        $bulk = rivetSecWazuhBulkList($ctx, $pending);
        if (is_array($bulk) && ($bulk['rows'] !== [] || isset($_SESSION['wazuh_bulk']))) {
            $o .= '<p><a class="btn btn-primary" href="' . RIVET_SEC_ADMIN_CONNECTIONS . '?client_id=0&amp;view=bulk"><i class="fas fa-link me-1" aria-hidden="true"></i>Link all matching computers (' . count($bulk['rows']) . ')</a></p>';
        }
        foreach (['pending' => 'Waiting', 'rejected' => 'Turned down'] as $st => $title) {
            [$items, $error] = $st === 'pending' ? $list($pending) : $read(['wazuh', 'suggestions'], ['state' => $st]);
            $o .= '<h3 class="h5 mt-3">' . $title . '</h3>';
            if ($error !== '') {
                $o .= rivetSecError($error);
                continue;
            }
            $rows = [];
            foreach ($items as $x) {
                $host = (string) ($x['device_hostname'] ?? '') !== '' ? (string) $x['device_hostname'] : 'Computer #' . (int) $x['device_id'];
                $acts = rivetRmmAutoActionForm('security', 'wazuh_suggestion_confirm', ['suggestion_id' => (int) $x['id']], $ctx['csrf'], $return, 'Link', 'btn btn-sm btn-outline-success', 'Link Wazuh agent ' . $x['agent_name'] . ' to ' . $host . ' of ' . $name((int) $x['client_id']) . '?');
                $acts .= rivetSecWazuhByHand($ctx, $x, $name((int) $x['client_id']), $host, $return);
                if ($st === 'pending') {
                    $acts .= ' ' . rivetRmmAutoActionForm('security', 'wazuh_suggestion_reject', ['suggestion_id' => (int) $x['id']], $ctx['csrf'], $return, 'Do not link', 'btn btn-sm btn-outline-secondary');
                }
                $rows[] = ['cells' => [rmmH((string) $x['agent_name']) . ' <span class="small text-muted">' . rmmH((string) $x['agent_id']) . '</span>', rivetSecWazuhNow($x), rmmH($host), rmmH($name((int) $x['client_id'])), rmmxWhen($x['created_at'] ?? null), $acts],
                    'sort' => [(string) $x['agent_name'], (string) ($x['current_agent_name'] ?? ''), $host, $name((int) $x['client_id']), strtotime((string) ($x['created_at'] ?? '')) ?: 0, ''], 'filters' => []];
            }
            $o .= $rows === [] ? '<p class="text-muted">' . ($st === 'pending' ? 'No pair is waiting.' : 'No pair was turned down.') . '</p>'
                : rmmxDataTable(['stack' => true, 'id' => 'sec-sug-' . $st, 'label' => 'matches', 'per_page' => 25, 'rows' => $rows, 'search' => 'Search agent, computer, client...',
                    'cols' => [['label' => 'Wazuh agent', 'sort' => 'text'], ['label' => 'On the server now', 'sort' => 'text'], ['label' => 'Computer', 'sort' => 'text'], ['label' => 'Client', 'sort' => 'text'], ['label' => 'Since', 'sort' => 'date'], ['label' => 'Decide']]]);
        }
        $o .= rivetSecWazuhByHandCard($ctx, $clients, $return);
    } elseif ($view === 'hidden') {
        [$items, $error] = $read(['wazuh', 'hidden_links']);
        if ($error !== '') {
            return $o . rivetSecError($error) . rivetRmmAutoConfirmModal();
        }
        $rows = [];
        foreach ($items as $x) {
            $host = (string) ($x['device_hostname'] ?? '') !== '' ? (string) $x['device_hostname'] : 'Computer #' . (int) $x['device_id'];
            $f = ['client_id' => (int) $x['client_id'], 'device_id' => (int) $x['device_id']];
            $why = ($x['reason'] ?? '') === 'identity' ? 'The agent is not the one that was linked' : 'Made before the update';
            $rows[] = ['cells' => [((string) $x['agent_name'] !== '' ? rmmH((string) $x['agent_name']) : '<span class="text-muted">No name stored</span>') . ' <span class="small text-muted">id ' . rmmH((string) $x['agent_id']) . '</span>', rivetSecWazuhNow($x), rmmH($host), rmmH($name((int) $x['client_id'])), rmmH($why), (int) $x['findings_hidden'] . ' finding' . ((int) $x['findings_hidden'] === 1 ? '' : 's'),
                ((string) $x['agent_name'] === '' ? '<span class="small text-muted">No name was stored: link by hand.</span>'
                    : rivetRmmAutoActionForm('security', 'wazuh_link_restore', $f, $ctx['csrf'], $return, 'Restore', 'btn btn-sm btn-outline-success', 'Link Wazuh agent ' . $x['agent_name'] . ' to ' . $host . ' again and show its findings?'))
                . rivetSecWazuhByHand($ctx, $x, $name((int) $x['client_id']), $host, $return)
                . ' ' . rivetRmmAutoActionForm('security', 'wazuh_link_discard', $f, $ctx['csrf'], $return, 'Discard', 'btn btn-sm btn-outline-danger', 'End this link and resolve its hidden findings? The same pair is not linked again unless you confirm it under Administration > Security connections, To confirm.')],
                'sort' => [(string) $x['agent_name'], (string) ($x['current_agent_name'] ?? ''), $host, $name((int) $x['client_id']), $why, (int) $x['findings_hidden'], ''], 'filters' => []];
        }
        $o .= $rows === [] ? rmmxEmpty('check-circle', 'Nothing hidden', 'Every link is active.') : '<p>A hidden link and its findings are not shown to anyone and do not count as covered until you decide.</p><p class="text-muted small">' . RIVET_SEC_WAZUH_HAND_HELP . '</p>'
            . rmmxDataTable(['stack' => true, 'id' => 'sec-hidden', 'label' => 'hidden links', 'per_page' => 25, 'rows' => $rows, 'search' => 'Search agent, computer, client...',
                'cols' => [['label' => 'Linked as', 'sort' => 'text'], ['label' => 'On the server now', 'sort' => 'text'], ['label' => 'Computer', 'sort' => 'text'], ['label' => 'Client', 'sort' => 'text'], ['label' => 'Why', 'sort' => 'text'], ['label' => 'Findings', 'sort' => 'num'], ['label' => 'Decide']]]);
    } else {
        [$map, $error] = $read(['wazuh', 'group_mappings']);
        if ($error !== '') {
            return $o . rivetSecError($error) . rivetRmmAutoConfirmModal();
        }
        $live = ($_GET['names'] ?? '') === '1';
        $known = rivetSecWazuhGroupNames($ctx, $clients, array_map('strval', array_keys($map)), $live);
        $options = '';
        foreach ($clients as $c => $n) {
            $options .= '<option value="' . (int) $c . '">' . rmmH($name((int) $c)) . '</option>';
        }
        $o .= '<p>An agent in a mapped group is matched against that client\'s computers only, and a clear name match there is linked without asking.</p>';
        $rows = [];
        foreach ($map as $group => $c) {
            $rows[] = ['cells' => [rmmH((string) $group), rmmH($name((int) $c)), rivetRmmAutoActionForm('security', 'wazuh_group_map', ['group' => (string) $group, 'map_client' => 0], $ctx['csrf'], $return, 'Remove', 'btn btn-sm btn-outline-secondary', 'Stop mapping group ' . $group . '? Existing links stay.')],
                'sort' => [(string) $group, $name((int) $c), ''], 'filters' => []];
        }
        $o .= $rows === [] ? '<p class="text-muted">No group is mapped.</p>' : rmmxDataTable(['stack' => true, 'toolbar' => false, 'id' => 'sec-groupmap', 'label' => 'mappings', 'rows' => $rows,
            'cols' => [['label' => 'Wazuh group'], ['label' => 'Client'], ['label' => '']]]);
        $o .= $live ? '' : '<p><a class="btn btn-sm btn-outline-secondary" href="' . RIVET_SEC_ADMIN_CONNECTIONS . '?client_id=0&amp;view=groups&amp;names=1">Show group names from the manager</a> <span class="small text-muted">The manager is asked once per client, so this takes a while. You can also type a name.</span></p>';
        $o .= '<form method="post" action="/agent/post/security.php" class="card mb-3"><div class="card-body row g-2 align-items-end">' . rivetRmmAutoHidden($ctx['csrf'], $return) . '<input type="hidden" name="action" value="wazuh_group_map">'
            . '<div class="col-md-5"><label class="form-label" for="sec-map-group">Wazuh group</label><input class="form-control" id="sec-map-group" name="group" maxlength="128" required list="sec-map-groups"><datalist id="sec-map-groups">';
        foreach (array_keys($known) as $g) {
            $o .= '<option value="' . rmmH((string) $g) . '"></option>';
        }
        $o .= '</datalist></div><div class="col-md-5"><label class="form-label" for="sec-map-client">Client</label><select class="form-select" id="sec-map-client" name="map_client" required><option value="">Choose a client</option>' . $options . '</select></div>'
            . '<div class="col-md-2"><button class="btn btn-primary w-100">Map group</button></div></div></form>';
    }

    return $o . rivetRmmAutoConfirmModal();
}
