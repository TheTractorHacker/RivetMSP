<?php

/**
 * "Link all matching computers": the suggestions that are beyond doubt, shown in full, confirmed one by one through Core's own confirm (so every check and
 * audit entry stays). Administrators only. The work runs in batches and is safe to start again: a confirmed suggestion is gone from the next list.
 * Included by includes/security_wazuh_ui.php.
 */

const RIVET_SEC_WAZUH_BULK_SECONDS = 15;
const RIVET_SEC_WAZUH_BULK_ROWS = 50;

/**
 * The pending suggestions that may be linked together: Core offers the agent exactly one computer and the computer exactly one agent, the agent still has
 * the host name of that computer, the computer has no link, and no other enrolled computer (of this or another client) has the same name.
 *
 * @return array{rows:array<int,array<string,mixed>>,left:int,cut:bool}|string suggestion id => row, and how many pending suggestions are not listed; or why it failed
 */
function rivetSecWazuhBulkList(array $ctx, ?array $pending = null): array|string
{
    $r = $pending ?? rivetSecApi($ctx, 'GET', ['wazuh', 'suggestions'], ['state' => 'pending']);   // each read asks the manager: a page that has one passes it in
    if (!$r['ok']) {
        return $r['error'] !== '' ? $r['error'] : 'The suggestions could not be read.';
    }
    $items = (array) ($r['data']['items'] ?? []);
    $norm = [\RivetCore\Security\Wazuh\WazuhLinkStore::class, 'norm'];
    $names = [];   // host name => how many enrolled computers carry it
    $q = mysqli_query($ctx['mysqli'], "SELECT hostname FROM endpoint_agent_devices WHERE revoked_at IS NULL AND retired_at IS NULL AND link_state <> 'panel'");
    while ($q && ($d = mysqli_fetch_row($q))) {
        $n = $norm((string) $d[0]);
        $names[$n] = ($names[$n] ?? 0) + 1;
    }
    $perAgent = $perDevice = [];
    foreach ($items as $x) {
        $perAgent[(string) $x['agent_id']] = ($perAgent[(string) $x['agent_id']] ?? 0) + 1;
        $perDevice[(int) $x['device_id']] = ($perDevice[(int) $x['device_id']] ?? 0) + 1;
    }
    $rows = [];
    foreach ($items as $x) {
        $host = $norm((string) ($x['device_hostname'] ?? ''));
        if ($host === '' || $perAgent[(string) $x['agent_id']] !== 1 || $perDevice[(int) $x['device_id']] !== 1 || ($names[$host] ?? 0) !== 1
            || ($x['current_agent_state'] ?? '') !== 'same' || $norm((string) ($x['current_agent_name'] ?? '')) !== $host
            || rivetSecWazuhLinked($ctx, (int) $x['client_id'], (int) $x['device_id'])) {
            continue;
        }
        $rows[(int) $x['id']] = $x;
    }

    // Core's list stops at 500; whether more are waiting is a count of our own
    $count = count($items) >= 500 ? mysqli_query($ctx['mysqli'], "SELECT COUNT(*) FROM security_wazuh_suggestion WHERE state = 'pending'") : false;

    return ['rows' => $rows, 'left' => count($items) - count($rows), 'cut' => $count && (int) mysqli_fetch_row($count)[0] > count($items)];
}

/** What the person saw and ticked: if any of it is different later, the row is not confirmed. */
function rivetSecWazuhBulkSeen(array $x): string
{
    return sha1(implode("\n", [$x['agent_id'], $x['current_agent_name'] ?? '', $x['current_agent_ip'] ?? '', $x['client_id'], $x['device_id'], $x['device_hostname'] ?? '']));
}

/**
 * One batch of the waiting rows, held in the session. The list is built again for each batch, so a manager that changed since the person looked is noticed
 * before Core is asked, and Core checks each confirmation again.
 */
function rivetSecWazuhBulkStep(array $ctx): void
{
    $job = $_SESSION['wazuh_bulk'] ?? null;
    if (!is_array($job) || $job['todo'] === []) {
        return;
    }
    $list = rivetSecWazuhBulkList($ctx);
    if (is_string($list)) {
        $job['error'] = $list;
        $_SESSION['wazuh_bulk'] = $job;

        return;
    }
    unset($job['error']);
    $until = microtime(true) + RIVET_SEC_WAZUH_BULK_SECONDS;
    $n = 0;
    foreach ($job['todo'] as $id => [$seen, $label]) {
        if ($n >= RIVET_SEC_WAZUH_BULK_ROWS || microtime(true) > $until) {
            break;
        }
        $n++;
        $x = $list['rows'][$id] ?? null;
        if ($x === null || !hash_equals($seen, rivetSecWazuhBulkSeen($x))) {
            $job['refused'][] = [$label, 'It changed since the list was shown, or it is no longer a clear match. Look at it under To confirm.'];
        } else {
            $r = rivetSecApi($ctx, 'POST', ['wazuh', 'suggestions', (int) $id, 'confirm']);
            if ($r['ok']) {
                $job['linked'][] = $label;
            } else {
                $job['refused'][] = [$label, $r['error'] !== '' ? $r['error'] : 'It was refused.'];
            }
        }
        unset($job['todo'][$id]);
    }
    $_SESSION['wazuh_bulk'] = $job;
}

