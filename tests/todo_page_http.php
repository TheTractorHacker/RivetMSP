<?php
// Personal to-do (RivetCore\Todo, rc.83) over real HTTP against a scratch app: switch off, private per owner, CSRF, role gate, full add/edit/star/done/reopen/delete/clear flow.
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/lib/scratch_app.php';
$f = 0; $ok = function (bool $c, string $m) use (&$f) { echo ($c ? "ok   " : "FAIL ") . $m . "\n"; if (!$c) $f++; };
$app = scratchAppStart(false);
$m = $app['db'];
// the Todo migration is applied by the Core catch-up (db.sql does not carry 0063 yet)
(new \RivetCore\Migration\MigrationRunner(new \RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($m), \RivetCore\Migration\CoreMigrations::all(), new \RivetCore\Support\SystemClock()))->run();
$m->query("INSERT INTO user_roles SET role_id=2, role_name='Administrator', role_is_admin=1, role_type=1 ON DUPLICATE KEY UPDATE role_is_admin=1, role_archived_at=NULL");
$m->query("INSERT INTO user_roles SET role_id=5, role_name='NoTickets', role_is_admin=0, role_type=1 ON DUPLICATE KEY UPDATE role_is_admin=0");
$m->query("ALTER TABLE settings ADD COLUMN IF NOT EXISTS config_core_todo_enabled tinyint(1) NOT NULL DEFAULT 0");
$a = scratchMkUser($app, 'Alice', 'alice@example.test', 'Pw-alice-12345!x', 1);
$b = scratchMkUser($app, 'Bob', 'bob@example.test', 'Pw-bob-1234567!x', 1);
$c = scratchMkUser($app, 'Cara', 'cara@example.test', 'Pw-cara-1234567!x', 1);
$m->query("UPDATE users SET user_role_id=5 WHERE user_id=$c");
$login = function (string $jar, string $email, string $pw) use (&$app) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw], $jar); };
$login('a', 'alice@example.test', 'Pw-alice-12345!x'); $login('b', 'bob@example.test', 'Pw-bob-1234567!x'); $login('c', 'cara@example.test', 'Pw-cara-1234567!x');
$tok = function (string $jar) use (&$app): string { [, , $h] = scratchHttp($app, 'GET', '/agent/todo.php', null, $jar); return preg_match('/name="csrf_token" value="([^"]+)"/', $h, $mm) ? $mm[1] : ''; };
$post = function (string $jar, array $d) use (&$app, $tok) { $d['csrf_token'] = $d['csrf_token'] ?? $tok($jar); return scratchHttp($app, 'POST', '/agent/post.php', $d, $jar, '127.0.0.1', ['Referer: ' . $app['base'] . '/agent/todo.php']); };

// switch off (default)
[$st, , $h] = scratchHttp($app, 'GET', '/agent/todo.php', null, 'a');
$ok($st === 200 && str_contains($h, 'is turned off'), 'switch off: the page says To-do is turned off');
$ok(!str_contains(scratchHttp($app, 'GET', '/agent/projects.php', null, 'a')[2], 'My to-do'), 'switch off: no nav entry');
$m->query("UPDATE settings SET config_core_todo_enabled=1");

// role gate
[$st] = scratchHttp($app, 'GET', '/agent/todo.php', null, 'c');
$ok($st === 403, "a role without Tickets gets 403 (got $st)");

