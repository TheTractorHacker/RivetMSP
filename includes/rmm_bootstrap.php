<?php

/*
 * RMM module bootstrap: builds RivetCore\Rmm\RmmModule from RivetMSP's adapters (src/Core/Adapter/Endpoint).
 *
 * The endpoint agent's PHP lives in the rivet/rivet-core package (RivetCore 1.0.0-rc.5 and later); this file is the only place RivetMSP wires it.
 * The module is OPTIONAL and OFF by default: settings.config_core_rmm_enabled (the edition kill switch) AND endpoint_agent_settings.enabled (the
 * module's master switch) must both be on. Both are switched together from Administration > Endpoint agent.
 * Everything here is lazy: nothing touches the database until a function that needs the module is called, and a request that only asks
 * "is the module on" (the menus, the cron block) is answered from the module's state file when there is a valid one.
 *
 * Constants an install may define in config.php (all optional): EA_ALLOW_INSECURE_HTTP (loopback test servers only), EA_BINARY_DIR, EA_TRANSFER_DIR
 * (where file transfers are stored; default backups/endpoint-transfer, inside the denied backups/ area), EA_BINARY_MAX_BYTES, EA_ALLOW_NON_WINDOWS (the agent's Linux test build in the integration harness), RMM_STATE_DIR (see EndpointModuleState).
 * $config_settings_enc_key (config.php) is REQUIRED before the module can be switched on: it seals the signing key.
 */

require_once __DIR__ . '/event_bus.php';   // rivetCoreDb(), rivetWebhookUrlPolicy()

use RivetMSP\Core\Adapter\Endpoint\EndpointAccessPolicy;
use RivetMSP\Core\Adapter\Endpoint\EndpointAssets;
use RivetMSP\Core\Adapter\Endpoint\EndpointAudit;
use RivetMSP\Core\Adapter\Endpoint\EndpointBridge;
use RivetMSP\Core\Adapter\Endpoint\EndpointEscalation;
use RivetMSP\Core\Adapter\Endpoint\EndpointEvents;
use RivetMSP\Core\Adapter\Endpoint\EndpointModuleState;
use RivetMSP\Core\Adapter\Endpoint\EndpointSecretBox;
use RivetMSP\Core\Adapter\Endpoint\EndpointTenancy;
use RivetCore\Rmm\Authz\RmmPrincipal;
use RivetCore\Rmm\Metrics\CompositeMetricSink;
use RivetCore\Rmm\Metrics\ExternalMetricReader;
use RivetCore\Rmm\Metrics\ExternalMetricSink;
use RivetCore\Rmm\Metrics\VictoriaMetricsStore;
use RivetCore\Rmm\Http\RmmRequest;
use RivetCore\Rmm\RmmModule;
use RivetCore\Rmm\RmmStateFile;

/** Directory of the module's zero-database state file, or null when the fast path is switched off. */
function rivetRmmStateDir(): ?string
{
    return EndpointModuleState::directory();
}

/** The "Allow Linux devices to enroll" setting: from the settings row the request already loaded, else one query; a schema without the column (code newer than the database) means ON. */
function rivetRmmAllowLinuxSetting(\mysqli $mysqli): bool
{
    if (isset($GLOBALS['config_rmm_allow_linux'])) {
        return (int) $GLOBALS['config_rmm_allow_linux'] === 1;
    }
    $state = RmmStateFile::read(rivetRmmStateDir());
    if ($state !== null && !$state['enabled']) {
        return true;   // the module is off: nothing can enroll, and a module that is off asks the database nothing
    }
    try {
        $res = mysqli_query($mysqli, 'SELECT config_rmm_allow_linux FROM settings WHERE company_id = 1');
        $row = $res ? mysqli_fetch_row($res) : null;

        return $row === null || $row[0] === null || (int) $row[0] === 1;
    } catch (\Throwable) {
        return true;
    }
}

/**
 * The module for this request's database connection (built once per connection).
 *
 * @param \mysqli|null $mysqli defaults to the global connection
 */