/** The bulk page: the running or finished job when there is one, else the list to tick. */
function rivetSecWazuhBulkPage(array $ctx, array $clients): string
{
    $return = RIVET_SEC_ADMIN_CONNECTIONS . '?client_id=0&view=bulk';
    $back = '<a class="btn btn-outline-secondary" href="' . RIVET_SEC_ADMIN_CONNECTIONS . '?client_id=0&amp;view=suggestions">Back to To confirm</a>';
    $o = rivetSecPageHead('link', 'Link all matching computers', 'Only clear matches are listed: one Wazuh agent, one computer, the same host name, and no other computer of any client with that name.')
        . rivetSecWazuhViewTabs('suggestions');
    $job = $_SESSION['wazuh_bulk'] ?? null;
    $button = static fn (string $action, string $text, string $class, string $id = '') => '<form method="post" action="/agent/post/security.php" class="d-inline me-2"' . ($id !== '' ? ' id="' . $id . '"' : '') . '>' . rivetRmmAutoHidden($ctx['csrf'], $return)
        . '<input type="hidden" name="action" value="' . $action . '"><button type="submit" class="btn ' . $class . '">' . $text . '</button></form>';
    if (is_array($job)) {
        $left = count($job['todo']);
        $linked = count($job['linked']);
        $o .= '<p class="h4">' . $linked . ' linked, ' . count($job['refused']) . ' refused, ' . $left . ' to go (of ' . (int) $job['total'] . ').</p>';
        if (isset($job['error'])) {
            $o .= rivetSecError($job['error']);
        }
        if ($left > 0) {
            $o .= '<p>Working in batches. Closing the tab stops the run; what is done stays done. If it pauses, choose Continue.</p>' . $button('wazuh_bulk_continue', 'Continue', 'btn-primary', 'wz-next') . $button('wazuh_bulk_stop', 'Stop here', 'btn-outline-secondary');
            if (!isset($job['error'])) {
                $o .= '<script nonce="' . rmmH($GLOBALS['csp_nonce'] ?? '') . '">setTimeout(function(){document.getElementById("wz-next").requestSubmit();},600);</script>';
            }
        }
        if ($job['refused'] !== []) {
            $o .= '<h3 class="h5 mt-3">Refused</h3><ul>';
            foreach ($job['refused'] as [$label, $why]) {
                $o .= '<li><strong>' . rmmH($label) . '</strong>: ' . rmmH($why) . '</li>';
            }
            $o .= '</ul>';
        }
        if ($job['linked'] !== []) {
            $o .= '<details class="mt-3"><summary>Linked (' . $linked . ')</summary><ul>' . implode('', array_map(static fn (string $l): string => '<li>' . rmmH($l) . '</li>', $job['linked'])) . '</ul></details>';
        }

        return $o . ($left > 0 ? '' : '<div class="mt-3">' . $button('wazuh_bulk_stop', 'Done', 'btn-primary') . $back . '</div><p class="small text-muted mt-2">Findings arrive with the next sync.</p>');
    }
    $list = rivetSecWazuhBulkList($ctx);
    if (is_string($list)) {
        return $o . rivetSecError($list) . $back;
    }
    if ($list['rows'] === []) {
        return $o . rmmxEmpty('check-circle', 'No clear match is waiting', $list['left'] > 0 ? $list['left'] . ' suggestions need a decision of their own.' : 'Nothing is waiting to be confirmed.', $back);
    }
    if ($list['cut']) {
        $o .= '<div class="alert alert-warning" role="status">Showing the first 500, run it again for the rest.</div>';
    }
    $o .= '<p class="text-muted">A large list is linked in batches. Closing the tab stops the run; what is done stays done.</p>';
    $o .= '<form method="post" action="/agent/post/security.php">' . rivetRmmAutoHidden($ctx['csrf'], $return) . '<input type="hidden" name="action" value="wazuh_bulk_start">'
        . '<p>' . count($list['rows']) . ' clear matches.' . ($list['left'] > 0 ? ' ' . $list['left'] . ' other suggestions are not clear and stay under To confirm.' : '') . '</p>'
        . '<div class="table-responsive card mb-3"><table class="table table-sm table-vcenter mb-0"><thead><tr><th><input type="checkbox" class="form-check-input" id="wz-all" checked aria-label="Tick all"></th><th>Client</th><th>Computer</th><th>Wazuh agent</th></tr></thead><tbody>';
    foreach ($list['rows'] as $id => $x) {
        $client = (string) ($clients[(int) $x['client_id']] ?? 'Client #' . (int) $x['client_id']);
        $o .= '<tr><td><input type="checkbox" class="form-check-input wz-pick" name="pick[]" value="' . $id . ':' . rivetSecWazuhBulkSeen($x) . '" checked aria-label="Link ' . rmmH((string) $x['device_hostname']) . '"></td><td>' . rmmH($client) . '</td><td>' . rmmH((string) $x['device_hostname'])
            . '</td><td>' . rmmH((string) $x['current_agent_name']) . ' <span class="small text-muted">id ' . rmmH((string) $x['agent_id']) . '</span><div class="small text-muted">' . rmmH((string) ($x['current_agent_ip'] ?? '') !== '' ? (string) $x['current_agent_ip'] : 'no address') . '</div></td></tr>';
    }

    return $o . '</tbody></table></div><button type="submit" class="btn btn-primary me-2" data-rmm-confirm="Link every ticked computer to its Wazuh agent? Each one is checked again as it is linked.">Link the ticked computers</button>' . $back . '</form>'
        . '<script nonce="' . rmmH($GLOBALS['csp_nonce'] ?? '') . '">document.getElementById("wz-all").addEventListener("change",function(){var on=this.checked;document.querySelectorAll(".wz-pick").forEach(function(c){c.checked=on;});});</script>'
        . rivetRmmAutoConfirmModal();
}
