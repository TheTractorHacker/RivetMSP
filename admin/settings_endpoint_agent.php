<?php
require_once "includes/inc_all_admin.php";

require_once dirname(__DIR__) . '/includes/rmm_bootstrap.php';
require_once dirname(__DIR__) . '/includes/rmm_mesh_admin.php';    // RivetCore 1.0.0-rc.12: the install settings of the optional MeshCentral agent
require_once dirname(__DIR__) . '/includes/rmm_scale_cards.php';   // RivetCore 1.0.0-rc.11 cards (remote tools, file transfer, logs, scale, partitioning, external store)
require_once dirname(__DIR__) . '/includes/rmm_checks_simple_ui.php';   // 26.10.29: the check schedule as plain options
require_once dirname(__DIR__) . '/includes/rmm_agent_build.php';   // 26.10.31: Build a new version
require_once dirname(__DIR__) . '/includes/rmm_agent_localbuild.php';   // 26.10.33: Build on my build host
require_once dirname(__DIR__) . '/includes/rmm_agent_feed_ui.php';   // 26.10.28: Agent updates (the public agent releases on GitHub)

use RivetCore\Rmm\Binaries\BinaryStore;

mysqli_report(MYSQLI_REPORT_OFF);
$csrf = $_SESSION['csrf_token'];
$h = static fn($v) => nullable_htmlentities((string) $v);
$dt = static fn($iso) => rivetRmmTime($iso);   // the read models return RFC 3339 / SQL UTC; shown in the company time zone with its label (26.10.36)
$newToken = $_SESSION['ea_new_token'] ?? null;
unset($_SESSION['ea_new_token']);

// All data comes from RivetCore\Rmm (rivet/rivet-core) read models; this page only renders it. The page stays reachable while the module is
// off (the switch is on it), and the module is built lazily, so a database that has not been updated yet gets the notice below.
$tableReady = false;
$res = mysqli_query($mysqli, "SHOW TABLES LIKE 'endpoint_agent_binaries'");
if ($res && mysqli_num_rows($res) > 0) {
    $res = mysqli_query($mysqli, "SHOW COLUMNS FROM endpoint_agent_settings LIKE 'features_json'");
    $tableReady = $res && mysqli_num_rows($res) > 0;
}
if (!$tableReady) {
    echo '<div class="alert alert-warning">Run the database update first (Administration &rarr; Updates), then reload this page.</div>';
    require_once "../includes/footer.php";
    return;
}
$rmm = rivetRmmModule();
$read = $rmm->readModel();
rivetRmmSyncState();   // the page is where the switch lives: make sure the zero-database state file agrees with the database
$cfg = $read->settingsSummary();
$moduleOn = $rmm->enabled();
// The gate (api/v1/rmm_gate.php) trusts the state file. If it cannot be written (a directory created by another user, a read-only backups/), a stale
// "off" would keep turning agents away after the switch is on: say so here instead of letting it go unnoticed.
$stateDir = rivetRmmStateDir();
$stateFile = $stateDir === null ? null : \RivetCore\Rmm\RmmStateFile::read($stateDir);
$stateProblem = $stateDir !== null && ($stateFile === null || $stateFile['master'] !== (bool) $cfg['enabled']);

