<?php

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['edit_identity_provider'])) {

    validateCSRFToken($_POST['csrf_token']);

    // Round 4 (MSP-AUTH-12): validate the approved-directory list BEFORE anything is saved (it used to fail with an HTTP 500 after a partial save). Every entry
    // must be a tenant GUID; the list lives in a TEXT column so any realistic number of client tenants fits.
    if (isset($_POST['portal_entra_allowed_tids'])) {
        $tids_raw = trim((string) $_POST['portal_entra_allowed_tids']);
        $tids_bad = false;
        foreach (preg_split('/[\s,;]+/', $tids_raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $tid_entry) {
            if (!preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/D', $tid_entry)) {
                $tids_bad = true;
            }
        }
        if ($tids_bad || count(secPortalEntraTidList($tids_raw)) > 1000) {
            flash_alert('The approved Entra directories must be tenant GUIDs (at most 1000). Nothing was saved.', 'warning');
            redirect();
        }
    }

    $azure_client_id = sanitizeInput($_POST['azure_client_id']);
    $azure_client_secret_raw = trim($_POST['azure_client_secret'] ?? '');

    // The secret is never redisplayed to the browser (admin/identity_provider.php leaves the field blank), so a blank submit here
    // means "keep what is already stored", not "clear it" - only encrypt and store a new value when one was actually typed.
    if ($azure_client_secret_raw !== '') {
        $azure_client_secret = encryptSetting($azure_client_secret_raw);
        $stmt = mysqli_prepare($mysqli, "UPDATE settings SET config_azure_client_id = ?, config_azure_client_secret = ? WHERE company_id = 1");
        mysqli_stmt_bind_param($stmt, "ss", $azure_client_id, $azure_client_secret);
    } else {
        $stmt = mysqli_prepare($mysqli, "UPDATE settings SET config_azure_client_id = ? WHERE company_id = 1");
        mysqli_stmt_bind_param($stmt, "s", $azure_client_id);
    }
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    // MSP-DS-146: pin the client portal's Microsoft sign-in to one Entra tenant (blank = any work/school tenant, as before)
    if (isset($_POST['portal_entra_tenant'])) {
        secSettingSet($mysqli, 'portal_entra_tenant', (string) $_POST['portal_entra_tenant']);
    }

    if (isset($_POST['portal_entra_allowed_tids'])) {
        if (!secSettingSet($mysqli, 'portal_entra_allowed_tids', (string) $_POST['portal_entra_allowed_tids'])) {
            flash_alert('The approved Entra directories could not be saved.', 'danger');
            redirect();
        }
    }

    logAction("Settings", "Edit", "$session_name edited identity provider settings");

    flash_alert("Identity Provider Settings updated");

    redirect();

}

if (isset($_POST['reset_entra_directory'])) {

    validateCSRFToken($_POST['csrf_token']);

    $reset_n = secPortalEntraResetDirectory($mysqli, (string) ($_POST['entra_reset_tid'] ?? ''));
    logAction("Settings", "Edit", "$session_name reset the Entra binding of $reset_n portal contact(s)");

    flash_alert("$reset_n portal contact(s) unbound from that Entra directory");

    redirect();

}

if (isset($_POST['edit_oidc_provider'])) {

    validateCSRFToken($_POST['csrf_token']);

    $oidc_enabled = (isset($_POST['oidc_enabled']) && $_POST['oidc_enabled'] === '1') ? 1 : 0;
    $oidc_link_by_email = (isset($_POST['oidc_link_by_email']) && $_POST['oidc_link_by_email'] === '1') ? 1 : 0;
    $oidc_require_verified_email = (isset($_POST['oidc_require_verified_email']) && $_POST['oidc_require_verified_email'] === '1') ? 1 : 0;
    $oidc_issuer = sanitizeInput(trim($_POST['oidc_issuer'] ?? ''));
    $oidc_client_id = sanitizeInput(trim($_POST['oidc_client_id'] ?? ''));
    $oidc_client_secret_raw = trim($_POST['oidc_client_secret'] ?? '');

    // RT1121-R3 (MSP-DATA-2): the issuer is fetched server-side by the unauthenticated sign-in page, so a new or changed value must be a
    // public https host (or a LAN one when this integration's switch is on), never a metadata / loopback / link-local address.
    require_once dirname(__DIR__, 2) . '/includes/net_guards.php';
    $oidc_prev = (string) (mysqli_fetch_row(mysqli_query($mysqli, "SELECT config_oidc_issuer FROM settings WHERE company_id = 1"))[0] ?? '');
    $oidc_allow = rivetOutboundPostedToggle($mysqli, 'oidc');
    $oidc_vet_warning = '';
    if ($oidc_issuer !== '') {
        $oidc_problem = rivetOutboundUrlProblem($mysqli, 'oidc', $oidc_issuer, '', true, $oidc_allow)   /* round 4: no grandfathering for oidc, the fetch-time check never grandfathers either (a stored LAN issuer must show its hint now, not break sign-in later) */;
        if ($oidc_problem !== null) {
            if ($oidc_enabled === 1) {
                flash_alert(nullable_htmlentities($oidc_problem), 'warning');
                redirect();
            }
            $oidc_vet_warning = nullable_htmlentities($oidc_problem);   // round 6: flash_alert keeps ONE message, so the warning is folded into the success message below
            // round 5: OIDC is being switched OFF (or saved off): a decommissioned or LAN issuer must not keep an unusable SSO button alive, so the rest is saved with the warning
        }
    }
    rivetOutboundSavePostedToggle($mysqli, 'oidc');

    // Same "blank means keep current" rule as the Microsoft Entra secret above - the field is never
    // redisplayed, so a blank submit here is never "clear it".
    if ($oidc_client_secret_raw !== '') {
        $oidc_client_secret = encryptSetting($oidc_client_secret_raw);
        $stmt = mysqli_prepare($mysqli, "UPDATE settings SET config_oidc_enabled = ?, config_oidc_issuer = ?, config_oidc_client_id = ?, config_oidc_client_secret = ?, config_oidc_link_by_email = ?, config_oidc_require_verified_email = ? WHERE company_id = 1");
        mysqli_stmt_bind_param($stmt, "isssii", $oidc_enabled, $oidc_issuer, $oidc_client_id, $oidc_client_secret, $oidc_link_by_email, $oidc_require_verified_email);
    } else {
        $stmt = mysqli_prepare($mysqli, "UPDATE settings SET config_oidc_enabled = ?, config_oidc_issuer = ?, config_oidc_client_id = ?, config_oidc_link_by_email = ?, config_oidc_require_verified_email = ? WHERE company_id = 1");
        mysqli_stmt_bind_param($stmt, "issii", $oidc_enabled, $oidc_issuer, $oidc_client_id, $oidc_link_by_email, $oidc_require_verified_email);
    }
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    logAction("Settings", "Edit", "$session_name edited OpenID Connect provider settings");

    if ($oidc_vet_warning !== '') {
        flash_alert("OpenID Connect settings updated (OpenID Connect is off). Warning: the issuer URL was saved but is not usable: " . $oidc_vet_warning, 'warning');
    } else {
        flash_alert("OpenID Connect settings updated");
    }

    redirect();

}
