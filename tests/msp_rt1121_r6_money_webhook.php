<?php
// RT-1121 round 6 MONEY (Stripe webhook): a duplicate delivery of an event whose first delivery is still in flight must not be acknowledged (200): the first can still fail (invoice lock
// timeout deletes the event row and answers 503 to a dropped connection), and Stripe never retries an event it was told was delivered. A stale 'received' row is taken over.
// Run: SCRATCH_TABLES="payment_webhook_events" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r6_money_webhook.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$db = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$src = (string) file_get_contents(dirname(__DIR__) . '/guest/payment_webhook.php');

$ok('a duplicate whose first delivery is still received answers 503 (Stripe retries)', (bool) preg_match("/event_status'\] === 'received'.*?http_response_code\(503\);\s*exit\('Event is being processed/s", $src));
$ok('a settled duplicate is still acknowledged with 200', str_contains($src, "exit('Duplicate event ignored')"));
$ok('the 503 path on a failed first delivery still forgets the event row', str_contains($src, 'DELETE FROM payment_webhook_events WHERE event_id = $event_row_id'));

// the take-over statement taken from the handler, run against rows of different ages
preg_match('/(UPDATE payment_webhook_events SET event_created_at = NOW\(\) WHERE event_id = " \. intval\(\$dup\[\'event_id\'\]\) \. " AND event_status = \'received\' AND event_created_at < NOW\(\) - INTERVAL 15 MINUTE)/', $src, $mm);
$ok('(sanity) the take-over statement is in the handler', isset($mm[1]));
$claim = function (int $id) use ($db) { $db->query("UPDATE payment_webhook_events SET event_created_at = NOW() WHERE event_id = $id AND event_status = 'received' AND event_created_at < NOW() - INTERVAL 15 MINUTE"); return $db->affected_rows; };
$mk = function (string $status, string $age) use ($db) {
    static $n = 0; $n++;
    $db->query("INSERT INTO payment_webhook_events (event_provider_id, event_provider_ref, event_type, event_status, event_payload, event_created_at) VALUES (1, 'evt_$n', 'payment_intent.succeeded', '$status', '{}', NOW() - INTERVAL $age)");
    return (int) $db->insert_id;
};
$ok('a received row from a minute ago is not taken over (in flight)', $claim($mk('received', '1 MINUTE')) === 0);
$ok('a received row from 20 minutes ago (the handler died) is taken over once', ($id = $mk('received', '20 MINUTE')) && $claim($id) === 1 && $claim($id) === 0);
$ok('a processed row is never taken over', $claim($mk('processed', '2 DAY')) === 0);
exit($fail ? 1 : 0);