$clients = [];
$res = mysqli_query($mysqli, 'SELECT client_id, client_name FROM clients WHERE client_archived_at IS NULL ORDER BY client_name');
while ($res && ($c = mysqli_fetch_assoc($res))) { $clients[] = $c; }
$clientName = [];
foreach ($clients as $c) { $clientName[(int) $c['client_id']] = $c['client_name']; }
$devices = $read->listDevices(['retired' => 'all'], null, 500, 0)['items'];   // each summary carries asset_name and update_state (RivetCore 1.0.0-rc.5)
$pending = $read->pendingApprovals(null, 200);
$tokens = $read->tokens(50);
$attempts = $read->recentFailedAttempts(15);
$binaries = $read->binaries(40);
$curBin = $read->currentBinaries();
$uploadLimit = $read->uploadLimit();
// RivetCore 1.0.0-rc.16: the MSI template store (migration 0025, DB 2.6.91). Until it is applied the list is empty and the card says so instead of failing.
$msiReady = ($__r = mysqli_query($mysqli, "SHOW TABLES LIKE 'endpoint_agent_msi_templates'")) && mysqli_num_rows($__r) > 0;
$msiTemplates = $msiReady ? $read->msiTemplates(40) : [];
$msiCur = rivetRmmUiMsiCurrent($msiTemplates);
$releases = $read->releases(30);
$counts = $read->fleetCounts();
$checksText = json_encode($cfg['checks'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
// 26.10.29: the check schedule is edited as plain options (includes/rmm_checks_simple.php). After a refused save the options as typed are put back with the reasons.
$csDefault = RivetChecksSimple::isDefault($rmm->settings());
$csDraft = $_SESSION['ea_checks_draft'] ?? null;
unset($_SESSION['ea_checks_draft']);
if (is_array($csDraft) && time() - (int) ($csDraft['at'] ?? 0) > 600) {
    $csDraft = null;   // a refused save is shown once, and only soon after it
}
$csErrors = is_array($csDraft) ? (array) ($csDraft['errors'] ?? []) : [];
$csState = is_array($csDraft) && is_array($csDraft['state'] ?? null) ? $csDraft['state'] : ($csDefault ? RivetChecksSimple::recommendedState() : RivetChecksSimple::decompose($cfg['checks']));
if (is_array($csDraft)) {
    $csDefault = false;
}
$badge = ['online' => 'success', 'offline' => 'danger', 'stale' => 'secondary', 'never' => 'secondary'];
$serviceUrlHint = 'https://' . $config_base_url;
// 26.10.32: the page is tabs. Each card is printed into the bucket of its tab by $eaTab('name') (output buffering) and the tabs are assembled at the end;
// no card, form or field name changes, only where it is printed. See includes/rmm_ea_tabs.php.
require_once dirname(__DIR__) . '/includes/rmm_ea_tabs.php';
$eaTabs = [];
$eaCur = 'overview';
$eaTab = static function (string $name) use (&$eaTabs, &$eaCur): void { $eaTabs[$eaCur] = ($eaTabs[$eaCur] ?? '') . ob_get_clean(); $eaCur = $name; ob_start(); };
?>
<div class="card mb-3">
    <div class="card-header py-3 d-flex align-items-center justify-content-between">
        <h3 class="card-title mb-0"><i class="fas fa-fw fa-satellite me-2"></i>Endpoint agent</h3>
        <span class="ms-auto me-3"><a href="/admin/rmm_mesh_wizard.php" class="small" data-mesh-wizard-link><i class="fas fa-fw fa-desktop me-1" aria-hidden="true"></i>Remote access (MeshCentral) setup</a></span>
        <span class="badge bg-<?= $cfg['enabled'] ? 'success' : 'secondary' ?> fs-6"><?= $cfg['enabled'] ? 'On' : 'Off' ?></span>
    </div>
    <div class="card-body">
        <p class="text-muted mb-2">The built-in Windows and Linux agent reports inventory, health and checks, runs controlled maintenance jobs and links each endpoint to its asset. Remote access uses your MeshCentral server. Enrolling an agent is optional per device: Tactical RMM, Level, Action1 and Sophos links keep working beside it.</p>
        <div class="d-flex flex-wrap gap-3 small mb-0">
            <span><span class="badge bg-success">Online</span> checked in within <?= (int) $cfg['offline_after_s'] ?> s: <strong><?= $counts['online'] ?></strong></span>
            <span><span class="badge bg-danger">Offline</span> quiet for longer than that: <strong><?= $counts['offline'] ?></strong></span>
            <span><span class="badge bg-secondary">Stale</span> not seen for <?= (int) round($cfg['stale_after_s'] / 86400) ?> days or more: <strong><?= $counts['stale'] ?></strong></span>
            <span><span class="badge bg-secondary">Never</span> enrolled, no check-in yet: <strong><?= $counts['never'] ?></strong></span>
        </div>
    </div>
</div>

<?php if ($stateProblem) { ?>
<div class="alert alert-warning"><strong>The module state file is missing or does not match the settings.</strong> The agent gate reads <code><?= $h($stateDir) ?>/rmm_state.json</code>. Make the directory writable by the web server user (for example <code>sudo -u www-data mkdir -p <?= $h($stateDir) ?></code>, or <code>chown -R www-data</code> it) and save the switch again; until then a stale file can keep answering agents with "disabled".</div>
<?php } ?>
<?php
$editionFlag = false;
$fr = mysqli_query($mysqli, 'SELECT config_core_rmm_enabled FROM settings WHERE company_id = 1');
if ($fr && ($frow = mysqli_fetch_row($fr))) { $editionFlag = (int) $frow[0] === 1; }
$encKeyOk = \RivetMSP\Core\Adapter\Endpoint\EndpointSecretBox::keyConfigured();
?>
<?php ob_start(); ?>
<div class="card mb-3" id="module">
    <div class="card-header py-3 d-flex align-items-center justify-content-between">
        <h4 class="card-title mb-0"><i class="fas fa-fw fa-power-off me-2"></i>RMM module</h4>
        <span class="badge bg-<?= $moduleOn ? 'success' : 'secondary' ?> fs-6"><?= $moduleOn ? 'On' : 'Off' ?></span>
    </div>
    <div class="card-body">
        <p class="small text-muted mb-2">An optional module, <strong>off by default</strong>: the endpoint agent / RMM server side costs nothing while it is off. While it is off the device pages are hidden, the agent service answers <code>503 module_disabled</code> without touching the database (enrolled agents keep their data and back off to one attempt an hour), and housekeeping and queued work wait. Nothing is deleted: switching it on again resumes everything. The module is on only when both its switches are on, and this card sets them together: the install switch (<code>config_core_rmm_enabled</code>: <?= $editionFlag ? 'on' : 'off' ?>) and the service switch (<?= $cfg['enabled'] ? 'on' : 'off' ?>).</p>
        <?php if (!$encKeyOk) { ?>
        <div class="alert alert-warning small">The settings encryption key is not set, so the module cannot be switched on. Add <code>$config_settings_enc_key</code> to <code>config.php</code> (a long random string; back it up with config.php, it cannot be recovered), then reload this page. The module seals its signing key with it and will not store the key unencrypted.</div>
        <?php } ?>
        <form action="post.php" method="post" class="d-flex flex-wrap gap-2 align-items-end" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <?php if (!$moduleOn) { ?>
            <div><label class="form-label small mb-0" for="rm_preset">Features when switching on</label>
                <select class="form-select form-select-sm" id="rm_preset" name="feature_preset"><option value="">Keep the current set (monitoring, metrics, jobs, updates; remote follows MeshCentral)</option><option value="light">Light: monitoring and updates</option><option value="standard">Standard: monitoring, metrics, jobs, remote, updates</option></select></div>
            <button type="submit" name="rmm_module_switch" value="on" class="btn btn-success" <?= $encKeyOk ? '' : 'disabled' ?>><i class="fas fa-power-off me-1"></i>Switch the RMM module on</button>
            <?php } else { ?>
            <button type="submit" name="rmm_module_switch" value="off" class="btn btn-outline-danger" data-ea-confirm="Switch the RMM module off? Enrolled agents back off until it is on again; nothing is deleted.">Switch the RMM module off</button>
            <?php } ?>
        </form>
        <p class="small text-muted mt-2 mb-0">RivetMSP has no metrics store: check-ins keep the latest values on the device and its link, and the Metrics feature has no history to show.</p>
    </div>
</div>

<?php $eaTab('top'); ?>
<?php if ($newToken) { $dep = $newToken['deploy'] ?? null; ?>
<div class="alert alert-success" id="new-token">
    <strong>New enrollment token.</strong> It is shown once and only its hash is stored. Anyone holding it can enroll a device into this client until it expires or is revoked, so treat it as a secret.
    <div class="input-group mt-2"><input type="text" class="form-control font-monospace" readonly data-ea-select value="<?= $h($newToken['token']) ?>" aria-label="Enrollment token"><button type="button" class="btn btn-outline-secondary" data-ea-copy-value="<?= $h($newToken['token']) ?>">Copy</button></div>
    <?php if (!$dep) { ?><div class="form-text">Use it with the agent: <code>set RIVETIT_ENROLL_TOKEN=...</code> then <code>rivetit-agent.exe install --server <?= $h($cfg['service_url'] ?: $serviceUrlHint) ?></code>, or create a per-department installer under Deployment, which embeds a token for you.</div><?php } ?>
</div>
<?php if ($dep) {
    $depFile = $dep['commands']['filename'] ?? $rmm->installerDownload()->filename($dep['department'], $dep['arch']);
    $snippet = (string) ($dep['commands']['powershell'] ?? '');
    ?>
<div class="card mb-3" id="deploy-commands">
    <div class="card-header"><h4 class="card-title mb-0">Deployment commands for <?= $h($dep['department']) ?> (<?= $dep['arch'] === 'arm64' ? 'ARM64' : 'Windows x64' ?>)</h4></div>
    <div class="card-body">
        <p class="small text-muted">This token allows <?= (int) $dep['max_uses'] ?> enrollments and expires <?= $h($dt($dep['expires_at'])) ?>. The commands below contain it: keep them out of tickets, chat and shared script shares.</p>
        <h6>1. Interactive (one PC)</h6>
        <p class="small mb-3">Use <strong>Download installer</strong> in the Deployment card for this client, copy <code><?= $h($depFile) ?></code> to the PC and double-click it (accept the administrator prompt), or run <code><?= $h($depFile) ?> setup</code> from an elevated prompt. The file already contains the server address, the token and the department.</p>
        <h6>2. Silent install for an RMM, Intune platform script or GPO startup script</h6>
        <?php if ($snippet === '') { ?><p class="text-danger small">Set an https:// service URL first.</p><?php } else { ?>
        <div class="mb-1"><button type="button" class="btn btn-sm btn-outline-secondary" data-ea-copy-target="ea_snippet">Copy script</button></div>
        <textarea class="form-control font-monospace small mb-3" id="ea_snippet" rows="16" readonly spellcheck="false"><?= $h($snippet) ?></textarea>
        <?php } ?>
        <h6>3. Intune Win32 app and Group Policy</h6>
        <ul class="small mb-3">
            <li><strong>Intune Win32 app:</strong> wrap <code><?= $h($depFile) ?></code> with the Win32 Content Prep Tool (<code>IntuneWinAppUtil.exe -c folder -s <?= $h($depFile) ?> -o out</code>). Install command: <code><?= $h($depFile) ?> setup --silent</code>. Uninstall command: <code>"%ProgramFiles%\RivetIT\Agent\rivetit-agent.exe" uninstall</code>. Install behavior: System. The embedded token expires, so create the installer with a lifetime and use count that cover the rollout.</li>
            <li><strong>Detection rule (either one):</strong> service <code>RivetITAgent</code> exists, or file <code>%ProgramFiles%\RivetIT\Agent\rivetit-agent.exe</code> exists. Custom script: <code>if ((Get-Service RivetITAgent -ErrorAction SilentlyContinue) -and (Test-Path "$env:ProgramFiles\RivetIT\Agent\rivetit-agent.exe")) { 'installed'; exit 0 } else { exit 1 }</code></li>
            <li><strong>Group Policy:</strong> Computer Configuration, Policies, Windows Settings, Scripts, Startup, PowerShell Scripts: add the script from step 2. Startup scripts run as SYSTEM before logon. SYSVOL is readable by every domain user, so use a token with a small use count, or prefer Intune or your RMM, which keep the script private.</li>
            <li>The setup is idempotent: a machine that already has the agent keeps its identity. Windows PCs that do not trust your server certificate need the issuing CA in their store (or set the CA certificate in the service settings, which the installer embeds for the agent).</li>
        </ul>
        <?php if (!empty($dep['commands']['msi'])) { $dm = $dep['commands']['msi']; ?>
        <h6>MSI package (<?= $h($dm['filename']) ?>)</h6>
        <div class="alert alert-info small py-2" role="note" id="deploy-msi-warning"><div>The MSI is unsigned: SmartScreen or an application-control policy may warn. Upgrade, repair and uninstall are not yet tested.</div></div>
        <ul class="small mb-3">
            <li><strong>Stamped file (the payload is inside it):</strong> <code class="text-break"><?= $h($dm['msiexec']) ?></code> Download the file with <strong>Download installer</strong> and Format msi.</li>
            <li><strong>Unstamped template with properties</strong> (server and token on the command line): <code class="text-break"><?= $h($dm['properties']) ?></code></li>
            <li><strong>Silent download and install</strong> for an RMM, Intune platform script or GPO startup script (it fetches the stamped MSI itself):
                <?php if ((string) ($dm['powershell'] ?? '') === '') { ?><span class="text-danger">Set an https:// service URL first.</span><?php } else { ?>
                <div class="my-1"><button type="button" class="btn btn-sm btn-outline-secondary" data-ea-copy-target="ea_msi_snippet">Copy script</button></div>
                <textarea class="form-control font-monospace small" id="ea_msi_snippet" rows="12" readonly spellcheck="false"><?= $h((string) $dm['powershell']) ?></textarea><?php } ?></li>
            <li><strong>Uninstall:</strong> <code class="text-break"><?= $h((string) $dm['uninstall']) ?></code> The MeshCentral agent stays unless <code>REMOVE_MESHAGENT=1</code> is appended to the msiexec arguments.</li>
            <li><strong>Detection rule:</strong> product name <code><?= $h((string) ($dm['detection']['product_name'] ?? '')) ?></code>, UpgradeCode <code><?= $h((string) ($dm['detection']['upgrade_code'] ?? '')) ?></code> (or the service/file rule above).</li>
        </ul>
        <?php } ?>
        <h6>4. New agent versions</h6>
        <p class="small mb-0">The Windows agent is built and released from the RivetCore repository (<code>endpoint-agent/</code>, release tags <code>agent-v*</code>, see <code>docs/rmm/AGENT_BUILD.md</code> there). Download the release executables and upload <code>rivetit-agent-windows-amd64.exe</code> and <code>...-arm64.exe</code> under Agent binaries, or run <code>sudo -u www-data php scripts/endpoint_agent_publish.php rivetit-agent-windows-amd64.exe --version 1.2.0 --arch amd64 --activate [--release pilot --rollout 10]</code>. Installers created afterwards use the current binary; enrolled agents update through the release ring.</p>
    </div>
</div>
<?php } } ?>
<?php $eaTab('overview'); ?>

<?php if (!$config_module_enable_rmm) { ?>
<div class="alert alert-info">The vendor RMM integrations (Tactical RMM, Level, Action1) are switched off. That does not affect the endpoint agent: its devices show on the asset page and on their own device page while the RMM module above is on. The RMM dashboard and alert pages belong to the vendor integrations.</div>
<?php } ?>

<div class="card mb-3" id="settings">
    <div class="card-header"><h4 class="card-title mb-0">Service and defaults</h4></div>
    <div class="card-body">
        <form action="post.php" method="post" autocomplete="off" id="ea_settings_form">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <p class="small text-muted mb-3">The on/off switch is the <a href="#module">RMM module</a> card. The first time it is switched on an instance signing key is generated; agents use its public half to verify jobs and updates.</p>
            <div class="row g-3">
                <div class="col-lg-6">
                    <label class="form-label" for="ea_url">Service URL agents connect to</label>
                    <input type="url" class="form-control" id="ea_url" name="service_url" maxlength="500" value="<?= $h($cfg['service_url']) ?>" placeholder="<?= $h($serviceUrlHint) ?>">
                    <div class="form-text">TLS is required. Shown to installers and included in the deployment command.</div>
                </div>
                <div class="col-lg-3"><label class="form-label" for="ea_ci">Check-in interval (s)</label><input type="number" class="form-control" id="ea_ci" name="check_in_interval_s" min="30" max="3600" value="<?= (int) $cfg['check_in_interval_s'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_col">Collect interval (s)</label><input type="number" class="form-control" id="ea_col" name="collect_interval_s" min="10" max="3600" value="<?= (int) $cfg['collect_interval_s'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_off">Offline after (s)</label><input type="number" class="form-control" id="ea_off" name="offline_after_s" min="60" max="86400" value="<?= (int) $cfg['offline_after_s'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_stale">Stale after (s)</label><input type="number" class="form-control" id="ea_stale" name="stale_after_s" min="3600" value="<?= (int) $cfg['stale_after_s'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_fd">Failures before an alert</label><input type="number" class="form-control" id="ea_fd" name="failure_debounce" min="1" max="20" value="<?= (int) $cfg['failure_debounce'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_rd">Successes before it recovers</label><input type="number" class="form-control" id="ea_rd" name="recovery_debounce" min="1" max="20" value="<?= (int) $cfg['recovery_debounce'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_ret">Check-in retention (days)</label><input type="number" class="form-control" id="ea_ret" name="retention_days" min="1" max="400" value="<?= (int) $cfg['retention_days'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_jret">Job history retention (days)</label><input type="number" class="form-control" id="ea_jret" name="job_retention_days" min="1" value="<?= (int) $cfg['job_retention_days'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_jo">Job output limit (bytes)</label><input type="number" class="form-control" id="ea_jo" name="job_output_max_bytes" min="1024" max="200000" value="<?= (int) $cfg['job_output_max_bytes'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_jt">Default job timeout (s)</label><input type="number" class="form-control" id="ea_jt" name="job_default_timeout_s" min="5" value="<?= (int) $cfg['job_default_timeout_s'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_jm">Maximum job timeout (s)</label><input type="number" class="form-control" id="ea_jm" name="job_max_timeout_s" min="30" value="<?= (int) $cfg['job_max_timeout_s'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_je">Job expires if not started (s)</label><input type="number" class="form-control" id="ea_je" name="job_expiry_s" min="60" value="<?= (int) $cfg['job_expiry_s'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_ja">Acknowledgement wait (s)</label><input type="number" class="form-control" id="ea_ja" name="job_ack_timeout_s" min="30" value="<?= (int) $cfg['job_ack_timeout_s'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_jn">Attempts (harmless jobs)</label><input type="number" class="form-control" id="ea_jn" name="job_max_attempts" min="1" max="10" value="<?= (int) $cfg['job_max_attempts'] ?>"></div>
                <div class="col-lg-3"><label class="form-label" for="ea_ttl">Longest enrollment token life (h)</label><input type="number" class="form-control" id="ea_ttl" name="enroll_max_ttl_h" min="1" max="720" value="<?= (int) $cfg['enroll_max_ttl_h'] ?>"></div>
                <div class="col-lg-6">
                    <label class="form-label" for="ea_pol">A device that matches no asset</label>
                    <select class="form-select" id="ea_pol" name="unmatched_policy">
                        <option value="approval" <?= $cfg['unmatched_policy'] === 'approval' ? 'selected' : '' ?>>Wait for an administrator to approve it (recommended)</option>
                        <option value="auto_create" <?= $cfg['unmatched_policy'] === 'auto_create' ? 'selected' : '' ?>>Create a new asset automatically</option>
                    </select>
                    <div class="form-text">A hostname match alone never links a device. Ambiguous matches always wait for approval.</div>
                </div>
            </div>
            <button type="submit" name="save_agent_settings" class="btn btn-primary mt-3"><i class="fas fa-save me-1"></i>Save settings</button>
        </form>
    </div>
</div>
<?php $eaTab('overview'); ?>
<?php
$ea_allow_linux = true;
if (($ea_q = @mysqli_query($mysqli, 'SELECT config_rmm_allow_linux FROM settings WHERE company_id = 1')) instanceof mysqli_result) {
    $ea_row = mysqli_fetch_row($ea_q);
    $ea_allow_linux = $ea_row === null || $ea_row[0] === null || (int) $ea_row[0] === 1;
}
$ea_allow_linux_forced = defined('EA_ALLOW_NON_WINDOWS') && EA_ALLOW_NON_WINDOWS === true;
?>
<div class="card mb-3" id="allow-linux">
    <div class="card-body">
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="form-check form-switch mb-1">
                <input type="checkbox" class="form-check-input" id="ea_allow_linux" name="allow_linux_enroll" value="1" <?= $ea_allow_linux || $ea_allow_linux_forced ? 'checked' : '' ?> <?= $ea_allow_linux_forced ? 'disabled' : '' ?>>
                <label class="form-check-label fw-semibold" for="ea_allow_linux">Allow Linux devices to enroll</label>
            </div>
            <div class="form-text mb-2">On by default. When off, a Linux computer that tries to enroll is refused ("device.os is invalid"); devices already enrolled are not affected.<?= $ea_allow_linux_forced ? ' Forced on by the EA_ALLOW_NON_WINDOWS setting in config.php.' : '' ?></div>
            <button type="submit" name="save_allow_linux" class="btn btn-sm btn-primary"<?= $ea_allow_linux_forced ? ' disabled' : '' ?>><i class="fas fa-save me-1"></i>Save</button>
        </form>
    </div>
</div>
<?php $eaTab('checks'); ?>
<div class="card mb-3" id="checks">
    <div class="card-header"><h4 class="card-title mb-0">Checks</h4></div>
    <div class="card-body"><div class="row g-3">
<?= rivetEaFormAttr(rivetChecksSimpleCard($csState, $csDefault, $checksText, $csErrors), 'ea_settings_form') ?>
    </div>
        <button form="ea_settings_form" type="submit" name="save_agent_settings" class="btn btn-primary mt-3"><i class="fas fa-save me-1"></i>Save settings</button>
        <hr>
        <form action="post.php" method="post" autocomplete="off" data-ea-reconcile>
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <p class="small text-muted mb-2">A check ticked for one OS is only sent to devices of that OS. A device keeps the result and any open alert of a check it no longer gets until it is cleaned up: this happens at the device's next check-in, and here at once for every device (including those that are offline). The alerts are resolved with the reason "This check no longer applies to the device" and no ticket is created. Safe to press again.</p>
            <button type="submit" name="reconcile_checks" value="1" class="btn btn-outline-secondary"><i class="fas fa-broom me-1" aria-hidden="true"></i>Clean up checks that no longer apply</button>
        </form>
    </div>
</div>
<?php $eaTab('security'); ?>
<div class="card mb-3" id="trust">
    <div class="card-header"><h4 class="card-title mb-0">Certificate and policy</h4></div>
    <div class="card-body"><div class="row g-3">
                <div class="col-12">
                    <label class="form-label" for="ea_ca">CA certificate (PEM, optional)</label>
                    <textarea form="ea_settings_form" class="form-control font-monospace" id="ea_ca" name="ca_pem" rows="4" maxlength="8000" placeholder="-----BEGIN CERTIFICATE-----"><?= $h($cfg['ca_pem'] ?? '') ?></textarea>
                    <div class="form-text">Only for servers whose certificate is issued by a private CA. Per-client installers embed it so the agent trusts this server. Leave empty when the certificate comes from a public CA. Public information, not a secret.</div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="ea_co">Coexistence and ownership policy (shown to technicians)</label>
                    <textarea form="ea_settings_form" class="form-control" id="ea_co" name="coexistence_policy" rows="3" maxlength="4000"><?= $h($cfg['coexistence_policy']) ?></textarea>
                    <div class="form-text">The agent never removes or reconfigures another RMM, antivirus/EDR, backup or remote-access agent. Retiring a device does not uninstall MeshCentral. Details: docs/ENDPOINT_AGENT.md.</div>
                </div>
    </div>
        <button form="ea_settings_form" type="submit" name="save_agent_settings" class="btn btn-primary mt-3"><i class="fas fa-save me-1"></i>Save settings</button>
    </div>
</div>

<?php
$ea_metric_devices = 0;
if (($ea_q = @mysqli_query($mysqli, 'SELECT COUNT(*) FROM endpoint_agent_devices WHERE retired_at IS NULL AND revoked_at IS NULL')) instanceof mysqli_result) {
    $ea_metric_devices = (int) (mysqli_fetch_row($ea_q)[0] ?? 0);
}
?>
<?php $eaTab('inventory'); ?>
<div class="card mb-3" id="inventory">
    <div class="card-header"><h4 class="card-title mb-0">Software inventory and history</h4></div>
    <div class="card-body">
        <p class="small text-muted">Agents of RivetCore 1.0.0-rc.9 or later can report the software installed on a device (registry uninstall entries on Windows; dpkg, rpm, snap and flatpak on Linux). Nothing is collected until this switch is on, and an agent only sends it after the server offers it, so the order of rollout is safe both ways. Switching it off makes agents stop within one check-in. The list shows on each device's asset page (Software tab) and feeds the fleet filters and the outdated-software report.</p>
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="form-check form-switch mb-3">
                <input type="checkbox" class="form-check-input" id="ea_inv_sw" name="inventory_software" value="1" <?= !empty($cfg['features']['inventory_software']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="ea_inv_sw">Collect installed software (<code>inventory_software</code>)</label>
                <div class="form-text">Off by default. Takes effect only while the RMM module itself is on.</div>
            </div>
            <div class="row g-3">
                <div class="col-sm-6 col-lg-4"><label class="form-label" for="ea_chd">Check history retention (days)</label>
                    <input type="number" class="form-control" id="ea_chd" name="check_history_days" min="0" max="365" value="<?= (int) ($cfg['limits']['check_history_days'] ?? 7) ?>" aria-describedby="ea_chd_h">
                    <div class="form-text" id="ea_chd_h">How long each check keeps its status trend (the sparkline on the device page). 0 records none. Default 7.</div></div>
                <div class="col-sm-6 col-lg-4"><label class="form-label" for="ea_shd">Software change history retention (days)</label>
                    <input type="number" class="form-control" id="ea_shd" name="software_history_days" min="1" max="3650" value="<?= (int) ($cfg['limits']['software_history_days'] ?? 365) ?>" aria-describedby="ea_shd_h">
                    <div class="form-text" id="ea_shd_h">How long installs, upgrades and removals are kept. Default 365.</div></div>
            </div>
            <div class="form-check form-switch mt-3">
                <input type="hidden" name="metrics_extended_present" value="1">
                <input type="checkbox" class="form-check-input" id="ea_mx" name="metrics_extended" value="1" <?= (int) ($cfg['limits']['metrics_extended'] ?? 1) === 1 ? 'checked' : '' ?> aria-describedby="ea_mx_h">
                <label class="form-check-label" for="ea_mx">Send extra health details</label>
                <div class="form-text" id="ea_mx_h">Memory and disk sizes, load per processor core, disk activity, network errors and battery. They fill the charts on the device page and add about 15 more readings per device per check-in. Turn it off to keep the smaller amount of history (<code>metrics_extended</code>). On by default.</div>
            </div>
            <div class="alert alert-info mt-3 mb-0" role="note" id="metric-history-note">
                <i class="fas fa-database me-1" aria-hidden="true"></i><strong>History is stored in the database.</strong>
                RivetMSP keeps CPU, memory, disk and network history for the Performance charts and the network bar: one summary row per metric per hour, and the newest reading of each, in <code>rmm_metric_hourly</code> and <code>rmm_metric_latest</code>.
                It is kept <strong><?= (int) \RivetCore\Rmm\Support\DatabaseMetricSink::DEFAULT_RETENTION_DAYS ?> days</strong> (fixed in RivetCore; the daily housekeeping prunes older rows). Plan on about <strong>12 rows per device per hour</strong>
                (roughly 290 a day, 4,000 per device at steady state, a few hundred KB). <?= $ea_metric_devices > 0 ? 'With ' . (int) $ea_metric_devices . ' enrolled device' . ($ea_metric_devices === 1 ? '' : 's') . ' that is about ' . number_format($ea_metric_devices * 290) . ' new rows a day and ' . number_format($ea_metric_devices * 4000) . ' at steady state.' : 'Enrolled devices are counted here once there are some.' ?>
                Check history (above) and the software change log are separate tables with their own retention. Capacity figures and the load-shedding thresholds are in the RivetCore document <code>docs/rmm/CAPACITY.md</code>, section 11.
            </div>
            <button type="submit" name="save_inventory_settings" class="btn btn-primary mt-3"><i class="fas fa-save me-1"></i>Save software settings</button>
        </form>
    </div>
</div>
<?php
// 26.10.38 (RivetCore rc.22): change monitoring. OFF by default; turning it on needs the storage acknowledgement. Only the switch lives here: the read-only Changes tab on the device page shows
// what is recorded; presets, custom watches and rules come in a later release (the agent-side defaults apply meanwhile).
$ea_chg_on = !empty($cfg['features']['change_monitor']);
?>
<div class="card mb-3" id="change-monitoring">
    <div class="card-header"><h4 class="card-title mb-0">Change monitoring</h4></div>
    <div class="card-body">
        <p class="small text-muted">Records what changed on a computer and when: watched configuration files and folders, registry values, local administrators and scheduled tasks (Windows). It is <strong>off by default</strong>, and an agent only reports after the server offers it. Recorded changes appear on the <em>Changes</em> tab of the device page. This release has the switch and the read-only list; choosing exactly what is watched comes in a later release.</p>
        <div class="alert alert-warning py-2 small" role="note"><i class="fas fa-database me-1" aria-hidden="true"></i><?= $h(\RivetCore\Rmm\Change\ChangeSettings::STORAGE_WARNING) ?></div>
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="form-check form-switch mb-2">
                <input type="checkbox" class="form-check-input" id="ea_chg_sw" name="change_monitor" value="1" <?= $ea_chg_on ? 'checked' : '' ?>>
                <label class="form-check-label" for="ea_chg_sw">Record changes on enrolled computers (<code>change_monitor</code>)</label>
            </div>
            <div class="form-check mb-2">
                <input type="checkbox" class="form-check-input" id="ea_chg_ack" name="accept_change_storage" value="1">
                <label class="form-check-label" for="ea_chg_ack">I understand what is stored and where (needed to turn it on)</label>
            </div>
            <button type="submit" name="save_change_monitor" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save change monitoring</button>
        </form>
    </div>
</div>

<?php
// RMM Phase 2 and 3 (RivetCore 1.0.0-rc.10): policies, script library with schedules and approvals, and alerting. Each sub-switch is off by default.
// Code deployed before the database update (the tables and columns of DB 2.6.84 are not there yet): the card still renders, with the defaults.
try {
    $autoStorm = (array) ($rmm->alertingActions()->settings(rivetRmmPrincipal((int) $session_user_id, (string) $session_name))->data['storm'] ?? []);
} catch (\Throwable) {
    $autoStorm = [];
}
$autoSettingsRes = @mysqli_query($mysqli, 'SELECT config_rmm_approve_scripts_lvl3 AS a, config_rmm_escalation_contact AS c FROM settings WHERE company_id = 1');
$autoSettings = ($autoSettingsRes ? mysqli_fetch_assoc($autoSettingsRes) : null) ?: ['a' => 0, 'c' => ''];
$autoLimits = (array) $cfg['limits'];
?>
<?php $eaTab('security'); ?>
<div class="card mb-3" id="automation">
    <div class="card-header"><h4 class="card-title mb-0">Policies, scripts and alerting</h4></div>
    <div class="card-body">
        <p class="small text-muted">Three optional parts of the endpoint agent, each off until you switch it on. Roll out an agent of RivetCore 1.0.0-rc.10 or later first: older agents keep working, they simply do not use the new parts. Each switch shows an Endpoints menu entry for the technicians who may use it, and takes effect only while the RMM module itself is on. Switching one off stops it within one check-in and keeps everything you created.</p>
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="form-check form-switch mb-2">
                            <input type="checkbox" class="form-check-input" id="ea_sw_policies" name="feature_policies" value="1" <?= !empty($cfg['features']['policies']) ? 'checked' : '' ?> aria-describedby="ea_sw_policies_h">
                            <label class="form-check-label fw-semibold" for="ea_sw_policies">Policies (<code>policies</code>)</label>
                        </div>
                        <p class="small text-muted mb-0" id="ea_sw_policies_h">Settings and check templates assigned to everything, a client, a site, a group, a tag or one device; the most specific wins. <strong>Cost:</strong> one extra database query per check-in (the same however many policies exist), plus re-signing the device's check list. No other work while it is off.</p>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="form-check form-switch mb-2">
                            <input type="checkbox" class="form-check-input" id="ea_sw_scripts" name="feature_scripts" value="1" <?= !empty($cfg['features']['scripts']) ? 'checked' : '' ?> aria-describedby="ea_sw_scripts_h">
                            <label class="form-check-label fw-semibold" for="ea_sw_scripts">Scripts: library, schedules and approvals (<code>scripts</code>)</label>
                        </div>
                        <p class="small text-muted mb-0" id="ea_sw_scripts_h">Signed, versioned scripts with parameters, runs on a device, tag, group or client, schedules, a second person's approval and custom fields. <strong>Cost:</strong> the scheduler runs from the minute cron: about 4 database statements per device per scheduled run (a daily schedule on 5,000 devices adds about 5,000 job rows a day), and nothing runs between schedules. Scripts run as SYSTEM or root on the device.</p>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="form-check form-switch mb-2">
                            <input type="checkbox" class="form-check-input" id="ea_sw_alerting" name="feature_alerting" value="1" <?= !empty($cfg['features']['alerting']) ? 'checked' : '' ?> aria-describedby="ea_sw_alerting_h">
                            <label class="form-check-label fw-semibold" for="ea_sw_alerting">Alerting (<code>alerting</code>)</label>
                        </div>
                        <p class="small text-muted mb-0" id="ea_sw_alerting_h">Warning and critical thresholds, flap detection, maintenance windows, device dependencies, alert storm control and escalation. <strong>Cost:</strong> a healthy check-in costs nothing extra; a check with thresholds or flap detection adds one batched read, and a write only when its state changes (about 2 to 5 extra statements per check-in at worst). Escalation is worked by the minute cron, never inside a check-in.</p>
                    </div>
                </div>
            </div>
            <h6 class="mt-4">Approvals</h6>
            <div class="form-check form-switch mb-2">
                <input type="checkbox" class="form-check-input" id="ea_apr3" name="approve_scripts_lvl3" value="1" <?= (int) $autoSettings['a'] === 1 ? 'checked' : '' ?> aria-describedby="ea_apr3_h">
                <label class="form-check-label" for="ea_apr3">Technicians with RMM scripts level 3 may approve runs</label>
                <div class="form-text" id="ea_apr3_h">Administrators can always approve. A request is never approved by the person who made it, so a second person is always needed. Off by default.</div>
            </div>
            <div class="row g-3">
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_apb">Approval needed above (devices)</label>
                    <input type="number" class="form-control" id="ea_apb" name="approval_bulk_threshold" min="0" max="100000" value="<?= (int) ($autoLimits['approval_bulk_threshold'] ?? 0) ?>" aria-describedby="ea_apb_h">
                    <div class="form-text" id="ea_apb_h">A run or schedule on more devices than this needs a second person. 0 means never (a script marked "requires approval" always does).</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_ape">Approval request expires after (hours)</label>
                    <input type="number" class="form-control" id="ea_ape" name="approval_expiry_h" min="1" max="720" value="<?= (int) ($autoLimits['approval_expiry_h'] ?? 48) ?>">
                    <div class="form-text">Default 48.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_asb">Scheduled jobs per minute</label>
                    <input type="number" class="form-control" id="ea_asb" name="schedule_batch" min="10" max="5000" value="<?= (int) ($autoLimits['schedule_batch'] ?? 200) ?>" aria-describedby="ea_asb_h">
                    <div class="form-text" id="ea_asb_h">Most jobs one scheduler pass queues. 200 reaches 5,000 devices in about 25 minutes. Halved or paused automatically when the server is under load.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_abr">Most devices in one run</label>
                    <input type="number" class="form-control" id="ea_abr" name="bulk_run_max" min="1" max="100000" value="<?= (int) ($autoLimits['bulk_run_max'] ?? 1000) ?>">
                    <div class="form-text">A larger run is refused. Default 1000.</div></div>
            </div>
            <h6 class="mt-4">Alerting</h6>
            <div class="row g-3">
                <div class="col-lg-6"><label class="form-label" for="ea_esc">Escalation contact</label>
                    <textarea class="form-control" id="ea_esc" name="escalation_contact" rows="2" maxlength="600" aria-describedby="ea_esc_h"><?= $h((string) $autoSettings['c']) ?></textarea>
                    <div class="form-text" id="ea_esc_h">Email addresses or user ids, separated by commas. Told whenever an escalation step reaches nobody, and copied on every critical alert. Escalation steps themselves are set under Endpoints &rarr; Escalation policies. A critical alert that escalates also opens (or reuses) a ticket.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_sc">Storm control: alerts per client</label>
                    <input type="number" class="form-control" id="ea_sc" name="storm_client_max" min="0" max="1000000" value="<?= (int) ($autoStorm['storm_client_max'] ?? 100) ?>" aria-describedby="ea_sc_h">
                    <div class="form-text" id="ea_sc_h">Most alerts one client may open in 10 minutes; the rest wait and one summary alert says so. 0 turns the limit off. Default 100.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_sg">Storm control: alerts in total</label>
                    <input type="number" class="form-control" id="ea_sg" name="storm_global_max" min="0" max="1000000" value="<?= (int) ($autoStorm['storm_global_max'] ?? 500) ?>">
                    <div class="form-text">Across all clients in 10 minutes. Default 500.</div></div>
            </div>
            <input type="hidden" name="storm_global_window_s" value="<?= (int) ($autoStorm['storm_global_window_s'] ?? 600) ?>">
            <input type="hidden" name="storm_client_window_s" value="<?= (int) ($autoStorm['storm_client_window_s'] ?? 600) ?>">
            <button type="submit" name="save_automation_settings" class="btn btn-primary mt-3"><i class="fas fa-save me-1"></i>Save policies, scripts and alerting settings</button>
        </form>
    </div>
</div>

<?php
// RivetCore 1.0.0-rc.20 (RMM Phase 4): patch management. Off by default; the numbers are the limits of the module (Core validates them).
$patchLimits = (array) $cfg['limits'];
$patchLive = (int) ($patchLimits['patch_live_install'] ?? 0) === 1;
?>
<?php $eaTab('patching'); ?>
<div class="card mb-3" id="patching">
    <div class="card-header"><h4 class="card-title mb-0">Patch management</h4></div>
    <div class="card-body">
        <p class="small text-muted">Detect first, install gated. A device reports which updates it is missing; a person (or a rule you wrote) approves them; an installation happens only for approved updates, only where a patch policy allows it, only inside its install window and never faster than the limits below. The agent never restarts a machine by itself. Needs an agent of RivetCore 1.0.0-rc.20 (agent 0.8.0) or later; older agents keep working and are never offered a patch job. Switching it off stops it within one check-in and keeps everything you created.</p>
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="form-check form-switch mb-2">
                <input type="checkbox" class="form-check-input" id="ea_sw_patching" name="feature_patching" value="1" <?= !empty($cfg['features']['patching']) ? 'checked' : '' ?> aria-describedby="ea_sw_patching_h">
                <label class="form-check-label fw-semibold" for="ea_sw_patching">Patch management (<code>patching</code>)</label>
            </div>
            <p class="small text-muted" id="ea_sw_patching_h"><strong>Cost:</strong> every device is asked for its list of missing updates about once a day (a short read-only check, no download), and the list and the install history are kept in the database. It installs nothing by itself until you assign a patch policy that allows it, approve updates, and switch on live installs. Switching it on adds "Patch compliance", "Patch approvals" and "Patch policies" to the Endpoints menu (shown to technicians who may view patch status) and a Patches tab to each device. <strong>The Windows install path has not been run on a real machine yet:</strong> start with a dry run on one pilot machine.</p>
            <div class="row g-3">
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_ps_h">Scan every (hours)</label>
                    <input type="number" class="form-control" id="ea_ps_h" name="patch_scan_hours" min="1" max="168" value="<?= (int) round(((int) ($patchLimits['patch_scan_interval_s'] ?? 86400)) / 3600) ?>">
                    <div class="form-text">Default 24. Scans are spread so a fleet never scans at once.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_ps_o">Overdue after (days)</label>
                    <input type="number" class="form-control" id="ea_ps_o" name="patch_overdue_days" min="1" max="365" value="<?= (int) ($patchLimits['patch_overdue_days'] ?? 14) ?>">
                    <div class="form-text">A critical or security update missing longer than this makes a device non-compliant (twice this is a failure).</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_ps_m">Installs at once, all clients</label>
                    <input type="number" class="form-control" id="ea_ps_m" name="patch_max_installs" min="1" max="10000" value="<?= (int) ($patchLimits['patch_max_installs'] ?? 25) ?>">
                    <div class="form-text">Default 25.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_ps_c">Installs at once, per client</label>
                    <input type="number" class="form-control" id="ea_ps_c" name="patch_max_installs_per_client" min="1" max="1000" value="<?= (int) ($patchLimits['patch_max_installs_per_client'] ?? 5) ?>">
                    <div class="form-text">Default 5.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_ps_y">Keep history (days)</label>
                    <input type="number" class="form-control" id="ea_ps_y" name="patch_history_days" min="30" max="3650" value="<?= (int) ($patchLimits['patch_history_days'] ?? 365) ?>">
                    <div class="form-text">Default 365.</div></div>
            </div>
            <h6 class="mt-4">Live installs</h6>
            <div class="form-check form-switch mb-1">
                <input type="checkbox" class="form-check-input" id="ea_ps_live" name="patch_live_install" value="1" <?= $patchLive ? 'checked' : '' ?> aria-describedby="ea_ps_live_h">
                <label class="form-check-label" for="ea_ps_live">Let the scheduler install approved updates</label>
            </div>
            <div class="form-text mb-2" id="ea_ps_live_h">Off (the default): the scheduler queues dry runs only, one a day per device. This switch gates ONLY the scheduler's automatic installs across the fleet: a technician with the install right can still press <strong>Install now</strong> on ONE device's Patches tab (with their own confirmation, written to the audit log). On: devices whose patch policy allows installing install their approved updates inside the policy's window, within the limits above.</div>
            <div class="form-check mb-2">
                <input type="checkbox" class="form-check-input" id="ea_ps_liveok" name="patch_live_confirm" value="1">
                <label class="form-check-label" for="ea_ps_liveok">I understand that updates will be installed on devices without anyone clicking Install. (Needed only when turning this on.)</label>
            </div>
            <button type="submit" name="save_patching_settings" class="btn btn-primary mt-2"><i class="fas fa-save me-1"></i>Save patch management settings</button>
        </form>
    </div>
</div>

<?php
// RivetCore 1.0.0-rc.21 (RMM Phase 5): software deployment and reporting. Off by default; the numbers are the limits of the module (Core validates them).
$swLimits = (array) $cfg['limits'];
$swLive = (int) ($swLimits['software_live_install'] ?? 0) === 1;
?>
<?php $eaTab('software'); ?>
<div class="card mb-3" id="software-deployment">
    <div class="card-header"><h4 class="card-title mb-0">Software deployment</h4></div>
    <div class="card-body">
        <p class="small text-muted">Install what you assigned, check that it is there, and show the difference. You keep a catalog of packages (a Windows MSI or EXE pinned by its SHA-256 hash, or a package from the machine's own signed apt or dnf repositories), assign a package to everyone, a client, a site, a group, a tag or one device, and a report shows deployed against expected. An installer can only come from a host an administrator listed on the Software catalog page. Needs an agent of RivetCore 1.0.0-rc.21 or later; older agents keep working and are never offered a software job. Switching it off stops it within one check-in and keeps everything you created.</p>
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="form-check form-switch mb-2">
                <input type="checkbox" class="form-check-input" id="ea_sw_software" name="feature_software_deploy" value="1" <?= !empty($cfg['features']['software_deploy']) ? 'checked' : '' ?> aria-describedby="ea_sw_software_h">
                <label class="form-check-label fw-semibold" for="ea_sw_software">Software deployment (<code>software_deploy</code>)</label>
            </div>
            <p class="small text-muted" id="ea_sw_software_h"><strong>Cost:</strong> the catalog keeps a package list. Once you assign a package, every device in that scope is asked what it has about once a day (a short read-only check) and the answer is stored. Nothing is installed until you switch on live installs below; until then you only see what would be installed. Switching it on adds "Software catalog", "Software assignments" and "Software report" to the Endpoints menu (shown to technicians who may view software status) and a Deployment tab to each device. <strong>The Windows install path (MSI, EXE, the pinned download) has not been run on a real machine yet:</strong> add the installer host, run a dry run first, start with one machine in the pilot ring and a small package.</p>
            <div class="row g-3">
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_sd_h">Ask each device every (hours)</label>
                    <input type="number" class="form-control" id="ea_sd_h" name="software_detect_hours" min="1" max="168" value="<?= (int) round(((int) ($swLimits['software_detect_interval_s'] ?? 86400)) / 3600) ?>">
                    <div class="form-text">What does it have? Default 24. Spread so a fleet never answers at once.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_sd_m">Installs at once, all clients</label>
                    <input type="number" class="form-control" id="ea_sd_m" name="software_max_installs" min="1" max="10000" value="<?= (int) ($swLimits['software_max_installs'] ?? 25) ?>">
                    <div class="form-text">Default 25.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_sd_c">Installs at once, per client</label>
                    <input type="number" class="form-control" id="ea_sd_c" name="software_max_installs_per_client" min="1" max="1000" value="<?= (int) ($swLimits['software_max_installs_per_client'] ?? 5) ?>">
                    <div class="form-text">Default 5.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_sd_y">Keep history (days)</label>
                    <input type="number" class="form-control" id="ea_sd_y" name="software_deploy_history_days" min="30" max="3650" value="<?= (int) ($swLimits['software_deploy_history_days'] ?? 365) ?>">
                    <div class="form-text">Default 365.</div></div>
            </div>
            <h6 class="mt-4">Live installs</h6>
            <div class="form-check form-switch mb-1">
                <input type="checkbox" class="form-check-input" id="ea_sd_live" name="software_live_install" value="1" <?= $swLive ? 'checked' : '' ?> aria-describedby="ea_sd_live_h">
                <label class="form-check-label" for="ea_sd_live">Let the scheduler install and remove software</label>
            </div>
            <div class="form-text mb-2" id="ea_sd_live_h">Off (the default): the scheduler queues dry runs only, one a day per device and package. This switch gates ONLY the scheduler's automatic installs and removals across the fleet: a technician with the deploy right can still press <strong>Install now</strong> on ONE device's Deployment tab (with their own confirmation, written to the audit log). On: devices that an assignment reaches (after their ring's delay, outside a "leave this device alone" window, within the limits above) get the package installed or removed without anyone clicking Install. Removing an assignment never uninstalls anything. A package marked "two people" always needs a second person for every assignment and every manual run.</div>
            <div class="form-check mb-2">
                <input type="checkbox" class="form-check-input" id="ea_sd_liveok" name="software_live_confirm" value="1">
                <label class="form-check-label" for="ea_sd_liveok">I understand that software will be installed on and removed from devices without anyone clicking Install. (Needed only when turning this on.)</label>
            </div>
            <button type="submit" name="save_software_settings" class="btn btn-primary mt-2"><i class="fas fa-save me-1"></i>Save software deployment settings</button>
        </form>
    </div>
</div>

<?php
// RivetCore 1.0.0-rc.29 (migration 0036): hypervisor visibility. Off by default; covers Proxmox VE and Hyper-V only. The numbers are the limits of the module
// (Core validates them, including the two cross-field rules: the storage warning percent cannot be above the critical one, and the summary interval cannot
// be above the full one). NEVER RUN AGAINST A REAL PROXMOX VE OR HYPER-V HOST before reading vendor/rivet/rivet-core/docs/rmm/HYPERVISORS.md section 9: start
// with one pilot host.
$hvLimits = (array) $cfg['limits'];
?>
<?php $eaTab('hypervisor'); ?>
<div class="card mb-3" id="hypervisor">
    <div class="card-header"><h4 class="card-title mb-0">Hypervisor visibility</h4></div>
    <div class="card-body">
        <p class="small text-muted">A hypervisor host used to be "just a server"; its guests were invisible. With this on, an agent running on a Proxmox VE or Hyper-V host also reports its guests, storage and cluster, read-only (no VM configuration, no console, no credential is ever read: vendor/rivet/rivet-core/docs/rmm/HYPERVISORS.md section 3). Needs an agent of RivetCore 1.0.0-rc.29 or later; older agents keep working and never report anything here. Switching it on adds "Hypervisors" to the Endpoints menu (shown to technicians who may view hypervisor hosts). <strong>Nothing here has been run against a real Proxmox VE or Hyper-V host:</strong> try one host first.</p>
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="form-check form-switch mb-2">
                <input type="checkbox" class="form-check-input" id="ea_sw_hypervisor" name="feature_hypervisor" value="1" <?= !empty($cfg['features']['hypervisor']) ? 'checked' : '' ?> aria-describedby="ea_sw_hypervisor_h">
                <label class="form-check-label fw-semibold" for="ea_sw_hypervisor">Hypervisor visibility (<code>hypervisor</code>)</label>
            </div>
            <p class="small text-muted" id="ea_sw_hypervisor_h"><strong>Cost:</strong> a host that announces the capability is offered a signed configuration and then reports a full list of its guests every "Full report" interval below, and a short summary of state changes in between; the data is kept in four tables and purged after "Keep history" days. A machine that is not a hypervisor is asked once every 10 minutes whether it is one (one cheap check) and otherwise sends nothing.</p>
            <div class="row g-3">
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_full">Full report every (seconds)</label>
                    <input type="number" class="form-control" id="ea_hv_full" name="hypervisor_full_interval_s" min="300" max="86400" value="<?= (int) ($hvLimits['hypervisor_full_interval_s'] ?? 600) ?>">
                    <div class="form-text">Default 600 (10 minutes).</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_summary">Summary report every (seconds)</label>
                    <input type="number" class="form-control" id="ea_hv_summary" name="hypervisor_summary_interval_s" min="60" max="600" value="<?= (int) ($hvLimits['hypervisor_summary_interval_s'] ?? 120) ?>">
                    <div class="form-text">Default 120. Cannot be above the full interval.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_maxvms">VMs per host, at most</label>
                    <input type="number" class="form-control" id="ea_hv_maxvms" name="hypervisor_max_vms" min="1" max="1000" value="<?= (int) ($hvLimits['hypervisor_max_vms'] ?? 1000) ?>">
                    <div class="form-text">Default 1000.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_retention">Keep history (days)</label>
                    <input type="number" class="form-control" id="ea_hv_retention" name="hypervisor_retention_days" min="1" max="3650" value="<?= (int) ($hvLimits['hypervisor_retention_days'] ?? 30) ?>">
                    <div class="form-text">Default 30. A missing VM or storage is purged after this long.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_history">State changes kept per VM</label>
                    <input type="number" class="form-control" id="ea_hv_history" name="hypervisor_history_per_vm" min="1" max="500" value="<?= (int) ($hvLimits['hypervisor_history_per_vm'] ?? 20) ?>">
                    <div class="form-text">Default 20.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_snap">Snapshot old after (days)</label>
                    <input type="number" class="form-control" id="ea_hv_snap" name="hypervisor_snapshot_days" min="1" max="365" value="<?= (int) ($hvLimits['hypervisor_snapshot_days'] ?? 7) ?>">
                    <div class="form-text">Default 7.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_backup">Backup stale after (days)</label>
                    <input type="number" class="form-control" id="ea_hv_backup" name="hypervisor_backup_days" min="1" max="365" value="<?= (int) ($hvLimits['hypervisor_backup_days'] ?? 2) ?>">
                    <div class="form-text">Default 2.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_resolve">A stopped VM resolves after (hours)</label>
                    <input type="number" class="form-control" id="ea_hv_resolve" name="hypervisor_vm_down_resolve_h" min="1" max="720" value="<?= (int) ($hvLimits['hypervisor_vm_down_resolve_h'] ?? 24) ?>">
                    <div class="form-text">Default 24. Taken as switched off on purpose after this long.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_warn">Storage warning at (%)</label>
                    <input type="number" class="form-control" id="ea_hv_warn" name="hypervisor_storage_warn_pct" min="1" max="100" value="<?= (int) ($hvLimits['hypervisor_storage_warn_pct'] ?? 85) ?>">
                    <div class="form-text">Default 85. Cannot be above the critical percent.</div></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label" for="ea_hv_crit">Storage critical at (%)</label>
                    <input type="number" class="form-control" id="ea_hv_crit" name="hypervisor_storage_crit_pct" min="1" max="100" value="<?= (int) ($hvLimits['hypervisor_storage_crit_pct'] ?? 95) ?>">
                    <div class="form-text">Default 95.</div></div>
            </div>
            <h6 class="mt-4">Alert classes</h6>
            <p class="small text-muted">Each class can be switched off on its own while the module stays on. The event still fires for audit purposes; only the check (and so the alert) is not raised.</p>
            <div class="row g-2">
                <?php foreach (['hypervisor_alert_vm_down' => 'A VM stops unexpectedly', 'hypervisor_alert_backup' => 'A VM\'s backup failed or is stale', 'hypervisor_alert_snapshot' => 'A snapshot is old',
                    'hypervisor_alert_storage' => 'Storage is low on space', 'hypervisor_alert_pool' => 'A ZFS pool or Ceph is degraded', 'hypervisor_alert_quorum' => 'A cluster lost quorum'] as $flag => $label) { ?>
                <div class="col-sm-6 col-lg-4 form-check form-switch">
                    <input type="checkbox" class="form-check-input" id="ea_<?= $flag ?>" name="<?= $flag ?>" value="1" <?= (int) ($hvLimits[$flag] ?? 1) === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label" for="ea_<?= $flag ?>"><?= $h($label) ?></label>
                </div>
                <?php } ?>
            </div>
            <button type="submit" name="save_hypervisor_settings" class="btn btn-primary mt-3"><i class="fas fa-save me-1"></i>Save hypervisor visibility settings</button>
        </form>
    </div>
</div>

<?php
// RivetCore 1.0.0-rc.11 (RMM Phases 6 and 8 and the scale work): the data for the cards below is read here, the cards are printed by rivetRmmUiScaleCards() (includes/rmm_scale_cards.php).
// Each part is off by default and is guarded so this page still loads on a database that has not been updated yet.
$rmm_scale_scripts = true;
$scaleCtx = ['csrf' => $csrf, 'module_on' => $moduleOn, 'features' => (array) $cfg['features'], 'msg' => [], 'old' => []];
foreach (['remote-tools', 'file-transfer', 'log-collection', 'scale', 'partitioning', 'data-store', 'ext-store'] as $__card) {
    [$scaleCtx['msg'][$__card], $scaleCtx['old'][$__card]] = rivetRmmScaleTake($__card);
}
$scaleCtx['rs'] = $rmm->remoteSettings()->summary();
$scaleCtx['rmm_admin'] = rivetRmmLogPresetAdmin((int) $session_user_id, $mysqli);
$__lvl3 = @mysqli_fetch_row(@mysqli_query($mysqli, 'SELECT config_rmm_remote_manage_lvl3 FROM settings WHERE company_id = 1'));
$scaleCtx['lvl3'] = (int) ($__lvl3[0] ?? 0) === 1;
$scaleCtx['caps'] = ['total' => null, 'services' => 0, 'processes' => 0, 'logs' => 0];
try {
    $__cap = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT COUNT(*) AS n, COALESCE(SUM(s.capabilities_json LIKE '%\"remote:services\"%'), 0) AS a, COALESCE(SUM(s.capabilities_json LIKE '%\"remote:processes\"%'), 0) AS b,
        COALESCE(SUM(s.capabilities_json LIKE '%\"logs:collect\"%'), 0) AS c FROM endpoint_agent_devices d LEFT JOIN rmm_device_state s ON s.device_id = d.device_id WHERE d.revoked_at IS NULL AND d.retired_at IS NULL"));
    if ($__cap) {
        $scaleCtx['caps'] = ['total' => (int) $__cap['n'], 'services' => (int) $__cap['a'], 'processes' => (int) $__cap['b'], 'logs' => (int) $__cap['c']];
    }
} catch (\Throwable) {
    // table not there yet
}
$scaleCtx['transfer'] = rivetRmmTransferDirStatus((int) $scaleCtx['rs']['limits']['transfer_store_max_bytes']);
$__lim = $rmm->settings()->limits();
$scaleCtx['scale'] = ['limits' => $__lim, 'ingest_mode' => (string) ($rmm->settings()->get()['ingest_mode'] ?? 'sync'), 'cache_shared' => $rmm->cache()->shared(),
    'bucket_suggestion' => rivetRmmScaleBucketSuggestion($mysqli, (int) ($rmm->settings()->get()['check_in_interval_s'] ?? 300))];
// Partitioning: MariaDB-only (RivetCore 1.0.0-rc.39/40 UPGRADING.md - "the partition tool pages describe
// MariaDB... moving those pages is phase 4"; PostgreSQL's own housekeeping manages its partitions, there is
// nothing here to probe or convert). $__dataStoreIsMariaDb also gates the "Convert" action itself in
// admin/post/settings_endpoint_agent.php.
$__dataStoreIsMariaDb = $rmm->settings()->dataStore() === \RivetCore\Rmm\Store\RmmDataStoreKind::MARIADB;
$__probe = null;
$__probeAt = null;
if ($__dataStoreIsMariaDb) {
try {
    $__ps = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT detail, updated_at FROM rmm_storage_state WHERE name = 'partition_probe'"));
    $__d = $__ps && is_string($__ps['detail']) ? json_decode($__ps['detail'], true) : null;
    if (is_array($__d)) {
        $__probe = $__d;
        $__probeAt = rivetRmmTime((string) ($__d['at'] ?? $__ps['updated_at']), true, true, 'Y-m-d H:i:s') ?: null;   // UTC in storage, shown in company time
    }
} catch (\Throwable) {
    $__probe = null;
}
$__rows = [];
try {
    $__r = mysqli_query($mysqli, "SELECT TABLE_NAME AS t, COALESCE(TABLE_ROWS, 0) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('" . implode("','", array_keys(RIVET_RMM_PARTITION_TABLES)) . "')");
    while ($__r && ($__row = mysqli_fetch_assoc($__r))) {
        $__rows[$__row['t']] = (int) $__row['n'];
    }
} catch (\Throwable) {
}
$__stor = ['tables' => [], 'rollup_watermark' => null, 'rollup_behind_days' => null];
try {
    $__stor = $rmm->capacity()->storage($__lim);
} catch (\Throwable) {
}
$scaleCtx['partition'] = ['words' => $__probe === null ? null : rivetRmmScaleProbeWords($__probe), 'probe_at' => $__probeAt, 'tables' => [],
    'rollup' => ['watermark' => $__stor['rollup_watermark'] ?? null, 'behind_days' => (int) ($__stor['rollup_behind_days'] ?? 0)]];
foreach (array_keys(RIVET_RMM_PARTITION_TABLES) as $__t) {
    $__parts = [];
    try {
        $__parts = $rmm->partitions()->partitions($__t);
    } catch (\Throwable) {
    }
    $scaleCtx['partition']['tables'][$__t] = ['partitions' => $__parts, 'rows' => $__rows[$__t] ?? 0, 'retention_days' => (int) ($__stor['tables'][$__t]['retention_days'] ?? 0)];
}
} else {
    // PostgreSQL: no partition probe/convert (there is nothing to convert), but still show the retention
    // tiers through the store-API-aware accessor so the page is not simply blank.
    $__tiers = [];
    try {
        $__tiers = $rmm->dataStores()->maintenance()->tiers($__lim, []);
    } catch (\Throwable) {
    }
    $scaleCtx['partition'] = ['words' => null, 'probe_at' => null, 'tables' => [], 'rollup' => ['watermark' => null, 'behind_days' => 0],
        'not_applicable' => true, 'tiers' => $__tiers];
}
$__flags = rivetRmmExtStoreFlags($mysqli);
$__buf = ['batches' => 0, 'points' => 0, 'oldest' => null, 'max_attempts' => 0, 'last_error' => null];
if ($__flags['enabled']) {
    try {
        $__b = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT COUNT(*) AS n, COALESCE(SUM(points), 0) AS p, MIN(created_at) AS o, COALESCE(MAX(attempts), 0) AS a FROM rmm_metric_outbox'));
        $__e = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT last_error FROM rmm_metric_outbox WHERE last_error IS NOT NULL AND last_error <> '' ORDER BY attempts DESC, outbox_id DESC LIMIT 1"));
        $__buf = ['batches' => (int) ($__b['n'] ?? 0), 'points' => (int) ($__b['p'] ?? 0), 'oldest' => $__b['o'] ?? null, 'max_attempts' => (int) ($__b['a'] ?? 0), 'last_error' => $__e['last_error'] ?? null];
    } catch (\Throwable) {
    }
}
$scaleCtx['ext'] = ['flags' => $__flags, 'buffer' => $__buf];
// RivetCore 1.0.0-rc.40/41 RMM data store (phase 4 of #89, docs/rmm/POSTGRES.md section 13-16): Administration > RMM > Data store.
// DataStoreSwitch::status() degrades gracefully (bare setting only) on a database that has not run migrations 0042-0044 yet.
require_once dirname(__DIR__) . '/includes/rmm_data_store_ui.php';
$scaleCtx['ds'] = ['csrf' => $csrf, 'msg' => $scaleCtx['msg']['data-store'], 'old' => $scaleCtx['old']['data-store'], 'status' => $rmm->dataStoreSwitch()->status(),
    // DB 2.6.115, edition-owned (never a Core table): when the stored PostgreSQL password was last rotated, for the "Change password" sub-card.
    'last_changed' => rivetRmmPgCredentialLastChanged($mysqli)];
foreach (preg_split('/(?=<div class="card mb-3 rmm-scale-card" id=")/', rivetRmmUiScaleCards($scaleCtx), -1, PREG_SPLIT_NO_EMPTY) as $__chunk) {
    $eaTab(preg_match('/id="(remote-tools|file-transfer)"/', $__chunk) ? 'remote' : 'inventory');
    echo $__chunk;
}
?>

<?php
// 26.10.28: Agent updates. The page only READS the cached list here; GitHub is asked by the Check for updates button, by Publish, and (when the badge is on and the list is
// more than six hours old) once per page load at most every 15 minutes, with a short time limit so an offline server never holds the page.
$eaTab('updates');
$feed = new \RivetMsp\AgentFeed\Feed($mysqli);
if ($feed->ready()) {
    if ($feed->badgeOn() && ((int) ($_SESSION['rmm_feed_auto'] ?? 0)) < time() - 900) {
        $_SESSION['rmm_feed_auto'] = time();
        $__c = $feed->cached();
        if ($__c === null || time() - $__c['fetched_at'] > \RivetMsp\AgentFeed\Feed::CACHE_TTL_S) {
            $feed->refresh(false, 4);
        }
    }
    [$feedMsg] = rivetRmmScaleTake('agent-updates');
    $feedSteps = $_SESSION['rmm_feed_steps'] ?? [];
    unset($_SESSION['rmm_feed_steps']);
    echo rivetAgentFeedCard($feed->view(), $feedMsg, is_array($feedSteps) ? $feedSteps : [], (string) $csrf, ['service_ready' => ($cfg['service_base'] ?? null) !== null, 'build' => ($__bv = (new \RivetMsp\AgentFeed\Build($feed))->view()),
        'local' => \RivetMsp\AgentFeed\rivetLocalBuildView(\RivetMsp\AgentFeed\rivetLocalBuild($mysqli, $rmm), $feed, rtrim((string) (($cfg['service_base'] ?? null) ?: ($config_base_url ? 'https://' . $config_base_url : '')), '/') . '/api/v1/agent_build_host', $__bv, $feed->published()['highest'])]);
} else {
    echo '<div class="card mb-3" id="agent-updates"><div class="card-header"><h4 class="card-title mb-0">Agent updates</h4></div><div class="card-body"><div class="alert alert-warning mb-0">Run the database update first (Administration &rarr; Updates, DB 2.6.98), then reload this page.</div></div></div>';
}
?>

<?php $eaTab('updates'); ?>
<div class="card mb-3" id="binaries">
    <div class="card-header"><h4 class="card-title mb-0">Agent binaries</h4></div>
    <div class="card-body">
        <p class="small text-muted">Upload the Windows agent executable (unstamped, as built by <code>make build</code>) for each architecture. The server checks the PE header, the machine type and that the file is not already an installer, and stores it outside the web-served area. The <strong>current</strong> binary per architecture is what per-department installers are made from; offering a binary as an update lets enrolled agents fetch it from this server. Set the platform to <strong>Linux</strong> to publish the Linux agent (<code>rivetit-agent-linux-amd64</code> / <code>-arm64</code>) as the self-update of enrolled Linux devices: the server then checks for a 64-bit Linux program for that CPU that contains the version you enter. Every binary and release belongs to one platform, so a Linux device is never offered a Windows executable or the other way round. Largest accepted upload: <strong><?= $h(BinaryStore::human($uploadLimit)) ?></strong> (the lower of the <?= $h(BinaryStore::human($rmm->binaryStore()->maxBytes())) ?> cap, PHP <code>upload_max_filesize</code> <?= $h(ini_get('upload_max_filesize')) ?> and <code>post_max_size</code> <?= $h(ini_get('post_max_size')) ?>). Larger or automated uploads: <code>scripts/endpoint_agent_publish.php</code>.</p>
        <form action="post.php" method="post" enctype="multipart/form-data" class="mb-3" autocomplete="off" id="bn_form">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <label for="bn_file" id="bn_drop" class="d-block border border-2 rounded p-4 text-center mb-2" style="border-style:dashed !important;cursor:pointer">
                <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2 d-block" aria-hidden="true"></i>
                <span class="d-block fw-bold">Drop the agent files here, or click to choose them</span>
                <span class="d-block small text-muted">Add the x64 and the ARM64 build together. The version and architecture are read from the file name (for example <code>rivetit-agent-1.4.2-windows-amd64.exe</code>); you can correct them below.</span>
                <input type="file" class="visually-hidden" id="bn_file" name="agent_binary[]" accept=".exe" multiple>
            </label>
            <div id="bn_rows" class="mb-2" aria-live="polite"></div>
            <div class="row g-2 align-items-end">
                <div class="col-lg-2"><label class="form-label small" for="bn_os">Platform</label><select class="form-select form-select-sm" id="bn_os" name="os"><option value="windows" selected>Windows (.exe)</option><option value="linux">Linux (self-update)</option></select></div>
                <div class="col-lg-2"><div class="form-check"><input type="checkbox" class="form-check-input" id="bn_cur" name="activate" value="1" checked><label class="form-check-label small" for="bn_cur">Make current for installers</label></div></div>
                <div class="col-lg-2"><label class="form-label small" for="bn_ring">Offer as update</label><select class="form-select form-select-sm" id="bn_ring" name="release_ring"><option value="">No</option><option value="pilot">Pilot ring</option><option value="stable">Stable ring</option></select></div>
                <div class="col-lg-2"><label class="form-label small" for="bn_pct">Rollout %</label><input class="form-control form-control-sm" id="bn_pct" name="rollout_pct" type="number" min="0" max="100" value="10"></div>
                <div class="col-lg-2"><button class="btn btn-sm btn-primary w-100" name="upload_agent_binary" id="bn_go"><i class="fas fa-upload me-1" aria-hidden="true"></i>Upload</button></div>
            </div>
        </form>
        <?php
        // One row per version: its builds (Windows/Linux, x64/arm64) are chips inside the row. Whole-version buttons post version_action; the server resolves the
        // version's builds itself and runs the same per-build check on each. "Advanced: per build" keeps the single-file buttons.
        $verList = [];   // version => ['builds' => [...], 'created' => newest upload]
        foreach ($binaries as $b) { $verList[(string) $b['version']]['builds'][] = $b; }
        uksort($verList, static fn ($x, $y) => version_compare((string) $y, (string) $x));
        $fleet = [];
        foreach ($devices as $d) { if (empty($d['retired']) && empty($d['revoked']) && ($d['agent_version'] ?? '') !== '') { $fleet[(string) $d['agent_version']] = ($fleet[(string) $d['agent_version']] ?? 0) + 1; } }
        uksort($fleet, static fn ($x, $y) => version_compare((string) $x, (string) $y));
        if ($fleet) { $fl = []; foreach ($fleet as $v => $n) { $fl[] = $h($v) . ' (' . $n . ')'; } echo '<p class="small mb-2" id="bn_fleet"><i class="fas fa-fw fa-server me-1 text-muted" aria-hidden="true"></i><strong>' . array_sum($fleet) . ' device' . (array_sum($fleet) === 1 ? '' : 's') . ':</strong> ' . implode(', ', $fl) . '</p>'; }
        $bnChip = static function (array $b) use ($h) {
            $os = (string) ($b['os'] ?? 'windows'); $arch = (string) $b['arch'] === 'amd64' ? 'x64' : (string) $b['arch'];
            $cls = !(int) $b['active'] ? 'bg-secondary text-white' : ((int) $b['is_current'] ? 'bg-success text-white' : 'bg-info text-dark');
            $t = !(int) $b['active'] ? 'Inactive' : ((int) $b['is_current'] ? 'Current build' : 'Available');
            return '<span class="badge ' . $cls . ' me-1 mb-1" title="' . $h($t) . '">' . $h(($os === 'linux' ? 'Linux ' : 'Windows ') . $arch . ' ' . BinaryStore::human((int) $b['size_bytes'])) . '</span>'
                . (($b['platform_ok'] ?? null) === false ? '<span class="badge bg-danger me-1 mb-1" title="The stored file is not a ' . $h($os) . ' executable. It is never served to a device; upload the right file under a new version.">Wrong platform</span>' : '');
        };
        $bnRow = function (string $ver, array $vd, int $i) use ($h, $dt, $csrf, $bnChip) {
            $builds = $vd['builds']; $anyActive = false; $anyCurrent = false; $allInactive = true; $newest = '';
            foreach ($builds as $b) { if ((int) $b['active']) { $anyActive = true; $allInactive = false; } if ((int) $b['is_current']) { $anyCurrent = true; } if ((string) $b['created_at'] > $newest) { $newest = (string) $b['created_at']; } }
            $rid = 'bnv_' . $i; ?>
            <tr>
                <td class="fw-bold"><?= $h($ver) ?><?php if ($anyCurrent) { echo ' <span class="badge bg-success text-white">Current</span>'; } elseif ($allInactive) { echo ' <span class="badge bg-secondary text-white">Inactive</span>'; } ?></td>
                <td><?php foreach ($builds as $b) { echo $bnChip($b); } ?></td>
                <td class="small"><?= $h($dt($newest)) ?></td>
                <td class="text-nowrap">
                    <form action="post.php" method="post" class="d-inline-flex gap-1 flex-wrap align-items-center"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="version" value="<?= $h($ver) ?>">
                    <?php if ($anyActive) { ?>
                        <?php if (!$anyCurrent) { ?><button class="btn btn-xs btn-outline-primary" name="version_action" value="make_current" title="Make this version's Windows builds the ones installers are made from">Make current</button><?php } ?>
                        <select name="release_ring" class="form-select form-select-sm w-auto" aria-label="Ring"><option>pilot</option><option>stable</option></select>
                        <input type="number" name="rollout_pct" min="0" max="100" value="10" class="form-control form-control-sm" style="width:5rem" aria-label="Rollout percent">
                        <button class="btn btn-xs btn-outline-secondary" name="version_action" value="offer_update" title="Offer every active build of this version to the ring">Offer as update</button>
                        <button class="btn btn-xs btn-outline-danger" name="version_action" value="deactivate" data-ea-confirm="Deactivate every build of version <?= $h($ver) ?>? They stop being used for installers and updates. The files are kept.">Deactivate</button>
                    <?php } else { ?><button class="btn btn-xs btn-outline-primary" name="version_action" value="activate">Reactivate</button><?php } ?>
                    </form>
                    <a class="small ms-2" data-bs-toggle="collapse" href="#<?= $rid ?>" role="button" aria-expanded="false" aria-controls="<?= $rid ?>"><i class="fas fa-chevron-down" aria-hidden="true"></i> Details</a>
                </td>
            </tr>
            <tr class="collapse" id="<?= $rid ?>"><td colspan="4" class="bg-body-tertiary">
                <div class="small fw-bold mb-1">Advanced: per build</div>
                <?php foreach ($builds as $b) { $fid = 'bn_' . (int) $b['binary_id']; $bOs = (string) ($b['os'] ?? 'windows'); ?>
                    <div class="d-flex flex-wrap gap-2 align-items-center border-top py-1">
                        <span class="me-2"><?= $bnChip($b) ?></span>
                        <span class="small font-monospace text-break flex-grow-1" title="SHA-256"><?= $h($b['sha256']) ?></span>
                        <form id="<?= $fid ?>" action="post.php" method="post" class="d-inline-flex gap-1 flex-wrap align-items-center"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="binary_id" value="<?= (int) $b['binary_id'] ?>">
                        <?php if ((int) $b['active']) { ?>
                            <?php if (!(int) $b['is_current'] && $bOs === 'windows') { ?><button class="btn btn-xs btn-outline-primary" name="binary_action" value="make_current">Make current</button><?php } ?>
                            <select name="release_ring" class="form-select form-select-sm w-auto" aria-label="Ring"><option>pilot</option><option>stable</option></select>
                            <input type="number" name="rollout_pct" min="0" max="100" value="10" class="form-control form-control-sm" style="width:5rem" aria-label="Rollout percent">
                            <button class="btn btn-xs btn-outline-secondary" name="binary_action" value="offer_update">Offer as update</button>
                            <button class="btn btn-xs btn-outline-danger" name="binary_action" value="deactivate" data-ea-confirm="Deactivate this binary? It stops being used for installers and updates. The file is kept.">Deactivate</button>
                        <?php } else { ?><button class="btn btn-xs btn-outline-primary" name="binary_action" value="activate">Reactivate</button><?php } ?>
                        </form>
                    </div>
                <?php } ?>
            </td></tr>
        <?php };
        // Shown: everything newer than the current version, the current version, and the one before it (same rule as RivetIT); the rest folds. No current version: the two newest.
        $verKeys = array_keys($verList); $curIdx = null;
        foreach ($verKeys as $ix => $vk) { foreach ($verList[$vk]['builds'] as $b) { if ((int) $b['is_current'] && (int) $b['active']) { $curIdx = $ix; break 2; } } }
        $cut = $curIdx === null ? 2 : $curIdx + 2;
        $shown = array_slice($verKeys, 0, $cut); $older = array_slice($verKeys, $cut); ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Version</th><th>Builds</th><th>Uploaded</th><th></th></tr></thead><tbody>
            <?php foreach ($shown as $i => $v) { $bnRow($v, $verList[$v], $i); }
            if (!$verList) { echo '<tr><td colspan="4" class="text-muted">No agent binary uploaded yet. Drop the Windows agent above; installers cannot be created until one is current.</td></tr>'; } ?>
            </tbody>
            <?php if ($older) { ?>
            <tbody><tr><td colspan="4"><a data-bs-toggle="collapse" href="#bn_older" role="button" aria-expanded="false" aria-controls="bn_older"><i class="fas fa-chevron-down me-1" aria-hidden="true"></i>Older versions (<?= count($older) ?>)</a></td></tr></tbody>
            <tbody class="collapse" id="bn_older"><?php foreach ($older as $j => $v) { $bnRow($v, $verList[$v], $j + $cut); } ?></tbody>
            <?php } ?>
        </table></div>
    </div>
</div>

<?php $eaTab('updates'); ?>
<div class="card mb-3" id="msi-templates">
    <div class="card-header"><h4 class="card-title mb-0">MSI templates</h4></div>
    <div class="card-body">
        <p class="small text-muted">Optional. An <strong>MSI installer</strong> (Deployment, Format msi) is a copy of the <em>current</em> MSI template for the architecture with the per-client payload (server address, one-time token, client) appended; the stored template is never modified. Upload the unstamped <code>rivetit-agent-windows-amd64.msi</code> built by RivetCore's <code>make msi</code> (release tag <code>agent-v*</code>, with <code>SHA256SUMS.msi</code>). The server checks that it is a Windows Installer file, within the size limit, not already stamped, and reads the platform from the package (x64 or ARM64; an Intel package is refused). Core builds <strong>x64 only</strong>; an ARM64 PC uses the exe.</p>
        <div class="alert alert-info small py-2" role="note" id="msi-unverified"><div><i class="fas fa-info-circle me-1" aria-hidden="true"></i>The MSI is unsigned: SmartScreen or an application-control policy may warn. Upgrade, repair and uninstall are not yet tested.</div></div>
        <?php if (!$msiReady) { ?>
        <div class="alert alert-info py-2 mb-0">Run the database update first (Administration &rarr; Updates; DB 2.6.91 adds the MSI template table), then reload this page.</div>
        <?php } else { ?>
        <form action="post.php" method="post" enctype="multipart/form-data" class="row g-2 align-items-end mb-3" autocomplete="off" id="msi_form">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="col-lg-4"><label class="form-label small" for="msi_file">MSI template (.msi)</label><input type="file" class="form-control form-control-sm" id="msi_file" name="msi_template" accept=".msi" required aria-describedby="msi_file_help"><div class="form-text" id="msi_file_help">Largest file: <?= $h(BinaryStore::human((int) $uploadLimit)) ?>.</div></div>
            <div class="col-lg-2"><label class="form-label small" for="msi_version">Version</label><input class="form-control form-control-sm" id="msi_version" name="version" maxlength="40" placeholder="1.0.0-rc.16" required></div>
            <div class="col-lg-2"><label class="form-label small" for="msi_arch">Architecture</label><select class="form-select form-select-sm" id="msi_arch" name="arch"><option value="amd64">Windows x64 (amd64)</option><option value="arm64">Windows ARM64</option></select></div>
            <div class="col-lg-2"><div class="form-check"><input type="checkbox" class="form-check-input" id="msi_cur" name="activate" value="1" checked><label class="form-check-label small" for="msi_cur">Make current</label></div></div>
            <div class="col-lg-2"><button class="btn btn-sm btn-primary w-100" name="upload_msi_template" id="msi_go"><i class="fas fa-upload me-1" aria-hidden="true"></i>Upload</button></div>
        </form>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <caption class="visually-hidden">MSI templates</caption>
            <thead><tr><th scope="col">Version</th><th scope="col">Arch</th><th scope="col">Size</th><th scope="col">SHA-256</th><th scope="col">Platform read from</th><th scope="col">Uploaded</th><th scope="col">State</th><th scope="col" class="position-relative"><span class="visually-hidden">Actions</span></th></tr></thead><tbody>
            <?php foreach ($msiTemplates as $t) { ?>
                <tr>
                    <td><?= $h($t['version']) ?></td><td><?= $h($t['arch']) ?></td><td><?= $h(BinaryStore::human((int) $t['size_bytes'])) ?></td>
                    <td class="small font-monospace text-break"><?= $h($t['sha256']) ?></td>
                    <td class="small"><?= $t['arch_source'] === 'declared' ? '<span class="badge bg-warning text-dark" title="The package\'s own platform could not be read; the architecture is as you declared it.">declared by uploader</span>' : '<span class="badge bg-secondary">package summary</span>' ?></td>
                    <td><?= $h($dt($t['created_at'])) ?></td>
                    <td><?php if (!$t['active']) { echo '<span class="badge bg-secondary">Inactive</span>'; } elseif ($t['is_current']) { echo '<span class="badge bg-success text-white">Current</span>'; } else { echo '<span class="badge bg-info text-dark">Available</span>'; } ?></td>
                    <td class="text-nowrap">
                        <form action="post.php" method="post" class="d-inline-flex gap-1"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="template_id" value="<?= (int) $t['template_id'] ?>">
                        <?php if ($t['active']) { ?>
                            <?php if (!$t['is_current']) { ?><button class="btn btn-xs btn-outline-primary" name="msi_template_action" value="make_current">Make current</button><?php } ?>
                            <button class="btn btn-xs btn-outline-danger" name="msi_template_action" value="deactivate" data-ea-confirm="Deactivate this MSI template? It stops being used for MSI installers. The file is kept.">Deactivate</button>
                        <?php } else { ?><button class="btn btn-xs btn-outline-primary" name="msi_template_action" value="activate">Reactivate</button><?php } ?>
                        </form>
                    </td>
                </tr>
            <?php } if (!$msiTemplates) { echo '<tr><td colspan="8" class="text-muted">No MSI template uploaded yet. The Format selector offers the exe only until one is current.</td></tr>'; } ?>
        </tbody></table></div>
        <p class="small text-muted mt-2 mb-0">From a shell: <code>php scripts/endpoint_agent_publish.php rivetit-agent-windows-amd64.msi --msi --version 1.0.0 --arch amd64 --activate</code>.</p>
        <?php } ?>
    </div>
</div>

<?php
$eaTab('updates');
require_once dirname(__DIR__) . '/includes/rmm_linux_store_ui.php';
echo rivetAgentLinuxFilesCard($mysqli, (string) $csrf);
?>

<?php $eaTab('updates'); ?>
<div class="card mb-3" id="deployment">
    <div class="card-header"><h4 class="card-title mb-0">Deployment: per-client installer</h4></div>
    <div class="card-body">
        <p class="small text-muted">Creates an enrollment token for the client and gives you an installer that already contains the server address, the token, the client and (if set) your CA certificate. Run it on a Windows PC as administrator and the agent installs and enrolls itself. Each click creates a new audited token. The same flow is one click away on <a href="/agent/rmm_fleet.php?add=1">Endpoints &gt; Agent Fleet &gt; Add device</a>, and on every client page.</p>
        <?php
        $dep_problems = [];
        if (!$cfg['enabled']) { $dep_problems[] = 'The endpoint agent service is switched off.'; }
        if ($cfg['service_base'] === null) { $dep_problems[] = 'The service URL is not an https:// address.'; }
        if (!$curBin['amd64'] && !$curBin['arm64']) { $dep_problems[] = 'No current agent binary is uploaded.'; }
        foreach ($dep_problems as $pr) { echo '<div class="alert alert-warning py-2 mb-2">' . $h($pr) . '</div>'; } ?>
        <form action="post.php" method="post" class="row g-2 align-items-end" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="col-lg-3"><label class="form-label" for="dp_client">Client</label>
                <select class="form-select" id="dp_client" name="client_id" required><option value="">Choose...</option>
                    <?php foreach ($clients as $c) { echo '<option value="' . (int) $c['client_id'] . '">' . $h($c['client_name']) . '</option>'; } ?>
                </select></div>
            <div class="col-lg-2"><label class="form-label" for="dp_arch">Architecture</label><select class="form-select" id="dp_arch" name="arch"><option value="amd64">Windows x64</option><option value="arm64">Windows ARM64</option></select></div>
            <div class="col-lg-1"><label class="form-label" for="dp_loc">Location</label><input type="number" class="form-control" id="dp_loc" name="location_id" min="0" value="0" title="Location id, 0 for none"></div>
            <div class="col-lg-2"><label class="form-label" for="dp_ring">Update ring</label><select class="form-select" id="dp_ring" name="ring"><option value="stable">stable</option><option value="pilot">pilot</option></select></div>
            <div class="col-lg-1"><label class="form-label" for="dp_ttl">Hours</label><input type="number" class="form-control" id="dp_ttl" name="ttl_hours" min="1" max="<?= (int) $cfg['enroll_max_ttl_h'] ?>" value="<?= (int) min(72, $cfg['enroll_max_ttl_h']) ?>"></div>
            <div class="col-lg-1"><label class="form-label" for="dp_uses">Max uses</label><input type="number" class="form-control" id="dp_uses" name="max_uses" min="1" max="5000" value="25"></div>
            <div class="col-lg-2"><label class="form-label" for="dp_label">Label</label><input type="text" class="form-control" id="dp_label" name="label" maxlength="100"></div>
            <div class="col-lg-3"><label class="form-label" for="dp_format">Format</label>
                <select class="form-select" id="dp_format" name="format" aria-describedby="dp_format_help" data-msi-amd64="<?= $h($msiCur['amd64'] ?? '') ?>" data-msi-arm64="<?= $h($msiCur['arm64'] ?? '') ?>"
                    data-msi-reason-amd64="<?= $h((string) rivetRmmUiMsiReason($msiCur, 'amd64')) ?>" data-msi-reason-arm64="<?= $h((string) rivetRmmUiMsiReason($msiCur, 'arm64')) ?>">
                    <option value="exe" selected>exe: self-installing program</option><option value="msi"<?= ($msiCur['amd64'] ?? $msiCur['arm64']) === null ? ' disabled' : '' ?>>msi: Windows Installer package</option></select>
                <div class="form-text" id="dp_format_help"><?= $h(($msiCur['amd64'] ?? $msiCur['arm64']) === null ? (string) rivetRmmUiMsiReason($msiCur, 'amd64') : 'An msi is the published MSI template with this client\'s payload appended (unsigned; unverified on Windows).') ?></div></div>
            <?php $depMesh = rivetRmmUiInstallerMesh($rmm, true, $cfg); ?>
            <?= rivetRmmUiInstallerMeshBox($depMesh) ?>
            <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                <button type="submit" name="download_installer" class="btn btn-primary"><i class="fas fa-download me-1"></i>Download installer</button>
                <button type="submit" name="show_deploy_commands" class="btn btn-outline-primary"><i class="fas fa-terminal me-1"></i>Show deployment commands</button>
            </div>
        </form>
    </div>
</div>

<?php $eaTab('secmodule'); ?>
<?php $secOn = static fn (string $k): bool => !empty($cfg['features'][$k]); ?>
<div class="card mb-3" id="secmodule">
    <div class="card-header"><h4 class="card-title mb-0">Security module</h4></div>
    <div class="card-body">
        <p class="small text-muted">Rivet manages, configures and watches the security tools on your endpoints (Wazuh, ClamAV) without replacing them: Rivet orchestrates and records, the tool detects. Everything here is <strong>off by default</strong>; with it off there is no menu entry, page, scheduled work or database write. Turning on <em>Security</em> shows the Security section in the menu to technicians whose role allows it; the tabs below add the parts you choose. Secrets of a connection (a Wazuh password) are stored sealed and never shown again.</p>
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="form-check form-switch mb-1">
                <input type="checkbox" class="form-check-input" id="ea_sw_security_config" name="feature_security_config" value="1" <?= $secOn('security_config') ? 'checked' : '' ?> aria-describedby="ea_sw_security_config_h">
                <label class="form-check-label fw-semibold" for="ea_sw_security_config">Security (<code>security_config</code>)</label>
            </div>
            <p class="small text-muted" id="ea_sw_security_config_h">The parent switch. Nothing below counts while it is off.</p>
            <div class="ms-4">
                <div class="form-check form-switch mb-1">
                    <input type="checkbox" class="form-check-input" id="ea_sw_security_providers" name="feature_security_providers" value="1" <?= $secOn('security_providers') ? 'checked' : '' ?> aria-describedby="ea_sw_security_providers_h">
                    <label class="form-check-label fw-semibold" for="ea_sw_security_providers">Provider connections and findings (<code>security_providers</code>)</label>
                </div>
                <p class="small text-muted" id="ea_sw_security_providers_h"><strong>Cost:</strong> a health check of each connection and a pass over findings about every five minutes; findings and device state are kept in the database. Adds the Overview, Endpoint security, Managed agents, Threat detections, Findings and Reports tabs.</p>
                <div class="ms-4">
                    <div class="form-check form-switch mb-1">
                        <input type="checkbox" class="form-check-input" id="ea_sw_wazuh" name="feature_wazuh" value="1" <?= $secOn('wazuh') ? 'checked' : '' ?> aria-describedby="ea_sw_wazuh_h">
                        <label class="form-check-label fw-semibold" for="ea_sw_wazuh">Wazuh (<code>wazuh</code>)</label>
                    </div>
                    <p class="small text-muted" id="ea_sw_wazuh_h">Connects each client to its own Wazuh manager (the Manager API, optionally the Indexer): health, agents linked to your devices by host name, groups, and vulnerability, configuration-assessment and file-integrity counts as findings. Needs Wazuh 5.x. <strong>Not run against a real Wazuh manager yet:</strong> try one client first. It reads; the only thing it changes is Wazuh groups, and only for administrators.</p>
                    <div class="form-check form-switch mb-1">
                        <input type="checkbox" class="form-check-input" id="ea_sw_clamav" name="feature_clamav" value="1" <?= $secOn('clamav') ? 'checked' : '' ?> aria-describedby="ea_sw_clamav_h">
                        <label class="form-check-label fw-semibold" for="ea_sw_clamav">ClamAV (<code>clamav</code>)</label>
                    </div>
                    <p class="small text-muted" id="ea_sw_clamav_h">Scans on demand or on a schedule through the endpoint agent, with quarantine (restore, false positive, delete) and signature age. Needs an agent built with the ClamAV jobs and ClamAV installed on the computer. <strong>Not run on a real machine yet:</strong> try one pilot computer first.</p>
                </div>
            </div>
            <div class="ms-4">
                <div class="form-check form-switch mb-1 mt-2">
                    <input type="checkbox" class="form-check-input" id="ea_sw_config_management" name="feature_config_management" value="1" <?= $secOn('config_management') ? 'checked' : '' ?> aria-describedby="ea_sw_config_management_h">
                    <label class="form-check-label fw-semibold" for="ea_sw_config_management">Configuration management (<code>config_management</code>)</label>
                </div>
                <p class="small text-muted" id="ea_sw_config_management_h">Profiles, revisions, approvals and staged deployments of a security tool's configuration, with a drift check every six hours. A technician's change waits for a super admin or manager (a "manager" is a role with scripts level 3 while "level 3 users may approve" is on); you never approve your own. Adds Administration &gt; Configuration management. <strong>The agent-side apply has not run on a real machine yet.</strong></p>
            </div>
            <button type="submit" name="save_security_module" class="btn btn-primary mt-2"><i class="fas fa-save me-1"></i>Save Security module settings</button>
        </form>
        <hr>
        <h5 class="mb-1">Connections</h5>
        <p class="small text-muted mb-2">Connecting a tool is set up here, per client: the Wazuh manager and indexer address, the API credentials (stored sealed and never shown again), the CA or pin, the networks a manager may live in, and the connection test. The Security menu only shows what the connections report.</p>
        <a class="btn btn-outline-primary btn-sm<?= ($secOn('security_config') && $secOn('security_providers') && $secOn('wazuh')) ? '' : ' disabled' ?>" href="/admin/settings_security_connections.php"<?= ($secOn('security_config') && $secOn('security_providers') && $secOn('wazuh')) ? '' : ' aria-disabled="true"' ?>><i class="fas fa-plug me-1"></i>Security connections (Wazuh)</a>
        <?php if (!($secOn('security_config') && $secOn('security_providers') && $secOn('wazuh'))) { ?><span class="small text-muted ms-2">Turn on Security, Provider connections and Wazuh first.</span><?php } ?>
    </div>
</div>
<?php $eaTab('security'); ?>
<div class="card mb-3" id="signing">
    <div class="card-header"><h4 class="card-title mb-0">Signing key</h4></div>
    <div class="card-body">
        <?php if ($cfg['signing_public_key'] === '') { ?>
            <p class="text-muted mb-0">Generated automatically the first time the service is switched on.</p>
        <?php } else { ?>
            <p class="mb-1">Key id <code><?= $h($cfg['signing_key_id']) ?></code>, created <?= $h($dt($cfg['signing_key_created_at'])) ?>. The private key is stored encrypted.</p>
            <p class="mb-2 small">Public key (agents receive this at enrollment): <code class="text-break"><?= $h($cfg['signing_public_key']) ?></code></p>
            <form action="post.php" method="post" data-ea-confirm="Generate a new signing key? Every enrolled agent must re-enroll before it accepts jobs or updates again.">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <button type="submit" name="rotate_signing_key" class="btn btn-outline-danger btn-sm"><i class="fas fa-sync me-1"></i>Rotate signing key</button>
            </form>
        <?php } ?>
    </div>
</div>

<?php $eaTab('security'); ?>
<div class="card mb-3" id="tokens">
    <div class="card-header"><h4 class="card-title mb-0">Enrollment tokens</h4></div>
    <div class="card-body">
        <form action="post.php" method="post" class="row g-2 align-items-end mb-3" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="col-lg-3"><label class="form-label" for="et_client">Client</label>
                <select class="form-select" id="et_client" name="client_id" required><option value="">Choose...</option>
                    <?php foreach ($clients as $c) { echo '<option value="' . (int) $c['client_id'] . '">' . $h($c['client_name']) . '</option>'; } ?>
                </select></div>
            <div class="col-lg-2"><label class="form-label" for="et_loc">Location id</label><input type="number" class="form-control" id="et_loc" name="location_id" min="0" value="0"></div>
            <div class="col-lg-2"><label class="form-label" for="et_ring">Update ring</label><select class="form-select" id="et_ring" name="ring"><option value="stable">stable</option><option value="pilot">pilot</option></select></div>
            <div class="col-lg-1"><label class="form-label" for="et_ttl">Hours</label><input type="number" class="form-control" id="et_ttl" name="ttl_hours" min="1" max="<?= (int) $cfg['enroll_max_ttl_h'] ?>" value="24"></div>
            <div class="col-lg-1"><label class="form-label" for="et_uses">Uses</label><input type="number" class="form-control" id="et_uses" name="max_uses" min="1" max="5000" value="1"></div>
            <div class="col-lg-2"><label class="form-label" for="et_label">Label</label><input type="text" class="form-control" id="et_label" name="label" maxlength="100"></div>
            <div class="col-lg-1"><button type="submit" name="create_enroll_token" class="btn btn-primary w-100">Create</button></div>
        </form>
        <div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0">
            <thead><tr><th>Token</th><th>Label</th><th>Client</th><th>Ring</th><th>Device type</th><th>Uses</th><th>Expires</th><th>State</th><th></th></tr></thead><tbody>
            <?php foreach ($tokens as $t) {
                $state = ['revoked' => ['Revoked', 'danger'], 'expired' => ['Expired', 'secondary'], 'used_up' => ['Used up', 'secondary'], 'active' => ['Active', 'success']][$t['state']]; ?>
                <tr><td><code><?= $h(substr($t['selector'], 0, 8)) ?>...</code></td><td><?= $h($t['label']) ?></td><td><?= $h($clientName[(int) $t['client_id']] ?? ('#' . (int) $t['client_id'])) ?></td>
                    <td><?= $h($t['ring']) ?></td>
                    <td><?= ($t['device_type'] ?? 'auto') === 'auto' ? '<span class="text-muted">Detect automatically</span>' : $h($t['device_type']) ?></td>
                    <td><?= (int) $t['use_count'] ?> / <?= (int) $t['max_uses'] ?><?= $t['last_used_at'] ? '<div class="small text-muted">last ' . $h($dt($t['last_used_at'])) . '</div>' : '' ?></td>
                    <td><?= $h($dt($t['expires_at'])) ?></td><td><span class="badge bg-<?= $state[1] ?>"><?= $state[0] ?></span></td>
                    <td><?php if ($state[0] === 'Active') { ?><form action="post.php" method="post" data-ea-confirm="Revoke this enrollment token?"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="token_id" value="<?= (int) $t['token_id'] ?>"><button class="btn btn-xs btn-outline-danger" name="revoke_enroll_token">Revoke</button></form><?php } ?></td></tr>
            <?php } if (!$tokens) { echo '<tr><td colspan="9" class="text-muted">No enrollment tokens yet.</td></tr>'; } ?>
        </tbody></table></div>
        <?php if ($attempts) { ?>
        <h6 class="mt-3">Recent rejected enrollment attempts</h6>
        <ul class="small mb-0"><?php foreach ($attempts as $a) { echo '<li>' . $h($dt($a['attempted_at'])) . ', ' . $h($a['ip']) . ': ' . $h($a['reason']) . ($a['token_selector'] !== '' ? ' (token ' . $h(substr($a['token_selector'], 0, 8)) . '...)' : '') . '</li>'; } ?></ul>
        <?php } ?>
    </div>
</div>

<?php $eaTab('overview'); ?>
<div class="card mb-3" id="pending">
    <div class="card-header"><h4 class="card-title mb-0">Waiting for approval <span class="badge bg-<?= $pending ? 'warning text-dark' : 'secondary' ?>"><?= count($pending) ?></span></h4></div>
    <div class="card-body">
        <?php if (!$pending) { echo '<p class="text-muted mb-0">No device is waiting. Devices that match no asset, match several, or match only by hostname appear here and are never linked or merged automatically.</p>'; } ?>
        <?php foreach ($pending as $d) {
            $cands = $d['candidates']; ?>
        <div class="border rounded p-3 mb-3">
            <div class="d-flex justify-content-between flex-wrap">
                <div><strong><?= $h($d['hostname']) ?></strong> <span class="text-muted small"><?= $h(implode(', ', array_filter(['device #' . (int) $d['device_id'], 'serial ' . ($d['serial'] ?: 'none reported'), trim((string) $d['manufacturer'] . ' ' . (string) $d['model']), (string) ($clientName[(int) $d['client_id']] ?? '')], static fn($x) => $x !== ''))) ?></span></div>
                <span class="small text-muted">first seen <?= $h($dt($d['first_seen_at'])) ?></span>
            </div>
            <?php if (trim((string) $d['match_reason_text']) !== '') { ?><p class="small mb-2 mt-1"><i class="fas fa-info-circle me-1"></i><?= $h($d['match_reason_text']) ?></p><?php } ?>
            <form action="post.php" method="post" class="row g-2 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="device_id" value="<?= (int) $d['device_id'] ?>">
                <div class="col-lg-6"><label class="form-label small mb-0" for="pa_<?= (int) $d['device_id'] ?>">Link to asset</label>
                    <select class="form-select form-select-sm" id="pa_<?= (int) $d['device_id'] ?>" name="asset_id"><option value="0">Choose an asset...</option>
                        <?php foreach ($cands as $c) { echo '<option value="' . (int) $c['asset_id'] . '">' . $h($c['asset_name']) . ' (#' . (int) $c['asset_id'] . ', matched by ' . $h(implode('+', $c['matched_by'])) . (!$c['in_scope'] ? ', other client' : '') . ($c['owned_by_device_id'] ? ', already owned' : '') . ')</option>'; } ?>
                    </select></div>
                <div class="col-lg-6 d-flex flex-wrap align-items-center gap-2">
                    <button class="btn btn-sm btn-success" name="device_action" value="approve_link">Link to the chosen asset</button>
                    <button class="btn btn-sm btn-outline-primary" name="device_action" value="approve_create">Create a new asset</button>
                    <span class="small text-muted" title="The installer's own device-type choice, or the agent's hardware-based detection when none was chosen">as <?= $h($d['suggested_type'] ?? 'Laptop') ?></span>
                    <button class="btn btn-sm btn-outline-danger" name="device_action" value="reject" data-ea-confirm="Reject this device and revoke its credential?">Reject</button>
                </div>
            </form>
        </div>
        <?php } ?>
    </div>
</div>

<?php $eaTab('overview'); ?>
<div class="card mb-3" id="devices">
    <div class="card-header"><h4 class="card-title mb-0">Devices</h4></div>
    <div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0 text-nowrap">
        <thead><tr><th>Device</th><th>Status</th><th>Last check-in</th><th>Agent</th><th>Asset</th><th>Ring</th><th></th></tr></thead><tbody>
        <?php foreach ($devices as $d) {
            $gone = $d['revoked'] || $d['retired']; ?>
            <tr>
                <td><a href="/agent/rmm_agent_device.php?device_id=<?= (int) $d['device_id'] ?>"><?= $h($d['hostname']) ?></a><div class="small text-muted">#<?= (int) $d['device_id'] ?>, <?= $h($clientName[(int) $d['client_id']] ?? '') ?></div></td>
                <td><?php if ($d['retired']) { echo '<span class="badge bg-secondary">Retired</span>'; } elseif ($d['revoked']) { echo '<span class="badge bg-danger">Revoked</span>'; } else { ?><span class="badge bg-<?= $badge[$d['status']] ?>"><?= ucfirst($d['status']) ?></span><?php if ($d['link_state'] === 'pending_approval') { echo ' <span class="badge bg-warning text-dark">Pending</span>'; } } ?>
                    <?php if ($d['offline_since']) { echo '<div class="small text-muted">since ' . $h($dt($d['offline_since'])) . '</div>'; } ?></td>
                <td><?= $d['last_checkin_at'] ? $h($dt($d['last_checkin_at'])) : '<span class="text-muted">never</span>' ?></td>
                <td><?= $h($d['agent_version']) ?></td>
                <td><?= $d['asset_id'] ? '<a href="/agent/asset_details.php?asset_id=' . (int) $d['asset_id'] . '">' . $h($d['asset_name'] ?? ('#' . $d['asset_id'])) . '</a>' : '<span class="text-muted">none</span>' ?>
                    <?php if (($d['asset_name'] ?? null) !== null && strcasecmp($d['asset_name'], $d['hostname']) !== 0) { echo '<div class="small text-muted">hostname differs from asset name</div>'; } ?></td>
                <td><?= $h($d['ring']) ?></td>
                <td class="text-nowrap">
                    <form action="post.php" method="post" class="d-inline-flex gap-1 flex-wrap">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="device_id" value="<?= (int) $d['device_id'] ?>">
                        <?php if (!$gone) { ?>
                        <button class="btn btn-xs btn-outline-secondary" name="device_action" value="rotate" data-ea-confirm="Invalidate this device credential? The agent must re-enroll.">Rotate</button>
                        <button class="btn btn-xs btn-outline-danger" name="device_action" value="revoke" data-ea-confirm="Revoke this device? It stops checking in and fetching jobs immediately.">Revoke</button>
                        <button class="btn btn-xs btn-outline-dark" name="device_action" value="retire" data-ea-confirm="Retire this device? Queued jobs are cancelled and monitoring stops. The asset is kept.">Retire</button>
                        <?php } else { ?>
                        <button class="btn btn-xs btn-outline-primary" name="device_action" value="allow_reenroll">Allow re-enroll</button>
                        <?php } ?>
                    </form>
                </td>
            </tr>
        <?php } if (!$devices) { echo '<tr><td colspan="7" class="text-muted">No device has enrolled yet.</td></tr>'; } ?>
    </tbody></table></div>
</div>

<?php $eaTab('updates'); ?>
<div class="card mb-3" id="releases">
    <div class="card-header"><h4 class="card-title mb-0">Agent updates and rings</h4></div>
    <div class="card-body">
        <p class="small text-muted">Each release is signed with the instance key. A device only receives a release newer than the one it runs, only when it meets the release's minimum version, and only when it falls inside the rollout percentage for its ring (pilot devices also get stable releases). A version that failed on a device is not offered to it again.</p>
        <form action="post.php" method="post" class="row g-2 align-items-end mb-3" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="col-lg-1"><label class="form-label small" for="rl_v">Version</label><input class="form-control form-control-sm" id="rl_v" name="version" placeholder="1.1.0" required></div>
            <div class="col-lg-1"><label class="form-label small" for="rl_os">Platform</label><select class="form-select form-select-sm" id="rl_os" name="os"><option value="windows" selected>Windows</option><option value="linux">Linux</option></select></div>
            <div class="col-lg-2"><label class="form-label small" for="rl_u">Package URL (https)</label><input class="form-control form-control-sm" id="rl_u" name="url" type="url" required></div>
            <div class="col-lg-3"><label class="form-label small" for="rl_s">SHA-256 of the package</label><input class="form-control form-control-sm font-monospace" id="rl_s" name="sha256" maxlength="64" required></div>
            <div class="col-lg-1"><label class="form-label small" for="rl_m">Min version</label><input class="form-control form-control-sm" id="rl_m" name="min_version" value="0.0.0"></div>
            <div class="col-lg-1"><label class="form-label small" for="rl_r">Ring</label><select class="form-select form-select-sm" id="rl_r" name="ring"><option>pilot</option><option selected>stable</option></select></div>
            <div class="col-lg-1"><label class="form-label small" for="rl_p">Rollout %</label><input class="form-control form-control-sm" id="rl_p" name="rollout_pct" type="number" min="0" max="100" value="10"></div>
            <div class="col-lg-2"><button class="btn btn-sm btn-primary w-100" name="add_agent_release">Publish release</button></div>
        </form>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Version</th><th>Platform</th><th>Ring</th><th>Min version</th><th>Rollout</th><th>Active</th><th>Package SHA-256</th><th></th></tr></thead><tbody>
        <?php foreach ($releases as $r) { $fid = 'rel_' . (int) $r['release_id']; ?>
            <tr>
                <td><?= $h($r['version']) ?><?= $r['hosted'] ? '<div class="small text-muted">hosted</div>' : '' ?></td>
                <td><?= $h(($r['os'] ?? 'windows') === 'linux' ? 'Linux' : 'Windows') ?><?= $r['arch'] !== '' ? ' <span class="text-muted">' . $h($r['arch']) . '</span>' : '' ?></td><td><?= $h($r['ring']) ?></td><td><?= $h($r['min_version']) ?></td>
                <td style="max-width:7rem"><input form="<?= $fid ?>" class="form-control form-control-sm" type="number" name="rollout_pct" min="0" max="100" value="<?= (int) $r['rollout_pct'] ?>" aria-label="Rollout percent"></td>
                <td><input form="<?= $fid ?>" type="checkbox" class="form-check-input" name="active" value="1" <?= $r['active'] ? 'checked' : '' ?> aria-label="Active"></td>
                <td class="small font-monospace text-break"><?= $h($r['sha256']) ?></td>
                <td><form id="<?= $fid ?>" action="post.php" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="release_id" value="<?= (int) $r['release_id'] ?>"><button class="btn btn-xs btn-outline-primary" name="update_agent_release">Save</button></form></td></tr>
        <?php } if (!$releases) { echo '<tr><td colspan="8" class="text-muted">No release published. Agents stay on the version they have.</td></tr>'; } ?>
        </tbody></table></div>
    </div>
</div>

<?php
// RivetCore 1.0.0-rc.12: the install settings of the optional MeshCentral agent (device group, certificate pin, overwrite switch, table corrections). The pin probe's proposal is
// shown once and never saved by the probe.
$rmm_mesh_scripts = true;
$meshWho = rivetRmmPrincipal((int) $session_user_id, (string) $session_name);
[$meshMsg, $meshOld] = rivetRmmScaleTake('mesh');
$meshProbe = $_SESSION['rmm_mesh_pin_probe'] ?? null;
unset($_SESSION['rmm_mesh_pin_probe']);
$meshCard = rivetRmmMeshInstallCard(rivetRmmMeshInstallView($rmm, $meshWho), $meshOld, is_array($meshProbe) ? $meshProbe : null, (string) $csrf, trim((string) $cfg['mesh_url']) !== '');
?>
<?php $eaTab('remote'); ?>
<div class="card mb-3" id="mesh">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h4 class="card-title mb-0">MeshCentral remote access</h4><a href="/admin/rmm_mesh_wizard.php" class="btn btn-sm btn-outline-primary">Step-by-step setup with live status</a></div>
    <div class="card-body">
        <p class="small text-muted">Technicians with the "RMM remote connect" permission can open a session from the device or asset page. RivetMSP signs a one-click MeshCentral login token for ONE limited MeshCentral account (no shared administrator credential) at the moment of the click; nothing is stored or logged. The login token key is the value printed by <code>node node_modules/meshcentral --loginTokenKey</code> on the MeshCentral server.</p>
        <?= rivetRmmScaleMsgHtml($meshMsg) ?>
        <form action="post.php" method="post" autocomplete="off" class="row g-3">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="col-12"><div class="form-check form-switch"><input type="checkbox" class="form-check-input" id="mc_on" name="mesh_enabled" value="1" <?= $cfg['mesh_enabled'] ? 'checked' : '' ?>><label class="form-check-label" for="mc_on">Enable remote sessions through MeshCentral</label></div></div>
            <div class="col-lg-5"><label class="form-label" for="mc_url">MeshCentral address</label><input type="url" class="form-control" id="mc_url" name="mesh_url" maxlength="500" value="<?= $h($cfg['mesh_url']) ?>" placeholder="https://mesh.example.com"></div>
            <div class="col-lg-2"><label class="form-label" for="mc_dom">Domain</label><input class="form-control" id="mc_dom" name="mesh_domain" maxlength="100" value="<?= $h($cfg['mesh_domain']) ?>" placeholder="(default)"></div>
            <div class="col-lg-3"><label class="form-label" for="mc_acc">MeshCentral account</label><input class="form-control" id="mc_acc" name="mesh_account_template" maxlength="100" value="<?= $h($cfg['mesh_account_template']) ?>"><div class="form-text">Optional placeholders: {username}, {user_id} for one account per technician.</div></div>
            <div class="col-lg-2"><label class="form-label" for="mc_pol">Session policy</label><select class="form-select" id="mc_pol" name="mesh_policy"><?php foreach (['unattended' => 'Unattended', 'attended' => 'Attended (user consent)', 'both' => 'Both'] as $k => $l) { echo '<option value="' . $k . '"' . ($cfg['mesh_policy'] === $k ? ' selected' : '') . '>' . $h($l) . '</option>'; } ?></select></div>
            <div class="col-lg-6"><label class="form-label" for="mc_key">Login token key <?= $cfg['mesh_login_key_set'] ? '<span class="badge bg-success">stored encrypted</span>' : '' ?></label><input type="password" class="form-control font-monospace" id="mc_key" name="mesh_login_key" autocomplete="new-password" placeholder="<?= $cfg['mesh_login_key_set'] ? 'Leave empty to keep the stored key' : 'Paste the hex key' ?>"><div class="form-text">Write-only. The consent prompt for attended access is enforced by the MeshCentral device group settings.</div></div>
            <div class="col-lg-3"><label class="form-label" for="mc_ttl">Token lifetime (s)</label><input type="number" class="form-control" id="mc_ttl" name="mesh_token_ttl_s" min="60" max="3600" value="<?= (int) $cfg['mesh_token_ttl_s'] ?>"><div class="form-text">Informational: MeshCentral applies its own login token timeout.</div></div>
            <?= $meshCard['fields'] ?>
            <div class="col-12 d-flex gap-2"><button class="btn btn-primary" name="save_mesh_settings">Save</button><button class="btn btn-outline-secondary" name="test_mesh">Save and test connection</button></div>
        </form>
        <?= $meshCard['probe_form'] ?>
    </div>
</div>

<?php
$eaTab('end');
ob_end_clean();
$eaDots = [
    'overview' => ($stateProblem ? 'The module state file does not match the settings' : (!$cfg['enabled'] ? 'The endpoint agent service is off' : ($pending ? count($pending) . ' device(s) waiting for approval' : ''))),
    'updates' => (!$curBin['amd64'] && !$curBin['arm64']) ? 'No agent is published yet' : '',
    'remote' => (!$cfg['mesh_enabled'] || (string) $cfg['mesh_url'] === '') ? 'MeshCentral is not set up' : '',
    'security' => rivetEaHasActiveToken($tokens) ? '' : 'No active enrollment token',
];
echo rivetEaRenderTabs($eaTabs, $eaDots, $h);
?>
<script src="/js/rmm_checks_simple.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/js/rmm_checks_simple.js') ?>" defer></script>
<script src="/js/rmm_binary_upload.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/js/rmm_binary_upload.js') ?>" defer></script>
<script src="/js/rmm_agent_build.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/js/rmm_agent_build.js') ?>" defer></script>
<script src="/js/rmm_agent_localbuild.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/js/rmm_agent_localbuild.js') ?>" defer></script>
<script src="/js/rmm_msi_admin.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/js/rmm_msi_admin.js') ?>" defer></script>
<script nonce="<?= $h($csp_nonce ?? '') ?>">
document.querySelectorAll('form[data-ea-confirm]').forEach(function (f) {
    f.setAttribute('data-confirm-submit', f.getAttribute('data-ea-confirm'));   // RivetDialog (js/rivet_dialog.js) asks before the form submits
});
document.querySelectorAll('button[data-ea-confirm]').forEach(function (b) {
    b.setAttribute('data-rivet-confirm', b.getAttribute('data-ea-confirm'));   // RivetDialog asks before the click goes through
});
document.querySelectorAll('[data-ea-copy-value],[data-ea-copy-target]').forEach(function (b) {
    b.addEventListener('click', function () {
        var t = b.getAttribute('data-ea-copy-target');
        var v = t ? document.getElementById(t).value : b.getAttribute('data-ea-copy-value');
        if (navigator.clipboard) { navigator.clipboard.writeText(v).then(function () { b.textContent = 'Copied'; }); }
        else if (t) { document.getElementById(t).select(); document.execCommand('copy'); b.textContent = 'Copied'; }
    });
});
document.querySelectorAll('input[data-ea-select]').forEach(function (i) { i.addEventListener('focus', function () { i.select(); }); });
</script>
<?php require_once "../includes/footer.php"; ?>
