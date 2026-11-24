<?php
// RT1121-R3: the previous release's db.sql from git history, for the upgrade-path tests. A tree without that history (an archive, a shallow
// clone) skips the test cleanly (exit 0, "SKIP") instead of failing on an empty string.
function rivetOldDbSql(string $sha): string
{
    $root = dirname(__DIR__, 2);
    $have = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' cat-file -t ' . escapeshellarg($sha) . ' 2>/dev/null'));
    $sql = $have === 'commit' ? (string) shell_exec('git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg($sha . ':db.sql') . ' 2>/dev/null') : '';
    if (strlen($sql) < 1000) {
        echo "SKIP: git history object $sha is not available in this tree\n";
        exit(0);
    }

    return $sql;
}
