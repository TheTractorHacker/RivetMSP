<?php
// Round 5, TENANT lane: module-gating sweep. EVERY agent page that renders the layout (inc_all / inc_all_client / inc_client_overview_all /
// inc_all_reports) and is gated by a module must declare $page_required_module BEFORE that include, so a role without the module gets a real
// HTTP 403 before any layout output (not a 200 page with a denial rendered after the header). The test lists every page that lacks it.
// Run: php tests/msp_rt1121_r5_tenant_module_gating.php   (no database needed)
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };

// Pages that include the layout but are intentionally open to every staff role (no single module guards them), with the reason.
$open = [
    'agent/index.php'          => 'landing redirect',
    'agent/my_dashboard.php'   => 'own tasks/tickets, scoped per user',
    'agent/notifications.php'  => 'own notifications',
    'agent/client_overview.php' => 'inc_all_client.php enforces module_client itself; each card carries its own module SQL fragment',
    'agent/global_search.php'  => 'every section is gated per module inside the page (searchModuleDeny / lookupUserPermission)',
    'agent/reports/index.php'  => 'reports landing; inc_all_reports.php enforces module_reporting',
    'agent/reports/schedules.php' => 'module_reporting only (enforced before the layout)',
];
$layouts = '#(?:require_once|include_once|require|include)\s*\(?\s*["\'][^"\']*inc_(?:all|all_client|client_overview_all|all_reports)\.php["\']#';
$files = array_merge(glob("$root/agent/*.php"), glob("$root/agent/reports/*.php"));
$missing = []; $misordered = []; $checked = 0;
foreach ($files as $p) {
    $rel = substr($p, strlen($root) + 1);
    $s = (string) file_get_contents($p);
    if (!preg_match($layouts, $s, $m, PREG_OFFSET_CAPTURE)) { continue; }
    $checked++;
    $incAt = $m[0][1];
    $declAt = strpos($s, '$page_required_module');
    $hasEnforce = (bool) preg_match("/^enforceUserPermission\('module_\w+'/m", $s);
    if (isset($open[$rel])) { continue; }
    if ($declAt === false) {
        $missing[] = $rel . ($hasEnforce ? '' : '  (no module check at all)');
    } elseif ($declAt > $incAt) {
        $misordered[] = $rel;
    }
}
$ok("scanned $checked layout pages", $checked > 80);
$ok('every layout page declares $page_required_module (or is on the documented open list): missing = [' . implode(', ', $missing) . ']', $missing === []);
$ok('the declaration comes BEFORE the layout include: misordered = [' . implode(', ', $misordered) . ']', $misordered === []);
// the declared module must be the one the page enforces later (a copy/paste slip would gate on the wrong module)
$mismatch = [];
foreach ($files as $p) {
    $s = (string) file_get_contents($p);
    if (preg_match("/\\\$page_required_module\s*=\s*'(module_\w+)'/", $s, $d) && preg_match_all("/^enforceUserPermission\('(module_\w+)'/m", $s, $e)) {
        if (!in_array($d[1], $e[1], true)) { $mismatch[] = substr($p, strlen($root) + 1); }
    }
}
$ok('declared module matches the page\'s own enforceUserPermission: ' . implode(', ', $mismatch), $mismatch === []);
// the include files honour the declaration (and the optional level)
foreach (['agent/includes/inc_all.php', 'agent/includes/inc_all_client.php', 'agent/includes/inc_client_overview_all.php', 'agent/reports/includes/inc_all_reports.php'] as $inc) {
    $s = (string) file_get_contents("$root/$inc");
    $ok("$inc enforces \$page_required_module with the optional level", str_contains($s, 'enforceUserPermission($page_required_module, !empty($page_required_level)'));
}
// contacts pages without a client_id used to run NO module_client check
foreach (['agent/contacts.php', 'agent/contact_details.php'] as $pg) {
    $s = (string) file_get_contents("$root/$pg");
    $ok("$pg requires module_client even without client_id", preg_match("/^\\\$page_required_module = 'module_client';/m", $s) === 1 && strpos($s, '$page_required_module') < strpos($s, 'inc_client_overview_all'));
}
echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