// add
$ok(str_contains(scratchHttp($app, 'GET', '/agent/projects.php', null, 'a')[2], 'My to-do'), 'switch on: nav entry shown');
$post('a', ['todo_add' => 1, 'title' => 'Call <b>Dana</b> back', 'due_choice' => 'today', 'starred' => '1']);
$post('a', ['todo_add' => 1, 'title' => 'Order cables', 'due_choice' => '']);
$row = $m->query("SELECT * FROM todo_items WHERE owner_user_id=$a ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$ok(count($row) === 2 && $row[0]['starred'] == 1 && $row[0]['due_date'] !== null, 'two items stored for Alice, first starred with a date');
$ok($m->query("SELECT COUNT(*) FROM todo_items WHERE owner_user_id=$b")->fetch_row()[0] == 0, 'nothing stored for Bob');
$html = scratchHttp($app, 'GET', '/agent/todo.php', null, 'a')[2];
$ok(str_contains($html, 'Call &lt;b&gt;Dana&lt;/b&gt; back') && !str_contains($html, 'Call <b>Dana</b>'), 'title is HTML-escaped on output');
$ok(strpos($html, 'Call &lt;b&gt;') < strpos($html, 'Order cables'), 'starred item listed first');

// privacy: Bob cannot see or touch Alice's item
$id1 = (int) $row[0]['id'];
$ok(!str_contains(scratchHttp($app, 'GET', '/agent/todo.php', null, 'b')[2], 'Order cables'), "Bob's page does not show Alice's items");
$post('b', ['todo_delete' => 1, 'id' => $id1]); $post('b', ['todo_complete' => 1, 'id' => $id1]); $post('b', ['todo_update' => 1, 'id' => $id1, 'title' => 'hijack']);
$r = $m->query("SELECT title, completed_at, deleted_at FROM todo_items WHERE id=$id1")->fetch_assoc();
$ok($r['title'] !== 'hijack' && $r['completed_at'] === null && $r['deleted_at'] === null, "Bob's delete, complete and edit of Alice's item change nothing");

// CSRF
$before = $m->query("SELECT COUNT(*) FROM todo_items")->fetch_row()[0];
$post('a', ['todo_add' => 1, 'title' => 'no csrf', 'csrf_token' => 'wrong']);
$ok($m->query("SELECT COUNT(*) FROM todo_items")->fetch_row()[0] == $before, 'a wrong CSRF token adds nothing');

// edit, star off, done, reopen, delete, clear
$post('a', ['todo_update' => 1, 'id' => $id1, 'title' => 'Call Dana', 'notes' => 'about the VPN', 'due_date' => '']);
$r = $m->query("SELECT title, notes, due_date FROM todo_items WHERE id=$id1")->fetch_assoc();
$ok($r['title'] === 'Call Dana' && $r['notes'] === 'about the VPN' && $r['due_date'] === null, 'edit saves title, notes and clears the date');
$post('a', ['todo_star' => 1, 'id' => $id1, 'starred' => '0']);
$ok($m->query("SELECT starred FROM todo_items WHERE id=$id1")->fetch_row()[0] == 0, 'star off');
$post('a', ['todo_complete' => 1, 'id' => $id1]);
$ok($m->query("SELECT completed_at FROM todo_items WHERE id=$id1")->fetch_row()[0] !== null, 'done');
$ok(str_contains(scratchHttp($app, 'GET', '/agent/todo.php', null, 'a')[2], 'Done (1)'), 'Done section lists it');
$post('a', ['todo_reopen' => 1, 'id' => $id1]);
$ok($m->query("SELECT completed_at FROM todo_items WHERE id=$id1")->fetch_row()[0] === null, 'reopen');
$post('a', ['todo_complete' => 1, 'id' => $id1]); $post('a', ['todo_clear_done' => 1]);
$ok($m->query("SELECT deleted_at FROM todo_items WHERE id=$id1")->fetch_row()[0] !== null, 'clear done removes finished items');
$id2 = (int) $row[1]['id']; $post('a', ['todo_delete' => 1, 'id' => $id2]);
$ok($m->query("SELECT deleted_at FROM todo_items WHERE id=$id2")->fetch_row()[0] !== null, 'delete');

// ---- rc.84: priority, lists, subtasks, board, status, move, filters
$post('a', ['todo_add' => 1, 'title' => 'Patch the firewall', 'priority' => 'high', 'list' => 'Work', 'due_choice' => 'tomorrow']);
$post('a', ['todo_add' => 1, 'title' => 'Buy coffee', 'priority' => 'low', 'list' => 'Home']);
$post('a', ['todo_add' => 1, 'title' => 'Third thing']);
$by = fn (string $t) => $m->query("SELECT * FROM todo_items WHERE owner_user_id=$a AND title='" . $m->real_escape_string($t) . "' AND deleted_at IS NULL")->fetch_assoc();
$fw = $by('Patch the firewall'); $cf = $by('Buy coffee'); $th = $by('Third thing');
$ok((int) $fw['priority'] === 3 && $fw['list_name'] === 'Work' && $fw['status'] === 'todo', 'add stores priority, list and status todo');
$h = scratchHttp($app, 'GET', '/agent/todo.php', null, 'a')[2];
$ok(str_contains($h, 'High') && str_contains($h, 'Work') && str_contains($h, 'Home'), 'list view shows priority and list chips and the list filter');
$h = scratchHttp($app, 'GET', '/agent/todo.php?list=Work', null, 'a')[2];
$ok(str_contains($h, 'Patch the firewall') && !str_contains($h, 'Buy coffee'), 'list filter narrows the list');
$h = scratchHttp($app, 'GET', '/agent/todo.php?priority=low', null, 'a')[2];
$ok(str_contains($h, 'Buy coffee') && !str_contains($h, 'Patch the firewall'), 'priority filter narrows the list');
// subtasks
$post('a', ['todo_add' => 1, 'title' => 'Download the update', 'parent' => $fw['id']]); $post('a', ['todo_add' => 1, 'title' => 'Schedule the window', 'parent' => $fw['id']]);
$sub = $by('Download the update');
$ok((int) $sub['parent_id'] === (int) $fw['id'], 'subtask stored under its parent');
$h = scratchHttp($app, 'GET', '/agent/todo.php', null, 'a')[2];
$ok(str_contains($h, '0/2') && str_contains($h, 'Download the update'), 'parent shows 0/2 and its subtasks');
$post('a', ['todo_add' => 1, 'title' => 'sub of sub', 'parent' => $sub['id']]);
$ok($by('sub of sub') === null, 'a subtask of a subtask is refused');
$post('b', ['todo_add' => 1, 'title' => 'sneaky', 'parent' => $fw['id']]);
$ok($m->query("SELECT COUNT(*) FROM todo_items WHERE parent_id=" . (int) $fw['id'])->fetch_row()[0] == 2, "Bob cannot add a subtask under Alice's task");
$post('a', ['todo_complete' => 1, 'id' => $sub['id']]);
$h = scratchHttp($app, 'GET', '/agent/todo.php', null, 'a')[2];
$ok(str_contains($h, '1/2'), 'completing a subtask shows 1/2');
// board and status
$post('a', ['todo_status' => 1, 'id' => $cf['id'], 'status' => 'doing']);
$ok($by('Buy coffee')['status'] === 'doing', 'status todo -> doing');
$h = scratchHttp($app, 'GET', '/agent/todo.php?view=board', null, 'a')[2];
$posDoing = strpos($h, 'Doing <span'); $posCoffee = strpos($h, 'Buy coffee'); $posDone = strpos($h, 'Done <span');
$ok($posDoing !== false && $posCoffee > $posDoing && $posCoffee < $posDone && strpos($h, 'Patch the firewall') < $posDoing, 'board shows the item in the Doing column and the others in To do');
$post('b', ['todo_status' => 1, 'id' => $cf['id'], 'status' => 'done']);
$ok($by('Buy coffee')['status'] === 'doing', "Bob cannot move Alice's item");
$post('a', ['todo_move' => 1, 'id' => $th['id'], 'status' => 'todo', 'position' => 0]);
$order = array_column($m->query("SELECT title FROM todo_items WHERE owner_user_id=$a AND status='todo' AND parent_id IS NULL AND completed_at IS NULL AND deleted_at IS NULL ORDER BY position, id")->fetch_all(MYSQLI_ASSOC), 'title');
$ok($order[0] === 'Third thing', 'move puts the item first in its column');
$post('a', ['todo_status' => 1, 'id' => $fw['id'], 'status' => 'done']);
$ok($by('Schedule the window')['completed_at'] !== null && $by('Patch the firewall')['completed_at'] !== null, 'completing a task completes its open subtasks');
$post('a', ['todo_add' => 1, 'title' => 'late subtask', 'parent' => $fw['id']]);
$ok($by('late subtask') === null, 'no open subtask can be added under a done task');
$post('a', ['todo_delete' => 1, 'id' => $fw['id']]);
$ok($m->query("SELECT COUNT(*) FROM todo_items WHERE parent_id=" . (int) $fw['id'] . " AND deleted_at IS NULL")->fetch_row()[0] == 0, 'deleting a task deletes its subtasks');
$h = scratchHttp($app, 'GET', '/agent/todo.php?view=board', null, 'b')[2];
$ok(!str_contains($h, 'Third thing') && !str_contains($h, 'Buy coffee'), "Bob's board shows none of Alice's items");
$post('a', ['todo_update' => 1, 'id' => $th['id'], 'title' => 'Third thing', 'priority' => 'medium', 'list' => 'Work', 'due_date' => '', 'notes' => '']);
$r = $by('Third thing'); $ok((int) $r['priority'] === 2 && $r['list_name'] === 'Work', 'edit saves priority and list');

scratchAppStop($app);
echo $f ? "FAILED $f\n" : "ALL PASS\n"; exit($f ? 1 : 0);
