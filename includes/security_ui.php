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
    $id = isset($clients[$want]) ? $want : ($clients === [] ? 0 : (int) array_key_first($clients));

    return ['id' => $id, 'clients' => $clients];
}

/** A client chooser (a GET form back to the same page). */
function rivetSecClientPicker(string $page, array $clients, int $selected): string
{
    if (count($clients) < 2) {
        return $clients === [] ? '' : '<p class="text-muted small mb-3">Client: <strong>' . rmmH((string) reset($clients)) . '</strong></p>';
    }
    $o = '<form method="get" action="' . rmmH($page) . '" class="d-flex align-items-center mb-3" style="gap:8px"><label for="sec-client" class="form-label mb-0">Client</label>'
        . '<select id="sec-client" name="client_id" class="form-select form-select-sm w-auto" data-sec-autosubmit>';
    foreach ($clients as $id => $name) {
        $o .= '<option value="' . (int) $id . '"' . ($id === $selected ? ' selected' : '') . '>' . rmmH($name) . '</option>';
    }

    return $o . '</select><noscript><button class="btn btn-sm btn-outline-secondary">Show</button></noscript></form>'
        . '<script nonce="' . rmmH($GLOBALS['csp_nonce'] ?? '') . '">document.querySelectorAll("[data-sec-autosubmit]").forEach(function(s){s.addEventListener("change",function(){s.form.submit();});});</script>';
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
    $vm = ['error' => '', 'client_id' => $clientId, 'schema' => [], 'integration' => null, 'super' => rivetSecIsSuperAdmin($ctx['mysqli'], $ctx['uid']), 'ready' => false, 'note' => ''];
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
    if ($clientId < 1) {
        return $vm;
    }
    $r = rivetSecApi($ctx, 'GET', ['security_integrations', 'wazuh'], ['client_id' => (string) $clientId]);
    if ($r['ok']) {
        $vm['integration'] = $r['data'];
    } elseif ($r['status'] !== 404) {
        $vm['error'] = $r['error'] !== '' ? $r['error'] : 'Could not read the connection.';
    }

    return $vm;
}

