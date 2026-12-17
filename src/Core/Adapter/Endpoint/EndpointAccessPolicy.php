<?php

declare(strict_types=1);

namespace RivetMSP\Core\Adapter\Endpoint;

use RivetCore\Contracts\AccessPolicyInterface;
use RivetCore\Database\DatabaseInterface;
use RivetCore\Rmm\Authz\RmmAbility;
use RivetCore\Security\SecurityAbility;

/**
 * Maps the rmm.* abilities onto RivetMSP's role model: the permission level of a role for a module (user_role_permissions joined to
 * modules, the lookup lookupUserPermission() does for the signed-in user, here keyed by user id) and the administrator flag
 * (user_roles.role_is_admin). Same matrix as RivetIT minus module-only logins, which RivetMSP does not have:
 *
 *   rmm.device.view                          module_rmm >= 1
 *   rmm.job.run_saved, rmm.job.reboot        view + module_rmm_scripts >= 2
 *   rmm.job.run_script                       view + module_rmm_scripts >= 3
 *   rmm.remote.launch                        view + module_rmm_remote_connect >= 1
 *   rmm.device.manage, rmm.token.manage, rmm.binary.publish, rmm.admin    role_is_admin
 *
 *   rmm.job.approve (RMM Phase 2)            role_is_admin; plus a role with module_rmm_scripts >= 3 ONLY while the administrator has switched on
 *                                            "RMM scripts level 3 users may approve" (settings.config_rmm_approve_scripts_lvl3, off by default: the point
 *                                            of an approval is a second person, so it is not handed to everyone who may run scripts).
 *   rmm.alert.manage (RMM Phase 3)           role_is_admin, or module_rmm >= 2 (write): acknowledge/resolve alerts, maintenance windows of one client or
 *                                            device, a device's parent. A role with module_rmm 1 keeps view only.
 *   rmm.remote.manage (RMM Phase 6)          role_is_admin; plus a role with module_rmm_scripts >= 3 AND module_rmm_remote_connect >= 1 ONLY while the administrator has switched on
 *                                            "RMM level 3 users with remote access may use the remote tools" (settings.config_rmm_remote_manage_lvl3, off by default):
 *                                            the service and process managers, downloading a file from a device and the Mesh terminal and files views. A stronger
 *                                            grant than rmm.remote.launch, so it is not handed to everyone who may open a desktop session. Sending a file TO a device
 *                                            and the remote-tools settings stay rmm.admin (administrators only).
 *   rmm.patch.view (RMM Phase 4)             view + module_rmm >= 1 (the same as rmm.device.view): patch state, history, compliance, policies, rings and rules
 *   rmm.patch.manage (RMM Phase 4)           view + module_rmm_scripts >= 2 (the same as rmm.job.run_saved): scan, approve, decline, dry run, rules, rings, patch policies
 *   rmm.patch.install (RMM Phase 4)          view + module_rmm_scripts >= 3 (the same as rmm.job.run_script, STRONGER than reboot): a real installation of approved updates
 *                                            on devices. A second person's approval of a patch request (kind `patch`) additionally needs rmm.job.approve, which is unchanged.
 *   rmm.software.view (RMM Phase 5)          view + module_rmm >= 1 (the same as rmm.device.view): the software catalog, assignments, what each device has and the deployment report
 *   rmm.software.manage (RMM Phase 5)        view + module_rmm_scripts >= 2 (the same as rmm.job.run_saved): edit the catalog (packages, versions), ask a device what it has, a dry run
 *   rmm.software.deploy (RMM Phase 5)        view + module_rmm_scripts >= 3 (the same as rmm.job.run_script, STRONGER than reboot): assignments (they change machines by themselves
 *                                            later), a real install or removal, and deciding a software approval (kind `software`, which additionally needs rmm.job.approve). The list of hosts
 *                                            installers may be downloaded from, and LOWERING a package's two-person flag, stay rmm.admin (administrators only).
 *   rmm.change.view (RMM change monitoring)   view + module_rmm_scripts >= 2 (the same as rmm.job.run_saved): a change record can hold configuration text
 *   rmm.change.manage (RMM change monitoring) view + module_rmm >= 2 (the same as rmm.alert.manage): presets, custom watches and rules. The change_monitor switch and the caps stay rmm.admin.
 *   rmm.script.run_system (rc.80)            like rmm.job.run_saved: view + module_rmm_scripts >= 2. Asked only while exec_approval_enforcement is on; the legacy run abilities still gate the same actions.
 *   rmm.script.run_restricted (rc.80)        view + module_rmm_scripts >= 2 (a technician who runs saved scripts).
 *   rmm.script.run_current_user (rc.80)      view + module_rmm_scripts >= 3 (the context acts inside a user's session: the bar of an ad hoc script).
 *   rmm.script.approve_final, rmm.exec.suspend, rmm.audit.read (rc.80)   role_is_admin only. RivetMSP has no separate role module for them (RivetIT has two): a technician never holds them.
 *
 * Security module (rc.86), subject ('client', id); the client scope is Core's, this is the role bar:
 *   security.view                            module_rmm >= 1 (like rmm.device.view)
 *   security.manage                          role_is_admin, or module_rmm >= 2 (like rmm.alert.manage): integrations, finding status
 *   config.edit                              module_rmm_scripts >= 2 (a technician who runs saved scripts): author drafts
 *   config.approve                           role_is_admin; plus module_rmm_scripts >= 3 ONLY while "RMM scripts level 3 users may approve" is on (the "manager"). The author never approves
 *                                            their own change: that rule is Core's ApprovalPolicy, not this map.
 *   config.deploy                            module_rmm_scripts >= 3
 *   wazuh.manager.edit                       role_is_admin only
 *
 * An administrator holds every module at full access (as lookupUserPermission() does). Only active agents (staff, users.user_type 1) hold
 * anything: a client-portal contact, a disabled or an archived account is denied every ability, whatever role row it carries. The client
 * scope (user_client_permissions) is the tenancy adapter's job. An ability the policy does not know is denied.
 */
