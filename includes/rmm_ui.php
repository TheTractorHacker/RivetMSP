<?php

/*
 * RMM user interface: the view-models and small renderers behind the asset page's RMM panel (agent/asset_details.php) and the
 * agent fleet page (agent/rmm_fleet.php).
 *
 * Everything here only READS. Actions go through agent/post/rmm_agent.php -> RivetCore\Rmm\Technician\TechnicianActions, so the page and the REST
 * API share one authorization path; hiding a button is cosmetic. The data comes from RivetCore\Rmm\Read\RmmReadModel (deviceView, listDevices,
 * fleetCounts, pendingApprovals, currentBinaries) and Capacity\CapacityReport; every number on these pages comes
 * from a Core read model (RivetCore 1.0.0-rc.6: rich deviceView() checks, job(), recentFailedJobs(), listDevices() with arch); the only SQL here is
 * RivetMSP's own tables (rmm_alerts, rmm_remote_sessions, rmm_scripts, clients, users).
 *
 * THE MODULE SWITCH. The first thing every entry point does is rivetRmmEnabled() (the module's state file: no query). Off means the builders
 * return null having asked the database NOTHING, and the callers render nothing.
 *
 * MISSING IS NOT ZERO. A reading the agent could not take is null here and "no data" on the page, never 0.
 *
 * Escaping is the renderer's job: every device-supplied string (hostname, check detail, inventory, job text) is passed through
 * nullable_htmlentities() at the point it is printed; JavaScript consumers use textContent.
 */

require_once __DIR__ . '/rmm_bootstrap.php';
require_once __DIR__ . '/rmm_display_name.php';   // rivetRmmDeviceLabel(): the device's custom name

// ------------------------------------------------------------------ device clock (RivetCore 1.0.0-rc.23)

/** A clock more than this many seconds off is shown on the device page and the fleet list. */
const RIVET_RMM_CLOCK_NOTICE_S = 120;

/**
 * What to tell about a device's clock, from Core's `clock` object (RmmReadModel::clockOf: skew_s, measured_at, agent_offset_s, last_reject {reason, at}), or null when there is
 * nothing worth showing. Only integers are computed; the refusal reason is the server's own text and is escaped where it is printed.
 *
 * @param array<string,mixed>|null $clock
 * @return array{skew_s:?int,minutes:?int,dir:string,reject:?string,reject_at:?string,text:string}|null
 */
function rivetRmmUiClockNotice(?array $clock, string $platform): ?array
{
    if (!is_array($clock)) {
        return null;
    }
    $skew = isset($clock['skew_s']) && is_numeric($clock['skew_s']) ? (int) $clock['skew_s'] : null;
    $rej = is_array($clock['last_reject'] ?? null) && is_string($clock['last_reject']['reason'] ?? null) && $clock['last_reject']['reason'] !== '' ? $clock['last_reject'] : null;
    $off = $skew !== null && abs($skew) > RIVET_RMM_CLOCK_NOTICE_S;
    if ($rej === null && !$off) {
        return null;
    }
    $minutes = $skew === null ? null : max(1, (int) round(abs($skew) / 60));
    $dir = $skew === null ? '' : ($skew > 0 ? 'ahead' : 'behind');
    $fix = $platform === 'linux' ? '(Linux: timedatectl set-timezone <zone>, timedatectl set-ntp true)' : '(Windows: tzutil /s "<time zone name>", w32tm /resync)';
    $text = $off ? "This PC's clock is $minutes min " . ($dir === 'ahead' ? 'ahead of' : 'behind') . ' the server: set the time zone and sync the time ' . $fix . '.' : '';

    return ['skew_s' => $skew, 'minutes' => $minutes, 'dir' => $dir, 'reject' => $rej === null ? null : mb_substr((string) $rej['reason'], 0, 200),
        'reject_at' => $rej !== null && is_string($rej['at'] ?? null) ? (string) $rej['at'] : null, 'text' => $text];
}

/**
 * The clock objects of a page of devices (the fleet list), keyed by device id. One statement; a schema without the clock columns (migration 0031 not applied yet) gives no badges.
 *
 * @param list<int> $ids
 * @return array<int,array<string,mixed>>
 */
function rivetRmmUiClockMap(\mysqli $mysqli, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
    if ($ids === []) {
        return [];
    }
    try {
        $res = mysqli_query($mysqli, 'SELECT device_id, clock_skew_s, clock_skew_at, clock_offset_s, last_reject_reason, last_reject_at FROM endpoint_agent_devices WHERE device_id IN (' . implode(',', $ids) . ')');
    } catch (\Throwable) {
        return [];
    }
    $out = [];
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $c = \RivetCore\Rmm\Read\RmmReadModel::clockOf($r);
        if ($c !== null) {
            $out[(int) $r['device_id']] = $c;
        }
    }

    return $out;
}

use RivetCore\Rmm\Authz\RmmAbility;

// ------------------------------------------------------------------ constants and tiny formatters

/**
 * Display bands, warn/crit percent. One array so the gauges, the fleet pills and the device table agree (design 5.2); the disk pair matches
 * the shipped disk check. Phase 3 replaces them with the device's resolved thresholds.
 *
 * @return array<string,array{0:int,1:int}>
 */
function rivetRmmUiBands(): array
{
    return ['cpu' => [80, 95], 'mem' => [80, 95], 'disk' => [80, 90], 'battery' => [20, 10]];
}

/** ok | warn | crit | off for a percent reading and a [warn, crit] pair. Battery is inverted by the caller (low is bad). */
function rivetRmmUiBand(?float $v, array $b): string
{
    if ($v === null) {
        return 'off';
    }

    return $v >= $b[1] ? 'crit' : ($v >= $b[0] ? 'warn' : 'ok');
}

/** @return array{0:string,1:string} Bootstrap colour name and Font Awesome icon for a state kind. */
function rivetRmmUiKind(string $kind): array
{
    return ['ok' => ['success', 'fa-check-circle'], 'warn' => ['warning', 'fa-exclamation-triangle'], 'crit' => ['danger', 'fa-times-circle'],
        'off' => ['secondary', 'fa-minus-circle'], 'info' => ['info', 'fa-info-circle']][$kind] ?? ['secondary', 'fa-minus-circle'];
}

/** A status pill: always an icon AND a word, never colour alone. */
function rivetRmmUiPill(string $kind, string $text, string $extraClass = ''): string
{
    [$col, $icon] = rivetRmmUiKind($kind);

    return '<span class="badge text-bg-' . $col . ($extraClass !== '' ? ' ' . nullable_htmlentities($extraClass) : '') . '"><i class="fas ' . $icon . ' me-1" aria-hidden="true"></i>'
        . nullable_htmlentities($text) . '</span>';
}

/** "42 s", "5 min", "3 h 10 m", "2 d 4 h". */
function rivetRmmUiDuration(?int $s): string
{
    if ($s === null) {
        return 'unknown';
    }
    $s = max(0, $s);
    $d = intdiv($s, 86400);
    $h = intdiv($s % 86400, 3600);
    $m = intdiv($s % 3600, 60);

    return $d > 0 ? "$d d $h h" : ($h > 0 ? "$h h $m m" : ($m > 0 ? "$m min" : "$s s"));
}

function rivetRmmUiAgo(?int $s): string
{
    return $s === null ? 'never' : ($s < 90 ? max(0, $s) . ' s ago' : rivetRmmUiDuration($s) . ' ago');
}

/** Seconds between an ISO or SQL UTC timestamp (or, with $local, an application-local one) and now, or null. */
function rivetRmmUiAgeOf(?string $utc, ?int $now = null, bool $local = false): ?int
{
    if ($utc === null || $utc === '') {
        return null;
    }
    // $local: the edition's own tables (rmm_alerts, rmm_remote_sessions) store the application's local time; the endpoint_agent_* tables store UTC.
    $t = strtotime($local || str_contains($utc, 'T') || str_ends_with($utc, 'Z') ? $utc : $utc . ' UTC');

    return $t === false ? null : max(0, ($now ?? time()) - $t);
}

/** A <time> element: relative text, the absolute company-local time on hover and for assistive technology. */
function rivetRmmUiTime(?string $iso, ?int $now = null, bool $local = false): string
{
    if ($iso === null || $iso === '') {
        return '<span class="text-muted">never</span>';
    }
    $abs = rivetRmmTime($iso, !$local, true, 'Y-m-d H:i:s', $iso);

    return '<time datetime="' . nullable_htmlentities($iso) . '" title="' . nullable_htmlentities($abs) . '">' . nullable_htmlentities(rivetRmmUiAgo(rivetRmmUiAgeOf($iso, $now, $local))) . '</time>';
}

