<?php
// List paging: every gap in the page links is filled (one missing page) or shown as "…". No database needed.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$fail = 0;

/** The page links filter_footer.php prints for $pages pages when on $current: numbers and "…". */
function links(int $pages, int $current): array
{
    $num_rows = [$pages * 10];
    $user_config_records_per_page = 10;
    $_SESSION = ['csrf_token' => 'x'];
    $_GET = ['page' => $current, 'q' => 'a'];
    ob_start();
    include __DIR__ . '/../includes/filter_footer.php';
    preg_match_all("~<li class='page-item[^']*'><(?:a|span) class='page-link'[^>]*>([^<]*)</~", ob_get_clean(), $m);

    return array_values(array_diff($m[1], ['Prev', 'Next']));
}

function check(string $name, array $got, string $want): void
{
    global $fail;
    $got = implode(' ', $got);
    if ($got === $want) {
        echo "ok   $name\n";
        return;
    }
    echo "FAIL $name: got [$got] want [$want]\n";
    $fail++;
}

check('one hidden page is shown, not skipped', links(8, 1), '1 2 3 4 5 6 7 8');
check('longer gap at the end', links(20, 1), '1 2 3 4 5 6 … 10 … 20');
check('gaps on both sides', links(30, 15), '1 … 10 … 13 14 15 16 17 18 19 20 … 30');
check('one hidden page on each side of a ten-page mark', links(20, 5), '1 2 3 4 5 6 7 8 9 10 … 20');
check('last page', links(8, 8), '1 2 3 4 5 6 7 8');
check('short list has no gap marks', links(3, 2), '1 2 3');

echo $fail === 0 ? "PASS\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
