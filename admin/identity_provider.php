<?php
require_once "includes/inc_all_admin.php";
 ?>

<div class="card card-dark">
    <div class="card-header py-3">
        <h3 class="card-title"><i class="fas fa-fw fa-fingerprint me-2"></i>Identity Providers</h3>
    </div>
    <div class="card-body">
        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">

            <h4>Client Portal SSO via Microsoft Entra</h4>

            <?php $unpinned_azure_users = secPortalEntraUnpinnedAzureUsers($mysqli); if ($unpinned_azure_users > 0) { ?>
            <div class="alert alert-warning">
                <i class="fas fa-fw fa-exclamation-triangle me-1"></i>
                <strong>No Entra tenant is set.</strong> <?php echo $unpinned_azure_users; ?> portal contact(s) that sign in with Microsoft are not yet bound to a directory. A contact is bound to a directory the first time it signs in, and only a directory listed under "Approved Entra directories" below can be bound: contacts whose directory is not listed (and not yet bound) cannot sign in until you add it. Approvals are global, not per client. Enter your tenant below to limit sign-in to it.
            </div>
            <?php } ?>

            <div class="form-group">
                <label>Identity Provider <small class='text-secondary'>(Currently only works with Microsoft Entra ID/AAD)</small></label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-fingerprint"></i></span>
                    </div>
                    <select class="form-control select2" readonly>
                        <option <?php if (empty($config_azure_client_id)) { echo "selected"; } ?>>Disabled</option>
                        <option <?php if ($config_azure_client_id) { echo "selected"; } ?>>Microsoft Entra</option>
                        <option>Google (WIP)</option>
                        <option>Custom SSO (WIP)</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>MS Entra OAuth App (Client) ID</label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-user"></i></span>
                    </div>
                    <input type="text" class="form-control" name="azure_client_id" placeholder="e721e3b6-01d6-50e8-7f22-c84d951a52e7" value="<?php echo nullable_htmlentities($config_azure_client_id); ?>">
                </div>
            </div>

            <div class="form-group">
                <label>MS Entra OAuth Secret</label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-key"></i></span>
                    </div>
                    <input type="password" class="form-control" name="azure_client_secret" placeholder="<?php echo $config_azure_client_secret !== '' ? 'A secret is already set - leave blank to keep it' : 'Auto-generated from App Registration'; ?>" value="" autocomplete="new-password">
                </div>
                <?php if ($config_azure_client_secret !== '') { ?><div class="form-text">A secret is saved. It is never shown again here; enter a new one only to replace it.</div><?php } ?>
            </div>

            <div class="form-group">
                <label>Entra tenant (ID or domain) for the client portal sign-in</label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-building"></i></span>
                    </div>
                    <input type="text" class="form-control" name="portal_entra_tenant" placeholder="contoso.onmicrosoft.com or a tenant GUID (blank = any work or school tenant)" value="<?php echo nullable_htmlentities(secSetting('portal_entra_tenant')); ?>">
                </div>
                <div class="form-text">Strongly recommended: with this blank any Entra tenant can reach the portal sign-in, and a contact is matched on the account's sign-in name alone. A single-tenant app registration needs its tenant here.</div>
            </div>

            <div class="form-group">
                <label>Approved Entra directories (tenant GUIDs, one per line)</label>
                <textarea class="form-control" name="portal_entra_allowed_tids" rows="3" placeholder="00000000-0000-0000-0000-000000000000"><?php echo nullable_htmlentities(implode("\n", secPortalEntraTidList(secSetting('portal_entra_allowed_tids')))); ?></textarea>
                <div class="form-text">Used when no single tenant is set above. A contact is bound to the Microsoft identity it first signs in with only if that identity's directory is the pinned tenant or is listed here; any other directory is refused (a tenant that merely holds a matching sign-in name cannot claim a contact). Contacts already bound are not affected.</div>
            </div>
            <?php $entra_dirs = secPortalEntraBoundDirectories($mysqli); if ($entra_dirs) { ?>
            <div class="form-text mb-2">Bound directories:
                <?php foreach ($entra_dirs as $d) { ?>
                    <code><?php echo nullable_htmlentities($d['tid']); ?></code> (<?php echo (int) $d['n']; ?> contact<?php echo $d['n'] === 1 ? '' : 's'; ?>)
                    <button type="submit" form="entra-reset-<?php echo nullable_htmlentities($d['tid']); ?>" class="btn btn-sm btn-outline-danger py-0 ms-1 me-3">Reset</button>
                <?php } ?>
            </div>
            <?php } ?>

            <h4 class="mt-4">Mobile app passkey sign-in</h4>
            <p class="mb-1">
                User verification (PIN or biometric) is
                <?php if (secMobilePasskeyUvRequired()) { ?><span class="badge bg-success">required</span><?php } else { ?><span class="badge bg-warning text-dark">not required (presence only)</span><?php } ?>
            </p>
            <div class="form-text">Set in config.php: <code>$config_passkey_mobile_require_uv = true;</code>. While it is off, a security key that only proves presence (no PIN) can sign in to the mobile app. Turn it on once every enrolled passkey supports user verification. This page only shows the state.</div>

            <hr>

            <button type="submit" name="edit_identity_provider" class="btn btn-primary text-bold"><i class="fa fa-check me-2"></i>Save</button>

        </form>

        <?php foreach (($entra_dirs ?? []) as $d) { ?>
        <form id="entra-reset-<?php echo nullable_htmlentities($d['tid']); ?>" action="post.php" method="post" onsubmit="return confirm('Unbind every contact bound to this directory? Each one binds again at the next Microsoft sign-in, if the directory is approved.');">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="entra_reset_tid" value="<?php echo nullable_htmlentities($d['tid']); ?>">
            <input type="hidden" name="reset_entra_directory" value="1">
        </form>
        <?php } ?>

        <hr class="my-4">

        <form action="post.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <h4>OpenID Connect for Client Portal</h4>
            <p class="text-muted">Connect any standards-compliant provider - Authentik, Keycloak, Ory Hydra, Okta, Entra ID via its own OIDC endpoint, and more. Register <code>https://<?= nullable_htmlentities($config_base_url) ?>/client/login_oidc.php</code> as the exact redirect URI. Set a contact's Client Portal login to OpenID Connect in their contact record (Clients &gt; (client) &gt; Contacts &gt; Edit); link it to the provider subject automatically on first sign-in below, or set the subject directly.</p>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="oidc_enabled" name="oidc_enabled" value="1" <?= $config_oidc_enabled ? 'checked' : '' ?>>
                <label class="form-check-label" for="oidc_enabled">Enable Client Portal SSO</label>
            </div>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="oidc_link_by_email" name="oidc_link_by_email" value="1" <?= $config_oidc_link_by_email ? 'checked' : '' ?>>
                <label class="form-check-label" for="oidc_link_by_email">Link logins on first sign-in by email</label>
                <small class="form-text text-muted d-block">Optional. For a contact login set to OpenID Connect with no subject linked yet, the first sign-in is linked to the provider account when the email matches exactly one such login. After that only the provider's subject is used, so later email changes never matter.</small>
            </div>
            <div class="form-check form-switch mb-3 ms-4">
                <input class="form-check-input" type="checkbox" role="switch" id="oidc_require_verified_email" name="oidc_require_verified_email" value="1" <?= $config_oidc_require_verified_email ? 'checked' : '' ?>>
                <label class="form-check-label" for="oidc_require_verified_email">Require the provider to confirm the email is verified</label>
                <small class="form-text text-muted d-block">Recommended. Turn this off only if your provider does not send a verified flag and only administrators can create contacts or change email addresses there. With it off, anyone who can set their provider email to a blank login's email can claim that login on first sign-in.</small>
            </div>
            <div class="form-group">
                <label for="oidc_issuer">Issuer URL</label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-globe"></i></span>
                    </div>
                    <input class="form-control" type="url" id="oidc_issuer" name="oidc_issuer" value="<?= nullable_htmlentities($config_oidc_issuer) ?>" placeholder="https://login.example.org/application/o/rivetmsp" maxlength="255">
                </div>
                <small class="form-text text-muted">Use the exact issuer from the provider's OpenID discovery document (<code>.well-known/openid-configuration</code>). HTTPS is required.</small>
                <div class="form-check form-switch mt-2">
                    <input type="hidden" name="outbound_allow_private_present" value="1">
                    <input class="form-check-input" type="checkbox" role="switch" name="outbound_allow_private" value="1" id="oap_oidc" <?= rivetOutboundAllowPrivate($mysqli, 'oidc') ? 'checked' : '' ?>>
                    <label class="form-check-label" for="oap_oidc">Allow a private (LAN) address for this provider</label>
                    <small class="form-text text-muted d-block">Off by default: the issuer must be a public host. Turn on only for an identity provider on your own network. Link-local, cloud metadata and this server's own (loopback) addresses are never allowed.</small>
                </div>
            </div>
            <div class="form-group">
                <label for="oidc_client_id">Client ID</label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-user"></i></span>
                    </div>
                    <input class="form-control" id="oidc_client_id" name="oidc_client_id" value="<?= nullable_htmlentities($config_oidc_client_id) ?>" maxlength="255">
                </div>
            </div>
            <div class="form-group">
                <label for="oidc_client_secret">Client secret</label>
                <div class="input-group">
                    <div class="input-group-prepend">
                        <span class="input-group-text"><i class="fa fa-fw fa-key"></i></span>
                    </div>
                    <input class="form-control" type="password" id="oidc_client_secret" name="oidc_client_secret" autocomplete="new-password" placeholder="<?= $config_oidc_secret_saved ? 'Saved - leave blank to keep current' : 'Client secret' ?>">
                </div>
                <?php if ($config_oidc_secret_saved) { ?><div class="form-text">A secret is saved. It is never shown again here; enter a new one only to replace it.</div><?php } ?>
            </div>
            <button type="submit" name="edit_oidc_provider" class="btn btn-primary"><i class="fa fa-check me-2"></i>Save OpenID Connect</button>
        </form>
    </div>
</div>

<?php require_once "../includes/footer.php";