function rivetRmmUiBytes(?float $b): string
{
    if ($b === null) {
        return 'no data';
    }
    $u = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
    $i = 0;
    while ($b >= 1024 && $i < 5) {
        $b /= 1024;
        $i++;
    }

    return ($i === 0 ? (string) (int) $b : rtrim(rtrim(number_format($b, 1, '.', ''), '0'), '.')) . ' ' . $u[$i];
}

/** Bits per second as Mbit/s, or "no data". */
function rivetRmmUiMbit($bps): string
{
    return is_numeric($bps) ? rtrim(rtrim(number_format((float) $bps / 1000000, 2, '.', ''), '0'), '.') . ' Mbit/s' : 'no data';
}

function rivetRmmUiNum($v): ?float
{
    return is_numeric($v) ? (float) $v : null;
}

/** A thin progress bar with the band colour. */
function rivetRmmUiBar(?float $pct, string $kind, int $h = 6, string $label = ''): string
{
    $col = rivetRmmUiKind($kind)[0];
    $p = $pct === null ? 0 : max(1, min(100, $pct));

    return '<div class="progress" style="height:' . $h . 'px" role="progressbar" aria-valuenow="' . (int) round($pct ?? 0) . '" aria-valuemin="0" aria-valuemax="100"'
        . ($label !== '' ? ' aria-label="' . nullable_htmlentities($label) . '"' : '') . '><div class="progress-bar bg-' . $col . '" style="width:' . $p . '%"></div></div>';
}

/** 270 degree gauge as inline SVG (no JavaScript). The ticks mark the warn and crit edges; the label carries name, value and band. */
function rivetRmmUiGaugeSvg(string $label, ?float $v, int $warn, int $crit, string $band): string
{
    $txt = ['ok' => 'OK', 'warn' => 'Warning', 'crit' => 'Critical', 'off' => 'No data'][$band] ?? 'No data';
    $col = ['ok' => 'var(--tblr-success)', 'warn' => 'var(--tblr-warning)', 'crit' => 'var(--tblr-danger)', 'off' => 'var(--if-muted)'][$band] ?? 'var(--if-muted)';
    $polar = static fn (float $deg, float $r): array => [56 + $r * cos(deg2rad($deg)), 52 + $r * sin(deg2rad($deg))];
    $arc = static function (float $a0, float $a1) use ($polar): string {
        [$x0, $y0] = $polar($a0, 40);
        [$x1, $y1] = $polar($a1, 40);

        return sprintf('M%.2f %.2f A40 40 0 %d 1 %.2f %.2f', $x0, $y0, ($a1 - $a0) > 180 ? 1 : 0, $x1, $y1);
    };
    $ticks = '';
    foreach (array_unique([$warn, $crit]) as $edge) {
        [$x0, $y0] = $polar(135 + 270 * $edge / 100, 33);
        [$x1, $y1] = $polar(135 + 270 * $edge / 100, 47);
        $ticks .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="var(--if-ink)" stroke-width="1.5"/>', $x0, $y0, $x1, $y1);
    }
    $aria = $label . ' ' . ($v === null ? 'no data' : (int) round($v) . ' percent, ' . $txt);
    $o = '<svg viewBox="0 0 112 96" width="112" height="96" role="img" aria-label="' . nullable_htmlentities($aria) . '" class="rmm-gauge"><path d="' . $arc(135, 405)
        . '" fill="none" stroke="var(--if-border-strong)" stroke-width="9" stroke-linecap="round"' . ($v === null ? ' stroke-dasharray="3 6"' : '') . '/>';
    if ($v !== null) {
        $o .= '<path d="' . $arc(135, max(135.5, 135 + 270 * max(0, min(100, $v)) / 100)) . '" fill="none" stroke="' . $col . '" stroke-width="9" stroke-linecap="round"/>' . $ticks;
        $o .= '<text x="56" y="54" text-anchor="middle" style="fill:var(--if-ink);font-size:24px;font-weight:600">' . (int) round($v) . '</text>'
            . '<text x="56" y="67" text-anchor="middle" style="fill:var(--if-muted);font-size:10px">percent</text>';
    } else {
        $o .= '<text x="56" y="56" text-anchor="middle" style="fill:var(--if-muted);font-size:13px">no data</text>';
    }

    return $o . '</svg>';
}

/** windows | linux | other, from the device's os column, falling back to the OS version text. */
function rivetRmmUiPlatform(array $dev): string
{
    $os = strtolower((string) ($dev['os'] ?? ''));
    $ver = strtolower((string) ($dev['os_version'] ?? ''));
    if ($os === 'windows' || ($os === '' && str_contains($ver, 'windows'))) {
        return 'windows';
    }
    if ($os === 'linux' || (!in_array($os, ['windows', 'linux'], true) && preg_match('/linux|ubuntu|debian|fedora|centos|rhel|red hat|suse|alma|rocky/', $ver) === 1)) {
        return 'linux';
    }

    return 'other';
}

/** Alert severity text to the page's three kinds. */
function rivetRmmUiSeverity(?string $sev): string
{
    $s = strtolower((string) $sev);

    return preg_match('/crit|error|high|fail|severe|alert|emerg/', $s) === 1 ? 'crit' : 'warn';
}

/** Checks that get a history trend on the device page (the rest show none); two statements each. */
/** How many checks get a trend (the page shows placeholders for these and agent/rmm_check_trends.php fills them). */
const RIVET_RMM_UI_TREND_MAX = 20;
/** Rows of the Software tab's current list per page, and entries of its change log. */
const RIVET_RMM_UI_SOFTWARE_PER_PAGE = 50;
const RIVET_RMM_UI_SOFTWARE_HISTORY = 30;

/**
 * Turn RmmReadModel::checkHistory() into what the trend renderer needs: the status segments of the window as fractions (a status holds from its
 * point until the next one, the last until now), the availability, the number of status changes and the newest points first.
 *
 * @param array<string,mixed> $h checkHistory()
 * @return array{segments:list<array{status:string,from:float,to:float}>,availability:?float,changes:int,points:list<array{at:string,status:string,detail:string}>,hours:int}
 */
function rivetRmmUiTrend(array $h, ?int $now = null): array
{
    $now ??= time();
    $hours = max(1, (int) ($h['hours'] ?? 24));
    $start = $now - $hours * 3600;
    $points = array_values((array) ($h['points'] ?? []));
    $span = $hours * 3600;
    // Parse every time once (it was twice, and a check with 200 recorded points made this a large part of the asset page), and join neighbouring
    // points of the same status into one segment: the drawing is identical, there are just far fewer rectangles.
    $ts = [];
    foreach ($points as $i => $p) {
        $ts[$i] = strtotime((string) $p['at']) ?: null;
    }
    $segments = [];
    $last = -1;
    foreach ($points as $i => $p) {
        $from = max($start, $ts[$i] ?? $start);
        $to = isset($points[$i + 1]) ? ($ts[$i + 1] ?? $now) : $now;
        $to = min($now, max($from, $to));
        if ($to > $from) {
            $st = in_array($p['status'], ['ok', 'warn', 'fail'], true) ? (string) $p['status'] : 'unknown';
            if ($last >= 0 && $segments[$last]['status'] === $st && abs($segments[$last]['to'] - ($from - $start) / $span) < 1e-9) {
                $segments[$last]['to'] = ($to - $start) / $span;
            } else {
                $segments[] = ['status' => $st, 'from' => ($from - $start) / $span, 'to' => ($to - $start) / $span];
                $last++;
            }
        }
    }

    return ['segments' => $segments, 'availability' => $h['availability_pct'] ?? null, 'changes' => (int) ($h['changes'] ?? 0), 'points' => array_slice(array_reverse($points), 0, 12), 'hours' => $hours];
}

/** Charts drawn per device: at most this many disks (the busiest-first order is the reader's), so a server with forty volumes stays readable. */
const RIVET_RMM_UI_PERF_MAX_DISKS = 4;
const RIVET_RMM_UI_PERF_HOURS = 24;

/**
 * The Performance section's data: one chart per metric family with hourly points (average and maximum of the hour) from the module's metric reader.
 * Everything is read through RmmMetricReaderInterface (Core's DatabaseMetricSink); nothing here touches the tables. `charts` is empty when no
 * history has been recorded yet (a new install, or a device that has not reported since the history was switched on).
 *
 * @return array{hours:int,retention_days:int,charts:list<array{id:string,title:string,unit:string,series:list<array{label:string,points:list<array{t:int,avg:float,max:float}>}>}>}|null null when the reader failed
 */
