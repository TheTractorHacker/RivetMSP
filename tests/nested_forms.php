<?php
// A form inside a form is not allowed by HTML: the browser drops one of them, so a button can submit the wrong form. Static scan of the page sources.
// Calls of helpers that print a whole form count as a form. Run: php tests/nested_forms.php [DIR]
$root = $argv[1] ?? dirname(__DIR__);
$helpers = 'rivetRmmAutoActionForm|rivetRmmUiDsActionForm|rivetRmmUiMeshMapForm|rivetRmmPatchActionForm|rivetAgentFeedPublishForm|rivetRmmAutoInstallScopeForm|rivetRmmSwRunForm';
$hits = 0;
$seen = 0;
$skip = static fn (SplFileInfo $f): bool => !($f->isDir() && in_array($f->getFilename(), ['vendor', 'tests', 'plugins', 'libs', 'node_modules', '.git'], true)) && !str_starts_with($f->getFilename(), '.scratch_app_');
foreach (new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), $skip)) as $file) {
    $path = (string) $file;
    if (!str_ends_with($path, '.php')) {
        continue;
    }
    $seen++;
    $source = '';
    foreach (token_get_all((string) file_get_contents($path)) as $t) {   // comments are blanked, line numbers kept
        $source .= is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? str_repeat("\n", substr_count($t[1], "\n")) : $t[1]) : $t;
    }
    preg_match_all('~<form\b|</form\s*>|(?<!function )\b(?:' . $helpers . ')\(~i', $source, $m, PREG_OFFSET_CAPTURE);
    $depth = 0;
    foreach ($m[0] as [$x, $at]) {
        $line = substr_count($source, "\n", 0, $at) + 1;
        if (stripos($x, '</form') === 0) {
            $depth = max(0, $depth - 1);
        } elseif ($x[0] === '<') {
            if (++$depth > 1) {
                echo "FAIL $path:$line a <form> inside a form\n";
                $hits++;
            }
        } elseif ($depth > 0) {
            echo "FAIL $path:$line $x inside a form\n";
            $hits++;
        }
    }
}
if ($seen < 10 && !isset($argv[1])) {
    echo "FAIL only $seen files scanned\n";
    $hits++;
}
echo $hits ? "FAILED $hits\n" : "ok   no nested forms in $seen files\nALL PASS\n";
exit($hits ? 1 : 0);
