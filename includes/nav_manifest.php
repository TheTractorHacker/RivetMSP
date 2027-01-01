<?php
// RivetCore navigation manifest (rc.85), the MSP side: maps entry and tab ids to MSP pages and supplies the viewer context.
// The manifest says what to draw and when; every page and handler still checks permissions itself.

/** URL of every MSP entry/tab, or null where the page does not exist here. An entry id alone is its first tab. */
function rivetNavManifestUrls(): array
{
    return [
        'dashboard' => '/agent/dashboard.php',
        'alerts' => ['open' => '/agent/rmm_alerts.php', 'agent_alerts' => '/agent/rmm_agent_alerts.php', 'maintenance' => '/agent/rmm_maintenance.php', 'escalations' => '/agent/rmm_escalations.php', 'log_rules' => '/agent/rmm_log_rules.php'],
        'assets' => ['active' => '/agent/assets.php', 'trash' => '/agent/asset_trash.php'],
        'locations' => '/agent/locations.php',
        'vendors' => '/agent/vendors.php',
        'licenses' => '/agent/software.php',
        'domains' => '/agent/domains.php',
        'certificates' => '/agent/certificates.php',
        'networks' => '/agent/networks.php',
        'endpoint_overview' => ['dashboard' => '/agent/rmm_dashboard.php', 'fleet' => '/agent/rmm_fleet.php', 'linux_fleet' => '/agent/rmm_linux_fleet.php'],
        'enrolment' => ['add_device' => '/agent/rmm_add_device.php', 'device_approvals' => '/agent/rmm_device_approvals.php', 'groups' => '/agent/rmm_groups.php'],
        'automation' => ['scripts' => '/agent/rmm_scripts.php', 'schedules' => '/agent/rmm_schedules.php', 'script_approvals' => '/agent/rmm_approvals.php', 'execution' => '/agent/rmm_exec_control.php',
            'execution_audit' => '/agent/rmm_exec_audit.php', 'policies' => '/agent/rmm_policies.php', 'check_policies' => '/agent/rmm_checks.php', 'custom_fields' => '/agent/rmm_fields.php', 'starter_pack' => '/agent/rmm_starter_pack.php'],
        'patching_software' => ['patch_compliance' => '/agent/rmm_patch_compliance.php', 'patch_approvals' => '/agent/rmm_patch_approvals.php', 'patch_policies' => '/agent/rmm_patch_policies.php',
            'catalog' => '/agent/rmm_software_catalog.php', 'assignments' => '/agent/rmm_software_assignments.php', 'software_report' => '/agent/rmm_software_report.php'],
        'logs' => '/agent/rmm_logs.php',
        'configuration' => ['profiles' => '/admin/config_profiles.php', 'editor' => '/admin/config_editor.php', 'revisions' => '/admin/config_revisions.php', 'approvals' => '/admin/config_approvals.php', 'deployments' => '/admin/config_deployments.php', 'drift' => '/admin/config_drift.php'],
        'security' => ['overview' => '/agent/security.php', 'apps' => '/agent/security_apps.php', 'agents' => '/agent/security_agents.php', 'wazuh' => '/agent/security_wazuh.php', 'clamav' => '/agent/security_clamav.php', 'threats' => '/agent/security_threats.php', 'quarantine' => '/agent/security_quarantine.php', 'scans' => '/agent/security_scans.php', 'findings' => '/agent/security_findings.php'],
        'modules' => '/admin/modules.php',
        'price_quotes' => '/agent/quotes.php',
    ];
}

/** The URL of an entry (its first tab) or of one tab; null when MSP has no such page (configuration management and most Security tabs are not built here yet). */
function rivetNavManifestUrl(string $entryId, ?string $tabId = null): ?string
{
    $u = rivetNavManifestUrls()[$entryId] ?? null;
    if (is_array($u)) {
        return $tabId === null ? (reset($u) ?: null) : ($u[$tabId] ?? null);
    }

    return $tabId === null ? $u : null;
}

/** The edition access policy over the request's connection (the one the RMM module is built with), for the Security abilities the manifest asks about. */
function rivetNavSecurityPolicy(): \RivetMSP\Core\Adapter\Endpoint\EndpointAccessPolicy
{
    static $policy = null;

    return $policy ??= new \RivetMSP\Core\Adapter\Endpoint\EndpointAccessPolicy(rivetCoreDb($GLOBALS['mysqli']));
}

