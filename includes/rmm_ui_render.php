<?php

/*
 * RMM user interface: HTML renderers for the view-models of includes/rmm_ui.php. Every function returns a string (so the tests can inspect it and
 * the pages can echo it); nothing here queries the database. Device-supplied text is escaped at the point it is printed.
 *
 * Markup follows docs/rmm/mockups/asset-page-app-style.html in rivet-core: the app's own cards, .ifm-* summary tiles and chart chrome from
 * Tabler badges and progress bars; css/itflow_rmm.css carries the .ifm-* tile and banner rules and the .it-* stat and empty-state rules this markup uses (RivetMSP has no itflow_metrics.css), plus the .rmm-* additions.
 */

require_once __DIR__ . '/rmm_ui.php';
require_once __DIR__ . '/rmm_exec_ui.php';   // 1.0.0-rc.80: execution context selector and labels
// RMM Phase 2 and 3 sections of the asset page (RivetCore 1.0.0-rc.10). Each file defines the section hooks used by rivetRmmUiTabs() below.
foreach (['rmm_pol_ui.php', 'rmm_scr_ui.php', 'rmm_alr_ui.php', 'rmm_rem_ui.php', 'rmm_log_ui.php', 'rmm_patch_ui.php', 'rmm_software_ui.php', 'rmm_change_ui.php', 'rmm_security_ui.php'] as $__rmm_p23) {
    if (is_file(__DIR__ . '/' . $__rmm_p23)) {
        require_once __DIR__ . '/' . $__rmm_p23;
    }
}

function rmmH($v): string
{
    return nullable_htmlentities((string) $v);
}

require_once __DIR__ . '/rmm_ui_kit.php';

/** The app's empty state (includes/ui/empty_state.php) as a string. */
function rivetRmmUiEmpty(string $icon, string $title, string $subtitle = '', string $actions = ''): string
{
    return '<div class="it-empty-state"><div class="it-empty-icon"><i class="' . rmmH($icon) . '" aria-hidden="true"></i></div><p class="it-empty-title">' . rmmH($title)
        . '</p><p class="it-empty-subtitle">' . rmmH($subtitle) . '</p>' . ($actions !== '' ? '<div class="it-empty-actions">' . $actions . '</div>' : '') . '</div>';
}

/** A card shell with the coloured top edge used across the panel. */
function rivetRmmUiCard(string $title, string $icon, string $body, string $edge = '', string $headerExtra = '', bool $flush = false, string $id = ''): string
{
    return '<section class="card card-dark mb-3"' . ($edge !== '' ? ' style="border-top:3px solid var(--tblr-' . rmmH($edge) . ')"' : '') . ($id !== '' ? ' id="' . rmmH($id) . '"' : '') . '>'
        . '<div class="card-header py-2 d-flex align-items-center flex-wrap" style="gap:4px"><h6 class="mb-0 me-auto"><i class="fas fa-' . rmmH($icon) . ' me-2" aria-hidden="true"></i>' . $title . '</h6>'
        . $headerExtra . '</div><div class="card-body' . ($flush ? ' p-0' : '') . '">' . $body . '</div></section>';
}

function rivetRmmUiThead(array $cols): string
{
    $o = '<thead class="rmm-thead"><tr>';
    foreach ($cols as $i => $c) {
        $o .= '<th scope="col"' . ($i === 0 ? ' class="ps-3"' : '') . '>' . rmmH($c) . '</th>';
    }

    return $o . '</tr></thead>';
}

function rivetRmmUiDl(array $rows): string
{
    $o = '<table class="table table-sm table-borderless mb-0"><tbody>';
    foreach ($rows as [$k, $v]) {
        $o .= '<tr><th scope="row" class="text-muted fw-normal pe-3 rmm-dl-key">' . rmmH($k) . '</th><td>' . $v . '</td></tr>';   // $v is already HTML
    }

    return $o . '</tbody></table>';
}

/** Text for a value that may be missing. */
function rivetRmmUiOrNoData($v, string $none = 'not reported'): string
{
    return $v === null || $v === '' ? '<span class="text-muted">' . rmmH($none) . '</span>' : rmmH($v);
}

/** A tag as a chip: the name is the content, the colour only a swatch on the edge. $removable adds the remove button (a role that may manage tags). */
function rivetRmmUiTagChip(array $t, bool $removable): string
{
    $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($t['color'] ?? '')) === 1 ? (string) $t['color'] : '';

    return '<span class="rmm-tag badge"' . ($color !== '' ? ' style="border-left:4px solid ' . rmmH($color) . ' !important"' : '') . '>' . rmmH($t['name'])
        . ($removable ? '<button type="button" class="rmm-tag-x" data-tag-id="' . (int) $t['tag_id'] . '" aria-label="Remove tag ' . rmmH($t['name']) . '" title="Remove tag"><i class="fas fa-times" aria-hidden="true"></i></button>' : '') . '</span>';
}

/**
 * The tags and groups line of the device strip. Tags are editable for a role with rmm.device.manage (add with autocomplete from the tags that exist,
 * remove with the x); everyone who may see the device sees them. Group membership is shown, not edited here (groups are managed in the API).
 *
 * @param array<string,mixed> $vm rivetRmmUiPanel()
 */
function rivetRmmUiTagsRow(array $vm): string
{
    $manage = (bool) $vm['perm']['manage'];
    if ($vm['tags'] === [] && $vm['groups'] === [] && !$manage) {
        return '';
    }
    $o = '<div class="d-flex flex-wrap align-items-center gap-2 mt-2 small rmm-tags" id="rmm-tags"><span class="text-muted"><i class="fas fa-tags me-1" aria-hidden="true"></i>Device tags</span>';
    foreach ($vm['tags'] as $t) {
        $o .= rivetRmmUiTagChip($t, $manage);
    }
    if ($vm['tags'] === []) {
        $o .= '<span class="text-muted" id="rmm-no-tags">none</span>';
    }
    if ($manage) {
        $o .= '<form id="rmm-tag-form" class="d-inline-flex align-items-center gap-1 mb-0" autocomplete="off"><label class="visually-hidden" for="rmm-tag-input">Add a tag to this device</label>'
            . '<input class="form-control form-control-sm rmm-tag-input" id="rmm-tag-input" name="tag" list="rmm-tag-list" maxlength="60" placeholder="Add a tag">'
            . '<datalist id="rmm-tag-list">';
        foreach ($vm['tag_suggestions'] as $name) {
            $o .= '<option value="' . rmmH($name) . '"></option>';
        }
        $o .= '</datalist><button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-plus me-1" aria-hidden="true"></i>Add</button></form>';
    }
    if ($vm['groups'] !== []) {
        $o .= '<span class="text-muted ms-2"><i class="fas fa-layer-group me-1" aria-hidden="true"></i>Groups</span>';
        foreach ($vm['groups'] as $g) {
            $o .= '<span class="badge rmm-group">' . rmmH($g['name']) . '</span>';
        }
    }

    return $o . '</div>';
}

/**
 * The 24 hour trend of one check: a strip of status segments (the height also tells the status: low = passing, middle = warning, full = failing, so it is not
 * colour alone), the availability in words, and the recorded points as a table behind a disclosure.
 *
 * @param array<string,mixed>|null $t rivetRmmUiTrend()
 */
function rivetRmmUiTrendCell(string $key, ?array $t, bool $offline): string
{
    if ($t === null || $t['segments'] === []) {
        return '<span class="text-muted small">no history yet</span>';
    }
    $h = ['ok' => 4, 'warn' => 9, 'fail' => 14, 'unknown' => 2];
    $fill = ['ok' => 'var(--tblr-success)', 'warn' => 'var(--tblr-warning)', 'fail' => 'var(--tblr-danger)', 'unknown' => 'var(--if-muted)'];
    $w = 120;
    $svg = '';
    foreach ($t['segments'] as $seg) {
        $x = round($seg['from'] * $w, 1);
        $sw = max(1.0, round(($seg['to'] - $seg['from']) * $w, 1));
        $svg .= '<rect x="' . $x . '" y="' . (16 - $h[$seg['status']]) . '" width="' . $sw . '" height="' . $h[$seg['status']] . '" fill="' . $fill[$seg['status']] . '"/>';
    }
    $avail = $t['availability'] === null ? 'availability not known' : rtrim(rtrim(number_format((float) $t['availability'], 2, '.', ''), '0'), '.') . '% passing';
    $label = 'Last ' . (int) $t['hours'] . ' hours of ' . $key . ': ' . $avail . ', ' . (int) $t['changes'] . ' status change' . ($t['changes'] === 1 ? '' : 's');
    $rows = '';
    foreach ($t['points'] as $p) {
        $k = ['ok' => 'ok', 'warn' => 'warn', 'fail' => 'crit'][$p['status']] ?? 'off';
        $rows .= '<tr><td class="text-nowrap">' . rivetRmmUiTime($p['at']) . '</td><td>' . rivetRmmUiPill($k, ['ok' => 'Passing', 'warn' => 'Warning', 'fail' => 'Failing'][$p['status']] ?? 'Unknown') . '</td><td class="rmm-wrap">' . rmmH($p['detail']) . '</td></tr>';
    }

    return '<div class="rmm-trend' . ($offline ? ' rmm-dim' : '') . '"><svg class="rmm-spark" viewBox="0 0 ' . $w . ' 16" width="' . $w . '" height="16" role="img" aria-label="' . rmmH($label) . '" preserveAspectRatio="none">'
        . '<rect x="0" y="15" width="' . $w . '" height="1" fill="var(--if-border-strong)"/>' . $svg . '</svg>'
        . '<div class="small text-muted">' . rmmH($avail) . ', ' . (int) $t['changes'] . ' change' . ($t['changes'] === 1 ? '' : 's') . '</div>'
        . '<details class="small"><summary>History<span class="visually-hidden"> of ' . rmmH($key) . '</span></summary><div class="table-responsive"><table class="table table-sm mb-0">'
        . '<caption class="visually-hidden">Recorded results of ' . rmmH($key) . ', newest first</caption>' . rivetRmmUiThead(['When', 'Status', 'Detail']) . '<tbody>' . $rows . '</tbody></table></div></details></div>';
}

/** The small "Clock off" badge of the fleet list (title carries the sentence); empty when the clock is fine. @param array<string,mixed>|null $clock rivetRmmUiClockNotice() */
function rivetRmmUiClockBadge(?array $clock): string
{
    if ($clock === null) {
        return '';
    }
    $label = $clock['text'] !== '' ? $clock['text'] : 'The last check-in was refused: ' . (string) $clock['reject'];

    return ' <span class="badge text-bg-warning" data-rmm-clock-badge title="' . rmmH($label) . '"><i class="fas fa-clock me-1" aria-hidden="true"></i>Clock off'
        . ($clock['minutes'] !== null && $clock['text'] !== '' ? ' ' . (int) $clock['minutes'] . ' min' : '') . '</span>';
}

/** One CPU / RAM / Disk meter tile: label, large value, bar (a null percentage reads "no data" with an empty bar). */
function rivetRmmUiMeter(string $label, ?float $pct, string $kind): string
{
    $v = $pct === null ? null : max(0, min(100, (int) round($pct)));

    return '<div class="dev-meter dev-meter-' . rmmH($kind) . '"><span class="dev-meter-label">' . rmmH($label) . '</span><span class="dev-meter-val">' . ($v === null ? 'no data' : $v . '%')
        . '</span><span class="dev-meter-bar"><i style="width:' . (int) ($v ?? 0) . '%"></i></span></div>';
}

// ------------------------------------------------------------------ strip

/** @param array<string,mixed> $vm rivetRmmUiPanel() */
function rivetRmmUiStrip(array $vm): string
{
    $perm = $vm['perm'];
    $never = $vm['state'] === 'never';
    $kind = $vm['strip']['kind'];
    [$col, $icon] = rivetRmmUiKind($kind);
    $osIcon = $vm['platform'] === 'linux' ? 'fab fa-linux' : ($vm['platform'] === 'windows' ? 'fab fa-windows' : 'fas fa-desktop');
    $platformName = $vm['platform'] === 'linux' ? 'Linux' : ($vm['platform'] === 'windows' ? 'Windows' : 'Other OS');

    // Facts line
    if ($never) {
        // 26.10.38: when Core recorded why the check-in was refused (RivetCore rc.23), say that instead of a bare "not reported yet"
        $facts = !empty($vm['clock']['reject']) ? '<span class="text-warning-emphasis"><i class="fas fa-exclamation-triangle me-1" aria-hidden="true"></i>No check-in accepted yet: ' . rmmH($vm['clock']['reject']) . '</span>'
            : '<span class="text-muted">OS and agent not reported yet</span>';
    } else {
        $facts = '<i class="' . $osIcon . ' me-1" aria-hidden="true"></i>' . rmmH($vm['os_label']) . ' <span class="text-muted">' . rmmH($vm['arch']) . '</span>'
            . ' &bull; <i class="fas fa-clock mx-1" aria-hidden="true"></i>Last seen ' . rivetRmmUiTime($vm['last_checkin_at'])
            . ' &bull; Agent ' . rmmH($vm['agent_version']) . ' <span class="text-muted">' . rmmH($vm['ring']) . ' ring</span>';
    }

    // Live health badges (dimmed while offline). RivetCore 1.0.0-rc.28 "device header view-model": AT MOST FOUR chips (cpu, ram, disk, uptime, in that
    // order - DeviceHeader::build() already decides which exist and in which order), replacing the old one-chip-per-volume layout. The main Disk chip's
    // "+N more" opens a modal listing every volume (header_volumes), ZFS datasets and the like already grouped under their pool by Core.
    $live = '';
    $volumesModalId = '';
    if (!$never) {
        $live = '<div class="mt-2 small d-flex flex-wrap align-items-center rmm-live rmm-live-meters' . ($vm['offline'] ? ' rmm-dim' : '') . '">';
        foreach ($vm['header_chips'] as $chip) {
            if ($chip['key'] === 'cpu' || $chip['key'] === 'ram') {
                $bk = rivetRmmUiKind((string) $chip['level'])[0];
                $live .= rivetRmmUiMeter($chip['key'] === 'cpu' ? 'CPU' : 'RAM', (float) $chip['pct'], $bk);
            } elseif ($chip['key'] === 'disk') {
                $bk = $chip['level'] !== null ? rivetRmmUiKind((string) $chip['level'])[0] : 'secondary';
                $live .= rivetRmmUiMeter('Disk' . ($chip['pool'] ? ' (pool)' : '') . ' ' . (string) $chip['label'], $chip['used_pct'] !== null ? (float) $chip['used_pct'] : null, $bk);
                if ((int) $chip['more'] > 0) {
                    $volumesModalId = 'rmm-volumes-' . (int) $vm['device_id'];
                    $live .= '<button type="button" class="btn btn-link btn-sm p-0 text-nowrap rmm-more-vols" data-bs-toggle="modal" data-bs-target="#' . $volumesModalId . '">+' . (int) $chip['more'] . ' more volume' . ((int) $chip['more'] === 1 ? '' : 's') . '</button>';
                }
            } elseif ($chip['key'] === 'uptime') {
                // A stored uptime_s survives a device going offline (Core's own chip keeps reporting it), but it stops meaning anything once stale - the
                // strip has always said "uptime unknown" while offline rather than a number nobody can trust; that choice is this function's, not Core's.
                $live .= '<span class="text-muted me-3 text-nowrap"><i class="fas fa-power-off me-1" aria-hidden="true"></i>'
                    . ($vm['offline'] ? 'uptime unknown' : 'Up ' . rmmH(rivetRmmUiDuration((int) $chip['seconds']))) . '</span>';
            }
        }
        if (!in_array('uptime', array_column($vm['header_chips'], 'key'), true)) {
            $live .= '<span class="text-muted me-3 text-nowrap"><i class="fas fa-power-off me-1" aria-hidden="true"></i>uptime unknown</span>';
        }
        if ($vm['pending_reboot'] && !$vm['offline']) {
            $live .= rivetRmmUiPill('warn', 'Reboot pending');
        }
        $live .= '</div>';
    }
    // RivetCore 1.0.0-rc.27: only present for a device whose enrollment token asked "also install the MeshCentral agent (after the device is approved)".
    // label is already the exact sentence ("Mesh agent: waiting for approval" / "queued" / "installing" / "installed" / "skipped: ..." / "failed: ...").
    if (!empty($vm['mesh_after_approval']['label'])) {
        $mafKind = ['installed' => 'ok', 'installing' => 'info', 'queued' => 'info', 'waiting' => 'off', 'waiting_approval' => 'off', 'skipped' => 'off', 'failed' => 'warn'][$vm['mesh_after_approval']['state'] ?? ''] ?? 'off';
        $mafPill = rivetRmmUiPill($mafKind, (string) $vm['mesh_after_approval']['label']);
        $live = $live === '' ? '<div class="mt-2 small d-flex flex-wrap align-items-center rmm-live">' . $mafPill . '</div>'
            : substr($live, 0, -strlen('</div>')) . $mafPill . '</div>';
    }

    // Actions. A button the role or device cannot use is disabled WITH its reason (title for the tooltip, the list below for narrow screens).
    $why = [];
    $btn = static function (string $id, string $class, string $iconCls, string $label, bool $ok, string $reason, string $extra = '') use (&$why): string {
        if (!$ok) {
            $why[] = [$label, $reason];
        }

        return '<button type="button" class="btn ' . $class . ' btn-sm" id="' . $id . '"' . $extra . ($ok ? '' : ' disabled aria-disabled="true" title="' . rmmH($reason) . '"')
            . '><i class="' . $iconCls . ' me-1" aria-hidden="true"></i>' . rmmH($label) . '</button>';
    };
    $dev = $vm['usable'];
    // Run script: offered when the dialog has something to run, or (library switch on) when it can at least explain where scripts come from. Windows and Linux devices only.
    $canScript = in_array($vm['platform'], ['windows', 'linux'], true) && (rivetRmmUiRunOptions($vm) !== [] || ($vm['run']['library'] ?? null) !== null);
    $scriptReason = !$dev ? 'The device is not approved or no longer active.' : (!in_array($vm['platform'], ['windows', 'linux'], true) ? 'Script jobs run on Windows and Linux devices.'
        : (!($perm['run_saved'] || $perm['run_script']) ? 'Your role cannot run jobs.' : ($never ? 'Available after the first check-in.' : 'No script is available for this device, and your role cannot run free-form scripts.')));
    $actions = '';
    $remoteHint = '';
    $actions .= $btn('rmm-act-script', 'btn-primary', 'fas fa-play', 'Run script', $dev && !$never && $canScript, $scriptReason, ' data-bs-toggle="modal" data-bs-target="#rmmRunModal"');
    $actions .= $btn('rmm-act-reboot', 'btn-outline-warning', 'fas fa-power-off', 'Reboot', $dev && !$never && $perm['reboot'], !$dev ? 'The device is not approved or no longer active.'
        : ($never ? 'Available after the first check-in.' : 'Your role cannot reboot devices.'), ' data-bs-toggle="modal" data-bs-target="#rmmRebootModal"');
    // RivetCore 1.0.0-rc.28 "device header view-model": RemoteActions::headerRemote() already decided state/views/primary/hint/can_map_manually
    // (RemoteHeader::decide()) - rendered here, not re-decided. States disabled/not_configured keep the old "Set up remote access" link (admin) or a
    // plain disabled button (everyone else); unmapped (with or without an agent already installed) is the hint + "Map Mesh node" modal; ready/offline is
    // the Desktop/Terminal/Files split button, already ordered and filtered to what this viewer may open.
    $rh = $vm['mesh']['header'];
    $rIcons = ['desktop' => 'fas fa-desktop', 'terminal' => 'fas fa-terminal', 'files' => 'fas fa-folder-open'];
    if (in_array($rh['state'], ['disabled', 'not_configured'], true)) {
        if ($perm['admin']) {
            $actions .= '<a href="/admin/rmm_mesh_wizard.php" class="btn btn-outline-success btn-sm" id="rmm-act-remote-setup" data-rmm-remote-setup><i class="fas fa-desktop me-1" aria-hidden="true"></i>Set up remote access</a>';
        } else {
            $actions .= '<button type="button" class="btn btn-outline-success btn-sm" id="rmm-act-remote" disabled aria-disabled="true" title="' . rmmH($rh['hint']) . '"><i class="fas fa-desktop me-1" aria-hidden="true"></i>Remote access</button>';
        }
    } elseif (in_array($rh['state'], ['unmapped', 'unmapped_agent_installed'], true)) {
        // RivetCore 1.0.0-rc.31 (review F1): an installed Mesh agent's node is no longer mapped by itself, so Core's unmapped_agent_installed hint ("restart the agent")
        // does not fit a device whose reported node is waiting for approval; that one gets its own sentence and, for an administrator, the same Approve button as the
        // Remote access card (js/rmm_panel.js wires every .rmm-mesh-approve on the page).
        $ma = is_array($vm['mesh_agent'] ?? null) ? $vm['mesh_agent'] : null;
        $approve = $ma !== null && $ma['map_state'] === 'needs_approval';
        $remoteHint = '<div class="rmm-remote-hint" id="rmm-act-remote-unmapped"><i class="fas fa-desktop me-2" aria-hidden="true"></i>'
            . rmmH($approve ? 'This device reported a MeshCentral node that is waiting for approval: check it in MeshCentral, then map it.' : $rh['hint']) . '</div>';
        if ($approve && !empty($rh['can_map_manually']) && $ma['node_id'] !== '') {
            $actions .= '<button type="button" class="btn btn-outline-primary btn-sm rmm-mesh-approve" id="rmm-act-remote-approve" data-rmm-mesh-approve="' . rmmH($ma['node_id']) . '"><i class="fas fa-check me-1" aria-hidden="true"></i>Approve Mesh node</button>';
        }
        if (!empty($rh['can_map_manually'])) {
            $actions .= '<button type="button" class="btn btn-outline-secondary btn-sm" id="rmm-act-remote-map" data-bs-toggle="modal" data-bs-target="#rmmMeshMapModal"><i class="fas fa-link me-1" aria-hidden="true"></i>Map Mesh node</button>';
        }
    } else {
        // ready or offline: at least one view's availability already reflects everything (ability, feature switch, state) - $why below gets each one's own reason.
        $rViews = $rh['views'];
        $rFirst = $rh['primary'] ?? ($rViews[0]['view'] ?? 'desktop');
        $rRest = array_values(array_filter($rViews, static fn (array $v): bool => $v['view'] !== $rFirst));
        $firstRow = $rViews[array_search($rFirst, array_column($rViews, 'view'), true)] ?? ['view' => $rFirst, 'label' => 'Remote desktop', 'available' => false, 'reason' => $rh['hint']];
        $actions .= '<div class="btn-group" role="group" aria-label="Remote access">'
            . $btn('rmm-act-remote', 'btn-success', $rIcons[$firstRow['view']] ?? 'fas fa-desktop', (string) $firstRow['label'], (bool) $firstRow['available'], (string) ($firstRow['reason'] ?? ''), ' data-rmm-remote-view="' . $firstRow['view'] . '"');
        $anyRestAvailable = (bool) array_filter($rRest, static fn (array $v): bool => $v['available']);
        if ($rRest !== []) {
            $actions .= '<button type="button" class="btn btn-success btn-sm dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false"'
                . ($anyRestAvailable ? '' : ' disabled aria-disabled="true"') . '><span class="visually-hidden">More remote views</span></button><div class="dropdown-menu">';
            foreach ($rRest as $rv) {
                $actions .= '<button type="button" class="dropdown-item rmm-act-remote-view" data-rmm-remote-view="' . $rv['view'] . '"' . (!empty($rv['available']) ? '' : ' disabled aria-disabled="true" title="' . rmmH((string) ($rv['reason'] ?? '')) . '"')
                    . '><i class="' . ($rIcons[$rv['view']] ?? 'fas fa-desktop') . ' me-2" aria-hidden="true"></i>' . rmmH((string) $rv['label']) . '</button>';
            }
            $actions .= '</div>';
        }
        $actions .= '</div>';
    }
    $more = '';
    if ($perm['run_saved'] && $dev && !$never) {
        $more .= '<button type="button" class="dropdown-item" id="rmm-act-collect"><i class="fas fa-sync-alt fa-fw me-2" aria-hidden="true"></i>Collect inventory now</button>';
    }
    if ($perm['run_saved'] && $dev && !$never && $vm['software'] !== null) {
        $more .= '<button type="button" class="dropdown-item" id="rmm-act-sw-refresh"><i class="fas fa-cube fa-fw me-2" aria-hidden="true"></i>Refresh software list</button>';
    }
    if ($perm['admin']) {
        $more .= '<a class="dropdown-item" href="/admin/settings_endpoint_agent.php#devices"><i class="fas fa-cog fa-fw me-2" aria-hidden="true"></i>Open in RMM administration</a>';
    }
    if ($more !== '') {
        $actions .= '<div class="dropdown"><button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="dropdown" data-bs-boundary="window" aria-label="More device actions" title="More actions">'
            . '<i class="fas fa-ellipsis-v" aria-hidden="true"></i></button><div class="dropdown-menu dropdown-menu-end">' . $more . '</div></div>';
    }

    $tagsRow = rivetRmmUiTagsRow($vm);
    $banners = '';
    foreach ($vm['banners'] as $b) {
        $banners .= '<div class="ifm-banner ifm-banner-' . ($b['kind'] === 'warn' ? 'warn' : 'offline') . ' mt-2 mb-0" role="status"><i class="fas '
            . ($b['kind'] === 'warn' ? 'fa-info-circle' : 'fa-plug') . ' ifm-banner-icon" aria-hidden="true"></i><div>' . rmmH($b['text']) . '</div></div>';
    }
    $reasons = '';
    if ($why !== []) {
        $reasons = '<ul class="list-unstyled small text-muted mb-0 mt-2 rmm-reasons" aria-label="Why some actions are unavailable">';
        foreach ($why as [$l, $r]) {
            $reasons .= '<li><strong>' . rmmH($l) . ':</strong> ' . rmmH($r) . '</li>';
        }
        $reasons .= '</ul>';
    }

    $volumesModal = $volumesModalId !== '' ? rivetRmmUiVolumesModal($volumesModalId, $vm['header_volumes']) : '';
    $meshMapModal = !empty($rh['can_map_manually']) ? rivetRmmUiMeshMapModal((string) $vm['mesh']['node_id']) : '';

    return '<section class="card card-dark mb-2 rmm-strip rmm-strip-' . $kind . '" aria-label="RMM device status" id="rmm-strip"><div class="card-body py-2 px-3">'
        . '<div class="d-flex align-items-center flex-wrap rmm-strip-row"><div class="me-auto min-w-0"><strong class="h5 mb-0" id="rmm-device-name">' . rmmH(rivetRmmDeviceLabel(['display_name' => $vm['display_name'] ?? '', 'hostname' => $vm['hostname']])) . '</strong> '
        . (!empty($vm['can_name']) ? '<button type="button" class="btn btn-link btn-sm p-0 text-muted js-rmm-edit-name" id="rmm-edit-name" data-csrf="' . rmmH((string) ($_SESSION['csrf_token'] ?? '')) . '" data-link-id="' . (int) $vm['name_link_id'] . '" data-display-name="' . rmmH($vm['display_name'] ?? '') . '" data-hostname="' . rmmH($vm['hostname']) . '" title="Set a custom name" aria-label="Edit the device name"><i class="fas fa-pencil-alt fa-xs" aria-hidden="true"></i></button> ' : '')
        . (rivetRmmDeviceSubLabel(['display_name' => $vm['display_name'] ?? '', 'hostname' => $vm['hostname']]) !== '' ? '<span class="text-muted small ms-1" title="Hostname">' . rmmH($vm['hostname']) . '</span> ' : '')
        . '<span class="badge text-bg-' . $col . ' ms-2"><i class="fas ' . $icon . ' me-1" aria-hidden="true"></i>' . rmmH($vm['strip']['label']) . '</span> '
        . '<span class="badge text-bg-light border ms-1"><i class="' . $osIcon . ' me-1" aria-hidden="true"></i>' . $platformName . '</span>'
        . ($vm['pending_approval'] ? ' ' . rivetRmmUiPill('warn', 'Waiting for approval') : '') . ($vm['revoked'] ? ' ' . rivetRmmUiPill('crit', 'Revoked') : '')
        . ($vm['retired'] ? ' ' . rivetRmmUiPill('off', 'Retired') : '')
        . '<div class="text-muted small mt-1">' . $facts . '</div>' . $live . $remoteHint . $tagsRow . '</div>'
        . '<div class="d-flex align-items-center flex-wrap rmm-actions" role="group" aria-label="Device actions" style="gap:6px">' . $actions . '</div></div>' . $banners . $reasons . '</div></section>' . $volumesModal . $meshMapModal;
}

