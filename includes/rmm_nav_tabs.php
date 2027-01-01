<?php

/*
 * Endpoints navigation groups. Related pages stay at their own URLs but share ONE sidebar entry per group and a tab strip across the top of each page of the group
 * (Alerts, Scripts, Policies, Safety), so the sidebar stays short while every page keeps its address, handler, permission check and switch gate.
 * A tab is drawn only when its page is available to the viewer: module and sub-switch on (state file, no query), the ability the sidebar entry needed, or the vendor-RMM
 * switch for the vendor pages. A group with nothing available draws no entry and no strip.
 */

require_once __DIR__ . '/nav_manifest.php';

/**
 * The groups, taken from RivetCore's navigation manifest (entries `alerts` and `automation`): title, tab labels and tab order come from the manifest, the page files from
 * rivetNavManifestUrls(). A manifest tab with no MSP page is left out.
 *
 * @return array<string,array{title:string,icon:string,tabs:array<string,string>,tab_ids:array<string,string>}> group => title, icon, [page file => tab label], [page file => manifest tab id]
 */
function rivetRmmNavGroups(): array
{
    static $groups = null;
    if ($groups !== null) {
        return $groups;
    }
    $icons = ['alerts' => 'fa-bell', 'automation' => 'fa-bolt', 'patching_software' => 'fa-box', 'security' => 'fa-shield-alt', 'configuration' => 'fa-file-code', 'assets' => 'fa-desktop'];
    $groups = [];
    foreach (\RivetCore\Navigation\NavigationManifest::entries() as $e) {
        if (!isset($icons[$e->id]) || ($e->editions !== 'both' && $e->editions !== 'msp')) {
            continue;
        }
        $tabs = [];
        $ids = [];
        $sorted = $e->tabs;
        usort($sorted, static fn ($x, $y): int => [$x->order, $x->id] <=> [$y->order, $y->id]);
        foreach ($sorted as $t) {
            $url = rivetNavManifestUrl($e->id, $t->id);
            if ($url !== null) {
                $tabs[basename($url)] = $t->label;
                $ids[basename($url)] = $t->id;
            }
        }
        if ($e->id === 'security') {
            // results first, setup last; "Apps to update" is this edition's own tab (Core's manifest has no entry for it)
            $tabs['security_apps.php'] = 'Apps to update';
            $ids['security_apps.php'] = 'apps';
            $order = array_flip(['security.php', 'security_apps.php', 'security_findings.php', 'security_threats.php', 'security_clamav.php', 'security_quarantine.php', 'security_scans.php', 'security_agents.php', 'security_wazuh.php']);
            uksort($tabs, static fn (string $a, string $b): int => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));
        }
        $groups[$e->id] = ['title' => $e->label, 'icon' => $icons[$e->id], 'tabs' => $tabs, 'tab_ids' => $ids];
    }

    return $groups;
}

/** The group a page file belongs to, or null. Detail pages of a group (script library, run) count as the group's. */
function rivetRmmNavGroupOf(string $file): ?string
{
    foreach (rivetRmmNavGroups() as $key => $g) {
        if (isset($g['tabs'][$file])) {
            return $key;
        }
    }

    return null;
}

/** Pages that belong to a group's sidebar entry (highlight it) without being a tab. */
function rivetRmmNavGroupExtraPages(string $group): array
{
    if ($group === 'assets') {
        return ['rmm_assets.php', 'rmm_asset.php', 'asset_details.php'];   // the vendor-RMM list and the asset pages keep the Assets entry highlighted
    }

    return $group === 'automation' ? ['rmm_script_library.php', 'rmm_script_run.php'] : [];   // (software report CSV is a download, not a page)
}

/** Manifest tabs this viewer passes: entry id => [tab id => true]. */
function rivetRmmNavManifestVisible(int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    $ctx = rivetNavManifestContext($userId, [], [], !empty($GLOBALS['config_module_enable_rmm']));
    $out = [];
    foreach (\RivetCore\Navigation\Navigation::visible($ctx) as $hub) {
        foreach ($hub['entries'] as $e) {
            $ids = $e['tabs'] !== [] ? array_column($e['tabs'], 'id') : ($e['first_tab'] !== null ? [$e['first_tab']] : []);
            $out[$e['id']] = array_fill_keys($ids, true);
        }
    }

    return $cache[$userId] = $out;
}

/**
 * Which grouped pages the user can open right now (page file => true). Same gates the sidebar used one entry at a time.
 *
 * @return array<string,true>
 */