function rivetRmmModule($mysqli = null): RmmModule
{
    static $built = [];
    $mysqli ??= $GLOBALS['mysqli'] ?? null;
    if (!$mysqli instanceof \mysqli) {
        throw new \RuntimeException('The RMM module needs the database connection.');
    }
    $key = spl_object_id($mysqli);
    if (isset($built[$key]) && $built[$key][0] === $mysqli) {
        return $built[$key][1];
    }
    $root = dirname(__DIR__);
    $db = rivetCoreDb($mysqli);
    $options = [
        'binary_dir' => defined('EA_BINARY_DIR') ? (string) EA_BINARY_DIR : $root . '/backups/endpoint-agent',
        'allow_insecure_http' => defined('EA_ALLOW_INSECURE_HTTP') && EA_ALLOW_INSECURE_HTTP === true,
        // 26.10.38: Linux devices may enroll unless an administrator switched it off (settings.config_rmm_allow_linux, default ON); the config.php constant can still force it on.
        'allow_linux' => (defined('EA_ALLOW_NON_WINDOWS') && EA_ALLOW_NON_WINDOWS === true) || rivetRmmAllowLinuxSetting($mysqli),
        'host_fallback' => (string) ($GLOBALS['config_base_url'] ?? ''),
        // RivetCore 1.0.0-rc.10 (RMM Phase 3): who delivers escalation notices (in-app and email to people, a ticket for a critical alert). Housekeeping, run by cron,
        // calls it; without it a due step would stay due and never be recorded as sent.
        'escalation' => new EndpointEscalation($mysqli),
    ];
    // RivetCore 1.0.0-rc.80: the rmm.exec.* audit rows (requests, approvals, refusals, suspensions, outcomes) go through the edition's audit writer so they carry the request
    // facts and fan out to the event bus; it writes to the module's own database (the execution audit reader and the outcome reconciliation read audit_events there).
    if (class_exists(\RivetCore\Audit\AuditService::class)) {
        $options['audit_service'] = \RivetMSP\Core\CoreBridge::execAuditService($mysqli);
    }
    if (defined('EA_BINARY_MAX_BYTES')) {
        $options['max_upload_bytes'] = (int) EA_BINARY_MAX_BYTES;
    }
    // RivetCore 1.0.0-rc.11 (RMM Phase 6): file transfers are stored here (a folder private to the web user, outside the web root: backups/ is denied by every web server
    // template). Without a folder transfers answer 409 not_configured. The folder is created on first use (mode 0700) when it does not exist.
    $options['transfer_dir'] = defined('EA_TRANSFER_DIR') ? (string) EA_TRANSFER_DIR : $root . '/backups/endpoint-transfer';
    // RivetCore 1.0.0-rc.11 (scale S8): when Redis answers, the per-client token buckets (off unless a limit is set) and the read-path cache (fleet counters, the capacity panel, the
    // active releases) live in Redis, shared by every web worker and by the cron; both fail open when Redis goes away. Without Redis Core uses its own tables. GlobalRedisClientProvider
    // loads includes/redis_functions.php itself, so the cron, a CLI script and a test see the same Redis as the web (otherwise a process would write an invalidation to nowhere).
    $provider = new \RivetMSP\Core\Adapter\Redis\GlobalRedisClientProvider();
    if ($provider->client() !== null) {
        $options['redis'] = $provider;
        $options['cache'] = new \RivetCore\Mcp\RedisMetadataCache($provider, 'rivetmsp:rmm_cache:');
    }
    // RivetMSP has no metrics subsystem: Core's DatabaseMetricSink keeps the latest reading, the hourly rollups (RivetCore 1.0.0-rc.9, pruned by housekeeping; about 12 rows
    // an hour per typical device, see docs/rmm/CAPACITY.md) and, from rc.11, the daily tier that housekeeping builds from them (scale S5) and that reads over 7 days use.
    // It is the sink AND the RmmMetricReaderInterface that the Performance charts and the network bar read; the module detects the reader by itself.
    // RivetCore 1.0.0-rc.86 (Security module, every switch off by default): the sealed-secret envelope over the settings key ring (only with a usable key file, else
    // integrations and Wazuh answer 501 and ClamAV is unaffected) and the approval role resolver (super admin = administrator, manager = scripts level 3 while its switch is on).
    if (\RivetMSP\Core\Adapter\Security\SecurityEnvelope::available()) {
        $options['security_envelope'] = new \RivetMSP\Core\Adapter\Security\SecurityEnvelope();
    }
    $options['security_roles'] = new \RivetMSP\Core\Adapter\Security\SecurityRoles($db);
    // Tests only, set by a scratch install's config.php: a stand-in for the Wazuh server (Core's FakeWazuhServer). No request can set it.
    if (($GLOBALS['rivet_test_wazuh_transport'] ?? null) instanceof \RivetCore\Security\Wazuh\WazuhTransport) {
        $options['wazuh_transport'] = $GLOBALS['rivet_test_wazuh_transport'];
    }
    $metrics = new \RivetCore\Rmm\Support\DatabaseMetricSink($db, new \RivetCore\Support\SystemClock());
    $sink = $metrics;
    $store = rivetRmmExternalStore($mysqli);
    if ($store !== null) {
        // Scale S4, OFF by default: history also goes to a time-series database, through a bounded buffer that never blocks a check-in; reads of history prefer the store and fall
        // back to RivetMSP's own metric tables. The composite keeps the database sink first, so Core's rollups and partitions still apply to rmm_metric_*.
        $sink = new CompositeMetricSink([[$metrics, true], [new ExternalMetricSink($db, new \RivetCore\Support\SystemClock(), $store), false]]);
        $options['metric_reader'] = new ExternalMetricReader($store, $metrics);
    }
    $module = new RmmModule(
        $db,
        new \RivetCore\Support\SystemClock(),
        new EndpointTenancy($db),
        new EndpointAssets($db),
        new EndpointBridge($db, $mysqli),
        new EndpointSecretBox(),
        new EndpointAudit(),
        $sink,
        new EndpointModuleState($db),
        $options,
        null,
        new EndpointAccessPolicy($db),
        rivetWebhookUrlPolicy($mysqli),
        new EndpointEvents($mysqli),   // RivetCore 1.0.0-rc.9: rmm.* events onto the event bus (webhooks, event rules)
    );
    $built[$key] = [$mysqli, $module];

    return $module;
}