function rivetRmmUiPerformance(\mysqli $mysqli, int $assetId, int $now): ?array
{
    try {
        $reader = rivetRmmMetricReader($mysqli);
        $since = new \DateTimeImmutable('@' . ($now - RIVET_RMM_UI_PERF_HOURS * 3600));
        $until = new \DateTimeImmutable('@' . ($now + 3600));
        $points = static function (string $key, ?string $inst) use ($reader, $assetId, $since, $until): array {
            $out = [];
            foreach ($reader->series($assetId, $key, $inst, $since, $until) as $p) {
                $out[] = ['t' => $p['at']->getTimestamp(), 'avg' => round($p['avg'], 2), 'max' => round($p['max'], 2)];
            }

            return $out;
        };
        $charts = [];
        $add = static function (string $id, string $title, string $unit, array $series) use (&$charts): void {
            $series = array_values(array_filter($series, static fn ($s) => $s['points'] !== []));
            if ($series !== []) {
                $charts[] = ['id' => $id, 'title' => $title, 'unit' => $unit, 'series' => $series];
            }
        };
        $add('cpu', 'CPU', 'percent', [['label' => 'CPU', 'points' => $points('cpu.utilization', null)]]);
        $add('memory', 'Memory', 'percent', [['label' => 'Memory', 'points' => $points('memory.utilization', null)]]);
        $disks = [];
        foreach ($reader->latest($assetId, ['disk.utilization']) as $l) {
            $disks[] = (string) ($l['instance'] ?? '');
        }
        $disks = array_slice(array_values(array_unique($disks)), 0, RIVET_RMM_UI_PERF_MAX_DISKS);
        $ds = [];
        foreach ($disks as $inst) {
            $ds[] = ['label' => $inst === '' ? 'Disk' : 'Disk ' . $inst, 'points' => $points('disk.utilization', $inst === '' ? null : $inst)];
        }
        $add('disk', 'Disk used', 'percent', $ds);
        $add('network', 'Network', 'bytes_per_s', [
            ['label' => 'Receive', 'points' => $points('network.rx_bytes_per_s', 'total')],
            ['label' => 'Send', 'points' => $points('network.tx_bytes_per_s', 'total')],
        ]);

        return ['hours' => RIVET_RMM_UI_PERF_HOURS, 'retention_days' => \RivetCore\Rmm\Support\DatabaseMetricSink::DEFAULT_RETENTION_DAYS, 'charts' => $charts];
    } catch (\Throwable $e) {
        error_log('RMM performance history unavailable: ' . $e->getMessage());

        return null;
    }
}

// ------------------------------------------------------------------ the asset page's RMM panel

/**
 * What the device reported about its MeshCentral agent (RivetCore 1.0.0-rc.12; Core adds `mesh_agent` to a device's detail only once the device has reported one), as the
 * pages show it. Null when it never reported one (nothing is rendered for those devices). The node id is for administrators only, like the mapping form it belongs to.
 *
 * `needs_approval` (RivetCore 1.0.0-rc.31, review F1): the device reported a node nobody has approved, so Core did NOT map it; an administrator checks it in MeshCentral
 * and maps it. Core stores that state at the device's report and only rewrites it at the next report, so right after an administrator mapped exactly the reported node
 * it still reads `needs_approval`. `$mappedNode` (the device's current mapping, `mesh.node_id` of Core's device detail) settles that: the reported node already being
 * the mapping is shown as `mapped`, the state Core itself records at the next report. Any other unknown value is dropped (shown as "not mapped", as Core asks).
 *
 * @param array<string,mixed>|null $ma
 * @return array{installed:bool,version:?string,node_id:string,error:?string,map_state:?string,conflict_device_id:?int,first_installed_at:?string,reported_at:?string}|null
 */
function rivetRmmUiMeshAgent(?array $ma, bool $admin, ?string $mappedNode = null): ?array
{
    if ($ma === null) {
        return null;
    }
    $state = isset($ma['map_state']) && in_array($ma['map_state'], ['mapped', 'conflict', 'kept_manual', 'needs_approval'], true) ? (string) $ma['map_state'] : null;
    if ($state === 'needs_approval' && $mappedNode !== null && $mappedNode !== '' && $mappedNode === (string) ($ma['node_id'] ?? '')) {
        $state = 'mapped';
    }

    return ['installed' => !empty($ma['installed']), 'version' => isset($ma['version']) && $ma['version'] !== '' ? (string) $ma['version'] : null,
        'node_id' => $admin ? (string) ($ma['node_id'] ?? '') : '', 'error' => isset($ma['error']) && $ma['error'] !== '' ? (string) $ma['error'] : null, 'map_state' => $state,
        'conflict_device_id' => isset($ma['conflict_device_id']) ? (int) $ma['conflict_device_id'] : null, 'first_installed_at' => $ma['first_installed_at'] ?? null, 'reported_at' => $ma['reported_at'] ?? null];
}

/**
 * Whether a pushed MeshCentral agent install can be offered for a device (RivetCore 1.0.0-rc.16: `mesh_install` in the device detail, present only while Mesh is enabled with an
 * https address and a device group). `agent_supports` is whether the device's agent announced `job:mesh_install`; older agents must be updated first. Null: offer nothing.
 *
 * @param array<string,mixed>|null $mi
 * @return array{available:bool,agent_supports:bool,installed:bool}|null
 */
function rivetRmmUiMeshInstall(?array $mi): ?array
{
    if ($mi === null || empty($mi['available'])) {
        return null;
    }

    return ['available' => true, 'agent_supports' => !empty($mi['agent_supports']), 'installed' => !empty($mi['installed'])];
}

/**
 * The RMM device behind an asset, as a view-model, or null. Null means "render nothing": the module is off (answered from the state file with
 * no query), the asset has no agent device, the user may not view devices, or the device is outside the user's clients (the same answer for
 * "missing" and "not yours").
 *
 * @param int|null $deviceId the device id when the caller already knows it (from the asset_rmm_links row); looked up otherwise
 * @param array{swq?:string,swp?:int,swr?:mixed} $query the Software tab's search text, page and "show removed" flag (the page's GET parameters)
 * @return array<string,mixed>|null
 */
