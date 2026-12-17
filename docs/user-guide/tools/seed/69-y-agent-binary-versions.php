<?php
/*
 * Demo data for the "Agent binaries" card (guide page 28b): more than one build per version and older versions, so the card shows the
 * build chips (Windows x64, Windows arm64, Linux x64, Linux arm64) and the "Older versions (n)" fold. EXAMPLE DATA, NOT A LIVE CONNECTION:
 * the files are stubs with a valid PE or ELF header that cannot run.
 *
 *   RIVETIT_APP_DIR=/path/to/app-copy php docs/user-guide/tools/seed/69-y-agent-binary-versions.php
 *
 * Idempotent: a build is looked up by version, CPU and platform and skipped when it exists. Runs after 65-endpoint-agent.php.
 */
$app = getenv('RIVETIT_APP_DIR') ?: (getenv('RIVETMSP_APP_DIR') ?: '/tmp/rivetmsp-user-guide-demo');
chdir($app . '/scripts');
require_once $app . '/config.php';
require_once $app . '/functions.php';
mysqli_report(MYSQLI_REPORT_OFF);
require_once $app . '/includes/inc_set_timezone.php';
require_once $app . '/includes/rmm_bootstrap.php';
require_once $app . '/includes/rmm_linux_store.php';

$r = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_id FROM users WHERE user_email = 'morgan.reyes@lakeshoremsp.example' LIMIT 1"));
if (!$r) { fwrite(STDERR, "69-y: the demo administrator does not exist yet\n"); exit(1); }
$rmm = rivetRmmModule($mysqli);
$who = rivetRmmPrincipal((int) $r['user_id'], 'Morgan Reyes');
$admin = $rmm->admin();

function have(string $ver, string $arch, string $os): bool
{
    global $mysqli;
    return (bool) mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT binary_id FROM endpoint_agent_binaries WHERE version = '" . mysqli_real_escape_string($mysqli, $ver) . "' AND arch = '$arch' AND os = '$os' LIMIT 1"));
}
function pe(string $arch, string $version): string
{
    $buf = str_repeat("\0", 4096);
    $buf = substr_replace($buf, 'MZ', 0, 2);
    $buf = substr_replace($buf, pack('V', 0x80), 0x3C, 4);
    $buf = substr_replace($buf, "PE\0\0", 0x80, 4);
    $buf = substr_replace($buf, pack('v', $arch === 'arm64' ? 0xAA64 : 0x8664), 0x84, 2);
    $buf = substr_replace($buf, pack('v', 0x0022), 0x80 + 22, 2);
    $note = "RivetMSP documentation sample $version ($arch). Example data, not a real agent; it cannot run.";
    return substr_replace($buf, $note, 0x200, strlen($note));
}
function elf(string $arch, string $version): string
{
    $elf = str_repeat("\0", 8192);
    $elf = substr_replace($elf, "\x7fELF", 0, 4);
    $elf[4] = "\x02"; $elf[5] = "\x01"; $elf[6] = "\x01";
    $elf = substr_replace($elf, pack('v', 2), 16, 2);
    $elf = substr_replace($elf, pack('v', $arch === 'arm64' ? 183 : 62), 18, 2);
    $note = "RivetMSP documentation sample $version (linux $arch). Example data, not a real agent; it cannot run.";
    return substr_replace($elf, $note, 0x200, strlen($note));
}

$tmp = sys_get_temp_dir() . '/rivetmsp-guide-bv-' . getmypid();
@mkdir($tmp, 0700, true);
$jobs = [['1.3.2', 'amd64', 'windows'], ['1.3.0', 'amd64', 'windows'], ['1.4.0', 'amd64', 'linux'], ['1.4.0', 'arm64', 'linux']];
foreach ($jobs as [$ver, $arch, $os]) {
    if (have($ver, $arch, $os)) { continue; }
    $f = "$tmp/agent-$os-$arch-$ver" . ($os === 'windows' ? '.exe' : '');
    file_put_contents($f, $os === 'windows' ? pe($arch, $ver) : elf($arch, $ver));
    $opts = $os === 'linux' ? ['os' => 'linux', 'activate' => false, 'release_ring' => 'stable', 'rollout_pct' => 100] : ['activate' => false];
    $res = $admin->uploadBinary($who, $f, $ver, $arch, $opts);
    if (!$res->ok) { fwrite(STDERR, "69-y: $os $arch $ver not stored: {$res->message}\n"); }
    @unlink($f);
}
@rmdir($tmp);
