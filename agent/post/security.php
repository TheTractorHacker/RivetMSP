<?php
if (defined('FROM_POST_HANDLER')) return;
/*
 * Form posts of the Security pages (RivetCore rc.86): save_integration, delete_integration, test_integration (the per-client connection of a provider; administrators only, posted from Administration > Security connections) set_finding_status, finding_quarantine, the Wazuh actions (wazuh_sync, wazuh_group_create, wazuh_group_assign), and the ClamAV actions (clamav_status, clamav_scan, quarantine_restore, quarantine_false_positive, quarantine_delete).
 *
 * A direct endpoint like agent/post/rmm_patch.php: the prologue checks POST, CSRF, the module and the `security_config` switch; every action then calls RivetCore's technician API as
 * the signed-in user, which decides again (the provider's switch, rmm.device.view, the client scope, security.manage, the super-admin rule of allowed_networks, audit).
 * Secrets are only ever sent, never read back. Browser forms get a flash message and a redirect; a request that asks for JSON gets JSON.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/load_global_settings.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/load_user_session.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/vendor/autoload.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/rmm_bootstrap.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/security_ui.php';

$ctx = rivetRmmAutoPostBegin($mysqli, 'security_config', (int) $session_user_id, (string) $session_name);
$ctx['mysqli'] = $mysqli;
$ret = $ctx['return'];
$action = rivetRmmAutoStr('action', 40);
$provider = rivetRmmAutoStr('provider', 20);
$client = rivetRmmAutoInt('client_id') ?? 0;
if ($action === 'set_finding_status') {
    $fid = rivetRmmAutoInt('finding_id') ?? 0;
    $to = rivetRmmAutoStr('status', 20);
    if ($client < 1 || $fid < 1 || !in_array($to, ['open', 'acknowledged', 'resolved', 'ignored'], true)) {
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'That finding or status is not valid.'], '', $ret);
    }
    $r = rivetSecApi($ctx, 'POST', ['security_findings', $fid, 'status'], [], ['client_id' => $client, 'status' => $to]);
    rivetRmmAutoDone($r, !empty($r['data']['changed']) ? 'Finding marked ' . $to . '.' : 'It already had that status.', $ret);
}
if ($action === 'finding_quarantine') {
    // Quarantine the file a ClamAV finding names (RivetCore rc.87). The path never comes from this form: Core takes it from the finding itself.
    $fid = rivetRmmAutoInt('finding_id') ?? 0;
    if ($client < 1 || $fid < 1) {
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Choose a finding first.'], '', $ret);
    }
    $r = rivetSecApi($ctx, 'POST', ['clamav', 'findings', $fid, 'quarantine'], [], ['client_id' => $client]);
    rivetRmmAutoDone($r, 'Quarantine requested. The computer answers at its next check-in; the finding is resolved when it confirms.', $ret);
}
// A status check is a request to the computer like any other: not for read-only RMM users (the same rule as the API).
if (($action === 'clamav_status' || $action === 'clamav_status_all') && lookupUserPermission('module_rmm') < 2) {
    rivetRmmAutoDone(['ok' => false, 'status' => 403, 'error' => 'Your role can read ClamAV results but not send requests to computers.'], '', $ret);
}
if ($action === 'clamav_status_all') {
    // "Check all": one status read per enrolled computer of the client, each through Core's route (switch, client scope and abilities apply per computer; a computer already waiting is skipped by Core).
    if ($client < 1) {
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Choose a client first.'], '', $ret);
    }
    // Before anything is read about the client's computers: the same answer for every client out of the caller's reach.
    if (!isset(rivetRmmPatchClients($mysqli, $ctx['uid'])[$client])) {
        rivetRmmAutoDone(['ok' => false, 'status' => 403, 'error' => 'That client is not available to you.'], '', $ret);
    }
    $res = mysqli_query($mysqli, 'SELECT device_id FROM endpoint_agent_devices WHERE client_id = ' . $client . ' AND revoked_at IS NULL AND retired_at IS NULL ORDER BY hostname LIMIT 200');
    $n = 0;
    $skipped = 0;
    $first = null;
    while ($res && ($row = mysqli_fetch_row($res))) {
        $r = rivetSecApi($ctx, 'POST', ['clamav', 'devices', (int) $row[0], 'status']);
        if (!$r['ok']) {
            $first ??= $r;
            continue;
        }
        empty($r['data']['skipped']) ? ++$n : ++$skipped;
    }
    if ($n + $skipped === 0 && $first !== null) {
        rivetRmmAutoDone($first, '', $ret);
    }
    rivetRmmAutoDone(['ok' => true, 'status' => 200, 'data' => []], 'Asked ' . $n . ' computer' . ($n === 1 ? '' : 's') . ' for ClamAV status' . ($skipped > 0 ? ' (' . $skipped . ' already waiting)' : '') . '. They answer at their next check-in.', $ret);
}
if (in_array($action, ['clamav_status', 'clamav_scan', 'quarantine_restore', 'quarantine_false_positive', 'quarantine_delete'], true)) {
    // ClamAV (RivetCore rc.86): signed jobs queued through Core's routes, which check the clamav switch, the device's own client, the scope and security.manage.
    $queued = static fn (array $r): string => !empty($r['data']['skipped']) ? 'A job for this computer is already waiting. Its answer arrives at the next check-in.' : 'Requested. The computer answers at its next check-in.';
    $dev = rivetRmmAutoInt('device_id') ?? 0;
    $item = rivetRmmAutoInt('item_id') ?? 0;
    if ($action === 'clamav_status' || $action === 'clamav_scan') {
        if ($dev < 1) {
            rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Choose a computer first.'], '', $ret);
        }
        if ($action === 'clamav_status') {
            $r = rivetSecApi($ctx, 'POST', ['clamav', 'devices', $dev, 'status']);
            rivetRmmAutoDone($r, $queued($r), $ret);
        }
        $paths = array_values(array_filter(array_map('trim', preg_split('/\R/', mb_substr(rivetRmmAutoStr('paths', 4000), 0, 4000)) ?: []), static fn (string $x): bool => $x !== ''));
        if ($paths === []) {
            rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Enter at least one folder to scan.'], '', $ret);
        }
        $r = rivetSecApi($ctx, 'POST', ['clamav', 'devices', $dev, 'scan'], [], ['paths' => array_slice($paths, 0, 20), 'recursive' => !empty($_POST['recursive'])]);
        rivetRmmAutoDone($r, $queued($r), $ret);
    }
    if ($client < 1 || $item < 1) {
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Choose an item first.'], '', $ret);
    }
    $op = substr($action, strlen('quarantine_'));   // restore | false_positive | delete
    $r = rivetSecApi($ctx, 'POST', ['clamav', 'quarantine', $item, $op], [], ['client_id' => $client]);
    rivetRmmAutoDone($r, $queued($r), $ret);
}
if (in_array($action, ['wazuh_sync', 'wazuh_group_create', 'wazuh_group_assign'], true)) {
    // Wazuh management (RivetCore rc.86): the switch, client scope, security.manage (sync) or wazuh.manager.edit (groups) are Core's; a manager that does not answer is a sentence.
    if ($client < 1) {
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Choose a client first.'], '', $ret);
    }
    if ($action === 'wazuh_sync') {
        $r = rivetSecApi($ctx, 'POST', ['wazuh', 'sync'], [], ['client_id' => $client]);
        $d = $r['data'];
        $n = static fn (string $k): int => is_array($d[$k] ?? null) ? count($d[$k]) : 0;
        rivetRmmAutoDone($r, 'Linked ' . $n('linked') . ', already linked ' . $n('already_linked') . '. Needs a look: ' . $n('ambiguous') . ' with more than one possible computer, ' . $n('unmatched') . ' with no computer of that name.', $ret);
    }
    if ($action === 'wazuh_group_create') {
        $name = rivetRmmAutoStr('name', 64);
        if (preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $name) !== 1) {
            rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'A group name uses letters, digits, dot, dash and underscore.'], '', $ret);
        }
        $r = rivetSecApi($ctx, 'POST', ['wazuh', 'groups'], [], ['client_id' => $client, 'name' => $name]);
        rivetRmmAutoDone($r, 'Group created in Wazuh.', $ret);
    }
    $dev = rivetRmmAutoInt('device_id') ?? 0;
    $group = rivetRmmAutoStr('group', 64);
    if ($dev < 1 || preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $group) !== 1) {
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Choose a computer and a group.'], '', $ret);
    }
    $r = rivetSecApi($ctx, 'POST', ['wazuh', 'groups', $group, 'assign'], [], ['client_id' => $client, 'device_id' => $dev]);
    rivetRmmAutoDone($r, 'Added to the group in Wazuh.', $ret);
}
if ($action === 'wazuh_sync_now') {
    $r = rivetSecApi($ctx, 'POST', ['wazuh', 'sync_now'], $client === 0 ? ['scope' => 'global'] : [], $client === 0 ? [] : ['client_id' => $client]);
    $d = $r['data'];
    $why = ['held' => 'Nothing was imported: the Wazuh server looks restored or rebuilt and an administrator has to accept it.', 'indexer_unavailable' => 'Agents were synced. Findings were not read: no Indexer is set up, or it did not answer.',
        'health_down' => 'The manager did not answer.', 'health_unknown' => 'The manager did not answer clearly.'];
    $msg = 'Synced: ' . (int) ($d['matched'] ?? 0) . ' of ' . (int) ($d['agents'] ?? 0) . ' agents matched, ' . (int) ($d['findings'] ?? 0) . ' findings read, ' . (int) ($d['resolved'] ?? 0) . ' resolved.';
    $waiting = rivetSecWaitingWords((int) ($d['waiting'] ?? 0));
    rivetRmmAutoDone($r, trim((isset($d['reason']) ? ($why[$d['reason']] ?? 'The sync was not complete.') : $msg) . ' ' . $waiting), $ret);
}
if (in_array($action, ['wazuh_suggestion_confirm', 'wazuh_suggestion_reject'], true)) {
    // Company-wide decisions (RivetCore rc.91): Core allows these to administrators only.
    $id = rivetRmmAutoInt('suggestion_id') ?? 0;
    $op = $action === 'wazuh_suggestion_confirm' ? 'confirm' : 'reject';
    $r = rivetSecApi($ctx, 'POST', ['wazuh', 'suggestions', $id, $op]);
    rivetRmmAutoDone($r, $op === 'confirm' ? 'Linked. Findings arrive with the next sync.' : 'Rejected. These two are not offered together again.', $ret);
}
if ($action === 'wazuh_group_map') {
    $group = rivetRmmAutoStr('group', 128);
    $to = rivetRmmAutoInt('map_client') ?? 0;
    if ($group === '') {
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Enter a group name.'], '', $ret);
    }
    $r = rivetSecApi($ctx, 'PUT', ['wazuh', 'group_mappings', rawurlencode($group)], [], ['client_id' => $to > 0 ? $to : null]);
    rivetRmmAutoDone($r, $to > 0 ? 'Group mapped. It applies at the next sync.' : 'Mapping removed.', $ret);
}
if (in_array($action, ['wazuh_link_restore', 'wazuh_link_discard'], true)) {
    $dev = rivetRmmAutoInt('device_id') ?? 0;
    $op = $action === 'wazuh_link_restore' ? 'restore' : 'discard';
    $r = rivetSecApi($ctx, 'POST', ['wazuh', 'hidden_links', $dev, $op], [], ['client_id' => $client]);
    rivetRmmAutoDone($r, $op === 'restore' ? 'Restored. The link and its findings are shown again.' : 'Discarded.', $ret);
}
if (in_array($action, ['wazuh_bulk_start', 'wazuh_bulk_continue', 'wazuh_bulk_stop'], true)) {
    // "Link all matching computers": administrators only; each row goes through Core's own confirm.
    if (empty($session_is_admin) || !rivetSecIsSuperAdmin($mysqli, $ctx['uid'])) {
        rivetRmmAutoDone(['ok' => false, 'status' => 403, 'error' => 'Only an administrator links computers.'], '', $ret);
    }
    $page = RIVET_SEC_ADMIN_CONNECTIONS . '?client_id=0&view=bulk';
    if ($action === 'wazuh_bulk_stop') {
        unset($_SESSION['wazuh_bulk']);
        rivetRmmAutoDone(['ok' => true, 'status' => 200, 'data' => []], 'Closed. Computers already linked stay linked.', $page);
    }
    if ($action === 'wazuh_bulk_start') {
        $list = rivetSecWazuhBulkList($ctx);
        if (is_string($list)) {
            rivetRmmAutoDone(['ok' => false, 'status' => 502, 'error' => $list], '', $page);
        }
        $todo = [];
        $gone = [];
        $names = rivetRmmPatchClients($mysqli, $ctx['uid']);
        foreach (array_slice(is_array($_POST['pick'] ?? null) ? $_POST['pick'] : [], 0, 500) as $pick) {
            if (!is_string($pick) || preg_match('/^(\d{1,18}):([0-9a-f]{40})$/D', $pick, $p) !== 1) {
                continue;
            }
            $x = $list['rows'][(int) $p[1]] ?? null;
            if ($x === null) {
                $gone[] = ['Suggestion ' . (int) $p[1], 'It changed since the list was shown, or it is no longer a clear match. Look at it under To confirm.'];
                continue;
            }
            $todo[(int) $p[1]] = [$p[2], ($names[(int) $x['client_id']] ?? 'Client #' . (int) $x['client_id']) . ': ' . $x['device_hostname'] . ' - agent ' . $x['current_agent_name'] . ' (' . ((string) ($x['current_agent_ip'] ?? '') !== '' ? $x['current_agent_ip'] : 'no address') . ')'];
        }
        if ($todo === [] && $gone === []) {
            rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Tick at least one computer.'], '', $page);
        }
        $_SESSION['wazuh_bulk'] = ['todo' => $todo, 'linked' => [], 'refused' => $gone, 'total' => count($todo) + count($gone)];
    }
    rivetSecWazuhBulkStep($ctx);
    $job = $_SESSION['wazuh_bulk'] ?? ['linked' => [], 'refused' => [], 'todo' => []];
    rivetRmmAutoDone(['ok' => true, 'status' => 200, 'data' => []], count($job['linked']) . ' linked, ' . count($job['refused']) . ' refused, ' . count($job['todo']) . ' to go.', $page);
}
if ($action === 'wazuh_link_by_hand') {
    // RivetCore rc.91: an administrator picks the agent of a computer, the way out when a restore or a confirmation is refused. Core checks and audits it.
    // The permission comes first: nothing is said about a computer to anyone who may not link it.
    if (empty($session_is_admin) || !rivetSecIsSuperAdmin($mysqli, $ctx['uid'])) {
        rivetRmmAutoDone(['ok' => false, 'status' => 403, 'error' => 'Only an administrator links computers.'], '', $ret);
    }
    $dev = rivetRmmAutoInt('device_id') ?? 0;
    if (preg_match('/^(\d+):(\d+)$/D', rivetRmmAutoStr('computer', 40), $pick) === 1) {
        [$client, $dev] = [(int) $pick[1], (int) $pick[2]];
    }
    $agent = rivetRmmAutoStr('agent_id', 20);
    if ($client < 1 || $dev < 1 || preg_match('/^\d{1,10}$/D', $agent) !== 1) {
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Choose a computer and give the agent id as a number.'], '', $ret);
    }
    $agent = str_pad($agent, 3, '0', STR_PAD_LEFT);   // Wazuh ids have at least three digits
    if (rivetSecWazuhLinked($ctx, $client, $dev)) {
        rivetRmmAutoDone(['ok' => false, 'status' => 409, 'error' => 'This computer is already linked. Unlink it first.'], '', $ret);
    }
    $r = rivetSecApi($ctx, 'POST', ['wazuh', 'devices', $dev, 'link'], [], ['client_id' => $client, 'agent_id' => $agent]);
    $said = 'Linked to Wazuh agent ' . $agent;
    if ($r['ok']) {
        // Say what that agent is, so a wrong id is noticed at once.
        $list = rivetSecApi($ctx, 'GET', ['wazuh', 'agents'], ['client_id' => (string) $client]);
        foreach ($list['ok'] ? (array) ($list['data']['items'] ?? []) : [] as $a) {
            if ((string) ($a['id'] ?? '') === $agent) {
                $said .= ': ' . (string) $a['name'] . ' (' . ((string) ($a['ip'] ?? '') !== '' ? (string) $a['ip'] : 'no address') . ')';
            }
        }
    }
    rivetRmmAutoDone($r, $said . '. If that is not this computer, unlink it under Managed agents. Findings arrive with the next sync.', $ret);
}
if ($action === 'wazuh_accept_rebuild') {
    $r = rivetSecApi($ctx, 'POST', ['wazuh', 'accept_rebuild'], [], ['client_id' => $client]);
    rivetRmmAutoDone($r, 'Accepted. ' . (int) ($r['data']['adopted'] ?? 0) . ' links taken over, ' . (int) ($r['data']['waiting'] ?? 0) . ' waiting under Hidden links. Sync now to import again.', $ret);
}
if ($action === 'wazuh_unlink') {
    $dev = rivetRmmAutoInt('device_id') ?? 0;
    $r = rivetSecApi($ctx, 'POST', ['wazuh', 'devices', $dev, 'unlink'], [], ['client_id' => $client]);
    rivetRmmAutoDone($r, 'Unlinked. An administrator can link them again under Administration > Security connections, To confirm.', $ret);
}
// Company-wide connection (RivetCore rc.88): scope=global, no client. Only a super administrator may touch it; Core checks the same rule again.
$global = rivetRmmAutoStr('scope', 10) === 'global';
if ($global) {
    $client = 0;
}
if (($client < 1 && !$global) || $provider !== 'wazuh') {
    rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Choose a client first.'], '', $ret);
}
$segments = ['security_integrations', $provider];
$scopeQuery = rivetSecScopeQuery($client);
// Connection settings (URL, credentials, CA, test, remove) are Administration settings: administrators only, on top of Core's own checks (the switch, the client scope, security.manage / wazuh.manager.edit).
if (empty($session_is_admin)) {
    rivetRmmAutoDone(['ok' => false, 'status' => 403, 'error' => 'Connections are set up by an administrator under Administration > Endpoint agent > Security module.'], '', $ret);
}
if ($global && !rivetSecIsSuperAdmin($mysqli, $ctx['uid'])) {
    rivetRmmAutoDone(['ok' => false, 'status' => 403, 'error' => 'The company-wide connection can only be changed by a super administrator.'], '', $ret);
}

switch ($action) {
    case 'save_integration':
        $schema = rivetRmmModule($mysqli)->securityProviders()->get($provider)?->configSchema();
        if ($schema === null) {
            rivetRmmAutoDone(['ok' => false, 'status' => 404, 'error' => 'That provider is not available.'], '', $ret);
        }
        $cur = rivetSecApi($ctx, 'GET', $segments, $scopeQuery);
        $exists = $cur['ok'];
        if (!$exists && $cur['status'] !== 404) {
            rivetRmmAutoDone($cur, '', $ret);
        }
        $super = rivetSecIsSuperAdmin($mysqli, $ctx['uid']);
        $old = $exists && is_array($cur['data']['settings'] ?? null) ? $cur['data']['settings'] : [];
        $settings = [];
        $secrets = [];
        foreach ($schema as $name => $f) {
            if (!empty($f['secret'])) {
                $val = $_POST['secret_' . $name] ?? '';
                $val = is_string($val) ? mb_substr($val, 0, 1024) : '';
                if (!empty($_POST['clear_' . $name])) {
                    $secrets[$name] = '';   // an empty value removes the stored one
                } elseif ($val !== '') {
                    $secrets[$name] = $val;
                }
                continue;
            }
            if ($name === 'allowed_networks' && !$super) {
                if (isset($old[$name])) {
                    $settings[$name] = $old[$name];   // unchanged: only a super administrator may change it
                }
                continue;
            }
            $raw = $_POST[$name] ?? '';
            $raw = is_string($raw) ? $raw : '';
            if (($f['type'] ?? 'string') === 'list') {
                $items = array_values(array_filter(array_map('trim', preg_split('/\R/', mb_substr($raw, 0, 4000)) ?: []), static fn (string $x): bool => $x !== ''));
                if ($items !== []) {
                    $settings[$name] = array_slice($items, 0, 50);
                }
            } else {
                $v = trim(mb_substr($raw, 0, $name === 'ca_pem' ? 16000 : 2048));
                if ($v !== '') {
                    $settings[$name] = $v;
                }
            }
        }
        $body = ($global ? [] : ['client_id' => $client]) + ['enabled' => !empty($_POST['enabled']), 'settings' => $settings];
        if ($secrets !== []) {
            $body['secrets'] = $secrets;
        }
        if ($exists) {
            $r = rivetSecApi($ctx, 'PUT', $segments, $global ? $scopeQuery : [], $body);
        } else {
            $r = rivetSecApi($ctx, 'POST', ['security_integrations'], $global ? $scopeQuery : [], $body + ['provider' => $provider]);
        }
        if (!$r['ok'] && !empty($r['data']['problems']) && is_array($r['data']['problems'])) {
            $r['error'] = 'The settings are not valid: ' . implode(' ', array_map('strval', array_slice($r['data']['problems'], 0, 5)));
        }
        rivetRmmAutoDone($r, $exists ? 'Connection saved.' : 'Connected. Use Test connection to check it.', $ret);

    case 'delete_integration':
        $r = rivetSecApi($ctx, 'DELETE', $segments, $scopeQuery);
        rivetRmmAutoDone($r, 'Connection removed.', $ret);

    case 'test_integration':
        $r = rivetSecApi($ctx, 'POST', array_merge($segments, ['test']), $global ? $scopeQuery : [], $global ? [] : ['client_id' => $client]);
        $st = (string) ($r['data']['status'] ?? '');
        $msg = $st === 'ok' ? 'The manager answered and looks healthy.' : ('The manager reports: ' . ($st !== '' ? $st : 'no answer') . ((string) ($r['data']['message'] ?? '') !== '' ? ' (' . (string) $r['data']['message'] . ')' : '') . '.');
        // A connection that answers but is not healthy is information, not a failed request.
        rivetRmmAutoDone($r, $msg, $ret);

    default:
        rivetRmmAutoDone(['ok' => false, 'status' => 422, 'error' => 'Unknown action.'], '', $ret);
}
