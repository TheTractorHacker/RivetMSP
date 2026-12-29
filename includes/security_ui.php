<?php
/*
 * Security module pages (RivetCore rc.86): the shared pieces. Every read and every write goes through RivetCore's technician API as the signed-in user
 * (rivetRmmAutoApi), which applies the switch, device view, client scope and the Security ability in that order, so a page never decides access itself.
 * Secrets are write-only: a page shows "set" and a Replace box, never a value.
 */

require_once __DIR__ . '/rmm_automation.php';
require_once __DIR__ . '/rmm_patch_ui.php';

/**
 * The first thing a Security page does (after inc_all.php and enforceUserPermission('module_rmm')): module and switch on, the user may view devices. Returns the page
 * context or null after printing the notice (the caller then closes the shell and returns).
 *
 * @return array{uid:int,name:string,csrf:string,perm:array<string,bool>,mysqli:\mysqli}|null
 */
function rivetSecPage(\mysqli $mysqli, int $userId, string $userName, string $feature): ?array
{
    return rivetRmmAutoPage($mysqli, $feature, $userId, $userName);
}

/**
 * One call into Core's Security routes, safe to render from: a database without the Security migrations answers as a plain sentence, never an exception.
 *
 * @param list<string|int> $segments
 * @param array<string,string> $query
 * @param array<string,mixed>|null $body
 * @return array{status:int,ok:bool,data:array<string,mixed>,error:string,code:string}
 */
function rivetSecApi(array $ctx, string $method, array $segments, array $query = [], ?array $body = null): array
{
    try {
        return rivetRmmAutoApi($ctx['mysqli'], $ctx['uid'], $ctx['name'], $method, $segments, $query, $body);
    } catch (\Throwable $e) {
        error_log('Security call failed: ' . get_class($e) . ': ' . $e->getMessage());

        return ['status' => 503, 'ok' => false, 'data' => [], 'error' => 'Security data is not available. Run Update Database (the Security tables come from RivetCore migrations 0066 to 0072).', 'code' => 'unavailable'];
    }
}

/** True when the user holds the super admin approval role (the only role that may change the networks a Wazuh manager may live in). */
function rivetSecIsSuperAdmin(\mysqli $mysqli, int $userId): bool
{
    return (new \RivetMSP\Core\Adapter\Security\SecurityRoles(rivetCoreDb($mysqli)))->roleOf($userId, 0) === 'super_admin';
}

/**
 * The client this page is about: the one in the query when the user may see it, else the first visible client.
 *
 * @return array{id:int,clients:array<int,string>}
 */
function rivetSecClient(array $ctx, array $get): array
{
    $clients = rivetRmmPatchClients($ctx['mysqli'], $ctx['uid']);
    $want = isset($get['client_id']) && is_string($get['client_id']) && ctype_digit($get['client_id']) ? (int) $get['client_id'] : 0;
    $id = isset($clients[$want]) ? $want : rivetSecDefaultClient($ctx['mysqli'], $clients);

    return ['id' => $id, 'clients' => $clients];
}

/**
 * The client a page opens on when none is chosen: the first client (by name) that has a security connection, else the first client with a name.
 * An unnamed client must never be the default: it opens an empty page and a blank selector.
 *
 * @param array<int,string> $clients
 */
function rivetSecDefaultClient(\mysqli $mysqli, array $clients): int
{
    if ($clients === []) {
        return 0;
    }
    $has = [];
    $r = mysqli_query($mysqli, 'SELECT DISTINCT client_id FROM security_integration WHERE enabled = 1');
    while ($r && ($row = mysqli_fetch_row($r))) {
        $has[(int) $row[0]] = true;
    }
    foreach ($clients as $id => $name) {
        if (isset($has[$id]) && trim($name) !== '') {
            return (int) $id;
        }
    }
    foreach ($clients as $id => $name) {
        if (trim($name) !== '') {
            return (int) $id;
        }
    }

    return (int) array_key_first($clients);
}

/** The query of a connection call: one client's own row, or (client 0) the company-wide one (RivetCore rc.88: scope=global). */
function rivetSecScopeQuery(int $clientId): array
{
    return $clientId === 0 ? ['scope' => 'global'] : ['client_id' => (string) $clientId];
}

/** A client chooser (a GET form back to the same page). */
function rivetSecClientPicker(string $page, array $clients, int $selected, bool $withAll = false, string $allLabel = 'All clients'): string
{
    if (count($clients) < 2 && !$withAll) {
        return $clients === [] ? '' : '<p class="text-muted small mb-3">Client: <strong>' . rmmH(trim((string) reset($clients)) !== '' ? (string) reset($clients) : 'Unnamed client') . '</strong></p>';
    }
    $o = '<form method="get" action="' . rmmH($page) . '" class="rmmx-client-picker"><label for="sec-client" class="mb-0">Client</label>'
        . '<select id="sec-client" name="client_id" class="form-select form-select-sm w-auto" data-sec-autosubmit>'
        . ($withAll ? '<option value="0"' . ($selected === 0 ? ' selected' : '') . '>' . rmmH($allLabel) . '</option>' : '');
    foreach ($clients as $id => $name) {
        $o .= '<option value="' . (int) $id . '"' . ($id === $selected ? ' selected' : '') . '>' . rmmH(trim($name) !== '' ? $name : 'Unnamed client #' . (int) $id) . '</option>';
    }

    return $o . '</select><noscript><button class="btn btn-sm btn-outline-secondary">Show</button></noscript></form>'
        . '<script nonce="' . rmmH($GLOBALS['csp_nonce'] ?? '') . '">document.querySelectorAll("[data-sec-autosubmit]").forEach(function(s){s.addEventListener("change",function(){s.form.submit();});});</script>';
}

/** The page title and its actions; the explanation opens from the "?" beside it, so the content starts near the top. */
function rivetSecPageHead(string $icon, string $title, string $intro = '', string $actionsHtml = ''): string
{
    $about = $intro === '' ? '' : '<details class="secx-about"><summary class="btn btn-sm btn-outline-secondary" title="About this page"><i class="fas fa-question" aria-hidden="true"></i><span class="visually-hidden">About this page</span></summary><div class="secx-about-pop">' . rmmH($intro) . '</div></details>';

    return rmmxHead($icon, $title, '', $actionsHtml . $about);
}

/** A finding's title for people: the tool's agent number is dropped (the computer has its own column). */
function rivetSecPlainTitle(string $title): string
{
    return (string) preg_replace('/\s*\(Wazuh agent [^)]*\)$/', '', $title);
}

/** The title cell: "4916 vulnerabilities (78 critical, 1364 high)" reads as the total with one chip per severity. */
function rivetSecTitleHtml(string $title): string
{
    $t = rivetSecPlainTitle($title);
    if (preg_match('/^(\d+ vulnerabilit(?:y|ies)) \(((?:\d+ (?:critical|high|medium|low)(?:, )?)+)\)$/', $t, $m) !== 1) {
        return rmmH($t);
    }
    $chips = '';
    foreach (explode(', ', $m[2]) as $part) {
        [$n, $sev] = explode(' ', $part);
        $chips .= '<span class="secx-count-chip"><i class="rmmx-sev-' . rmmH($sev) . '" aria-hidden="true"></i>' . (int) $n . ' ' . rmmH($sev) . '</span>';
    }

    return rmmH($m[1]) . '<span class="secx-count-chips">' . $chips . '</span>';
}

/** A read error as a red alert with an icon, one sentence (Core words the message; it never carries a stack or a URL). */
function rivetSecError(string $message): string
{
    return '<div class="alert alert-danger" role="alert"><i class="fas fa-exclamation-circle me-2" aria-hidden="true"></i>' . rmmH($message) . '</div>';
}

/** Health status as an icon-and-word pill. */
function rivetSecHealthPill(string $status): string
{
    return match ($status) {
        'ok' => rivetRmmUiPill('ok', 'Healthy'),
        'degraded' => rivetRmmUiPill('warn', 'Degraded'),
        'down' => rivetRmmUiPill('crit', 'Down'),
        default => rivetRmmUiPill('off', 'Unknown'),
    };
}

/**
 * Everything the Wazuh page needs for one client (Core decides access; a refusal comes back as a sentence).
 *
 * @return array{error:string,client_id:int,schema:array<string,array<string,mixed>>,integration:?array<string,mixed>,super:bool,ready:bool,note:string}
 */
function rivetSecWazuhView(array $ctx, int $clientId): array
{
    $vm = ['error' => '', 'client_id' => $clientId, 'schema' => [], 'integration' => null, 'super' => rivetSecIsSuperAdmin($ctx['mysqli'], $ctx['uid']), 'ready' => false, 'note' => '', 'inherited' => null];
    $provider = null;
    try {
        $provider = rivetRmmModule($ctx['mysqli'])->securityProviders()->get('wazuh');
    } catch (\Throwable $e) {
        error_log('Wazuh provider unavailable: ' . get_class($e));
    }
    if ($provider === null) {
        $vm['note'] = \RivetMSP\Core\Adapter\Security\SecurityEnvelope::available()
            ? 'The Wazuh provider is not available right now.'
            : 'Connections are stored sealed, and this install has no encryption key file yet, so Wazuh cannot be connected. An administrator creates the key file under Administration > Security > Encryption keys.';

        return $vm;
    }
    $vm['ready'] = true;
    $vm['schema'] = $provider->configSchema();
    if ($clientId < 0 || ($clientId === 0 && !$vm['super'])) {
        return $vm;
    }
    $r = rivetSecApi($ctx, 'GET', ['security_integrations', 'wazuh'], rivetSecScopeQuery($clientId));
    if ($r['ok']) {
        $vm['integration'] = $r['data'];
    } elseif ($r['status'] !== 404) {
        $vm['error'] = $r['error'] !== '' ? $r['error'] : 'Could not read the connection.';
    } elseif ($clientId > 0) {
        // No row of its own: say when the company-wide connection serves this client (Core rc.88, effective=1).
        $e = rivetSecApi($ctx, 'GET', ['security_integrations', 'wazuh'], ['client_id' => (string) $clientId, 'effective' => '1']);
        if ($e['ok'] && ($e['data']['scope'] ?? '') === 'global') {
            $vm['inherited'] = $e['data'];
        }
    }

    return $vm;
}

/** The latest health answer of Wazuh for one client, or (company-wide) for any client it serves: ['status','message','checked_at'] or null. */
function rivetSecWazuhLastHealth(\mysqli $mysqli, int $clientId): ?array
{
    $where = $clientId > 0 ? ' AND client_id = ' . $clientId : '';
    $r = @mysqli_query($mysqli, "SELECT status, message, checked_at FROM security_provider_health WHERE provider = 'wazuh'" . $where . ' ORDER BY checked_at DESC LIMIT 1');
    $row = $r ? mysqli_fetch_assoc($r) : null;

    return is_array($row) ? $row : null;
}

require_once __DIR__ . '/security_status.php';
require_once __DIR__ . '/security_wazuh_ui.php';
require_once __DIR__ . '/security_roles_guard.php';

/** Where the connection settings live (Administration > Endpoint agent > Security module). */
const RIVET_SEC_ADMIN_CONNECTIONS = '/admin/settings_security_connections.php';

/** The input of one connection field (secrets are password boxes that never hold a value). */
function rivetSecConnField(string $name, array $f, ?array $cur, array $settings, array $secretNames, bool $super, string $help): string
{
    $id = 'sec_f_' . $name;
    $req = !empty($f['required']) && $cur === null ? ' required' : '';
    $o = '<label class="form-label" for="' . rmmH($id) . '">' . rmmH((string) ($f['label'] ?? $name)) . (!empty($f['required']) ? ' <span class="text-danger" aria-hidden="true">*</span>' : '') . '</label>';
    if (!empty($f['secret'])) {
        $isSet = in_array($name, $secretNames, true);
        $o .= '<input type="password" class="form-control" id="' . rmmH($id) . '" name="secret_' . rmmH($name) . '" autocomplete="new-password" maxlength="1024"' . ($isSet ? '' : $req) . ' placeholder="' . ($isSet ? 'Set. Leave empty to keep it.' : 'Not set') . '">';
        if ($isSet) {
            $o .= '<div class="form-check mt-1"><input type="checkbox" class="form-check-input" id="' . rmmH($id) . '_clear" name="clear_' . rmmH($name) . '" value="1"><label class="form-check-label small" for="' . rmmH($id) . '_clear">Remove the stored value</label></div>';
        }
    } elseif (($f['type'] ?? 'string') === 'list') {
        $val = implode("\n", array_map('strval', is_array($settings[$name] ?? null) ? $settings[$name] : []));
        $locked = !$super;
        $o .= '<textarea class="form-control" rows="3" id="' . rmmH($id) . '" name="' . rmmH($name) . '"' . ($locked ? ' readonly' : '') . ' placeholder="10.0.0.0/24">' . rmmH($val) . '</textarea>';
        $help .= ($locked ? ' Only a super administrator can change this.' : '');
    } elseif ($name === 'ca_pem') {
        $o .= '<textarea class="form-control font-monospace" rows="4" id="' . rmmH($id) . '" name="' . rmmH($name) . '" placeholder="-----BEGIN CERTIFICATE-----">' . rmmH((string) ($settings[$name] ?? '')) . '</textarea>';
    } else {
        $o .= '<input type="text" class="form-control" id="' . rmmH($id) . '" name="' . rmmH($name) . '" value="' . rmmH((string) ($settings[$name] ?? '')) . '" maxlength="2048"' . $req . '>';
    }

    return $o . ($help !== '' ? '<div class="form-text">' . rmmH(trim($help)) . '</div>' : '');
}

/** The connection form and its actions: the Administration page (administrators only; agent/post/security.php checks again). */
function rivetSecWazuhAdminPage(array $vm, array $ctx, array $clients): string
{
    $page = RIVET_SEC_ADMIN_CONNECTIONS;
    $global = $vm['client_id'] === 0;
    $cur = $vm['integration'];
    $inh = $cur === null && is_array($vm['inherited']) ? $vm['inherited'] : null;
    $o = rivetSecPageHead('shield-alt', 'Security connections: Wazuh', 'Connect Wazuh once for every client, or give a client its own manager. Rivet reads the manager\'s health, agents and findings; it does not copy the Wazuh index and changes nothing on the manager except groups.');
    $o .= rivetSecClientPicker($page, $clients, $vm['client_id'], $vm['super'], 'Company-wide (default)');
    if ($vm['note'] !== '') {
        return $o . '<div class="alert alert-warning" role="alert">' . rmmH($vm['note']) . '</div>';
    }
    if ($vm['client_id'] < 0 || ($vm['client_id'] === 0 && !$vm['super'])) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    if ($vm['error'] !== '') {
        return $o . rivetSecError($vm['error']);
    }
    $return = $page . '?client_id=' . $vm['client_id'];
    $settings = is_array($cur['settings'] ?? null) ? $cur['settings'] : [];
    $secretNames = is_array($cur['secret_names'] ?? null) ? $cur['secret_names'] : [];
    $who = $global ? 'every client without its own' : rmmH($ctx['client_name'] ?? ($clients[$vm['client_id']] ?? 'this client'));
    $scopeField = $global ? ['scope' => 'global'] : [];

    // ---- status summary
    $connTone = $cur === null ? ($inh !== null ? 'info' : 'neutral') : (!empty($cur['enabled']) ? 'ok' : 'warn');
    $connWord = $cur === null ? ($inh !== null ? 'Company-wide' : 'Not connected') : (!empty($cur['enabled']) ? 'Enabled' : 'Disabled');
    if ($global && $vm['super']) {
        $o .= rivetSecHoldWarning($ctx, rivetSecWazuhState($ctx, 0), $return, 'company-wide connection');
    } elseif (!$global && $inh === null) {
        $o .= rivetSecHoldWarning($ctx, rivetSecWazuhState($ctx, $vm['client_id']), $return);
    }
    $now = rivetSecWazuhStatus($ctx['mysqli'], $vm['client_id']);
    $healthTone = ['ok' => 'ok', 'warn' => 'warn', 'down' => 'danger', 'off' => 'warn'][$now['state']] ?? 'neutral';
    $o .= '<div class="rmmx-text-kpis">' . rmmxKpiGrid([
        ['icon' => $global ? 'fa-globe' : 'fa-building', 'label' => 'Scope', 'value' => $global ? 'Company-wide' : 'This client', 'sub' => $global ? 'Serves every client without its own' : 'Replaces the company-wide connection', 'tone' => 'info'],
        ['icon' => 'fa-plug', 'label' => 'Connection', 'value' => $connWord, 'sub' => $cur === null && $inh === null ? 'Fill in step 1 to connect' : ($inh !== null ? 'This client has no connection of its own' : (string) ($settings['manager_url'] ?? '')), 'tone' => $connTone],
        ['icon' => 'fa-heartbeat', 'label' => 'Status', 'value' => $now['label'], 'sub' => trim($now['reason'] . ($now['checked_at'] !== null ? ' Checked ' . $now['checked_at'] . ' UTC.' : '')), 'tone' => $healthTone],
    ]) . '</div>';
    $why = $now['state'] === 'none' ? [] : rivetSecSchedulerBlockers($ctx['mysqli']);
    if ($why !== []) {
        $o .= '<div class="alert alert-warning" role="status"><strong>Scheduled checks and syncs are not running.</strong><ul class="mb-0">' . implode('', array_map(static fn (string $w): string => '<li>' . rmmH($w) . '</li>', $why)) . '</ul></div>';
    }
    if ($global) {
        $o .= '<div class="alert alert-info" role="alert"><i class="fas fa-globe me-2" aria-hidden="true"></i>This one connection serves every client that has no Wazuh connection of its own. A client\'s own connection (even a disabled one) always wins, so a client can opt out. Only a super administrator can change it.</div>';
    } elseif ($inh !== null) {
        $o .= '<div class="alert alert-info" role="alert"><i class="fas fa-globe me-2" aria-hidden="true"></i>This client has no connection of its own: it uses the company-wide Wazuh connection' . (empty($inh['enabled']) ? ' (currently disabled)' : '') . '. Save a connection below to give it its own manager instead.' . ($vm['super'] ? ' <a href="' . $page . '?client_id=0">Open the company-wide connection</a>.' : '') . '</div>';
    }

    // ---- the form, in four steps
    $help = [
        'manager_url' => 'The Wazuh server API, usually https://host:55000. Wazuh 5.0.0 or newer is required.',
        'api_user' => 'An API user with read access (and group edit only if Rivet should manage groups).',
        'api_password' => 'Stored sealed; never shown again.',
        'indexer_url' => 'Optional. Needed for findings (vulnerabilities and alerts). Usually https://host:9200.',
        'indexer_user' => 'A read-only indexer user.',
        'indexer_password' => 'Stored sealed; never shown again.',
        'dashboard_url' => 'Optional. Adds "Open in Wazuh" links.',
        'dashboard_link_template' => 'Optional. Placeholders: {agent_id}, {kind}.',
        'ca_pem' => 'Paste the manager\'s CA certificate if it is not signed by a public CA. Empty uses the system store. TLS is always verified.',
        'allowed_networks' => 'One per line. An internal manager must sit inside one of these; loopback, link-local and cloud-metadata addresses are never allowed.',
    ];
    $steps = [
        ['1', 'Manager API', 'Where Rivet reaches the Wazuh manager.', ['manager_url', 'api_user', 'api_password']],
        ['2', 'Indexer (optional)', 'Findings come from the Wazuh indexer.', ['indexer_url', 'indexer_user', 'indexer_password']],
        ['3', 'Dashboard links (optional)', 'Lets a finding open in the Wazuh dashboard.', ['dashboard_url', 'dashboard_link_template']],
        ['4', 'Network and certificate', 'How the connection is allowed to leave this server.', ['ca_pem', 'allowed_networks']],
    ];
    $o .= '<form method="post" action="/agent/post/security.php" autocomplete="off">' . rivetRmmAutoHidden($ctx['csrf'], $return)
        . '<input type="hidden" name="action" value="save_integration"><input type="hidden" name="provider" value="wazuh"><input type="hidden" name="client_id" value="' . (int) $vm['client_id'] . '">' . ($global ? '<input type="hidden" name="scope" value="global">' : '');
    foreach ($steps as [$n, $title, $sub, $names]) {
        $o .= '<div class="card mb-3 rmmx-step"><div class="card-header"><span class="rmmx-step-n" aria-hidden="true">' . $n . '</span><div><h4 class="card-title mb-0">' . rmmH($title) . '</h4><div class="small text-muted">' . rmmH($sub) . '</div></div></div><div class="card-body"><div class="row g-3">';
        foreach ($names as $name) {
            if (!isset($vm['schema'][$name])) {
                continue;
            }
            $wide = in_array($name, ['ca_pem', 'allowed_networks'], true) ? 'col-md-6' : 'col-md-' . (count($names) === 3 ? '4' : '6');
            $o .= '<div class="' . $wide . '">' . rivetSecConnField($name, $vm['schema'][$name], $cur, $settings, $secretNames, $vm['super'], $help[$name] ?? '') . '</div>';
        }
        $o .= '</div></div></div>';
    }
    $o .= '<div class="card mb-3 rmmx-step"><div class="card-body d-flex flex-wrap align-items-center" style="gap:1rem"><div class="form-check form-switch mb-0"><input type="checkbox" class="form-check-input" id="sec_enabled" name="enabled" value="1"' . ($cur === null || !empty($cur['enabled']) ? ' checked' : '') . '><label class="form-check-label" for="sec_enabled">Connection enabled</label></div>'
        . '<button type="submit" class="btn btn-primary ms-auto"><i class="fas fa-save me-1" aria-hidden="true"></i>' . ($cur === null ? 'Connect' : 'Save changes') . '</button></div></div></form>';
    // ---- test and remove
    if ($cur !== null) {
        $o .= '<div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Test and remove</h4></div><div class="card-body"><p class="small text-muted mb-3">Test asks the manager for its health right now and shows the answer at the top of the page. ' . ($global ? 'The company-wide test goes through a client it serves.' : '') . '</p><div class="d-flex flex-wrap" style="gap:8px">'
            . rivetRmmAutoActionForm('security', 'test_integration', ['provider' => 'wazuh', 'client_id' => $vm['client_id']] + $scopeField, $ctx['csrf'], $return, '<i class="fas fa-plug me-1" aria-hidden="true"></i>Test connection', 'btn btn-outline-primary', '', 'Asks the manager for its health now')
            . rivetRmmAutoActionForm('security', 'delete_integration', ['provider' => 'wazuh', 'client_id' => $vm['client_id']] + $scopeField, $ctx['csrf'], $return, '<i class="fas fa-trash me-1" aria-hidden="true"></i>Remove connection', 'btn btn-outline-danger', $global ? 'Remove the company-wide Wazuh connection? Stored passwords are deleted. Clients with no connection of their own lose their Wazuh data feed; linked agents and findings stay.' : 'Remove this client\'s Wazuh connection? Stored passwords are deleted. Linked agents and findings stay.')
            . '</div></div></div>' . rivetRmmAutoConfirmModal();
    }

    return $o;
}


