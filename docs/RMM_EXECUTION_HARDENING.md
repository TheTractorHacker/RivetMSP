# RMM execution security hardening (RivetCore 1.0.0-rc.80)

How RivetMSP adopts the execution contexts, the approval chain, the emergency suspension and the execution audit of RivetCore rc.80. The contract is
RivetCore's `docs/rmm/EXECUTION_CONTEXTS.md`; the checklist this follows is `docs/rmm/EXEC_EDITION_ADOPTION.md`.

## Rollout (nothing changes until step 4)

1. **Update** (database 2.6.144): applies Core migrations 0056 and 0057 *before* the code serves script jobs (without 0057 Core refuses every script job as
   suspended). `exec_approval_enforcement` stays off: a System run is decided exactly as before. Update Database is idempotent; `db.sql` carries the same schema
   for new installs.
2. **Roles**: `RMM scripts` level 2 runs System and Restricted scripts, level 3 also Current User and free-form scripts. **Administrators alone** hold the final
   approval (`rmm.script.approve_final`), the suspension (`rmm.exec.suspend`) and the execution audit (`rmm.audit.read`): RivetMSP has no separate role module for
   them (RivetIT has two). A named non-administrator cannot be made a final approver in this edition.
3. **Automation**: decide whether automation runs Restricted, or as an administrator identity with "administrator may approve his own request".
4. **Switch** (Endpoints > Automation > Execution control > Execution policy): empty the approval queue, then turn on "Enforce the approval chain for System
   scripts". A technician's System run then needs a second technician and a final approval; an administrator's needs one other final approver. Turning it off
   is immediate and audited.

## Where the edition runs scripts, and how each is gated

| Path | Gate |
|---|---|
| Library run, schedule, ad hoc and saved-script run on an agent device | Core (`ScriptActions`, `TechnicianActions::submitJob`): abilities, context capability, chain, suspension, audit. The forms pass `execution_context` and `user_session`. |
| Tactical RMM script run (`agent/post/rmm_script_run.php`), device command (`agent/post/rmm_action.php` `run_command`), automation `run_script` | `rivetRmmExecLegacyGate()` (includes/rmm_exec_ui.php): a client or site (or instance) suspension stops it; while the chain is enforced it is refused (a Tactical run cannot follow it); the decision is written to the execution audit. With the switch off and nothing suspended it runs exactly as before. |
| `EndpointBridge::savedPowerShellScript()` | Read only by Core inside `submitJob()`; `tests/msp_exec_hardening_rc80.php` fails if another caller appears. |

Known limit: a Tactical-managed asset has no RivetMSP agent device, so a *group* or *device* suspension does not reach it (instance, client and site do).
The context selector is never offered on the Tactical (synced script) path: Tactical cannot run Restricted or Current User.

## Pages and labels

* Execution control (`agent/rmm_exec_control.php`): suspensions list, suspend and resume with a required reason, the policy and the switch with its warning.
* Execution audit (`agent/rmm_exec_audit.php`, administrators): read-only, filters event, context, result, device, client, requester, approver, job, dates.
* Job state `refused` (the agent executed nothing) and reason `context_mismatch` (the result is not trusted) are labelled on the device Jobs card and the fleet
  failures list, together with the requested and actual context. Approvals show the context, the chain and who approved which stage.

## Audit trail wiring

`includes/rmm_bootstrap.php` passes `audit_service` (`CoreBridge::execAuditService()`: request facts plus the event bus). The rows are sealed into the hash chain
the next time the chain is extended. `cron/cron.php` raises the audit-pruning horizon with `withAuditFloor(execAuditRetentionDays())`.

## Other rc.80 upgrade items handled

* `D` modifier added where the edition matches a Core pattern constant itself (`RmmProtocol::CHECK_KEY_RE`, `ENROLL_TOKEN_*_RE`).
* Not done here (operator items from the same notes): offering `signed_config` 2 on the RMM settings page, the Windows contexts (stay off), the agent release
  signing key.

## Tests

`bash tests/lib/with_scratch_db.sh php tests/msp_exec_hardening_rc80.php` (builds a scratch database from `db.sql`; slow on a busy server, or point the
`RIVETMSP_TEST_DB*` variables at a scratch database you built).
