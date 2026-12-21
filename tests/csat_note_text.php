<?php
// The note written when a low rating reopens a ticket holds the comment as text. Run: bash tests/lib/with_scratch_db.sh php tests/csat_note_text.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_USER_AGENT'] = 'test'; $_SERVER['DOCUMENT_ROOT'] = $root;
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$mysqli->set_charset('utf8mb4'); $mysqli->query("SET SESSION sql_mode=''");
require $root . '/vendor/autoload.php';
require $root . '/functions.php';
$session_ip = '127.0.0.1'; $session_user_agent = 'test'; $session_user_id = 0;
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$mysqli->query("INSERT INTO settings (company_id) VALUES (1)"); $mysqli->query("INSERT INTO users SET user_name = 'a', user_email = 'a@x', user_password = 'x', user_type = 1, user_status = 1, user_role_id = 3"); $mysqli->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1");
$mysqli->query("INSERT INTO tickets (ticket_id, ticket_prefix, ticket_number, ticket_client_id, ticket_status, ticket_url_key, ticket_closed_at) VALUES (10, 'T', 10, 1, 5, 'k', NOW())");
$comment = 'Didn\'t work "at all" <a href=https://x.example>see</a>';
applyCsatRating($mysqli, 10, 1, $comment, "O\\'Brien", 2);   // the portal passes the contact name already escaped for SQL
$t = $mysqli->query('SELECT ticket_csat_comment FROM tickets WHERE ticket_id = 10')->fetch_row()[0];
$note = (string) $mysqli->query('SELECT ticket_reply FROM ticket_replies WHERE ticket_reply_ticket_id = 10')->fetch_row()[0];
$ok('the stored comment is what was typed, without backslashes', $t === $comment);
$ok('the note holds the comment as text', str_contains($note, '"Didn\'t work "at all" &lt;a href=https://x.example&gt;see&lt;/a&gt;"') && !str_contains($note, '<a '));
$ok('the rater name has no backslash', str_contains($note, "O'Brien rated this ticket 1/5"));
$ok('a comment that is not text is no comment', csatCommentInput(['x']) === '');
$cut = csatCommentInput(str_repeat('é', 1200));
$ok('a long comment is cut between characters', mb_strlen($cut) === 1000 && mb_check_encoding($cut, 'UTF-8'));
$note = (string) $mysqli->query("SELECT notification FROM notifications ORDER BY notification_id DESC LIMIT 1")->fetch_row()[0];
$ok('the notification names the rater without backslashes (' . $note . ')', !str_contains($note, '\\'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