final class EndpointAccessPolicy implements AccessPolicyInterface
{
    public function __construct(private DatabaseInterface $database)
    {
    }

    public function can(?int $userId, string $ability, ?string $subjectType = null, string|int|null $subjectId = null, array $context = []): bool
    {
        try {
            return $this->decide($userId, $ability);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @var array<int,?array<string,mixed>> the user row each check needs, kept for THIS REQUEST only (see userRow()). */
    private array $userRows = [];

    /**
     * The user (and role) row an ability check reads. A web request asks about a dozen abilities (the asset page), so under a per-request SAPI (php-fpm, cgi,
     * apache, php -S: nothing but the request lives in this object) it is read once. A long-running CLI process (cron, the MCP server, tests) never keeps it:
     * a deactivated, demoted or client-restricted user must not keep access past the next decision, and there is no time window.
     *
     * @return array<string,mixed>|null
     */
    private function userRow(int $userId): ?array
    {
        $perRequest = \PHP_SAPI !== 'cli' && \PHP_SAPI !== 'phpdbg';
        if ($perRequest && array_key_exists($userId, $this->userRows)) {
            return $this->userRows[$userId];
        }
        $row = $this->database->fetchOne(
            'SELECT u.user_status, u.user_archived_at, u.user_type, u.user_role_id, r.role_is_admin
             FROM users u LEFT JOIN user_roles r ON r.role_id = u.user_role_id WHERE u.user_id = ?',
            [$userId]
        );
        if ($perRequest) {
            $this->userRows[$userId] = $row;
        }

        return $row;
    }

    private function decide(?int $userId, string $ability): bool
    {
        if ($userId === null || $userId <= 0 || !in_array($ability, [...RmmAbility::all(), ...SecurityAbility::all()], true)) {
            return false;
        }
        $u = $this->userRow($userId);
        if ($u === null || (int) $u['user_status'] !== 1 || $u['user_archived_at'] !== null || (int) $u['user_type'] !== 1) {
            return false;
        }
        $admin = (int) ($u['role_is_admin'] ?? 0) === 1;
        if (RmmAbility::isAdministrative($ability) || $ability === SecurityAbility::WAZUH_MANAGER_EDIT) {
            return $admin;
        }
        if ($admin) {
            return true;
        }
        $roleId = (int) $u['user_role_id'];
        if ($roleId <= 0) {
            return false;
        }
        if ($this->level($roleId, 'module_rmm') < 1) {
            return false;
        }

        return match ($ability) {
            RmmAbility::DEVICE_VIEW => true,
            RmmAbility::JOB_RUN_SCRIPT, RmmAbility::SCRIPT_RUN_CURRENT_USER => $this->level($roleId, 'module_rmm_scripts') >= 3,
            // RivetCore rc.80 execution contexts: System (asked only while exec_approval_enforcement is on) and Restricted are like run_saved, Current User (it acts inside a
            // user's session) has the bar of an ad hoc script. rmm.script.approve_final, rmm.exec.suspend and rmm.audit.read are NOT mapped for a technician: they fall to
            // `default => false`, and the administrator early return above gives an administrator all six.
            RmmAbility::SCRIPT_RUN_SYSTEM, RmmAbility::SCRIPT_RUN_RESTRICTED,
            RmmAbility::JOB_RUN_SAVED, RmmAbility::JOB_REBOOT => $this->level($roleId, 'module_rmm_scripts') >= 2,
            RmmAbility::REMOTE_LAUNCH => $this->level($roleId, 'module_rmm_remote_connect') >= 1,
            RmmAbility::ALERT_MANAGE => $this->level($roleId, 'module_rmm') >= 2,
            RmmAbility::PATCH_VIEW => true,
            RmmAbility::PATCH_MANAGE => $this->level($roleId, 'module_rmm_scripts') >= 2,
            RmmAbility::PATCH_INSTALL => $this->level($roleId, 'module_rmm_scripts') >= 3,
            RmmAbility::SOFTWARE_VIEW => true,
            RmmAbility::SOFTWARE_MANAGE => $this->level($roleId, 'module_rmm_scripts') >= 2,
            RmmAbility::SOFTWARE_DEPLOY => $this->level($roleId, 'module_rmm_scripts') >= 3,
            // RMM change monitoring (rc.22): a change record can hold configuration text, so view is like run_saved; presets, custom watches and rules are like alert.manage
            RmmAbility::CHANGE_VIEW => $this->level($roleId, 'module_rmm_scripts') >= 2,
            RmmAbility::CHANGE_MANAGE => $this->level($roleId, 'module_rmm') >= 2,
            // rc.29 hypervisor visibility: view is like device/software view (module_rmm >= 1, already guaranteed by the gate above - spelled out
            // here anyway rather than left as a bare `true`, so this arm does not silently become fail-open if that outer gate is ever refactored
            // away), manage (ignore a VM/host, thresholds) is like alert/change manage.
            RmmAbility::HYPERVISOR_VIEW => $this->level($roleId, 'module_rmm') >= 1,
            RmmAbility::HYPERVISOR_MANAGE => $this->level($roleId, 'module_rmm') >= 2,
            RmmAbility::REMOTE_MANAGE => $this->level($roleId, 'module_rmm_scripts') >= 3 && $this->level($roleId, 'module_rmm_remote_connect') >= 1 && $this->level3MayManageRemote(),
            SecurityAbility::VIEW => $this->level($roleId, 'module_rmm') >= 1,
            SecurityAbility::MANAGE => $this->level($roleId, 'module_rmm') >= 2,
            SecurityAbility::CONFIG_EDIT => $this->level($roleId, 'module_rmm_scripts') >= 2,
            SecurityAbility::CONFIG_APPROVE => $this->level($roleId, 'module_rmm_scripts') >= 3 && $this->level3MayApprove(),
            SecurityAbility::CONFIG_DEPLOY => $this->level($roleId, 'module_rmm_scripts') >= 3,
            RmmAbility::JOB_APPROVE => $this->level($roleId, 'module_rmm_scripts') >= 3 && $this->level3MayApprove(),
            default => false,
        };
    }

    /** The administrator's switch for the remote tools (Administration > Endpoint agent > Remote tools). A missing column (code newer than the schema) means off. */
    private function level3MayManageRemote(): bool
    {
        $r = $this->database->fetchOne('SELECT config_rmm_remote_manage_lvl3 AS v FROM settings WHERE company_id = 1');

        return $r !== null && (int) $r['v'] === 1;
    }

    /** The administrator's switch for level 3 script users (Administration > Endpoint agent > Approvals). A missing column (code newer than the schema) means off. */
    private function level3MayApprove(): bool
    {
        $r = $this->database->fetchOne('SELECT config_rmm_approve_scripts_lvl3 AS v FROM settings WHERE company_id = 1');

        return $r !== null && (int) $r['v'] === 1;
    }

    private function level(int $roleId, string $module): int
    {
        $row = $this->database->fetchOne(
            'SELECT p.user_role_permission_level AS lvl FROM user_role_permissions p JOIN modules m ON m.module_id = p.module_id
             WHERE p.user_role_id = ? AND m.module_name = ?',
            [$roleId, $module]
        );

        return $row === null ? 0 : (int) $row['lvl'];
    }
}