/**
 * Plain http to the external metric store is for the automated tests only: it needs BOTH the install constant that already exists for loopback test servers
 * (EA_ALLOW_INSECURE_HTTP, set by the scratch config.php and never in production) AND the webhook policy's private-address switch in the environment
 * (RIVETMSP_WEBHOOK_ALLOW_PRIVATE=1). Nothing else enables it; a production install has neither, so the store is https only.
 */
function rivetRmmExtStoreAllowHttp(): bool
{
    return defined('EA_ALLOW_INSECURE_HTTP') && EA_ALLOW_INSECURE_HTTP === true && getenv('RIVETMSP_WEBHOOK_ALLOW_PRIVATE') === '1';
}

/**
 * The external metric store's settings (RMM scale S4), or null while it is off, unconfigured or unreadable. Read from the settings row the request already loaded
 * (includes/load_global_settings.php), or with one query when nothing loaded it (cron, tests). The values are encrypted with encryptSetting(); a value that cannot be
 * decrypted counts as not configured.
 *
 * @return array{write_url:string,read_url:string,token:string}|null
 */
function rivetRmmExternalStoreConfig($mysqli = null): ?array
{
    $raw = $GLOBALS['config_rmm_extstore_raw'] ?? false;
    $on = $GLOBALS['config_rmm_extstore_enabled'] ?? null;
    $state = RmmStateFile::read(rivetRmmStateDir());
    if ($state !== null && !$state['enabled']) {
        return null;   // the module is off: nothing is ingested, so no store is wired and no statement is spent finding out
    }
    if ($on === null || ($on === 1 && !is_array($raw))) {
        $raw = null;
        $mysqli ??= $GLOBALS['mysqli'] ?? null;
        if ($mysqli instanceof \mysqli) {
            try {
                $res = mysqli_query($mysqli, 'SELECT config_rmm_extstore_enabled AS e, config_rmm_extstore_write_url AS w, config_rmm_extstore_read_url AS r, config_rmm_extstore_token AS t FROM settings WHERE company_id = 1');
                $row = $res ? mysqli_fetch_assoc($res) : null;
                if ($row && (int) $row['e'] === 1) {
                    $raw = ['write_url' => (string) $row['w'], 'read_url' => (string) $row['r'], 'token' => (string) $row['t']];
                }
            } catch (\Throwable) {
                $raw = null;   // the column is not there yet (new code, old schema)
            }
        }
    } elseif ($on !== 1) {
        return null;
    }
    if (!is_array($raw)) {
        return null;
    }
    $write = trim(decryptSetting($raw['write_url']));
    if ($write === '') {
        return null;
    }

    return ['write_url' => $write, 'read_url' => trim(decryptSetting($raw['read_url'])), 'token' => decryptSetting($raw['token'])];
}

