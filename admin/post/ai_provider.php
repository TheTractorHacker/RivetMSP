<?php

/*
 * ITFlow - GET/POST request handler for AI Providers ('ai_provider')
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['add_ai_provider'])) {

    validateCSRFToken($_POST['csrf_token']);

    $provider = trim(sanitizeInput($_POST['provider']));
    $url = trim(sanitizeInput($_POST['url']));
    $api_key = mysqli_real_escape_string($mysqli, encryptSetting(sanitizeInput($_POST['api_key'])));

    if ($provider === '' || $url === '') {
        flash_alert("Provider Name and URL are required", 'error');
        redirect();
    }

    // MSP-DATA-2: a new provider address must be a public host unless AI providers are switched to allow a private (LAN) one (Ollama etc.)
    $ai_problem = rivetOutboundUrlProblem($mysqli, 'ai', $url, null, false, rivetOutboundPostedToggle($mysqli, 'ai'));
    if ($ai_problem !== null) {
        flash_alert(nullable_htmlentities($ai_problem), 'error');
        redirect();
    }
    rivetOutboundSavePostedToggle($mysqli, 'ai');

    mysqli_query($mysqli,"INSERT INTO ai_providers SET ai_provider_name = '$provider', ai_provider_api_url = '$url', ai_provider_api_key = '$api_key'");

    $ai_provider_id = mysqli_insert_id($mysqli);

    logAction("AI Provider", "Create", "$session_name created AI Provider $provider");

    flash_alert("AI Provider <strong>$provider</strong> created");

    redirect();

}

if (isset($_POST['edit_ai_provider'])) {

    validateCSRFToken($_POST['csrf_token']);

    $provider_id = intval($_POST['provider_id']);
    $provider = trim(sanitizeInput($_POST['provider']));
    $url = trim(sanitizeInput($_POST['url']));

    if ($provider === '' || $url === '') {
        flash_alert("Provider Name and URL are required", 'error');
        redirect();
    }

    // MSP-DATA-2: as above; an unchanged stored address is not re-judged
    $ai_prev = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT ai_provider_api_url, ai_provider_api_key FROM ai_providers WHERE ai_provider_id = $provider_id LIMIT 1"));
    $ai_problem = rivetOutboundUrlProblem($mysqli, 'ai', $url, $ai_prev['ai_provider_api_url'] ?? null, false, rivetOutboundPostedToggle($mysqli, 'ai'));
    if ($ai_problem !== null) {
        flash_alert(nullable_htmlentities($ai_problem), 'error');
        redirect();
    }
    rivetOutboundSavePostedToggle($mysqli, 'ai');

    // Only overwrite the stored API key if a new value was actually entered,
    // so a blank field (the normal case, since the key is never redisplayed) doesn't wipe it.
    $api_key_raw = trim($_POST['api_key'] ?? '');
    $api_key_sql = '';
    $api_key_dropped = false;
    if ($api_key_raw !== '') {
        $api_key_esc = mysqli_real_escape_string($mysqli, encryptSetting(sanitizeInput($api_key_raw)));
        $api_key_sql = "ai_provider_api_key = '$api_key_esc', ";
    } else {
        // The stored key was entered for the old URL; a new address never receives it, so it is removed and must be typed again
        require_once __DIR__ . '/../../includes/integration_retarget.php';
        if ($ai_prev && (string) $ai_prev['ai_provider_api_key'] !== '' && integrationRetargeted((string) $ai_prev['ai_provider_api_url'], stripslashes($url))) {
            $api_key_sql = "ai_provider_api_key = '', ";
            $api_key_dropped = true;
        }
    }

    mysqli_query($mysqli,"UPDATE ai_providers SET ai_provider_name = '$provider', {$api_key_sql}ai_provider_api_url = '$url' WHERE ai_provider_id = $provider_id");

    logAction("AI Provider", "Edit", "$session_name edited AI Provider $provider");

    flash_alert("AI Provider <strong>$provider</strong> edited" . ($api_key_dropped ? '. The URL changed, so the stored API key was removed: enter the key again.' : ''), $api_key_dropped ? 'warning' : 'success');

    redirect();

}

if (isset($_GET['delete_ai_provider'])) {

    validateCSRFToken($_GET['csrf_token']);
    
    $provider_id = intval($_GET['delete_ai_provider']);

    $provider_name = sanitizeInput(getFieldById('ai_providers', $provider_id, 'ai_provider_name'));

    mysqli_query($mysqli,"DELETE FROM ai_providers WHERE ai_provider_id = $provider_id");

    logAction("AI Provider", "Delete", "$session_name deleted AI Provider $provider_name", 'error');

    flash_alert("AI Provider <strong>$provider_name</strong> deleted", 'error');

    redirect();

}