/**
 * The "+N more" modal: every volume DeviceVolumes::build() reported, pools (ZFS datasets, btrfs subvolumes, bind mounts) listed once with their children
 * indented underneath rather than one row per dataset. A volume marked `pseudo` (tmpfs, /run, /sys, EFI...) is never shown - DeviceHeader never counts it
 * in `more` either, so the two numbers agree.
 *
 * @param list<array<string,mixed>> $volumes DeviceHeader::build()['volumes']
 */
function rivetRmmUiVolumesModal(string $id, array $volumes): string
{
    $row = static function (array $v, bool $child) use (&$row): string {
        if ($v['pseudo']) {
            return '';
        }
        $pctTxt = $v['used_pct'] !== null ? (int) round($v['used_pct']) . '%' : 'no data';
        $bk = $v['level'] !== null ? rivetRmmUiKind((string) $v['level'])[0] : 'secondary';
        $sizeTxt = $v['free_bytes'] !== null && $v['total_bytes'] !== null ? rivetRmmUiBytes((float) $v['free_bytes']) . ' free of ' . rivetRmmUiBytes((float) $v['total_bytes']) : 'size not reported';
        $o = '<tr' . ($child ? ' class="rmm-vol-child"' : '') . '><td' . ($child ? ' class="ps-4"' : '') . '>' . ($child ? '<i class="fas fa-level-up-alt fa-rotate-90 me-1 text-muted" aria-hidden="true"></i>' : '')
            . rmmH($v['label']) . '</td><td>' . rmmH($v['fs_type'] ?? '') . '</td><td>' . rmmH($sizeTxt) . '</td><td><span class="badge text-bg-' . $bk . '">' . $pctTxt . '</span></td></tr>';
        if (!$child && isset($v['pool']['children']) && is_array($v['pool']['children'])) {
            foreach ($v['pool']['children'] as $c) {
                $o .= $row($c, true);
            }
        }

        return $o;
    };
    $rows = '';
    foreach ($volumes as $v) {
        $rows .= $row($v, false);
    }
    if ($rows === '') {
        $rows = '<tr><td colspan="4" class="text-muted">No other volumes reported.</td></tr>';
    }

    return '<div class="modal fade" id="' . rmmH($id) . '" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">'
        . '<div class="modal-header"><h5 class="modal-title">Volumes</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>'
        . '<div class="modal-body p-0"><table class="table table-sm mb-0"><thead><tr><th scope="col">Volume</th><th scope="col">Type</th><th scope="col">Free / total</th><th scope="col">Used</th></tr></thead><tbody>'
        . $rows . '</tbody></table></div></div></div></div>';
}

// ------------------------------------------------------------------ overview

function rivetRmmUiGaugeCard(array $g, bool $dim, ?string $stale): string
{
    $txt = ['ok' => 'OK', 'warn' => 'Warning', 'crit' => 'Critical', 'off' => 'No data'][$g['band']];

    return '<div class="ifm-card' . ($dim ? ' ifm-card-stale' : '') . '"><div class="d-flex align-items-center gap-2 px-2 py-2' . ($dim ? ' rmm-dim' : '') . '">'
        . rivetRmmUiGaugeSvg($g['label'], $g['value'], (int) $g['warn'], (int) $g['crit'], $g['band'])
        . '<div class="min-w-0"><div class="it-stat-label fw-semibold">' . rmmH($g['label']) . '</div><div class="text-muted small mb-1">' . rmmH($g['caption']) . '</div>'
        . rivetRmmUiPill($g['band'], $txt) . '</div></div>'
        . ($stale !== null ? '<div class="ifm-card-meta rmm-card-meta-flush"><span class="ifm-chip ifm-chip-stale">last reading ' . rmmH($stale) . '</span></div>' : '') . '</div>';
}

function rivetRmmUiStatCard(string $icon, string $tint, string $value, string $label, string $meta, string $extra = ''): string
{
    return '<div class="ifm-card"><div class="it-stat-card"><div class="it-stat-icon it-tint-' . rmmH($tint) . '"><i class="fas fa-' . rmmH($icon) . '" aria-hidden="true"></i></div>'
        . '<div class="it-stat-body"><div class="it-stat-value">' . $value . '</div><div class="it-stat-label">' . rmmH($label) . '</div></div></div>' . $extra
        . '<div class="ifm-card-meta">' . $meta . '</div></div>';
}

/**
 * The network tile: receive and send now, each as a bar against the highest rate of the last 24 hours (RmmReadModel::networkPeak(), fed by the metrics
 * subsystem). The agent reports no link speed, so the peak is the only honest "full". Without history (no samples yet, no asset) the bars are replaced by a
 * sentence, never by an empty or full bar.
 *
 * @param array<string,mixed> $vm rivetRmmUiPanel()
 */
function rivetRmmUiNetworkTile(array $vm): string
{
    $np = $vm['net_peak'];
    $rx = $vm['net']['rx_bps'];
    $tx = $vm['net']['tx_bps'];
    $row = static function (string $label, ?float $bps, ?array $side, bool $history, string $id): string {
        $peakBytes = is_array($side) ? $side['peak'] : null;
        $now = $bps === null ? '<span class="text-muted">no data</span>' : rmmH(rivetRmmUiMbit($bps));
        if (!$history || $peakBytes === null || $peakBytes <= 0) {
            return '<div class="px-3 pb-2"><div class="d-flex justify-content-between small"><span>' . rmmH($label) . '</span><b>' . $now . '</b></div>'
                . '<div class="small text-muted" id="' . $id . '-peak">' . ($history && $peakBytes !== null ? 'no traffic recorded in the last 24 hours' : 'no 24 hour history yet') . '</div></div>';
        }
        $peakBps = $peakBytes * 8;
        $pct = $bps === null ? null : min(100.0, $bps / $peakBps * 100);
        $at = is_array($side) && !empty($side['peak_at']) ? ' at ' . rivetRmmTime((string) $side['peak_at'], true, true, 'H:i') : '';

        return '<div class="px-3 pb-2"><div class="d-flex justify-content-between small"><span>' . rmmH($label) . '</span><b>' . $now . '</b></div>'
            . rivetRmmUiBar($pct, 'info', 6, $label . ' against the 24 hour peak') . '<div class="small text-muted" id="' . $id . '-peak">'
            . ($pct === null ? 'no current reading; ' : (int) round($pct) . '% of ') . '24 h peak ' . rmmH(rivetRmmUiMbit($peakBps)) . rmmH($at) . '</div></div>';
    };
    $history = is_array($np) && $np['history'];
    $body = $row('Receive', $rx, is_array($np) ? $np['rx'] : null, $history, 'rmm-net-rx') . $row('Send', $tx, is_array($np) ? $np['tx'] : null, $history, 'rmm-net-tx');

    return '<div class="ifm-card' . ($vm['offline'] ? ' rmm-dim' : '') . '" id="rmm-net"><div class="it-stat-card"><div class="it-stat-icon it-tint-info"><i class="fas fa-network-wired" aria-hidden="true"></i></div>'
        . '<div class="it-stat-body"><div class="it-stat-label fw-semibold">Network</div></div></div>' . $body
        . '<div class="ifm-card-meta"><span>link speed is not reported, so the bar shows the share of the 24 hour peak</span></div></div>';
}

function rivetRmmUiLiveHealth(array $vm): string
{
    if ($vm['state'] === 'never') {
        return rivetRmmUiEmpty('fas fa-hourglass-half', 'Waiting for the first check-in', 'The agent is enrolled but has not reported yet. Gauges, graphs and checks appear after its first report, usually within a few minutes.');
    }
    $stale = $vm['offline'] ? rivetRmmUiAgo($vm['age_s']) : null;
    $tiles = '';
    foreach ($vm['gauges'] as $g) {
        $tiles .= rivetRmmUiGaugeCard($g, $vm['offline'], $stale);
    }
    $tiles .= rivetRmmUiNetworkTile($vm);
    $boot = '';
    if (!$vm['offline'] && $vm['uptime_s'] !== null && $vm['last_checkin_at'] !== null) {
        $bootTs = strtotime($vm['last_checkin_at']) - (int) $vm['uptime_s'];
        $boot = '<span>last boot <b title="' . rmmH(rivetRmmTime($bootTs)) . '">' . rmmH(rivetRmmUiAgo(max(0, time() - $bootTs))) . '</b></span>';
    }
    $tiles .= rivetRmmUiStatCard('clock', $vm['pending_reboot'] ? 'warning' : 'success', $vm['offline'] || $vm['uptime_s'] === null ? '<span class="text-muted">unknown</span>' : rmmH(rivetRmmUiDuration((int) $vm['uptime_s'])),
        'Uptime', $boot . ($vm['pending_reboot'] ? rivetRmmUiPill('warn', 'Reboot pending') : '<span>' . ($vm['pending_reboot'] === null ? 'reboot state not reported' : 'no reboot pending') . '</span>'));
    $age = (int) ($vm['age_s'] ?? 0);
    $seg = $age > $vm['offline_after_s'] ? 3 : ($age > (int) round($vm['expected_interval_s'] * 1.1) ? 2 : 1);
    $sk = [1 => 'ok', 2 => 'warn', 3 => 'crit'][$seg];
    $bars = '';
    for ($i = 1; $i <= 3; $i++) {
        $bars .= '<div class="progress flex-fill" style="height:5px"><div class="progress-bar bg-' . rivetRmmUiKind($sk)[0] . '" style="width:' . ($seg >= $i ? 100 : 0) . '%"></div></div>';
    }
    $tiles .= rivetRmmUiStatCard('heartbeat', ['ok' => 'success', 'warn' => 'warning', 'crit' => 'danger'][$sk], rmmH(rivetRmmUiAgo($age)), 'Agent contact',
        '<span>expected every ' . rmmH(rivetRmmUiDuration($vm['expected_interval_s'])) . '; offline after ' . rmmH(rivetRmmUiDuration($vm['offline_after_s'])) . '</span>',
        '<div class="px-3 pb-1 d-flex gap-1" role="img" aria-label="Agent check-in freshness: ' . [1 => 'on time', 2 => 'late', 3 => 'overdue'][$seg] . '">' . $bars . '</div>');

    return '<h6 class="ifm-family">Live health</h6><p class="small text-muted mb-2">' . ($vm['offline'] ? 'Last reading before the device went offline.' : 'Latest agent sample, as of this page load.')
        . ' A reading the agent could not take shows as "no data", never as zero.</p><div class="ifm-cards">' . $tiles . '</div>';
}

function rivetRmmUiAlertsCard(array $vm): string
{
    $item = static function (array $a, bool $open): string {
        $k = $a['kind'];
        $meta = $open ? 'Open for ' . rmmH(rivetRmmUiDuration(rivetRmmUiAgeOf($a['created_at'], null, true))) . ($a['ticket_id'] ? ' &middot; <a href="/agent/ticket.php?ticket_id=' . (int) $a['ticket_id'] . '">ticket #' . (int) $a['ticket_id'] . '</a>' : ' &middot; no ticket')
            : 'Resolved ' . rmmH(rivetRmmUiAgo(rivetRmmUiAgeOf($a['resolved_at'], null, true)));

        return '<li class="list-group-item d-flex align-items-start gap-2"><i class="fas ' . ($k === 'crit' ? 'fa-times-circle text-danger' : 'fa-exclamation-triangle text-warning') . ' mt-1" aria-hidden="true"></i>'
            . '<div class="me-auto min-w-0">' . rivetRmmUiPill($k, $k === 'crit' ? 'Critical' : 'Warning') . ' <span class="rmm-wrap">' . rmmH(mb_strimwidth((string) $a['message'], 0, 300, '...')) . '</span>'
            . '<div class="text-muted small">' . $meta . '</div></div></li>';
    };
    $open = $vm['alerts']['open'];
    $o = '<ul class="list-group list-group-flush">';
    $o .= $open === [] ? '<li class="list-group-item text-muted small"><i class="fas fa-check-circle text-success me-1" aria-hidden="true"></i>No open alerts.</li>' : implode('', array_map(static fn ($a) => $item($a, true), $open));
    $o .= '</ul>';
    if ($vm['alerts']['recent'] !== []) {
        $o .= '<div class="card-header py-1 border-top"><span class="ifm-toolbar-label">Recently resolved</span></div><ul class="list-group list-group-flush">'
            . implode('', array_map(static fn ($a) => $item($a, false), $vm['alerts']['recent'])) . '</ul>';
    }
    $head = ($open !== [] ? rivetRmmUiPill('crit', count($open) . ' open') : rivetRmmUiPill('ok', 'None open'))
        . '<a class="small ms-2" href="/agent/rmm_alerts.php?status=all&amp;asset_id=' . (int) $vm['asset_id'] . '">All alerts for this device</a>';

    return '<div class="col-lg-6">' . '<section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-' . ($open !== [] ? 'danger' : 'success') . ')" id="rmm-alerts"><div class="card-header py-2 d-flex align-items-center flex-wrap" style="gap:4px">'
        . '<h6 class="mb-0 me-auto"><i class="fas fa-bell me-2 text-warning" aria-hidden="true"></i>Alerts</h6>' . $head . '</div>' . $o . '</section></div>';
}

