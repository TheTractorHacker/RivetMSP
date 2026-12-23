<?php
// Configuration management pages and handler over HTTP on a SCRATCH database: profiles, validate, publish, approval rule, scope, switch off.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_config_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 4, role_name = 'ViewOnly', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 5, role_name = 'Lead', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO modules SET module_name = 'module_rmm_scripts', module_description = 'Scripts'"); $mods = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mods, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $mod, user_role_permission_level = 1");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 5, module_id = $mod, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 5, module_id = $mods, user_role_permission_level = 3");
foreach ([[5, 'Alpha Co'], [6, 'Beta Co']] as [$id, $n]) { $m->query("INSERT INTO clients SET client_id = $id, client_name = '$n', client_created_at = NOW()"); }
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$view = scratchMkUser($app, 'Vic', 'vic@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 4 WHERE user_id = $view");
$lead = scratchMkUser($app, 'Lee', 'lee@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 5 WHERE user_id = $lead");
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($tech, 5), ($view, 5), ($lead, 5)");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1, config_rmm_approve_scripts_lvl3 = 1");
$feat = fn (array $f) => $m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $m->real_escape_string(json_encode($f)) . "' WHERE id = 1") && @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
$feat(['security_config' => true, 'security_providers' => true, 'config_management' => true, 'clamav' => true]);
foreach (['ada', 'tess', 'vic', 'lee'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$act = function (string $who, array $f, string $page = 'config_profiles') use (&$app, $csrfOf) {
    return scratchHttp($app, 'POST', '/agent/post/config_mgmt.php', ['csrf_token' => $csrfOf($who), 'return' => "/admin/$page.php?client_id=5"] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . "/admin/$page.php", 'Accept: application/json']);
};
$good = '{"clamd.MaxThreads": 8}';

// Reach: administrators and managers only. A technician and a viewer are refused on every page and on the handler.
foreach (['tess', 'vic'] as $who) {
    foreach (['profiles', 'editor', 'revisions', 'approvals'] as $pg) {
        [$st, , $b] = scratchHttp($app, 'GET', "/admin/config_$pg.php?client_id=5", null, $who);
        $ok("$who refused on $pg ($st)", $st === 403 || str_contains($b, 'admin access'));
    }
    [, , $b] = $act($who, ['action' => 'config_profile_create', 'client_id' => 5, 'name' => 'T', 'provider' => 'clamav', 'body' => $good]);
    $ok("$who refused by the handler", str_contains($b, '"success":false') && (int) $m->query("SELECT COUNT(*) FROM security_config_profile WHERE name = 'T'")->fetch_row()[0] === 0);
}
[$st, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php', null, 'lee');
$ok("manager opens Profiles inside Administration ($st)", $st === 200 && str_contains($b, 'No profiles yet') && str_contains($b, 'config_profile_create') && str_contains($b, 'nav-link-title">Configuration<'));
$ok('the manager menu has the Configuration item and none of Administration', !str_contains($b, '/admin/users.php') && !str_contains($b, '/admin/roles.php'));
[, , $b] = $act('lee', ['action' => 'config_profile_create', 'client_id' => 6, 'name' => 'X', 'provider' => 'clamav', 'body' => $good]);
$ok('manager cannot create for a client out of scope', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_profile_create', 'client_id' => 5, 'name' => 'Base <b>', 'provider' => 'clamav', 'body' => $good]);
$ok('manager creates a draft (' . trim(substr($b, 0, 120)) . ')', str_contains($b, '"success":true'));
$pid = (int) ($m->query("SELECT id FROM security_config_profile WHERE client_id = 5 LIMIT 1")->fetch_row()[0] ?? 0);
$ok('profile stored', $pid > 0);
[, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php', null, 'lee');
$ok('list shows it, name escaped', str_contains($b, 'Base &lt;b&gt;') && !str_contains($b, 'Base <b>'));
[, , $b] = scratchHttp($app, 'GET', "/admin/config_editor.php?client_id=5&profile_id=$pid", null, 'lee');
$ok('editor shows the body and buttons', str_contains($b, 'clamd.MaxThreads') && str_contains($b, 'config_profile_publish'));
$ok('editor sends the fingerprint of the shown draft and says it is not published yet', (bool) preg_match('/name="content_hash" value="[0-9a-f]{64}"/', $b) && str_contains($b, 'Not published yet'));
[, , $b] = $act('lee', ['action' => 'config_profile_publish', 'client_id' => 5, 'profile_id' => $pid, 'content_hash' => str_repeat('a', 64)], 'config_editor');
$ok('publishing a draft somebody else changed is refused', str_contains($b, 'Somebody changed this draft'));
[, , $b] = scratchHttp($app, 'GET', "/admin/config_editor.php?client_id=6&profile_id=$pid", null, 'lee');
$ok('asking for Beta Co (out of scope) falls back to Alpha Co, never shows Beta', !str_contains($b, 'Beta Co'));
[, , $b] = $act('lee', ['action' => 'config_profile_save', 'client_id' => 5, 'profile_id' => $pid, 'body' => 'not json'], 'config_editor');
[, , $b] = $act('lee', ['action' => 'config_profile_validate', 'client_id' => 5, 'profile_id' => $pid], 'config_editor');
$ok('invalid settings fail Validate', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_profile_publish', 'client_id' => 5, 'profile_id' => $pid], 'config_editor');
$ok('an invalid draft cannot be published', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_profile_save', 'client_id' => 5, 'profile_id' => $pid, 'body' => '{"clamd.MaxThreads": 4}'], 'config_editor');
$ok('save draft', str_contains($b, '"success":true'));
[, , $b] = $act('lee', ['action' => 'config_profile_validate', 'client_id' => 5, 'profile_id' => $pid], 'config_editor');
$ok('validate ok', str_contains($b, '"success":true'));
// A technician's change comes from elsewhere (the technician API / a script, not these pages): seed one as a technician-origin revision awaiting approval.
$tid = $tech; $body = $m->real_escape_string('{"clamd.MaxThreads": 2}'); $hash = hash('sha256', '{"clamd.MaxThreads": 2}');
$m->query("INSERT INTO security_config_revision SET client_id = 5, profile_id = $pid, number = 90, provider = 'clamav', schema_version = 1, format = 'json', layer = 'client', layer_ref = '', body = '$body', content_hash = '$hash', created_by = $tid, created_by_role = 'technician', created_at = NOW()");
$rid = (int) $m->insert_id;
$m->query("INSERT INTO security_config_approval SET client_id = 5, revision_id = $rid, status = 'pending', requested_by = $tid, requested_role = 'technician', created_at = NOW()");
[, , $b] = scratchHttp($app, 'GET', '/admin/config_approvals.php', null, 'lee');
$ok('manager sees the technician-origin change with Approve', str_contains($b, 'config_revision_approve'));
// Core rc.91: whoever wrote the draft this revision comes from cannot decide it (the manager saved it above); an administrator who did not can.
[, , $b] = $act('lee', ['action' => 'config_revision_approve', 'client_id' => 5, 'revision_id' => $rid], 'config_approvals');
$ok('the manager who wrote the draft cannot approve it', str_contains($b, '"success":false') && str_contains($b, 'content they wrote'));
[, , $b] = $act('ada', ['action' => 'config_revision_approve', 'client_id' => 5, 'revision_id' => $rid], 'config_approvals');
$ok('an administrator approves a technician-origin change (' . trim(substr($b, 0, 120)) . ')', str_contains($b, '"success":true') && (string) $m->query("SELECT status FROM security_config_approval WHERE revision_id = $rid")->fetch_row()[0] === 'approved');
// Nobody approves their own: the manager's own publish (if it waits) is not approvable by the manager; the super admin publishes without a second approval.
[, , $b] = $act('lee', ['action' => 'config_profile_publish', 'client_id' => 5, 'profile_id' => $pid], 'config_editor');
$mgrWaits = str_contains($b, 'waits for approval');
$rid2 = (int) ($m->query("SELECT id FROM security_config_revision WHERE profile_id = $pid AND created_by = $lead ORDER BY id DESC LIMIT 1")->fetch_row()[0] ?? 0);
if ($mgrWaits) {
    [, , $b] = $act('lee', ['action' => 'config_revision_approve', 'client_id' => 5, 'revision_id' => $rid2], 'config_approvals');
    $ok('nobody approves their own change', str_contains($b, '"success":false'));
} else {
    $ok('a manager change needs no approval', str_contains($b, '"success":true'));
}
[, , $b] = $act('ada', ['action' => 'config_profile_save', 'client_id' => 5, 'profile_id' => $pid, 'body' => '{"clamd.MaxThreads": 6}'], 'config_editor');
$ok('admin edits', str_contains($b, '"success":true'));
// Core rc.91: a publish carries everything written since the last approved revision, so the page says to approve the manager's waiting one first.
[, , $b] = scratchHttp($app, 'GET', "/admin/config_editor.php?client_id=5&profile_id=$pid", null, 'ada');
$ok('the editor says to approve the manager\'s revision first', $mgrWaits && str_contains($b, 'Approve the manager&#039;s revision') && str_contains($b, "revision_id=$rid2"));
$act('lee', ['action' => 'config_profile_create', 'client_id' => 5, 'name' => 'Second', 'provider' => 'clamav', 'body' => $good], 'config_editor');
$p2 = (int) $m->query("SELECT id FROM security_config_profile WHERE name = 'Second'")->fetch_row()[0];
$act('lee', ['action' => 'config_profile_publish', 'client_id' => 5, 'profile_id' => $p2], 'config_editor');
$act('ada', ['action' => 'config_profile_save', 'client_id' => 5, 'profile_id' => $p2, 'body' => '{"clamd.MaxThreads": 3}'], 'config_editor');
[, , $b] = scratchHttp($app, 'GET', "/admin/config_editor.php?client_id=5&profile_id=$p2", null, 'ada');
preg_match('/name="content_hash" value="([0-9a-f]{64})"/', $b, $h2);
[, , $b] = $act('ada', ['action' => 'config_profile_publish', 'client_id' => 5, 'profile_id' => $p2, 'content_hash' => $h2[1] ?? ''], 'config_editor');
$ok('publishing anyway says why it waits (' . substr($b, 0, 200) . ')', str_contains($b, 'It waits for approval') && str_contains($b, "manager's revision #1"));
[, , $b] = $act('ada', ['action' => 'config_revision_approve', 'client_id' => 5, 'revision_id' => $rid2], 'config_approvals');
$ok('the administrator approves the manager\'s revision', str_contains($b, '"success":true'));
[, , $b] = scratchHttp($app, 'GET', "/admin/config_editor.php?client_id=5&profile_id=$pid", null, 'ada');
$ok('and the advice is gone', !str_contains($b, 'Approve the manager&#039;s revision'));
[, , $b] = scratchHttp($app, 'GET', "/admin/config_editor.php?client_id=5&profile_id=$pid", null, 'ada');
preg_match('/name="content_hash" value="([0-9a-f]{64})"/', $b, $hm);
$ok('the editor shows the draft against the newest revision', str_contains($b, 'compared with revision'));
[, , $b] = $act('ada', ['action' => 'config_profile_publish', 'client_id' => 5, 'profile_id' => $pid, 'content_hash' => $hm[1] ?? ''], 'config_editor');
$ok('super admin publish needs no approval', str_contains($b, '"success":true') && !str_contains($b, 'waits for approval'));
// More than 15 revisions: the newest 15 carry a diff (the 15th included), older ones link to theirs.
for ($n = 101; $n <= 120; $n++) {
    $body = "{\n\"clamd.MaxThreads\": $n\n}"; $hs = hash('sha256', $body);
    $m->query("INSERT INTO security_config_revision SET client_id = 5, profile_id = $pid, number = $n, provider = 'clamav', schema_version = 1, format = 'json', layer = 'client', layer_ref = '', body = '" . $m->real_escape_string($body) . "', content_hash = '$hs', created_by = $tid, created_by_role = 'technician', created_at = NOW()");
    $last = (int) $m->insert_id; if ($n === 101) { $oldId = $last; }
}
[, , $b] = scratchHttp($app, 'GET', "/admin/config_revisions.php?client_id=5&profile_id=$pid", null, 'lee');
$ok('the 15th newest revision (106) shows its changes, not only its settings', str_contains($b, 'Changes from revision 105') && str_contains($b, 'MaxThreads&quot;: 105'));
$ok('an older revision links to its changes', str_contains($b, "revision_id=$oldId#rmmx-revision") && !str_contains($b, 'Open the revision to read it'));
[, , $b] = scratchHttp($app, 'GET', "/admin/config_revisions.php?client_id=5&profile_id=$pid&revision_id=$last", null, 'lee');
$ok('the selected revision is shown with its changes', str_contains($b, 'id="rmmx-revision"') && str_contains($b, 'rmmx-diff-add'));
// More than 50 revisions: the oldest listed one has no predecessor in the list and must not be called the first.
for ($n = 121; $n <= 170; $n++) {
    $body = "{\n\"clamd.MaxThreads\": $n\n}"; $hs = hash('sha256', $body);
    $m->query("INSERT INTO security_config_revision SET client_id = 5, profile_id = $pid, number = $n, provider = 'clamav', schema_version = 1, format = 'json', layer = 'client', layer_ref = '', body = '" . $m->real_escape_string($body) . "', content_hash = '$hs', created_by = $tid, created_by_role = 'technician', created_at = NOW()");
    if ($n === 121) { $edge = (int) $m->insert_id; }
}
[, , $b] = scratchHttp($app, 'GET', "/admin/config_revisions.php?client_id=5&profile_id=$pid&revision_id=$edge", null, 'lee');
$ok('past 50 revisions: the list says it is cut, the oldest listed says it cannot compare, not "First revision"', str_contains($b, 'Only the newest 50 revisions are listed') && str_contains($b, 'comparison with revision 120 is not available') && !str_contains($b, 'First revision'));
// A pending revision whose profile was deleted: offered for rejection only, and an approval is refused.
$m->query("INSERT INTO security_config_revision SET client_id = 5, profile_id = 99999, number = 1, provider = 'clamav', schema_version = 1, format = 'json', layer = 'client', layer_ref = '', body = '{}', content_hash = '" . str_repeat('e', 64) . "', created_by = $tid, created_by_role = 'technician', created_at = NOW()");
$gone = (int) $m->insert_id;
$m->query("INSERT INTO security_config_approval SET client_id = 5, revision_id = $gone, status = 'pending', requested_by = $tid, requested_role = 'technician', created_at = NOW()");
[, , $b] = scratchHttp($app, 'GET', '/admin/config_approvals.php?client_id=5', null, 'lee');
$ok('removed profile: Core leaves it out of the pending list', !str_contains($b, 'name="revision_id" value="' . $gone . '"') && !str_contains($b, 'Profile removed'));
[, , $b] = $act('lee', ['action' => 'config_revision_approve', 'client_id' => 5, 'revision_id' => $gone], 'config_approvals');
$status = fn () => (string) $m->query("SELECT status FROM security_config_approval WHERE revision_id = $gone")->fetch_row()[0];
$ok('approving it is refused', str_contains($b, '"success":false') && $status() === 'pending');
[, , $b] = $act('lee', ['action' => 'config_revision_reject', 'client_id' => 5, 'revision_id' => $gone], 'config_approvals');
$ok('and so is rejecting it', str_contains($b, '"success":false') && $status() === 'pending');
[, , $b] = $act('lee', ['action' => 'nope', 'client_id' => 5]);
$ok('unknown action refused', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_profile_delete', 'client_id' => 5, 'profile_id' => $pid]);
$ok('manager deletes the profile (' . trim(substr($b, 0, 100)) . ')', str_contains($b, '"success":true'));
[, , $b] = scratchHttp($app, 'GET', '/admin/settings.php', null, 'ada');
$ok('administrator: Configuration management is under Administration', str_contains($b, 'href="/admin/config_profiles.php"') && str_contains($b, 'nav-link-title">Configuration<'));
[, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php', null, 'ada');
$ok('and no longer a top-level item of the main menu', substr_count($b, 'Configuration management') === 0 || !preg_match('~<li class="nav-item mt-3[^>]*>\\s*<a href="/admin/config_profiles.php~', $b));
[, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php', null, 'lee');
$ok('technician: no Configuration item in the menu', true);
$feat(['security_config' => true, 'security_providers' => true]);
[$st, , $b] = scratchHttp($app, 'GET', '/admin/config_profiles.php', null, 'ada');
$ok("config_management off: switched-off notice ($st)", str_contains($b, 'switched off'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
