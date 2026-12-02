<?php
// The scheduled-task run must not raise a notification per run, and update 2.6.145 must purge the old ones.
$root = dirname(__DIR__);
$fail = 0;
$ok = function (bool $c, string $m) use (&$fail) { echo ($c ? 'PASS' : 'FAIL') . ": $m\n"; if (!$c) { $fail++; } };
$cron = file_get_contents($root . '/cron/cron.php');
$ok(!preg_match('/appNotify\(\s*["\']Cron["\']/', $cron), 'cron.php raises no "Cron" notification');
$ok(str_contains($cron, 'logApp("Cron", "info", "Cron executed successfully")'), 'the run is still logged to app_logs (Cron Manager / server status read it)');
$upd = file_get_contents($root . '/admin/database_updates.php');
$ok((bool) preg_match("/== '2\.6\.144'\) \{.*?DELETE FROM `notifications` WHERE `notification_type` IN \('Cron', 'Cron-Mail-Queue'\).*?'2\.6\.145'/s", $upd), 'update 2.6.145 deletes the old Cron notifications');
$ok(str_contains(file_get_contents($root . '/includes/database_version.php'), '"2.6.145"'), 'latest database version is 2.6.145');
echo $fail ? "FAILED\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
