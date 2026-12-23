<?php
// Update Database stops with "Back up first" on and no backup passphrase: the page says what to do and links to the setting.
// Run: php tests/msp_update_backup_passphrase.php (no database)
require __DIR__ . '/../includes/backup_warning.php';
$fail = 0;
$ok = function (bool $c, string $l) use (&$fail): void { echo ($c ? 'ok    ' : 'FAIL  ') . $l . "\n"; if (!$c) { $fail++; } };
$html = backupPassphraseNeededHtml();
$ok(str_contains($html, 'href="/admin/backup.php#backup-passphrase"'), 'links to the passphrase setting');
$ok(str_contains($html, 'Back up first') && str_contains($html, 'off this server'), 'names the other choice and says to keep a copy off the server');
$root = dirname(__DIR__);
$ok(str_contains(file_get_contents("$root/admin/backup.php"), 'id="backup-passphrase"'), 'the Backup page has that place');
$ok((bool) preg_match('/catch \(\\\\?BackupPassphraseRequired[^{]*\{[^}]*backupPassphraseNeededHtml\(\)/', file_get_contents("$root/admin/post/update.php")), 'the stopped update shows it');
$ok(str_contains(file_get_contents("$root/admin/update.php"), 'backupPassphraseNeededHtml()'), 'the Update page says it before the click');
exit($fail ? 1 : 0);