/** The external store object (https only; the URLs are vetted by the same UrlPolicy as webhooks: public addresses, no redirects, the connection pinned), or null while it is off or unusable. */
function rivetRmmExternalStore($mysqli = null): ?VictoriaMetricsStore
{
    $ext = rivetRmmExternalStoreConfig($mysqli);
    if ($ext === null) {
        return null;
    }
    $mysqli ??= $GLOBALS['mysqli'] ?? null;
    try {
        return new VictoriaMetricsStore($ext['write_url'], rivetWebhookUrlPolicy($mysqli), null, $ext['read_url'] !== '' ? $ext['read_url'] : null, $ext['token'] !== '' ? $ext['token'] : null, null, 10, rivetRmmExtStoreAllowHttp());
    } catch (\Throwable $e) {
        error_log('RMM external metric store not used: ' . get_class($e));

        return null;
    }
}

/**
 * Drop the module's remembered access answers (RivetCore 1.0.0-rc.6: RmmAuthorizer memoizes policy and client-scope answers for the life of the
 * object). The module is built once per request, so a page never needs this; call it after changing a role, a role permission or a user's client
 * scope inside the same request (or in a long-lived process such as a test or a worker) when something later must see the change.
 */
function rivetRmmForgetAccess(?int $userId = null, $mysqli = null): void
{
    rivetRmmModule($mysqli)->authorizer()->forget($userId);
}

/**
 * The module's metric history reader. RivetCore 1.0.0-rc.39+ (roadmap: Postgres data store phase 1): reads through the SAME routed metric store
 * the module itself resolves (RmmModule::dataStores()->metrics() - the module wraps whatever sink it was given in a LazyMetricStore the first time
 * any store is touched, so this follows the rmm_data_store setting automatically instead of always reading rmm_metric_* on MariaDB directly). Falls
 * back to building its own MariaDB DatabaseMetricSink only in the unexpected case the module's resolved store is null (kept for safety, matches the
 * pre-rc.39 behaviour exactly). The daily tier of rc.11 answers windows over 7 days; the external store, when on, answers first.
 * Only call it once the module is known to be on: it is the one place besides the module that touches the hot RMM tables for reads.
 */
function rivetRmmMetricReader($mysqli = null): \RivetCore\Rmm\Contracts\RmmMetricReaderInterface
{
    $mysqli ??= $GLOBALS['mysqli'] ?? null;
    if (!$mysqli instanceof \mysqli) {
        throw new \RuntimeException('The RMM module needs the database connection.');
    }

    $db = rivetRmmModule($mysqli)->dataStores()->metrics()
        ?? new \RivetCore\Rmm\Support\DatabaseMetricSink(rivetCoreDb($mysqli), new \RivetCore\Support\SystemClock());
    $store = rivetRmmExternalStore($mysqli);

    // With the external store on, history is read from it first and from the database tier when it does not answer (the same pair the module wires).
    return $store !== null ? new ExternalMetricReader($store, $db) : $db;
}

/**
 * Is the module on? Answered from the state file when it holds a valid verdict (no database), from the settings row otherwise.
 * A missing or damaged file is "unknown", never "off".
 */
function rivetRmmEnabled($mysqli = null): bool
{
    // The edition kill switch is already in memory on every page (includes/load_global_settings.php): off means off, with no file and no query.
    if (isset($GLOBALS['config_core_rmm_enabled']) && (int) $GLOBALS['config_core_rmm_enabled'] !== 1) {
        return false;
    }
    $state = RmmStateFile::read(rivetRmmStateDir());
    if ($state !== null) {
        return $state['enabled'];
    }
    try {
        return rivetRmmModule($mysqli)->enabled();
    } catch (\Throwable) {
        return false;
    }
}

/**
 * Is a sub-switch (`policies`, `scripts`, `alerting`, `inventory_software`, ...) on? True only while the module itself is on (the edition kill switch, already in
 * memory on every page, comes first). Answered from the module's state file when it holds a valid verdict, so a page, a menu or the cron block asks the database
 * NOTHING while the module is off; a missing or damaged file falls back to the settings row (a missing file is "unknown", never "off").
 */