function rivetRmmNavAvailable(int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    $out = [];
    $vendor = !empty($GLOBALS['config_module_enable_rmm']);
    $agent = false;
    if (!empty($GLOBALS['config_core_rmm_enabled']) && function_exists('lookupUserPermission') && lookupUserPermission('module_rmm') >= 1) {
        if (function_exists('rivetRmmEnabled')) {
            $agent = rivetRmmEnabled($GLOBALS['mysqli'] ?? null);
        }
    }
    if (function_exists('lookupUserPermission') && lookupUserPermission('module_rmm') >= 1) {
        if ($vendor) {
            $out['rmm_checks.php'] = true;
        }
        if ($vendor || ($agent && rivetRmmFeatureOn('scripts'))) {
            $out['rmm_scripts.php'] = true;
        }
        if ($agent && function_exists('rivetRmmAutoNav')) {
            foreach (rivetRmmAutoNav($userId) as $e) {
                $out[basename((string) $e['href'])] = true;
            }
        }
    }
    if ($agent && function_exists('lookupUserPermission') && lookupUserPermission('module_rmm') >= 1) {
        // The Security hub (rc.86): every built tab is a candidate; the manifest below decides by switch (security_config, security_providers, wazuh, clamav) and the page checks again.
        foreach (array_keys(array_merge(rivetRmmNavGroups()['security']['tabs'] ?? [], rivetRmmNavGroups()['configuration']['tabs'] ?? [])) as $f) {
            $out[$f] = true;
        }
    }
    // Assets (step 3): Active for module_support >= 1, Trash for >= 3 (the manifest's assets.level3 gate decides again below)
    if (function_exists('lookupUserPermission') && lookupUserPermission('module_rmm') >= 1 && ($vendor || $agent)) {
        if (lookupUserPermission('module_support') >= 1) { $out['assets.php'] = true; }
        if (lookupUserPermission('module_support') >= 3) { $out['asset_trash.php'] = true; }
    }
    if ($vendor && function_exists('lookupUserPermission') && lookupUserPermission('module_rmm_alerts') >= 1) {
        $out['rmm_alerts.php'] = true;
    }
    // The manifest decides too (switches, abilities, gates per tab); a page must pass both.
    $vis = rivetRmmNavManifestVisible($userId);
    if (isset($vis['security']['findings'])) {
        $vis['security']['apps'] = true;   // same gates as Findings
    }
    foreach (array_keys($out) as $f) {
        $g = rivetRmmNavGroupOf($f);
        if ($g !== null && !isset($vis[$g][rivetRmmNavGroups()[$g]['tab_ids'][$f]])) {
            unset($out[$f]);
        }
    }
    // Starter pack, Approvals and Schedules come from rivetRmmAutoNav (the `scripts` switch); the Approvals queue also shows for patching/software on. Keep the page reachable
    // the same way the sidebar did: whatever rivetRmmAutoNav lists is available; the page itself decides again.

    return $cache[$userId] = $out;
}

/**
 * The sidebar entries of the groups: group => [href, title, icon, pages[]] for each group with at least one available tab.
 *
 * @return array<string,array{href:string,title:string,icon:string,pages:list<string>}>
 */
function rivetRmmNavGroupEntries(int $userId): array
{
    $avail = rivetRmmNavAvailable($userId);
    $out = [];
    foreach (rivetRmmNavGroups() as $key => $g) {
        $first = null;
        foreach (array_keys($g['tabs']) as $file) {
            if (isset($avail[$file])) { $first = $file; break; }
        }
        if ($first !== null) {
            $out[$key] = ['href' => '/agent/' . $first, 'title' => $g['title'], 'icon' => $g['icon'], 'pages' => array_keys($g['tabs'])];
        }
    }

    return $out;
}

/** The tab strip for the page being shown ('' for a page outside the groups, a group with one tab, or when already printed on this request). */
function rivetRmmNavTabs(int $userId, ?string $file = null): string
{
    static $printed = false;
    $file ??= basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $key = rivetRmmNavGroupOf($file);
    if ($key === null || $printed) {
        return '';
    }
    $g = rivetRmmNavGroups()[$key];
    $avail = rivetRmmNavAvailable($userId);
    $tabs = [];
    foreach ($g['tabs'] as $f => $label) {
        if (isset($avail[$f]) || $f === $file) {
            $tabs[$f] = $label;
        }
    }
    if (count($tabs) < 2) {
        return '';
    }
    $printed = true;
    $h = '<ul class="nav nav-tabs mb-3 rmm-group-tabs" aria-label="' . htmlspecialchars($g['title'], ENT_QUOTES) . '">';
    foreach ($tabs as $f => $label) {
        $h .= '<li class="nav-item"><a class="nav-link' . ($f === $file ? ' active' : '') . '" href="/agent/' . htmlspecialchars($f, ENT_QUOTES) . '"'
            . ($f === $file ? ' aria-current="page"' : '') . '>' . htmlspecialchars($label, ENT_QUOTES) . '</a></li>';
    }

    return $h . '</ul>';
}