function rivetRmmUiPanel(\mysqli $mysqli, int $assetId, int $userId, ?int $deviceId = null, ?int $now = null, array $query = []): ?array
{
    if ($userId <= 0 || $assetId <= 0 || !rivetRmmEnabled($mysqli)) {
        return null;
    }
    $now ??= time();
    $rmm = rivetRmmModule($mysqli);
    if ($deviceId === null || $deviceId <= 0) {
        $deviceId = rivetRmmUiDeviceIdForAsset($mysqli, $assetId);
        if ($deviceId === null) {
            return null;
        }
    }
    $dev = $rmm->technician()->visibleDevice($userId, $deviceId);
    if ($dev === null || ((int) ($dev['asset_id'] ?? 0) !== $assetId && (int) ($dev['asset_id'] ?? 0) !== 0)) {
        return null;   // a link row that points at another asset's device is not shown
    }
    $client = (int) $dev['client_id'];
    $authz = $rmm->authorizer();
    $perm = [
        'view' => true,
        'run_saved' => $authz->allowed($userId, RmmAbility::JOB_RUN_SAVED, $client),
        'reboot' => $authz->allowed($userId, RmmAbility::JOB_REBOOT, $client),
        'run_script' => $authz->allowed($userId, RmmAbility::JOB_RUN_SCRIPT, $client),
        'remote' => $authz->allowed($userId, RmmAbility::REMOTE_LAUNCH, $client),
        'admin' => $authz->allowed($userId, RmmAbility::ADMIN, $client),
        'manage' => $authz->allowed($userId, RmmAbility::DEVICE_MANAGE, $client),   // tags
    ];
    $read = $rmm->readModel();
    $view = $read->deviceView($deviceId, false, 15);
    if ($view === null) {
        return null;
    }
    $view['jobs'] = array_slice((array) ($view['jobs'] ?? []), 0, 15);
    $cfg = $rmm->settings()->get();
    $platform = rivetRmmUiPlatform($dev);
    $st = $view['status_info'];
    $state = (string) $st['state'];
    $offline = $state === 'offline' || $state === 'stale';
    $met = is_array($view['metrics'] ?? null) ? $view['metrics'] : [];
    $inv = is_array($view['inventory'] ?? null) ? $view['inventory'] : [];
    $bands = rivetRmmUiBands();

    // ---- alerts (the edition's rmm_alerts rows of this device)
    $integrationId = (int) ($cfg['integration_id'] ?? 0);
    $alerts = ['open' => [], 'recent' => []];
    $a = mysqli_query($mysqli, 'SELECT id, severity, status, message, created_at, resolved_at, acknowledged_at, ticket_id FROM rmm_alerts WHERE asset_id = ' . $assetId
        . ' AND integration_id = ' . $integrationId . " AND status <> 'resolved' ORDER BY created_at DESC LIMIT 20");
    while ($a && ($r = mysqli_fetch_assoc($a))) {
        $r['kind'] = rivetRmmUiSeverity($r['severity']);
        $alerts['open'][] = $r;
    }
    $a = mysqli_query($mysqli, 'SELECT id, severity, status, message, created_at, resolved_at, ticket_id FROM rmm_alerts WHERE asset_id = ' . $assetId
        . ' AND integration_id = ' . $integrationId . " AND status = 'resolved' ORDER BY resolved_at DESC LIMIT 5");
    while ($a && ($r = mysqli_fetch_assoc($a))) {
        $r['kind'] = rivetRmmUiSeverity($r['severity']);
        $alerts['recent'][] = $r;
    }
    $openCrit = false;
    foreach ($alerts['open'] as $r) {
        $openCrit = $openCrit || $r['kind'] === 'crit';
    }

    // ---- remote sessions
    $sessions = [];
    $meshConfigured = (int) ($cfg['mesh_enabled'] ?? 0) === 1 && (string) ($cfg['mesh_url'] ?? '') !== '' && !empty($cfg['mesh_login_key_enc']);
    // RivetCore 1.0.0-rc.28 "device header view-model": the Core-side decision table for the split Remote button (state/views/primary/hint/
    // can_map_manually), @api, built exactly for this integration point - not reproduced locally. 'server' hints Windows Server Core (no desktop) vs a
    // Linux/other "server" chassis for the terminal-first choice; DeviceTypes::isServer() already classifies the edition's own asset type for this device.
    $headerRemote = $rmm->remoteActions()->headerRemote(rivetRmmPrincipal($userId, ''), $deviceId, ['server' => stripos((string) ($dev['os_version'] ?? ''), 'server') !== false]);
    $remoteHeader = $headerRemote->ok ? $headerRemote->data : ['state' => 'disabled', 'views' => [], 'primary' => null, 'hint' => '', 'can_map_manually' => false];
    // Pure (no query): built once here and read twice below (chips, volumes) without asking Core for it again.
    $headerVm = $rmm->readModel()->header($view);
    if ($perm['remote']) {
        $s = mysqli_query($mysqli, 'SELECT s.created_at, s.source_ip, s.connection_type, u.user_name FROM rmm_remote_sessions s LEFT JOIN users u ON u.user_id = s.user_id WHERE s.asset_id = '
            . $assetId . ' ORDER BY s.created_at DESC LIMIT 5');
        while ($s && ($r = mysqli_fetch_assoc($s))) {
            $sessions[] = $r;
        }
    }

    // ---- saved scripts for the run dialog (PowerShell only: Linux has no script jobs in Phase 0)
    $saved = [];
    if ($perm['run_saved'] && $platform === 'windows') {
        $s = mysqli_query($mysqli, "SELECT id, name FROM rmm_scripts WHERE enabled = 1 AND script_type = 'powershell' AND script_body IS NOT NULL AND script_body <> '' ORDER BY name LIMIT 300");
        while ($s && ($r = mysqli_fetch_assoc($s))) {
            $saved[] = $r;
        }
    }

    // ---- what the "Run script" dialog can offer (RivetMSP 26.10.22): the Core script library, the legacy saved scripts above, free-form text and scripts synced from a vendor RMM
    $run = rivetRmmUiRunChoices($mysqli, $assetId, $userId, $platform, $perm, $dev, $state);

    // ---- gauges (a reading the agent could not take stays null)
    $gauges = [];
    $cpu = rivetRmmUiNum($met['cpu_pct'] ?? null);
    $gauges[] = ['id' => 'cpu', 'label' => 'CPU', 'value' => $cpu, 'band' => rivetRmmUiBand($cpu, $bands['cpu']), 'warn' => $bands['cpu'][0], 'crit' => $bands['cpu'][1],
        'caption' => trim((string) ($inv['cpu']['model'] ?? '')) !== '' ? (string) $inv['cpu']['model'] . (!empty($inv['cpu']['cores']) ? ' (' . (int) $inv['cpu']['cores'] . ' cores)' : '') : 'processor load'];
    $mem = rivetRmmUiNum($met['mem_pct'] ?? null);
    $gauges[] = ['id' => 'mem', 'label' => 'Memory', 'value' => $mem, 'band' => rivetRmmUiBand($mem, $bands['mem']), 'warn' => $bands['mem'][0], 'crit' => $bands['mem'][1],
        'caption' => isset($inv['memory_total_bytes']) && is_numeric($inv['memory_total_bytes']) ? rivetRmmUiBytes((float) $inv['memory_total_bytes']) . ' installed' : 'memory in use'];
    $volSizes = [];
    foreach ((array) ($inv['disks'] ?? []) as $d) {
        if (is_array($d) && isset($d['mount'])) {
            $volSizes[(string) $d['mount']] = $d;
        }
    }
    $disks = [];
    foreach ((array) ($met['disk'] ?? []) as $d) {
        if (!is_array($d) || !isset($d['mount'])) {
            continue;
        }
        $u = rivetRmmUiNum($d['used_pct'] ?? null);
        $size = $volSizes[(string) $d['mount']] ?? [];
        $cap = isset($size['total_bytes'], $size['free_bytes']) && is_numeric($size['total_bytes']) && is_numeric($size['free_bytes'])
            ? rivetRmmUiBytes((float) $size['free_bytes']) . ' free of ' . rivetRmmUiBytes((float) $size['total_bytes']) : 'used space';
        $disks[] = ['id' => 'disk:' . $d['mount'], 'label' => 'Disk ' . $d['mount'], 'value' => $u, 'band' => rivetRmmUiBand($u, $bands['disk']), 'warn' => $bands['disk'][0],
            'crit' => $bands['disk'][1], 'caption' => $cap];
    }
    // Battery appears only when the agent reports it (Phase 0 agents do not; the key is read so a later agent shows it without a page change).
    $battery = rivetRmmUiNum($met['battery_pct'] ?? null);
    $batteryGauge = null;
    if ($battery !== null) {
        $b = $bands['battery'];
        $bk = $battery <= $b[1] ? 'crit' : ($battery <= $b[0] ? 'warn' : 'ok');
        $batteryGauge = ['id' => 'battery', 'label' => 'Battery', 'value' => $battery, 'band' => $bk, 'warn' => 100 - $b[0], 'crit' => 100 - $b[1], 'caption' => 'charge remaining', 'inverted' => true];
    }

    // ---- checks
    $checks = [];
    $counts = ['fail' => 0, 'warn' => 0, 'ok' => 0, 'unknown' => 0];
    $checkTypes = [];
    foreach ($rmm->settings()->checks() as $def) {
        if (isset($def['key'], $def['type'])) {
            $checkTypes[(string) $def['key']] = (string) $def['type'];
        }
    }
    foreach ((array) ($view['checks'] ?? []) as $c) {
        $c += ['last_changed_at' => null, 'alert_id' => null];
        $status = in_array($c['status'], ['ok', 'warn', 'fail', 'unknown'], true) ? $c['status'] : 'unknown';
        $c['shown_status'] = $offline ? 'unknown' : $status;
        $c['type'] = str_replace('_', ' ', $checkTypes[(string) $c['key']] ?? 'check');
        $counts[$c['shown_status']]++;
        $checks[] = $c;
    }

    // ---- per-check history (RivetCore 1.0.0-rc.9): a 24 hour trend per check, from the ring the evaluator keeps. Off (no column, no query) when the retention is 0.
    // The trends are NOT read here: up to RIVET_RMM_UI_TREND_MAX history reads plus the segment maths were most of the page's build time, and the Checks tab
    // is rarely the first thing looked at. The cell is a placeholder that js/rmm_panel.js fills from agent/rmm_check_trends.php when the card becomes visible.
    $historyDays = (int) ($rmm->settings()->limits()['check_history_days'] ?? 0);
    $trendHours = max(1, min(24, $historyDays * 24));
    $trends = [];
    $trendKeys = [];
    if ($historyDays > 0 && $state !== 'never') {
        foreach (array_slice($checks, 0, RIVET_RMM_UI_TREND_MAX) as $c) {
            $trendKeys[(string) $c['key']] = true;
        }
    }

    // ---- tags and groups (membership display); tag names for the autocomplete only for a role that may change tags
    $tags = $read->deviceTags($deviceId);
    $groups = $read->deviceGroups($deviceId);
    $tagSuggestions = [];
    if ($perm['manage']) {
        $have = array_flip(array_map(static fn (array $t): string => mb_strtolower((string) $t['name']), $tags));
        foreach ($read->tags($authz->visibleClientIds($userId)) as $t) {
            if (!isset($have[mb_strtolower((string) $t['name'])])) {
                $tagSuggestions[] = (string) $t['name'];
            }
            if (count($tagSuggestions) >= 200) {
                break;
            }
        }
    }

    // ---- software inventory (the Software tab): behind the inventory_software switch, so with it off nothing here asks the database anything
    $software = null;
    if ($rmm->featureOn('inventory_software')) {
        $swq = trim(mb_substr((string) ($query['swq'] ?? ''), 0, 100));
        $swp = max(1, (int) ($query['swp'] ?? 1));
        $removed = !empty($query['swr']);
        $per = RIVET_RMM_UI_SOFTWARE_PER_PAGE;
        $list = $read->softwareFor($deviceId, ['q' => $swq, 'limit' => $per, 'offset' => ($swp - 1) * $per, 'include_removed' => $removed]);
        $software = ['state' => $read->softwareState($deviceId), 'q' => $swq, 'page' => $swp, 'per_page' => $per, 'pages' => max(1, (int) ceil($list['total'] / $per)),
            'show_removed' => $removed, 'items' => $list['items'], 'total' => $list['total'],
            'history' => $read->softwareHistory($deviceId, $swq !== '' ? $swq : null, RIVET_RMM_UI_SOFTWARE_HISTORY, 0)];
    }

    // ---- network: the current rate against the 24 hour peak from the metrics subsystem
    $netPeak = $state === 'never' ? null : $read->networkPeak($deviceId, 24);
    // ---- performance history (RivetMSP keeps it in the database through Core's DatabaseMetricSink): CPU, memory, disk and network over the last 24 hours
    $perf = $state === 'never' || $assetId <= 0 ? null : rivetRmmUiPerformance($mysqli, $assetId, $now);

    // ---- state of the strip
    $pending = $dev['link_state'] === 'pending_approval';
    $kind = $state === 'online' ? ($openCrit ? 'crit' : 'ok') : ($state === 'offline' ? 'crit' : 'off');
    $label = $state === 'never' ? 'Waiting for first check-in' : ($state === 'online' ? ($openCrit ? 'Online with critical alerts' : 'Online')
        : ($state === 'offline' ? 'Offline' : 'Not seen for days'));

    $clockNotice = rivetRmmUiClockNotice(is_array($view['clock'] ?? null) ? $view['clock'] : null, $platform);
    $banners = [];
    if ($clockNotice !== null && $clockNotice['text'] !== '') {
        $banners[] = ['kind' => 'warn', 'text' => $clockNotice['text']];
    }
    if ($clockNotice !== null && $clockNotice['reject'] !== null) {
        $banners[] = ['kind' => 'warn', 'text' => 'The last check-in was refused: ' . $clockNotice['reject'] . ($state === 'never' ? ' No check-in has been accepted yet.' : '')];
    }
    if ($dev['revoked_at'] !== null) {
        $banners[] = ['kind' => 'crit', 'text' => 'This device was revoked. It can no longer check in or receive jobs.' . ($dev['revoked_reason'] ? ' Reason: ' . $dev['revoked_reason'] : '')];
    } elseif ($dev['retired_at'] !== null) {
        $banners[] = ['kind' => 'off', 'text' => 'This device was retired. It no longer checks in or receives jobs.'];
    }
    if ($pending) {
        $banners[] = ['kind' => 'warn', 'text' => 'This device is waiting for approval. ' . ($view['match_reason_text'] ?? '') . ' Jobs and remote sessions stay off until an administrator approves it.'];
    }
    if ($state === 'offline') {
        $banners[] = ['kind' => 'off', 'text' => 'This device is offline. Last check-in ' . rivetRmmUiAgo($st['age_s']) . '. Jobs you queue now are delivered when it returns, until they expire. Gauges show the last reading, dimmed.'];
    } elseif ($state === 'stale') {
        $banners[] = ['kind' => 'off', 'text' => 'This device has been quiet for ' . rivetRmmUiDuration($st['age_s']) . '. Consider retiring it if it is gone.'];
    }
    // The module is known to be on here (the gate above), so the sub-switches come from the settings row the module already holds: no further statement.
    $featureSwitches = $rmm->settings()->features();
    $usable = $dev['revoked_at'] === null && $dev['retired_at'] === null && $dev['link_state'] === 'linked';

    // the custom name lives on the device's link row (asset_rmm_links.tactical_agent_id = 'rivetit:<device id>'); a missing column (DB 2.6.147 not applied) reads as no name
    $nameLink = ['id' => 0, 'display_name' => ''];
    $nlr = mysqli_query($mysqli, "SELECT id, display_name FROM asset_rmm_links WHERE asset_id = $assetId AND tactical_agent_id = 'rivetit:" . $deviceId . "' ORDER BY id DESC LIMIT 1");
    if ($nlr && ($nlrow = mysqli_fetch_assoc($nlr))) {
        $nameLink = ['id' => (int) $nlrow['id'], 'display_name' => trim((string) $nlrow['display_name'])];
    }

    return [
        'device_id' => $deviceId,
        'asset_id' => $assetId,
        'client_id' => $client,
        'user_id' => $userId,
        // RMM Phase 2 and 3 sub-switches (RivetCore 1.0.0-rc.10), from the module's state file: the asset page shows the Policy and Alerting tabs only for these
        'features' => ['policies' => !empty($featureSwitches['policies']), 'scripts' => !empty($featureSwitches['scripts']), 'alerting' => !empty($featureSwitches['alerting']),
            // RMM Phase 4 (RivetCore 1.0.0-rc.20): the asset page shows the Patches tab only for this
            'patching' => !empty($featureSwitches['patching']),
            // RMM Phase 5 (RivetCore 1.0.0-rc.21): the asset page shows the Deployment tab only for this
            'software_deploy' => !empty($featureSwitches['software_deploy'])],
        'hostname' => (string) $dev['hostname'],
        'display_name' => $nameLink['display_name'],   // the technician's custom name (asset_rmm_links, DB 2.6.147), '' when none
        'name_link_id' => $nameLink['id'],
        'can_name' => $nameLink['id'] > 0 && lookupUserPermission('module_rmm') >= 2,
        'platform' => $platform,
        'os_label' => (string) ($dev['os_version'] ?? ''),
        'arch' => (string) ($dev['arch'] ?? ''),
        'agent_version' => (string) ($dev['agent_version'] ?? ''),
        'ring' => (string) ($dev['ring'] ?? ''),
        'link_state' => (string) $dev['link_state'],
        'pending_approval' => $pending,
        'revoked' => $dev['revoked_at'] !== null,
        'retired' => $dev['retired_at'] !== null,
        'usable' => $usable,
        'state' => $state,
        'offline' => $offline,
        'strip' => ['kind' => $kind, 'label' => $label],
        'age_s' => $st['age_s'],
        'last_checkin_at' => $st['last_checkin_at'],
        'last_collected_at' => $view['last_collected_at'] ?? null,
        'last_inventory_at' => $view['last_inventory_at'] ?? null,
        'offline_since' => $st['offline_since'],
        'uptime_s' => $view['uptime_s'] ?? null,
        'pending_reboot' => $view['pending_reboot'] ?? null,
        'logged_in_user' => (string) ($view['logged_in_user'] ?? ''),
        'expected_interval_s' => (int) ($cfg['check_in_interval_s'] ?? 300),
        'offline_after_s' => (int) ($cfg['offline_after_s'] ?? 900),
        'perm' => $perm,
        'gauges' => array_merge([$gauges[0], $gauges[1]], $disks, $batteryGauge === null ? [] : [$batteryGauge]),
        'net' => ['rx_bps' => rivetRmmUiNum($met['net_rx_bps'] ?? null), 'tx_bps' => rivetRmmUiNum($met['net_tx_bps'] ?? null)],
        'net_peak' => $netPeak,
        'perf' => $perf,
        'tags' => $tags,
        'groups' => $groups,
        'tag_suggestions' => $tagSuggestions,
        'software' => $software,
        'trends' => $trends,
        'trend_keys' => $trendKeys,   // checks whose trend the page loads after first paint
        'check_history_on' => $historyDays > 0 && $state !== 'never',
        'trend_hours' => $trendHours,
        'checks' => $checks,
        'check_counts' => $counts,
        'alerts' => $alerts,
        'inventory' => $inv,
        'jobs' => (array) ($view['jobs'] ?? []),
        'mesh' => ['mapped' => !empty($view['mesh']['mapped']), 'source' => $view['mesh']['source'] ?? null, 'node_id' => $perm['admin'] ? ($view['mesh']['node_id'] ?? '') : '',
            'configured' => $meshConfigured, 'header' => $remoteHeader],
        'mesh_agent' => rivetRmmUiMeshAgent(is_array($view['mesh_agent'] ?? null) ? $view['mesh_agent'] : null, (bool) $perm['admin'], isset($view['mesh']['node_id']) ? (string) $view['mesh']['node_id'] : null),
        // RivetCore 1.0.0-rc.16: present in Core's device detail only while the pushed Mesh install is available (Mesh enabled, https address, device group); null otherwise.
        'mesh_install' => rivetRmmUiMeshInstall(is_array($view['mesh_install'] ?? null) ? $view['mesh_install'] : null),
        // RivetCore 1.0.0-rc.27: present only for a device whose enrollment token asked "also install the MeshCentral agent (after the device is approved)"; null otherwise.
        // {state: waiting_approval|waiting|queued|installing|installed|failed|skipped, label: "Mesh agent: ..."} - label is already the exact device-page sentence.
        'mesh_after_approval' => is_array($view['mesh_after_approval'] ?? null) ? $view['mesh_after_approval'] : null,
        // RivetCore 1.0.0-rc.28 "device header view-model": at most four chips (cpu, ram, disk, uptime) and the full volume list for the "+N more" modal,
        // built from the SAME $view detail() already fetched above - no extra query (DeviceHeader::build() is pure). Replaces the old per-volume gauge chips.
        'header_chips' => $headerVm['chips'],
        'header_volumes' => $headerVm['volumes'],
        'remote_sessions' => $sessions,
        'saved_scripts' => $saved,
        'run' => $run,
        'banners' => $banners,
        'clock' => $clockNotice,
        'match_reason_text' => (string) ($view['match_reason_text'] ?? ''),
        'update_state' => $view['update_state'] ?? null,
        'offered_release' => $view['offered_release'] ?? null,
        'coexistence_policy' => (string) ($cfg['coexistence_policy'] ?? ''),
    ];
}