function rivetRmmFeatureOn(string $feature, $mysqli = null): bool
{
    if (isset($GLOBALS['config_core_rmm_enabled']) && (int) $GLOBALS['config_core_rmm_enabled'] !== 1) {
        return false;
    }
    $state = RmmStateFile::read(rivetRmmStateDir());
    if ($state !== null) {
        return $state['enabled'] && !empty($state['features'][$feature]);
    }
    try {
        return rivetRmmModule($mysqli)->featureOn($feature);
    } catch (\Throwable) {
        return false;
    }
}

/**
 * The Endpoints menu entries of RMM Phase 2 and 3 (RivetCore 1.0.0-rc.10), each shown only while the module AND its sub-switch are on. Answered from the state
 * file: no database query, and no module is built, while anything is off. The caller has already checked the RMM module grant. With a user id the Logs entries and the Starter
 * pack (the only ones that need an ability beyond viewing) are left out for a user who lacks it; that check builds the module, and only while the `logs` switch is on.
 *
 * @return list<array{href:string,label:string,icon:string,pages:list<string>,group:string}>
 */
function rivetRmmAutoNav(?int $userId = null): array
{
    $all = [
        ['policies', '/agent/rmm_policies.php', 'Policies', 'fa-sliders-h', ['rmm_policies.php'], 'automation'],
        // (the script library is a tab of the single Scripts page, drawn by agent/includes/side_nav.php: Scripts > Library, Scripts > Synced from <provider>)
        // RMM starter pack (RivetCore 1.0.0-rc.13): ready-made scripts, check sets and policy drafts. Administrators only (rmm.admin), shown with the script library's sub-switch.
        ['scripts', '/agent/rmm_starter_pack.php', 'Starter pack', 'fa-box-open', ['rmm_starter_pack.php'], 'automation'],
        ['scripts', '/agent/rmm_schedules.php', 'Schedules', 'fa-clock', ['rmm_schedules.php'], 'automation'],
        ['scripts', '/agent/rmm_approvals.php', 'Approvals', 'fa-user-check', ['rmm_approvals.php'], 'automation'],
        // RivetCore 1.0.0-rc.80: the emergency suspension and the execution policy (everyone who views devices sees the suspensions), and the execution audit (rmm.audit.read)
        ['scripts', '/agent/rmm_exec_control.php', 'Execution control', 'fa-shield-alt', ['rmm_exec_control.php'], 'automation'],
        ['scripts', '/agent/rmm_exec_audit.php', 'Execution audit', 'fa-clipboard-list', ['rmm_exec_audit.php'], 'automation'],
        ['scripts', '/agent/rmm_fields.php', 'Custom fields', 'fa-tags', ['rmm_fields.php'], 'automation'],
        ['alerting', '/agent/rmm_agent_alerts.php', 'Agent alerts', 'fa-bell', ['rmm_agent_alerts.php'], 'alerting'],
        ['alerting', '/agent/rmm_maintenance.php', 'Maintenance windows', 'fa-wrench', ['rmm_maintenance.php'], 'alerting'],
        ['alerting', '/agent/rmm_escalations.php', 'Escalation policies', 'fa-level-up-alt', ['rmm_escalations.php'], 'alerting'],
        // RMM Phase 8 (RivetCore 1.0.0-rc.11), sub-switch `logs` (off by default): the search needs the ability that reads job output, the rules the alert-management ability.
        ['logs', '/agent/rmm_logs.php', 'Logs', 'fa-scroll', ['rmm_logs.php'], 'logs'],
        ['logs', '/agent/rmm_log_rules.php', 'Log rules', 'fa-bullhorn', ['rmm_log_rules.php'], 'logs'],
        // RMM Phase 4 (RivetCore 1.0.0-rc.20), sub-switch `patching` (off by default): fleet compliance, the approvals queue of missing updates and the patch policies. Shown only to a
        // user holding rmm.patch.view (the policies page needs nothing beyond view to read; its forms need rmm.patch.manage and Core decides again).
        ['patching', '/agent/rmm_patch_compliance.php', 'Patch compliance', 'fa-shield-alt', ['rmm_patch_compliance.php'], 'patching'],
        ['patching', '/agent/rmm_patch_approvals.php', 'Patch approvals', 'fa-clipboard-check', ['rmm_patch_approvals.php'], 'patching'],
        ['patching', '/agent/rmm_linux_fleet.php', 'Linux fleet', 'fa-server', ['rmm_linux_fleet.php'], 'patching'],
        ['patching', '/agent/rmm_patch_policies.php', 'Patch policies', 'fa-calendar-check', ['rmm_patch_policies.php'], 'patching'],
        // RMM Phase 5 (RivetCore 1.0.0-rc.21), sub-switch `software_deploy` (off by default): the package catalog, the assignments and the deployed-versus-expected report. Shown only to a user
        // holding rmm.software.view (the pages read with view; their forms need rmm.software.manage / .deploy and Core decides again).
        ['software_deploy', '/agent/rmm_software_catalog.php', 'Software catalog', 'fa-boxes', ['rmm_software_catalog.php'], 'software'],
        ['software_deploy', '/agent/rmm_software_assignments.php', 'Software assignments', 'fa-bullseye', ['rmm_software_assignments.php'], 'software'],
        ['software_deploy', '/agent/rmm_software_report.php', 'Software report', 'fa-chart-bar', ['rmm_software_report.php'], 'software'],
        // Hypervisor visibility (RivetCore 1.0.0-rc.29), sub-switch `hypervisor` (off by default): Proxmox VE and Hyper-V hosts and their guests. Shown only to a user
        // holding rmm.hypervisor.view.
        ['hypervisor', '/agent/rmm_hypervisors.php', 'Hypervisors', 'fa-server', ['rmm_hypervisors.php', 'rmm_hypervisor_host.php', 'rmm_hypervisor_vm.php'], 'hypervisor'],
    ];
    $abilities = ['/agent/rmm_logs.php' => \RivetCore\Rmm\Authz\RmmAbility::JOB_RUN_SAVED, '/agent/rmm_log_rules.php' => \RivetCore\Rmm\Authz\RmmAbility::ALERT_MANAGE,
        '/agent/rmm_exec_audit.php' => \RivetCore\Rmm\Authz\RmmAbility::AUDIT_READ,
        '/agent/rmm_starter_pack.php' => \RivetCore\Rmm\Authz\RmmAbility::ADMIN,
        '/agent/rmm_patch_compliance.php' => \RivetCore\Rmm\Authz\RmmAbility::PATCH_VIEW, '/agent/rmm_patch_approvals.php' => \RivetCore\Rmm\Authz\RmmAbility::PATCH_VIEW,
        '/agent/rmm_patch_policies.php' => \RivetCore\Rmm\Authz\RmmAbility::PATCH_VIEW, '/agent/rmm_linux_fleet.php' => \RivetCore\Rmm\Authz\RmmAbility::PATCH_VIEW,
        '/agent/rmm_software_catalog.php' => \RivetCore\Rmm\Authz\RmmAbility::SOFTWARE_VIEW, '/agent/rmm_software_assignments.php' => \RivetCore\Rmm\Authz\RmmAbility::SOFTWARE_VIEW,
        '/agent/rmm_software_report.php' => \RivetCore\Rmm\Authz\RmmAbility::SOFTWARE_VIEW,
        '/agent/rmm_hypervisors.php' => \RivetCore\Rmm\Authz\RmmAbility::HYPERVISOR_VIEW];
    $out = [];
    foreach ($all as [$feature, $href, $label, $icon, $pages, $group]) {
        if (rivetRmmFeatureOn($feature)) {
            // an entry that needs an ability is drawn only for a user who has it (when the caller names the user); the page and the handler check again
            if ($userId !== null && isset($abilities[$href])) {
                $authz = rivetRmmModule()->authorizer();
                if (!$authz->allowed($userId, \RivetCore\Rmm\Authz\RmmAbility::DEVICE_VIEW, 0) || !$authz->allowed($userId, $abilities[$href], 0)) {
                    continue;
                }
            }
            $out[] = ['href' => $href, 'label' => $label, 'icon' => $icon, 'pages' => $pages, 'group' => $group];
        }
    }

    return $out;
}

