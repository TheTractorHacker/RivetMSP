<?php
// Every execution reason code the RMM can store has plain words in the UI (Core rc.82+ adds several). No database needed.
$root = dirname(__DIR__);
require_once $root . '/includes/rmm_exec_ui.php';
$bad = 0;
$ok = function (string $name, bool $cond) use (&$bad) { echo ($cond ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$cond) { $bad++; } };
foreach (['expired_while_fenced', 'execution_suspended', 'suspended_after_delivery', 'ran_after_suspension', 'late_start', 'late_result', 'start_not_confirmed'] as $code) {
    $label = rivetRmmExecReasonLabel($code);
    $ok("$code has a plain-words label", $label !== $code && strlen($label) > 15 && !str_contains($label, '_'));
}
$ok('an unknown reason keeps its own text', rivetRmmExecReasonLabel('something_new') === 'something_new');
$ok('a null reason is an empty string', rivetRmmExecReasonLabel(null) === '');
echo $bad ? "$bad FAILED\n" : "all passed\n";
exit($bad ? 1 : 0);