/** The viewer's level (0 to 3) on the edition's legacy `module_rmm_scripts` grant (the Scripts synced from a vendor RMM). An administrator role is 3. */
function rivetRmmUiLegacyScriptsLevel(\mysqli $mysqli, int $userId): int
{
    $r = mysqli_query($mysqli, 'SELECT r.role_is_admin AS adm, (SELECT MAX(p.user_role_permission_level) FROM user_role_permissions p JOIN modules m ON m.module_id = p.module_id '
        . "WHERE m.module_name = 'module_rmm_scripts' AND p.user_role_id = r.role_id) AS lvl FROM users u JOIN user_roles r ON r.role_id = u.user_role_id WHERE u.user_id = " . $userId . ' LIMIT 1');
    $row = $r ? mysqli_fetch_assoc($r) : null;

    return $row === null || $row === false ? 0 : ((int) $row['adm'] === 1 ? 3 : (int) ($row['lvl'] ?? 0));
}

/**
 * What the "Run script" dialog of the asset page can offer for this device and viewer, so the button, its reason and the dialog agree:
 *   library    the RivetCore script library (null while the module or the `scripts` switch is off, the viewer may not run saved scripts or the device cannot take jobs)
 *   free_form  the free-form text job Core supports for this platform and the viewer's grant: 'powershell' (Windows), 'shell' (Linux, bash) or null
 *   synced     scripts synced from a vendor RMM that can run through that RMM for this asset (the asset has a link to it), or null
 *
 * @param array<string,bool> $perm
 * @param array<string,mixed> $dev
 * @return array{library:?array<string,mixed>,free_form:?string,synced:?array<string,mixed>}
 */