/** The connection form and its actions. */
function rivetSecWazuhPage(array $vm, array $ctx, array $clients): string
{
    $page = '/agent/security_wazuh.php';
    $o = rmmxHead('shield-alt', 'Wazuh', 'Each client brings its own Wazuh manager. Rivet reads its health, agents and findings; it does not copy the Wazuh index and does not change anything on the manager except groups (administrators only).');
    $o .= rivetSecClientPicker($page, $clients, $vm['client_id']);
    if ($vm['note'] !== '') {
        return $o . '<div class="alert alert-warning" role="alert">' . rmmH($vm['note']) . '</div>';
    }
    if ($vm['client_id'] < 1) {
        return $o . rmmxEmpty('building', 'No client to show', 'You do not have access to any client.');
    }
    if ($vm['error'] !== '') {
        return $o . '<div class="alert alert-danger" role="alert">' . rmmH($vm['error']) . '</div>';
    }
    $cur = $vm['integration'];
    $canManage = true;   // the form is always shown; Core refuses a role without security.manage with its own sentence
    $return = $page . '?client_id=' . $vm['client_id'];
    $settings = is_array($cur['settings'] ?? null) ? $cur['settings'] : [];
    $secretNames = is_array($cur['secret_names'] ?? null) ? $cur['secret_names'] : [];
    $o .= '<div class="card mb-3"><div class="card-header d-flex align-items-center"><h4 class="card-title mb-0 me-auto">Connection for ' . rmmH($ctx['client_name'] ?? ($clients[$vm['client_id']] ?? 'this client')) . '</h4>'
        . ($cur === null ? rivetRmmUiPill('off', 'Not connected') : (!empty($cur['enabled']) ? rivetRmmUiPill('ok', 'Enabled') : rivetRmmUiPill('warn', 'Disabled'))) . '</div><div class="card-body">';
    $o .= '<form method="post" action="/agent/post/security.php" autocomplete="off">' . rivetRmmAutoHidden($ctx['csrf'], $return)
        . '<input type="hidden" name="action" value="save_integration"><input type="hidden" name="provider" value="wazuh"><input type="hidden" name="client_id" value="' . (int) $vm['client_id'] . '"><div class="row g-3">';
    foreach ($vm['schema'] as $name => $f) {
        $label = (string) ($f['label'] ?? $name);
        $req = !empty($f['required']) && $cur === null ? ' required' : '';
        $id = 'sec_f_' . $name;
        $o .= '<div class="col-md-6"><label class="form-label" for="' . rmmH($id) . '">' . rmmH($label) . (!empty($f['required']) ? ' <span class="text-danger" aria-hidden="true">*</span>' : '') . '</label>';
        if (!empty($f['secret'])) {
            $isSet = in_array($name, $secretNames, true);
            $o .= '<input type="password" class="form-control" id="' . rmmH($id) . '" name="secret_' . rmmH($name) . '" autocomplete="new-password" maxlength="1024"' . ($isSet ? '' : $req)
                . ' placeholder="' . ($isSet ? 'Set. Leave empty to keep it.' : 'Not set') . '">';
            if ($isSet) {
                $o .= '<div class="form-check mt-1"><input type="checkbox" class="form-check-input" id="' . rmmH($id) . '_clear" name="clear_' . rmmH($name) . '" value="1"><label class="form-check-label small" for="' . rmmH($id) . '_clear">Remove the stored value</label></div>';
            }
        } elseif (($f['type'] ?? 'string') === 'list') {
            $val = implode("\n", array_map('strval', is_array($settings[$name] ?? null) ? $settings[$name] : []));
            $locked = !$vm['super'];
            $o .= '<textarea class="form-control" rows="3" id="' . rmmH($id) . '" name="' . rmmH($name) . '"' . ($locked ? ' readonly' : '') . ' placeholder="10.0.0.0/24">' . rmmH($val) . '</textarea>'
                . '<div class="form-text">One per line.' . ($locked ? ' Only a super administrator can change this.' : '') . '</div>';
        } elseif ($name === 'ca_pem') {
            $o .= '<textarea class="form-control font-monospace" rows="4" id="' . rmmH($id) . '" name="' . rmmH($name) . '" placeholder="-----BEGIN CERTIFICATE-----">' . rmmH((string) ($settings[$name] ?? '')) . '</textarea>';
        } else {
            $o .= '<input type="text" class="form-control" id="' . rmmH($id) . '" name="' . rmmH($name) . '" value="' . rmmH((string) ($settings[$name] ?? '')) . '" maxlength="2048"' . $req . '>';
        }
        $o .= '</div>';
    }
    $o .= '</div><div class="form-check form-switch mt-3"><input type="checkbox" class="form-check-input" id="sec_enabled" name="enabled" value="1"' . ($cur === null || !empty($cur['enabled']) ? ' checked' : '') . '><label class="form-check-label" for="sec_enabled">Connection enabled</label></div>';
    $o .= '<div class="mt-3 d-flex flex-wrap" style="gap:8px"><button type="submit" class="btn btn-primary"' . ($canManage ? '' : ' disabled') . '><i class="fas fa-save me-1" aria-hidden="true"></i>' . ($cur === null ? 'Connect' : 'Save') . '</button></div></form>';
    if ($cur !== null) {
        $o .= '<hr><div class="d-flex flex-wrap" style="gap:8px">'
            . rivetRmmAutoActionForm('security', 'test_integration', ['provider' => 'wazuh', 'client_id' => $vm['client_id']], $ctx['csrf'], $return, '<i class="fas fa-plug me-1" aria-hidden="true"></i>Test connection', 'btn btn-outline-secondary', '', 'Asks the manager for its health now')
            . rivetRmmAutoActionForm('security', 'delete_integration', ['provider' => 'wazuh', 'client_id' => $vm['client_id']], $ctx['csrf'], $return, '<i class="fas fa-trash me-1" aria-hidden="true"></i>Remove connection', 'btn btn-outline-danger', 'Remove this client\'s Wazuh connection? Stored passwords are deleted. Linked agents and findings stay.')
            . '</div>' . rivetRmmAutoConfirmModal();
    }

    return $o . '<p class="small text-muted mt-3 mb-0">Passwords are stored sealed and never shown again. An internal manager (the usual case) needs its network listed under "Internal networks"; loopback, link-local and cloud-metadata addresses are never allowed.</p></div></div>';
}
