<?php

/**
 * Small renderers for the shared RMM UI kit (css/itflow_rmm_ui.css, classes .rmmx-*). Everything returned is escaped HTML.
 */

if (!function_exists('rmmxH')) {
    function rmmxH($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * A KPI card. tone: danger | warn | ok | info | neutral. A count of 0 is muted (grey) whatever the tone, so "0 overdue" never looks like an alarm.
 *
 * @param array{icon?:string,label:string,value:int|string,sub?:string,tone?:string,href?:string,active?:bool,title?:string} $k
 */
function rmmxKpi(array $k): string
{
    $zero = (string) $k['value'] === '0' || $k['value'] === 0;
    $cls = 'rmmx-kpi rmmx-tone-' . rmmxH($k['tone'] ?? 'neutral') . ($zero ? ' is-zero' : '') . (!empty($k['active']) ? ' is-active' : '');
    $inner = '<span class="rmmx-kpi-icon" aria-hidden="true"><i class="' . (in_array($k['icon'] ?? '', ['fa-windows', 'fa-linux', 'fa-apple', 'fa-android'], true) ? 'fab' : 'fas') . ' ' . rmmxH($k['icon'] ?? 'fa-circle') . '"></i></span><span class="rmmx-kpi-body"><span class="rmmx-kpi-value d-block">' . rmmxH($k['value'])
        . '</span><span class="rmmx-kpi-label d-block">' . rmmxH($k['label']) . '</span>' . (!empty($k['sub']) ? '<span class="rmmx-kpi-sub d-block">' . rmmxH($k['sub']) . '</span>' : '') . '</span>';
    $title = !empty($k['title']) ? ' title="' . rmmxH($k['title']) . '"' : '';
    if (!empty($k['href'])) {
        return '<a class="' . $cls . '" href="' . rmmxH($k['href']) . '"' . $title . (!empty($k['active']) ? ' aria-current="true"' : '') . '>' . $inner . '</a>';
    }

    return '<div class="' . $cls . '"' . $title . '>' . $inner . '</div>';
}

/** @param list<array<string,mixed>> $kpis */
function rmmxKpiGrid(array $kpis): string
{
    return '<div class="rmmx-kpis">' . implode('', array_map(static fn ($k): string => is_array($k) ? rmmxKpi($k) : (string) $k, $kpis)) . '</div>';
}

/** An icon name as a Font Awesome class: "shield-alt" and "fa-shield-alt" both give "fa-shield-alt" (a bare name used to draw nothing). */
function rmmxIcon(string $icon): string
{
    return str_starts_with($icon, 'fa-') ? $icon : 'fa-' . $icon;
}

/** Page header: title, optional one-paragraph intro (max ~75ch), actions on the right. */
function rmmxHead(string $icon, string $title, string $intro = '', string $actionsHtml = ''): string
{
    $icon = rmmxIcon($icon);

    return '<div class="rmmx-head"><h1><i class="fas ' . rmmxH($icon) . ' text-secondary" aria-hidden="true"></i>' . rmmxH($title) . '</h1>'
        . ($actionsHtml !== '' ? '<div class="rmmx-head-actions">' . $actionsHtml . '</div>' : '') . ($intro !== '' ? '<p class="rmmx-sub">' . rmmxH($intro) . '</p>' : '') . '</div>';
}

/** A state as a dot and a word (tone: danger | warn | ok | info | neutral). */
function rmmxState(string $text, string $tone = 'neutral'): string
{
    return '<span class="rmmx-state rmmx-tone-' . rmmxH($tone) . '">' . rmmxH($text) . '</span>';
}

/** Severity pill: critical is the one strong colour on the page. */
function rmmxSeverity(string $sev): string
{
    $map = ['critical' => ['rmmx-pill-sev-critical', 'fa-times-circle'], 'error' => ['rmmx-pill-crit', 'fa-times-circle'], 'warning' => ['rmmx-pill-warn', 'fa-exclamation-triangle'], 'info' => ['rmmx-pill-info', 'fa-info-circle']];
    [$cls, $icon] = $map[$sev] ?? ['rmmx-pill-off', 'fa-minus-circle'];

    return '<span class="rmmx-pill ' . $cls . '"><i class="fas ' . $icon . '" aria-hidden="true"></i>' . rmmxH(ucfirst($sev)) . '</span>';
}

/** "3 h ago" with the full timestamp in a tooltip. */
function rmmxWhen(?string $ts): string
{
    if (!$ts || ($t = strtotime($ts)) === false) {
        return '<span class="text-muted">-</span>';
    }
    $d = time() - $t;
    $rel = $d < 60 ? 'just now' : ($d < 3600 ? intdiv($d, 60) . ' min ago' : ($d < 86400 ? intdiv($d, 3600) . ' h ago' : ($d < 86400 * 14 ? intdiv($d, 86400) . ' d ago' : date('Y-m-d', $t))));

    return '<span class="rmmx-when" title="' . rmmxH(date('Y-m-d H:i:s', $t)) . '">' . rmmxH($rel) . '</span>';
}

/**
 * Removable filter chips: [label => removeUrl]; "Clear all" when there is more than one.
 *
 * @param array<string,string> $chips
 */
function rmmxChips(array $chips, string $clearUrl, string $countText = ''): string
{
    if ($chips === [] && $countText === '') {
        return '';
    }
    $o = '<div class="rmmx-chips" role="group" aria-label="Active filters">' . ($countText !== '' ? '<span class="rmmx-result-count">' . rmmxH($countText) . '</span>' : '');
    foreach ($chips as $label => $remove) {
        $o .= '<span class="rmmx-chip">' . rmmxH($label) . '<a href="' . rmmxH($remove) . '" aria-label="Remove filter ' . rmmxH($label) . '" title="Remove"><i class="fas fa-times" aria-hidden="true"></i></a></span>';
    }
    if (count($chips) > 1) {
        $o .= '<a class="small" href="' . rmmxH($clearUrl) . '">Clear all</a>';
    }

    return $o . '</div>';
}

function rmmxEmpty(string $icon, string $title, string $text = '', string $actionsHtml = ''): string
{
    $icon = rmmxIcon($icon);

    return '<div class="rmmx-empty"><i class="fas ' . rmmxH($icon) . '" aria-hidden="true"></i><div class="rmmx-empty-title">' . rmmxH($title) . '</div>' . ($text !== '' ? '<div>' . rmmxH($text) . '</div>' : '')
        . ($actionsHtml !== '' ? '<div class="mt-3">' . $actionsHtml . '</div>' : '') . '</div>';
}

/** Platform with an OS icon and a name (never a bare glyph). $language is the script language: powershell/cmd -> Windows, bash/sh -> Linux. */
function rmmxPlatform(string $language): string
{
    $l = strtolower($language);
    if (str_contains($l, 'power') || str_contains($l, 'cmd') || str_contains($l, 'bat') || str_contains($l, 'win')) {
        return '<span class="rmmx-os"><i class="fab fa-windows" aria-hidden="true"></i><span>Windows</span></span>';
    }
    if (str_contains($l, 'bash') || str_contains($l, 'sh') || str_contains($l, 'python') || str_contains($l, 'linux')) {
        return '<span class="rmmx-os"><i class="fab fa-linux" aria-hidden="true"></i><span>Linux</span></span>';
    }

    return '<span class="rmmx-os"><i class="fas fa-desktop" aria-hidden="true"></i><span>' . rmmxH($language !== '' ? $language : 'Any') . '</span></span>';
}

/**
 * A data table with the full toolbar: search, select filters with chips, sortable sticky headers, pagination, a count, an empty state and a detail drawer per row.
 * Filtering, sorting and paging are done in the browser by js/rmmx_table.js over the rows given (callers already cap them); without JavaScript every row is simply listed.
 *
 * @param array{toolbar?:bool,id:string,label:string,cols:list<array{label:string,sort?:string,hide?:bool,class?:string}>,rows:list<array{cells:list<string>,sort?:list<string|int|float>,filters?:array<string,string>,detail?:string,title?:string,class?:string}>,filters?:list<array{key:string,label:string,options?:array<string,string>}>,per_page?:int,search?:string,empty?:string,actions?:string,detail_label?:string,stack?:bool} $o
 *        cells are trusted HTML (callers escape); sort is one raw value per column (numbers sort numerically with sort:"num"); filters holds this row's value per filter key; detail is trusted HTML shown in the drawer.
 */
function rmmxDataTable(array $o): string
{
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $o['id']);
    $cols = $o['cols'];
    $rows = $o['rows'];
    $filters = $o['filters'] ?? [];
    if ($rows === []) {
        return rmmxEmpty($o['empty_icon'] ?? 'inbox', $o['empty_title'] ?? 'Nothing to show', $o['empty_text'] ?? '', $o['empty_actions'] ?? '');
    }
    $hasDetail = false;
    foreach ($rows as $r) {
        if (($r['detail'] ?? '') !== '') {
            $hasDetail = true;
            break;
        }
    }
    $h = '<div class="rmmx-dt" id="' . $id . '" data-rmmx-dt data-per-page="' . (int) ($o['per_page'] ?? 25) . '" data-label="' . rmmxH($o['label']) . '">';
    $tb = ($o['toolbar'] ?? true) !== false;
    $h .= ($tb ? '' : '<div hidden>') . '<div class="rmmx-toolbar"><div class="rmmx-grow"><label class="form-label small mb-0" for="' . $id . '_q">Search</label><input type="search" class="form-control" id="' . $id . '_q" data-dt-search placeholder="' . rmmxH($o['search'] ?? 'Search ' . $o['label']) . '" autocomplete="off"></div>';
    if ($filters !== []) {
        $h .= '<button type="button" class="btn btn-outline-secondary rmmx-filters-btn" data-dt-filters aria-expanded="false"><i class="fas fa-filter" aria-hidden="true"></i>Filters <span class="rmmx-filters-n" data-dt-filters-n hidden></span></button>';
    }
    foreach ($filters as $f) {
        $k = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $f['key']));
        $opts = $f['options'] ?? [];
        if ($opts === []) {
            foreach ($rows as $r) {
                $v = (string) ($r['filters'][$f['key']] ?? '');
                if ($v !== '') {
                    $opts[$v] = ucfirst($v);
                }
            }
            asort($opts);
        }
        $h .= '<div class="rmmx-filter"><label class="form-label small mb-0" for="' . $id . '_f_' . $k . '">' . rmmxH($f['label']) . '</label><select class="form-select" id="' . $id . '_f_' . $k . '" data-dt-filter="' . $k . '" data-dt-flabel="' . rmmxH($f['label']) . '"><option value="">Any</option>';
        foreach ($opts as $v => $label) {
            $h .= '<option value="' . rmmxH((string) $v) . '">' . rmmxH($label) . '</option>';
        }
        $h .= '</select></div>';
    }
    if (($o['actions'] ?? '') !== '') {
        $h .= '<div class="rmmx-actions">' . $o['actions'] . '</div>';
    }
    $h .= '</div>' . ($tb ? '' : '</div>') . '<div class="rmmx-chips" data-dt-chips hidden role="group" aria-label="Active filters"></div>';
    $h .= '<div class="card"><div class="rmmx-dt-scroll"><table class="rmmx-table rmmx-dt-table' . (!empty($o['stack']) ? ' rmmx-dt-stack' : '') . '"><caption class="visually-hidden">' . rmmxH($o['label']) . '</caption><thead><tr>';
    foreach ($cols as $c) {
        $cls = trim(($c['class'] ?? '') . (!empty($c['hide']) ? ' rmmx-hide-sm' : ''));
        $sort = $c['sort'] ?? '';
        $h .= '<th scope="col"' . ($cls !== '' ? ' class="' . rmmxH($cls) . '"' : '') . ($sort !== '' ? ' data-sort="' . rmmxH($sort) . '" aria-sort="none"><button type="button" class="rmmx-sort">' . rmmxH($c['label']) . '<i class="fas fa-sort" aria-hidden="true"></i></button>' : '>' . rmmxH($c['label']));
        $h .= '</th>';
    }
    if ($hasDetail) {
        $h .= '<th scope="col" class="rmmx-dt-act"><span class="visually-hidden">Details</span></th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $attrs = '';
        foreach ($r['filters'] ?? [] as $k => $v) {
            $attrs .= ' data-f-' . preg_replace('/[^a-z0-9_]/', '', strtolower((string) $k)) . '="' . rmmxH((string) $v) . '"';
        }
        $h .= '<tr' . ($r['class'] ?? '' ? ' class="' . rmmxH($r['class']) . '"' : '') . $attrs . (isset($r['sort']) ? ' data-s="' . rmmxH((string) json_encode(array_values($r['sort']))) . '"' : '') . (($r['detail'] ?? '') !== '' ? ' data-title="' . rmmxH($r['title'] ?? 'Details') . '"' : '') . '>';
        foreach ($r['cells'] as $i => $cell) {
            $cls = trim(($cols[$i]['class'] ?? '') . (!empty($cols[$i]['hide']) ? ' rmmx-hide-sm' : ''));
            $h .= '<td' . ($cls !== '' ? ' class="' . rmmxH($cls) . '"' : '') . '>' . $cell . '</td>';
        }
        if ($hasDetail) {
            $h .= '<td class="rmmx-dt-act">' . (($r['detail'] ?? '') !== '' ? '<template>' . $r['detail'] . '</template><button type="button" class="btn btn-sm btn-outline-secondary rmmx-dt-open" aria-haspopup="dialog"><i class="fas fa-chevron-right me-1" aria-hidden="true"></i><span class="rmmx-dt-open-label">' . rmmxH($o['detail_label'] ?? 'Details') . '</span></button>' : '') . '</td>';
        }
        $h .= '</tr>';
    }
    $h .= '</tbody></table></div><div class="rmmx-dt-foot"><span class="small text-muted" data-dt-count aria-live="polite"></span><nav class="rmmx-dt-pager" data-dt-pager aria-label="Pages"></nav></div></div>';
    $h .= '<div data-dt-nomatch hidden>' . rmmxEmpty('search', 'Nothing matches', 'No row matches the search and filters.', '<button type="button" class="btn btn-outline-secondary" data-dt-clear>Clear filters</button>') . '</div>';

    return $h . '</div>';
}

/** Counts on the tab strip (rivetRmmNavTabs): [file => count], e.g. ['security_findings.php' => 12]. Applied by js/rmmx_table.js. */
function rmmxTabCounts(array $counts): string
{
    $clean = [];
    foreach ($counts as $file => $n) {
        if ($n === null) {
            continue;   // the real number is not known (the list it would be counted from is cut): no badge beats a wrong one
        }
        $clean[basename((string) $file)] = (int) $n;
    }

    return '<script type="application/json" id="rmmx-tab-counts">' . str_replace('<', '<', (string) json_encode($clean)) . '</script>';
}