function rivetRmmUiRunChoices(\mysqli $mysqli, int $assetId, int $userId, string $platform, array $perm, array $dev, string $state): array
{
    $out = ['library' => null, 'free_form' => null, 'synced' => null];
    $usable = ($dev['revoked_at'] ?? null) === null && ($dev['retired_at'] ?? null) === null && ($dev['link_state'] ?? '') === 'linked';
    $type = ['windows' => 'powershell', 'linux' => 'shell'][$platform] ?? null;
    if ($type !== null && $perm['run_script']) {
        $def = \RivetCore\Rmm\Job\JobTypeRegistry::withDefaults()->get($type);
        if ($def !== null && in_array($platform, $def->platforms, true)) {
            $out['free_form'] = $type;
        }
    }
    if ($perm['run_saved'] && $usable && $state !== 'never' && function_exists('rivetRmmScrDeviceChoices')) {
        $out['library'] = rivetRmmScrDeviceChoices($mysqli, $userId, (string) ($GLOBALS['session_name'] ?? ''), $perm, $platform);
    }
    if ($usable && $state !== 'never') {
        $l = mysqli_query($mysqli, 'SELECT arl.id, arl.integration_id, i.name, i.type FROM asset_rmm_links arl LEFT JOIN rmm_integrations i ON i.id = arl.integration_id WHERE arl.asset_id = ' . $assetId
            . " AND arl.tactical_agent_id <> '' AND arl.tactical_agent_id NOT LIKE 'rivetit:%' ORDER BY arl.id DESC LIMIT 1");
        $link = $l ? mysqli_fetch_assoc($l) : null;
        if ($link && rivetRmmUiLegacyScriptsLevel($mysqli, $userId) >= 2) {   // (the grant is read only for an asset that has such a link)
            $integration = (int) $link['integration_id'];
            $items = [];
            $q = mysqli_query($mysqli, 'SELECT id, name, category FROM rmm_scripts WHERE enabled = 1 AND tactical_script_id > 0 AND rmm_integration_id IN (0, ' . $integration . ') ORDER BY category, name LIMIT 300');
            while ($q && ($r = mysqli_fetch_assoc($q))) {
                $items[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'category' => (string) $r['category']];
            }
            if ($items !== []) {
                $names = ['tactical_rmm' => 'Tactical RMM', 'level' => 'Level.io', 'action1' => 'Action1', 'sophos_central' => 'Sophos Central'];
                $out['synced'] = ['link_id' => (int) $link['id'], 'provider' => (string) ($link['name'] ?? '') !== '' ? (string) $link['name'] : ($names[(string) ($link['type'] ?? '')] ?? 'RMM'), 'items' => $items];
            }
        }
    }

    return $out;
}

/** The agent device linked to an asset through asset_rmm_links (the link row carries "rivetit:<device id>"), or null. */
function rivetRmmUiDeviceIdForAsset(\mysqli $mysqli, int $assetId): ?int
{
    $r = mysqli_query($mysqli, "SELECT tactical_agent_id FROM asset_rmm_links WHERE asset_id = $assetId AND tactical_agent_id LIKE 'rivetit:%' ORDER BY id DESC LIMIT 1");
    $row = $r ? mysqli_fetch_assoc($r) : null;
    if (!$row || preg_match('/^rivetit:(\d+)$/', (string) $row['tactical_agent_id'], $m) !== 1) {
        return null;
    }

    return (int) $m[1];
}

// ------------------------------------------------------------------ the fleet page

/**
 * Everything the fleet page shows, as one view-model, or null when the module is off or the user may not view devices.
 *
 * @param array{status?:string,q?:string,ring?:string,client_id?:int,tag?:string,group?:int,software?:string,osw?:string,osv?:string,page?:int,per_page?:int} $filters
 *        `tag`, `group` and `software` narrow the device list (RivetCore 1.0.0-rc.9); `osw` and `osv` (a software name and the oldest acceptable version)
 *        drive the "Outdated software" card and are not device filters
 * @return array<string,mixed>|null
 */
