<?php
// Configuration management moved under Administration; this old address redirects there (the query string is kept).
$qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
header('Location: /admin/config_deployments.php' . ($qs !== '' ? '?' . $qs : ''), true, 302);
exit;
