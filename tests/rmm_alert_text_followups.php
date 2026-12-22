<?php
// Text that can echo what a computer or a tool sent is shown as text: the AI sentiment note and script-run error messages. No database. Run: php tests/rmm_alert_text_followups.php
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
require $root . '/includes/automation_functions.php';
$note = automationSentimentNote('Urgent', 'High', '<a href="https://x.example">fix</a><img src=https://x.example/p.png> R&D');
$ok('the sentiment reason is stored as text', !str_contains($note, '<') && str_contains($note, '&lt;a href="https://x.example"&gt;') && str_contains($note, 'R&amp;D'));
$ok('label, confidence and reason are all there', str_starts_with(automationSentimentNote('Neutral', null, ''), '🤖 AI Sentiment: Neutral') && str_contains($note, '(confidence: High)'));
foreach (['agent/includes/rmm_scripts_synced.php', 'agent/rmm_asset.php'] as $f) {
    $src = (string) file_get_contents("$root/$f");
    $ok("$f: no server error text goes into innerHTML as markup", preg_match('/innerHTML[^;\n]*(?<!esc\()\bd\.error\b/', $src) === 0);
}
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