function rivetRmmUiFleet(\mysqli $mysqli, int $userId, array $filters = [], ?int $now = null): ?array
{
    if ($userId <= 0 || !rivetRmmEnabled($mysqli)) {
        return null;
    }
    $now ??= time();
    $rmm = rivetRmmModule($mysqli);
    $authz = $rmm->authorizer();
    if (!$authz->allowed($userId, RmmAbility::DEVICE_VIEW, 0)) {
        return null;
    }
    $visible = $authz->visibleClientIds($userId);
    $read = $rmm->readModel();
    $isAdmin = $authz->allowed($userId, RmmAbility::ADMIN, 0);
    $canManage = $authz->allowed($userId, RmmAbility::DEVICE_MANAGE, 0);

    $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 25)));
    $page = max(1, (int) ($filters['page'] ?? 1));
    $listFilters = [];
    foreach (['status', 'q', 'ring'] as $k) {
        if (isset($filters[$k]) && is_string($filters[$k]) && $filters[$k] !== '') {
            $listFilters[$k] = $filters[$k];
        }
    }
    if (!empty($filters['client_id'])) {
        $listFilters['client_id'] = (int) $filters['client_id'];
    }
    // Phase 1 filters. The software filter and the outdated-software card only exist while the inventory_software switch is on.
    $inventoryOn = $rmm->featureOn('inventory_software');
    if (isset($filters['tag']) && is_string($filters['tag']) && trim($filters['tag']) !== '') {
        $listFilters['tag'] = mb_substr(trim($filters['tag']), 0, 64);
    }
    if (!empty($filters['group']) && (int) $filters['group'] > 0) {
        $listFilters['group'] = (int) $filters['group'];
    }
    if ($inventoryOn && isset($filters['software']) && is_string($filters['software']) && trim($filters['software']) !== '') {
        $listFilters['software'] = mb_substr(trim($filters['software']), 0, 100);
    }
    $list = $read->listDevices($listFilters, $visible, $perPage, ($page - 1) * $perPage);
    // 26.10.38: the fleet badge "clock off": one statement for the page of devices
    $clockMap = rivetRmmUiClockMap($mysqli, array_map(static fn (array $d): int => (int) $d['device_id'], $list['items']));
    foreach ($list['items'] as $ci => $cd) {
        $list['items'][$ci]['clock'] = rivetRmmUiClockNotice($clockMap[(int) $cd['device_id']] ?? null, str_contains(strtolower((string) ($cd['os_version'] ?? '')), 'linux') ? 'linux' : 'windows');
    }
    $counts = $read->fleetCounts($visible);

    // Offline devices, oldest silence first within the page of ten.
    $offline = $read->listDevices(['status' => 'offline'], $visible, 10, 0)['items'];
    $stale = $read->listDevices(['status' => 'stale'], $visible, 5, 0)['items'];
    $approvals = $read->pendingApprovals($visible, 10);

    // Agent versions and rings. A scan of at most FLEET_SCAN devices; a larger fleet says so rather than pretending.
    $current = $read->currentBinaries();
    $byRing = ['pilot' => 0, 'stable' => 0];
    $byVersion = [];
    $outdated = [];
    $scanned = 0;
    $scanCap = 2000;
    for ($off = 0; $off < $scanCap; $off += 500) {
        $chunk = $read->listDevices([], $visible, 500, $off, true);
        foreach ($chunk['items'] as $d) {
            $scanned++;
            if ($d['revoked'] || $d['retired']) {
                continue;
            }
            $byRing[$d['ring']] = ($byRing[$d['ring']] ?? 0) + 1;
            $v = (string) $d['agent_version'];
            if ($v !== '') {
                $byVersion[$v] = ($byVersion[$v] ?? 0) + 1;
            }
            $target = rivetRmmUiTargetVersion($current, (string) ($d['arch'] ?? ''));
            if ($target !== null && $v !== '' && version_compare(ltrim($v, 'v'), ltrim($target, 'v'), '<')) {
                $outdated[] = $d + ['target_version' => $target];
            }
        }
        if (count($chunk['items']) < 500 || $off + 500 >= $chunk['total']) {
            break;
        }
    }
    ksort($byVersion);

    // Clients by id, in one query.
    $clientIds = [];
    foreach (array_merge($list['items'], $offline, $stale, $outdated) as $d) {
        $clientIds[(int) $d['client_id']] = true;
    }
    foreach ($approvals as $d) {
        $clientIds[(int) $d['client_id']] = true;
    }
    $clientNames = rivetRmmUiClientNames($mysqli, array_keys($clientIds));

    $failures = $read->recentFailedJobs(8, rivetRmmPrincipal($userId, ''));

    // Tags and groups for the filters; the outdated-software report when a name and a version were asked for.
    $tagList = $read->tags($visible);
    $groupList = $read->groups($visible);
    $outdatedSw = null;
    if ($inventoryOn) {
        $osw = mb_substr(trim((string) ($filters['osw'] ?? '')), 0, 100);
        $osv = mb_substr(trim((string) ($filters['osv'] ?? '')), 0, 64);
        $outdatedSw = ['name' => $osw, 'min_version' => $osv, 'asked' => $osw !== '' && $osv !== '', 'items' => [], 'limit' => 50];
        if ($outdatedSw['asked']) {
            $outdatedSw['items'] = $read->outdatedSoftware($osw, $osv, $visible, $outdatedSw['limit']);
            foreach ($outdatedSw['items'] as $r) {
                $clientIds[(int) $r['client_id']] = true;
            }
            $clientNames = rivetRmmUiClientNames($mysqli, array_keys($clientIds));
        }
    }

    $capacity = null;
    if ($isAdmin) {
        $redis = null;
        if (function_exists('rivetRedisGuardsOn')) {   // the Redis module switch; there is no function called redisEnabled()
            $redis = rivetRedisGuardsOn();
        }
        $capacity = $rmm->capacity()->build(['redis_available' => $redis]);
        $capacity['limits'] = $rmm->settings()->limits();   // rc.11 scale panel: the cache and herd settings in force (CapacityReport does not repeat them)
        $capacity['cache_shared'] = $rmm->cache()->shared();
    }

    return [
        'now' => $now,
        'counts' => $counts,
        'list' => $list,
        'page' => $page,
        'per_page' => $perPage,
        'pages' => max(1, (int) ceil($list['total'] / $perPage)),
        'filters' => $listFilters,
        'offline' => $offline,
        'stale' => $stale,
        'approvals' => $approvals,
        'outdated' => array_slice($outdated, 0, 15),
        'outdated_total' => count($outdated),
        'rings' => $byRing,
        'versions' => $byVersion,
        'scanned' => $scanned,
        'scan_partial' => $scanned >= $scanCap,
        'current_versions' => ['amd64' => $current['amd64']['version'] ?? null, 'arm64' => $current['arm64']['version'] ?? null],
        'failures' => $failures,
        'inventory_on' => $inventoryOn,
        'tag_list' => $tagList,
        'group_list' => $groupList,
        'outdated_sw' => $outdatedSw,
        'keep' => $outdatedSw !== null && $outdatedSw['asked'] ? ['osw' => $outdatedSw['name'], 'osv' => $outdatedSw['min_version']] : [],
        'client_names' => $clientNames,
        'open_alerts' => rivetRmmUiOpenAlertCount($mysqli, $rmm, $visible),
        'capacity' => $capacity,
        'perm' => ['admin' => $isAdmin, 'manage' => $canManage],
        'mesh_bulk' => rivetRmmUiMeshBulk($mysqli, $rmm, $authz, $userId, $visible, $tagList, $groupList),
    ];
}

/**
 * The current MSI template per architecture (RivetCore 1.0.0-rc.16, RmmReadModel::msiTemplates()): the version, or null when none is published and current for it. An MSI installer is
 * a copy of that template with the per-client payload appended, so without one the Format selector offers no MSI. amd64 only is BUILT by Core's `make msi`; an arm64 template built
 * elsewhere (WiX on Windows) is accepted, so arm64 is listed when one is there.
 *
 * @param list<array<string,mixed>> $templates RmmReadModel::msiTemplates()
 * @return array{amd64:?string,arm64:?string}
 */
function rivetRmmUiMsiCurrent(array $templates): array
{
    $out = ['amd64' => null, 'arm64' => null];
    foreach ($templates as $t) {
        $arch = (string) ($t['arch'] ?? '');
        if (array_key_exists($arch, $out) && $out[$arch] === null && !empty($t['active']) && !empty($t['is_current'])) {
            $out[$arch] = (string) $t['version'];
        }
    }

    return $out;
}

/**
 * Why the MSI format cannot be chosen for an architecture, in words, or null when it can.
 *
 * @param array{amd64:?string,arm64:?string} $msi
 */
function rivetRmmUiMsiReason(array $msi, string $arch): ?string
{
    if ($msi[$arch] !== null) {
        return null;
    }

    return $arch === 'arm64'
        ? 'No MSI template is published for ARM64. Core builds an x64 MSI only; an ARM64 PC uses the exe installer (or upload an ARM64 template built elsewhere under Administration > Endpoint agent > MSI templates).'
        : 'No MSI template is published for x64 yet. An administrator uploads it under Administration > Endpoint agent > MSI templates.';
}