/** The viewer context: enabled switches, abilities (Core RMM abilities for this user) and the MSP gates. */
function rivetNavManifestContext(?int $userId, array $extraReserved = [], array $deviceFacts = [], bool $vendorRmm = false): \RivetCore\Navigation\ManifestContext
{
    $switches = $vendorRmm ? ['scripts'] : [];   // the vendor RMM integration serves the scripts page without the agent's sub-switch
    foreach (['alerting', 'logs', 'scripts', 'policies', 'patching', 'software_deploy', 'inventory_software', 'hypervisor', 'security_config', 'security_providers', 'config_management', 'wazuh', 'clamav'] as $f) {
        if (function_exists('rivetRmmFeatureOn') && rivetRmmFeatureOn($f)) {
            $switches[] = $f;
        }
    }
    // The Security sub-switches only count while their parents are on (Core's RmmSettings::SECURITY_REQUIRES; the state file already collapses them, this is belt and braces).
    foreach (\RivetCore\Rmm\Settings\RmmSettings::SECURITY_REQUIRES as $sw => $needs) {
        if (in_array($sw, $switches, true) && array_diff($needs, $switches) !== []) {
            $switches = array_values(array_diff($switches, [$sw]));
        }
    }
    $ability = static function (string $a) use ($userId): bool {
        if ($userId === null || !function_exists('rivetRmmModule')) {
            return false;
        }
        if (in_array($a, ['config.edit', 'config.approve', 'config.deploy', 'security.view', 'security.manage'], true)) {
            // Security module abilities: the role-level question (client 0) through the edition's own policy, the same one Core asks.
            return rivetNavSecurityPolicy()->can($userId, $a, 'client', 0);
        }
        $map = ['alert.manage' => \RivetCore\Rmm\Authz\RmmAbility::ALERT_MANAGE, 'audit.read' => \RivetCore\Rmm\Authz\RmmAbility::AUDIT_READ,
            'patch.view' => \RivetCore\Rmm\Authz\RmmAbility::PATCH_VIEW, 'software.view' => \RivetCore\Rmm\Authz\RmmAbility::SOFTWARE_VIEW, 'job.run_saved' => \RivetCore\Rmm\Authz\RmmAbility::JOB_RUN_SAVED];
        if (!isset($map[$a])) {
            return false;
        }
        $authz = rivetRmmModule()->authorizer();

        return $authz->allowed($userId, \RivetCore\Rmm\Authz\RmmAbility::DEVICE_VIEW, 0) && $authz->allowed($userId, $map[$a], 0);
    };
    $gate = static function (string $g) use ($userId): bool {
        return match ($g) {
            'module.client' => function_exists('lookupUserPermission') && lookupUserPermission('module_client') >= 1,
            'assets.level3' => function_exists('lookupUserPermission') && lookupUserPermission('module_support') >= 3,
            'admin' => function_exists('rivetRmmModule') && $userId !== null && rivetRmmModule()->authorizer()->allowed($userId, \RivetCore\Rmm\Authz\RmmAbility::ADMIN, 0),
            'vendor_rmm' => !empty($GLOBALS['config_module_enable_rmm']),
            'intune' => function_exists('rivetAssetsHaveIntune') && rivetAssetsHaveIntune(),
            'installer.allowed' => true,
            default => false,
        };
    };

    return new \RivetCore\Navigation\ManifestContext('msp', $switches, $ability, $gate, array_merge(['Clients', 'Tickets', 'Reports', 'Work', 'Billing'], $extraReserved), $deviceFacts);
}


/** True when any asset has an Intune link (the Intune source is only offered then). */
function rivetAssetsHaveIntune(): bool
{
    static $has = null;
    if ($has === null) {
        $r = isset($GLOBALS['mysqli']) ? @mysqli_query($GLOBALS['mysqli'], 'SELECT 1 FROM asset_intune_links LIMIT 1') : false;
        $has = $r && mysqli_num_rows($r) > 0;
    }

    return $has;
}

/** The Source filter values this viewer is offered on the Assets page (RivetCore AssetSources), limited to the ones this edition can query: id => label. */
function rivetAssetSourcesOffered(?int $userId): array
{
    $ctx = rivetNavManifestContext($userId, [], [], !empty($GLOBALS['config_module_enable_rmm']));
    $out = [];
    foreach (\RivetCore\Navigation\AssetSources::offered($ctx) as $s) {
        if (in_array($s['id'], ['agent', 'vendor', 'intune', 'hypervisor', 'unmanaged'], true)) {   // Mobile (MDM) has no asset link table in MSP
            $out[$s['id']] = $s['label'];
        }
    }

    return $out;
}

/** SQL condition on the `assets` table for one Source value ('' for none or an unknown value). Fixed strings only. */
function rivetAssetSourceSql(string $id): string
{
    $agent = "EXISTS (SELECT 1 FROM endpoint_agent_devices sd WHERE sd.asset_id = assets.asset_id AND sd.retired_at IS NULL AND sd.revoked_at IS NULL)";
    $vendor = "EXISTS (SELECT 1 FROM asset_rmm_links sv WHERE sv.asset_id = assets.asset_id)";
    $intune = "EXISTS (SELECT 1 FROM asset_intune_links si WHERE si.asset_id = assets.asset_id)";
    $hyper = "EXISTS (SELECT 1 FROM endpoint_agent_devices sh JOIN rmm_hypervisor_hosts hh ON hh.device_id = sh.device_id WHERE sh.asset_id = assets.asset_id)";

    return match ($id) {
        'agent' => "AND $agent",
        'vendor' => "AND $vendor",
        'intune' => "AND $intune",
        'hypervisor' => "AND $hyper",
        'unmanaged' => "AND NOT $agent AND NOT $vendor AND NOT $intune",
        default => '',
    };
}