/**
 * Make the state file agree with the database (after the updater, a restore, or the switch changed outside the module). Safe to call anywhere;
 * never throws. Returns false when there is no usable state directory.
 */
function rivetRmmSyncState($mysqli = null): bool
{
    try {
        return rivetRmmModule($mysqli)->syncState();
    } catch (\Throwable $e) {
        error_log('RMM state sync skipped: ' . $e->getMessage());

        return false;
    }
}

/** The RMM job handlers (queued ingest) on a job worker. Does nothing, and loads nothing, while the state file says the module is off. */
function rivetRmmRegisterHandlers(\RivetCore\Jobs\JobWorker $worker, $mysqli): void
{
    if (!RmmStateFile::enabled(rivetRmmStateDir())) {
        return;
    }
    try {
        rivetRmmModule($mysqli)->registerHandlers($worker);
    } catch (\Throwable $e) {
        error_log('RMM job handlers not registered: ' . $e->getMessage());
    }
}

/**
 * Housekeeping from cron/cron.php. Skipped entirely, with no module load, while the state file says the module is off; a file that disagrees
 * with the settings row (a restore, a manual edit) is corrected first, so the file never stays wrong for longer than one cron tick.
 *
 * @return array<string,int>
 */
function rivetRmmHousekeeping($mysqli): array
{
    $dir = rivetRmmStateDir();
    // On = the edition kill switch (settings.config_core_rmm_enabled) AND the master switch (endpoint_agent_settings.enabled). Either table or
    // column may not exist yet (code deployed before the database update): that reads as off.
    $edition = @mysqli_query($mysqli, 'SELECT config_core_rmm_enabled FROM settings WHERE company_id = 1');
    $row = $edition && (int) (mysqli_fetch_row($edition)[0] ?? 0) === 1 ? @mysqli_query($mysqli, 'SELECT enabled FROM endpoint_agent_settings WHERE id = 1') : false;
    $dbOn = $row && (int) (mysqli_fetch_row($row)[0] ?? 0) === 1;
    if (!$dbOn && !RmmStateFile::enabled($dir)) {
        return [];
    }
    if ($dir !== null && RmmStateFile::enabled($dir) !== $dbOn) {
        rivetRmmSyncState($mysqli);
    }
    if (!$dbOn) {
        return [];
    }

    return rivetRmmModule($mysqli)->housekeeping()->run();
}

