<?php
// The shared data table (rmmxDataTable), the tab counts and the revision diff: markup, escaping, derived filter options, empty state. No database.
// Run: php tests/rmmx_data_table.php
require_once __DIR__ . '/../includes/rmm_ui_kit.php';
function nullable_htmlentities($v) { return htmlentities((string) $v, ENT_QUOTES, 'UTF-8'); }
require_once __DIR__ . '/../includes/security_ui.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };

$h = rmmxDataTable(['id' => 't1', 'label' => 'things', 'cols' => [['label' => 'Name', 'sort' => 'text'], ['label' => 'N', 'sort' => 'num', 'hide' => true]],
    'rows' => [['cells' => ['a<b', '2'], 'sort' => ['a', 2], 'filters' => ['state' => 'open'], 'detail' => '<p>full</p>', 'title' => 'T<1>'], ['cells' => ['c', '1'], 'filters' => ['state' => 'done']]],
    'filters' => [['key' => 'state', 'label' => 'State']]]);
$ok('table has an id, sortable headers with aria-sort, a search box', str_contains($h, 'id="t1"') && substr_count($h, 'aria-sort="none"') === 2 && str_contains($h, 'data-dt-search'));
$ok('filter options are derived from the rows', str_contains($h, '<option value="open">Open</option>') && str_contains($h, '<option value="done">Done</option>'));
$ok('row data is on the row; a row with a detail gets a template and a Details button, one without does not', str_contains($h, 'data-f-state="open"') && substr_count($h, '<template>') === 1 && substr_count($h, 'rmmx-dt-open"') === 1);
$ok('cells are caller-escaped HTML, titles are escaped', str_contains($h, 'data-title="T&lt;1&gt;"'));
$ok('hidden-on-phone columns carry the class on head and cells', substr_count($h, 'rmmx-hide-sm') === 3);
$ok('no rows: the empty state, not a table', !str_contains(rmmxDataTable(['id' => 'e', 'label' => 'x', 'cols' => [], 'rows' => [], 'empty_title' => 'Nothing here']), '<table') && str_contains(rmmxDataTable(['id' => 'e', 'label' => 'x', 'cols' => [], 'rows' => [], 'empty_title' => 'Nothing here']), 'Nothing here'));
$ok('toolbar can be switched off for small tables', str_contains(rmmxDataTable(['toolbar' => false, 'id' => 'q', 'label' => 'x', 'cols' => [['label' => 'A']], 'rows' => [['cells' => ['1']]]]), '<div hidden>'));
$tc = rmmxTabCounts(['/agent/security_findings.php' => 7, 'a</script>' => 1]);
$ok('tab counts are a JSON island that cannot close the script tag', str_contains($tc, '"security_findings.php":7') && substr_count($tc, '</script>') === 1);
$d = rivetSecLineDiff("a\nb\nc", "a\nB <x>\nc\nd");
$ok('revision diff marks added and removed lines and escapes them', str_contains($d, 'rmmx-diff-del">- b') && str_contains($d, 'rmmx-diff-add">+ B &lt;x&gt;') && str_contains($d, 'rmmx-diff-add">+ d') && !str_contains($d, '<x>'));
$ok('identical revisions say so', str_contains(rivetSecLineDiff("a\nb", "a\nb"), 'No change'));
$long = implode("\n", array_map(static fn (int $i): string => "line $i", range(1, 900)));
$d = rivetSecLineDiff($long, str_replace('line 850', 'line CHANGED', $long));
$ok('a change after line 400 is shown', str_contains($d, 'rmmx-diff-add">+ line CHANGED') && str_contains($d, 'rmmx-diff-del">- line 850') && str_contains($d, "line 900\n") && !str_contains($d, 'No change'));
$other = implode("\n", array_map(static fn (int $i): string => "other $i", range(1, 1200)));
$ok('very many lines are not split at all', str_contains(rivetSecLineDiff(str_repeat("\n", 500000), 'x'), 'too large to compare'));
$ok('a change too large to compare says so', str_contains(rivetSecLineDiff(str_replace('line', 'x', $long . "\n" . $long), $other), 'too large to compare'));
$ex = rivetSecExtraFields(['id' => 3, 'title' => 'skip', 'note' => '<i>x</i>', 'nested' => ['a'], 'none' => null], ['title']);
$ok('extra fields skip listed, nested and empty values and escape the rest', str_contains($ex, 'Note') && str_contains($ex, '&lt;i&gt;x&lt;/i&gt;') && !str_contains($ex, 'skip') && !str_contains($ex, 'Nested') && !str_contains($ex, 'None'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
