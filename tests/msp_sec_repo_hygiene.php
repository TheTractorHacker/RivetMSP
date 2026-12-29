<?php
// Dependabot covers the nested plugins/ composer project, and the ui_kits mock-ups use example.com. Run: php tests/msp_sec_repo_hygiene.php
require __DIR__ . '/lib/ds_src.php';
ds_t('dependabot has a /plugins composer entry', preg_match('#package-ecosystem: "composer"\s*\n\s*directory: "/plugins"#', ds_src('.github/dependabot.yml')) === 1);
$files = array_merge(glob(__DIR__ . '/../ui_kits/*/*.{jsx,js,html,css}', GLOB_BRACE), [__DIR__ . '/../_ds_bundle.js']);
$bad = array_filter($files, fn ($f) => str_contains((string) file_get_contents($f), 'foleyit.com'));
ds_t('no foleyit.com address in the mock-ups: ' . implode(', ', array_map('basename', $bad)), !$bad && count($files) > 1);
ds_done();