/** The authenticated technician for the REST API and the web handlers. */
function rivetRmmPrincipal(int $userId, string $userName): RmmPrincipal
{
    return new RmmPrincipal($userId, $userName);
}

/** May this user apply the log preset compliance baseline / change remote-tools settings (RMM administrator, independent of the module-level permission that only gates reaching the page)? */
function rivetRmmLogPresetAdmin(int $userId, $mysqli = null): bool
{
    try {
        return rivetRmmModule($mysqli)->authorizer()->allowed($userId, \RivetCore\Rmm\Authz\RmmAbility::ADMIN, 0, false);
    } catch (\Throwable) {
        return false;
    }
}

/**
 * The install-wide "Security event log presets" compliance fact (RivetCore 1.0.0-rc.54, {@see \RivetCore\Compliance\Check\SecurityLogPresetsCheck}): are the
 * Windows security event-log presets of the compliance baseline ({@see \RivetCore\Rmm\Logs\SecurityLogPresets::complianceBaseline()}) collected? This is ONE
 * installation-wide setting (the presets are not per client), so every caller - the install-wide Automatic checks list and every client's compliance view -
 * shows the exact same result; nothing here is computed per client. The wording is copied verbatim from SecurityLogPresetsCheck::evaluate() (not reachable
 * directly: that class needs Core's FrameworkProfile/RequirementsProviderInterface system, which this edition does not wire in - RivetMSP's own compliance
 * catalog uses the simpler Framework-keyed check model instead), so a reader never sees two different tellings of the same fact.
 *
 * @return array{status:string,summary:string,lines:list<string>,logs_on:bool,chosen:bool,baseline:list<string>,missing:list<string>}
 */
