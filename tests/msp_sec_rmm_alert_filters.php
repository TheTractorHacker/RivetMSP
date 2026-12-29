<?php
// agent/rmm_alerts.php: status and severity come from fixed sets (they are printed back into links) and are encoded on output. No database.
// Run: php tests/msp_sec_rmm_alert_filters.php
require __DIR__ . '/lib/ds_src.php';
$src = ds_src('agent/rmm_alerts.php');
preg_match_all('/^\$filter_(?:status|severity)\s*=.*$/m', $src, $lines);
$read = function (array $get) use ($lines): array { $_GET = $get; eval(implode("\n", $lines[0])); return [$filter_status, $filter_severity]; };
ds_t('two filter lines', count($lines[0]) === 2);
ds_t('default', $read([]) === ['new', '']);
ds_t('allowed values pass', $read(['status' => 'all', 'severity' => 'critical']) === ['all', 'critical'] && $read(['status' => 'resolved', 'severity' => 'info']) === ['resolved', 'info']);
ds_t('markup is dropped', $read(['status' => '"><script>x</script>', 'severity' => '" onmouseover="x']) === ['new', '']);
ds_t('arrays and near misses are dropped', $read(['status' => ['new'], 'severity' => 'CRITICAL ']) === ['new', '']);
ds_t('no unencoded status or severity output', !preg_match('/<\?= \$filter_(status|severity) \?>/', $src) && !str_contains($src, "<?= \$alert['status'] ?>") && !str_contains($src, "'&severity='.\$filter_severity :"));
ds_done();
