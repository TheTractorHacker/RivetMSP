<?php
// The backup warning shown at the top of Admin > Backup and Admin > Update.

function backupWarningHtml(mysqli $mysqli, string $appRoot): string
{
    try {
        $r = mysqli_query($mysqli, 'SELECT config_backup_auto_enabled FROM settings WHERE company_id = 1');
        $scheduled = (bool) (int) ($r ? (mysqli_fetch_row($r)[0] ?? 0) : 0);
        $warnings = \RivetMSP\Recovery\BackupUnits::warnings($mysqli, $appRoot, $scheduled);
    } catch (\Throwable $e) {
        error_log('backupWarningHtml: ' . $e->getMessage());

        return '';
    }
    if ($warnings === []) {
        return '';
    }
    $items = '';
    foreach ($warnings as $w) {
        $items .= '<li>' . htmlspecialchars($w, ENT_QUOTES) . '</li>';
    }

    return '<div class="alert alert-danger mb-3" id="backup-warning" role="alert"><strong><i class="fas fa-fw fa-triangle-exclamation me-1" aria-hidden="true"></i>Check your backups.</strong>'
        . '<ul class="mb-1 mt-1">' . $items . '</ul><span class="small">What to do: ' . htmlspecialchars(\RivetMSP\Recovery\BackupUnits::DOC, ENT_QUOTES) . '.</span></div>';
}
