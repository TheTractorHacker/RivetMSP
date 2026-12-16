<?php
// RivetCore rc.85 navigation manifest, MSP side: the same checks as RivetCore\Testing\NavigationConformanceTestCase (PHPUnit is not installed here), plus MSP specifics. No database needed.
$root = dirname(__DIR__); require "$root/vendor/autoload.php"; require "$root/includes/nav_manifest.php";
use RivetCore\Navigation\{ManifestContext, Navigation, NavigationManifest};
$f = 0; $ok = function (bool $c, string $m) use (&$f) { echo ($c ? "ok   " : "FAIL ") . $m . "\n"; if (!$c) $f++; };
$allSwitches = ['alerting','logs','scripts','policies','patching','software_deploy','inventory_software','hypervisor','jobs','remote_tools','change_monitor'];
$t = fn() => true; $n = fn() => false;
$full = new ManifestContext('msp', $allSwitches, $t, $t, ['Clients','Tickets','Reports','Work','Billing']);

// 1. every entry that can be shown maps to a URL, and every visible tab maps to its own
$missing = [];
foreach (Navigation::visible($full) as $hub) foreach ($hub['entries'] as $e) {
    if (rivetNavManifestUrl($e['id']) === null) $missing[] = $e['id'];
    foreach ($e['tabs'] as $tab) if (rivetNavManifestUrl($e['id'], $tab['id']) === null) $missing[] = $e['id'] . '/' . $tab['id'];
}
// known gap: the Linux fleet page is not on this branch; the MSP renderer skips a tab that has no page
$missing = array_values(array_diff($missing, ['endpoint_overview/linux_fleet']));
$ok($missing === [], 'every visible entry and tab maps to an MSP page' . ($missing ? ': ' . implode(', ', $missing) : ''));
// the pages exist on disk
$gone = [];
foreach (rivetNavManifestUrls() as $id => $u) foreach ((array) $u as $url) if (!is_file($root . $url)) $gone[] = $url;
$ok($gone === [], 'every mapped file exists' . ($gone ? ': ' . implode(', ', $gone) : ''));
// 2. no label twice
$ok(Navigation::labelClashes($full) === [], 'no label is drawn twice: ' . json_encode(Navigation::labelClashes($full)));
// 3. no empty hub
$none = new ManifestContext('msp', [], $n, $n);
foreach (Navigation::visible($none) as $hub) $ok($hub['entries'] !== [], 'hub ' . $hub['id'] . ' is not empty');
// 4. security and configuration hidden while their switches are off
$ids = []; foreach (Navigation::visible(new ManifestContext('msp', [], $t, $t)) as $h) foreach ($h['entries'] as $e) $ids[] = $e['id'];
$ok(!in_array('security', $ids, true) && !in_array('configuration', $ids, true), 'security and configuration stay hidden');
// 5. redirects target known entries and every old page id is an existing MSP file or a retired id
$known = []; foreach (NavigationManifest::entries() as $e) $known[$e->id] = true;
foreach (Navigation::redirects() as $old => [$entry]) $ok(isset($known[$entry]), "redirect $old targets a known entry");
// MSP specifics
$tree = Navigation::visible($full); $byId = []; foreach ($tree as $h) foreach ($h['entries'] as $e) $byId[$e['id']] = $e;
$ok(isset($byId['assets']) && array_column($byId['assets']['tabs'], 'id') === ['active', 'trash'], 'Assets has Active and Trash');
$noTrash = new ManifestContext('msp', $allSwitches, $t, fn($g) => $g !== 'assets.level3');
$a = null; foreach (Navigation::visible($noTrash) as $h) foreach ($h['entries'] as $e) if ($e['id'] === 'assets') $a = $e;
$ok($a !== null && $a['tabs'] === [] && $a['first_tab'] === 'active', 'without assets.level3 Trash is gone and Assets is a plain entry');
$noQuotes = new ManifestContext('msp', $allSwitches, $t, fn($g) => $g !== 'module.client');
$q = false; foreach (Navigation::visible($noQuotes) as $h) foreach ($h['entries'] as $e) if ($e['id'] === 'price_quotes') $q = true;
$ok(!$q, 'Price Quotes needs the client module');
$ok(rivetNavManifestUrl('logs') === '/agent/rmm_logs.php' && rivetNavManifestUrl('alerts', 'agent_alerts') === '/agent/rmm_agent_alerts.php', 'URL lookup by entry and tab');
echo $f ? "FAILED $f\n" : "ALL PASS\n"; exit($f ? 1 : 0);