/** The Security > Wazuh tab: read-only status of this client's connection. Setting it up is an Administration task. */
function rivetSecWazuhPage(array $vm, array $ctx, array $clients): string
{
    $page = '/agent/security_wazuh.php';
    $o = rivetSecPageHead('shield-alt', 'Wazuh', 'Each client brings its own Wazuh manager. This page shows the state of the connection; Rivet reads its health, agents and findings and does not copy the Wazuh index.');
    $o .= rivetSecClientPicker($page, $clients, $vm['client_id'], count($clients) > 1);
    if ($vm['note'] !== '') {
        return $o . '<div class="alert alert-warning" role="alert">' . rmmH($vm['note']) . '</div>';
    }
    if ($vm['client_id'] === 0 && count($clients) > 1) {
        return $o . rivetSecWazuhAllPage($ctx, $clients) . rivetRmmAutoConfirmModal();
    }
    if ($vm['client_id'] < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    if ($vm['error'] !== '') {
        return $o . rivetSecError($vm['error']);
    }
    $own = $vm['integration'];
    $return = $page . '?client_id=' . $vm['client_id'];
    $sync = rivetSecWazuhState($ctx, $vm['client_id']);
    $o .= rivetSecHoldWarning($ctx, $sync, $return) . rivetSecWazuhStatusBox($ctx['mysqli'], $vm['client_id']);
    $cur = $own ?? $vm['inherited'];   // a client without its own row uses the company-wide connection (RivetCore rc.88)
    $shared = $own === null && $cur !== null;
    $isAdmin = !empty($GLOBALS['session_is_admin']);
    $adminLink = $isAdmin ? '<a class="btn btn-primary" href="' . RIVET_SEC_ADMIN_CONNECTIONS . '?client_id=' . ($shared && $vm['super'] ? 0 : $vm['client_id']) . '"><i class="fas fa-cog me-1" aria-hidden="true"></i>' . ($cur === null ? 'Set up in Administration' : 'Edit in Administration') . '</a>' : '';
    if ($cur === null) {
        return $o . rmmxEmpty('plug', 'Not connected', $isAdmin ? 'This client is not connected to a Wazuh manager yet.' : 'This client is not connected to a Wazuh manager yet. An administrator sets connections up under Administration > Endpoint agent > Security module.', $adminLink);
    }
    $settings = is_array($cur['settings'] ?? null) ? $cur['settings'] : [];
    $live = 'FROM endpoint_agent_devices d WHERE d.client_id = ' . (int) $vm['client_id'] . " AND d.revoked_at IS NULL AND d.retired_at IS NULL AND d.link_state <> 'panel'";
    $n = mysqli_query($ctx['mysqli'], 'SELECT COUNT(*), COALESCE(SUM(EXISTS (SELECT 1 FROM security_wazuh_link l WHERE l.client_id = d.client_id AND l.device_id = d.device_id AND l.suspended_at IS NULL AND l.missing_count = 0)), 0) ' . $live);
    [$computers, $matched] = $n ? mysqli_fetch_row($n) : [0, 0];
    // Test uses the Administration handler's rule: an administrator, and a super administrator for the company-wide connection.
    $test = $isAdmin && (!$shared || $vm['super']) ? rivetRmmAutoActionForm('security', 'test_integration', ['provider' => 'wazuh', 'client_id' => $shared ? 0 : $vm['client_id']] + ($shared ? ['scope' => 'global'] : []), $ctx['csrf'], $page . '?client_id=' . $vm['client_id'],
        '<i class="fas fa-plug me-1" aria-hidden="true"></i>Test connection', 'btn btn-outline-primary me-2', '', 'Asks the manager for its health now') : '';
    $o .= '<div class="card mb-3"><div class="card-header d-flex align-items-center"><h4 class="card-title mb-0 me-auto">' . ($shared ? 'Company-wide connection' : 'Connection for ' . rmmH((string) ($clients[$vm['client_id']] ?? 'this client'))) . '</h4>'
        . '</div><div class="card-body">'
        . ($shared ? '<p class="small text-muted">This client has no connection of its own, so it uses the company-wide one.</p>' : '')
        // Core gives the company-wide connection's address and user to administrators only: it serves every client
        . '<dl class="row mb-3">' . ($settings === [] ? '' : '<dt class="col-sm-3">Manager</dt><dd class="col-sm-9">' . rmmH((string) ($settings['manager_url'] ?? '-')) . '</dd>'
        . '<dt class="col-sm-3">API user</dt><dd class="col-sm-9">' . rmmH((string) ($settings['api_user'] ?? '-')) . '</dd>')
        . '<dt class="col-sm-3">Computers matched</dt><dd class="col-sm-9">' . (int) $matched . ' of ' . (int) $computers . '</dd></dl>'
        . ($adminLink !== '' ? $test . $adminLink : '<p class="small text-muted mb-0">Changing or testing the connection is done by an administrator under Administration > Endpoint agent > Security module.</p>')
        . '</div></div>';
    $o .= rivetSecWazuhSyncCard($ctx, $vm['client_id'], $sync, rivetSecCan($ctx, 'security.manage', $vm['client_id']), $return) . rivetRmmAutoConfirmModal();

    return $o;
}

// ---------------------------------------------------------------- Overview, Findings, Threats

/** Severity (critical, high, medium, low, info) as an icon-and-word pill. */
function rivetSecSevPill(string $sev): string
{
    return match ($sev) {
        'critical' => rivetRmmUiPill('crit', 'Critical'),
        'high' => '<span class="badge rmmx-pill-sev-high"><i class="fas fa-exclamation-circle me-1" aria-hidden="true"></i>High</span>',
        'medium' => '<span class="badge rmmx-pill-sev-medium"><i class="fas fa-exclamation-triangle me-1" aria-hidden="true"></i>Medium</span>',
        'low' => rivetRmmUiPill('info', 'Low'),
        default => rivetRmmUiPill('off', ucfirst($sev !== '' ? $sev : 'info')),
    };
}

/** A finding's status as a pill. */
function rivetSecStatusPill(string $status): string
{
    return match ($status) {
        'open' => rivetRmmUiPill('warn', 'Open'),
        'acknowledged' => rivetRmmUiPill('info', 'Acknowledged'),
        'resolved' => rivetRmmUiPill('ok', 'Resolved'),
        'ignored' => rivetRmmUiPill('off', 'Ignored'),
        default => rivetRmmUiPill('off', ucfirst($status)),
    };
}

/**
 * Host name and asset page for device ids that Core already returned for this user (so no scope decision is made here).
 *
 * @param list<int> $ids
 * @return array<int,array{hostname:string,asset_id:int}>
 */
function rivetSecDevices(\mysqli $mysqli, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
    if ($ids === []) {
        return [];
    }
    $out = [];
    $r = mysqli_query($mysqli, 'SELECT device_id, hostname, asset_id FROM endpoint_agent_devices WHERE device_id IN (' . implode(',', array_slice($ids, 0, 500)) . ')' . clientScopeSql('client_id', true));   // a computer since moved to another client is not named
    while ($r && ($row = mysqli_fetch_assoc($r))) {
        $out[(int) $row['device_id']] = ['hostname' => (string) $row['hostname'], 'asset_id' => (int) $row['asset_id']];
    }

    return $out;
}

/** A device name, linked to its asset page when it has one. */
function rivetSecDeviceLink(array $devices, int $deviceId): string
{
    $d = $devices[$deviceId] ?? null;
    if ($d === null) {
        return $deviceId > 0 ? '<span class="text-muted">Device ' . $deviceId . '</span>' : '<span class="text-muted">-</span>';
    }
    $name = rmmH($d['hostname'] !== '' ? $d['hostname'] : 'Device ' . $deviceId);

    return $d['asset_id'] > 0 ? '<a href="/agent/asset_details.php?asset_id=' . $d['asset_id'] . '">' . $name . '</a>' : $name;
}

/** UI hint only (Core decides again on every action): may this user change security data of this client? */
function rivetSecCan(array $ctx, string $ability, int $clientId): bool
{
    require_once __DIR__ . '/nav_manifest.php';

    return rivetNavSecurityPolicy()->can($ctx['uid'], $ability, 'client', $clientId);
}

/** A drawer body: label/value pairs (values are trusted HTML; empty ones are left out). @param array<string,string> $pairs */
function rivetSecDl(array $pairs): string
{
    $h = '';
    foreach ($pairs as $k => $v) {
        if ($v !== '' && $v !== null) {
            $h .= '<dt>' . rmmH($k) . '</dt><dd>' . $v . '</dd>';
        }
    }

    return '<dl>' . $h . '</dl>';
}

/** Every other scalar field of an API row as label/value pairs (so the drawer shows the whole record, not only what the table has room for). @param list<string> $skip */
function rivetSecExtraFields(array $x, array $skip = []): string
{
    $pairs = [];
    foreach ($x as $k => $v) {
        if (in_array($k, $skip, true) || is_array($v) || $v === null || $v === '' || $v === false) {
            continue;
        }
        $pairs[ucfirst(str_replace('_', ' ', (string) $k))] = rmmH(is_bool($v) ? 'yes' : mb_substr((string) $v, 0, 2000));
    }

    return $pairs === [] ? '' : '<h3 class="h6 mt-3">All fields</h3>' . rivetSecDl($pairs);
}

/** A link on the finding to the provider's own console, only when it is a plain web address. */
function rivetSecRefLink(string $ref): string
{
    return preg_match('#^https://[^\s"<>]+$#', $ref) === 1 ? ' <a href="' . rmmH($ref) . '" target="_blank" rel="noopener noreferrer" title="Open in the provider\'s console"><i class="fas fa-external-link-alt small" aria-hidden="true"></i><span class="visually-hidden">Open in console</span></a>' : '';
}

/**
 * The Overview: one read of Core's dashboard (no network call to any provider), for one client or for every client the user may see.
 *
 * @return array{error:string,client_id:int,data:array<string,mixed>}
 */
function rivetSecOverviewView(array $ctx, array $get, array $clients): array
{
    $want = isset($get['client_id']) && is_string($get['client_id']) && ctype_digit($get['client_id']) ? (int) $get['client_id'] : 0;
    $cid = isset($clients[$want]) ? $want : 0;
    $r = rivetSecApi($ctx, 'GET', ['security'], $cid > 0 ? ['client_id' => (string) $cid] : []);

    return ['error' => $r['ok'] ? '' : ($r['error'] !== '' ? $r['error'] : 'The overview could not be read.'), 'client_id' => $cid, 'data' => $r['ok'] ? $r['data'] : []];
}

function rivetSecAge(?int $seconds): string
{
    if ($seconds === null) {
        return '-';
    }

    return $seconds < 3600 ? intdiv($seconds, 60) . ' min' : ($seconds < 172800 ? intdiv($seconds, 3600) . ' h' : intdiv($seconds, 86400) . ' d');
}

/** "Last ClamAV status pass": when RivetCore's scheduled status read last ran (security_job_run 'clamav_status'); nothing while ClamAV is off or it never ran. */
function rivetSecStatusPassNote(\mysqli $mysqli): string
{
    if (!rivetRmmFeatureOn('clamav', $mysqli)) {
        return '';
    }
    $r = @mysqli_query($mysqli, "SELECT last_run_at FROM security_job_run WHERE name = 'clamav_status' LIMIT 1");
    $row = $r ? mysqli_fetch_row($r) : null;
    $when = is_array($row) && !empty($row[0]) ? rmmxWhen((string) $row[0]) : null;

    return '<p class="small text-muted mb-3"><i class="fas fa-sync me-1" aria-hidden="true"></i>Last ClamAV status pass: ' . ($when ?? 'not run yet (it runs with the cron housekeeping)') . '</p>';
}

/** Open findings by severity as one proportional bar with a legend (CSS only; an empty set says so). @param array<string,mixed> $sev */
function rivetSecSeverityBar(array $sev): string
{
    $levels = ['critical' => ['Critical', 'rmmx-sev-critical'], 'high' => ['High', 'rmmx-sev-high'], 'medium' => ['Medium', 'rmmx-sev-medium'], 'low' => ['Low', 'rmmx-sev-low']];
    $total = 0;
    foreach ($levels as $k => $_) {
        $total += max(0, (int) ($sev[$k] ?? 0));
    }
    $o = '<div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Open findings by severity</h4></div><div class="card-body">';
    if ($total === 0) {
        return $o . '<div class="text-muted"><i class="fas fa-check-circle text-success me-2" aria-hidden="true"></i>No open findings.</div></div></div>';
    }
    $bar = '';
    $legend = '';
    foreach ($levels as $k => [$label, $cls]) {
        $n = max(0, (int) ($sev[$k] ?? 0));
        if ($n > 0) {
            $bar .= '<span class="' . $cls . '" style="width:' . round($n * 100 / $total, 2) . '%" title="' . rmmH($label . ': ' . $n) . '"></span>';
        }
        $legend .= '<span class="rmmx-sev-key"><i class="' . $cls . '" aria-hidden="true"></i>' . rmmH($label) . ' <strong>' . $n . '</strong></span>';
    }

    return $o . '<div class="rmmx-sev-bar" role="img" aria-label="Open findings by severity">' . $bar . '</div><div class="rmmx-sev-legend">' . $legend . '</div></div></div>';
}

/**
 * Wazuh connections the health check has not reached yet (so Core's overview does not list them): a client's own one, or the company-wide one for a client it serves.
 *
 * @param list<int> $clientIds only clients the person may see
 * @param list<array<string,mixed>> $listed what Core already lists
 * @return list<array{client_id:int,provider:string,enabled:bool,status:string,checked_at:null,message:string}>
 */
function rivetSecUncheckedConnections(\mysqli $mysqli, array $clientIds, array $listed): array
{
    $have = [];
    foreach ($listed as $p) {
        if (($p['provider'] ?? '') === 'wazuh') {
            $have[(int) $p['client_id']] = true;
        }
    }
    $ids = implode(',', array_filter(array_map('intval', $clientIds)));
    if ($ids === '') {
        return [];
    }
    $r = @mysqli_query($mysqli, "SELECT c.client_id, COALESCE(o.enabled, g.enabled) AS enabled FROM clients c
        LEFT JOIN security_integration o ON o.provider = 'wazuh' AND o.client_id = c.client_id
        LEFT JOIN security_integration g ON g.provider = 'wazuh' AND g.client_id = 0
        WHERE c.client_id IN ($ids) AND (o.client_id IS NOT NULL OR (g.client_id IS NOT NULL
            AND EXISTS (SELECT 1 FROM endpoint_agent_devices d WHERE d.client_id = c.client_id AND d.revoked_at IS NULL AND d.retired_at IS NULL)))
        ORDER BY c.client_id");
    $out = [];
    while ($r && ($x = mysqli_fetch_assoc($r))) {
        if (!isset($have[(int) $x['client_id']])) {
            $out[] = ['client_id' => (int) $x['client_id'], 'provider' => 'wazuh', 'enabled' => (bool) $x['enabled'], 'status' => 'unknown', 'checked_at' => null, 'message' => ''];
        }
    }

    return $out;
}

function rivetSecOverviewPage(array $vm, array $ctx, array $clients): string
{
    $page = '/agent/security.php';
    $o = rivetSecPageHead('shield-alt', 'Security overview', 'How the security tools on your endpoints are doing: connections, coverage, open findings and stale signatures. Read from what the tools last reported; nothing here calls a provider.');
    $o .= rivetSecClientPicker($page, $clients, $vm['client_id'], true);
    if ($vm['error'] !== '') {
        return $o . rivetSecError($vm['error']);
    }
    $d = $vm['data'];
    $ps = is_array($d['provider_summary'] ?? null) ? $d['provider_summary'] : [];
    $cov = is_array($d['coverage'] ?? null) ? $d['coverage'] : [];
    $fin = is_array($d['findings'] ?? null) ? $d['findings'] : [];
    $sev = is_array($fin['by_severity'] ?? null) ? $fin['by_severity'] : [];
    $stale = is_array($d['stale'] ?? null) ? $d['stale'] : [];
    $providers = is_array($d['providers'] ?? null) ? $d['providers'] : [];
    $scope = $vm['client_id'] > 0 ? [$vm['client_id']] : array_keys($clients);
    $clam = rivetSecClamavCounts(rivetSecClamavComputers($ctx['mysqli'], $scope));
    $unchecked = rivetSecUncheckedConnections($ctx['mysqli'], $scope, $providers);
    $providers = array_merge($providers, $unchecked);
    if ($providers === [] && (int) ($cov['devices_covered'] ?? 0) === 0 && $clam['missing'] === 0 && (int) ($fin['open_total'] ?? 0) === 0) {
        return $o . rmmxEmpty('shield-alt', 'Nothing connected yet', 'Connect a client to Wazuh, or switch on ClamAV, and the first results appear here.',
            '<a class="btn btn-primary" href="/agent/security_wazuh.php' . ($vm['client_id'] > 0 ? '?client_id=' . $vm['client_id'] : '') . '">Open Wazuh</a>');
    }
    $down = (int) ($ps['down'] ?? 0) + (int) ($ps['degraded'] ?? 0) + count(array_filter($unchecked, static fn (array $p): bool => $p['enabled']));
    $pct = $cov['percent'] ?? null;
    // green only when every connection is healthy: red when one is down, orange when one is degraded, grey while some have not answered yet
    $healthy = (int) ($ps['ok'] ?? 0);
    $tone = (int) ($ps['down'] ?? 0) > 0 ? 'danger' : ((int) ($ps['degraded'] ?? 0) > 0 ? 'warn' : ($providers !== [] && $healthy === count($providers) ? 'ok' : 'neutral'));
    $o .= rmmxKpiGrid([
        ['icon' => 'fa-plug', 'value' => $healthy . '/' . count($providers), 'label' => 'Connections healthy', 'tone' => $tone, 'sub' => $down > 0 ? $down . ($down === 1 ? ' needs attention' : ' need attention') : ''],
        ['icon' => 'fa-desktop', 'value' => $pct === null ? '-' : rtrim(rtrim(number_format((float) $pct, 1), '0'), '.') . '%', 'label' => 'Devices covered', 'tone' => 'neutral',
            'sub' => (int) ($cov['devices_covered'] ?? 0) . ' of ' . (int) ($cov['devices_total'] ?? 0)],
        ['icon' => 'fa-bug', 'value' => (string) (int) ($sev['critical'] ?? 0), 'label' => 'Critical findings', 'tone' => (int) ($sev['critical'] ?? 0) > 0 ? 'danger' : 'neutral', 'sub' => (int) ($sev['high'] ?? 0) . ' high'],
        ['icon' => 'fa-clipboard-list', 'value' => (string) (int) ($fin['open_total'] ?? 0), 'label' => 'Open findings', 'tone' => 'neutral'],
        ['icon' => 'fa-hourglass-half', 'value' => (string) (int) ($stale['signatures_count'] ?? 0), 'label' => 'Stale signatures', 'tone' => (int) ($stale['signatures_count'] ?? 0) > 0 ? 'warn' : 'neutral',
            'sub' => (int) ($stale['rules_count'] ?? 0) . ' stale rule sets'],
    ]);
    $o .= rivetSecClamavLine($clam);
    $wz = is_array($cov['providers']['wazuh'] ?? null) ? $cov['providers']['wazuh'] : null;
    $counts = [];
    foreach (['installed_ok' => 'working', 'installed_problem' => 'with a problem', 'not_installed' => 'not installed', 'never_checked' => 'never checked', 'unsupported' => 'not supported'] as $k => $word) {
        if ($wz !== null && (int) ($wz[$k] ?? 0) > 0) {
            $counts[] = (int) $wz[$k] . ' ' . $word;
        }
    }
    if ($counts !== []) {
        $o .= '<p class="mb-3"><strong>Wazuh on computers:</strong> ' . implode(', ', $counts) . '.</p>';
    }
    $o .= rivetSecSeverityBar($sev);
    $why = array_filter($providers, static fn (array $p): bool => $p['provider'] === 'wazuh') !== [] ? rivetSecSchedulerBlockers($ctx['mysqli']) : [];
    if ($why !== []) {
        $o .= '<div class="alert alert-warning" role="status"><strong>Scheduled checks and syncs are not running.</strong><ul class="mb-0">' . implode('', array_map(static fn (string $w): string => '<li>' . rmmH($w) . '</li>', $why)) . '</ul></div>';
    }
    $held = [];
    foreach ($scope as $c) {
        $s = rivetSecWazuhState($ctx, (int) $c);
        $key = ($s['scope'] ?? '') === 'global' ? 0 : (int) $c;
        if (is_array($s['hold'] ?? null) && !isset($held[$key])) {
            $held[$key] = rivetSecHoldWarning($ctx, $s, $page . '?client_id=' . $vm['client_id'], $key === 0 ? 'company-wide connection' : (string) ($clients[$c] ?? 'Client #' . $c));
        }
    }
    $hidden = rivetSecHiddenWords(is_array($cov['hidden'] ?? null) ? $cov['hidden'] : []);
    if ($held !== []) {
        $o .= implode('', $held) . rivetRmmAutoConfirmModal();
    }
    if ($hidden !== '') {
        $o .= '<p class="alert alert-warning" role="status"><i class="fas fa-eye-slash me-1" aria-hidden="true"></i>' . rmmH($hidden) . '</p>';
    }
    $o .= rivetSecStatusPassNote($ctx['mysqli']);
    $ids = [];
    foreach (['top_devices', 'recent_threats'] as $k) {
        foreach (is_array($d[$k] ?? null) ? $d[$k] : [] as $x) {
            $ids[] = (int) ($x['device_id'] ?? 0);
        }
    }
    foreach (['signatures', 'rules'] as $k) {
        foreach (is_array($stale[$k] ?? null) ? $stale[$k] : [] as $x) {
            $ids[] = (int) ($x['device_id'] ?? 0);
        }
    }
    $devices = rivetSecDevices($ctx['mysqli'], $ids);
    $cname = static fn (int $id): string => rmmH($clients[$id] ?? ('Client ' . $id));
    $card = static fn (string $title, string $body, string $actions = ''): string => '<div class="card mb-3"><div class="card-header d-flex align-items-center"><h4 class="card-title mb-0 me-auto">' . rmmH($title) . '</h4>' . $actions . '</div>' . $body . '</div>';
    $o .= rmmxTabCounts(['security_findings.php' => (int) ($fin['open_total'] ?? 0)]);
    $link = static fn (string $f): string => '/agent/' . $f . ($vm['client_id'] > 0 ? '?client_id=' . $vm['client_id'] : '');
    if ($providers !== []) {
        $rows = [];
        foreach ($providers as $p) {
            $st = (string) ($p['status'] ?? 'unknown');
            $msg = (string) ($p['message'] ?? '');
            $pill = rivetSecHealthPill($st);
            if ($p['provider'] === 'wazuh') {
                $now = rivetSecWazuhStatus($ctx['mysqli'], (int) $p['client_id']);
                [$pill, $st, $msg] = [rivetRmmUiPill($now['kind'], $now['label']), $now['label'], $now['reason']];
            }
            $rows[] = ['cells' => [$cname((int) $p['client_id']), rmmH(ucfirst((string) $p['provider'])) . (empty($p['enabled']) ? ' <span class="text-muted small">(disabled)</span>' : ''), $pill . (!empty($p['stale']) ? ' <span class="small text-muted">out of date</span>' : ''), rmmxWhen($p['checked_at'] ?? null), rmmH($msg)],
                'sort' => [$clients[(int) $p['client_id']] ?? '', (string) $p['provider'], $st, strtotime((string) ($p['checked_at'] ?? '')) ?: 0, $msg], 'filters' => ['state' => $st, 'tool' => (string) $p['provider']],
                'detail' => rivetSecDl(['Client' => $cname((int) $p['client_id']), 'Tool' => rmmH(rivetSecProvLabel((string) $p['provider'])), 'State' => $pill, 'Checked' => rmmxWhen($p['checked_at'] ?? null), 'Message' => rmmH($msg)])
                    . rivetSecExtraFields($p, ['client_id', 'provider', 'status', 'checked_at', 'message']), 'title' => ucfirst((string) $p['provider']) . ' - ' . ($clients[(int) $p['client_id']] ?? '')];
        }
        $o .= $card('Connections', '<div class="p-3">' . rmmxDataTable(['toolbar' => count($rows) > 5, 'stack' => true, 'id' => 'sec-conn', 'label' => 'connections', 'per_page' => 10, 'rows' => $rows, 'search' => 'Search connections...',
            'cols' => [['label' => 'Client', 'sort' => 'text'], ['label' => 'Provider', 'sort' => 'text'], ['label' => 'State', 'sort' => 'text'], ['label' => 'Checked', 'sort' => 'date', 'hide' => true], ['label' => 'Message', 'class' => 'rmmx-msg', 'hide' => true]],
            'filters' => [['key' => 'state', 'label' => 'State'], ['key' => 'tool', 'label' => 'Provider']]]) . '</div>');
    }
    $top = is_array($d['top_devices'] ?? null) ? $d['top_devices'] : [];
    if ($top !== []) {
        $rows = [];
        foreach ($top as $x) {
            $dn = $devices[(int) $x['device_id']]['hostname'] ?? '';
            $rows[] = ['cells' => [rivetSecDeviceLink($devices, (int) $x['device_id']), $cname((int) $x['client_id']), (int) $x['critical'], (int) $x['high'], (int) $x['medium'], (int) $x['low'], '<strong>' . (int) $x['open_total'] . '</strong>'],
                'sort' => [$dn, $clients[(int) $x['client_id']] ?? '', (int) $x['critical'], (int) $x['high'], (int) $x['medium'], (int) $x['low'], (int) $x['open_total']], 'filters' => ['client' => $clients[(int) $x['client_id']] ?? ''],
                'detail' => rivetSecDl(['Computer' => rivetSecDeviceLink($devices, (int) $x['device_id']), 'Client' => $cname((int) $x['client_id']), 'Critical' => (string) (int) $x['critical'], 'High' => (string) (int) $x['high'], 'Medium' => (string) (int) $x['medium'], 'Low' => (string) (int) $x['low'], 'Open in total' => (string) (int) $x['open_total']])
                    . '<a class="btn btn-sm btn-outline-secondary" href="' . rmmH($link('security_findings.php')) . '">Open the findings</a>', 'title' => $dn !== '' ? $dn : 'Device ' . (int) $x['device_id']];
        }
        $o .= $card('Devices with the most open findings', '<div class="p-3">' . rmmxDataTable(['toolbar' => count($rows) > 5, 'stack' => true, 'id' => 'sec-top', 'label' => 'computers', 'per_page' => 10, 'rows' => $rows, 'search' => 'Search computers...',
            'cols' => [['label' => 'Computer', 'sort' => 'text'], ['label' => 'Client', 'sort' => 'text', 'hide' => true], ['label' => 'Critical', 'sort' => 'num'], ['label' => 'High', 'sort' => 'num'], ['label' => 'Medium', 'sort' => 'num', 'hide' => true], ['label' => 'Low', 'sort' => 'num', 'hide' => true], ['label' => 'Open', 'sort' => 'num']],
            'filters' => $vm['client_id'] > 0 ? [] : [['key' => 'client', 'label' => 'Client']]]) . '</div>', '<a class="small" href="' . rmmH($link('security_findings.php')) . '">All findings</a>');
    }
    $threats = is_array($d['recent_threats'] ?? null) ? $d['recent_threats'] : [];
    if ($threats !== []) {
        $rank = array_flip(array_reverse(RIVET_SEC_SEVERITIES));
        $rows = [];
        foreach ($threats as $x) {
            $sev = (string) $x['severity'];
            $dn = $devices[(int) $x['device_id']]['hostname'] ?? '';
            $rows[] = ['cells' => [rivetSecSevPill($sev), rivetSecTitleHtml((string) $x['title']) . rivetSecRefLink((string) ($x['ref'] ?? '')), rivetSecDeviceLink($devices, (int) $x['device_id']), $cname((int) $x['client_id']), rmmxWhen($x['last_seen'] ?? null)],
                'sort' => [$rank[$sev] ?? 0, rivetSecPlainTitle((string) $x['title']), $dn, $clients[(int) $x['client_id']] ?? '', strtotime((string) ($x['last_seen'] ?? '')) ?: 0], 'filters' => ['severity' => $sev, 'client' => $clients[(int) $x['client_id']] ?? ''],
                'detail' => '<div class="mb-3">' . rivetSecSevPill($sev) . '</div><p class="fw-semibold">' . rivetSecTitleHtml((string) $x['title']) . '</p>' . rivetSecDl(['Computer' => rivetSecDeviceLink($devices, (int) $x['device_id']), 'Client' => $cname((int) $x['client_id']), 'Last seen' => rmmxWhen($x['last_seen'] ?? null), 'In the tool' => rivetSecRefLink((string) ($x['ref'] ?? ''))])
                    . rivetSecExtraFields($x, ['title', 'severity', 'ref', 'last_seen', 'client_id', 'device_id']) . '<a class="btn btn-sm btn-outline-secondary" href="' . rmmH($link('security_threats.php')) . '">Handle it under Threat detections</a>', 'title' => rivetSecPlainTitle((string) $x['title'])];
        }
        $o .= $card('Recent detections', '<div class="p-3">' . rmmxDataTable(['toolbar' => count($rows) > 5, 'stack' => true, 'id' => 'sec-recent', 'label' => 'detections', 'per_page' => 10, 'rows' => $rows, 'search' => 'Search detections...',
            'cols' => [['label' => 'Severity', 'sort' => 'num'], ['label' => 'Detection', 'sort' => 'text', 'class' => 'rmmx-msg'], ['label' => 'Computer', 'sort' => 'text'], ['label' => 'Client', 'sort' => 'text', 'hide' => true], ['label' => 'Seen', 'sort' => 'date', 'hide' => true]],
            'filters' => [['key' => 'severity', 'label' => 'Severity', 'options' => array_combine(RIVET_SEC_SEVERITIES, array_map('ucfirst', RIVET_SEC_SEVERITIES))]]]) . '</div>', '<a class="small" href="' . rmmH($link('security_threats.php')) . '">Threat detections</a>');
    }
    $rows = [];
    foreach (['signatures' => 'Signatures', 'rules' => 'Rules'] as $k => $label) {
        foreach (is_array($stale[$k] ?? null) ? $stale[$k] : [] as $x) {
            $dn = $devices[(int) $x['device_id']]['hostname'] ?? '';
            $rows[] = ['cells' => [rivetSecDeviceLink($devices, (int) $x['device_id']), $cname((int) $x['client_id']), rmmH(ucfirst((string) $x['provider'])), $label, rmmH(rivetSecAge((int) $x['age_seconds'])) . ' old'],
                'sort' => [$dn, $clients[(int) $x['client_id']] ?? '', (string) $x['provider'], $label, (int) $x['age_seconds']], 'filters' => ['kind' => $label, 'tool' => (string) $x['provider']]];
        }
    }
    if ($rows !== []) {
        $o .= $card('Out-of-date signatures and rules', '<div class="p-3">' . rmmxDataTable(['toolbar' => count($rows) > 5, 'stack' => true, 'id' => 'sec-stale', 'label' => 'out-of-date items', 'per_page' => 10, 'rows' => $rows, 'search' => 'Search computers...',
            'cols' => [['label' => 'Computer', 'sort' => 'text'], ['label' => 'Client', 'sort' => 'text', 'hide' => true], ['label' => 'Provider', 'sort' => 'text'], ['label' => 'Kind', 'sort' => 'text'], ['label' => 'Age', 'sort' => 'num']],
            'filters' => [['key' => 'kind', 'label' => 'Kind'], ['key' => 'tool', 'label' => 'Provider']]]) . '</div>');
    }
    $dep = is_array($d['deployments'] ?? null) ? $d['deployments'] : [];
    if (!empty($dep['available']) && !empty($dep['items'])) {
        $rows = [];
        foreach ($dep['items'] as $x) {
            $rows[] = ['cells' => ['#' . (int) $x['id'], $cname((int) $x['client_id']), rivetSecDeviceLink($devices, (int) ($x['device_id'] ?? 0)), rivetSecDepStatePill((string) $x['state']), rmmxWhen($x['created_at'] ?? null)],
                'sort' => [(int) $x['id'], $clients[(int) $x['client_id']] ?? '', $devices[(int) ($x['device_id'] ?? 0)]['hostname'] ?? '', (string) $x['state'], strtotime((string) ($x['created_at'] ?? '')) ?: 0], 'filters' => ['state' => (string) $x['state']]];
        }
        $o .= $card('Configuration deployments', '<div class="p-3">' . rmmxDataTable(['toolbar' => count($rows) > 5, 'stack' => true, 'id' => 'sec-deps', 'label' => 'deployments', 'per_page' => 10, 'rows' => $rows,
            'cols' => [['label' => 'Deployment', 'sort' => 'num'], ['label' => 'Client', 'sort' => 'text'], ['label' => 'Computer', 'sort' => 'text'], ['label' => 'State', 'sort' => 'text'], ['label' => 'Created', 'sort' => 'date']], 'filters' => [['key' => 'state', 'label' => 'State']]]) . '</div>', (rivetSecConfigAllowed($ctx['mysqli'], (int) $ctx['uid']) ? '<a class="small" href="/admin/config_deployments.php' . ($vm['client_id'] > 0 ? '?client_id=' . $vm['client_id'] : '') . '">All deployments</a>' : ''));
    }

    return $o;
}

const RIVET_SEC_THREAT_KINDS = ['threat', 'malware', 'virus', 'detection', 'intrusion'];
const RIVET_SEC_SEVERITIES = ['critical', 'high', 'medium', 'low', 'info'];
const RIVET_SEC_STATUSES = ['open', 'acknowledged', 'resolved', 'ignored'];

/**
 * Findings of one client, filtered; `threats` keeps only the detection kinds and hides resolved/ignored unless a status is chosen.
 *
 * @return array{error:string,client_id:int,items:list<array<string,mixed>>,filters:array<string,string>,capped:bool}
 */
function rivetSecFindingsView(array $ctx, array $get, int $clientId, bool $threats): array
{
    $pick = static fn (string $k, array $allowed): string => isset($get[$k]) && is_string($get[$k]) && in_array($get[$k], $allowed, true) ? $get[$k] : '';
    $f = ['status' => $pick('status', RIVET_SEC_STATUSES), 'min_severity' => $pick('min_severity', RIVET_SEC_SEVERITIES), 'provider' => $pick('provider', ['wazuh', 'clamav'])];
    $vm = ['error' => '', 'client_id' => $clientId, 'items' => [], 'total' => 0, 'filters' => $f, 'capped' => false];
    if ($clientId < 1) {
        return $vm;
    }
    // Core decides access first (the switches, security.view, the client scope). Its list cannot filter by kind and stops at 500 rows, so the rows themselves are read
    // here, filtered in the query: a detection is never pushed off the list by newer findings of another kind.
    $r = rivetSecApi($ctx, 'GET', ['security_findings'], ['client_id' => (string) $clientId, 'limit' => '1']);
    if (!$r['ok']) {
        $vm['error'] = $r['error'] !== '' ? $r['error'] : 'Findings could not be read.';

        return $vm;
    }
    $read = rivetSecFindingRows($ctx['mysqli'], $clientId, $f, $threats);
    if ($read === null) {
        $vm['error'] = 'Findings could not be read.';

        return $vm;
    }
    [$vm['items'], $vm['total']] = $read;
    // The tab badge: every open finding (detection) of the client, whatever the filters show.
    $q = mysqli_query($ctx['mysqli'], "SELECT COUNT(*) FROM security_finding WHERE client_id = " . $clientId . " AND suspended_at IS NULL AND status = 'open'" . ($threats ? " AND kind IN ('" . implode("','", RIVET_SEC_THREAT_KINDS) . "')" : ''));
    $vm['open'] = $q ? (int) mysqli_fetch_row($q)[0] : null;
    $vm['capped'] = $vm['total'] > count($vm['items']);

    return $vm;
}

const RIVET_SEC_FINDINGS_SHOWN = 200;

/**
 * The most severe (then newest) findings of one client that match the filters, and how many match in all. Call only after Core has allowed the user to read this
 * client's findings. Threat detections keep the detection kinds and, without a chosen status, only open and acknowledged ones.
 * Both findings pages read their rows here, and only here: hidden (suspended) findings are left out, as Core's own lists do. Core's
 * SecurityFindingStore::page() can replace this query once it can order by severity.
 *
 * @param array{status:string,min_severity:string,provider:string} $f already checked against the allowed values
 * @return array{0:list<array<string,mixed>>,1:int}|null null when the query failed
 */
function rivetSecFindingRows(\mysqli $mysqli, int $clientId, array $f, bool $threats): ?array
{
    $quote = static fn (array $v): string => "'" . implode("','", array_map(static fn (string $x): string => mysqli_real_escape_string($mysqli, $x), $v)) . "'";
    $where = ['client_id = ' . $clientId, 'suspended_at IS NULL'];
    if ($f['status'] !== '') {
        $where[] = 'status = ' . $quote([$f['status']]);
    } elseif ($threats) {
        $where[] = "status IN ('open','acknowledged')";
    }
    if ($f['min_severity'] !== '') {
        $where[] = 'severity IN (' . $quote(array_slice(RIVET_SEC_SEVERITIES, 0, (int) array_search($f['min_severity'], RIVET_SEC_SEVERITIES, true) + 1)) . ')';
    }
    if ($f['provider'] !== '') {
        $where[] = 'provider = ' . $quote([$f['provider']]);
    }
    if ($threats) {
        $where[] = 'kind IN (' . $quote(RIVET_SEC_THREAT_KINDS) . ')';
    }
    $sql = ' FROM security_finding WHERE ' . implode(' AND ', $where);
    $count = mysqli_query($mysqli, 'SELECT COUNT(*)' . $sql);
    $res = mysqli_query($mysqli, 'SELECT id, client_id, device_id, provider, severity, kind, title, ref_url, status, first_seen, last_seen, external_id' . $sql
        . ' ORDER BY FIELD(severity, ' . $quote(RIVET_SEC_SEVERITIES) . '), last_seen DESC, id DESC LIMIT ' . RIVET_SEC_FINDINGS_SHOWN);
    if (!$count || !$res) {
        return null;
    }
    $utc = static fn (?string $t): ?string => $t === null ? null : str_replace(' ', 'T', $t) . 'Z';   // stored in UTC
    $items = [];
    while ($x = mysqli_fetch_assoc($res)) {
        $x['ref'] = (string) $x['ref_url'];
        unset($x['ref_url']);
        $x['first_seen'] = $utc($x['first_seen']);
        $x['last_seen'] = $utc($x['last_seen']);
        $items[] = $x;
    }

    return [$items, (int) mysqli_fetch_row($count)[0]];
}

const RIVET_SEC_MARKS = ['confirmed' => ['crit', 'Confirmed'], 'unverified' => ['warn', 'Unverified'], 'unlisted' => ['off', 'Not listed']];

/**
 * What Core says about one ClamAV finding row: its mark, and why its file cannot be quarantined (null = it can).
 *
 * @param array<string,mixed> $x
 * @return array{0:string,1:?string}
 */
function rivetSecClamavFinding(array $x): array
{
    $at = static fn (?string $t): \DateTimeImmutable => new \DateTimeImmutable($t ?? 'now', new \DateTimeZone('UTC'));
    $f = new \RivetCore\Security\SecurityFinding('clamav', (int) $x['client_id'], isset($x['device_id']) ? (int) $x['device_id'] : null,
        \RivetCore\Security\Severity::tryFrom((string) $x['severity']) ?? \RivetCore\Security\Severity::Info, (string) $x['kind'], (string) $x['title'], (string) ($x['ref'] ?? ''),
        $at($x['first_seen'] ?? null), $at($x['last_seen'] ?? null), (string) ($x['external_id'] ?? ''),
        \RivetCore\Security\FindingStatus::tryFrom((string) $x['status']) ?? \RivetCore\Security\FindingStatus::Open, (int) $x['id']);
    $clam = rivetRmmModule()->clamAv();
    $dev = $f->deviceId === null ? null : rivetRmmModule()->devices()->find($f->deviceId);

    return [$clam->findingMark($f), $dev === null ? \RivetCore\Security\ClamAv\FindingOutcome::BLOCK_NOT_CLAMAV : $clam->canQuarantine($dev, $f)];
}

function rivetSecFindingsPage(array $vm, array $ctx, array $clients, bool $threats): string
{
    $page = $threats ? '/agent/security_threats.php' : '/agent/security_findings.php';
    $o = $threats
        ? rivetSecPageHead('virus', 'Threat detections', 'Malware, virus and intrusion detections reported by your security tools. Acknowledge a detection to say someone is on it, resolve it when it is dealt with, or ignore it when it is a false alarm.')
        : rivetSecPageHead('clipboard-list', 'Findings', 'Everything the security tools reported for one client: vulnerabilities, configuration problems, file changes and detections. Each links to the tool that found it; Rivet keeps a summary, not a copy.');
    $o .= rivetSecClientPicker($page, $clients, $vm['client_id']);
    if ($vm['client_id'] < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    if ($vm['error'] !== '') {
        return $o . rivetSecError($vm['error']);
    }
    $f = $vm['filters'];
    if ($vm['items'] === []) {
        return $o . rmmxEmpty($threats ? 'check-circle' : 'clipboard-check', $threats ? 'No detections' : 'No findings', 'Nothing matches. If a tool is connected, results arrive after its next sync.',
            ($f['status'] !== '' || $f['min_severity'] !== '' || $f['provider'] !== '') ? '<a class="btn btn-outline-secondary" href="' . $page . '?client_id=' . $vm['client_id'] . '">Clear filters</a>' : '<a class="btn btn-outline-secondary" href="/agent/security_wazuh.php?client_id=' . $vm['client_id'] . '">Check the connections</a>');
    }
    $devices = rivetSecDevices($ctx['mysqli'], array_map(static fn (array $x): int => (int) ($x['device_id'] ?? 0), $vm['items']));
    $manage = rivetSecCan($ctx, 'security.manage', $vm['client_id']);
    $return = $page . '?' . http_build_query(array_filter(['client_id' => $vm['client_id']] + $f, static fn ($v): bool => $v !== '' && $v !== null));
    $rank = array_flip(array_reverse(RIVET_SEC_SEVERITIES));
    $cols = [['label' => 'Severity', 'sort' => 'num'], ['label' => 'Finding', 'sort' => 'text', 'class' => 'rmmx-msg'], ['label' => 'Computer', 'sort' => 'text', 'class' => 'rmmx-nowrap'], ['label' => 'Tool', 'sort' => 'text', 'hide' => true, 'class' => 'rmmx-hide-md'], ['label' => 'Status', 'sort' => 'text'], ['label' => 'Last seen', 'sort' => 'date', 'hide' => true, 'class' => 'rmmx-hide-md']];
    if ($manage) {
        $cols[] = ['label' => 'Actions', 'hide' => true];
    }
    $rows = [];
    $confirmUsed = false;
    foreach ($vm['items'] as $x) {
        $status = (string) $x['status'];
        $sev = (string) $x['severity'];
        $dev = $devices[(int) ($x['device_id'] ?? 0)]['hostname'] ?? '';
        [$mark, $block] = $x['provider'] === 'clamav' ? rivetSecClamavFinding($x) : ['', null];
        $markPill = $mark !== '' ? ' ' . rivetRmmUiPill(...RIVET_SEC_MARKS[$mark]) : '';
        $canAct = $x['provider'] === 'clamav' && (int) ($x['device_id'] ?? 0) > 0 && ($status === 'open' || $status === 'acknowledged') && ($x['kind'] ?? '') !== \RivetCore\Security\ClamAv\ClamAvService::KIND_RESULT_LOST;
        $why = $manage && $canAct && $block !== null ? '<div class="small text-muted mt-1">' . rmmH(\RivetCore\Security\ClamAv\FindingOutcome::blockText($block)) . '</div>' : '';
        $cells = [rivetSecSevPill($sev), rivetSecTitleHtml((string) $x['title']) . $markPill . rivetSecRefLink((string) ($x['ref'] ?? '')) . '<div class="small text-muted">' . rmmH((string) ($x['kind'] ?? '')) . '</div>' . $why, rivetSecDeviceLink($devices, (int) ($x['device_id'] ?? 0)),
            rmmH(ucfirst((string) $x['provider'])), rivetSecStatusPill($status), rmmxWhen($x['last_seen'] ?? null)];
        $acts = [];
        if ($manage) {
            $btn = static function (string $to, string $label, string $cls) use ($x, $ctx, $return): string {
                return rivetRmmAutoActionForm('security', 'set_finding_status', ['client_id' => (int) $x['client_id'], 'finding_id' => (int) $x['id'], 'status' => $to], $ctx['csrf'], $return, $label, 'btn btn-sm ' . $cls);
            };
            if ($status === 'open') {
                $acts[] = $btn('acknowledged', 'Acknowledge', 'btn-outline-secondary');
            }
            if ($status === 'open' || $status === 'acknowledged') {
                $acts[] = $btn('resolved', 'Resolve', 'btn-outline-success');
                $acts[] = $btn('ignored', 'Ignore', 'btn-outline-secondary');
            } else {
                $acts[] = $btn('open', 'Reopen', 'btn-outline-secondary');
            }
            if ($canAct && $block === null) {
                $acts[] = rivetRmmAutoActionForm('security', 'finding_quarantine', ['client_id' => (int) $x['client_id'], 'finding_id' => (int) $x['id']], $ctx['csrf'], $return, 'Quarantine', 'btn btn-sm btn-outline-danger', 'Move the file this finding names into quarantine on the computer? You can restore it later.');
                $confirmUsed = true;
            }
            // one action in sight, the rest behind "More" (all of them are in the row's drawer too)
            $cells[] = '<div class="d-flex align-items-start" style="gap:4px">' . ($acts[0] ?? '') . (count($acts) > 1 ? '<details class="rmmx-pop"><summary class="btn btn-sm btn-outline-secondary" aria-label="More actions"><i class="fas fa-ellipsis-h" aria-hidden="true"></i></summary><div class="rmmx-menu">' . implode('', array_slice($acts, 1)) . '</div></details>' : '') . '</div>';
        }
        $detail = '<div class="mb-3">' . rivetSecSevPill($sev) . ' ' . rivetSecStatusPill($status) . $markPill . '</div><p class="fw-semibold">' . rivetSecTitleHtml((string) $x['title']) . '</p>' . $why
            . rivetSecDl(['Computer' => rivetSecDeviceLink($devices, (int) ($x['device_id'] ?? 0)), 'Client' => rmmH($clients[(int) $x['client_id']] ?? ''), 'Tool' => rmmH(rivetSecProvLabel((string) $x['provider'])), 'Kind' => rmmH((string) ($x['kind'] ?? '')),
                'First seen' => rmmxWhen($x['first_seen'] ?? null), 'Last seen' => rmmxWhen($x['last_seen'] ?? null), 'In the tool' => ($x['ref'] ?? '') !== '' ? (rivetSecRefLink((string) $x['ref']) ?: rmmH((string) $x['ref'])) : ''])
            . rivetSecExtraFields($x, ['title', 'severity', 'status', 'provider', 'kind', 'ref', 'first_seen', 'last_seen', 'client_id', 'device_id', 'external_id'])
            . ($acts !== [] ? '<h3 class="h6 mt-3">Actions</h3><div class="d-flex flex-wrap" style="gap:6px">' . implode('', $acts) . '</div>' : '');
        $rows[] = ['cells' => $cells, 'sort' => [$rank[$sev] ?? 0, rivetSecPlainTitle((string) $x['title']), $dev, (string) $x['provider'], $status, strtotime((string) ($x['last_seen'] ?? '')) ?: 0], 'filters' => ['severity' => $sev, 'status' => $status, 'tool' => (string) $x['provider'], 'computer' => $dev, 'kind' => (string) ($x['kind'] ?? '')],
            'detail' => $detail, 'title' => rivetSecPlainTitle((string) $x['title']), 'class' => in_array($sev, ['critical', 'high'], true) ? 'rmmx-row-crit' : ''];
    }
    $o .= rmmxTabCounts([basename($page) => $vm['open'] ?? null]);
    $o .= rmmxDataTable(['stack' => true, 'id' => $threats ? 'sec-threats' : 'sec-findings', 'label' => $threats ? 'detections' : 'findings', 'cols' => $cols, 'rows' => $rows, 'per_page' => 25, 'search' => 'Search title, computer, kind...',
        'filters' => [['key' => 'severity', 'label' => 'Severity', 'options' => array_combine(RIVET_SEC_SEVERITIES, array_map('ucfirst', RIVET_SEC_SEVERITIES))], ['key' => 'status', 'label' => 'Status', 'options' => array_combine(RIVET_SEC_STATUSES, array_map('ucfirst', RIVET_SEC_STATUSES))],
            ['key' => 'tool', 'label' => 'Tool'], ['key' => 'computer', 'label' => 'Computer']] + ($threats ? [] : [['key' => 'kind', 'label' => 'Kind']])]);

    return $o . ($confirmUsed ? rivetRmmAutoConfirmModal() : '') . ($vm['capped'] ? '<div class="alert alert-warning mt-2" role="status">Showing the most severe ' . count($vm['items']) . ' of ' . (int) $vm['total'] . '. The search and filters above only look through these; resolve or ignore some to see the rest.</div>' : '');
}

// ---------------------------------------------------------------- ClamAV and Quarantine

/**
 * The client's enrolled devices with ClamAV's last reported state. The client was chosen from the user's visible clients (rivetSecClient), the state store applies security.view,
 * and the scan and status buttons go through Core's routes, which check the device's own client again.
 *
 * @return array{error:string,client_id:int,devices:list<array<string,mixed>>,capped:bool}
 */
function rivetSecClamavView(array $ctx, int $clientId): array
{
    $vm = ['error' => '', 'client_id' => $clientId, 'devices' => [], 'capped' => false, 'counts' => rivetSecClamavCounts([])];
    if ($clientId < 1) {
        return $vm;
    }
    try {
        $sr = rivetSecApi($ctx, 'GET', ['security_state', 'devices'], ['client_id' => (string) $clientId, 'provider' => 'clamav', 'limit' => '1']);
        if (!$sr['ok']) {
            $vm['error'] = $sr['error'] !== '' ? $sr['error'] : 'ClamAV data could not be read.';

            return $vm;
        }
        $all = rivetSecClamavComputers($ctx['mysqli'], [$clientId]);
        $vm['counts'] = rivetSecClamavCounts($all);   // counted over every computer, however many are listed
        $vm['capped'] = count($all) > 200;
        $vm['devices'] = array_slice($all, 0, 200);
    } catch (\Throwable $e) {
        error_log('ClamAV view failed: ' . get_class($e) . ': ' . $e->getMessage());
        $vm['error'] = 'ClamAV data could not be read. Run Update Database (the ClamAV tables come from RivetCore migration 0068).';
    }

    return $vm;
}

function rivetSecClamavPage(array $vm, array $ctx, array $clients): string
{
    $page = '/agent/security_clamav.php';
    $o = rivetSecPageHead('virus-slash', 'ClamAV', 'On-demand and scheduled virus scans through the endpoint agent. ClamAV stays a separate program on each computer; Rivet starts it, reads what it finds and, when a person asks, moves one file into quarantine. It is not real-time protection.');
    $o .= rivetSecClientPicker($page, $clients, $vm['client_id']);
    if ($vm['client_id'] < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    if ($vm['error'] !== '') {
        return $o . rivetSecError($vm['error']);
    }
    if ($vm['devices'] === []) {
        return $o . rmmxEmpty('desktop', 'No enrolled computers', 'ClamAV is checked through the endpoint agent. Enrol a computer for this client first.', '<a class="btn btn-primary" href="/agent/rmm_fleet.php">Open the agent fleet</a>');
    }
    $manage = rivetSecCan($ctx, 'security.manage', $vm['client_id']);
    $return = $page . '?client_id=' . $vm['client_id'];
    $c = $vm['counts'];
    if ($c['update'] > 0) {
        $n = $c['update'];
        $o .= '<div class="alert alert-warning d-flex flex-wrap align-items-center" role="status" style="gap:.75rem"><span class="me-auto"><strong>' . $n . ' computer' . ($n === 1 ? ' needs' : 's need') . ' an agent update.</strong> '
            . ($n === 1 ? 'Its agent does' : 'Their agents do') . ' not report ClamAV support, so ' . ($n === 1 ? 'it' : 'they') . ' cannot be checked or scanned.</span>'
            . (!empty($GLOBALS['session_is_admin']) ? '<a class="btn btn-sm btn-outline-secondary" href="/admin/settings_endpoint_agent.php#agent-build">Open agent builds</a>' : '<span class="small">An administrator can build and roll out a current agent.</span>') . '</div>';
    }
    $o .= rivetSecClamavLine($c);
    $o .= rmmxKpiGrid([
        ['icon' => 'fa-check-circle', 'label' => 'Healthy', 'value' => $c['healthy'], 'sub' => 'Installed, signatures current', 'tone' => 'ok'],
        ['icon' => 'fa-exclamation-triangle', 'label' => 'Installed with a problem', 'value' => $c['problem'], 'sub' => 'Degraded, down or stale signatures', 'tone' => $c['problem'] > 0 ? 'warn' : 'neutral'],
        ['icon' => 'fa-ban', 'label' => 'Not installed', 'value' => $c['missing'], 'sub' => 'The computer answered', 'tone' => 'neutral'],
        ['icon' => 'fa-question-circle', 'label' => 'Never checked', 'value' => $c['unchecked'], 'sub' => 'Asked automatically (RivetCore pass)', 'tone' => 'neutral'],
        ['icon' => 'fa-download', 'label' => 'Agent needs an update', 'value' => $c['update'], 'sub' => 'Cannot report ClamAV', 'tone' => $c['update'] > 0 ? 'warn' : 'neutral'],
    ]);
    $o .= '<div class="d-flex align-items-center flex-wrap mb-3" style="gap:8px"><h4 class="mb-0 me-auto">Computers</h4>'
        . (!$manage || array_filter($vm['devices'], static fn (array $d): bool => $d['can_status']) === [] ? '' : rivetRmmAutoActionForm('security', 'clamav_status_all', ['client_id' => $vm['client_id']], $ctx['csrf'], $return, '<i class="fas fa-sync me-1" aria-hidden="true"></i>Check all', 'btn btn-sm btn-primary', '', 'Ask every computer of this client what ClamAV version and signatures it has')) . '</div>';
    $rows = [];
    foreach ($vm['devices'] as $d) {
        $name = rmmH($d['hostname'] !== '' ? $d['hostname'] : 'Device ' . $d['device_id']);
        $host = $d['asset_id'] > 0 ? '<a href="/agent/asset_details.php?asset_id=' . $d['asset_id'] . '">' . $name . '</a>' : $name;
        $state = match ($d['bucket']) {
            'healthy' => rivetRmmUiPill('ok', 'Healthy'),
            'problem' => $d['health'] === 'ok' ? rivetRmmUiPill('warn', 'Stale signatures') : rivetSecHealthPill($d['health']),
            'missing' => rivetRmmUiPill('off', 'Not installed'),
            'update' => rivetRmmUiPill('warn', 'Agent needs an update'),
            default => rivetRmmUiPill('off', 'Never checked'),
        };
        $ver = $d['version'] !== null ? rmmH($d['version']) : '<span class="text-muted">-</span>';
        $sig = $d['version'] === null || $d['sig_age'] === null ? '<span class="text-muted">-</span>' : rmmH(rivetSecAge($d['sig_age'])) . ' old' . ($d['sig_age'] > 259200 ? ' ' . rivetRmmUiPill('warn', 'Stale') : '');
        $stateKey = $d['bucket'];
        // Read-only users are offered neither a status check (it queues a job on the computer) nor a scan.
        $check = !$manage || !$d['can_status'] ? '' : rivetRmmAutoActionForm('security', 'clamav_status', ['client_id' => $vm['client_id'], 'device_id' => $d['device_id']], $ctx['csrf'], $return, 'Check now', 'btn btn-sm btn-outline-secondary', '', 'Ask the computer what ClamAV version and signatures it has');
        $scan = '';
        // A scan needs an agent that can scan and ClamAV on the computer.
        if ($manage && $d['can_scan'] && $d['version'] !== null) {
            $scan = '<details class="rmmx-pop"><summary class="btn btn-sm btn-outline-secondary">Scan...</summary>'
                . '<form method="post" action="/agent/post/security.php" class="card card-body shadow rmmx-pop-body">' . rivetRmmAutoHidden($ctx['csrf'], $return)
                . '<input type="hidden" name="action" value="clamav_scan"><input type="hidden" name="client_id" value="' . $vm['client_id'] . '"><input type="hidden" name="device_id" value="' . $d['device_id'] . '">'
                . '<label class="form-label small" for="sp' . $d['device_id'] . '">Folders to scan (one full path per line)</label>'
                . '<textarea class="form-control form-control-sm" rows="3" id="sp' . $d['device_id'] . '" name="paths" required placeholder="' . ($d['os'] === 'windows' ? 'C:\\Users' : '/home') . '"></textarea>'
                . '<div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="recursive" value="1" checked id="sr' . $d['device_id'] . '"><label class="form-check-label small" for="sr' . $d['device_id'] . '">Include subfolders</label></div>'
                . '<button class="btn btn-sm btn-primary mt-2">Start scan</button><div class="form-text">Nothing is moved or deleted by a scan.</div></form></details>';
        }
        $rows[] = ['cells' => [$host . '<div class="small text-muted">' . rmmH($d['os']) . '</div>', $ver, $state, $sig, $d['last_seen'] !== '' ? rmmxWhen($d['last_seen']) : '<span class="text-muted">-</span>', '<div class="d-flex flex-wrap" style="gap:4px">' . $check . $scan . '</div>'],
            'sort' => [$d['hostname'], (string) ($d['version'] ?? ''), $stateKey, $d['sig_age'] ?? -1, strtotime((string) $d['last_seen']) ?: 0], 'filters' => ['state' => $stateKey, 'os' => (string) $d['os']],
            'detail' => rivetSecDl(['Computer' => $host, 'Operating system' => rmmH((string) $d['os']), 'ClamAV' => $ver, 'State' => $state, 'Signatures' => $sig, 'Last reported' => $d['last_seen'] !== '' ? rmmxWhen($d['last_seen']) : ''])
                . ($check !== '' ? '<h3 class="h6 mt-3">Actions</h3><div class="d-flex flex-wrap" style="gap:6px">' . $check . '</div>' : '') . ($scan !== '' ? '<p class="small text-muted mt-2">Start a scan from the Scan button in the table row.</p>' : '')
                . '<p class="mt-3"><a href="/agent/security_findings.php?client_id=' . (int) $vm['client_id'] . '">Findings for this client</a> · <a href="/agent/security_quarantine.php?client_id=' . (int) $vm['client_id'] . '">Quarantine</a></p>', 'title' => $d['hostname'] !== '' ? $d['hostname'] : 'Device ' . $d['device_id']];
    }
    $t = rmmxDataTable(['id' => 'sec-clamav', 'label' => 'computers', 'rows' => $rows, 'per_page' => 25, 'search' => 'Search computers...', 'detail_label' => 'Details',
        'cols' => [['label' => 'Computer', 'sort' => 'text'], ['label' => 'ClamAV', 'sort' => 'text', 'hide' => true], ['label' => 'State', 'sort' => 'text'], ['label' => 'Signatures', 'sort' => 'num', 'hide' => true], ['label' => 'Last reported', 'sort' => 'date', 'hide' => true], ['label' => 'Actions', 'hide' => true]],
        'filters' => [['key' => 'state', 'label' => 'State', 'options' => ['healthy' => 'Healthy', 'problem' => 'Installed with a problem', 'missing' => 'Not installed', 'unchecked' => 'Never checked', 'update' => 'Agent needs an update']], ['key' => 'os', 'label' => 'System']]]);

    return $o . rmmxTabCounts(['security_clamav.php' => $vm['counts']['installed']]) . $t . ($vm['capped'] ? '<p class="small text-muted mt-2">Showing the first 200 computers.</p>' : '')
        . '<p class="small text-muted mt-2">A check or a scan is a signed job; the computer answers at its next check-in and the result appears here and under Threat detections. RivetCore also asks every computer for its status on its own (the housekeeping pass of the cron; the overview shows when it last ran). Needs the Jobs switch and an agent built with ClamAV support.</p>';
}

/**
 * Quarantine records of one client (a quarantined file is held on its computer, never copied to the server).
 *
 * @return array{error:string,client_id:int,items:list<array<string,mixed>>,status:string}
 */
function rivetSecQuarantineView(array $ctx, array $get, int $clientId): array
{
    $status = isset($get['status']) && is_string($get['status']) && in_array($get['status'], ['quarantined', 'restored', 'false_positive', 'deleted'], true) ? $get['status'] : '';
    $vm = ['error' => '', 'client_id' => $clientId, 'items' => [], 'status' => $status];
    if ($clientId < 1) {
        return $vm;
    }
    $q = ['client_id' => (string) $clientId, 'limit' => '200'];
    if ($status !== '') {
        $q['status'] = $status;
    }
    $r = rivetSecApi($ctx, 'GET', ['clamav', 'quarantine'], $q);
    if (!$r['ok']) {
        $vm['error'] = $r['error'] !== '' ? $r['error'] : 'Quarantine could not be read.';

        return $vm;
    }
    $vm['items'] = is_array($r['data']['items'] ?? null) ? $r['data']['items'] : [];

    return $vm;
}

function rivetSecQuarantinePage(array $vm, array $ctx, array $clients): string
{
    $page = '/agent/security_quarantine.php';
    $o = rivetSecPageHead('lock', 'Quarantine', 'Files ClamAV found that have been moved into quarantine. The file stays on its computer, locked away from running; Rivet keeps only a record. Restore puts it back where it was, "Not a threat" restores it and records that the scanner was wrong, Delete removes it for good.');
    $o .= rivetSecClientPicker($page, $clients, $vm['client_id']);
    if ($vm['client_id'] < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    if ($vm['error'] !== '') {
        return $o . rivetSecError($vm['error']);
    }
    if ($vm['items'] === []) {
        return $o . rmmxEmpty('lock-open', 'Nothing in quarantine', 'Files appear here once they have been quarantined.');
    }
    $devices = rivetSecDevices($ctx['mysqli'], array_map(static fn (array $x): int => (int) $x['device_id'], $vm['items']));
    $manage = rivetSecCan($ctx, 'security.manage', $vm['client_id']);
    $return = $page . '?' . http_build_query(array_filter(['client_id' => $vm['client_id'], 'status' => $vm['status']], static fn ($v): bool => $v !== ''));
    $words = ['quarantined' => ['warn', 'In quarantine'], 'restored' => ['info', 'Restored'], 'false_positive' => ['ok', 'Not a threat'], 'deleted' => ['off', 'Deleted']];
    $cols = [['label' => 'Threat', 'sort' => 'text'], ['label' => 'File', 'sort' => 'text', 'class' => 'rmmx-msg', 'hide' => true], ['label' => 'Computer', 'sort' => 'text'], ['label' => 'Size', 'sort' => 'num', 'hide' => true], ['label' => 'Status', 'sort' => 'text'], ['label' => 'Since', 'sort' => 'date', 'hide' => true]];
    if ($manage) {
        $cols[] = ['label' => 'Actions', 'hide' => true];
    }
    $rows = [];
    foreach ($vm['items'] as $x) {
        $stKey = (string) $x['status'];
        [$k, $w] = $words[$stKey] ?? ['off', $stKey];
        $dev = $devices[(int) $x['device_id']]['hostname'] ?? '';
        $acts = '';
        if ($manage && $stKey === 'quarantined') {
            $f = ['client_id' => $vm['client_id'], 'item_id' => (int) $x['id']];
            $acts = rivetRmmAutoActionForm('security', 'quarantine_restore', $f, $ctx['csrf'], $return, 'Restore', 'btn btn-sm btn-outline-secondary', 'Put this file back where it was? It will be able to run again.')
                . ' ' . rivetRmmAutoActionForm('security', 'quarantine_false_positive', $f, $ctx['csrf'], $return, 'Not a threat', 'btn btn-sm btn-outline-success', 'Restore this file and record that ClamAV was wrong about it?')
                . ' ' . rivetRmmAutoActionForm('security', 'quarantine_delete', $f, $ctx['csrf'], $return, 'Delete', 'btn btn-sm btn-outline-danger', 'Delete this file from the computer for good? This cannot be undone.');
        }
        $cells = [rmmH((string) $x['threat']), '<span class="font-monospace small text-break">' . rmmH((string) $x['original_path']) . '</span>', rivetSecDeviceLink($devices, (int) $x['device_id']), rmmH(number_format(((int) $x['size_bytes']) / 1024, 1)) . ' KB', rivetRmmUiPill($k, $w), rmmxWhen($x['quarantined_at'] ?? null)];
        if ($manage) {
            $cells[] = '<div class="d-flex flex-wrap" style="gap:4px">' . $acts . '</div>';
        }
        $rows[] = ['cells' => $cells, 'sort' => [(string) $x['threat'], (string) $x['original_path'], $dev, (int) $x['size_bytes'], $stKey, strtotime((string) ($x['quarantined_at'] ?? '')) ?: 0], 'filters' => ['status' => $stKey, 'computer' => $dev],
            'detail' => '<div class="mb-3">' . rivetRmmUiPill($k, $w) . '</div>' . rivetSecDl(['Threat' => rmmH((string) $x['threat']), 'Original path' => '<span class="font-monospace">' . rmmH((string) $x['original_path']) . '</span>', 'Computer' => rivetSecDeviceLink($devices, (int) $x['device_id']), 'Size' => rmmH(number_format(((int) $x['size_bytes']) / 1024, 1)) . ' KB', 'Quarantined' => rmmxWhen($x['quarantined_at'] ?? null)])
                . rivetSecExtraFields($x, ['threat', 'original_path', 'device_id', 'size_bytes', 'status', 'quarantined_at', 'client_id']) . ($acts !== '' ? '<h3 class="h6 mt-3">Actions</h3><div class="d-flex flex-wrap" style="gap:6px">' . $acts . '</div>' : ''), 'title' => (string) $x['threat']];
    }
    $hq = mysqli_query($ctx['mysqli'], "SELECT COUNT(*) FROM clamav_quarantine WHERE client_id = " . (int) $vm['client_id'] . " AND status = 'quarantined'");
    $t = rmmxTabCounts(['security_quarantine.php' => $hq ? (int) mysqli_fetch_row($hq)[0] : null]) . rmmxDataTable(['id' => 'sec-quarantine', 'label' => 'quarantined files', 'cols' => $cols, 'rows' => $rows, 'search' => 'Search threat, file, computer...',
        'filters' => [['key' => 'status', 'label' => 'Status', 'options' => ['quarantined' => 'In quarantine', 'restored' => 'Restored', 'false_positive' => 'Not a threat', 'deleted' => 'Deleted']], ['key' => 'computer', 'label' => 'Computer']]]);

    return $o . $t . rivetRmmAutoConfirmModal() . '<p class="small text-muted mt-2">A restore or delete is a signed job. The record changes when the computer confirms it, at its next check-in.</p>';
}

// ---------------------------------------------------------------- Managed agents (Wazuh)

/**
 * The Wazuh agents of one client and their groups, as the manager reports them now (a network call to the manager, only on this page and only for one client).
 *
 * @return array{error:string,none:bool,client_id:int,agents:list<array<string,mixed>>,groups:list<array<string,mixed>>,capped:bool}
 */
function rivetSecAgentsView(array $ctx, int $clientId): array
{
    $vm = ['error' => '', 'none' => false, 'client_id' => $clientId, 'agents' => [], 'groups' => [], 'capped' => false];
    if ($clientId < 1) {
        return $vm;
    }
    $conn = rivetSecApi($ctx, 'GET', ['security_integrations', 'wazuh'], ['client_id' => (string) $clientId, 'effective' => '1']);   // own row, else the company-wide one; no connection is an empty state, not a manager error
    if ($conn['status'] === 404) {
        $vm['none'] = true;

        return $vm;
    }
    $a = rivetSecApi($ctx, 'GET', ['wazuh', 'agents'], ['client_id' => (string) $clientId]);
    if (!$a['ok']) {
        if ($a['status'] === 404 || $a['status'] === 501) {
            $vm['none'] = true;
        } else {
            $vm['error'] = $a['error'] !== '' ? $a['error'] : 'The Wazuh manager did not answer.';
        }

        return $vm;
    }
    $items = is_array($a['data']['items'] ?? null) ? $a['data']['items'] : [];
    $vm['capped'] = count($items) > 500;
    $vm['agents'] = array_slice($items, 0, 500);
    $vm['groups'] = rivetSecWazuhGroups($ctx, $clientId, ($conn['data']['scope'] ?? '') === 'global', $items);

    return $vm;
}

/**
 * The groups offered beside one client's agents. On the company-wide connection Core counts them over the client's linked agents, which the list just read already
 * holds, so the manager is not asked for every agent a second time. A connection of the client's own also has groups with no agent in them: only the manager knows those.
 *
 * @param list<array<string,mixed>> $agents
 * @return list<array{name:string,agent_count:int}>
 */
function rivetSecWazuhGroups(array $ctx, int $clientId, bool $shared, array $agents): array
{
    if (!$shared) {
        $g = rivetSecApi($ctx, 'GET', ['wazuh', 'groups'], ['client_id' => (string) $clientId]);

        return $g['ok'] && is_array($g['data']['items'] ?? null) ? $g['data']['items'] : [];
    }
    $count = [];
    foreach ($agents as $a) {
        foreach (is_array($a['groups'] ?? null) ? $a['groups'] : [] as $name) {
            $count[(string) $name] = ($count[(string) $name] ?? 0) + 1;
        }
    }
    ksort($count);
    $out = [];
    foreach ($count as $name => $n) {
        $out[] = ['name' => (string) $name, 'agent_count' => $n];
    }

    return $out;
}

function rivetSecAgentStatusPill(string $status): string
{
    return match ($status) {
        'active' => rivetRmmUiPill('ok', 'Active'),
        'disconnected' => rivetRmmUiPill('crit', 'Disconnected'),
        'pending' => rivetRmmUiPill('warn', 'Pending'),
        'never_connected' => rivetRmmUiPill('off', 'Never connected'),
        default => rivetRmmUiPill('off', ucfirst(str_replace('_', ' ', $status !== '' ? $status : 'unknown'))),
    };
}

function rivetSecAgentsPage(array $vm, array $ctx, array $clients, bool $manage, bool $managerEdit): string
{
    $page = '/agent/security_agents.php';
    $o = rivetSecPageHead('network-wired', 'Managed agents', 'The Wazuh agents of this client and the computers they belong to. Rivet links an agent to a computer only when exactly one computer has the same host name; it never creates a computer and never guesses.');
    $o .= rivetSecClientPicker($page, $clients, $vm['client_id']);
    if ($vm['client_id'] < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $openWazuh = '<a class="btn btn-sm btn-outline-primary" href="/agent/security_wazuh.php?client_id=' . $vm['client_id'] . '">Open Wazuh</a>';
    if ($vm['none']) {
        return $o . rivetSecWazuhStatusBox($ctx['mysqli'], $vm['client_id']) . rmmxEmpty('plug', 'No Wazuh connection for this client', 'Connect this client to its Wazuh manager first.', $openWazuh);
    }
    $o .= rivetSecWazuhStatusBox($ctx['mysqli'], $vm['client_id'], $openWazuh);
    if ($vm['error'] !== '') {
        return $o . rivetSecError('The agent list could not be read. ' . $vm['error']);
    }
    $return = $page . '?client_id=' . $vm['client_id'];
    $head = '';
    if ($manage) {
        $head = rivetRmmAutoActionForm('security', 'wazuh_sync_now', ['client_id' => $vm['client_id']], $ctx['csrf'], $return, '<i class="fas fa-sync me-1" aria-hidden="true"></i>Sync now', 'btn btn-sm btn-outline-primary me-2', '', 'Read the manager and its findings now')
            . rivetRmmAutoActionForm('security', 'wazuh_sync', ['client_id' => $vm['client_id']], $ctx['csrf'], $return, '<i class="fas fa-link me-1" aria-hidden="true"></i>Link agents to computers', 'btn btn-sm btn-outline-secondary', '', 'Match agents to this client\'s computers by host name. Nothing is created.');
    }
    $devices = rivetSecDevices($ctx['mysqli'], array_map(static fn (array $a): int => (int) ($a['device_id'] ?? 0), $vm['agents']));
    $groupNames = array_values(array_filter(array_map(static fn (array $g): string => (string) ($g['name'] ?? ''), $vm['groups']), static fn (string $n): bool => $n !== ''));
    $o .= '<div class="card mb-3"><div class="card-header d-flex align-items-center"><h4 class="card-title mb-0 me-auto">Agents (' . count($vm['agents']) . ')</h4>' . $head . '</div>';
    if ($vm['agents'] === []) {
        $o .= '<div class="card-body">' . rmmxEmpty('network-wired', 'No agents', 'The manager reports no agents for this connection.') . '</div></div>';
    } else {
        $cols = [['label' => 'Agent', 'sort' => 'text'], ['label' => 'Status', 'sort' => 'text'], ['label' => 'Groups', 'class' => 'rmmx-msg'], ['label' => 'Computer', 'sort' => 'text']];
        if ($managerEdit) {
            $cols[] = ['label' => 'Add to group'];
        }
        $rows = [];
        foreach ($vm['agents'] as $a) {
            $did = (int) ($a['device_id'] ?? 0);
            $stt = (string) ($a['status'] ?? '');
            $grp = implode(', ', array_map('strval', is_array($a['groups'] ?? null) ? $a['groups'] : []));
            $comp = $did > 0 ? rivetSecDeviceLink($devices, $did) : rivetRmmUiPill('off', 'Not linked');
            if ($did > 0 && $manage) {
                $comp .= ' ' . rivetRmmAutoActionForm('security', 'wazuh_unlink', ['client_id' => $vm['client_id'], 'device_id' => $did], $ctx['csrf'], $return, 'Unlink', 'btn btn-sm btn-link p-0 align-baseline',
                    'End the link between agent ' . (string) ($a['name'] ?? '') . ' and this computer? Its Wazuh findings are resolved, and the two are not linked again until an administrator confirms it.');
            }
            $sub = implode(' · ', array_filter([(string) ($a['ip'] ?? ''), (string) ($a['os'] ?? ''), (string) ($a['version'] ?? '')], static fn (string $v): bool => $v !== ''));
            $cells = [rmmH((string) ($a['name'] ?? '')) . '<div class="small text-muted">' . rmmH($sub) . '</div>',
                rivetSecAgentStatusPill($stt) . '<div class="small text-muted">' . rmmxWhen($a['last_keep_alive'] ?? null) . '</div>', $grp === '' ? '<span class="text-muted">-</span>' : rmmH($grp), $comp];
            if ($managerEdit) {
                $cell = '';
                if ($did > 0 && $groupNames !== []) {
                    $cell = '<form method="post" action="/agent/post/security.php" class="d-flex" style="gap:4px">' . rivetRmmAutoHidden($ctx['csrf'], $return) . '<input type="hidden" name="action" value="wazuh_group_assign"><input type="hidden" name="client_id" value="' . $vm['client_id'] . '"><input type="hidden" name="device_id" value="' . $did . '">'
                        . '<label class="visually-hidden" for="ag' . $did . '">Group</label><select class="form-select form-select-sm w-auto" id="ag' . $did . '" name="group" required><option value="" selected disabled>Choose group…</option>';
                    foreach ($groupNames as $n) {
                        $cell .= '<option value="' . rmmH($n) . '">' . rmmH($n) . '</option>';
                    }
                    $cell .= '</select><button class="btn btn-sm btn-outline-secondary" title="Add this computer\'s agent to the group in Wazuh">Add</button></form>';
                }
                $cells[] = $cell;
            }
            $rows[] = ['cells' => $cells, 'sort' => [(string) ($a['name'] ?? ''), $stt, $grp, $did > 0 ? ($devices[$did]['hostname'] ?? '') : ''], 'filters' => ['status' => $stt, 'linked' => $did > 0 ? 'linked' : 'unlinked', 'os' => (string) ($a['os'] ?? '')],
                'detail' => rivetSecDl(['Agent' => rmmH((string) ($a['name'] ?? '')), 'Agent id' => rmmH((string) ($a['id'] ?? '')), 'Status' => rivetSecAgentStatusPill($stt), 'Last keep-alive' => rmmxWhen($a['last_keep_alive'] ?? null), 'Address' => rmmH((string) ($a['ip'] ?? '')), 'System' => rmmH((string) ($a['os'] ?? '')), 'Version' => rmmH((string) ($a['version'] ?? '')), 'Groups' => rmmH($grp), 'Computer' => $comp])
                    . rivetSecExtraFields($a, ['name', 'id', 'status', 'last_keep_alive', 'ip', 'os', 'version', 'device_id']), 'title' => (string) ($a['name'] ?? 'Agent')];
        }
        $o .= '<div class="card-body">' . rmmxDataTable(['stack' => true, 'id' => 'sec-agents', 'label' => 'agents', 'cols' => $cols, 'rows' => $rows, 'search' => 'Search agent, address, group...',
            'filters' => [['key' => 'status', 'label' => 'Status'], ['key' => 'linked', 'label' => 'Computer', 'options' => ['linked' => 'Linked', 'unlinked' => 'Not linked']], ['key' => 'os', 'label' => 'System']]]) . '</div></div>' . ($vm['capped'] ? '<p class="small text-muted">Showing the first 500 agents.</p>' : '');
    }
    $o .= '<div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Groups</h4></div><div class="card-body">';
    if ($vm['groups'] === []) {
        $o .= '<p class="text-muted mb-2">No groups reported.</p>';
    } else {
        $o .= '<ul class="list-inline mb-2">';
        foreach ($vm['groups'] as $g) {
            $o .= '<li class="list-inline-item"><span class="badge text-bg-secondary">' . rmmH((string) ($g['name'] ?? '')) . ' <span class="opacity-75">' . (int) ($g['agent_count'] ?? 0) . '</span></span></li>';
        }
        $o .= '</ul>';
    }
    if ($managerEdit) {
        $o .= '<form method="post" action="/agent/post/security.php" class="d-flex align-items-end" style="gap:8px">' . rivetRmmAutoHidden($ctx['csrf'], $return) . '<input type="hidden" name="action" value="wazuh_group_create"><input type="hidden" name="client_id" value="' . $vm['client_id'] . '">'
            . '<div><label class="form-label small mb-0" for="gn">New group</label><input class="form-control form-control-sm" id="gn" name="name" maxlength="64" required pattern="[A-Za-z0-9_.\-]+" placeholder="servers"></div><button class="btn btn-sm btn-outline-secondary">Create in Wazuh</button></form>'
            . '<div class="form-text">Changing groups changes the Wazuh manager, so it is limited to administrators.</div>';
    }

    return $o . '</div></div>' . rivetRmmAutoConfirmModal();
}

/** Display name of a security tool id. */
function rivetSecProvLabel(string $id): string
{
    return ['clamav' => 'ClamAV', 'wazuh' => 'Wazuh'][$id] ?? ucfirst($id);
}

// ---------------------------------------------------------------- Configuration management: profiles, editor, revisions, approvals

/** The page frame of a configuration page: the client chooser and the common read of one client's profiles. */
function rivetSecCfgProfiles(array $ctx, int $clientId): array
{
    if ($clientId < 1) {
        return ['error' => '', 'items' => []];
    }
    $r = rivetSecApi($ctx, 'GET', ['security_config', 'profiles'], ['client_id' => (string) $clientId, 'limit' => '100']);

    return ['error' => $r['ok'] ? '' : ($r['error'] !== '' ? $r['error'] : 'Profiles could not be read.'), 'items' => $r['ok'] && is_array($r['data']['items'] ?? null) ? $r['data']['items'] : []];
}

/** @return array<string,string> provider id => label, of the providers that are switched on */
function rivetSecCfgProviders(array $ctx): array
{
    $out = [];
    try {
        foreach (rivetRmmModule($ctx['mysqli'])->securityProviders()->all() as $p) {
            $out[$p->id()] = $p->label();
        }
    } catch (\Throwable $e) {
        error_log('Security providers unavailable: ' . get_class($e));
    }

    return $out;
}

function rivetSecCfgStatusPill(string $status): string
{
    return match ($status) {
        'draft' => rivetRmmUiPill('off', 'Draft'),
        'validated' => rivetRmmUiPill('ok', 'Validated'),
        'published' => rivetRmmUiPill('ok', 'Published'),
        'pending' => rivetRmmUiPill('warn', 'Waiting for approval'),
        'approved', 'not_required' => rivetRmmUiPill('ok', $status === 'approved' ? 'Approved' : 'No approval needed'),
        'rejected' => rivetRmmUiPill('crit', 'Rejected'),
        default => rivetRmmUiPill('off', ucfirst(str_replace('_', ' ', $status))),
    };
}

/** Profiles list and the new-profile form. */
function rivetSecCfgProfilesPage(array $ctx, array $clients, int $clientId): string
{
    $page = '/admin/config_profiles.php';
    $o = rmmxHead('file-code', 'Profiles and templates', 'A profile is the configuration of a security tool for one client. Write it as a draft, validate it, then publish a numbered revision; a technician\'s revision waits for a super administrator or manager to approve it.');
    $o .= rivetSecClientPicker($page, $clients, $clientId);
    if ($clientId < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $v = rivetSecCfgProfiles($ctx, $clientId);
    if ($v['error'] !== '') {
        return $o . rivetSecError($v['error']);
    }
    $edit = rivetSecCan($ctx, 'config.edit', $clientId);
    $return = $page . '?client_id=' . $clientId;
    $by = static fn (string $st): int => count(array_filter($v['items'], static fn (array $p): bool => (string) ($p['status'] ?? '') === $st));
    $o .= rmmxKpiGrid([
        ['icon' => 'fa-file-code', 'label' => 'Profiles', 'value' => count($v['items']), 'tone' => 'info'],
        ['icon' => 'fa-pencil-alt', 'label' => 'Drafts', 'value' => $by('draft'), 'sub' => 'Not validated yet', 'tone' => 'neutral'],
        ['icon' => 'fa-check-circle', 'label' => 'Validated', 'value' => $by('validated'), 'sub' => 'Ready to publish', 'tone' => 'ok'],
        ['icon' => 'fa-rocket', 'label' => 'Published', 'value' => $by('published'), 'sub' => 'A numbered revision exists', 'tone' => 'ok'],
    ]);
    if ($v['items'] === []) {
        $o .= rmmxEmpty('file-code', 'No profiles yet', $edit ? 'A profile holds the settings of a security tool for this client. Create the first one below.' : 'Nobody has written a profile for this client yet.', $edit ? '<a class="btn btn-primary" href="#np_name" onclick="document.getElementById(\'np_name\').focus()"><i class="fas fa-plus me-1" aria-hidden="true"></i>New profile</a>' : '');
    } else {
        $rows = [];
        foreach ($v['items'] as $p) {
            $q = '?client_id=' . $clientId . '&profile_id=' . (int) $p['id'];
            $applies = ucfirst((string) $p['layer']) . (($p['layer_ref'] ?? '') !== '' ? ' ' . (string) $p['layer_ref'] : '');
            $acts = '<a class="btn btn-sm btn-outline-secondary" href="/admin/config_editor.php' . $q . '">' . ($edit ? 'Edit' : 'View') . '</a> <a class="btn btn-sm btn-outline-secondary" href="/admin/config_revisions.php' . $q . '">Revisions</a>'
                . ($edit ? ' ' . rivetRmmAutoActionForm('config_mgmt', 'config_profile_delete', ['client_id' => $clientId, 'profile_id' => (int) $p['id']], $ctx['csrf'], $return, 'Delete', 'btn btn-sm btn-outline-danger', 'Delete the profile "' . (string) $p['name'] . '"? Published revisions stay.') : '');
            $rows[] = ['cells' => [rmmH((string) $p['name']), rmmH(rivetSecProvLabel((string) $p['provider'])), rmmH($applies), rmmH(strtoupper((string) $p['format'])), rivetSecCfgStatusPill((string) $p['status']), rmmxWhen($p['updated_at'] ?? null), '<div class="d-flex flex-wrap" style="gap:4px">' . $acts . '</div>'],
                'sort' => [(string) $p['name'], (string) $p['provider'], $applies, (string) $p['format'], (string) $p['status'], strtotime((string) ($p['updated_at'] ?? '')) ?: 0], 'filters' => ['tool' => (string) $p['provider'], 'state' => (string) $p['status'], 'applies' => (string) $p['layer']],
                'detail' => '<div class="mb-3">' . rivetSecCfgStatusPill((string) $p['status']) . '</div>' . rivetSecDl(['Name' => rmmH((string) $p['name']), 'Tool' => rmmH(rivetSecProvLabel((string) $p['provider'])), 'Applies to' => rmmH($applies), 'Format' => rmmH(strtoupper((string) $p['format'])), 'Changed' => rmmxWhen($p['updated_at'] ?? null)])
                    . rivetSecExtraFields($p, ['name', 'provider', 'layer', 'layer_ref', 'format', 'status', 'updated_at', 'client_id', 'body']) . '<h3 class="h6 mt-3">Open</h3><div class="d-flex flex-wrap" style="gap:6px">' . $acts . '</div>', 'title' => (string) $p['name']];
        }
        $o .= rmmxTabCounts(['config_profiles.php' => count($rows) < 100 ? count($rows) : null]) . rmmxDataTable(['id' => 'cfg-profiles', 'label' => 'profiles', 'cols' => [['label' => 'Name', 'sort' => 'text'], ['label' => 'Tool', 'sort' => 'text'], ['label' => 'Applies to', 'sort' => 'text', 'hide' => true], ['label' => 'Format', 'sort' => 'text', 'hide' => true],
            ['label' => 'State', 'sort' => 'text'], ['label' => 'Changed', 'sort' => 'date', 'hide' => true], ['label' => 'Actions', 'hide' => true]], 'rows' => $rows, 'search' => 'Search profiles...',
            'filters' => [['key' => 'tool', 'label' => 'Tool'], ['key' => 'state', 'label' => 'State'], ['key' => 'applies', 'label' => 'Applies to']]]) . rivetRmmAutoConfirmModal();
    }
    if ($edit) {
        $prov = rivetSecCfgProviders($ctx);
        $o .= '<div class="card"><div class="card-header"><h4 class="card-title mb-0">New profile</h4></div><div class="card-body"><form method="post" action="/agent/post/config_mgmt.php" autocomplete="off">' . rivetRmmAutoHidden($ctx['csrf'], $return)
            . '<input type="hidden" name="action" value="config_profile_create"><input type="hidden" name="client_id" value="' . $clientId . '"><div class="row g-3">'
            . '<div class="col-md-4"><label class="form-label" for="np_name">Name</label><input class="form-control" id="np_name" name="name" maxlength="120" required></div>'
            . '<div class="col-md-4"><label class="form-label" for="np_prov">Tool</label><select class="form-select" id="np_prov" name="provider">';
        foreach ($prov as $id => $label) {
            $o .= '<option value="' . rmmH($id) . '">' . rmmH($label) . '</option>';
        }
        $o .= '</select></div><div class="col-md-4"><label class="form-label" for="np_fmt">Format</label><select class="form-select" id="np_fmt" name="format"><option value="json">JSON</option></select><div class="form-text">ClamAV settings are JSON: {"clamd.MaxThreads": 8}.</div></div>'
            . '<div class="col-12"><label class="form-label" for="np_body">Settings</label><textarea class="form-control font-monospace" id="np_body" name="body" rows="8" required>{}</textarea></div></div>'
            . '<button class="btn btn-primary mt-3"><i class="fas fa-plus me-1" aria-hidden="true"></i>Create draft</button><div class="form-text">Applies to every computer of this client. Passwords never go in a profile.</div></form></div></div>';
    }

    return $o;
}

/** The editor of one profile: body, validate, publish. */
function rivetSecCfgEditorPage(array $ctx, array $clients, int $clientId, int $profileId): string
{
    $page = '/admin/config_editor.php';
    $o = rmmxHead('edit', 'Editor', 'Edit the draft, check it with Validate, and Publish to make a numbered revision. Nothing reaches a computer until a revision is approved and deployed.');
    $o .= rivetSecClientPicker($page, $clients, $clientId);
    if ($clientId < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $r = $profileId > 0 ? rivetSecApi($ctx, 'GET', ['security_config', 'profiles', $profileId], ['client_id' => (string) $clientId]) : null;
    if ($r === null || !$r['ok']) {
        return $o . ($r === null ? rmmxEmpty('file-code', 'Choose a profile', 'Open one from Profiles and templates.', '<a class="btn btn-primary" href="/admin/config_profiles.php?client_id=' . $clientId . '">Profiles</a>')
            : rivetSecError($r['error'] !== '' ? $r['error'] : 'That profile was not found.'));
    }
    $p = $r['data'];
    $edit = rivetSecCan($ctx, 'config.edit', $clientId);
    $return = $page . '?client_id=' . $clientId . '&profile_id=' . $profileId;
    $hint = '';
    try {
        $prov = rivetRmmModule($ctx['mysqli'])->securityProviders()->get((string) $p['provider']);
        if ($prov !== null) {
            $keys = [];
            foreach ($prov->configSchema() as $k => $f) {
                $keys[] = '<code>' . rmmH($k) . '</code>';
            }
            $hint = '<details class="mt-2"><summary class="small">Settings this tool accepts</summary><p class="small mt-1">' . implode(' ', array_slice($keys, 0, 80)) . '</p></details>';
        }
    } catch (\Throwable $e) {
        error_log('Provider schema unavailable: ' . get_class($e));
    }
    $o .= '<div class="card"><div class="card-header d-flex align-items-center"><h4 class="card-title mb-0 me-auto">' . rmmH((string) $p['name']) . ' <span class="text-muted small">' . rmmH(rivetSecProvLabel((string) $p['provider'])) . ' · ' . rmmH(strtoupper((string) $p['format'])) . '</span></h4>' . rivetSecCfgStatusPill((string) $p['status']) . '</div><div class="card-body">'
        . '<form method="post" action="/agent/post/config_mgmt.php" autocomplete="off">' . rivetRmmAutoHidden($ctx['csrf'], $return) . '<input type="hidden" name="client_id" value="' . $clientId . '"><input type="hidden" name="profile_id" value="' . $profileId . '">'
        . '<label class="form-label" for="cfg_body">Settings</label><textarea class="form-control font-monospace" id="cfg_body" name="body" rows="16"' . ($edit ? '' : ' readonly') . ' spellcheck="false">' . rmmH((string) $p['body']) . '</textarea>' . $hint;
    if ($edit) {
        // Publish sends the fingerprint of the draft shown here, so a draft somebody changed meanwhile is not published unseen; the button says when publishing also approves.
        $by = rivetSecApi($ctx, 'GET', ['security_config', 'profiles', $profileId, 'publish_outcome'], ['client_id' => (string) $clientId]);
        $publish = $by['ok'] && ($by['data']['outcome'] ?? '') === \RivetCore\Security\Config\ConfigApprovalService::APPROVED ? 'Approve and publish' : 'Publish';
        $o .= '<input type="hidden" name="content_hash" value="' . rmmH((string) ($p['content_hash'] ?? '')) . '">' . rivetSecCfgDraftDiff($ctx, $clientId, $profileId, (string) $p['body']);
        $first = $by['ok'] && ($by['data']['outcome'] ?? '') === \RivetCore\Security\Config\ConfigApprovalService::PENDING ? rivetSecCfgWaitsOn($ctx, $clientId, $profileId) : null;
        if ($first !== null) {
            $o .= '<div class="alert alert-warning mt-3 mb-0" role="status">' . rmmH('Approve ' . $first['who'] . ' revision #' . $first['number'] . ' first.') . ' Publishing now would wait for approval, and you cannot approve your own change. '
                . '<a href="/admin/config_revisions.php?client_id=' . $clientId . '&amp;profile_id=' . $profileId . '&amp;revision_id=' . $first['id'] . '#rmmx-revision">See the revision</a> · <a href="/admin/config_approvals.php?client_id=' . $clientId . '">Pending approvals</a></div>';
        }
        $o .= '<div class="mt-3 d-flex flex-wrap" style="gap:8px"><button class="btn btn-primary" name="action" value="config_profile_save"><i class="fas fa-save me-1" aria-hidden="true"></i>Save draft</button>'
            . '<button class="btn btn-outline-secondary" name="action" value="config_profile_validate">Validate</button>'
            . '<button class="btn btn-outline-success" name="action" value="config_profile_publish" title="Make a numbered revision from the saved draft">' . $publish . '</button></div>'
            . '<div class="form-text">Validate and Publish use the saved draft: save first.</div>';
    }

    return $o . '</form></div></div>';
}

/**
 * For a super administrator whose publish would wait: the newest revision somebody else published that is still unapproved. A publish carries everything
 * written since the last approved revision, so that one has to be approved first. null when nothing of the sort is in the way.
 *
 * @return array{id:int,number:int,who:string}|null
 */
function rivetSecCfgWaitsOn(array $ctx, int $clientId, int $profileId): ?array
{
    if (rivetSecConfigRole($ctx['mysqli'], $ctx['uid']) !== 'super_admin') {
        return null;
    }
    $list = rivetSecApi($ctx, 'GET', ['security_config', 'profiles', $profileId, 'revisions'], ['client_id' => (string) $clientId]);
    $found = null;
    foreach ($list['ok'] ? (array) ($list['data']['items'] ?? []) : [] as $v) {
        if (($v['approval']['status'] ?? '') === 'pending' && (int) $v['created_by'] !== $ctx['uid'] && ($found === null || (int) $v['number'] > $found['number'])) {
            $who = ($v['created_by_role'] ?? '') === 'manager' ? "the manager's" : "the technician's";
            $found = ['id' => (int) $v['id'], 'number' => (int) $v['number'], 'who' => $who];
        }
    }

    return $found;
}

/** What publishing would change: the saved draft against the newest revision. */
function rivetSecCfgDraftDiff(array $ctx, int $clientId, int $profileId, string $draft): string
{
    $q = ['client_id' => (string) $clientId];
    $list = rivetSecApi($ctx, 'GET', ['security_config', 'profiles', $profileId, 'revisions'], $q);
    if (!$list['ok']) {
        return '<p class="alert alert-warning mt-3">The newest revision could not be read, so the draft is not compared with it.</p>';
    }
    $newest = null;
    foreach ((array) ($list['data']['items'] ?? []) as $v) {
        if ($newest === null || (int) $v['number'] > (int) $newest['number']) {
            $newest = $v;
        }
    }
    if ($newest === null) {
        return '<p class="small text-muted mt-3">Not published yet: publishing makes revision 1.</p>';
    }
    $rev = rivetSecApi($ctx, 'GET', ['security_config', 'revisions', (int) $newest['id']], $q);
    if (!$rev['ok']) {
        return '<p class="alert alert-warning mt-3">Revision ' . (int) $newest['number'] . ' could not be read, so the draft is not compared with it.</p>';
    }
    $old = (string) ($rev['data']['body'] ?? '');
    $diff = str_replace("\r", '', $old) === str_replace("\r", '', $draft) ? '<p class="text-muted small mb-0">The same as revision ' . (int) $newest['number'] . '.</p>' : rivetSecLineDiff($old, $draft);

    return '<details class="mt-3"' . ($diff !== '' && str_contains($diff, '<pre>') ? ' open' : '') . '><summary>Saved draft compared with revision ' . (int) $newest['number'] . '</summary><div class="mt-2">' . $diff . '</div></details>';
}

/** A line diff of two texts as escaped HTML (added lines green, removed red). A text of over 20,000 lines, or a very large changed part, is not compared and says so. */
function rivetSecLineDiff(string $old, string $new): string
{
    // counted before splitting: splitting millions of lines would use up the memory on its own
    if ($old !== $new && max(substr_count($old, "\n"), substr_count($new, "\n")) >= 20000) {
        return '<p class="alert alert-warning">These revisions differ, but they are too large to compare line by line. Read the full settings.</p>';
    }
    $a = explode("\n", str_replace("\r", '', $old));
    $b = explode("\n", str_replace("\r", '', $new));
    if ($a === $b) {
        return '<p class="text-muted small">No change from the revision before it.</p>';
    }
    // The unchanged start and end need no comparison; only the part in between is matched line by line.
    $n = count($a);
    $m = count($b);
    $pre = 0;
    while ($pre < $n && $pre < $m && $a[$pre] === $b[$pre]) {
        $pre++;
    }
    $post = 0;
    while ($post < $n - $pre && $post < $m - $pre && $a[$n - 1 - $post] === $b[$m - 1 - $post]) {
        $post++;
    }
    $tail = array_slice($a, $n - $post);
    $head = array_slice($a, 0, $pre);
    $a = array_slice($a, $pre, $n - $pre - $post);
    $b = array_slice($b, $pre, $m - $pre - $post);
    $n = count($a);
    $m = count($b);
    if (($n + 1) * ($m + 1) > 1000000) {
        return '<p class="alert alert-warning">These revisions differ, but the changed part is too large to compare line by line. Read the full settings.</p>';
    }
    $l = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $l[$i][$j] = $a[$i] === $b[$j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
        }
    }
    $same = static fn (array $lines): string => implode('', array_map(static fn (string $x): string => rmmH($x) . "\n", $lines));
    $o = $same($head);
    $i = $j = 0;
    while ($i < $n || $j < $m) {
        if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
            $o .= rmmH($a[$i]) . "\n";
            $i++;
            $j++;
        } elseif ($j < $m && ($i >= $n || $l[$i][$j + 1] > $l[$i + 1][$j])) {
            $o .= '<span class="rmmx-diff-add">+ ' . rmmH($b[$j]) . '</span>';
            $j++;
        } else {
            $o .= '<span class="rmmx-diff-del">- ' . rmmH($a[$i]) . '</span>';
            $i++;
        }
    }

    return '<pre>' . $o . $same($tail) . '</pre>';
}

function rivetSecCfgRevisionsPage(array $ctx, array $clients, int $clientId, int $profileId, int $revisionId): string
{
    $page = '/admin/config_revisions.php';
    $o = rmmxHead('history', 'Revisions', 'Published revisions never change. Each one shows who published it and whether it has been approved.');
    $o .= rivetSecClientPicker($page, $clients, $clientId);
    if ($clientId < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $profiles = rivetSecCfgProfiles($ctx, $clientId);
    if ($profileId < 1 && $profiles['items'] !== []) {
        $profileId = (int) $profiles['items'][0]['id'];   // open the first profile instead of an empty page
    }
    $o .= '<form method="get" action="' . $page . '" class="d-flex align-items-end mb-3" style="gap:8px"><input type="hidden" name="client_id" value="' . $clientId . '"><div><label class="form-label small mb-0" for="rp">Profile</label><select class="form-select form-select-sm" id="rp" name="profile_id" data-sec-autosubmit>';
    $o .= '<option value="0">Choose...</option>';
    foreach ($profiles['items'] as $p) {
        $o .= '<option value="' . (int) $p['id'] . '"' . ((int) $p['id'] === $profileId ? ' selected' : '') . '>' . rmmH((string) $p['name']) . ' (' . rmmH((string) $p['provider']) . ')</option>';
    }
    $o .= '</select></div><noscript><button class="btn btn-sm btn-outline-secondary">Show</button></noscript></form><script nonce="' . rmmH($GLOBALS['csp_nonce'] ?? '') . '">document.querySelectorAll("[data-sec-autosubmit]").forEach(function(s){s.addEventListener("change",function(){s.form.submit();});});</script>';
    if ($profileId < 1) {
        return $o . rmmxEmpty('history', 'Choose a profile', 'Pick one above to see its revisions.');
    }
    $r = rivetSecApi($ctx, 'GET', ['security_config', 'profiles', $profileId, 'revisions'], ['client_id' => (string) $clientId]);
    if (!$r['ok']) {
        return $o . rivetSecError($r['error'] !== '' ? $r['error'] : 'Revisions could not be read.');
    }
    $items = is_array($r['data']['items'] ?? null) ? $r['data']['items'] : [];
    if ($items === []) {
        return $o . rmmxEmpty('history', 'No revisions yet', 'Publish the draft in the Editor to make the first one.');
    }
    $read = function (int $id) use ($ctx, $clientId): ?array {
        $rv = rivetSecApi($ctx, 'GET', ['security_config', 'revisions', $id], ['client_id' => (string) $clientId]);

        return $rv['ok'] && is_array($rv['data']) ? $rv['data'] : null;
    };
    // The newest 15 get a diff in their drawer; one more body is read so the 15th has something to compare against.
    $bodies = [];
    foreach (array_slice($items, 0, 16) as $v) {
        $rv0 = $read((int) $v['id']);
        $bodies[(int) $v['id']] = $rv0 !== null ? (string) ($rv0['body'] ?? '') : null;
    }
    $changes = function (int $number, ?array $prev, ?string $pb, string $body): string {
        if ($prev === null && $number > 1) {
            return '<p class="text-muted small mt-3">The comparison with revision ' . ($number - 1) . ' is not available here: only the newest 50 revisions are listed.</p><h3 class="h6 mt-3">Full settings</h3><pre>' . rmmH($body) . '</pre>';
        }
        if ($prev !== null && $pb === null) {
            return '<h3 class="h6 mt-3">Full settings</h3><pre>' . rmmH($body) . '</pre>';
        }

        return '<h3 class="h6 mt-3">' . ($prev !== null ? 'Changes from revision ' . (int) $prev['number'] : 'First revision') . '</h3>' . rivetSecLineDiff($prev !== null ? (string) $pb : '', $body)
            . '<h3 class="h6 mt-3">Full settings</h3><pre>' . rmmH($body) . '</pre>';
    };
    $base = $page . '?client_id=' . $clientId . '&profile_id=' . $profileId;
    $byNumber = [];
    foreach ($items as $v) {
        $byNumber[(int) $v['number']] = $v;
    }
    $rows = [];
    foreach ($items as $i => $v) {
        $ap = is_array($v['approval'] ?? null) ? $v['approval'] : [];
        $apSt = (string) ($ap['status'] ?? '');
        $prev = $byNumber[(int) $v['number'] - 1] ?? null;
        $body = $bodies[(int) $v['id']] ?? null;
        $diff = '<p class="mt-3"><a class="btn btn-sm btn-outline-secondary" href="' . rmmH($base . '&revision_id=' . (int) $v['id']) . '#rmmx-revision">Show the changes in revision ' . (int) $v['number'] . '</a></p>';
        if ($i < 15 && $body !== null) {
            $diff = $changes((int) $v['number'], $prev, $prev !== null ? ($bodies[(int) $prev['id']] ?? null) : '', $body);
        }
        $rows[] = ['cells' => ['<strong>' . (int) $v['number'] . '</strong>', rmmH((string) ($v['created_by_role'] ?? '')), rmmxWhen($v['created_at'] ?? null), '<span class="font-monospace small">' . rmmH(substr((string) $v['content_hash'], 0, 12)) . '</span>',
                rivetSecCfgStatusPill($apSt) . (($ap['reason'] ?? '') !== '' ? '<div class="small text-muted">' . rmmH((string) $ap['reason']) . '</div>' : '')],
            'sort' => [(int) $v['number'], (string) ($v['created_by_role'] ?? ''), strtotime((string) ($v['created_at'] ?? '')) ?: 0, (string) $v['content_hash'], $apSt], 'filters' => ['approval' => $apSt, 'by' => (string) ($v['created_by_role'] ?? '')],
            'detail' => '<div class="mb-3">' . rivetSecCfgStatusPill($apSt) . '</div>' . rivetSecDl(['Revision' => '#' . (int) $v['number'], 'Published by' => rmmH((string) ($v['created_by_role'] ?? '')), 'When' => rmmxWhen($v['created_at'] ?? null), 'Fingerprint' => '<span class="font-monospace">' . rmmH((string) $v['content_hash']) . '</span>', 'Decision reason' => rmmH((string) ($ap['reason'] ?? ''))]) . $diff,
            'title' => 'Revision ' . (int) $v['number']];
    }
    $o .= rmmxTabCounts(['config_revisions.php' => count($rows) < 50 ? count($rows) : null]) . rmmxDataTable(['id' => 'cfg-revisions', 'label' => 'revisions', 'rows' => $rows, 'per_page' => 15, 'search' => 'Search revisions...',
        'cols' => [['label' => '#', 'sort' => 'num'], ['label' => 'Published by', 'sort' => 'text', 'hide' => true], ['label' => 'When', 'sort' => 'date'], ['label' => 'Fingerprint', 'hide' => true], ['label' => 'Approval', 'sort' => 'text']],
        'filters' => [['key' => 'approval', 'label' => 'Approval'], ['key' => 'by', 'label' => 'Published by']], 'detail_label' => 'Diff']);
    if (count($items) >= 50) {
        $o .= '<p class="text-muted small">Only the newest 50 revisions are listed.</p>';
    }
    if ($revisionId > 0) {
        $sel = $read($revisionId);
        if ($sel !== null && (int) ($sel['profile_id'] ?? 0) === $profileId) {
            $prev = $byNumber[(int) $sel['number'] - 1] ?? null;
            $pr = $prev !== null ? $read((int) $prev['id']) : null;
            $o .= '<div class="card rmmx-revision" id="rmmx-revision"><div class="card-header"><h4 class="card-title mb-0">Revision ' . (int) $sel['number'] . '</h4></div><div class="card-body">'
                . $changes((int) $sel['number'], $prev, $prev === null ? '' : ($pr !== null ? (string) ($pr['body'] ?? '') : null), (string) ($sel['body'] ?? '')) . '</div></div>';
        }
    }

    return $o;
}

/** Revisions waiting for a decision, across the client's profiles. */
function rivetSecCfgApprovalsPage(array $ctx, array $clients, int $clientId): string
{
    $page = '/admin/config_approvals.php';
    $o = rmmxHead('check-double', 'Pending approvals', 'A technician\'s revision needs a super administrator or manager. You can never approve or reject your own.');
    $o .= rivetSecClientPicker($page, $clients, $clientId);
    if ($clientId < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $q = rivetSecApi($ctx, 'GET', ['security_config', 'revisions'], ['client_id' => (string) $clientId, 'approval' => 'pending', 'limit' => '100']);
    if (!$q['ok']) {
        return $o . rivetSecError($q['error'] !== '' ? $q['error'] : 'Approvals could not be read.');
    }
    $rows = [];
    foreach (is_array($q['data']['items'] ?? null) ? $q['data']['items'] : [] as $v) {
        $rows[] = [['id' => (int) $v['profile_id'], 'name' => (string) ($v['profile_name'] ?? 'Profile removed'), 'provider' => (string) $v['provider'], 'gone' => ($v['profile_name'] ?? null) === null], $v];
    }
    if ($rows === []) {
        return $o . rmmxEmpty('check-circle', 'Nothing waiting', 'Revisions that need approval appear here.');
    }
    $decide = rivetSecCan($ctx, 'config.approve', $clientId);
    $return = $page . '?client_id=' . $clientId;
    $trs = [];
    foreach ($rows as [$p, $v]) {
        $own = (int) ($v['created_by'] ?? 0) === $ctx['uid'];
        $view = !empty($p['gone']) ? '' : '<a href="/admin/config_revisions.php?client_id=' . $clientId . '&profile_id=' . (int) $p['id'] . '&revision_id=' . (int) $v['id'] . '#rmmx-revision" class="btn btn-sm btn-primary">View changes</a>';
        $act = '';
        if ($own) {
            $act = '<span class="text-muted small">Your own change: someone else decides.</span>';
        } elseif ($decide) {
            $act = !empty($p['gone']) ? '<span class="text-muted small">Profile deleted: there is nothing to decide.</span>' : '<form method="post" action="/agent/post/config_mgmt.php" class="d-flex align-items-center" style="gap:6px">' . rivetRmmAutoHidden($ctx['csrf'], $return) . '<input type="hidden" name="client_id" value="' . $clientId . '"><input type="hidden" name="revision_id" value="' . (int) $v['id'] . '">'
                . '<label class="visually-hidden" for="rs' . (int) $v['id'] . '">Reason</label><input class="form-control form-control-sm" id="rs' . (int) $v['id'] . '" name="reason" maxlength="200" placeholder="Reason (optional)">'
                . '<button class="btn btn-sm btn-success" name="action" value="config_revision_approve">Approve</button><button class="btn btn-sm btn-outline-danger" name="action" value="config_revision_reject">Reject</button></form>';
        }
        $role = (string) ($v['created_by_role'] ?? '');
        $trs[] = ['cells' => [rmmH((string) $p['name']) . '<div class="small text-muted">' . rmmH(rivetSecProvLabel((string) $p['provider'])) . '</div>', '#' . (int) $v['number'], rmmH($role), rmmxWhen($v['created_at'] ?? null), '<div class="d-flex flex-wrap align-items-center" style="gap:6px">' . $view . $act . '</div>'],
            'sort' => [(string) $p['name'], (int) $v['number'], $role, strtotime((string) ($v['created_at'] ?? '')) ?: 0], 'filters' => ['tool' => (string) $p['provider'], 'by' => $role],
            'detail' => rivetSecDl(['Profile' => rmmH((string) $p['name']), 'Tool' => rmmH(rivetSecProvLabel((string) $p['provider'])), 'Revision' => '#' . (int) $v['number'], 'Published by' => rmmH($role), 'When' => rmmxWhen($v['created_at'] ?? null), 'Fingerprint' => '<span class="font-monospace">' . rmmH((string) ($v['content_hash'] ?? '')) . '</span>'])
                . rivetSecExtraFields($v, ['id', 'profile_id', 'profile_name', 'provider', 'number', 'created_by', 'created_by_role', 'created_at', 'content_hash', 'client_id']) . '<p>' . $view . '</p><h3 class="h6 mt-3">Decision</h3>' . ($act !== '' ? $act : '<span class="text-muted small">You cannot decide this one.</span>'), 'title' => $p['name'] . ' #' . (int) $v['number']];
    }

    return $o . rmmxTabCounts(['config_approvals.php' => count($trs) < 100 ? count($trs) : null]) . rmmxDataTable(['id' => 'cfg-approvals', 'label' => 'revisions waiting', 'rows' => $trs, 'search' => 'Search profile...',
        'cols' => [['label' => 'Profile', 'sort' => 'text'], ['label' => 'Revision', 'sort' => 'num'], ['label' => 'Published by', 'sort' => 'text', 'hide' => true], ['label' => 'When', 'sort' => 'date', 'hide' => true], ['label' => 'Decision', 'hide' => true]],
        'filters' => [['key' => 'tool', 'label' => 'Tool'], ['key' => 'by', 'label' => 'Published by']]]);
}

// ---------------------------------------------------------------- Configuration management: deployments and drift

function rivetSecDepStatePill(string $s): string
{
    $kind = match ($s) {
        'successful' => 'ok',
        'failed', 'rolled_back' => 'crit',
        'canceled', 'draft', 'offline' => 'off',
        default => 'warn',
    };

    return rivetRmmUiPill($kind, ucfirst(str_replace('_', ' ', $s)));
}

/**
 * Computers for a new deployment: one row each with Include and Test first, a search box, "select all shown" and a running count.
 *
 * @param array<int,array<string,mixed>> $devs device id => hostname, os, last_checkin_at
 */
function rivetSecDevicePicker(array $devs, bool $cut): string
{
    $o = '<fieldset class="mb-3" data-dp><legend class="form-label">Computers</legend><div class="form-text mb-2">Computers marked "Test first" get it first; the rest wait until you promote.</div>'
        . '<div class="d-flex flex-wrap align-items-center mb-2" style="gap:.75rem"><input type="search" class="form-control form-control-sm" style="max-width:18rem" data-dp-search placeholder="Search computers..." aria-label="Search computers" autocomplete="off">'
        . '<label class="form-check mb-0"><input type="checkbox" class="form-check-input" data-dp-all><span class="form-check-label">Select all shown</span></label><span class="small text-muted" data-dp-count aria-live="polite"></span></div>'
        . '<div class="table-responsive" style="max-height:20rem;overflow-y:auto"><table class="table table-sm table-vcenter mb-0"><thead><tr><th scope="col">Computer</th><th scope="col" class="rmmx-hide-sm">System</th><th scope="col" class="rmmx-hide-sm">Last check-in</th><th scope="col" class="text-center">Include</th><th scope="col" class="text-center">Test first</th></tr></thead><tbody>';
    foreach ($devs as $id => $d) {
        $name = (string) $d['hostname'] !== '' ? (string) $d['hostname'] : 'Device ' . $id;
        $seen = !empty($d['last_checkin_at']) ? rmmxWhen(str_replace(' ', 'T', (string) $d['last_checkin_at']) . 'Z') : 'never';
        $o .= '<tr data-dp-row><td>' . rmmH($name) . '</td><td class="rmmx-hide-sm">' . rmmH((string) ($d['os'] ?? '')) . '</td><td class="rmmx-hide-sm">' . $seen . '</td>'
            . '<td class="text-center"><input type="checkbox" class="form-check-input" name="device_ids[]" value="' . (int) $id . '" data-dp-inc aria-label="Include ' . rmmH($name) . '"></td>'
            . '<td class="text-center"><input type="checkbox" class="form-check-input" name="test_device_ids[]" value="' . (int) $id . '" data-dp-test aria-label="Test first on ' . rmmH($name) . '"></td></tr>';
    }
    $o .= '</tbody></table></div>' . ($cut ? '<p class="small text-muted mt-1">Only the first 300 computers by name are listed.</p>' : '') . '</fieldset>';

    return $o . '<script nonce="' . rmmH($GLOBALS['csp_nonce'] ?? '') . '">document.querySelectorAll("[data-dp]").forEach(function(f){'
        . 'var rows=[].slice.call(f.querySelectorAll("[data-dp-row]")),all=f.querySelector("[data-dp-all]"),q=f.querySelector("[data-dp-search]"),n=f.querySelector("[data-dp-count]");'
        . 'function box(r,a){return r.querySelector("["+a+"]");}'
        . 'function count(){var i=0,t=0;rows.forEach(function(r){if(box(r,"data-dp-inc").checked){i++;if(box(r,"data-dp-test").checked){t++;}}});n.textContent=i+" selected"+(t?", "+t+" first":"");'
        . 'var shown=rows.filter(function(r){return !r.hidden;});all.checked=shown.length>0&&shown.every(function(r){return box(r,"data-dp-inc").checked;});}'
        . 'all.addEventListener("change",function(){rows.forEach(function(r){if(!r.hidden){box(r,"data-dp-inc").checked=all.checked;if(!all.checked){box(r,"data-dp-test").checked=false;}}});count();});'
        . 'q.addEventListener("input",function(){var v=q.value.trim().toLowerCase();rows.forEach(function(r){r.hidden=v!==""&&r.textContent.toLowerCase().indexOf(v)<0;});count();});'
        . 'f.addEventListener("change",function(e){var r=e.target.closest("[data-dp-row]");if(r){if(e.target.hasAttribute("data-dp-test")&&e.target.checked){box(r,"data-dp-inc").checked=true;}'
        . 'if(e.target.hasAttribute("data-dp-inc")&&!e.target.checked){box(r,"data-dp-test").checked=false;}}count();});'
        . 'count();});</script>';
}

function rivetSecCfgDeploymentsPage(array $ctx, array $clients, int $clientId, int $depId): string
{
    $page = '/admin/config_deployments.php';
    $o = rmmxHead('rocket', 'Deployments', 'A deployment sends one approved revision to chosen computers. With test computers it goes to them first and waits for you to promote it to the rest. Each computer checks the result and reports back.');
    $o .= rivetSecClientPicker($page, $clients, $clientId);
    if ($clientId < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $deploy = rivetSecCan($ctx, 'config.deploy', $clientId);
    $return = $page . '?client_id=' . $clientId;
    if ($depId > 0) {
        return $o . rivetSecCfgDeploymentDetail($ctx, $clientId, $depId, $deploy, $page);
    }
    $rv = rivetSecApi($ctx, 'GET', ['security_config', 'revisions'], ['client_id' => (string) $clientId, 'approval' => 'all', 'limit' => '200']);
    $revMap = [];
    foreach ($rv['ok'] && is_array($rv['data']['items'] ?? null) ? $rv['data']['items'] : [] as $v) {
        $revMap[(int) $v['id']] = $v;
    }
    $dl = rivetSecApi($ctx, 'GET', ['security_config', 'deployments'], ['client_id' => (string) $clientId, 'limit' => '50']);
    if (!$dl['ok']) {
        return $o . rivetSecError($dl['error'] !== '' ? $dl['error'] : 'Deployments could not be read.');
    }
    $rows = [];
    foreach (is_array($dl['data']['items'] ?? null) ? $dl['data']['items'] : [] as $d) {
        $r0 = $revMap[(int) $d['revision_id']] ?? null;
        $rows[] = ['id' => (int) $d['id'], 'state' => (string) $d['state'], 'scheduled_at' => $d['scheduled_at'] ?? '', 'created_at' => $d['created_at'] ?? null, 'number' => $r0['number'] ?? null,
            'name' => $r0 !== null ? ($r0['profile_name'] ?? null) : null, 'provider' => $r0['provider'] ?? ''];
    }
    if ($rows === []) {
        $o .= rmmxEmpty('rocket', 'No deployments yet', $deploy ? 'Create one below from an approved revision.' : 'Nothing has been deployed for this client.');
    } else {
        $trs = [];
        foreach ($rows as $d) {
            $open = '<a class="btn btn-sm btn-outline-secondary" href="' . $page . '?client_id=' . $clientId . '&deployment_id=' . (int) $d['id'] . '">Open</a>';
            $when = ($d['scheduled_at'] ?? '') !== '' && $d['state'] === 'scheduled' ? '<div class="small text-muted">' . rmmxWhen($d['scheduled_at']) . '</div>' : '';
            $trs[] = ['cells' => [(int) $d['id'], rmmH((string) ($d['name'] ?? 'Profile removed')) . '<div class="small text-muted">' . rmmH(rivetSecProvLabel((string) ($d['provider'] ?? ''))) . '</div>', $d['number'] !== null ? '#' . (int) $d['number'] : '-', rivetSecDepStatePill((string) $d['state']) . $when, rmmxWhen($d['created_at']), $open],
                'sort' => [(int) $d['id'], (string) ($d['name'] ?? ''), (int) ($d['number'] ?? 0), (string) $d['state'], strtotime((string) ($d['created_at'] ?? '')) ?: 0], 'filters' => ['state' => (string) $d['state'], 'tool' => (string) ($d['provider'] ?? '')],
                'detail' => rivetSecDl(['Deployment' => '#' . (int) $d['id'], 'Profile' => rmmH((string) ($d['name'] ?? 'Profile removed')), 'Revision' => $d['number'] !== null ? '#' . (int) $d['number'] : '', 'State' => rivetSecDepStatePill((string) $d['state']), 'Scheduled' => $when !== '' ? rmmxWhen($d['scheduled_at']) : '', 'Created' => rmmxWhen($d['created_at'])])
                    . '<p>Per-computer results, retry, roll back and promote are on the deployment page.</p>' . $open, 'title' => 'Deployment #' . (int) $d['id']];
        }
        $o .= rmmxTabCounts(['config_deployments.php' => count($trs) < 50 ? count($trs) : null]) . rmmxDataTable(['id' => 'cfg-deployments', 'label' => 'deployments', 'rows' => $trs, 'search' => 'Search deployments...',
            'cols' => [['label' => '#', 'sort' => 'num'], ['label' => 'Profile', 'sort' => 'text'], ['label' => 'Revision', 'sort' => 'num', 'hide' => true], ['label' => 'State', 'sort' => 'text'], ['label' => 'Created', 'sort' => 'date', 'hide' => true], ['label' => 'Open']],
            'filters' => [['key' => 'state', 'label' => 'State'], ['key' => 'tool', 'label' => 'Tool']]]);
    }
    if (!$deploy) {
        return $o;
    }
    // Create: approved revisions of this client's profiles and the client's computers.
    $revs = [];
    foreach ($revMap as $v) {
        if (in_array((string) ($v['approval']['status'] ?? ''), ['approved', 'not_required'], true)) {
            $revs[] = [['name' => (string) ($v['profile_name'] ?? 'Profile removed'), 'provider' => (string) $v['provider']], $v];
        }
    }
    $devs = [];
    $st = $ctx['mysqli']->prepare("SELECT device_id, hostname, os, last_checkin_at FROM endpoint_agent_devices WHERE client_id = ? AND link_state = 'linked' AND revoked_at IS NULL AND retired_at IS NULL ORDER BY hostname LIMIT 301");
    if ($st) {
        $st->bind_param('i', $clientId);
        $st->execute();
        $res = $st->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $devs[(int) $row['device_id']] = $row;
        }
        $st->close();
    }
    $cut = count($devs) > 300;
    $devs = array_slice($devs, 0, 300, true);
    if ($revs === [] || $devs === []) {
        return $o . '<div class="card"><div class="card-body text-muted">To deploy you need an approved revision (Revisions) and at least one enrolled computer of this client.</div></div>';
    }
    $o .= '<div class="card"><div class="card-header"><h4 class="card-title mb-0">New deployment</h4></div><div class="card-body"><form method="post" action="/agent/post/config_mgmt.php" autocomplete="off">' . rivetRmmAutoHidden($ctx['csrf'], $return)
        . '<input type="hidden" name="action" value="config_deployment_create"><input type="hidden" name="client_id" value="' . $clientId . '"><div class="mb-3"><label class="form-label" for="dp_rev">Revision</label><select class="form-select" id="dp_rev" name="revision_id">';
    foreach ($revs as [$p, $v]) {
        $o .= '<option value="' . (int) $v['id'] . '">' . rmmH((string) $p['name']) . ' (' . rmmH((string) $p['provider']) . ') revision ' . (int) $v['number'] . '</option>';
    }
    $o .= '</select></div>' . rivetSecDevicePicker($devs, $cut);
    $o .= '<button class="btn btn-primary"><i class="fas fa-plus me-1" aria-hidden="true"></i>Create draft deployment</button><div class="form-text">Creating does not send anything. Start it from the deployment page.</div></form></div></div>';

    return $o;
}

function rivetSecCfgDeploymentDetail(array $ctx, int $clientId, int $depId, bool $deploy, string $page): string
{
    $back = '<a class="btn btn-sm btn-outline-secondary mb-3" href="' . $page . '?client_id=' . $clientId . '">All deployments</a>';
    $r = rivetSecApi($ctx, 'GET', ['security_config', 'deployments', $depId], ['client_id' => (string) $clientId]);
    if (!$r['ok']) {
        return $back . rivetSecError($r['error'] !== '' ? $r['error'] : 'That deployment was not found.');
    }
    $d = $r['data'];
    $state = (string) ($d['state'] ?? '');
    $devs = is_array($d['devices'] ?? null) ? $d['devices'] : [];
    $names = rivetSecDevices($ctx['mysqli'], array_map(static fn (array $x): int => (int) $x['device_id'], $devs));
    $return = $page . '?client_id=' . $clientId . '&deployment_id=' . $depId;
    $btn = static fn (string $act, string $label, string $cls, array $extra = [], string $confirm = ''): string => rivetRmmAutoActionForm('config_mgmt', $act, ['client_id' => $clientId, 'deployment_id' => $depId] + $extra, $ctx['csrf'], $return, $label, 'btn btn-sm ' . $cls, $confirm);
    $o = $back . '<div class="card mb-3"><div class="card-header d-flex align-items-center"><h4 class="card-title mb-0 me-auto">Deployment #' . $depId . '</h4>' . rivetSecDepStatePill($state) . '</div><div class="card-body">';
    $counts = [];
    foreach ((array) ($d['counts'] ?? []) as $k => $n) {
        $counts[] = rmmH(ucfirst(str_replace('_', ' ', (string) $k))) . ': ' . (int) $n;
    }
    $o .= '<p class="text-muted mb-2">' . ($counts !== [] ? implode(' · ', $counts) : 'No computers.') . '</p>';
    if ($deploy) {
        $o .= '<div class="d-flex flex-wrap" style="gap:8px">';
        if ($state === 'draft') {
            $o .= $btn('config_deployment_start', 'Start', 'btn-primary', [], 'Start this deployment? Computers will be asked to apply the revision.');
        }
        if (in_array($state, ['successful', 'applying', 'verifying', 'queued', 'downloading', 'validating'], true) && array_filter($devs, static fn (array $x): bool => ($x['wave'] ?? '') === 'main' && ($x['state'] ?? '') === 'draft') !== []) {
            $o .= $btn('config_deployment_promote', 'Promote to the rest', 'btn-success', [], 'Promote? The remaining computers will be asked to apply the revision.');
        }
        if (!in_array($state, ['successful', 'failed', 'rolled_back', 'canceled'], true)) {
            $o .= $btn('config_deployment_cancel', 'Cancel', 'btn-outline-danger', [], 'Cancel this deployment? Computers that have not applied it yet will not.');
        }
        $o .= '</div>';
    }
    $o .= '</div></div>';
    if ($devs !== []) {
        $trs = [];
        foreach ($devs as $x) {
            $did = (int) $x['device_id'];
            $acts = '';
            if ($deploy && ($x['state'] ?? '') === 'failed') {
                $acts .= $btn('config_deployment_retry', 'Retry', 'btn-outline-secondary', ['device_id' => $did]) . ' ';
            }
            if ($deploy && ($x['state'] ?? '') === 'successful' && ($x['previous_revision_id'] ?? null) !== null) {
                $acts .= $btn('config_deployment_rollback', 'Roll back', 'btn-outline-danger', ['device_id' => $did], 'Roll this computer back to its previous revision?');
            }
            $hn = $names[$did]['hostname'] ?? '';
            $err = (string) ($x['error'] ?? '');
            $trs[] = ['cells' => [rivetSecDeviceLink($names, $did), rmmH(ucfirst((string) $x['wave'])), rivetSecDepStatePill((string) $x['state']), $err !== '' ? rmmH(mb_substr($err, 0, 140)) : '<span class="text-muted">-</span>', $acts],
                'sort' => [$hn, (string) $x['wave'], (string) $x['state'], $err], 'filters' => ['state' => (string) $x['state'], 'wave' => (string) $x['wave']],
                'detail' => '<div class="mb-3">' . rivetSecDepStatePill((string) $x['state']) . '</div>' . rivetSecDl(['Computer' => rivetSecDeviceLink($names, $did), 'Wave' => rmmH(ucfirst((string) $x['wave'])), 'Result' => $err !== '' ? '<span class="text-break">' . rmmH($err) . '</span>' : 'No error reported'])
                    . rivetSecExtraFields($x, ['device_id', 'wave', 'state', 'error']) . ($acts !== '' ? '<h3 class="h6 mt-3">Actions</h3><div class="d-flex flex-wrap" style="gap:6px">' . $acts . '</div>' : ''), 'title' => $hn !== '' ? $hn : 'Device ' . $did];
        }
        $o .= rmmxDataTable(['id' => 'cfg-dep-devices', 'label' => 'computers', 'rows' => $trs, 'search' => 'Search computers...',
            'cols' => [['label' => 'Computer', 'sort' => 'text'], ['label' => 'Wave', 'sort' => 'text', 'hide' => true], ['label' => 'State', 'sort' => 'text'], ['label' => 'Result', 'class' => 'rmmx-msg'], ['label' => 'Actions', 'hide' => true]],
            'filters' => [['key' => 'state', 'label' => 'State'], ['key' => 'wave', 'label' => 'Wave']]]) . rivetRmmAutoConfirmModal();
    }

    return $o;
}

/**
 * What a computer's last drift check said about each managed file: 'matches', 'changed' or 'missing'. The agent sends a fingerprint per file, never its contents.
 *
 * @return array<string,string> file => state; empty when no report is stored
 */
function rivetSecDriftFiles(\mysqli $mysqli, int $clientId, int $deviceId, int $profileId, string $expected): array
{
    $r = mysqli_query($mysqli, "SELECT c.file, e.output FROM security_config_job c JOIN endpoint_agent_jobs e ON e.job_id = c.job_id
        WHERE c.client_id = $clientId AND c.device_id = $deviceId AND c.profile_id = $profileId AND c.kind = 'hash' AND e.state = 'succeeded' ORDER BY c.created_at DESC, c.job_id DESC LIMIT 20");
    $out = [];
    while ($r && ($x = mysqli_fetch_assoc($r))) {
        $file = (string) $x['file'];
        if (isset($out[$file])) {
            continue;
        }
        try {
            $p = \RivetCore\Security\Config\ConfigAgentJobs::parseReport((string) $x['output']);
        } catch (\Throwable) {
            continue;
        }
        $out[$file] = !$p['ok'] || !$p['present'] || $p['effective_hash'] === '' ? 'missing' : (hash_equals($expected, $p['effective_hash']) ? 'matches' : 'changed');
    }
    ksort($out);

    return $out;
}

/** The settings a revision puts into one managed file, as a small table ('' when the body names none for it). */
function rivetSecFileSettings(string $body, string $file): string
{
    $all = json_decode($body, true);
    $prefix = preg_replace('/\.conf$/', '', $file) . '.';
    $rows = '';
    foreach (is_array($all) ? $all : [] as $k => $v) {
        if (str_starts_with((string) $k, $prefix)) {
            $rows .= '<tr><td class="font-monospace">' . rmmH(substr((string) $k, strlen($prefix))) . '</td><td class="font-monospace">' . rmmH(is_scalar($v) ? (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v) : (string) json_encode($v)) . '</td></tr>';
        }
    }

    return $rows === '' ? '' : '<table class="table table-sm mb-2"><thead><tr><th>Setting</th><th>Deployed value</th></tr></thead><tbody>' . $rows . '</tbody></table>';
}

/** The "which settings differ" part of one drift item. @return array{0:string,1:string} [short text for the row, HTML for the drawer] */
function rivetSecDriftDetail(array $ctx, int $clientId, array $x): array
{
    $expected = (string) $x['expected_hash'];
    $rv = rivetSecApi($ctx, 'GET', ['security_config', 'revisions', (int) $x['revision_id']], ['client_id' => (string) $clientId]);
    $rev = $rv['ok'] && is_array($rv['data']) ? $rv['data'] : null;
    $body = (string) ($rev['body'] ?? '');
    $number = $rev !== null ? (int) $rev['number'] : 0;
    $files = rivetSecDriftFiles($ctx['mysqli'], $clientId, (int) $x['device_id'], (int) $x['profile_id'], $expected);
    $words = ['matches' => ['ok', 'Matches'], 'changed' => ['warn', 'Changed on the computer'], 'missing' => ['crit', 'Missing or unreadable']];
    $short = [];
    $html = '<h3 class="h6 mt-3">What differs</h3>';
    // A fingerprint that equals another revision of this profile says exactly which settings the computer has.
    $match = null;
    $list = rivetSecApi($ctx, 'GET', ['security_config', 'profiles', (int) $x['profile_id'], 'revisions'], ['client_id' => (string) $clientId]);
    foreach ($list['ok'] && is_array($list['data']['items'] ?? null) ? $list['data']['items'] : [] as $v) {
        if ((int) $v['id'] !== (int) $x['revision_id'] && hash_equals((string) $v['content_hash'], (string) $x['reported_hash'])) {
            $match = $v;
            break;
        }
    }
    if ($match !== null) {
        $other = rivetSecApi($ctx, 'GET', ['security_config', 'revisions', (int) $match['id']], ['client_id' => (string) $clientId]);
        $short[] = 'Has revision ' . (int) $match['number'];
        $html .= '<p>The computer has <strong>revision ' . (int) $match['number'] . '</strong>, not the deployed revision ' . $number . '.</p>'
            . ($other['ok'] ? rivetSecLineDiff($body, (string) ($other['data']['body'] ?? '')) : '');
    }
    foreach ($files as $file => $state) {
        [$kind, $word] = $words[$state];
        if ($state !== 'matches') {
            $short[] = $file . ($state === 'missing' ? ' missing' : ' changed');
        }
        $html .= '<p class="mb-1"><span class="font-monospace">' . rmmH($file) . '</span> ' . rivetRmmUiPill($kind, $word) . '</p>';
        if ($state !== 'matches' && $match === null) {
            $html .= rivetSecFileSettings($body, $file) ?: '<p class="small text-muted">Revision ' . $number . ' sets nothing in this file.</p>';
        }
    }
    if ($files === [] && $match === null) {
        $html .= '<p class="small">This computer has not sent a report for each file, so the file that differs cannot be named yet. It does with its next drift check.</p>' . ($body !== '' ? '<p class="small mb-1">Revision ' . $number . ' sets:</p><pre>' . rmmH($body) . '</pre>' : '');
    }
    if ($match === null) {
        $html .= '<p class="small text-muted">The computer sends a fingerprint of each file, not its contents, so the changed lines cannot be shown. The values above are what the file should hold.</p>';
    }

    $why = $files === [] ? 'No per-file report yet' : 'Files matched at the last file check';

    return [$short !== [] ? implode(', ', $short) : $why, $html];
}

function rivetSecCfgDriftPage(array $ctx, array $clients, int $clientId, string $status): string
{
    $page = '/admin/config_drift.php';
    $o = rmmxHead('exchange-alt', 'Drift', 'A computer drifts when the configuration it reports differs from the revision deployed to it. Accept the change to keep it, or ignore it; the next deployment puts the approved revision back.');
    $o .= rivetSecClientPicker($page, $clients, $clientId);
    if ($clientId < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $status = in_array($status, ['open', 'accepted', 'ignored', 'resolved', 'all'], true) ? $status : 'open';
    $o .= '<ul class="nav nav-pills mb-3">';
    foreach (['open' => 'Open', 'accepted' => 'Accepted', 'ignored' => 'Ignored', 'resolved' => 'Resolved', 'all' => 'All'] as $k => $l) {
        $o .= '<li class="nav-item"><a class="nav-link' . ($k === $status ? ' active' : '') . '" href="' . $page . '?client_id=' . $clientId . '&status=' . $k . '">' . $l . '</a></li>';
    }
    $o .= '</ul>';
    $r = rivetSecApi($ctx, 'GET', ['security_config', 'drift'], ['client_id' => (string) $clientId, 'status' => $status]);
    if (!$r['ok']) {
        return $o . rivetSecError($r['error'] !== '' ? $r['error'] : 'Drift could not be read.');
    }
    $items = is_array($r['data']['items'] ?? null) ? $r['data']['items'] : [];
    if ($items === []) {
        return $o . rmmxEmpty('check-circle', 'No drift', 'Every computer matches what was deployed to it.');
    }
    $names = rivetSecDevices($ctx['mysqli'], array_map(static fn (array $x): int => (int) $x['device_id'], $items));
    $can = rivetSecCan($ctx, 'config.deploy', $clientId);
    $return = $page . '?client_id=' . $clientId . '&status=' . $status;
    $trs = [];
    foreach ($items as $x) {
        $acts = '';
        if ($can && ($x['status'] ?? '') === 'open') {
            $f = ['client_id' => $clientId, 'drift_id' => (int) $x['id']];
            $acts = rivetRmmAutoActionForm('config_mgmt', 'config_drift_accept', $f, $ctx['csrf'], $return, 'Accept', 'btn btn-sm btn-outline-secondary') . ' ' . rivetRmmAutoActionForm('config_mgmt', 'config_drift_ignore', $f, $ctx['csrf'], $return, 'Ignore', 'btn btn-sm btn-outline-secondary');
        }
        $hn = $names[(int) $x['device_id']]['hostname'] ?? '';
        $stt = (string) $x['status'];
        [$differs, $why] = rivetSecDriftDetail($ctx, $clientId, $x);
        $trs[] = ['cells' => [rivetSecDeviceLink($names, (int) $x['device_id']), rmmH($differs), rmmxWhen($x['last_seen'] ?? null), rivetSecCfgStatusPill($stt), '<div class="d-flex flex-wrap" style="gap:4px">' . $acts . '</div>'],
            'sort' => [$hn, $differs, strtotime((string) ($x['last_seen'] ?? '')) ?: 0, $stt], 'filters' => ['state' => $stt],
            'detail' => '<div class="mb-3">' . rivetSecCfgStatusPill($stt) . '</div>' . rivetSecDl(['Computer' => rivetSecDeviceLink($names, (int) $x['device_id']), 'Expected fingerprint' => '<span class="font-monospace">' . rmmH((string) $x['expected_hash']) . '</span>', 'Reported fingerprint' => '<span class="font-monospace">' . rmmH((string) $x['reported_hash']) . '</span>', 'Last seen' => rmmxWhen($x['last_seen'] ?? null)])
                . $why . rivetSecExtraFields($x, ['id', 'profile_id', 'revision_id', 'device_id', 'expected_hash', 'reported_hash', 'last_seen', 'status', 'client_id'])
                . ($acts !== '' ? '<h3 class="h6 mt-3">Decision</h3><div class="d-flex flex-wrap" style="gap:6px">' . $acts . '</div>' : ''), 'title' => $hn !== '' ? $hn : 'Device ' . (int) $x['device_id']];
    }

    return $o . rmmxTabCounts(['config_drift.php' => count($trs) < 100 ? count($trs) : null]) . rmmxDataTable(['stack' => true, 'id' => 'cfg-drift', 'label' => 'drifted computers', 'rows' => $trs, 'search' => 'Search computers...',
        'cols' => [['label' => 'Computer', 'sort' => 'text'], ['label' => 'What differs', 'sort' => 'text', 'class' => 'rmmx-msg'], ['label' => 'Last seen', 'sort' => 'date', 'hide' => true], ['label' => 'State', 'sort' => 'text'], ['label' => 'Decision', 'hide' => true]]]);
}


// ---------------------------------------------------------------- ClamAV scan history (RivetCore rc.87: GET clamav/scans)

/**
 * ClamAV requests of one client, newest first, filtered in the query. Call only after Core has allowed the user to read this client's history.
 *
 * @return array{0:list<array<string,mixed>>,1:int,2:int}|null [rows, how many match, how many automatic status checks the filters hide]
 */
function rivetSecScanRows(\mysqli $mysqli, int $clientId, string $kind, string $state, bool $auto, int $limit, int $offset, string $computer = ''): ?array
{
    $from = ' FROM clamav_job c LEFT JOIN endpoint_agent_jobs j ON j.job_id = c.job_id WHERE c.client_id = ' . $clientId;
    if ($kind !== '') {
        $from .= " AND c.type = 'clamav_" . mysqli_real_escape_string($mysqli, $kind) . "'";
    }
    if ($state !== '') {
        $from .= " AND j.state = '" . mysqli_real_escape_string($mysqli, $state) . "'";
    }
    if ($computer !== '') {
        $from .= " AND EXISTS (SELECT 1 FROM endpoint_agent_devices d WHERE d.device_id = c.device_id AND d.client_id = c.client_id AND d.hostname LIKE '%" . mysqli_real_escape_string($mysqli, addcslashes($computer, '%_\\')) . "%')";
    }
    $automatic = "(c.type = 'clamav_status' AND c.source = 'schedule')";
    $show = $auto ? '' : " AND NOT $automatic";
    $count = static function (string $sql) use ($mysqli): ?int {
        $r = mysqli_query($mysqli, $sql);

        return $r ? (int) mysqli_fetch_row($r)[0] : null;
    };
    $total = $count('SELECT COUNT(*)' . $from . $show);
    $hidden = $auto ? 0 : $count('SELECT COUNT(*)' . $from . " AND $automatic");
    $res = mysqli_query($mysqli, 'SELECT c.device_id, c.type, c.source, c.created_at, c.result, c.scanned_files, c.infected_files, j.state' . $from . $show
        . ' ORDER BY c.created_at DESC, c.job_id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset));
    if ($total === null || $hidden === null || !$res) {
        return null;
    }
    $rows = [];
    while ($x = mysqli_fetch_assoc($res)) {
        $k = substr((string) $x['type'], 7);   // clamav_scan -> scan
        $x['kind'] = $k;
        $x['summary'] = $k === 'scan' && $x['scanned_files'] !== null ? sprintf('%d files scanned, %d infected', $x['scanned_files'], $x['infected_files'] ?? 0) : (string) ($x['result'] ?? $x['state'] ?? '');
        if (($x['result'] ?? '') === 'apply_failed') {
            $x['summary'] = 'Result could not be saved - scan again';
        }
        $x['requested_at'] = str_replace(' ', 'T', (string) $x['created_at']) . 'Z';   // stored in UTC
        $rows[] = $x;
    }

    return [$rows, $total, $hidden];
}

function rivetSecScansPage(array $ctx, array $clients, int $clientId, array $get): string
{
    $page = '/agent/security_scans.php';
    $o = rivetSecPageHead('history', 'Scan history', 'Every ClamAV request sent to this client\'s computers, newest first: scans, status checks and quarantine jobs, and how each ended. File names and threat names are on the Threat detections and Quarantine tabs.');
    $o .= rivetSecClientPicker($page, $clients, $clientId);
    if ($clientId < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    $kind = in_array($get['kind'] ?? '', ['scan', 'status', 'quarantine'], true) ? (string) $get['kind'] : '';
    $state = in_array($get['state'] ?? '', ['queued', 'running', 'succeeded', 'failed', 'timed_out', 'cancelled', 'expired', 'refused'], true) ? (string) $get['state'] : '';
    $find = is_string($get['q'] ?? null) ? mb_substr(trim($get['q']), 0, 100) : '';
    $auto = ($get['auto'] ?? '') === '1' || $kind === 'status';   // automatic status checks are hidden unless asked for
    $off = isset($get['offset']) && is_string($get['offset']) && ctype_digit($get['offset']) ? min((int) $get['offset'], 1000000) : 0;
    // Core decides access; its list cannot leave out the automatic checks, so the rows are read here with the same filters.
    $r = rivetSecApi($ctx, 'GET', ['clamav', 'scans'], ['client_id' => (string) $clientId, 'limit' => '1']);
    if (!$r['ok']) {
        return $o . rivetSecError($r['error'] !== '' ? $r['error'] : 'Scan history could not be read.');
    }
    $read = rivetSecScanRows($ctx['mysqli'], $clientId, $kind, $state, $auto, 50, $off, $find);
    if ($read === null) {
        return $o . rivetSecError('Scan history could not be read.');
    }
    [$items, $total, $hidden] = $read;
    $filtered = array_filter(['client_id' => $clientId, 'q' => $find, 'kind' => $kind, 'state' => $state, 'auto' => ($get['auto'] ?? '') === '1' ? '1' : ''], static fn ($v): bool => $v !== '');
    $o .= '<form method="get" action="' . $page . '" class="d-flex flex-wrap align-items-end mb-3" style="gap:8px"><input type="hidden" name="client_id" value="' . $clientId . '"><div><label class="form-label small mb-0" for="sc_q">Computer</label><input type="search" class="form-control form-control-sm" id="sc_q" name="q" maxlength="100" value="' . rmmH($find) . '" placeholder="Name"></div>';
    foreach (['kind' => ['Kind', ['scan' => 'Scan', 'status' => 'Status check', 'quarantine' => 'Quarantine'], $kind], 'state' => ['Result', ['queued' => 'Queued', 'running' => 'Running', 'succeeded' => 'Succeeded', 'failed' => 'Failed', 'timed_out' => 'Timed out', 'cancelled' => 'Cancelled', 'expired' => 'Expired', 'refused' => 'Refused'], $state]] as $name => [$label, $opts, $cur]) {
        $o .= '<div><label class="form-label small mb-0" for="sc_' . $name . '">' . $label . '</label><select class="form-select form-select-sm" id="sc_' . $name . '" name="' . $name . '"><option value="">Any</option>';
        foreach ($opts as $v => $l) {
            $o .= '<option value="' . $v . '"' . ($v === $cur ? ' selected' : '') . '>' . $l . '</option>';
        }
        $o .= '</select></div>';
    }
    $o .= '<div class="form-check mb-1"><input type="checkbox" class="form-check-input" id="sc_auto" name="auto" value="1"' . ($auto ? ' checked' : '') . '><label class="form-check-label small" for="sc_auto">Show automatic status checks</label></div>'
        . '<button class="btn btn-sm btn-primary">Apply</button>' . ($kind !== '' || $state !== '' || $find !== '' || $auto ? ' <a class="btn btn-sm btn-outline-secondary" href="' . $page . '?client_id=' . $clientId . '">Clear</a>' : '') . '</form>';
    if ($hidden > 0) {
        $o .= '<p class="small text-muted">' . $hidden . ' automatic status check' . ($hidden === 1 ? ' is' : 's are') . ' hidden. <a href="' . rmmH($page . '?' . http_build_query($filtered + ['auto' => '1'])) . '">Show ' . ($hidden === 1 ? 'it' : 'them') . '</a></p>';
    }
    if ($items === []) {
        return $o . rmmxEmpty('history', $kind !== '' || $state !== '' || $find !== '' ? 'Nothing matches' : 'Nothing yet', 'Scans and checks appear here after they are requested. Start one from ClamAV.', '<a class="btn btn-primary" href="/agent/security_clamav.php?client_id=' . $clientId . '">Open ClamAV</a>');
    }
    $names = rivetSecDevices($ctx['mysqli'], array_map(static fn (array $x): int => (int) $x['device_id'], $items));
    $rows = [];
    foreach ($items as $x) {
        $st = (string) ($x['state'] ?? '');
        $word = $st === '' ? 'Unknown' : ucfirst(str_replace('_', ' ', $st));
        $pill = rivetRmmUiPill(match ($st) { 'succeeded' => 'ok', 'failed', 'timed_out', 'refused' => 'crit', '' => 'off', default => 'warn' }, $word);
        if (($x['result'] ?? '') === 'apply_failed') {
            $pill = rivetRmmUiPill('crit', 'Result not saved');
        }
        $inf = $x['infected_files'];
        $files = $x['scanned_files'] !== null ? (int) $x['scanned_files'] . ($inf ? ' <span class="text-danger">(' . (int) $inf . ' infected)</span>' : '') : '-';
        $computer = $names[(int) $x['device_id']]['hostname'] ?? '';
        $k = (string) $x['kind'];
        $summary = rmmH(mb_substr((string) $x['summary'], 0, 200));
        $rows[] = ['cells' => [rmmxWhen($x['requested_at']), rivetSecDeviceLink($names, (int) $x['device_id']), rmmH(ucfirst($k)), rmmH(ucfirst((string) $x['source'])), $pill, $files, $summary],
            'detail' => '<div class="mb-3">' . $pill . '</div>' . rivetSecDl(['Computer' => rivetSecDeviceLink($names, (int) $x['device_id']), 'Kind' => rmmH(ucfirst($k)), 'Requested' => rmmxWhen($x['requested_at']), 'Files' => $files, 'Summary' => $summary]),
            'title' => ucfirst($k) . ($computer !== '' ? ' - ' . $computer : '')];
    }
    // The filters, the paging and the total are the server's, so the table itself neither searches nor sorts (it would only see this page).
    $o .= rmmxDataTable(['stack' => true, 'toolbar' => false, 'id' => 'sec-scans', 'label' => 'requests', 'rows' => $rows, 'per_page' => 50,
        'cols' => [['label' => 'Requested'], ['label' => 'Computer', 'class' => 'rmmx-nowrap'], ['label' => 'Kind'], ['label' => 'Source', 'hide' => true], ['label' => 'Result'], ['label' => 'Files', 'hide' => true], ['label' => 'Summary', 'class' => 'rmmx-msg', 'hide' => true]]]);
    $base = $page . '?' . http_build_query($filtered);

    return $o . '<div class="d-flex mt-2" style="gap:8px">' . ($off > 0 ? '<a class="btn btn-sm btn-outline-secondary" href="' . rmmH($base . '&offset=' . max(0, $off - 50)) . '">Newer</a>' : '')
        . ($off + 50 < $total ? '<a class="btn btn-sm btn-outline-secondary" href="' . rmmH($base . '&offset=' . ($off + 50)) . '">Older</a>' : '') . '<span class="text-muted small align-self-center">' . $total . ' in all</span></div>';
}
