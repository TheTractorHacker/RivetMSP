<?php
// Security review 2026-12-29: scripts/rename_legacy_uploads.php gives old guessable upload names random ones, moves every database
// reference with them, previews by default and can undo. SCRATCH database only.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_sec_1229_upload_rename_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$one = fn (string $sql) => $m->query($sql)->fetch_row()[0] ?? null;

$old = md5('secret contract') . 'a_.pdf';
$new32 = bin2hex(random_bytes(16)) . '.pdf';
$dir = $app['dir'] . '/uploads/tickets/7';
@mkdir($dir, 0770, true);
file_put_contents("$dir/$old", 'secret contract');
file_put_contents("$dir/$new32", 'already random');
$m->query("INSERT INTO ticket_attachments SET ticket_attachment_name = 'c.pdf', ticket_attachment_reference_name = '$old', ticket_attachment_ticket_id = 7");
$m->query("INSERT INTO ticket_replies SET ticket_reply = '<img src=\"/uploads/tickets/7/$old\">', ticket_reply_type = 'Internal', ticket_reply_ticket_id = 7, ticket_reply_by = 1, ticket_reply_time_worked = '00:00:00'");
$m->query("INSERT INTO logs SET log_type = 'File', log_action = 'Upload', log_description = 'uploaded $old'");

$map = sys_get_temp_dir() . '/rename-map-' . bin2hex(random_bytes(4)) . '.csv';
$run = function (string $args) use (&$app): array { $out = []; exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($app['dir'] . '/scripts/rename_legacy_uploads.php') . " $args 2>&1", $out, $rc); return [$rc, implode("\n", $out)]; };

[$rc, $out] = $run('');
$ok('preview changes nothing', $rc === 0 && is_file("$dir/$old") && str_contains($out, '1 file'));

[$rc, $out] = $run('--apply --map=' . escapeshellarg($map));
$ref = (string) $one('SELECT ticket_attachment_reference_name FROM ticket_attachments');
$ok('apply succeeds', $rc === 0);
$ok('the reference has a new random name', (bool) preg_match('/^[a-f0-9]{32}\.pdf$/', $ref));
$ok('the file moved with it', !file_exists("$dir/$old") && @file_get_contents("$dir/$ref") === 'secret contract');
$ok('embedded links follow', str_contains((string) $one('SELECT ticket_reply FROM ticket_replies'), $ref));
$ok('the log is left as written', str_contains((string) $one("SELECT log_description FROM logs WHERE log_action = 'Upload'"), $old));
$ok('a random name is not touched', is_file("$dir/$new32"));

[$rc, $out2] = $run('--undo=' . escapeshellarg($map));
$ok('undo restores file and references', $rc === 0 && is_file("$dir/$old") && $one('SELECT ticket_attachment_reference_name FROM ticket_attachments') === $old
    && str_contains((string) $one('SELECT ticket_reply FROM ticket_replies'), $old));
@unlink($map);
if ($fail) { echo $out, "\n"; }

echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
