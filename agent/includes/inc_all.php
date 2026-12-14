<?php
// Configuration & core
require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

// MSP-TENANT-1 (r3): a page that needs a module declares it BEFORE this include ($page_required_module), so a refusal is a real HTTP 403 sent before any
// layout output (the same contract as inc_all_client.php / inc_client_overview_all.php)
if (!empty($page_required_module)) {
    enforceUserPermission($page_required_module, !empty($page_required_level) ? (int) $page_required_level : 1);   // RT1121-R5: optional $page_required_level (2 = write)
}

// Page setup
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/page_title.php';

// Layout UI
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/top_nav.php';
require_once 'includes/get_side_nav_counts.php';
require_once 'includes/side_nav.php';

// Wrapper & alerts
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/inc_wrapper.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/inc_alert_feedback.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/filter_header.php';
