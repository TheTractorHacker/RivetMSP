<?php
// Ticket merge must not show one client's text to another client: merged-in text is a Client reply (visible in portal and guest view) only within one client.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_merge_client_scope_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$m->query("UPDATE settings SET config_client_portal_enable = 1, config_module_enable_ticketing = 1");
$client = function (int $id, string $email) use ($m, $app, $pw): int {
    $m->query("INSERT INTO clients SET client_id = $id, client_name = 'Client $id'");
    $uid = scratchMkUser($app, "Person $id", $email, $pw, 2);
    $m->query("INSERT INTO contacts SET contact_name = 'Person $id', contact_email = '$email', contact_client_id = $id, contact_user_id = $uid, contact_primary = 1");

    return (int) $m->insert_id;
};
$c1 = $client(1, 'one@scratch.test');
$c2 = $client(2, 'two@scratch.test');
$n = 0;
$ticket = function (int $clientId, int $contactId, string $secret) use ($m, &$n): int {
    $n++;
    $m->query("INSERT INTO tickets SET ticket_prefix = 'T', ticket_number = $n, ticket_subject = '$secret subject', ticket_details = '$secret details', ticket_priority = 'Low', ticket_status = 2,
        ticket_client_id = $clientId, ticket_contact_id = $contactId, ticket_url_key = 'key$n', ticket_created_by = 0");

    return (int) $m->insert_id;
};
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'ada@scratch.test', 'password' => $pw], 'ada');
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'one@scratch.test', 'password' => $pw], 'one');
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'two@scratch.test', 'password' => $pw], 'two');
[, , $b] = scratchHttp($app, 'GET', '/agent/tickets.php', null, 'ada');
preg_match('/csrf_token(?:=|" value=")([A-Za-z0-9_\-]{16,})/', $b, $x); $csrf = $x[1] ?? '';
$ok('admin signed in', $csrf !== '');
$seen = function (int $dest, string $who, string $needle) use (&$app, $m): array {
    $key = $m->query("SELECT ticket_url_key k FROM tickets WHERE ticket_id = $dest")->fetch_assoc()['k'];
    [$ps, , $portal] = scratchHttp($app, 'GET', "/client/ticket.php?id=$dest", null, $who);
    [$gs, , $guest] = scratchHttp($app, 'GET', "/guest/guest_view_ticket.php?ticket_id=$dest&url_key=$key", null, 'anon');

    return [$ps === 200 && $gs === 200 && str_contains($portal, 'Dest') && str_contains($guest, 'Dest'), str_contains($portal, $needle), str_contains($guest, $needle)];
};
$i = 0;
foreach (['single', 'single, moving replies', 'bulk'] as $path) {
    foreach ([['same client', 1, $c1, true], ['other client', 2, $c2, false], ['source without a client', 0, 0, false]] as [$case, $srcClient, $srcContact, $visible]) {
        $i++;
        $dest = $ticket(1, $c1, "Dest$i");
        $src = $ticket($srcClient, $srcContact, "Secret$i");
        $m->query("INSERT INTO ticket_replies SET ticket_reply = 'Reply$i text', ticket_reply_type = 'Public', ticket_reply_by = $admin, ticket_reply_ticket_id = $src, ticket_reply_time_worked = '00:00:00'");
        $post = $path === 'bulk'
            ? ['bulk_merge_tickets' => 1, 'ticket_ids' => [$src]]
            : ['merge_ticket' => 1, 'ticket_id' => $src, 'merge_move_replies' => $path === 'single' ? 0 : 1];
        scratchHttp($app, 'POST', '/agent/post.php', $post + ['csrf_token' => $csrf, 'merge_into_ticket_id' => $dest, 'merge_comment' => 'dup'], 'ada', '127.0.0.1', ['Referer: ' . $app['base'] . '/agent/tickets.php']);
        $ok("$path, $case: merged", (int) $m->query("SELECT ticket_merged_into_id v FROM tickets WHERE ticket_id = $src")->fetch_assoc()['v'] === $dest);
        [$loaded, $inPortal, $inGuest] = $seen($dest, 'one', "Secret$i");
        $ok("$path, $case: destination loads in the portal and the guest view", $loaded);
        $ok("$path, $case: merged text " . ($visible ? 'shown in' : 'NOT shown in') . ' portal and guest view', $inPortal === $visible && $inGuest === $visible);
        if ($path === 'single, moving replies') {
            [, $rp, $rg] = $seen($dest, 'one', "Reply$i text");
            $ok("$path, $case: moved reply " . ($visible ? 'still shown' : 'NOT shown'), $rp === $visible && $rg === $visible);
        }
    }
}
exit($fail ? 1 : 0);