/**
 * The "Install the MeshCentral agent on many devices" card of the fleet page (RivetCore 1.0.0-rc.16, `POST endpoint_devices/mesh/install`): the targets this user may pick, or null when
 * the card is not offered (the remote-tools switch is off, the user holds no remote-management ability, or MeshCentral install is not set up). Cosmetic: Core checks everything again
 * when the request arrives, per client.
 *
 * @param list<int>|null $visible
 * @param list<array<string,mixed>> $tagList
 * @param list<array<string,mixed>> $groupList
 * @return array{clients:list<array{id:int,name:string}>,tags:list<array{id:int,name:string,n:int}>,groups:list<array{id:int,name:string}>}|null
 */
function rivetRmmUiMeshBulk(\mysqli $mysqli, \RivetCore\Rmm\RmmModule $rmm, $authz, int $userId, ?array $visible, array $tagList, array $groupList): ?array
{
    if (!$rmm->featureOn(\RivetCore\Rmm\Remote\RemoteProtocol::FEATURE_REMOTE_TOOLS) || !$authz->allowed($userId, RmmAbility::REMOTE_MANAGE, 0)) {
        return null;
    }
    try {
        if ($rmm->meshAgents()->installRefusal() !== null) {
            return null;
        }
    } catch (\Throwable) {
        return null;
    }
    $where = 'client_archived_at IS NULL';
    if ($visible !== null) {
        $where .= $visible === [] ? ' AND 1 = 0' : ' AND client_id IN (' . implode(',', array_map('intval', $visible)) . ')';
    }
    $clients = [];
    $r = mysqli_query($mysqli, "SELECT client_id, client_name FROM clients WHERE $where ORDER BY client_name LIMIT 1000");
    while ($r && ($row = mysqli_fetch_assoc($r))) {
        $clients[] = ['id' => (int) $row['client_id'], 'name' => (string) $row['client_name']];
    }

    return [
        'clients' => $clients,
        'tags' => array_map(static fn (array $t): array => ['id' => (int) ($t['tag_id'] ?? 0), 'name' => (string) ($t['name'] ?? ''), 'n' => (int) ($t['device_count'] ?? 0)], $tagList),
        'groups' => array_map(static fn (array $g): array => ['id' => (int) ($g['group_id'] ?? 0), 'name' => (string) ($g['name'] ?? '')], $groupList),
    ];
}

/**
 * The version a device should be on: the hosted build for its architecture (the device's reported arch, "x86_64"/"aarch64" spellings included).
 * An architecture the agent did not report falls back to the amd64 build, or the arm64 one when only that is hosted.
 *
 * @param array{amd64:?array<string,mixed>,arm64:?array<string,mixed>} $current
 */
function rivetRmmUiTargetVersion(array $current, string $arch = ''): ?string
{
    $a = strtolower($arch);
    $key = in_array($a, ['arm64', 'aarch64'], true) ? 'arm64' : (in_array($a, ['amd64', 'x86_64', 'x64'], true) ? 'amd64' : '');
    foreach ($key !== '' ? [$key] : ['amd64', 'arm64'] as $k) {
        if (is_array($current[$k] ?? null) && !empty($current[$k]['version'])) {
            return (string) $current[$k]['version'];
        }
    }

    return null;
}

/**
 * @param list<int> $ids
 * @return array<int,string> client_id => name
 */
function rivetRmmUiClientNames(\mysqli $mysqli, array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0));
    if ($ids === []) {
        return [];
    }
    $out = [];
    $r = mysqli_query($mysqli, 'SELECT client_id, client_name FROM clients WHERE client_id IN (' . implode(',', $ids) . ')');
    while ($r && ($row = mysqli_fetch_assoc($r))) {
        $out[(int) $row['client_id']] = (string) $row['client_name'];
    }

    return $out;
}

/** Open (not resolved) agent alerts in the user's clients. */
function rivetRmmUiOpenAlertCount(\mysqli $mysqli, \RivetCore\Rmm\RmmModule $rmm, ?array $visible): int
{
    $integration = (int) ($rmm->settings()->get()['integration_id'] ?? 0);
    $scope = '';
    if ($visible !== null) {
        $scope = $visible === [] ? ' AND client_id IS NULL' : ' AND (client_id IS NULL OR client_id IN (' . implode(',', array_map('intval', $visible)) . '))';
    }
    $r = mysqli_query($mysqli, "SELECT COUNT(*) AS c FROM rmm_alerts WHERE integration_id = $integration AND status <> 'resolved'$scope");
    $row = $r ? mysqli_fetch_assoc($r) : null;

    return (int) ($row['c'] ?? 0);
}

// ------------------------------------------------------------------ the "Add device" installer flow

/**
 * View-model of the "Add device / Download installer" dialog (Agent Fleet page, the client page header). Null, having asked the database
 * NOTHING beyond the module state file, when the module is off; null too for a user who may neither administer the module nor manage
 * enrollment tokens (rmm.admin / rmm.token.manage). The download itself is authorized again, per client, by RivetCore RmmAdmin::downloadInstaller()
 * in agent/post/rmm_installer.php: hiding the button is cosmetic.
 *
 * @param int|null $onlyClientId a client page: the dialog offers just that client (no list is read)
 * @return array{clients:list<array{id:int,name:string}>,locations:array<int,list<array{id:int,name:string}>>,windows:array{amd64:?string,arm64:?string},
 *     service_problem:?string,max_ttl_h:int,can_publish:bool,selected:int,post_url:string,mesh:array{show:bool,ready:bool,refusal:?string,admin:bool}}|null
 */
function rivetRmmUiInstaller(\mysqli $mysqli, int $userId, ?int $onlyClientId = null, ?int $selectedClientId = null): ?array
{
    if ($userId <= 0 || !rivetRmmEnabled($mysqli)) {
        return null;
    }
    $rmm = rivetRmmModule($mysqli);
    $authz = $rmm->authorizer();
    if (!$authz->allowed($userId, RmmAbility::ADMIN, 0) && !$authz->allowed($userId, RmmAbility::TOKEN_MANAGE, 0)) {
        return null;
    }
    $read = $rmm->readModel();
    $cfg = $read->settingsSummary();
    $cur = $read->currentBinaries();
    $problem = null;
    if (empty($cfg['enabled'])) {
        $problem = 'The endpoint agent service is switched off.';
    } elseif (($cfg['service_base'] ?? null) === null) {
        $problem = 'The service URL is not an https:// address yet.';
    }

    $visible = $authz->visibleClientIds($userId);
    $where = 'client_archived_at IS NULL';
    if ($onlyClientId !== null) {
        $where .= ' AND client_id = ' . (int) $onlyClientId;
    }
    if ($visible !== null) {
        $where .= $visible === [] ? ' AND 1 = 0' : ' AND client_id IN (' . implode(',', array_map('intval', $visible)) . ')';
    }
    $clients = [];
    $r = mysqli_query($mysqli, "SELECT client_id, client_name FROM clients WHERE $where ORDER BY client_name LIMIT 1000");
    while ($r && ($row = mysqli_fetch_assoc($r))) {
        $clients[] = ['id' => (int) $row['client_id'], 'name' => (string) $row['client_name']];
    }
    $locations = [];
    if ($clients !== []) {
        $ids = implode(',', array_map(static fn (array $c): int => $c['id'], $clients));
        $r = mysqli_query($mysqli, "SELECT location_id, location_client_id, location_name FROM locations WHERE location_archived_at IS NULL AND location_client_id IN ($ids) ORDER BY location_primary DESC, location_name LIMIT 5000");
        while ($r && ($row = mysqli_fetch_assoc($r))) {
            $locations[(int) $row['location_client_id']][] = ['id' => (int) $row['location_id'], 'name' => (string) $row['location_name']];
        }
    }
    $selected = $selectedClientId ?? $onlyClientId ?? 0;

    return [
        'clients' => $clients,
        'locations' => $locations,
        'windows' => ['amd64' => $cur['amd64']['version'] ?? null, 'arm64' => $cur['arm64']['version'] ?? null],
        'msi' => rivetRmmUiMsiCurrent($read->msiTemplates(200)),   // RivetCore 1.0.0-rc.16: the MSI template new MSI installers are stamped from, per architecture
        'service_problem' => $problem,
        'max_ttl_h' => max(1, (int) ($cfg['enroll_max_ttl_h'] ?? 720)),
        'can_publish' => $authz->allowed($userId, RmmAbility::BINARY_PUBLISH, 0) || $authz->allowed($userId, RmmAbility::ADMIN, 0),
        'selected' => in_array($selected, array_column($clients, 'id'), true) ? $selected : 0,
        'post_url' => '/agent/post/rmm_installer.php',
        'mesh' => rivetRmmUiInstallerMesh($rmm, $authz->allowed($userId, RmmAbility::ADMIN, 0), $cfg),
    ];
}
