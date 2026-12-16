<?php

/*
 * Endpoints navigation groups. Related pages stay at their own URLs but share ONE sidebar entry per group and a tab strip across the top of each page of the group
 * (Alerts, Scripts, Policies, Safety), so the sidebar stays short while every page keeps its address, handler, permission check and switch gate.
 * A tab is drawn only when its page is available to the viewer: module and sub-switch on (state file, no query), the ability the sidebar entry needed, or the vendor-RMM
 * switch for the vendor pages. A group with nothing available draws no entry and no strip.
 */

/** @return array<string,array{title:string,icon:string,tabs:array<string,string>}> group => title, icon, [page file => tab label] in display order */
function rivetRmmNavGroups(): array
{
    return [
        'alerts'   => ['title' => 'Alerts', 'icon' => 'fa-bell', 'tabs' => [
            'rmm_alerts.php' => 'Open alerts', 'rmm_agent_alerts.php' => 'Agent alerts', 'rmm_maintenance.php' => 'Maintenance windows',
            'rmm_escalations.php' => 'Escalation policies', 'rmm_log_rules.php' => 'Log rules']],
        'scripts'  => ['title' => 'Scripts', 'icon' => 'fa-code', 'tabs' => [
            'rmm_scripts.php' => 'Scripts', 'rmm_schedules.php' => 'Schedules', 'rmm_approvals.php' => 'Approvals', 'rmm_starter_pack.php' => 'Starter pack']],
        'policies' => ['title' => 'Policies', 'icon' => 'fa-sliders-h', 'tabs' => [
            'rmm_policies.php' => 'Policies', 'rmm_checks.php' => 'Check policies', 'rmm_fields.php' => 'Custom fields']],
        'safety'   => ['title' => 'Safety', 'icon' => 'fa-shield-alt', 'tabs' => [
            'rmm_exec_control.php' => 'Suspensions and policy', 'rmm_exec_audit.php' => 'Execution audit']],
    ];
}

/** The group a page file belongs to, or null. */
function rivetRmmNavGroupOf(string $file): ?string
{
    foreach (rivetRmmNavGroups() as $key => $g) {
        if (isset($g['tabs'][$file])) {
            return $key;
        }
    }

    return null;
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
    if ($vendor && function_exists('lookupUserPermission') && lookupUserPermission('module_rmm_alerts') >= 1) {
        $out['rmm_alerts.php'] = true;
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
