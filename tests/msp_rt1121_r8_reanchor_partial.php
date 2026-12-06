<?php
// Round 8: a guessed-era Re-anchor that stops before the backlog is done must say the rest is NOT clock-checked (static wiring check; no database).
$s = (string) file_get_contents(dirname(__DIR__) . '/src/Audit/AuditChain.php'); $fail = 0;
$ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$ok('the guessed-era flag is captured before the finally resets it', preg_match('/\$guessedHere = \$this->eraGuessed;.*?finally \{.*?\$this->eraGuessed = false;/s', $s) === 1);
$ok('a bounded guessed-era run with backlog remaining raises its own alert', preg_match("/if \(\\\$guessedHere && !empty\(\\\$res\['backlog_remaining'\]\)\) \{\s*\\\$this->raiseEraAlert\(.*WITHOUT a future-date or ordering check.*'reanchor-guess-partial'\)/s", $s) === 1);
exit($fail ? 1 : 0);
