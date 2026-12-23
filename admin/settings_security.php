<?php
require_once "includes/inc_all_admin.php";

$vault_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT config_vault_canonical_key, config_vault_canonical_key_set_at FROM settings WHERE company_id = 1"));
$vault_canonical_key_set = !empty($vault_row['config_vault_canonical_key']);
$vault_canonical_key_set_at = $vault_row['config_vault_canonical_key_set_at'] ?? null;

$vault_unsynced_users = intval(mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT COUNT(*) AS c FROM users WHERE user_status = 1 AND (user_specific_encryption_ciphertext IS NULL OR user_specific_encryption_ciphertext = '')"))['c']);


// M3-3: in Cloudflare mode, say so when this very request came from a peer the header is NOT believed from (its address would then be the proxy's).
$cf_peer_warning = false;
if (defined('CONST_GET_IP_METHOD') && CONST_GET_IP_METHOD === 'HTTP_CF_CONNECTING_IP') {
    [$cf_trusted, $cf_ranges] = rivetCloudflareIpConfig();
    $cf_peer_warning = !cloudflarePeerTrusted((string) ($_SERVER['REMOTE_ADDR'] ?? ''), $cf_trusted, $cf_ranges);
}
?>

<?php if ($cf_peer_warning) { ?>
<div class="alert alert-warning">
    <i class="fas fa-fw fa-exclamation-triangle me-1"></i>
    Client IP detection is set to Cloudflare (<code>CF-Connecting-IP</code>), but this request reached the server from <code><?php echo nullable_htmlentities((string) $_SERVER['REMOTE_ADDR']); ?></code>,
    which is neither a Cloudflare address nor listed in <code>CONST_TRUSTED_PROXIES</code>. The header is ignored for this connection, so every visitor behind that proxy shares one address
    (shared login lockouts). If this is your own reverse proxy, add its address to <code>CONST_TRUSTED_PROXIES</code> in config.php and make it overwrite <code>CF-Connecting-IP</code>. See docs/UPDATING.md.
</div>
<?php } ?>

<div class="card card-dark">
    <div class="card-header py-3">
        <h3 class="card-title"><i class="fas fa-fw fa-key me-2"></i>Vault Encryption</h3>
    </div>
    <div class="card-body">

        <p class="text-muted">
            The credential vault is protected by a single shared encryption key. A canonical copy of
            this key is stored here (encrypted) so that user accounts which lose their personal copy
            (e.g. an archived/reactivated user) can automatically re-sync to the correct key on their
            next login, instead of being issued a new, incompatible one.
        </p>

        <?php if ($vault_canonical_key_set) { ?>
        <p>
            <i class="fas fa-fw fa-check-circle text-success me-1"></i>
            Canonical vault key established<?php if ($vault_canonical_key_set_at) { ?> on <?php echo nullable_htmlentities($vault_canonical_key_set_at); ?><?php } ?>.
        </p>
        <?php } else { ?>
        <p>
            <i class="fas fa-fw fa-exclamation-circle text-warning me-1"></i>
            No canonical vault key has been established yet.
        </p>
        <?php } ?>

        <?php if ($vault_unsynced_users > 0) { ?>
        <p class="text-muted">
            <?php echo $vault_unsynced_users; ?> active user(s) currently have no vault key of their own
            and will automatically re-sync to the canonical key on their next login.
        </p>
        <?php } ?>

        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">
            <button type="submit" name="establish_canonical_vault_key" class="btn btn-secondary confirm-link">
                <i class="fas fa-key me-2"></i><?php echo $vault_canonical_key_set ? "Re-establish from my session" : "Establish from my session"; ?>
            </button>
        </form>

    </div>
</div>

<?php
// ── Encryption keys panel (RivetMSP\Crypto\KeyAdmin / RewrapService, ADR-011). Kids, fingerprints, dates and counts only: key material is never shown.
$kp_status = \RivetMSP\Crypto\KeyAdmin::status();
$kp_inventory = null;
$kp_plan = null;
$kp_error = null;
try {
    if (\RivetMSP\Crypto\KeyStore::load()->ring->hasActive()) {
        $kp_svc = new \RivetMSP\Crypto\RewrapService($mysqli, (int) $session_user_id);
        $kp_inventory = $kp_svc->inventory();
        $kp_plan = $kp_svc->plan($kp_inventory);
        $kp_missing = $kp_svc->missingKeys($kp_inventory);
    }
} catch (\Throwable $e) {
    $kp_error = 'The stored values could not be inspected: ' . get_class($e);
}
$kp_uses = [];
foreach (($kp_inventory['totals'] ?? []) as $kp_label => $kp_n) {
    if (str_starts_with($kp_label, 'v3:')) { $kp_uses[substr($kp_label, 3)] = $kp_n; }
}
$kp_legacy_values = 0;
foreach (($kp_inventory['totals'] ?? []) as $kp_label => $kp_n) {
    if (str_starts_with($kp_label, 'legacy:')) { $kp_legacy_values += $kp_n; }
}
?>

<div class="card card-dark">
    <div class="card-header py-3">
        <h3 class="card-title"><i class="fas fa-fw fa-key me-2"></i>Encryption keys</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            Stored secrets (mail passwords, API keys, webhook secrets, two-factor seeds) are sealed with a key from the key file, outside the web
            root. Each key has an id, a creation date and a fingerprint. To rotate: add a key, run the rewrap until nothing is left on the old
            key, then retire it. An old database dump still needs the key it was written with, so keep a copy of the old key file as long as your oldest backup. <strong>Keep an offline copy of the key file, separate from the database
            backup and the backup passphrase.</strong>
        </p>

        <table class="table table-sm table-borderless mb-3" style="max-width:760px;">
            <tr><td class="text-secondary">Key source</td><td>
                <?php if ($kp_status['source'] === 'file') { ?><span class="badge bg-success">key file</span> <code><?php echo nullable_htmlentities((string) $kp_status['path']); ?></code> (mode <?php echo nullable_htmlentities((string) $kp_status['mode']); ?>)
                <?php } elseif ($kp_status['source'] === 'legacy' && $kp_status['access_problems']) { ?><span class="badge bg-danger">key file not reachable</span> the web server cannot see <code><?php echo nullable_htmlentities((string) $kp_status['path']); ?></code>
                <?php } elseif ($kp_status['source'] === 'legacy') { ?><span class="badge bg-warning text-dark">config.php key only</span> no key file yet
                <?php } elseif ($kp_status['source'] === 'none') { ?><span class="badge bg-danger">no key</span>
                <?php } else { ?><span class="badge bg-danger">key file unusable</span><?php } ?>
            </td></tr>
            <tr><td class="text-secondary">New values are written as</td><td><?php echo $kp_status['stage_on'] ? '<code>v3</code> (AES-256-GCM, key id and context bound)' : '<code>ENC2</code> (the older form; becomes v3 once the key file exists)'; ?></td></tr>
            <tr><td class="text-secondary">Credential vault v3</td><td><?php echo \RivetMSP\Crypto\VaultV3::enabled($mysqli) ? '<span class="badge bg-success">on</span>' : '<span class="badge bg-secondary">off</span> the vault keeps the legacy format; switched on from the server with <code>scripts/vault_v3_cli.php</code> after a rewrap'; ?></td></tr>
            <tr><td class="text-secondary">Two-factor seeds</td><td><?php echo $kp_status['totp_stage_on'] ? 'v3, bound to the user' : 'older form'; ?></td></tr>
        </table>

        <?php foreach ($kp_status['access_problems'] as $kp_a) { ?><div class="alert alert-danger py-2"><i class="fas fa-fw fa-lock me-1"></i><?php echo nullable_htmlentities($kp_a); ?> Until this is fixed values sealed with the key file read as empty.</div><?php } ?>
        <?php foreach ($kp_status['warnings'] as $kp_w) { ?><div class="alert alert-warning py-2"><i class="fas fa-fw fa-exclamation-triangle me-1"></i><?php echo nullable_htmlentities($kp_w); ?></div><?php } ?>
        <?php if ($kp_status['error']) { ?><div class="alert alert-danger py-2"><?php echo nullable_htmlentities($kp_status['error']); ?> Values written with the key file cannot be read until this is fixed. The web server must be able to read <code><?php echo nullable_htmlentities((string) $kp_status['path']); ?></code>: owner root, group of the web server, mode 0640, in a folder it can enter. No key is missing because of this; do not repair or retire keys for it.</div><?php } ?>
        <?php if ($kp_error) { ?><div class="alert alert-danger py-2"><?php echo nullable_htmlentities($kp_error); ?></div><?php } ?>
        <?php if (!empty($kp_missing)) { ?><div class="alert alert-danger py-2"><i class="fas fa-fw fa-exclamation-circle me-1"></i><?php echo (int) array_sum($kp_missing); ?> stored value(s) cannot be opened: they are sealed with a key that is not in the key file (<?php echo nullable_htmlentities(implode(', ', array_keys($kp_missing))); ?>). The repair comes with the key tool (next update). Keep every <code>keys.json.bak</code> file until then, and don't change keys. See <code>docs/KEY_MANAGEMENT.md</code>, "Repairing a removed key".</div><?php } ?>
        <?php if ($kp_status['rotation_due']) { ?><div class="alert alert-warning py-2"><i class="fas fa-fw fa-history me-1"></i>The active key is <?php echo \RivetMSP\Crypto\KeyAdmin::ROTATION_WARN_MONTHS; ?> months old or older. Plan a rotation.</div><?php } ?>

        <?php if ($kp_status['source'] === 'legacy') { ?>
            <div class="alert alert-info">
                Secrets are protected by the key in <code>config.php</code>. To move to a key file (a one-time step on the server, as root):
                <pre class="mb-0 mt-2">sudo php <?php echo nullable_htmlentities(dirname(__DIR__)); ?>/scripts/keys_cli.php generate</pre>
                Run as root it creates <code><?php echo nullable_htmlentities(dirname((string) ($kp_status['path'] ?? '/etc/rivetmsp/keys.json'))); ?></code> (0755, so the web server can traverse it) and the file as <code>root:www-data</code> 0640. 
                The existing key becomes key <code>k1</code>, so everything stored keeps working. Take a database dump first and back the file up offline.
            </div>
        <?php } ?>

        <?php if ($kp_status['keys']) { ?>
        <div class="table-responsive">
        <table class="table table-sm">
            <thead><tr><th>Key id</th><th>Fingerprint</th><th>Created</th><th>Age</th><th class="text-end">Values on it</th><th>State</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($kp_status['keys'] as $kp_k) { $kp_n = (int) ($kp_uses[$kp_k['kid']] ?? 0); ?>
                <tr>
                    <td><code><?php echo nullable_htmlentities($kp_k['kid']); ?></code></td>
                    <td><code><?php echo nullable_htmlentities($kp_k['fingerprint']); ?></code></td>
                    <td><?php echo $kp_k['created'] ? nullable_htmlentities(substr($kp_k['created'], 0, 10)) : '<span class="text-secondary">unknown</span>'; ?></td>
                    <td><?php echo $kp_k['age_months'] !== null ? (int) $kp_k['age_months'] . ' mo' : ''; ?></td>
                    <td class="text-end"><?php echo $kp_n; ?></td>
                    <td><?php echo $kp_k['active'] ? '<span class="badge bg-success">active</span>' : ($kp_n > 0 ? '<span class="badge bg-warning text-dark">still in use</span>' : '<span class="badge bg-secondary">retirable</span>'); ?></td>
                    <td class="text-end text-nowrap">
                        <?php if (!$kp_k['active'] && $kp_status['writable']) { ?>
                        <form action="post.php" method="post" class="d-inline">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="kid" value="<?php echo nullable_htmlentities($kp_k['kid']); ?>">
                            <button type="submit" name="keys_action" value="set_active" class="btn btn-sm btn-outline-secondary confirm-link">Make active</button>
                            <?php if ($kp_n === 0) { ?><button type="submit" name="keys_action" value="retire" class="btn btn-sm btn-outline-danger confirm-link">Retire</button><?php } ?>
                        </form>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
        </div>
        <?php } ?>

        <?php if ($kp_plan) { ?>
        <p class="mb-2">
            <strong>Rewrap status:</strong>
            <?php if ($kp_plan->isComplete()) { ?><span class="text-success"><i class="fas fa-fw fa-check-circle"></i> every stored value is on the active key</span>
            <?php } else { ?><span class="text-warning"><i class="fas fa-fw fa-hourglass-half"></i> <?php echo (int) $kp_plan->pendingCount(); ?> value(s) are not on the active key yet</span><?php } ?>
            <span class="text-secondary">(<?php echo (int) $kp_plan->total(); ?> encrypted values in all<?php echo ($kp_inventory['skipped_cleartext'] ?? 0) > 0 ? ', ' . (int) $kp_inventory['skipped_cleartext'] . ' cleartext value(s) in columns that are left alone' : ''; ?>)</span>
        </p>
        <ul class="small text-secondary mb-3"><?php foreach ($kp_plan->steps() as $kp_step) { ?><li><?php echo nullable_htmlentities($kp_step); ?></li><?php } ?></ul>
        <?php } ?>

        <form action="post.php" method="post" autocomplete="off" class="d-flex flex-wrap gap-2">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">
            <?php if ($kp_status['stage_on'] && $kp_plan) { ?>
                <button type="submit" name="keys_action" value="rewrap_dry" class="btn btn-outline-secondary"><i class="fas fa-fw fa-search me-1"></i>Rewrap: dry run</button>
                <button type="submit" name="keys_action" value="rewrap" class="btn btn-primary confirm-link"><i class="fas fa-fw fa-sync me-1"></i>Rewrap to the active key</button>
            <?php } ?>
            <?php if ($kp_status['source'] === 'file' && $kp_status['writable']) { ?>
                <button type="submit" name="keys_action" value="add_key" class="btn btn-outline-primary confirm-link"><i class="fas fa-fw fa-plus me-1"></i>Add a new key and make it active</button>
            <?php } elseif ($kp_status['source'] === 'file') { ?>
                <span class="text-secondary small align-self-center">The web server cannot write the key file (as it should not): add, activate and retire keys with <code>sudo php scripts/keys_cli.php</code> (it runs application code as root: only with an app folder you trust). The rewrap works from here.</span>
            <?php } ?>
        </form>
    </div>
</div>

<div class="card card-dark">
    <div class="card-header py-3">
        <h3 class="card-title"><i class="fas fa-fw fa-shield-alt me-2"></i>Security</h3>
    </div>
    <div class="card-body">
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">

            <div class="form-group">
                <label>Login Message</label>
                <textarea class="form-control" name="config_login_message" rows="5" placeholder="Enter a message to be displayed on the login screen"><?php echo nullable_htmlentities($config_login_message); ?></textarea>
            </div>

            <div class="form-group">
                <div class="form-check form-check form-switch">
                    <input type="checkbox" class="form-check-input" name="config_login_key_required" <?php if ($config_login_key_required == 1) { echo "checked"; } ?> value="1" id="customSwitch1">
                    <label class="form-check-label" for="customSwitch1">Require a login key to access the technician login page?</label>
                </div>
            </div>

            <div class="form-group">
                <?php require_once __DIR__ . '/../includes/security_crypto.php';
                $login_key_unreadable = secUnreadable(mysqli_fetch_row(mysqli_query($mysqli, 'SELECT config_login_key_secret FROM settings WHERE company_id = 1'))[0] ?? ''); ?>
                <label>Login key secret value <small class="text-secondary">(This must be provided in the URL as /login.php?key=<?php echo nullable_htmlentities($config_login_key_secret)?>)</small></label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-key"></i></span>
                    </div>
                    <input type="text" class="form-control" name="config_login_key_secret" pattern="\w{16,99}" placeholder="<?php echo $login_key_unreadable ? 'Stored, but can\'t be read' : 'At least 16 letters, digits or underscores'; ?>" value="<?php echo nullable_htmlentities($config_login_key_secret); ?>">
                </div>
                <?php if ($login_key_unreadable) { ?><small class="form-text text-danger">The stored secret can't be read. It is kept while this field stays empty; type a secret to replace it.</small><?php } ?>
            </div>

            <div class="form-group">
                <label>2FA Remember Me Expire <small class="text-secondary">(The amount of days before a device 2FA remember me token will expire. Administrators and users with vault access must always pass two-factor again unless the setting in the Sign-in policy card allows remember-me to skip it.)</small></label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-clock"></i></span>
                    </div>
                    <input type="number" class="form-control" name="config_login_remember_me_expire" placeholder="Enter Days to Expire" value="<?php echo intval($config_login_remember_me_expire); ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Maximum session length <small class="text-secondary">(Minutes after which a sign-in always ends, however active &mdash; default 10080 = 7 days, up to 129600 = 90 days)</small></label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-hourglass-half"></i></span>
                    </div>
                    <input type="number" class="form-control" name="config_login_session_lifetime" min="60" max="129600" placeholder="Minutes (10080 = 7 days)" value="<?php echo intval($config_login_session_lifetime); ?>">
                    <div class="input-group-append">
                        <span class="input-group-text">minutes</span>
                    </div>
                </div>
                <small class="form-text text-secondary">The idle timeout in the Sign-in policy card below signs a session out sooner when nobody is using it.</small>
            </div>

            <div class="form-group">
                <label>Log retention <small class="text-secondary">(The amount of days before app/audit/auth logs are deleted by the hourly cleanup)</small></label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-clock"></i></span>
                    </div>
                    <input type="number" class="form-control" name="config_log_retention" placeholder="Enter days to retain" value="<?php echo intval($config_log_retention); ?>">
                </div>
            </div>

            <hr>

            <button type="submit" name="edit_security_settings" class="btn btn-primary text-bold"><i class="fas fa-check me-2"></i>Save</button>

        </form>
    </div>
</div>

<?php
require_once "../includes/security_policy.php";
$sp = secSettingsAll($mysqli, true);
?>

<?php
require_once __DIR__ . '/../includes/security_policy.php';
$cal_legacy_on = secSetting('calendar_legacy_links') === '1';
$cal_legacy_open = intval(mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT COUNT(*) AS c FROM users WHERE user_calendar_legacy_until IS NOT NULL AND user_calendar_legacy_until > NOW() AND user_calendar_token_hash IS NULL"))['c'] ?? 0);
?>
<div class="card card-dark mb-3">
    <div class="card-header py-3">
        <h3 class="card-title"><i class="fas fa-fw fa-calendar-alt me-2"></i>Legacy calendar feed links</h3>
    </div>
    <div class="card-body">
        <p class="text-muted mb-2">Calendar feed links created before the per-user random token (derived from the installation id) keep working for a short window after the upgrade, or until their owner generates a new link.</p>
        <?php if ($cal_legacy_on) { ?>
        <p class="mb-2"><span class="badge bg-warning text-dark">Accepted</span> <?php echo $cal_legacy_open; ?> staff account(s) still on a legacy link inside the window.</p>
        <form action="post.php" method="post" class="d-inline">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">
            <button type="submit" name="end_calendar_legacy_links" class="btn btn-outline-danger confirm-link"><i class="fas fa-fw fa-ban me-1"></i>End legacy links now</button>
        </form>
        <?php } else { ?>
        <p class="mb-0"><span class="badge bg-success">Ended</span> Only per-user tokens are accepted.</p>
        <?php } ?>
    </div>
</div>

<div class="card card-dark">
    <div class="card-header py-3">
        <h3 class="card-title"><i class="fas fa-fw fa-user-lock me-2"></i>Sign-in policy</h3>
    </div>
    <div class="card-body">
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">

            <h5 class="mb-3"><i class="fas fa-fw fa-mobile-alt me-2"></i>Two-factor authentication</h5>
            <div class="row">
                <div class="col-md-6 form-group">
                    <label>Who must use two-factor</label>
                    <select class="form-control" name="mfa_policy">
                        <option value="off" <?php if ($sp['mfa_policy'] === 'off') { echo "selected"; } ?>>Nobody (each user can still be required in Users)</option>
                        <option value="admins" <?php if ($sp['mfa_policy'] === 'admins') { echo "selected"; } ?>>Administrators</option>
                        <option value="all" <?php if ($sp['mfa_policy'] === 'all') { echo "selected"; } ?>>All agents</option>
                    </select>
                    <small class="form-text text-secondary">Accounts that sign in through a company identity provider are not affected.</small>
                </div>
                <div class="col-md-6 form-group">
                    <label>Grace period <small class="text-secondary">(days)</small></label>
                    <input type="number" class="form-control" name="mfa_grace_days" min="0" max="90" value="<?php echo intval($sp['mfa_grace_days']); ?>">
                    <small class="form-text text-secondary">A required user without two-factor can still sign in this many days after the policy is switched on (or after the account is created). After that the only page they can open is the one to set it up.</small>
                </div>
            </div>
            <div class="form-group">
                <div class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" name="remember_me_skips_mfa" id="rememberSkipsMfa" value="1" <?php if ($sp['remember_me_skips_mfa'] === '1') { echo "checked"; } ?>>
                    <label class="form-check-label" for="rememberSkipsMfa">Allow remember-me to skip two-factor: for administrators and users with vault access, and to sign in two-factor accounts without the password</label>
                </div>
                <small class="form-text text-secondary">Off by default: a remember-me cookie never replaces the second factor for those users, and never signs in any account with two-factor without the password. Other users may still use it instead of the code when they type their password.</small>
            </div>

            <hr>
            <h5 class="mb-3"><i class="fas fa-fw fa-key me-2"></i>Staff passwords</h5>
            <div class="row">
                <div class="col-md-6 form-group">
                    <label>Minimum length</label>
                    <input type="number" class="form-control" name="password_min_length" min="12" max="128" value="<?php echo max(12, intval($sp['password_min_length'])); ?>">
                    <small class="form-text text-secondary">Default 12. A password may not be the same as the person&rsquo;s name or email address.</small>
                </div>
                <div class="col-md-6 form-group">
                    <label class="d-block">Breached-password check</label>
                    <div class="form-check form-switch">
                        <input type="checkbox" class="form-check-input" name="password_hibp_check" id="hibpCheck" value="1" <?php if ($sp['password_hibp_check'] === '1') { echo "checked"; } ?>>
                        <label class="form-check-label" for="hibpCheck">Reject passwords found in public breaches</label>
                    </div>
                    <small class="form-text text-secondary">Off by default. Uses the Have I Been Pwned range service: only the first 5 characters of the password&rsquo;s SHA-1 hash leave this server. If the service cannot be reached the password is accepted.</small>
                </div>
            </div>

            <hr>
            <h5 class="mb-3"><i class="fas fa-fw fa-hourglass-half me-2"></i>Sessions</h5>
            <div class="form-group">
                <label>Idle timeout <small class="text-secondary">(minutes without activity before a sign-in ends &mdash; default 480 = 8 hours)</small></label>
                <input type="number" class="form-control" name="session_idle_minutes" min="5" max="129600" value="<?php echo intval($sp['session_idle_minutes']); ?>">
                <small class="form-text text-secondary">The maximum session length above still applies. Pages that only poll in the background do not count as activity.</small>
            </div>

            <hr>
            <h5 class="mb-3"><i class="fas fa-fw fa-lock me-2"></i>Credential vault list</h5>
            <div class="row">
                <div class="col-md-6 form-group">
                    <label>Ask for the password again after <small class="text-secondary">(minutes, 0 = never)</small></label>
                    <input type="number" class="form-control" name="vault_stepup_minutes" min="0" max="1440" value="<?php echo intval($sp['vault_stepup_minutes']); ?>">
                    <small class="form-text text-secondary">Showing or copying a username or password from the credential list needs the account password if it was last entered longer ago than this. Default 15.</small>
                </div>
                <div class="col-md-6 form-group">
                    <label>Reveal limit <small class="text-secondary">(per user, per 10 minutes)</small></label>
                    <input type="number" class="form-control" name="vault_reveal_limit" min="1" max="1000" value="<?php echo intval($sp['vault_reveal_limit']); ?>">
                    <small class="form-text text-secondary">Past this a user is blocked and the administrators are notified. Every reveal and copy is in the audit log. Default 30.</small>
                </div>
            </div>

            <hr>
            <button type="submit" name="edit_security_policy" class="btn btn-primary text-bold"><i class="fas fa-check me-2"></i>Save sign-in policy</button>
        </form>
    </div>
</div>

<?php
require_once "../includes/footer.php";