function rivetRmmLogPresetsComplianceFact($mysqli = null): array
{
    $want = \RivetCore\Rmm\Logs\SecurityLogPresets::complianceBaseline();
    $caveat = 'Caveat: a preset only reads events Windows writes; the matching Advanced Audit Policy subcategory must be on, and this system does not read the audit policy of a device.';
    try {
        $rmm = rivetRmmModule($mysqli);
        $rs = $rmm->remoteSettings();
        $have = $rs->logPresets();
        $logsOn = rivetRmmFeatureOn('logs', $mysqli);
        $chosen = $rs->logPresetsChosen();
    } catch (\Throwable) {
        return ['status' => 'na', 'summary' => 'Not available yet (run the database update).', 'lines' => [], 'logs_on' => false, 'chosen' => false, 'baseline' => $want, 'missing' => $want];
    }
    $missing = array_values(array_diff($want, $have));
    if (!$logsOn) {
        return ['status' => 'fail', 'summary' => 'Log collection is off, so no security events are collected.', 'lines' => [
            'Not met: the log collection switch is off.',
            ...($missing === [] ? [] : ['Evidence: ' . count($missing) . ' of ' . count($want) . ' baseline presets are not saved.']),
            'Remediation: turn log collection on, then ' . ($missing === [] ? 'keep' : 'apply') . ' the compliance baseline presets.',
            $caveat,
        ], 'logs_on' => false, 'chosen' => $chosen, 'baseline' => $want, 'missing' => $missing];
    }
    if ($missing !== []) {
        return ['status' => 'fail', 'summary' => 'Not every security event preset of the compliance baseline is enabled.', 'lines' => [
            'Not met: ' . count($missing) . ' of ' . count($want) . ' baseline presets are not enabled.',
            ...array_map(static fn (string $id): string => 'Remediation: ' . \RivetCore\Rmm\Logs\SecurityLogPresets::remediation($id) . '.', $missing),
            $caveat,
        ], 'logs_on' => true, 'chosen' => $chosen, 'baseline' => $want, 'missing' => $missing];
    }

    return ['status' => 'pass', 'summary' => 'All ' . count($want) . ' security event presets of the compliance baseline are enabled.', 'lines' => [
        'Met: log collection is on and every baseline preset is enabled (' . implode(', ', $want) . ').',
        $caveat,
    ], 'logs_on' => true, 'chosen' => $chosen, 'baseline' => $want, 'missing' => []];
}

/**
 * A count of this client's Windows devices that are online and have announced the log-collection capability - NOT proof that any of them is actually being
 * audited (a preset cannot see a device's Windows audit policy). Label it as a device count wherever it is shown, never as a per-client compliance score:
 * {@see rivetRmmLogPresetsComplianceFact()} is the one fact, the same for every client.
 */
function rivetRmmLogCapableWindowsDeviceCount(\mysqli $mysqli, int $clientId): int
{
    try {
        $cfg = rivetRmmModule($mysqli)->settings()->get();
        $onlineSince = gmdate('Y-m-d H:i:s', time() - (int) ($cfg['offline_after_s'] ?? 900));
        $sql = 'SELECT COUNT(*) AS n FROM endpoint_agent_devices d LEFT JOIN rmm_device_state s ON s.device_id = d.device_id '
            . 'WHERE d.client_id = ? AND d.revoked_at IS NULL AND d.retired_at IS NULL AND d.os = \'windows\' AND d.last_checkin_at >= ? '
            . 'AND s.capabilities_json LIKE \'%"logs:collect"%\'';
        $stmt = mysqli_prepare($mysqli, $sql);
        if (!$stmt) {
            return 0;
        }
        mysqli_stmt_bind_param($stmt, 'is', $clientId, $onlineSince);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;

        return (int) ($row['n'] ?? 0);
    } catch (\Throwable) {
        return 0;
    }
}

/**
 * Build the request object from the PHP superglobals. TLS and proxy trust stay RivetMSP's decision: TLS is required unless the connection is https,
 * on port 443, or relayed by a proxy on this host / private network that says so (X-Forwarded-Proto: https).
 *
 * @param list<string> $pathSegments segments after the resource (technician API)
 */
function rivetRmmRequest(string $endpoint, array $pathSegments = []): RmmRequest
{
    $headers = [];
    foreach ($_SERVER as $k => $v) {
        if (is_string($v) && strncmp($k, 'HTTP_', 5) === 0) {
            $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
        }
    }
    if (isset($_SERVER['CONTENT_TYPE'])) {
        $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
    }
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($auth === '' && function_exists('getallheaders')) {
        $all = getallheaders();
        $auth = $all['Authorization'] ?? $all['authorization'] ?? '';
    }
    if ($auth !== '') {
        $headers['authorization'] = (string) $auth;
    }
    $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $port443 = (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    $peer = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $peerIsLocal = filter_var($peer, FILTER_VALIDATE_IP) !== false
        && filter_var($peer, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    $proxied = $peerIsLocal && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $query = [];
    foreach ($_GET as $k => $v) {
        $query[(string) $k] = is_string($v) ? $v : '';
    }
    $len = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : null;

    return new RmmRequest(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        $endpoint,
        $pathSegments,
        $query,
        $headers,
        getIP(),
        isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : null,
        $https || $port443 || $proxied,
        $len,
        fopen('php://input', 'rb') ?: null,
    );
}
