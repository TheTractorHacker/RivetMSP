<?php
// A technician limited to one client sees only that client's (and company-wide) KB categories, and no other client's change title on Problems.
// Real API, pages and pop-ups over a SCRATCH database. Run: bash tests/lib/with_scratch_db.sh php tests/msp_client_scope_lists.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''"); $m->query('SET FOREIGN_KEY_CHECKS=0');
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
$pw = 'Correct-Horse-9-Battery';
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
foreach (['module_kb', 'module_support', 'module_client'] as $name) {
    $row = $m->query("SELECT module_id FROM modules WHERE module_name = '$name'")->fetch_row();
    if (!$row) { $q("INSERT INTO modules SET module_name = '$name', module_description = ''"); $id = (int) $m->insert_id; } else { $id = (int) $row[0]; }
    $q("REPLACE INTO user_role_permissions SET user_role_id = 2, module_id = $id, user_role_permission_level = 3");
}
$q("UPDATE settings SET config_core_itsm_enabled = 1 WHERE company_id = 1");
if (!(int) $m->query('SELECT COUNT(*) FROM settings WHERE company_id = 1 AND config_core_itsm_enabled = 1')->fetch_row()[0]) { $q('REPLACE INTO settings (company_id, config_core_itsm_enabled) VALUES (1, 1)'); }
$lim = scratchMkUser($app, 'Lee', 'lee@scratch.test', $pw); $q("UPDATE users SET user_role_id = 2 WHERE user_id = $lim");
$q("INSERT INTO user_client_permissions SET user_id = $lim, client_id = 1");
$q("INSERT INTO clients SET client_id = 1, client_name = 'Alpha Co', client_created_at = NOW()");
$q("INSERT INTO clients SET client_id = 2, client_name = 'Bravo Co', client_created_at = NOW()");
foreach ([10 => ['ZZCatShared', 0], 11 => ['ZZCatAlpha', 1], 12 => ['ZZCatBravo', 2], 13 => ['ZZCatBravoInUse', 2]] as $id => [$n, $c]) {
    $q("INSERT INTO kb_categories SET kb_category_id = $id, kb_category_name = '$n', kb_category_client_id = $c, kb_category_parent_id = 0, kb_category_order = 0");
}
// a company-wide article that already sits in another client's category: editing it must not silently drop that choice
$q("INSERT INTO kb_articles SET kb_article_id = 5, kb_article_title = 'Shared article', kb_article_content = '', kb_article_content_raw = '', kb_article_client_id = 0, kb_article_category_id = 13");
foreach ([1 => 'ZZChangeAlpha', 2 => 'ZZChangeBravo'] as $c => $title) {
    $q("INSERT INTO changes SET change_id = $c, title = '$title', client_id = $c");
    $q("INSERT INTO problems SET problem_id = $c, title = 'Problem $c', description = 'x', change_problem_id = $c");
}

$raw = bin2hex(random_bytes(16)); $q("INSERT INTO api_tokens SET token_user_id = $lim, token_hash = '" . hash('sha256', $raw) . "'");
[$s, , $b] = scratchHttp($app, 'GET', '/api/v1/kb/categories', null, 'api', '127.0.0.1', ["Authorization: Bearer $raw"]);
$ok("API categories answers [$s]", $s === 200 && str_contains($b, 'ZZCatShared') && str_contains($b, 'ZZCatAlpha'));
$ok('API categories leaves out another client', !str_contains($b, 'ZZCatBravo'));

scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'lee@scratch.test', 'password' => $pw], 'web');
$web = function (string $path) use (&$app): array { [$s, , $b] = scratchHttp($app, 'GET', "/agent/$path", null, 'web'); return [$s, $b]; };
foreach (['kb_articles.php', 'modals/kb_article/kb_article_add.php', 'modals/kb_article/kb_article_import_docx.php', 'modals/kb_article/kb_article_import_pdf.php',
          'modals/kb_category/kb_category_add.php', 'modals/kb_category/kb_category_manage.php', 'modals/kb_category/kb_category_edit.php?id=11'] as $path) {
    [$s, $b] = $web($path);
    $ok("$path lists the shared category [$s]", $s === 200 && str_contains($b, 'ZZCatShared'));
    // the article list also heads a group with a visible article's own category (ZZCatBravoInUse here); only the pick lists are in question
    $ok("$path leaves out another client's categories", !preg_match($path === 'kb_articles.php' ? '/ZZCatBravo(?!InUse)/' : '/ZZCatBravo/', $b));
}
[$s, $b] = $web('modals/kb_article/kb_article_edit.php?id=5');
$ok("article edit keeps the article's current category and no other of that client [$s]", $s === 200 && str_contains($b, 'ZZCatBravoInUse') && !preg_match('/ZZCatBravo(?!InUse)/', $b));
[$s, $b] = $web('problems.php');
$ok("problems page shows its own client's change title [$s]", $s === 200 && str_contains($b, 'ZZChangeAlpha') && str_contains($b, 'Problem 2'));
$ok('problems page does not show another client\'s change title', !str_contains($b, 'ZZChangeBravo'));
echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