/**
 * The MeshCentral agent state of a device (RivetCore 1.0.0-rc.12): installed with its version, or the install error; and what the server did with the reported node id.
 * A `conflict`, a `kept_manual` and a `needs_approval` (RivetCore 1.0.0-rc.31) carry a visible hint (an alert, not just a pill) because the technician has something to
 * decide; `needs_approval` also carries an administrator's "Approve and map this node" button (wired by js/rmm_panel.js and agent/rmm_agent_device.php). Empty string
 * for a device that never reported a Mesh agent. Server text (the error) and the node id are escaped here.
 *
 * @param array<string,mixed>|null $ma rivetRmmUiMeshAgent()
 * @param bool $nested true inside an existing card body (the Remote tab), false as a block of its own in a card
 */
function rivetRmmUiMeshAgentHtml(?array $ma, bool $admin, bool $nested = false): string
{
    if ($ma === null) {
        return '';
    }
    $head = $ma['installed'] ? rivetRmmUiPill('ok', 'MeshCentral agent installed') . ($ma['version'] !== null ? ' <span class="small text-muted">version ' . rmmH($ma['version']) . '</span>' : '')
        : rivetRmmUiPill($ma['error'] !== null ? 'warn' : 'off', $ma['error'] !== null ? 'MeshCentral agent not installed' : 'No MeshCentral agent');
    $o = '<div class="' . ($nested ? 'border-top pt-2 mt-3' : 'card-body border-top py-2') . ' rmm-mesh-agent" data-rmm-mesh-agent="' . ($ma['installed'] ? 'installed' : 'not_installed') . '" data-rmm-mesh-map="' . rmmH((string) $ma['map_state']) . '">'
        . '<div class="d-flex flex-wrap align-items-center gap-2"><span class="small fw-semibold">MeshCentral agent</span>' . $head
        . ($ma['reported_at'] !== null ? '<span class="small text-muted ms-auto">reported ' . rivetRmmUiTime((string) $ma['reported_at']) . '</span>' : '') . '</div>';
    if ($ma['error'] !== null) {
        $o .= '<p class="small mt-2 mb-0" role="status"><i class="fas fa-exclamation-triangle text-warning me-1" aria-hidden="true"></i>The installer could not install it: ' . rmmH($ma['error'])
            . '. The RivetMSP agent itself is fine. Check the MeshCentral settings, then install it again.</p>';
    }
    if ($ma['installed'] && $ma['map_state'] === 'mapped') {
        $o .= '<p class="small text-muted mt-2 mb-0">Its node is mapped to this device' . ($admin && $ma['node_id'] !== '' ? ' (' . rmmH($ma['node_id']) . ')' : '') . '.</p>';
    } elseif ($ma['map_state'] === 'conflict') {
        $other = $ma['conflict_device_id'] !== null && $ma['conflict_device_id'] > 0
            ? 'another device of this client (<a href="/agent/rmm_agent_device.php?device_id=' . (int) $ma['conflict_device_id'] . '">device ' . (int) $ma['conflict_device_id'] . '</a>)' : 'another device';
        $o .= '<div class="alert alert-warning py-2 mt-2 mb-0" role="alert" data-rmm-mesh-hint="conflict"><div><i class="fas fa-exclamation-triangle me-1" aria-hidden="true"></i><strong>Not mapped.</strong> The MeshCentral node this device reported is already mapped to '
            . $other . ', so nothing was moved. A machine cloned from an image carries the same node id. Check which machine really owns the node before mapping it by hand.</div></div>';
    } elseif ($ma['map_state'] === 'kept_manual') {
        $o .= '<div class="alert alert-info py-2 mt-2 mb-0" role="status" data-rmm-mesh-hint="kept_manual"><div><i class="fas fa-info-circle me-1" aria-hidden="true"></i><strong>Your mapping was kept.</strong> The agent reported a different node than the one an administrator mapped by hand'
            . ($ma['node_id'] !== '' ? ' (' . rmmH($ma['node_id']) . ')' : '') . '. ' . ($admin ? 'To use the reported node, check it in MeshCentral, then map it below. A node the agent reports never replaces a mapping by itself.'
                : 'An administrator can change the mapping.') . '</div></div>';
    } elseif ($ma['map_state'] === 'needs_approval') {
        // RivetCore 1.0.0-rc.31 (review F1): the node id is only what the device says, so Core no longer maps it by itself. The Approve button is the old one-click flow
        // Core's notes suggest: the same 'set_mesh_node' action as the mapping form, with the node id shown here (the one the administrator checked), behind a RivetDialog.
        $node = $admin ? (string) $ma['node_id'] : '';
        $o .= '<div class="alert alert-warning py-2 mt-2 mb-0" role="status" data-rmm-mesh-hint="needs_approval"><div><i class="fas fa-user-check me-1" aria-hidden="true"></i><strong>Node not approved yet.</strong> This device reported a MeshCentral node'
            . ($node !== '' ? ' (' . rmmH($node) . ')' : '') . ' that nobody has approved. A device\'s own report does not prove that the node is this machine, so Remote does not use it until '
            . ($admin ? 'you check this node in MeshCentral, then map it.' : 'an administrator checks the node in MeshCentral and maps it.') . '</div>'
            . ($node !== '' ? '<div class="mt-2"><button type="button" class="btn btn-sm btn-outline-primary rmm-mesh-approve" data-rmm-mesh-approve="' . rmmH($node) . '"><i class="fas fa-check me-1" aria-hidden="true"></i>Approve and map this node</button></div>' : '')
            . '</div>';
    }

    return $o . '</div>';
}

/**
 * The manual MeshCentral node-mapping form (administrators only - the caller checks $perm['admin']/can_map_manually): rendered twice (the Remote tab's
 * inline copy, and the header's "Map Mesh node" modal, RivetCore 1.0.0-rc.28) sharing the same field names and the same 'set_mesh_node' POST action, so
 * js/rmm_panel.js wires every .rmm-mesh-map-form on the page instead of a single #rmm-mesh-form id - the logic (the form, the handler) is reused, not
 * duplicated; only the two places it is shown differ. $suffix keeps element ids unique when both copies are on the page at once.
 */
function rivetRmmUiMeshMapForm(string $nodeId, string $suffix = ''): string
{
    $nodeField = 'rmm-mesh-node' . $suffix;
    $helpId = $nodeField . '-help';

    return '<form class="row g-2 align-items-end rmm-mesh-map-form"><div class="col-12"><label class="form-label small mb-1" for="' . $nodeField . '">MeshCentral node id (administrators)</label>'
        . '<input class="form-control form-control-sm font-monospace" id="' . $nodeField . '" name="mesh_node_id" maxlength="2048" value="' . rmmH($nodeId) . '" placeholder="node//... or the MeshCentral address of the device" aria-describedby="' . $helpId . '">'
        . '<div class="form-text" id="' . $helpId . '">In MeshCentral open the device and copy the address bar, or paste the node id. Any form is accepted and shown as <code>node//</code> plus 64 characters.</div></div>'
        . '<div class="col-12"><button class="btn btn-sm btn-outline-primary" type="submit">Save mapping</button> <span class="small text-muted">Leave empty to clear. A node set here is kept when the Mesh agent reports a different one: a node the agent reports is used only once an administrator maps it.</span></div></form>';
}

/** The header's "Map Mesh node" modal (RivetCore 1.0.0-rc.28 device header view-model) - same form as the Remote tab's, reused via rivetRmmUiMeshMapForm(). */
function rivetRmmUiMeshMapModal(string $nodeId): string
{
    return '<div class="modal fade" id="rmmMeshMapModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">'
        . '<div class="modal-header"><h5 class="modal-title">Map Mesh node</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>'
        . '<div class="modal-body">' . rivetRmmUiMeshMapForm($nodeId, '-modal') . '</div></div></div></div>';
}

function rivetRmmUiRemoteCard(array $vm): string
{
    $perm = $vm['perm'];
    $m = $vm['mesh'];
    if (!$m['configured'] && !$perm['admin']) {
        return '';   // Mesh is not set up: nothing to offer or explain to a technician
    }
    $body = '<div class="card-body py-2">';
    if ($m['configured']) {
        $ok = $perm['remote'] && $m['mapped'] && $vm['usable'] && $vm['state'] !== 'never';
        $reason = !$perm['remote'] ? 'Your role cannot open remote sessions.' : (!$m['mapped'] ? 'Map a MeshCentral node first (administrator).' : 'Available once the device is approved and has checked in.');
        $body .= '<div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-success btn-sm" id="rmm-remote-btn"' . ($ok ? '' : ' disabled aria-disabled="true" title="' . rmmH($reason) . '"')
            . '><i class="fas fa-desktop me-1" aria-hidden="true"></i>Remote desktop</button></div>';
        if (!$ok) {
            $body .= '<p class="text-muted small mt-2 mb-0">' . rmmH($reason) . '</p>';
        } elseif ($vm['offline']) {
            $body .= '<p class="text-muted small mt-2 mb-0">The device is offline. A session can be forced but will likely fail.</p>';
        }
    } else {
        $body .= '<p class="text-muted small mb-0">MeshCentral is not configured. ' . ($perm['admin'] ? '<a href="/admin/rmm_mesh_wizard.php" data-rmm-remote-setup-link>Open the Remote access setup</a>.' : 'An administrator can set it up under Administration, Remote access (MeshCentral) setup.') . '</p>';
    }
    $body .= '</div>' . rivetRmmUiMeshAgentHtml($vm['mesh_agent'] ?? null, (bool) $perm['admin']);
    if ($perm['admin']) {
        $body .= '<div class="card-body border-top py-2">' . rivetRmmUiMeshMapForm((string) $m['node_id']) . '</div>';
    }
    if ($perm['remote'] && $m['configured']) {
        $body .= '<div class="card-header py-1 border-top"><span class="ifm-toolbar-label">Recent sessions</span></div><ul class="list-group list-group-flush">';
        if ($vm['remote_sessions'] === []) {
            $body .= '<li class="list-group-item text-muted small">No sessions recorded.</li>';
        }
        foreach ($vm['remote_sessions'] as $s) {
            $body .= '<li class="list-group-item d-flex align-items-start gap-2"><i class="fas fa-user mt-1 text-secondary" aria-hidden="true"></i><div class="me-auto">' . rmmH($s['user_name'] ?? 'A user')
                . ' opened a remote session<div class="text-muted small">' . ($s['source_ip'] ? 'from ' . rmmH($s['source_ip']) : '') . '</div></div><span class="text-muted small text-nowrap">'
                . rmmH(rivetRmmUiAgo(rivetRmmUiAgeOf($s['created_at'], null, true))) . '</span></li>';
        }
        $body .= '</ul>';
    }

    return '<div class="col-lg-6"><section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-info)" id="rmm-remote"><div class="card-header py-2 d-flex align-items-center flex-wrap" style="gap:4px">'
        . '<h6 class="mb-0 me-auto"><i class="fas fa-desktop me-2 text-info" aria-hidden="true"></i>Remote access</h6>'
        . ($m['configured'] ? ($m['mapped'] ? rivetRmmUiPill('ok', 'MeshCentral node mapped') : rivetRmmUiPill('off', 'No node mapped')) : rivetRmmUiPill('off', 'Not configured')) . '</div>' . $body . '</section></div>';
}

function rivetRmmUiChecksCard(array $vm): string
{
    $c = $vm['check_counts'];
    $map = ['ok' => ['ok', 'Passing'], 'warn' => ['warn', 'Warning'], 'fail' => ['crit', 'Failing'], 'unknown' => ['off', 'Unknown']];
    $rows = '';
    foreach ($vm['checks'] as $ch) {
        $m = $map[$ch['shown_status']];
        $changed = $ch['last_changed_at'] !== null ? rivetRmmUiDuration(rivetRmmUiAgeOf($ch['last_changed_at'])) : null;
        $rows .= '<tr class="' . ($ch['shown_status'] === 'fail' ? 'table-danger' : ($ch['shown_status'] === 'warn' ? 'table-warning' : '')) . '"><td class="ps-3">' . rivetRmmUiPill($m[0], $m[1]) . '</td>'
            . '<td><div class="ifm-mono">' . rmmH($ch['key']) . '</div><div class="text-muted small">' . rmmH($ch['type']) . (($ch['consecutive_failures'] ?? 0) > 0 ? ' &middot; ' . (int) $ch['consecutive_failures'] . ' failures in a row' : '') . '</div></td>'
            . '<td class="rmm-wrap">' . rmmH($ch['detail']) . '<div class="text-muted small">reported ' . rivetRmmUiTime($ch['last_reported_at']) . '</div></td>'
            . '<td class="text-nowrap small">' . ($changed === null ? '<span class="text-muted">not recorded</span>' : ($ch['status'] === 'ok' ? 'steady for ' : 'since ') . rmmH($changed)) . '</td>'
            . ($vm['check_history_on'] ? '<td class="rmm-trend-cell">' . (isset($vm['trend_keys'][(string) $ch['key']]) ? '<span class="rmm-trend-slot text-muted small" data-key="' . rmmH((string) $ch['key']) . '" data-offline="' . ($vm['offline'] ? '1' : '0') . '">Loading history&hellip;</span>' : rivetRmmUiTrendCell((string) $ch['key'], $vm['trends'][(string) $ch['key']] ?? null, (bool) $vm['offline'])) . '</td>' : '')
            . '<td>' . ($ch['alert_id'] ? '<a class="badge text-bg-light border" href="/agent/rmm_alerts.php?status=all&amp;asset_id=' . (int) $vm['asset_id'] . '">alert #' . (int) $ch['alert_id'] . '</a>' : '<span class="text-muted">none</span>') . '</td></tr>';
    }
    if ($vm['checks'] === []) {
        $table = rivetRmmUiEmpty('fas fa-heartbeat', 'No check result yet', $vm['state'] === 'never' ? 'The device has not checked in yet.' : 'No checks are configured, or none has reported since the agent last restarted.');
    } else {
        $table = '<div class="table-responsive"><table class="table table-hover table-sm mb-0">' . rivetRmmUiThead($vm['check_history_on'] ? ['Status', 'Check', 'Last result', 'Last change', 'Trend (' . (int) $vm['trend_hours'] . ' h)', 'Alert'] : ['Status', 'Check', 'Last result', 'Last change', 'Alert']) . '<tbody>' . $rows . '</tbody></table></div>';
    }
    $head = ($c['fail'] ? rivetRmmUiPill('crit', $c['fail'] . ' failing') : '') . ($c['warn'] ? rivetRmmUiPill('warn', $c['warn'] . ' warning') : '')
        . ($vm['checks'] !== [] ? rivetRmmUiPill($vm['offline'] ? 'off' : 'ok', $vm['offline'] ? $c['unknown'] . ' unknown while offline' : $c['ok'] . ' passing') : '');

    return rivetRmmUiCard('Checks', 'heartbeat', $table, 'success', $head, true, 'rmm-checks');
}

/**
 * The Performance section: one line chart per metric family over the last 24 hours (average per hour, with the hour's maximum dashed), drawn by js/rmm_panel.js
 * with the Chart.js the app already ships; the same numbers are in a table behind a disclosure, so the charts are never the only way to read them. States the
 * RivetMSP-specific fact that the history is stored in the database and for how long.
 *
 * @param array<string,mixed> $perf rivetRmmUiPerformance()
 */
function rivetRmmUiPerformanceCharts(array $perf, bool $offline): string
{
    $note = '<p class="small text-muted mb-2"><i class="fas fa-database me-1" aria-hidden="true"></i>History is stored in the database: one summary per metric per hour, kept '
        . (int) $perf['retention_days'] . ' days' . ($offline ? '; the device is offline, so the charts end at its last report' : '') . '. The gauges above are the latest check-in.</p>';
    if ($perf['charts'] === []) {
        return '<div class="card card-dark mb-3"><div class="card-body">' . $note . '<p class="mb-0 text-muted small" id="rmm-perf-empty">No history has been recorded for this device yet. Charts appear after a few check-ins; an hour is drawn once it has data.</p></div></div>';
    }
    $cards = '';
    foreach ($perf['charts'] as $c) {
        $fmt = static fn (float $v): string => $c['unit'] === 'percent' ? rtrim(rtrim(number_format($v, 1), '0'), '.') . '%' : rivetRmmUiMbit($v * 8);
        $rows = '';
        $peak = null;
        foreach ($c['series'] as $s) {
            foreach ($s['points'] as $p) {
                $rows .= '<tr><td>' . rmmH(rivetRmmTime((int) $p['t'])) . '</td><td>' . rmmH($s['label']) . '</td><td>' . rmmH($fmt((float) $p['avg'])) . '</td><td>' . rmmH($fmt((float) $p['max'])) . '</td></tr>';
                $peak = $peak === null ? (float) $p['max'] : max($peak, (float) $p['max']);
            }
        }
        $json = json_encode(['unit' => $c['unit'], 'tz' => rivetRmmTimeZone()->getName(), 'series' => $c['series']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?: '{}';
        $cards .= '<div class="col-lg-6 mb-3"><div class="card card-dark h-100" id="rmm-perf-' . rmmH($c['id']) . '"><div class="card-header py-2 d-flex align-items-center"><h6 class="mb-0 me-auto">' . rmmH($c['title'])
            . '</h6><span class="small text-muted">24 h peak ' . rmmH($peak === null ? 'n/a' : $fmt($peak)) . '</span></div><div class="card-body pb-2">'
            . '<div class="rmm-perf-canvas"><canvas data-rmm-chart="' . rmmH($json) . '" role="img" aria-label="' . rmmH($c['title']) . ' over the last 24 hours, average per hour"></canvas></div>'
            . '<details class="mt-2 small"><summary>Show the numbers</summary><div class="table-responsive"><table class="table table-sm mb-0"><caption class="visually-hidden">' . rmmH($c['title']) . ' per hour</caption>'
            . rivetRmmUiThead(['Hour', 'Series', 'Average', 'Highest']) . '<tbody>' . $rows . '</tbody></table></div></details></div></div></div>';
    }

    return $note . '<div class="row" id="rmm-perf">' . $cards . '</div>';
}

/** @param string $performanceHtml extra Performance markup, or '' (RivetMSP has no metrics subsystem, so the caller passes the explanation in $performanceNote) */
function rivetRmmUiOverview(array $vm, string $performanceHtml, string $performanceNote): string
{
    $o = rivetRmmUiLiveHealth($vm);
    if ($vm['state'] === 'never') {
        return $o;
    }
    if ($performanceHtml === '' && is_array($vm['perf'] ?? null)) {
        $performanceHtml = rivetRmmUiPerformanceCharts($vm['perf'], (bool) $vm['offline']);
    }
    if ($performanceHtml !== '') {
        $o .= '<h6 class="ifm-family mt-3">Performance</h6>' . $performanceHtml;
    } elseif ($performanceNote !== '') {
        $o .= '<h6 class="ifm-family mt-3">Performance</h6><div class="card card-dark mb-3"><div class="card-body">' . $performanceNote . '</div></div>';
    }
    $o .= '<div class="row mt-2">' . rivetRmmUiAlertsCard($vm) . rivetRmmUiRemoteCard($vm) . '</div>' . rivetRmmUiChecksCard($vm);

    return $o;
}

// ------------------------------------------------------------------ inventory

function rivetRmmUiInventory(array $vm): string
{
    $inv = $vm['inventory'];
    if ($inv === []) {
        $act = $vm['perm']['run_saved'] && $vm['usable'] && $vm['state'] !== 'never' ? '<button type="button" class="btn btn-sm btn-outline-secondary" id="rmm-collect-empty"><i class="fas fa-sync-alt me-1" aria-hidden="true"></i>Collect inventory now</button>' : '';

        return rivetRmmUiEmpty('fas fa-microchip', 'No inventory yet', 'The agent sends its hardware and operating system summary with its first check-in and again at least daily.', $act);
    }
    $nd = static fn ($v) => rivetRmmUiOrNoData($v);
    $cpu = $inv['cpu']['model'] ?? null;
    $mem = isset($inv['memory_total_bytes']) && is_numeric($inv['memory_total_bytes']) ? rivetRmmUiBytes((float) $inv['memory_total_bytes']) : null;
    $hw = rivetRmmUiDl([
        ['Make / model', $nd(trim((string) ($inv['manufacturer'] ?? '') . ' ' . (string) ($inv['model'] ?? '')))],
        ['Serial', '<span class="ifm-mono">' . $nd($inv['serial'] ?? null) . '</span>'],
        ['CPU', $nd($cpu !== null ? $cpu . (!empty($inv['cpu']['cores']) ? ' (' . (int) $inv['cpu']['cores'] . ' cores)' : '') : null)],
        ['Memory', $nd($mem)],
    ]);
    $os = rivetRmmUiDl([
        ['Operating system', $nd($vm['os_label'])],
        ['Architecture', $nd($vm['arch'])],
        ['Logged-in user', $nd($vm['logged_in_user'])],
        ['Pending reboot', $vm['pending_reboot'] === null ? '<span class="text-muted">not reported</span>' : ($vm['pending_reboot'] ? rivetRmmUiPill('warn', 'Yes') : 'No')],
        ['Inventory collected', $vm['last_inventory_at'] ? rivetRmmUiTime($vm['last_inventory_at']) : '<span class="text-muted">not reported</span>'],
    ]);
    $disks = '';
    foreach ((array) ($inv['disks'] ?? []) as $d) {
        if (!is_array($d)) {
            continue;
        }
        $t = isset($d['total_bytes']) && is_numeric($d['total_bytes']) ? (float) $d['total_bytes'] : null;
        $f = isset($d['free_bytes']) && is_numeric($d['free_bytes']) ? (float) $d['free_bytes'] : null;
        $used = $t !== null && $f !== null && $t > 0 ? round(($t - $f) / $t * 100, 1) : null;
        $bk = rivetRmmUiBand($used, rivetRmmUiBands()['disk']);
        $disks .= '<tr><td class="ps-3 ifm-mono">' . rmmH($d['mount'] ?? '') . '</td><td>' . rmmH($d['fs'] ?? '') . '</td><td>' . rmmH(rivetRmmUiBytes($t)) . '</td><td>' . rmmH(rivetRmmUiBytes($f)) . '</td>'
            . '<td class="rmm-usedcell">' . ($used === null ? '<span class="text-muted">no data</span>' : '<div class="d-flex align-items-center gap-2"><div class="flex-fill">' . rivetRmmUiBar($used, $bk, 6, 'Used') . '</div><span class="small">' . (int) round($used) . '%</span></div>') . '</td></tr>';
    }
    $net = '';
    foreach ((array) ($inv['network'] ?? []) as $n) {
        if (is_array($n)) {
            $net .= '<tr><td class="ps-3">' . rmmH($n['name'] ?? '') . '</td><td class="ifm-mono">' . rmmH($n['mac'] ?? '') . '</td><td class="ifm-mono">' . rmmH(implode(', ', array_map('strval', array_slice((array) ($n['ips'] ?? []), 0, 12)))) . '</td></tr>';
        }
    }
    $tbl = static fn (array $cols, string $rows, string $empty): string => $rows === '' ? '<div class="p-3 text-muted small">' . rmmH($empty) . '</div>'
        : '<div class="table-responsive"><table class="table table-hover table-sm mb-0">' . rivetRmmUiThead($cols) . '<tbody>' . $rows . '</tbody></table></div>';

    $software = '';
    foreach (array_slice((array) ($inv['software'] ?? []), 0, 500) as $s) {
        if (is_array($s)) {
            $software .= '<tr><td class="ps-3">' . rmmH($s['name'] ?? '') . '</td><td class="ifm-mono">' . rmmH($s['version'] ?? '') . '</td><td>' . rmmH($s['publisher'] ?? '') . '</td></tr>';
        }
    }
    $services = '';
    foreach (array_slice((array) ($inv['services'] ?? []), 0, 500) as $s) {
        if (is_array($s)) {
            $services .= '<tr><td class="ps-3">' . rmmH($s['name'] ?? '') . '</td><td>' . rmmH($s['state'] ?? '') . '</td><td>' . rmmH($s['start_type'] ?? '') . '</td></tr>';
        }
    }
    $softCard = $software !== '' ? rivetRmmUiCard('Installed software', 'cube', $tbl(['Name', 'Version', 'Publisher'], $software, ''), '', '', true)
        : rivetRmmUiCard('Installed software', 'cube', $vm['software'] !== null
            ? rivetRmmUiEmpty('fas fa-cube', 'See the Software tab', 'The installed software list, its search and its change history are on the Software tab.')
            : rivetRmmUiEmpty('fas fa-cube', 'Software inventory is off', 'An administrator can switch it on under Administration, Endpoint agent, Software inventory and history. Agents send nothing until then.'));
    $svcCard = $services !== '' ? rivetRmmUiCard('Services', 'cogs', $tbl(['Service', 'State', 'Start type'], $services, ''), '', '', true)
        : rivetRmmUiCard('Services', 'cogs', rivetRmmUiEmpty('fas fa-cogs', 'Not collected yet', 'The agent does not report services in this release. The list arrives with the service and process manager (Phase 6).'));

    return '<div class="row"><div class="col-lg-6">' . rivetRmmUiCard('Hardware', 'microchip', $hw) . '</div><div class="col-lg-6">' . rivetRmmUiCard('Operating system', 'server', $os) . '</div></div>'
        . rivetRmmUiCard('Disks', 'hdd', $tbl(['Volume', 'Filesystem', 'Size', 'Free', 'Used'], $disks, 'No disks reported.'), '', '', true)
        . rivetRmmUiCard('Network adapters', 'network-wired', $tbl(['Adapter', 'MAC', 'Addresses'], $net, 'No network adapters reported.'), '', '', true)
        . '<div class="row"><div class="col-lg-6">' . $softCard . '</div><div class="col-lg-6">' . $svcCard . '</div></div>';
}

// ------------------------------------------------------------------ software (RivetCore 1.0.0-rc.9, behind the inventory_software switch)

/** URL of the asset page's Software tab with the given search state. */
function rivetRmmUiSoftwareUrl(array $vm, array $over = []): string
{
    $sw = $vm['software'];
    $q = array_merge(['asset_id' => (int) $vm['asset_id'], 'swq' => $sw['q'], 'swp' => $sw['page'], 'swr' => $sw['show_removed'] ? 1 : 0], $over);
    $q = array_filter($q, static fn ($v, $k) => $k === 'asset_id' || ($v !== '' && $v !== 0 && !($k === 'swp' && $v === 1)), ARRAY_FILTER_USE_BOTH);

    return '/agent/asset_details.php?' . http_build_query($q) . '#rmm-software';
}

/**
 * The Software tab: the current list (search by name, optionally with what was removed), the change log (installed, upgraded, downgraded, removed) and
 * when the device last reported. All of it is device-supplied text: escaped on output.
 *
 * @param array<string,mixed> $vm rivetRmmUiPanel() with a non-null `software`
 */
function rivetRmmUiSoftware(array $vm): string
{
    $sw = $vm['software'];
    $st = $sw['state'];
    $perm = $vm['perm'];
    $refresh = $perm['run_saved'] && $vm['usable'] && $vm['state'] !== 'never'
        ? '<button type="button" class="btn btn-sm btn-outline-secondary" id="rmm-sw-refresh"><i class="fas fa-sync-alt me-1" aria-hidden="true"></i>Ask for a full list</button>' : '';
    if (!$st['reported']) {
        $why = $vm['state'] === 'never' ? 'The device has not checked in yet.' : (!$st['capable'] ? 'This agent has not announced software inventory. Agents older than RivetCore 1.0.0-rc.9 cannot report it; update the agent (Administration, Endpoint agent, Agent binaries).'
            : 'The agent announced software inventory and sends its first list at a coming check-in (at most once an hour).');

        return rivetRmmUiEmpty('fas fa-cube', 'No software list yet', $why, $refresh);
    }
    $sum = '<p class="small text-muted mb-2"><b>' . (int) $st['count'] . '</b> installed &middot; last report ' . rivetRmmUiTime($st['reported_at']) . ' &middot; last full list ' . rivetRmmUiTime($st['full_at'])
        . ($st['resync_requested'] ? ' &middot; ' . rivetRmmUiPill('info', 'full list requested') : '') . ' ' . $refresh . '</p>';
    $form = '<form class="d-flex flex-wrap align-items-center gap-2 mb-3" method="get" action="/agent/asset_details.php#rmm-software" role="search" aria-label="Search this device\'s software">'
        . '<input type="hidden" name="asset_id" value="' . (int) $vm['asset_id'] . '"><label class="visually-hidden" for="rmm-sw-q">Search software by name</label>'
        . '<input class="form-control form-control-sm w-auto" id="rmm-sw-q" name="swq" type="search" maxlength="100" placeholder="Search by name" value="' . rmmH($sw['q']) . '">'
        . '<div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="rmm-sw-removed" name="swr" value="1"' . ($sw['show_removed'] ? ' checked' : '') . '><label class="form-check-label small" for="rmm-sw-removed">Include removed</label></div>'
        . '<button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-search me-1" aria-hidden="true"></i>Search</button>'
        . ($sw['q'] !== '' || $sw['show_removed'] ? '<a class="btn btn-sm btn-outline-secondary" href="' . rmmH(rivetRmmUiSoftwareUrl($vm, ['swq' => '', 'swp' => 1, 'swr' => 0])) . '">Clear</a>' : '') . '</form>';
    $rows = '';
    foreach ($sw['items'] as $r) {
        $gone = $r['removed_at'] !== null;
        $rows .= '<tr' . ($gone ? ' class="text-muted"' : '') . '><td class="ps-3 rmm-wrap">' . rmmH($r['name']) . ($gone ? ' ' . rivetRmmUiPill('off', 'Removed') : '') . '</td><td class="ifm-mono">' . rmmH($r['version'] === '' ? 'unknown' : $r['version'])
            . '</td><td class="rmm-wrap">' . rivetRmmUiOrNoData($r['publisher'], 'not reported') . '</td><td>' . rmmH($r['source']) . '</td><td class="text-nowrap">' . rivetRmmUiOrNoData($r['installed_on'], 'not reported')
            . '</td><td class="text-nowrap">' . ($gone ? 'removed ' . rivetRmmUiTime($r['removed_at']) : 'seen ' . rivetRmmUiTime($r['first_seen_at'])) . '</td></tr>';
    }
    $cur = $rows === '' ? '<div class="p-3 text-muted small">' . ($sw['q'] !== '' ? 'No software matches "' . rmmH($sw['q']) . '".' : 'Nothing is listed.') . '</div>'
        : '<div class="table-responsive"><table class="table table-hover table-sm mb-0"><caption class="visually-hidden">Software installed on this device</caption>'
            . rivetRmmUiThead(['Name', 'Version', 'Publisher', 'Source', 'Installed', 'First seen / removed']) . '<tbody>' . $rows . '</tbody></table></div>';
    $pager = '';
    if ($sw['pages'] > 1) {
        $pager = '<nav class="d-flex align-items-center justify-content-between p-3 border-top" aria-label="Software pages"><span class="small text-muted">Page ' . (int) $sw['page'] . ' of ' . (int) $sw['pages'] . ', ' . (int) $sw['total'] . ' items</span><div class="btn-group btn-group-sm">'
            . ($sw['page'] > 1 ? '<a class="btn btn-outline-secondary" href="' . rmmH(rivetRmmUiSoftwareUrl($vm, ['swp' => $sw['page'] - 1])) . '" rel="prev">Previous</a>' : '<span class="btn btn-outline-secondary disabled" aria-disabled="true">Previous</span>')
            . ($sw['page'] < $sw['pages'] ? '<a class="btn btn-outline-secondary" href="' . rmmH(rivetRmmUiSoftwareUrl($vm, ['swp' => $sw['page'] + 1])) . '" rel="next">Next</a>' : '<span class="btn btn-outline-secondary disabled" aria-disabled="true">Next</span>') . '</div></nav>';
    } else {
        $pager = '<div class="px-3 py-2 border-top small text-muted">' . (int) $sw['total'] . ' item' . ($sw['total'] === 1 ? '' : 's') . '</div>';
    }
    $kinds = ['installed' => ['info', 'Installed'], 'upgraded' => ['ok', 'Upgraded'], 'downgraded' => ['warn', 'Downgraded'], 'removed' => ['off', 'Removed']];
    $hist = '';
    foreach ($sw['history']['items'] as $h) {
        $k = $kinds[$h['change']] ?? ['off', ucfirst((string) $h['change'])];
        $ver = $h['old_version'] !== null && $h['new_version'] !== null ? rmmH($h['old_version']) . ' <i class="fas fa-arrow-right text-muted" aria-label="to"></i> ' . rmmH($h['new_version'])
            : rmmH($h['new_version'] ?? $h['old_version'] ?? '');
        $hist .= '<tr><td class="ps-3 text-nowrap">' . rivetRmmUiTime($h['at']) . '</td><td>' . rivetRmmUiPill($k[0], $k[1]) . '</td><td class="rmm-wrap">' . rmmH($h['name']) . '</td><td class="ifm-mono">' . $ver . '</td></tr>';
    }
    $histBody = $hist === '' ? '<div class="p-3 text-muted small">No change recorded' . ($sw['q'] !== '' ? ' for "' . rmmH($sw['q']) . '"' : '') . '. The first list a device sends is a baseline and is not logged as installs.</div>'
        : '<div class="table-responsive"><table class="table table-hover table-sm mb-0"><caption class="visually-hidden">Software changes, newest first</caption>' . rivetRmmUiThead(['When', 'Change', 'Software', 'Version']) . '<tbody>' . $hist . '</tbody></table></div>';

    return $sum . $form . rivetRmmUiCard('Installed software', 'cube', $cur . $pager, '', '', true, 'rmm-sw-current')
        . rivetRmmUiCard('Changes', 'history', $histBody, '', '<span class="small text-muted">latest ' . RIVET_RMM_UI_SOFTWARE_HISTORY . '</span>', true, 'rmm-sw-history');
}

// ------------------------------------------------------------------ jobs

function rivetRmmUiJobLabel(string $type): string
{
    return ['powershell' => 'PowerShell script', 'reboot' => 'Reboot', 'collect' => 'Collect inventory'][$type] ?? $type;
}

/** @param array<int,string> $userNames */
function rivetRmmUiJobs(array $vm, array $userNames): string
{
    $perm = $vm['perm'];
    $states = ['succeeded' => ['ok', 'Succeeded'], 'failed' => ['crit', 'Failed'], 'timed_out' => ['warn', 'Timed out'], 'cancelled' => ['off', 'Cancelled'], 'expired' => ['off', 'Expired'],
        'running' => ['info', 'In progress'], 'queued' => ['info', 'Queued'], 'refused' => ['crit', 'Refused']];
    $rows = '';
    foreach ($vm['jobs'] as $j) {
        $s = $states[$j['state']] ?? ['off', ucfirst((string) $j['state'])];
        $took = $j['started_at'] && $j['finished_at'] ? rivetRmmUiDuration(max(0, strtotime($j['finished_at']) - strtotime($j['started_at']))) : '';
        $by = $j['created_by'] > 0 ? ($userNames[$j['created_by']] ?? 'user #' . $j['created_by']) : 'system';
        $done = in_array($j['state'], ['succeeded', 'failed', 'timed_out'], true);
        $acts = '';
        if ($perm['run_saved'] && $done) {
            $acts .= '<button type="button" class="btn btn-xs btn-info rmm-output-btn" data-job="' . rmmH($j['job_id']) . '" aria-expanded="false" aria-controls="rmm-out-' . rmmH($j['job_id']) . '">View output</button> ';
        }
        if ($perm['run_saved'] && $j['state'] === 'queued') {
            $acts .= '<button type="button" class="btn btn-xs btn-outline-secondary rmm-cancel-btn" data-job="' . rmmH($j['job_id']) . '">Cancel</button>';
        }
        $rows .= '<tr><td class="ps-3">' . rmmH(rivetRmmUiJobLabel((string) $j['type'])) . ($j['destructive'] ? ' ' . rivetRmmUiPill('warn', 'Destructive') : '')
            . '<div class="ifm-mono text-muted small">' . rmmH(substr((string) $j['job_id'], 0, 8)) . '</div></td>'
            . '<td>' . rivetRmmUiPill($s[0], $s[1]) . ($j['state'] === 'queued' ? '<div class="small text-muted">waiting for the device</div>' : '') . ($j['reason'] ? '<div class="small text-muted">' . rmmH(rivetRmmExecReasonLabel((string) $j['reason'])) . '</div>' : '') . rivetRmmExecJobContext($j) . '</td>'
            . '<td class="text-nowrap">' . rivetRmmUiTime($j['started_at'] ?: $j['created_at']) . '</td><td>' . rmmH($took) . '</td><td>' . rmmH($by) . '</td>'
            . '<td>' . ($j['exit_code'] === null ? '<span class="text-muted">none</span>' : (int) $j['exit_code']) . '</td><td class="text-end pe-2 text-nowrap">' . $acts . '</td></tr>';
        if ($perm['run_saved'] && $done) {
            $rows .= '<tr id="rmm-out-' . rmmH($j['job_id']) . '" hidden><td colspan="7" class="ps-3"><div class="small text-muted rmm-out-meta"></div><pre class="rmm-pre mb-1" tabindex="0" aria-label="Job output"></pre>'
                . '<button type="button" class="btn btn-xs btn-outline-secondary rmm-copy-btn">Copy</button></td></tr>';
        }
    }
    if ($vm['jobs'] === []) {
        $table = '<div class="p-3 text-muted small">No jobs yet.</div>';
    } else {
        $table = '<div class="table-responsive"><table class="table table-hover table-sm mb-0">' . rivetRmmUiThead(['Job', 'State', 'Started', 'Took', 'By', 'Exit', '']) . '<tbody>' . $rows . '</tbody></table></div>';
    }
    $note = $perm['run_saved'] ? 'Last 15 jobs. Output has secrets redacted and is size-capped.' : 'Last 15 jobs. Job output is visible to roles that may run jobs.';
    $head = '<span class="small text-muted">' . rmmH($note) . '</span>';

    return rivetRmmExecDeviceBanner((int) ($vm['device_id'] ?? 0)) . rivetRmmUiCard('Jobs and scripts', 'tasks', $table, '', $head, true, 'rmm-jobs-card');
}

/**
 * The "What to run" choices of the Run script dialog for this device and viewer, in display order: value => label. Empty when nothing can be run from here. Library first, then
 * the legacy saved scripts, scripts synced from a vendor RMM, and free-form text (PowerShell on Windows, shell on Linux) where Core supports it for the viewer.
 *
 * @param array<string,mixed> $vm rivetRmmUiPanel()
 * @return array<string,string>
 */
function rivetRmmUiRunOptions(array $vm): array
{
    $perm = $vm['perm'];
    $run = $vm['run'] ?? ['library' => null, 'free_form' => null, 'synced' => null];
    $o = [];
    if (($run['library']['count'] ?? 0) > 0) {
        $o['library'] = 'Script library (' . (int) $run['library']['count'] . ')';
    }
    if ($perm['run_saved'] && $vm['platform'] === 'windows' && $vm['saved_scripts'] !== []) {
        $o['saved'] = 'A saved script';
    }
    if (!empty($run['synced']['items'])) {
        $o['synced'] = 'Synced from ' . $run['synced']['provider'] . ' (' . count($run['synced']['items']) . ')';
    }
    if (!empty($run['free_form'])) {
        $o[$run['free_form']] = $run['free_form'] === 'shell' ? 'Shell (type or paste)' : 'PowerShell (type or paste)';
    }

    return $o;
}

// ------------------------------------------------------------------ dialogs (in-page; no window.confirm)

function rivetRmmUiDialogs(array $vm, string $csrf = ''): string
{
    $perm = $vm['perm'];
    $o = '';
    // Reboot
    $o .= '<div class="modal fade" id="rmmRebootModal" tabindex="-1" aria-labelledby="rmmRebootTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">'
        . '<div class="modal-header"><h5 class="modal-title" id="rmmRebootTitle"><i class="fas fa-power-off me-2" aria-hidden="true"></i>Reboot ' . rmmH($vm['hostname']) . '</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>'
        . '<div class="modal-body"><p>The device restarts the next time it picks the job up' . ($vm['offline'] ? ' (it is offline now, so this waits until it returns, until the job expires)' : '') . '. Anyone signed in loses unsaved work. The job is sent at most once.</p>'
        . '<div class="form-check"><input class="form-check-input" type="checkbox" id="rmm-reboot-confirm"><label class="form-check-label" for="rmm-reboot-confirm">I confirm this device may restart.</label></div></div>'
        . '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-warning" id="rmm-reboot-go" disabled>Reboot device</button></div></div></div></div>';
    // Run script (RivetMSP 26.10.22): one dialog, one "What to run" list. The sources are the Core script library (Windows and Linux), the legacy saved scripts, scripts synced
    // from a vendor RMM and free-form text (PowerShell on Windows, shell on Linux, only where Core supports it for the viewer). The library has its own form: it posts to the same
    // handler as the library card of the Jobs tab. Everything here is cosmetic gating; Core and the handlers decide again.
    $opts = rivetRmmUiRunOptions($vm);
    if ($opts !== [] || ($vm['run']['library'] ?? null) !== null) {
        $run = $vm['run'];
        $lib = $run['library'];
        $platformWord = ['windows' => 'Windows', 'linux' => 'Linux'][$vm['platform']] ?? 'this kind of';
        $select = '';
        foreach ($opts as $value => $label) {
            $select .= '<option value="' . rmmH($value) . '">' . rmmH($label) . '</option>';
        }
        $saved = '';
        foreach ($vm['saved_scripts'] as $s) {
            $saved .= '<option value="' . (int) $s['id'] . '">' . rmmH($s['name']) . '</option>';
        }
        $synced = '';
        foreach ((array) ($run['synced']['items'] ?? []) as $s) {
            $synced .= '<option value="' . (int) $s['id'] . '">' . rmmH(($s['category'] !== '' ? '[' . $s['category'] . '] ' : '') . $s['name']) . '</option>';
        }
        $textType = (string) $run['free_form'];
        $textLabel = $textType === 'shell' ? 'Shell commands' : 'PowerShell';
        $noLib = $lib !== null && $lib['count'] === 0 && $opts !== [];
        $csrf = $csrf !== '' ? $csrf : (string) ($_SESSION['csrf_token'] ?? '');
        $o .= '<div class="modal fade" id="rmmRunModal" tabindex="-1" aria-labelledby="rmmRunTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">'
            . '<div class="modal-header"><h5 class="modal-title" id="rmmRunTitle"><i class="fas fa-play me-2" aria-hidden="true"></i>Run a script on ' . rmmH($vm['hostname']) . '</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>'
            . ($opts === [] ? '' : '<div class="modal-body pb-0"><div class="row g-2"><div class="col-md-8"><label class="form-label" for="rmm-run-type"' . (count($opts) === 1 ? ' id="rmm-run-type-label"' : '') . '>What to run</label>'
                . (count($opts) === 1
                    // one choice is shown as text, not as a one-option dropdown (the hidden field carries it for the page script)
                    ? '<div class="form-control-plaintext fw-semibold" id="rmm-run-type-text" aria-labelledby="rmm-run-type-label">' . rmmH((string) reset($opts)) . '</div><input type="hidden" id="rmm-run-type" value="' . rmmH((string) key($opts)) . '">'
                    : '<select class="form-select" id="rmm-run-type" aria-controls="' . (($lib['count'] ?? 0) > 0 ? 'rmm-lib-form ' : '') . 'rmm-run-form">' . $select . '</select>')
                . ($noLib ? '<div class="form-text">The script library has no script for ' . rmmH($platformWord) . ' devices yet. ' . (!empty($perm['admin']) ? '<a href="/agent/rmm_starter_pack.php">Open the Starter pack</a>' : '<a href="/agent/rmm_scripts.php?tab=library">Open Scripts</a>') . '</div>' : '')
                . '</div></div></div>')
            . rivetRmmScrDialogPane($vm, $csrf, $opts === [])
            . ($opts === [] ? '' : '<form id="rmm-run-form" data-run-pane="other" data-text-type="' . rmmH($textType !== '' ? $textType : 'powershell') . '" data-synced-link="' . (int) ($run['synced']['link_id'] ?? 0) . '">'
            . '<div class="modal-body"><div class="row g-2">'
            . '<div class="col-md-6 d-none" id="rmm-run-ctx-wrap">' . rivetRmmExecContextField('rmm-run', rivetRmmExecOfferedHere((int) $vm['device_id']), 'system', '', 'execution_context', 'Run as', 'col-12') . '</div>'
            . '<div class="col-md-6 d-none" id="rmm-run-timeout-wrap"><label class="form-label" for="rmm-run-timeout">Timeout, seconds</label><input class="form-control" type="number" min="5" max="3600" value="300" id="rmm-run-timeout" name="timeout_s"></div>'
            . '<div class="col-12" id="rmm-run-saved-wrap"><label class="form-label" for="rmm-run-saved">Saved script</label><select class="form-select" id="rmm-run-saved" name="script_id">' . $saved . '</select></div>'
            . '<div class="col-12 d-none" id="rmm-run-synced-wrap"><label class="form-label" for="rmm-run-synced">Script synced from ' . rmmH((string) ($run['synced']['provider'] ?? '')) . '</label><select class="form-select" id="rmm-run-synced" name="synced_script_id">' . $synced . '</select>'
            . '<div class="form-text">It runs through ' . rmmH((string) ($run['synced']['provider'] ?? 'the RMM')) . ', not through the RivetCore agent, and its result is on the script run page.</div></div>'
            . '<div class="col-12 d-none" id="rmm-run-text-wrap"><label class="form-label" for="rmm-run-text">' . rmmH($textLabel) . '</label><textarea class="form-control font-monospace" rows="6" id="rmm-run-text" name="script" maxlength="100000"></textarea></div>'
            . '<div class="col-12" id="rmm-run-destructive-wrap"><div class="form-check"><input class="form-check-input" type="checkbox" id="rmm-run-destructive"><label class="form-check-label" for="rmm-run-destructive">This script changes or removes things (destructive)</label></div></div>'
            . '<div class="col-12 d-none" id="rmm-run-confirm-wrap"><div class="form-check"><input class="form-check-input" type="checkbox" id="rmm-run-confirm"><label class="form-check-label" for="rmm-run-confirm">I confirm it may run now' . ($vm['platform'] === 'windows' ? ' as SYSTEM' : ' as root') . '.</label></div></div></div></div>'
            . '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="rmm-run-go">Queue job</button></div></form>')
            . ($opts === [] ? '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>' : '')
            . '</div></div></div>';
    }

    return $o;
}

// ------------------------------------------------------------------ panel wrapper

/**
 * The tab card: Overview, Inventory, Jobs. The strip is rendered separately above the page's two columns.
 *
 * @param array<int,string> $userNames
 */
function rivetRmmUiTabs(array $vm, string $performanceHtml, string $performanceNote, array $userNames, string $csrf, string $csp = ''): string
{
    $tab = static fn (string $id, string $icon, string $label, bool $active): string => '<li class="nav-item" role="presentation"><button type="button" class="nav-link small' . ($active ? ' active' : '')
        . '" id="rmm-tab-' . $id . '" data-bs-toggle="tab" data-bs-target="#rmm-pane-' . $id . '" role="tab" aria-controls="rmm-pane-' . $id . '" aria-selected="' . ($active ? 'true' : 'false')
        . '"><i class="fas fa-' . $icon . ' me-1" aria-hidden="true"></i>' . $label . '</button></li>';

    // RMM Phase 2 and 3 tabs. Each hook returns '' when its sub-switch is off or the viewer may see nothing, and then neither the tab nor the pane is drawn.
    $mysqli = $GLOBALS['mysqli'] ?? null;
    $polHtml = $scrHtml = $alrHtml = '';
    if ($mysqli instanceof \mysqli) {
        $polHtml = function_exists('rivetRmmPolPanelSection') && ($vm['features']['policies'] || $vm['features']['scripts']) ? rivetRmmPolPanelSection($vm, $mysqli, $csrf) : '';
        $scrHtml = function_exists('rivetRmmScrDeviceSection') && $vm['features']['scripts'] ? rivetRmmScrDeviceSection($vm, $mysqli, $csrf) : '';
        $alrHtml = function_exists('rivetRmmAlrPanelSection') && $vm['features']['alerting'] ? rivetRmmAlrPanelSection($vm, $mysqli, $csrf) : '';
    }
    // RMM Phase 6 and 8 (RivetCore 1.0.0-rc.11): the Remote tab (services, processes, files, Mesh; includes/rmm_rem_ui.php) and the Logs tab (includes/rmm_log_ui.php). Each function
    // checks the module, its own sub-switch and the viewer's ability itself and returns '' when there is nothing to show, and then neither the tab nor the pane is drawn.
    $remHtml = $logHtml = $patHtml = $swdHtml = $chgHtml = $secHtml = '';
    if ($mysqli instanceof \mysqli) {
        $remHtml = function_exists('rivetRmmRemPanelSection') ? rivetRmmRemPanelSection($vm, $mysqli, $csrf) : '';
        $logHtml = function_exists('rivetRmmLogPanelSection') ? rivetRmmLogPanelSection($vm, $mysqli, $csrf) : '';
        // RMM Phase 4 (RivetCore 1.0.0-rc.20): the Patches tab (includes/rmm_patch_ui.php); '' while the `patching` switch is off or the viewer lacks rmm.patch.view
        $patHtml = function_exists('rivetRmmPatchPanelSection') ? rivetRmmPatchPanelSection($vm, $mysqli, $csrf) : '';
        // RMM Phase 5 (RivetCore 1.0.0-rc.21): the Deployment tab (includes/rmm_software_ui.php); '' while the `software_deploy` switch is off or the viewer lacks rmm.software.view
        $swdHtml = function_exists('rivetRmmSoftwarePanelSection') ? rivetRmmSoftwarePanelSection($vm, $mysqli, $csrf) : '';
        // RMM change monitoring (RivetCore 1.0.0-rc.22, 26.10.38): the read-only Changes tab (includes/rmm_change_ui.php); '' while the `change_monitor` switch is off or the viewer lacks rmm.change.view
        $chgHtml = function_exists('rivetRmmChangePanelSection') ? rivetRmmChangePanelSection($vm, $mysqli, $csrf) : '';
        // Security module (RivetCore rc.86): the read-only Security tab (includes/rmm_security_ui.php); '' while `security_config` is off or the viewer may not see the computer
        $secHtml = function_exists('rivetRmmSecurityPanelSection') ? rivetRmmSecurityPanelSection($vm, $mysqli, $csrf) : '';
    }

    return '<div class="card card-dark mb-3" id="rmm-panel" data-device-id="' . (int) $vm['device_id'] . '" data-csrf="' . rmmH($csrf) . '" data-post-url="/agent/post/rmm_agent.php" data-output-url="/agent/rmm_job_output.php" '
        . 'data-platform="' . rmmH($vm['platform']) . '" data-offline="' . ($vm['offline'] ? '1' : '0') . '">'
        . '<div class="card-header p-0 border-bottom-0"><ul class="nav nav-tabs px-3 pt-2 rmm-tabbar" role="tablist" aria-label="RMM device sections">'
        . $tab('overview', 'tachometer-alt', 'Overview', true) . $tab('inventory', 'microchip', 'Inventory', false) . ($vm['software'] !== null ? $tab('software', 'cube', 'Software', false) : '') . $tab('jobs', 'tasks', 'Jobs', false)
        . ($polHtml !== '' ? $tab('policy', 'sliders-h', 'Policy and fields', false) : '') . ($alrHtml !== '' ? $tab('alerting', 'bell', 'Alerting', false) : '') . ($remHtml !== '' ? $tab('remote', 'terminal', 'Remote', false) : '') . ($logHtml !== '' ? $tab('logs', 'scroll', 'Logs', false) : '') . ($patHtml !== '' ? $tab('patches', 'shield-alt', 'Patches', false) : '') . ($swdHtml !== '' ? $tab('deploy', 'boxes', 'Deployment', false) : '') . ($chgHtml !== '' ? $tab('changes', 'history', 'Changes', false) : '') . ($secHtml !== '' ? $tab('security', 'user-shield', 'Security', false) : '') . '</ul></div>'
        . '<div class="px-3 pt-3"><div id="rmm-msg" class="alert d-none mb-0" role="status" aria-live="polite"></div></div>'
        . '<div class="tab-content"><div class="tab-pane active p-3" id="rmm-pane-overview" role="tabpanel" aria-labelledby="rmm-tab-overview" tabindex="0">' . rivetRmmUiOverview($vm, $performanceHtml, $performanceNote) . '</div>'
        . '<div class="tab-pane p-3" id="rmm-pane-inventory" role="tabpanel" aria-labelledby="rmm-tab-inventory" tabindex="0">' . rivetRmmUiInventory($vm) . '</div>'
        . ($vm['software'] !== null ? '<div class="tab-pane p-3" id="rmm-pane-software" role="tabpanel" aria-labelledby="rmm-tab-software" tabindex="0">' . rivetRmmUiSoftware($vm) . '</div>' : '')
        . '<div class="tab-pane p-3" id="rmm-pane-jobs" role="tabpanel" aria-labelledby="rmm-tab-jobs" tabindex="0">' . $scrHtml . rivetRmmUiJobs($vm, $userNames) . '</div>'
        . ($polHtml !== '' ? '<div class="tab-pane p-3" id="rmm-pane-policy" role="tabpanel" aria-labelledby="rmm-tab-policy" tabindex="0">' . $polHtml . '</div>' : '')
        . ($alrHtml !== '' ? '<div class="tab-pane p-3" id="rmm-pane-alerting" role="tabpanel" aria-labelledby="rmm-tab-alerting" tabindex="0">' . $alrHtml . '</div>' : '')
        . ($remHtml !== '' ? '<div class="tab-pane p-3" id="rmm-pane-remote" role="tabpanel" aria-labelledby="rmm-tab-remote" tabindex="0">' . $remHtml . '</div>' : '')
        . ($logHtml !== '' ? '<div class="tab-pane p-3" id="rmm-pane-logs" role="tabpanel" aria-labelledby="rmm-tab-logs" tabindex="0">' . $logHtml . '</div>' : '')
        . ($patHtml !== '' ? '<div class="tab-pane p-3" id="rmm-pane-patches" role="tabpanel" aria-labelledby="rmm-tab-patches" tabindex="0">' . $patHtml . '</div>' : '')
        . ($swdHtml !== '' ? '<div class="tab-pane p-3" id="rmm-pane-deploy" role="tabpanel" aria-labelledby="rmm-tab-deploy" tabindex="0">' . $swdHtml . '</div>' : '')
        . ($chgHtml !== '' ? '<div class="tab-pane p-3" id="rmm-pane-changes" role="tabpanel" aria-labelledby="rmm-tab-changes" tabindex="0">' . $chgHtml . '</div>' : '')
        . ($secHtml !== '' ? '<div class="tab-pane p-3" id="rmm-pane-security" role="tabpanel" aria-labelledby="rmm-tab-security" tabindex="0">' . $secHtml . '</div>' : '') . '</div></div>'
        . rivetRmmUiDialogs($vm, $csrf)
        . ($polHtml . $scrHtml . $alrHtml . $patHtml . $swdHtml !== '' ? rivetRmmAutoConfirmModal() . rivetRmmAutoScriptsOn() : '');
}

/** @return array<int,string> user_id => name for the job rows (one query, none when there are no jobs). */
function rivetRmmUiJobUserNames(\mysqli $mysqli, array $vm): array
{
    $ids = [];
    foreach ($vm['jobs'] as $j) {
        if ((int) $j['created_by'] > 0) {
            $ids[(int) $j['created_by']] = true;
        }
    }
    if ($ids === []) {
        return [];
    }
    $out = [];
    $r = mysqli_query($mysqli, 'SELECT user_id, user_name FROM users WHERE user_id IN (' . implode(',', array_keys($ids)) . ')');
    while ($r && ($row = mysqli_fetch_assoc($r))) {
        $out[(int) $row['user_id']] = (string) $row['user_name'];
    }

    return $out;
}

// ------------------------------------------------------------------ fleet page renderers

function rivetRmmUiDonut(array $parts): string
{
    $tot = 0;
    foreach ($parts as $p) {
        $tot += $p['n'];
    }
    $r = 46;
    $c = 2 * M_PI * $r;
    $off = 0.0;
    $aria = 'Fleet status: ' . implode(', ', array_map(static fn ($p) => $p['n'] . ' ' . $p['l'], $parts));
    $o = '<svg width="140" height="140" viewBox="0 0 140 140" role="img" aria-label="' . rmmH($aria) . '" class="rmm-gauge"><circle cx="70" cy="70" r="' . $r . '" fill="none" stroke="var(--if-border-strong)" stroke-width="18"/>';
    foreach ($parts as $p) {
        if ($p['n'] <= 0 || $tot <= 0) {
            continue;
        }
        $len = $p['n'] / $tot * $c;
        $o .= sprintf('<circle cx="70" cy="70" r="%d" fill="none" stroke="%s" stroke-width="18" stroke-dasharray="%.2f %.2f" stroke-dashoffset="%.2f" transform="rotate(-90 70 70)"/>', $r, $p['col'], max(0, $len - 2), $c - max(0, $len - 2), -$off);
        $off += $len;
    }

    return $o . '<text x="70" y="70" text-anchor="middle" style="font-size:26px;font-weight:600;fill:var(--if-ink)">' . $tot . '</text><text x="70" y="88" text-anchor="middle" style="font-size:12px;fill:var(--if-muted)">devices</text></svg>';
}

function rivetRmmUiInfoBox(string $cls, string $icon, string $label, $num, string $sub = '', string $href = ''): string
{
    $inner = '<div class="info-box bg-' . rmmH($cls) . ' mb-0"><span class="info-box-icon"><i class="fas fa-' . rmmH($icon) . '" aria-hidden="true"></i></span><div class="info-box-content"><span class="info-box-text">' . rmmH($label)
        . '</span><span class="info-box-number">' . rmmH($num) . '</span>' . ($sub !== '' ? '<span class="info-box-text rmm-ib-sub">' . rmmH($sub) . '</span>' : '') . '</div></div>';

    return '<div class="col-6 col-md-4 col-xl-2 mb-2">' . ($href !== '' ? '<a class="text-decoration-none" href="' . rmmH($href) . '">' . $inner . '</a>' : $inner) . '</div>';
}

function rivetRmmUiStatusPill(string $state): string
{
    return ['online' => rivetRmmUiPill('ok', 'Online'), 'offline' => rivetRmmUiPill('crit', 'Offline'), 'stale' => rivetRmmUiPill('off', 'Stale'), 'never' => rivetRmmUiPill('off', 'Never seen')][$state] ?? rivetRmmUiPill('off', ucfirst($state));
}

/** A device name that links to its asset page when it has one. */
function rivetRmmUiDeviceLink(array $d): string
{
    $name = $d['asset_name'] ?? null;
    $label = rmmH($d['hostname'] !== '' ? $d['hostname'] : ($name ?? 'device'));
    $aid = (int) ($d['asset_id'] ?? 0);

    return $aid > 0 ? '<a class="fw-bold" href="/agent/asset_details.php?asset_id=' . $aid . '">' . $label . '</a>' : '<span class="fw-bold">' . $label . '</span>';
}

/** @param array<string,mixed>|null $installer the "Add device" view-model (rivetRmmUiInstaller()), null when the user may not add devices */
function rivetRmmUiFleetPage(array $f, string $csrf, ?array $installer = null, ?array $entry = null): string
{
    $c = $f['counts'];
    $names = $f['client_names'];
    $cn = static fn (int $id): string => $id > 0 ? ($names[$id] ?? 'client #' . $id) : 'unassigned';
    $now = $f['now'];

    $kpi = '<div class="rmm-fleet-kpis">' . rmmxKpiGrid([
        ['icon' => 'fa-circle', 'label' => 'Online', 'value' => $c['online'], 'sub' => 'of ' . $c['total'] . ' managed', 'tone' => 'ok', 'href' => '/agent/rmm_fleet.php?status=online'],
        ['icon' => 'fa-times-circle', 'label' => 'Offline', 'value' => $c['offline'], 'sub' => 'quiet up to 7 days', 'tone' => 'danger', 'href' => '/agent/rmm_fleet.php?status=offline'],
        ['icon' => 'fa-moon', 'label' => 'Stale', 'value' => $c['stale'], 'sub' => 'quiet over 7 days', 'tone' => 'neutral', 'href' => '/agent/rmm_fleet.php?status=stale'],
        ['icon' => 'fa-hourglass-half', 'label' => 'Never seen', 'value' => $c['never'], 'sub' => 'no check-in yet', 'tone' => 'info', 'href' => '/agent/rmm_fleet.php?status=never'],
        ['icon' => 'fa-user-clock', 'label' => 'Need approval', 'value' => $c['pending_approval'], 'sub' => 'waiting for a decision', 'tone' => $c['pending_approval'] > 0 ? 'warn' : 'neutral', 'href' => '/agent/rmm_fleet.php?status=pending_approval'],
        ['icon' => 'fa-bell', 'label' => 'Open alerts', 'value' => $f['open_alerts'], 'sub' => 'agent alerts', 'tone' => $f['open_alerts'] > 0 ? 'danger' : 'neutral', 'href' => '/agent/rmm_alerts.php?status=new'],
    ]) . '</div>';

    $legend = static fn (string $col, string $l, int $n): string => '<li class="d-flex align-items-center gap-2"><span class="ifm-legend-swatch" style="background:' . $col . '"></span>' . rmmH($l) . ' <b class="ms-auto">' . $n . '</b></li>';
    $donut = rivetRmmUiDonut([['n' => $c['online'], 'l' => 'online', 'col' => 'var(--tblr-success)'], ['n' => $c['offline'], 'l' => 'offline', 'col' => 'var(--tblr-danger)'],
        ['n' => $c['stale'], 'l' => 'stale', 'col' => 'var(--if-muted)'], ['n' => $c['never'], 'l' => 'never seen', 'col' => 'var(--tblr-blue)']]);
    $health = '<div class="card-body d-flex align-items-center flex-wrap gap-4 justify-content-center">' . $donut . '<ul class="list-unstyled mb-0 rmm-legend">'
        . $legend('var(--tblr-success)', 'Online', $c['online']) . $legend('var(--tblr-danger)', 'Offline', $c['offline']) . $legend('var(--if-muted)', 'Stale (quiet 7+ days)', $c['stale'])
        . $legend('var(--tblr-blue)', 'Never checked in', $c['never']) . '</ul></div>';
    $healthCard = '<section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-orange)"><div class="card-header py-2"><h6 class="mb-0"><i class="fas fa-heartbeat me-2 text-warning" aria-hidden="true"></i>Fleet health</h6></div>' . $health . '</section>';

    // Agent versions and rings
    $ringRows = '';
    foreach ($f['rings'] as $ring => $n) {
        $ringRows .= '<li class="d-flex align-items-center gap-2"><span class="text-capitalize">' . rmmH($ring) . ' ring</span><b class="ms-auto">' . (int) $n . '</b></li>';
    }
    $verRows = '';
    foreach (array_slice($f['versions'], 0, 8, true) as $v => $n) {
        $verRows .= '<li class="d-flex align-items-center gap-2"><span class="ifm-mono">' . rmmH($v) . '</span><b class="ms-auto">' . (int) $n . '</b></li>';
    }
    $cur = array_filter($f['current_versions']);
    $outRows = '';
    foreach ($f['outdated'] as $d) {
        $outRows .= '<li class="list-group-item d-flex align-items-center gap-2"><div class="me-auto min-w-0">' . rivetRmmUiDeviceLink($d) . '<div class="text-muted small">' . rmmH($cn((int) $d['client_id'])) . '</div></div>'
            . '<span class="ifm-mono small">' . rmmH($d['agent_version']) . '</span><i class="fas fa-arrow-right text-muted" aria-label="should be"></i><span class="ifm-mono small">' . rmmH($d['target_version']) . '</span></li>';
    }
    $versionsBody = '<div class="card-body pb-2"><div class="row"><div class="col-6"><div class="ifm-toolbar-label mb-1">Rings</div><ul class="list-unstyled small mb-0 rmm-kv-list">' . ($ringRows ?: '<li class="text-muted">none</li>') . '</ul></div>'
        . '<div class="col-6"><div class="ifm-toolbar-label mb-1">Versions</div><ul class="list-unstyled small mb-0 rmm-kv-list">' . ($verRows ?: '<li class="text-muted">none</li>') . '</ul></div></div>'
        . '<p class="small text-muted mt-2 mb-0">' . ($cur ? 'Current hosted version: ' . rmmH(implode(' / ', $cur)) . '.' : 'No agent binary is hosted yet, so nothing counts as outdated.')
        . ($f['scan_partial'] ? ' Counts cover the first ' . (int) $f['scanned'] . ' devices.' : '') . '</p></div>'
        . '<ul class="list-group list-group-flush">' . ($outRows ?: '<li class="list-group-item text-muted small"><i class="fas fa-check-circle text-success me-1" aria-hidden="true"></i>No outdated agents.</li>') . '</ul>';
    $versionsCard = '<section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-azure)"><div class="card-header py-2 d-flex align-items-center" style="gap:4px"><h6 class="mb-0 me-auto"><i class="fas fa-code-branch me-2 text-info" aria-hidden="true"></i>Agent versions and rings</h6>'
        . ($f['outdated_total'] > 0 ? rivetRmmUiPill('warn', $f['outdated_total'] . ' outdated') : rivetRmmUiPill('ok', 'Up to date')) . '</div>' . $versionsBody . '</section>';

    // Offline and stale
    $li = static function (array $d, string $right) use ($cn): string {
        return '<li class="list-group-item d-flex align-items-center gap-2"><div class="me-auto min-w-0">' . rivetRmmUiDeviceLink($d) . '<div class="text-muted small">' . rmmH($cn((int) $d['client_id'])) . '</div></div>' . $right . '</li>';
    };
    $offRows = '';
    foreach (array_merge($f['offline'], $f['stale']) as $d) {
        $offRows .= $li($d, rivetRmmUiStatusPill($d['status']) . '<span class="text-muted small text-nowrap">' . rivetRmmUiTime($d['last_checkin_at'], $now) . '</span>');
    }
    $offCard = '<section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-danger)"><div class="card-header py-2"><h6 class="mb-0"><i class="fas fa-times-circle me-2 text-danger" aria-hidden="true"></i>Offline and stale</h6></div><ul class="list-group list-group-flush">'
        . ($offRows ?: '<li class="list-group-item text-muted small"><i class="fas fa-check-circle text-success me-1" aria-hidden="true"></i>Every managed device has checked in recently.</li>') . '</ul></section>';

    // Needs approval
    $apRows = '';
    foreach ($f['approvals'] as $a) {
        $apRows .= '<li class="list-group-item"><div class="d-flex align-items-center gap-2"><div class="me-auto min-w-0"><span class="fw-bold">' . rmmH($a['hostname']) . '</span><div class="text-muted small">' . rmmH($cn((int) $a['client_id']))
            . ' &middot; first seen ' . rivetRmmUiTime($a['first_seen_at'], $now) . '</div></div>' . rivetRmmUiPill('warn', 'Waiting') . '</div><div class="small mt-1">' . rmmH($a['match_reason_text']) . '</div></li>';
    }
    $apHead = $f['perm']['manage'] ? '<a class="small" href="/admin/settings_endpoint_agent.php#devices">Review in administration</a>' : '<span class="small text-muted">An administrator approves devices.</span>';
    $apCard = '<section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-warning)" id="rmm-approvals"><div class="card-header py-2 d-flex align-items-center" style="gap:4px"><h6 class="mb-0 me-auto"><i class="fas fa-user-clock me-2 text-warning" aria-hidden="true"></i>Devices needing approval</h6>'
        . $apHead . '</div><ul class="list-group list-group-flush">' . ($apRows ?: '<li class="list-group-item text-muted small"><i class="fas fa-check-circle text-success me-1" aria-hidden="true"></i>No device is waiting for approval.</li>') . '</ul></section>';

    // Recent job failures
    $fRows = '';
    foreach ($f['failures'] as $j) {
        $fRows .= '<li class="list-group-item d-flex align-items-center gap-2"><div class="me-auto min-w-0">'
            . ($j['asset_id'] ? '<a class="fw-bold" href="/agent/asset_details.php?asset_id=' . (int) $j['asset_id'] . '#rmm-jobs">' . rmmH($j['hostname']) . '</a>' : '<span class="fw-bold">' . rmmH($j['hostname']) . '</span>')
            . '<div class="text-muted small">' . rmmH(rivetRmmUiJobLabel($j['type'])) . ($j['exit_code'] !== null ? ' &middot; exit ' . (int) $j['exit_code'] : '') . ($j['reason'] ? ' &middot; ' . rmmH(rivetRmmExecReasonLabel((string) $j['reason'])) : '') . '</div></div>'
            . rivetRmmUiPill($j['state'] === 'timed_out' ? 'warn' : 'crit', $j['state'] === 'timed_out' ? 'Timed out' : ($j['state'] === 'refused' ? 'Refused' : 'Failed')) . '<span class="text-muted small text-nowrap">' . rivetRmmUiTime($j['at'], $now) . '</span></li>';
    }
    $fCard = '<section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-red)"><div class="card-header py-2"><h6 class="mb-0"><i class="fas fa-tasks me-2 text-danger" aria-hidden="true"></i>Recent job failures</h6></div><ul class="list-group list-group-flush">'
        . ($fRows ?: '<li class="list-group-item text-muted small"><i class="fas fa-check-circle text-success me-1" aria-hidden="true"></i>No failed jobs.</li>') . '</ul></section>';

    // Device table
    $rows = '';
    foreach ($f['list']['items'] as $d) {
        $chips = '';
        foreach (array_slice((array) ($d['tags'] ?? []), 0, 6) as $t) {
            $chips .= rivetRmmUiTagChip($t, false) . ' ';
        }
        $rows .= '<tr><td class="ps-3">' . rivetRmmUiStatusPill($d['status']) . ($d['link_state'] === 'pending_approval' ? ' ' . rivetRmmUiPill('warn', 'Approval') : '') . ($d['revoked'] ? ' ' . rivetRmmUiPill('crit', 'Revoked') : '') . rivetRmmUiClockBadge($d['clock'] ?? null) . '</td>'
            . '<td class="min-w-0">' . rivetRmmUiDeviceLink($d) . '<div class="text-muted small">' . rmmH($cn((int) $d['client_id'])) . ' &middot; ' . rmmH($d['os_version'] ?: 'OS not reported') . '</div>'
            . ($chips !== '' ? '<div class="mt-1 rmm-tags">' . $chips . (count((array) $d['tags']) > 6 ? '<span class="small text-muted">+' . (count((array) $d['tags']) - 6) . ' more</span>' : '') . '</div>' : '') . '</td>'
            . '<td class="ifm-mono">' . rmmH($d['agent_version'] ?: 'unknown') . '<div class="text-muted small">' . rmmH($d['ring']) . ' ring</div></td>'
            . '<td class="text-nowrap">' . rivetRmmUiTime($d['last_checkin_at'], $now) . '</td></tr>';
    }
    if ($f['list']['items'] === []) {
        $rows = '<tr><td colspan="4" class="p-3 text-muted">No device matches.</td></tr>';
    }
    $qs = static function (array $over) use ($f): string {
        $q = array_merge($f['filters'], $f['keep'] ?? [], ['page' => $f['page']], $over);
        $q = array_filter($q, static fn ($v) => $v !== '' && $v !== null && $v !== 1 && $v !== 0);

        return '/agent/rmm_fleet.php' . ($q ? '?' . http_build_query($q) : '');
    };
    $chip = static function (string $label, string $status) use ($f, $qs): string {
        $active = ($f['filters']['status'] ?? '') === $status;

        return '<a class="btn btn-sm ' . ($active ? 'btn-primary' : 'btn-outline-secondary') . '" href="' . rmmH($qs(['status' => $status, 'page' => 1])) . '"' . ($active ? ' aria-current="true"' : '') . '>' . rmmH($label) . '</a>';
    };
    $filter = '<form class="rmm-fleet-toolbar d-flex flex-wrap align-items-center gap-2 p-3 border-bottom" method="get" action="/agent/rmm_fleet.php" role="search" aria-label="Filter devices">'
        . '<label class="visually-hidden" for="rmm-f-q">Search by hostname or serial number</label><input class="form-control form-control-sm w-auto" id="rmm-f-q" name="q" type="search" maxlength="100" placeholder="Hostname or serial" value="' . rmmH($f['filters']['q'] ?? '') . '">'
        . '<label class="visually-hidden" for="rmm-f-status">Status</label><select class="form-select form-select-sm w-auto" id="rmm-f-status" name="status"><option value="">Any status</option>';
    foreach (['online' => 'Online', 'offline' => 'Offline', 'stale' => 'Stale', 'never' => 'Never seen', 'pending_approval' => 'Needs approval', 'linked' => 'Linked', 'rejected' => 'Rejected'] as $v => $l) {
        $filter .= '<option value="' . $v . '"' . (($f['filters']['status'] ?? '') === $v ? ' selected' : '') . '>' . $l . '</option>';
    }
    $filter .= '</select><label class="visually-hidden" for="rmm-f-ring">Ring</label><select class="form-select form-select-sm w-auto" id="rmm-f-ring" name="ring"><option value="">Any ring</option>';
    foreach (['stable', 'pilot'] as $v) {
        $filter .= '<option value="' . $v . '"' . (($f['filters']['ring'] ?? '') === $v ? ' selected' : '') . '>' . ucfirst($v) . '</option>';
    }
    $filter .= '</select>';
    if ($f['tag_list'] !== []) {
        $filter .= '<label class="visually-hidden" for="rmm-f-tag">Tag</label><select class="form-select form-select-sm w-auto" id="rmm-f-tag" name="tag"><option value="">Any tag</option>';
        foreach ($f['tag_list'] as $t) {
            $filter .= '<option value="' . rmmH($t['name']) . '"' . (($f['filters']['tag'] ?? '') === (string) $t['name'] ? ' selected' : '') . '>' . rmmH($t['name']) . ' (' . (int) ($t['device_count'] ?? 0) . ')</option>';
        }
        $filter .= '</select>';
    }
    if ($f['group_list'] !== []) {
        $filter .= '<label class="visually-hidden" for="rmm-f-group">Group</label><select class="form-select form-select-sm w-auto" id="rmm-f-group" name="group"><option value="">Any group</option>';
        foreach ($f['group_list'] as $g) {
            $filter .= '<option value="' . (int) $g['group_id'] . '"' . ((int) ($f['filters']['group'] ?? 0) === (int) $g['group_id'] ? ' selected' : '') . '>' . rmmH($g['name']) . '</option>';
        }
        $filter .= '</select>';
    }
    if ($f['inventory_on']) {
        $filter .= '<label class="visually-hidden" for="rmm-f-sw">Has software installed</label><input class="form-control form-control-sm w-auto" id="rmm-f-sw" name="software" type="search" maxlength="100" placeholder="Has software (name)" value="' . rmmH($f['filters']['software'] ?? '') . '">';
    }
    foreach ($f['keep'] ?? [] as $k => $v) {
        $filter .= '<input type="hidden" name="' . rmmH($k) . '" value="' . rmmH($v) . '">';
    }
    $filter .= '<button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-search me-1" aria-hidden="true"></i>Filter</button>'
        . ($f['filters'] ? '<a class="btn btn-sm btn-outline-secondary" href="/agent/rmm_fleet.php">Clear</a>' : '') . '</form>';
    $pager = '';
    if ($f['pages'] > 1) {
        $pager = '<nav class="d-flex align-items-center justify-content-between p-3 border-top" aria-label="Device pages"><span class="small text-muted">Page ' . (int) $f['page'] . ' of ' . (int) $f['pages'] . ', ' . (int) $f['list']['total'] . ' devices</span><div class="btn-group btn-group-sm">'
            . ($f['page'] > 1 ? '<a class="btn btn-outline-secondary" href="' . rmmH($qs(['page' => $f['page'] - 1])) . '" rel="prev">Previous</a>' : '<span class="btn btn-outline-secondary disabled" aria-disabled="true">Previous</span>')
            . ($f['page'] < $f['pages'] ? '<a class="btn btn-outline-secondary" href="' . rmmH($qs(['page' => $f['page'] + 1])) . '" rel="next">Next</a>' : '<span class="btn btn-outline-secondary disabled" aria-disabled="true">Next</span>') . '</div></nav>';
    } else {
        $pager = '<div class="p-3 border-top small text-muted">' . (int) $f['list']['total'] . ' device' . ($f['list']['total'] === 1 ? '' : 's') . '</div>';
    }
    $meshBulk = !empty($f['mesh_bulk']) ? rivetRmmUiMeshBulkCard($f['mesh_bulk'], $csrf) : '';
    $table = '<section class="card card-dark mb-3" id="rmm-devices"><div class="card-header py-2"><h6 class="mb-0"><i class="fas fa-desktop me-2" aria-hidden="true"></i>Devices</h6></div>' . $filter
        . '<div class="table-responsive"><table class="table table-hover table-sm mb-0"><caption class="visually-hidden">Agent devices</caption>' . rivetRmmUiThead(['Status', 'Device', 'Agent', 'Last check-in']) . '<tbody>' . $rows . '</tbody></table></div>' . $pager . '</section>';

    $capacity = $f['capacity'] !== null ? rivetRmmUiCapacity($f['capacity']) : '';
    $swCard = $f['outdated_sw'] !== null ? rivetRmmUiOutdatedSoftware($f['outdated_sw'], $cn, $f) : '';

    $isEmpty = $c['total'] === 0 && $f['filters'] === [];
    $btnSm = 'btn btn-outline-secondary btn-sm';
    $head = '<div class="d-flex align-items-center flex-wrap mb-3 rmm-page-head" style="gap:6px"><h4 class="mb-0 me-auto"><i class="fas fa-satellite me-2" aria-hidden="true"></i>Agent fleet</h4>'
        . ($entry !== null ? $entry['button'] : ($installer !== null ? '<a href="/agent/rmm_add_device.php" class="btn btn-primary btn-sm" data-rmm-build-installer><i class="fas fa-plus me-1" aria-hidden="true"></i>Add device</a>' : ''))
        . ($installer !== null ? rivetRmmUiInstallerButton($installer, 'Quick download', $btnSm, null, 'fa-download') : '')
        . '<a href="/agent/rmm_assets.php" class="' . $btnSm . '"><i class="fas fa-desktop me-1" aria-hidden="true"></i>All RMM assets</a>'
        . '<a href="/agent/rmm_alerts.php" class="' . $btnSm . '"><i class="fas fa-bell me-1" aria-hidden="true"></i>Alerts</a>'
        . ($f['perm']['admin'] ? '<a href="/admin/settings_endpoint_agent.php" class="' . $btnSm . '"><i class="fas fa-cog me-1" aria-hidden="true"></i>Administration</a>' : '') . '</div>'
        . ($entry !== null ? $entry['notice'] : '');
    // Capacity is an administrator's detail, so it sits closed at the bottom instead of pushing the device list off the screen.
    $capacityBox = $capacity !== '' ? '<details class="rmm-cap-details mb-3"><summary><i class="fas fa-chart-area me-2" aria-hidden="true"></i>Performance and capacity <span class="text-muted fw-normal ms-1">scale, queue workers and storage &middot; administrators only</span></summary><div class="pt-3">' . $capacity . '</div></details>' : '';
    $modal = $installer !== null ? rivetRmmUiInstallerModal($installer, $csrf) : '';
    if ($isEmpty) {
        // Nothing enrolled: one calm empty state with the one action, not a dashboard of zeros.
        return $head . '<section class="card card-dark mb-3 rmm-empty-compact"><div class="card-body">' . rivetRmmUiEmpty('fas fa-satellite-dish', 'No agent is enrolled yet',
            $installer !== null ? 'Use Add device to get an installer, then run it on a PC.' : ($f['perm']['admin'] ? 'Create an enrollment token under Administration, Endpoint agent, then install the agent on a device.' : 'An administrator creates an enrollment token for you.')) . '</div></section>'
            . $capacityBox . $modal;
    }

    return $head . $kpi . $table
        . '<div class="row"><div class="col-lg-7">' . $healthCard . '</div><div class="col-lg-5">' . $apCard . '</div></div>'
        . '<div class="row"><div class="col-lg-6">' . $offCard . '</div><div class="col-lg-6">' . $fCard . '</div></div>'
        . $versionsCard . $swCard . $meshBulk . $capacityBox . $modal;
}

/**
 * The fleet page's bulk MeshCentral install (RivetCore 1.0.0-rc.16): pick a client, tag, group or everything, count what it reaches, confirm, install. The first call has no
 * confirmation and Core answers with the device count (and the approval or size refusal when there is one); the second call, with the box ticked, queues the jobs and answers
 * the skip counts. Markup only; js/rmm_mesh_bulk.js posts to agent/post/rmm_mesh_bulk.php, which calls RemoteActions::installMeshAgentBulk() as the signed-in user.
 *
 * @param array{clients:list<array{id:int,name:string}>,tags:list<array{id:int,name:string,n:int}>,groups:list<array{id:int,name:string}>} $mb
 */
function rivetRmmUiMeshBulkCard(array $mb, string $csrf): string
{
    $GLOBALS['rmm_mesh_bulk_scripts'] = true;   // includes/footer.php links js/rmm_mesh_bulk.js only when this is set
    $sel = '<select class="form-select form-select-sm" id="rmm-mb-target" name="target"><option value="">Choose who gets it</option><option value="all:0">Every device I may manage</option>';
    if ($mb['clients'] !== []) {
        $sel .= '<optgroup label="A client">';
        foreach ($mb['clients'] as $c) {
            $sel .= '<option value="client:' . (int) $c['id'] . '">' . rmmH($c['name']) . '</option>';
        }
        $sel .= '</optgroup>';
    }
    if ($mb['tags'] !== []) {
        $sel .= '<optgroup label="A tag">';
        foreach ($mb['tags'] as $t) {
            $sel .= '<option value="tag:' . (int) $t['id'] . '">' . rmmH($t['name']) . ' (' . (int) $t['n'] . ')</option>';
        }
        $sel .= '</optgroup>';
    }
    if ($mb['groups'] !== []) {
        $sel .= '<optgroup label="A group">';
        foreach ($mb['groups'] as $g) {
            $sel .= '<option value="group:' . (int) $g['id'] . '">' . rmmH($g['name']) . '</option>';
        }
        $sel .= '</optgroup>';
    }
    $sel .= '</select>';

    return '<section class="card card-dark mb-3" id="rmm-mesh-bulk" data-post-url="/agent/post/rmm_mesh_bulk.php" data-csrf="' . rmmH($csrf) . '"><details><summary class="card-header py-2 rmm-mb-summary"><h6 class="mb-0 d-inline"><i class="fas fa-network-wired me-2" aria-hidden="true"></i>Install the MeshCentral agent on many devices</h6></summary>'
        . '<div class="card-body"><p class="small text-muted">Pushes the same install a stamped installer with <em>Also install the MeshCentral agent</em> does, as a signed job each agent runs, to every Windows or Linux device of the choice that you may manage. '
        . 'Devices that already report the agent, already have an install queued, or run an agent too old to take it are skipped and counted, so it is safe to repeat. MeshCentral address, device group and pin come from the saved settings. The RivetMSP agent itself is never touched.</p>'
        . '<form id="rmm-mb-form" class="row g-2 align-items-end" autocomplete="off"><div class="col-md-6"><label class="form-label small mb-1" for="rmm-mb-target">Install on</label>' . $sel . '</div>'
        . '<div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="rmm-mb-force" name="force" value="1"><label class="form-check-label small" for="rmm-mb-force">Run the installer again on devices that already report the agent</label></div></div>'
        . '<div class="col-12"><button type="submit" class="btn btn-sm btn-primary" id="rmm-mb-count"><i class="fas fa-calculator me-1" aria-hidden="true"></i>Count the devices</button></div>'
        . '<div class="col-12 d-none" id="rmm-mb-confirm-wrap"><div class="form-check"><input class="form-check-input" type="checkbox" id="rmm-mb-ok"><label class="form-check-label" for="rmm-mb-ok" id="rmm-mb-ok-label">I confirm.</label></div>'
        . '<button type="button" class="btn btn-sm btn-danger mt-2" id="rmm-mb-go" disabled><i class="fas fa-download me-1" aria-hidden="true"></i>Install MeshCentral agent</button></div></form>'
        . '<div id="rmm-mb-msg" class="small mt-2" role="status" aria-live="polite"></div></div></details></section>';
}

/**
 * The "Outdated software" card of the fleet page: devices running a version of a product older than the one asked for (RmmReadModel::outdatedSoftware()).
 * It asks nothing until a name and a version are given; the comparison is Core's forgiving version compare, not a package manager's.
 *
 * @param array<string,mixed> $o the view-model's outdated_sw
 * @param callable(int):string $cn client name by id
 * @param array<string,mixed> $f rivetRmmUiFleet()
 */
function rivetRmmUiOutdatedSoftware(array $o, callable $cn, array $f): string
{
    $form = '<form class="d-flex flex-wrap align-items-end gap-2" method="get" action="/agent/rmm_fleet.php#rmm-outdated-sw" aria-label="Find outdated software">';
    foreach ($f['filters'] as $k => $v) {
        $form .= '<input type="hidden" name="' . rmmH($k) . '" value="' . rmmH($v) . '">';
    }
    $form .= '<div><label class="form-label small mb-0" for="rmm-osw">Software name contains</label><input class="form-control form-control-sm" id="rmm-osw" name="osw" maxlength="100" required value="' . rmmH($o['name']) . '" placeholder="e.g. Chrome"></div>'
        . '<div><label class="form-label small mb-0" for="rmm-osv">Older than version</label><input class="form-control form-control-sm" id="rmm-osv" name="osv" maxlength="64" required value="' . rmmH($o['min_version']) . '" placeholder="e.g. 126.0"></div>'
        . '<button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-search me-1" aria-hidden="true"></i>Find devices</button>'
        . ($o['asked'] ? '<a class="btn btn-sm btn-outline-secondary" href="/agent/rmm_fleet.php' . ($f['filters'] ? '?' . rmmH(http_build_query($f['filters'])) : '') . '">Clear</a>' : '') . '</form>';
    $rows = '';
    foreach ($o['items'] as $r) {
        $rows .= '<tr><td class="ps-3">' . rivetRmmUiDeviceLink($r + ['asset_name' => null]) . '<div class="text-muted small">' . rmmH($cn((int) $r['client_id'])) . '</div></td><td class="rmm-wrap">' . rmmH($r['name'])
            . '</td><td class="ifm-mono">' . rmmH($r['version'] === '' ? 'unknown' : $r['version']) . '</td><td>' . rmmH($r['source']) . '</td></tr>';
    }
    if (!$o['asked']) {
        $body = '<div class="p-3 text-muted small">Enter a product name and the oldest version you accept. The devices below it are listed here.</div>';
    } elseif ($rows === '') {
        $body = '<div class="p-3 text-muted small"><i class="fas fa-check-circle text-success me-1" aria-hidden="true"></i>No device runs a version of "' . rmmH($o['name']) . '" older than ' . rmmH($o['min_version']) . '.</div>';
    } else {
        $body = '<div class="table-responsive"><table class="table table-hover table-sm mb-0"><caption class="visually-hidden">Devices with outdated software</caption>' . rivetRmmUiThead(['Device', 'Software', 'Version', 'Source']) . '<tbody>' . $rows . '</tbody></table></div>'
            . (count($o['items']) >= $o['limit'] ? '<div class="px-3 py-2 border-top small text-muted">Showing the first ' . (int) $o['limit'] . ' matches.</div>' : '');
    }
    $head = $o['asked'] ? ($o['items'] === [] ? rivetRmmUiPill('ok', 'None outdated') : rivetRmmUiPill('warn', count($o['items']) . ($o['items'] && count($o['items']) >= $o['limit'] ? '+' : '') . ' outdated')) : '';

    return '<section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-orange)" id="rmm-outdated-sw"><div class="card-header py-2 d-flex align-items-center flex-wrap" style="gap:4px"><h6 class="mb-0 me-auto">'
        . '<i class="fas fa-cube me-2 text-warning" aria-hidden="true"></i>Outdated software</h6>' . $head . '</div><div class="card-body border-bottom py-2">' . $form . '</div>' . $body . '</section>';
}

/**
 * The "Performance and capacity" (scale and capacity) panel of the Agent fleet page (administrators): RivetCore's CapacityReport::build() in plain words. Rendering only.
 * RivetCore 1.0.0-rc.11 adds the autoscaling hint, the read cache, herd control (warm start, per-client token buckets), the storage tiers and the external
 * store buffer; each block is skipped when its key is missing so an older report still renders. `limits` and `cache_shared` are added by rivetRmmUiFleet().
 *
 * @param array<string,mixed> $cap
 */
function rivetRmmUiCapacity(array $cap): string
{
    $d = $cap['devices'];
    $set = $cap['settings'];
    $shed = (int) $cap['shed']['level'];
    $max = (int) $set['max_devices'];
    $pct = $max > 0 ? min(100, round($d['active'] / $max * 100, 1)) : null;
    $tile = static fn (string $icon, string $tint, string $value, string $label, string $meta, string $extra = ''): string => '<div class="col-md-6 col-xl-4 mb-2">' . rivetRmmUiStatCard($icon, $tint, $value, $label, $meta, $extra) . '</div>';
    $q = $cap['queue'];
    $limits = (array) ($cap['limits'] ?? []);
    $tiles = $tile('laptop', 'primary', rmmH($d['active']) . ($max > 0 ? ' <span class="text-muted fs-5">of ' . $max . '</span>' : ''), 'Enrolled devices', '<span>' . ($pct === null ? 'no device limit set' : $pct . '% of the limit') . '</span>',
            $pct === null ? '' : '<div class="px-3 pb-1">' . rivetRmmUiBar((float) $pct, 'info', 5, 'Share of the device limit') . '</div>')
        . $tile('exchange-alt', 'info', rmmH($cap['checkins']['last_minute']), 'Check-ins, last minute', '<span>' . (int) $cap['checkins']['last_hour'] . ' in the last hour</span>')
        . $tile('inbox', 'slate', rmmH(ucfirst((string) $cap['ingest_mode'])), 'Ingest mode', '<span>oldest queued ' . (int) ($q['oldest_pending_age_s'] ?? 0) . ' s &middot; ' . (int) ($q['dead_letter'] ?? 0) . ' dead-lettered</span>')
        . $tile('database', 'violet', rmmH($cap['projection']['rows_per_s']) . ' <span class="text-muted fs-6">rows/s</span>', 'Projected write rate', '<span>about ' . rmmH($cap['projection']['storage_steady_gb']) . ' GB of samples at steady state</span>')
        . $tile('compress-arrows-alt', $shed > 0 ? 'warning' : 'success', 'Level ' . $shed, 'Load shedding', '<span>' . ($shed > 0 ? 'devices are asked to report less often' : 'normal') . '</span>');
    $warn = '';
    foreach ($cap['warnings'] as $w) {
        $warn .= '<li class="list-group-item"><i class="fas fa-exclamation-triangle text-warning me-2" aria-hidden="true"></i>' . rmmH($w['message']) . '</li>';
    }
    $tables = '';
    foreach (array_slice($cap['tables'], 0, 5) as $t) {
        $tables .= '<tr><td class="ps-3 ifm-mono">' . rmmH($t['table']) . '</td><td class="text-end">' . rmmH(number_format((int) $t['rows'])) . '</td><td class="text-end pe-3">' . rmmH($t['total_mb']) . ' MB</td></tr>';
    }

    // ---- queue workers: the autoscaling hint in plain words
    $workers = '';
    $a = $cap['autoscale'] ?? null;
    if (is_array($a)) {
        $n = (int) $a['workers_desired'];
        $hint = (string) $a['hint'];
        $queued = (string) $cap['ingest_mode'] === 'queued';
        $headline = 'Run ' . $n . ' queue worker' . ($n === 1 ? '' : 's') . '.';
        $verdict = ['up' => 'Add workers now: ', 'down' => 'You could run fewer: ', 'hold' => 'No change needed: '][$hint] ?? '';
        $eta = $a['drain_eta_s'] === null ? ((int) $a['pending'] === 0 ? 'nothing waiting' : 'not shrinking') : '~' . (int) $a['drain_eta_s'] . ' s to empty';
        $workers = '<div class="rmm-scale-hint rmm-hint-' . rmmH($hint) . ' mb-3" id="rmm-autoscale"><p class="mb-1"><i class="fas fa-' . ($hint === 'up' ? 'arrow-up text-warning' : ($hint === 'down' ? 'arrow-down text-success' : 'equals text-info')) . ' me-2" aria-hidden="true"></i><strong>' . rmmH($headline) . '</strong> '
            . rivetRmmUiPill($hint === 'up' ? 'warn' : 'ok', $hint === 'up' ? 'Add workers' : ($hint === 'down' ? 'Could reduce' : 'Keeping up')) . '</p>'
            . '<p class="small mb-1">' . rmmH($verdict . $a['reason']) . ($a['workers_current'] !== null ? ' About ' . (int) $a['workers_current'] . ' worker' . ((int) $a['workers_current'] === 1 ? ' is' : 's are') . ' busy right now.' : '') . '</p>'
            . '<p class="small text-muted mb-1">' . (int) $a['pending'] . ' waiting &middot; ' . (int) $a['running'] . ' running &middot; ' . rmmH($a['arrival_per_s']) . ' arriving per second &middot; ' . rmmH($a['completion_per_s']) . ' finished per second &middot; ' . rmmH($eta)
            . '. Assumes one worker finishes about ' . rmmH(rtrim(rtrim(number_format((float) $a['per_worker_jobs_per_s'], 1, '.', ''), '0'), '.')) . ' jobs a second.</p>'
            . (!$queued ? '<p class="small mb-1"><i class="fas fa-info-circle me-1" aria-hidden="true"></i>Ingest mode is <strong>' . rmmH($cap['ingest_mode']) . '</strong>: check-ins are processed as they arrive, so no queue workers are needed. The number above only applies once ingest mode is "queued".</p>' : '')
            . '</div>';
    }

    // ---- read cache, herd control, storage, external store
    $cacheRows = [];
    if ($limits !== []) {
        $fresh = (int) ($limits['cache_fresh_s'] ?? 0);
        $cacheRows[] = ['Read cache', $fresh <= 0 ? rivetRmmUiPill('off', 'Off') . ' every page view recounts' : rivetRmmUiPill('ok', 'On') . ' fresh for ' . $fresh . ' s, then up to ' . (int) ($limits['cache_stale_s'] ?? 0) . ' s stale &middot; kept in ' . (!empty($cap['cache_shared']) ? 'Redis' : 'the database')];
    }
    $herd = $cap['herd'] ?? null;
    if (is_array($herd)) {
        $ws = $herd['warm_start'] ?? null;
        $warmLen = (int) ($limits['warm_start_s'] ?? 0);
        if (is_array($ws) && !empty($ws['active'])) {
            $cacheRows[] = ['Warm start', rivetRmmUiPill('warn', 'In progress') . ' admitting about ' . rmmH($ws['admitted_percent']) . ' % of check-ins until ' . rmmH(rivetRmmTime((int) $ws['until'], true, true, 'H:i:s'))];
        } else {
            $cacheRows[] = ['Warm start', $warmLen > 0 ? rivetRmmUiPill('ok', 'Armed') . ' not active now; starts after the module is switched back on or after a ' . (int) ($limits['warm_quiet_s'] ?? 120) . ' s quiet gap' : rivetRmmUiPill('off', 'Off')];
        }
        $b = (int) $herd['client_bucket_burst'];
        $r = (int) $herd['client_bucket_per_min'];
        $cacheRows[] = ['Check-ins per client', $b > 0 && $r > 0 ? rivetRmmUiPill('ok', 'Limited') . ' ' . $r . ' per minute, burst of ' . $b : rivetRmmUiPill('off', 'Off') . ' no per-client limit'];
    }
    $cacheRows[] = ['Load shedding', $shed > 0 ? rivetRmmUiPill('warn', 'Level ' . $shed) . ' devices are asked to report less often' : rivetRmmUiPill('ok', 'Level 0') . ' normal'];
    $cacheRows[] = ['Ingest mode', rmmH(ucfirst((string) $cap['ingest_mode'])) . ((string) $cap['ingest_mode'] === 'queued' ? ' &middot; check-ins are queued and processed by workers' : ' &middot; check-ins are processed as they arrive')];
    $st = $cap['storage'] ?? null;
    $storRows = [];
    if (is_array($st)) {
        // RivetMSP writes history through Core's DatabaseMetricSink, so BOTH Core's tiers are in use: the hourly rows, the daily rollup that housekeeping builds from them, and the check history.
        $tierName = ['rmm_metric_hourly' => 'Metrics, hourly', 'rmm_metric_daily' => 'Metrics, daily rollup', 'endpoint_agent_check_history' => 'Check history'];
        foreach ($tierName as $tbl => $label) {
            $t = $st['tables'][$tbl] ?? null;
            if (is_array($t)) {
                $storRows[] = [$label, rmmH($t['retention_days']) . ' days kept &middot; ' . (!empty($t['partitioned']) ? rivetRmmUiPill('ok', 'Partitioned') . ' ' . (int) $t['partitions'] . ' partitions' : 'plain table, expired rows deleted in batches')];
            }
        }
        $storRows[] = ['Partitioning setting', !empty($st['partitioning_enabled']) ? rivetRmmUiPill('ok', 'On') : rivetRmmUiPill('off', 'Off')];
        $wm = $st['rollup_watermark'] ?? null;
        $behind = $st['rollup_behind_days'] ?? null;
        $storRows[] = ['Daily rollup', $wm === null ? rivetRmmUiPill('off', 'Not run yet') . ' built by the housekeeping cron once a full day of hourly rows exists'
            : ($behind !== null && (int) $behind > 2 ? rivetRmmUiPill('warn', 'Behind') : rivetRmmUiPill('ok', 'Current')) . ' complete up to ' . rmmH(rivetRmmTime((string) $wm)) . ($behind !== null && (int) $behind > 2 ? ' &middot; ' . (int) $behind . ' days behind' : '')];
    }
    $ext = $cap['external_store'] ?? null;
    if (is_array($ext)) {
        $storRows[] = ['External metric store', rivetRmmUiPill($ext['pending_batches'] > 0 ? 'warn' : 'ok', 'On') . ' ' . (int) $ext['pending_batches'] . ' batch' . ((int) $ext['pending_batches'] === 1 ? '' : 'es') . ' waiting &middot; ' . (int) $ext['dropped_points'] . ' points dropped (this request)'];
    }

    // ---- RMM data store (RivetCore 1.0.0-rc.40/41, phases 3/4 of #89): which store the 12 hot history tables live in now, how big it is, and whether
    // the capacity read model recommends considering PostgreSQL. RmmModule::capacity() already wires the sizes report for the active store; this is
    // rendering only. Never auto-switches — Administration > RMM > Data store is the only way to do that.
    $sizes = $cap['store_sizes'] ?? null;
    if (is_array($sizes)) {
        $storRows[] = ['RMM data store', rivetRmmUiPill($sizes['kind'] === 'postgres' ? 'ok' : 'off', ucfirst((string) $sizes['kind']))
            . ($sizes['available'] ? ' ' . rmmH(number_format((int) $sizes['total_rows'])) . ' rows &middot; ' . rmmH(round($sizes['total_bytes'] / 1048576, 1)) . ' MB across the hot tables'
                : ' ' . rivetRmmUiPill('warn', 'Size unavailable') . ' ' . rmmH((string) ($sizes['error'] ?? 'could not be read')))];
    }
    $rec = $cap['data_store_recommendation'] ?? null;
    $recHtml = '';
    if (is_array($rec) && !empty($rec['message'])) {
        $recHtml = '<div class="rmm-scale-hint rmm-hint-up mb-3" id="rmm-data-store-recommendation"><p class="mb-1"><i class="fas fa-arrow-up text-warning me-2" aria-hidden="true"></i><strong>' . rmmH($rec['message']) . '</strong></p>'
            . '<p class="small text-muted mb-0">' . (int) $rec['devices'] . ' of ' . (int) $rec['threshold_devices'] . ' comfortable devices'
            . ($rec['hot_mb'] !== null ? ' &middot; ' . rmmH($rec['hot_mb']) . ' MB of hot history' . ($rec['growth_mb_per_day'] !== null ? ' (about ' . rmmH($rec['growth_mb_per_day']) . ' MB/day)' : '') : '')
            . '. <a href="/admin/settings_endpoint_agent.php#data-store">Administration &rarr; RMM &rarr; Data store</a> when you are ready &mdash; nothing switches by itself.</p></div>';
    }

    $detail = '<div class="row"><div class="col-lg-6 mb-2"><h6 class="small text-uppercase text-muted">Load and cache</h6><div class="rmm-scale-dl">' . rivetRmmUiDl($cacheRows) . '</div></div>'
        . ($storRows !== [] ? '<div class="col-lg-6 mb-2"><h6 class="small text-uppercase text-muted">Storage</h6><div class="rmm-scale-dl">' . rivetRmmUiDl($storRows) . '</div></div>' : '') . '</div>';

    $guidance = '<p class="small text-muted mb-2" id="rmm-workers-help"><i class="fas fa-info-circle me-1" aria-hidden="true"></i><strong>Running several queue workers.</strong> Several workers are safe: on MariaDB 10.6 or later and MySQL 8.0.1 or later each job is claimed by exactly one worker (SKIP LOCKED), and on older servers a lease does the same, '
        . 'so you can raise or lower the number at any time. To run N workers, start N copies of the queue worker (for example N systemd service instances or N cron lines for <code>cron/integration_worker.php</code>); the hint above says what N should be. '
        . 'The limits that shape them are under Administration &rarr; Endpoint agent &rarr; Scale settings; see <code>docs/RMM_MODULE.md</code> for the commands.</p>';

    return '<section class="card card-dark mb-3" style="border-top:3px solid var(--tblr-info)" id="rmm-capacity"><div class="card-header py-2 d-flex align-items-center flex-wrap" style="gap:4px"><h6 class="mb-0 me-auto">'
        . '<i class="fas fa-server me-2 text-info" aria-hidden="true"></i>Performance and capacity <span class="small text-muted fw-normal ms-2">scale, queue workers and storage &middot; Administrators only</span></h6>'
        . ($shed > 0 ? rivetRmmUiPill('warn', 'Shed level ' . $shed) : rivetRmmUiPill('ok', 'Shed level 0: normal')) . '</div><div class="card-body pb-1">' . $workers . '<div class="row">' . $tiles . '</div>'
        . ($warn !== '' ? '<ul class="list-group list-group-flush mb-2">' . $warn . '</ul>' : '<p class="small text-muted"><i class="fas fa-check-circle text-success me-1" aria-hidden="true"></i>No capacity warnings.</p>')
        . $recHtml
        . $detail
        . ($tables !== '' ? '<div class="table-responsive"><table class="table table-sm mb-2"><caption class="visually-hidden">Largest endpoint agent tables</caption>' . rivetRmmUiThead(['Table', 'Rows (estimate)', 'Size']) . '<tbody>' . $tables . '</tbody></table></div>' : '')
        . $guidance
        . '<p class="small mb-2"><a href="/admin/settings_endpoint_agent.php#scale"><i class="fas fa-cog me-1" aria-hidden="true"></i>Scale settings</a></p>'
        . '</div></section>';
}

// ------------------------------------------------------------------ the "Add device" installer flow (view-model: rivetRmmUiInstaller())

/** The id of the dialog every opener points at (one dialog per page). */
const RMM_INSTALLER_MODAL = 'rmmInstallerModal';

/**
 * The opener. $clientId preselects a client in the dialog (the client page); null leaves the choice to the dialog.
 *
 * @param array<string,mixed> $ins the view-model
 */
function rivetRmmUiInstallerButton(array $ins, string $label = 'Add device', string $class = 'btn btn-primary btn-sm', ?int $clientId = null, string $icon = 'fa-plus'): string
{
    return '<button type="button" class="' . rmmH($class) . '" data-bs-toggle="modal" data-bs-target="#' . RMM_INSTALLER_MODAL . '" data-rmm-installer-open'
        . ($clientId !== null ? ' data-client-id="' . (int) $clientId . '"' : '') . '><i class="fas ' . rmmH($icon) . ' me-1" aria-hidden="true"></i>' . rmmH($label) . '</button>';
}

/** The one-sentence empty state shown when no Windows installer can be built, with the way out. Empty string when one can. */
function rivetRmmUiInstallerNotice(array $ins): string
{
    $adminLink = $ins['can_publish'] ? ' <a href="/admin/settings_endpoint_agent.php#binaries">Upload it under Administration &gt; Endpoint agent &gt; Agent binaries</a>.'
        : ' An administrator can upload it under Administration &gt; Endpoint agent &gt; Agent binaries.';
    if ($ins['service_problem'] !== null) {
        return '<div class="alert alert-warning py-2 mb-3" role="status" data-rmm-installer-notice="service"><div><i class="fas fa-exclamation-triangle me-1" aria-hidden="true"></i>' . rmmH($ins['service_problem'])
            . ($ins['can_publish'] ? ' <a href="/admin/settings_endpoint_agent.php">Fix it in Administration &gt; Endpoint agent</a>.' : ' An administrator can fix it in Administration &gt; Endpoint agent.') . '</div></div>';
    }
    if ($ins['windows']['amd64'] === null && $ins['windows']['arm64'] === null) {
        return '<div class="alert alert-warning py-2 mb-3" role="status" data-rmm-installer-notice="binary"><div><i class="fas fa-exclamation-triangle me-1" aria-hidden="true"></i>No Windows agent is uploaded yet, so a Windows installer cannot be built.' . $adminLink . '</div></div>';
    }

    return '';
}

/**
 * The optional "Also install the MeshCentral agent" box of the installer dialog (RivetCore 1.0.0-rc.12). `ready` is true only when Core would accept the request
 * (Mesh switched on, an https address, a device group id); otherwise `refusal` is Core's own sentence (MeshAgentService::installRefusal()), shown next to the disabled box.
 * A database that has not been updated yet (the Mesh tables are missing) reads as not ready, never as an error.
 *
 * @param array<string,mixed> $cfg RmmReadModel::settingsSummary()
 * @return array{show:bool,ready:bool,refusal:?string,admin:bool}
 */
function rivetRmmUiInstallerMesh(\RivetCore\Rmm\RmmModule $rmm, bool $admin, array $cfg): array
{
    // The box is offered only once an administrator has switched MeshCentral on and given it an address (settings made on purpose); until then there is nothing to tick.
    if ((int) ($cfg['mesh_enabled'] ?? 0) !== 1 || trim((string) ($cfg['mesh_url'] ?? '')) === '') {
        return ['show' => false, 'ready' => false, 'refusal' => null, 'admin' => $admin];
    }
    try {
        $refusal = $rmm->meshAgents()->installRefusal();
    } catch (\Throwable) {
        $refusal = 'Run the database update first (Administration, Updates): the MeshCentral agent tables are not there yet.';
    }

    return ['show' => true, 'ready' => $refusal === null, 'refusal' => $refusal, 'admin' => $admin];
}

/**
 * The Format selector of the Add device dialog (RivetCore 1.0.0-rc.16): exe (default, the stamped self-installing exe) or msi (a copy of the published MSI template with the per-client
 * payload appended). Windows only; js/rmm_installer.js disables the MSI option, with the reason shown, when no template is published for the chosen architecture and hides the
 * field on the Linux tab. Without JavaScript the server refuses an MSI that cannot be made, in words.
 *
 * @param array{amd64:?string,arm64:?string} $msi
 */
function rivetRmmUiInstallerFormatField(array $msi, string $defaultArch): string
{
    $reason = (string) rivetRmmUiMsiReason($msi, $defaultArch);

    return '<div class="col-md-6" id="rmm-inst-format-wrap"><label class="form-label" for="rmm-inst-format">Format</label><select class="form-select" id="rmm-inst-format" name="format" aria-describedby="rmm-inst-format-help">'
        . '<option value="exe" selected>exe: self-installing program (recommended)</option><option value="msi"' . ($reason !== '' ? ' disabled' : '') . '>msi: Windows Installer package</option></select>'
        . '<div class="form-text" id="rmm-inst-format-help">' . ($reason !== '' ? rmmH($reason) : 'The exe installs itself when double-clicked. The msi is for Intune, group policy and tools that deploy .msi files. The msi is unsigned: SmartScreen or an application-control policy may warn. Upgrade, repair and uninstall are not yet tested.') . '</div></div>';
}

/**
 * The tick-box "Also install the MeshCentral agent (after the device is approved)" (RivetCore 1.0.0-rc.12, wording updated for rc.27's Mesh-after-approval:
 * Core no longer pushes the Mesh agent inline with the install - it always queues the push for once an administrator approves the device, so the Linux
 * command never carries --install-mesh-agent for these installers; see InstallerService::linuxSnippet()'s caller, which passes no Mesh details). Off by
 * default and never pre-ticked. Disabled, with Core's refusal sentence as its help text, while Mesh is not switched on and configured (an https address
 * and a device group id): a disabled box is not submitted, and the server asks Core again anyway.
 *
 * @param array{show:bool,ready:bool,refusal:?string,admin:bool} $mesh
 */
function rivetRmmUiInstallerMeshBox(array $mesh): string
{
    if (empty($mesh['show'])) {
        return '';
    }
    $ready = !empty($mesh['ready']);
    $help = $ready
        ? 'The Mesh agent installs after you approve the device: once it is linked to an asset, the server pushes the Mesh agent from your own Mesh server (https only), so remote desktop works without mapping a node by hand. A failure never fails the RivetMSP install or the approval itself.'
        : (string) ($mesh['refusal'] ?? 'MeshCentral agent install is not available.');
    $link = !$ready ? ($mesh['admin'] ? ' <a href="/admin/settings_endpoint_agent.php#mesh">Open the MeshCentral settings</a>.' : ' An administrator can set it up under Administration &gt; Endpoint agent.') : '';

    return '<div class="col-12" data-rmm-inst-mesh="' . ($ready ? 'ready' : 'unavailable') . '"><div class="form-check"><input class="form-check-input" type="checkbox" id="rmm-inst-mesh" name="install_mesh_agent" value="1" aria-describedby="rmm-inst-mesh-help"'
        . ($ready ? '' : ' disabled') . '><label class="form-check-label" for="rmm-inst-mesh">Also install the MeshCentral agent (after the device is approved)</label>'
        . '<div class="form-text" id="rmm-inst-mesh-help">' . rmmH($help) . $link . '</div></div></div>';
}

/**
 * The dialog: client, location, Windows / Linux, architecture, ring, Advanced (token lifetime, uses, label) and one primary button. Windows streams the
 * stamped exe from POST agent/post/rmm_installer.php (CSRF, RmmAdmin::downloadInstaller); Linux shows the one-time install command. js/rmm_installer.js drives it.
 *
 * @param array<string,mixed> $ins the view-model
 */
function rivetRmmUiInstallerModal(array $ins, string $csrf): string
{
    $noWin = $ins['windows']['amd64'] === null && $ins['windows']['arm64'] === null;
    $blocked = $ins['service_problem'] !== null;
    $winBlocked = $noWin || $blocked;
    $defaultArch = $ins['windows']['amd64'] === null && $ins['windows']['arm64'] !== null ? 'arm64' : 'amd64';
    $clientOpts = '<option value=""' . ($ins['selected'] === 0 ? ' selected' : '') . '>Choose a client...</option>';
    foreach ($ins['clients'] as $c) {
        $clientOpts .= '<option value="' . (int) $c['id'] . '"' . ($ins['selected'] === $c['id'] ? ' selected' : '') . '>' . rmmH($c['name']) . '</option>';
    }
    $locOpts = '<option value="0" selected>No specific location</option>';
    foreach ($ins['locations'] as $cid => $list) {
        foreach ($list as $l) {
            $locOpts .= '<option value="' . (int) $l['id'] . '" data-client="' . (int) $cid . '" hidden disabled>' . rmmH($l['name']) . '</option>';
        }
    }
    $archOpt = static fn (string $v, string $label, ?string $winVersion): string => '<option value="' . $v . '"' . ($v === $defaultArch ? ' selected' : '') . ' data-win-version="' . rmmH((string) $winVersion) . '" data-msi-version="' . rmmH((string) ($ins['msi'][$v] ?? '')) . '" data-msi-reason="' . rmmH((string) rivetRmmUiMsiReason($ins['msi'] ?? ['amd64' => null, 'arm64' => null], $v)) . '">' . rmmH($label) . '</option>';
    $m = RMM_INSTALLER_MODAL;

    return '<div class="modal fade" id="' . $m . '" tabindex="-1" aria-labelledby="' . $m . 'Title" aria-hidden="true" data-rmm-installer="1"' . (!empty($ins['autoopen']) ? ' data-autoopen="1"' : '') . '><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">'
        . '<form id="rmm-inst-form" method="post" action="' . rmmH($ins['post_url']) . '" autocomplete="off" novalidate data-max-ttl="' . (int) $ins['max_ttl_h'] . '" data-win-ready="' . ($winBlocked ? '0' : '1') . '" data-service-ready="' . ($blocked ? '0' : '1') . '">'
        . '<input type="hidden" name="csrf_token" value="' . rmmH($csrf) . '"><input type="hidden" name="os" id="rmm-inst-os" value="windows">'
        . '<div class="modal-header"><h5 class="modal-title" id="' . $m . 'Title"><i class="fas fa-download me-2" aria-hidden="true"></i>Quick download</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>'
        . '<div class="modal-body">'
        . '<p class="small text-muted mb-3" data-rmm-installer-page-link>Need an .msi, PowerShell deployment commands or the Linux packages? <a href="/agent/rmm_add_device.php" class="fw-semibold">Open the full Add device page</a>.</p>'
        . '<ul class="nav nav-tabs mb-3" role="tablist" aria-label="Operating system">'
        . '<li class="nav-item" role="presentation"><button type="button" class="nav-link active" id="rmm-inst-tab-windows" role="tab" aria-selected="true" aria-controls="rmm-inst-pane-windows" data-os="windows"><i class="fab fa-windows me-1" aria-hidden="true"></i>Windows</button></li>'
        . '<li class="nav-item" role="presentation"><button type="button" class="nav-link" id="rmm-inst-tab-linux" role="tab" aria-selected="false" aria-controls="rmm-inst-pane-linux" tabindex="-1" data-os="linux"><i class="fab fa-linux me-1" aria-hidden="true"></i>Linux</button></li></ul>'
        . '<div class="row g-3">'
        . '<div class="col-md-6"><label class="form-label" for="rmm-inst-client">Client</label><select class="form-select" id="rmm-inst-client" name="client_id" required>' . $clientOpts . '</select></div>'
        . '<div class="col-md-6"><label class="form-label" for="rmm-inst-loc">Location <span class="text-muted">(optional)</span></label><select class="form-select" id="rmm-inst-loc" name="location_id">' . $locOpts . '</select></div>'
        . '<div class="col-md-6"><label class="form-label" for="rmm-inst-arch">Architecture</label><select class="form-select" id="rmm-inst-arch" name="arch">'
        . $archOpt('amd64', 'x64 (Intel / AMD, most PCs)', $ins['windows']['amd64']) . $archOpt('arm64', 'ARM64', $ins['windows']['arm64']) . '</select></div>'
        . '<div class="col-md-6"><label class="form-label" for="rmm-inst-ring">Update ring</label><select class="form-select" id="rmm-inst-ring" name="ring"><option value="stable" selected>Stable (recommended)</option><option value="pilot">Pilot (early builds)</option></select></div>'
        . '<div class="col-md-6"><label class="form-label" for="rmm-inst-devtype">Device type</label><select class="form-select" id="rmm-inst-devtype" name="device_type"><option value="auto" selected>Detect automatically</option><option value="Laptop">Laptop</option><option value="Desktop">Desktop</option><option value="Server">Server</option><option value="Virtual Machine">Virtual machine</option><option value="Hypervisor">Hypervisor</option></select>'
        . '<div class="form-text">Only used if this device enrolls a brand-new asset; an existing asset\'s type is never changed.</div></div>'
        . rivetRmmUiInstallerFormatField($ins['msi'] ?? ['amd64' => null, 'arm64' => null], $defaultArch)
        . rivetRmmUiInstallerMeshBox($ins['mesh'] ?? ['show' => false, 'ready' => false, 'refusal' => null, 'admin' => false])
        . '<div class="col-12" id="rmm-inst-apps-wrap" hidden><label class="form-label mb-1">Apps to install with the agent</label><div id="rmm-inst-apps-list" data-rmm-apps-list aria-live="polite"></div></div>'
        . '</div>'
        . '<p class="mt-3 mb-2"><button type="button" class="btn btn-link p-0" data-bs-toggle="collapse" data-bs-target="#rmm-inst-adv" aria-expanded="false" aria-controls="rmm-inst-adv"><i class="fas fa-sliders-h me-1" aria-hidden="true"></i>Advanced</button></p>'
        . '<div class="collapse" id="rmm-inst-adv"><div class="row g-3 mb-2">'
        . '<div class="col-md-4"><label class="form-label" for="rmm-inst-ttl">Token lifetime, hours</label><input class="form-control" type="number" id="rmm-inst-ttl" name="ttl_hours" min="1" max="' . (int) $ins['max_ttl_h'] . '" value="' . min(24, (int) $ins['max_ttl_h']) . '"></div>'
        . '<div class="col-md-8"><label class="form-label" for="rmm-inst-label">Label <span class="text-muted">(optional)</span></label><input class="form-control" type="text" id="rmm-inst-label" name="label" maxlength="100" placeholder="e.g. Front office rollout"></div>'
        . '<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="rmm-inst-multi" name="multiple" value="1"><label class="form-check-label" for="rmm-inst-multi">I will install this on multiple PCs</label>'
        . '<div class="form-text">Off: the installer works for one PC and then stops working. On: it works for up to 25 PCs until it expires.</div></div></div>'
        . '</div></div>'
        . '<div id="rmm-inst-pane-windows" role="tabpanel" aria-labelledby="rmm-inst-tab-windows" class="mt-3">' . rivetRmmUiInstallerNotice($ins)
        . '<div class="rmm-inst-steps small"><p class="mb-1 fw-bold">After you download it</p>'
        . '<p class="mb-1">Copy the file to the PC, double-click it, and accept the administrator prompt. The agent installs itself and enrolls with this client.</p>'
        . '<p class="mb-0 text-muted">For deployment tools (Intune, group policy, your RMM) run it with <code>setup --silent</code>, for example <code data-rmm-inst-file>rivetit-agent-client-x64.exe</code> <code>setup --silent</code>.</p></div></div>'
        . '<div id="rmm-inst-pane-linux" role="tabpanel" aria-labelledby="rmm-inst-tab-linux" class="mt-3" hidden>'
        . ($blocked ? rivetRmmUiInstallerNotice(array_merge($ins, ['windows' => ['amd64' => '-', 'arm64' => '-']])) : '')
        . '<p class="small mb-2">Linux needs no download from here. Create the install command, then run it as root on the machine, next to the unpacked <code>rivetit-agent-linux-*.tar.gz</code> from the agent release.</p>'
        . '<div id="rmm-inst-cmd" hidden><div class="d-flex align-items-center mb-1" style="gap:6px"><span class="fw-bold small me-auto">Install command</span><button type="button" class="btn btn-outline-secondary btn-sm" id="rmm-inst-copy"><i class="far fa-copy me-1" aria-hidden="true"></i>Copy</button></div>'
        . '<pre class="border rounded p-2 small mb-1" id="rmm-inst-cmd-text" tabindex="0" style="white-space:pre-wrap;word-break:break-all;max-height:14rem;overflow:auto"></pre>'
        . '<p class="small text-muted mb-0">The token inside is a secret and is shown only once. Do not paste it into tickets or chat.</p></div></div>'
        . '<div id="rmm-inst-msg" class="alert mt-3 mb-0 d-none" role="alert"></div>'
        . '</div>'
        . '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>'
        . '<button type="submit" class="btn btn-primary" id="rmm-inst-go"' . ($winBlocked ? ' disabled' : '') . '><i class="fas fa-download me-1" aria-hidden="true"></i><span id="rmm-inst-go-label">Download installer</span></button></div>'
        . '</form></div></div></div>';
}

// The shared layer of the Phase 2 and 3 pages (required last: it requires this file first, and everything above is defined by now).
require_once __DIR__ . '/rmm_automation.php';
