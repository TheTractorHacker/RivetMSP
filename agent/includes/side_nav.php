<?php
// Current page, used below to (a) mark individual links active (unchanged,
// pre-existing pattern) and (b) decide which collapsible section should
// start expanded, so navigating never lands you inside a collapsed group
// hiding the very page you're on.
//
// This map is the whole reason the sidebar does not bury the page you are on,
// and it is resolved SERVER-SIDE: the correct group is emitted already open
// (.show on the toggle + menu, .active on the <li>), so it is correct on the
// first paint and stays correct even if js/shell.js has not run yet.
$current_page = basename($_SERVER["PHP_SELF"]);
$in_reports_section = (strpos($_SERVER["PHP_SELF"], '/agent/reports/') !== false);

$section_pages = [
    'organization'  => ['clients.php', 'compliance_clients.php', 'workflow_runs.php', 'workflow_run.php'],
    'crm'           => ['pipeline.php', 'opportunities.php', 'campaigns.php', 'segments.php'],
    'service_desk'  => ['tickets.php', 'ticket.php', 'recurring_tickets.php', 'service_catalog.php', 'csat.php', 'mail_requests.php', 'mcp_actions.php', 'problems.php', 'problem_details.php', 'changes.php', 'change_details.php'],
    'work'          => ['projects.php', 'project_details.php', 'calendar.php', 'todo.php'],
    'billing'       => ['quotes.php', 'quote.php', 'invoices.php', 'invoice.php', 'recurring_invoices.php', 'recurring_invoice.php', 'revenues.php', 'products.php'],
    'finance'       => ['payments.php', 'vendors.php', 'expenses.php', 'recurring_expenses.php', 'accounts.php', 'transfers.php', 'trips.php'],
    'endpoint'      => ['rmm_dashboard.php', 'rmm_fleet.php', 'rmm_add_device.php', 'rmm_groups.php', 'rmm_device_approvals.php', 'rmm_assets.php', 'rmm_asset.php', 'rmm_alerts.php', 'rmm_scripts.php', 'rmm_checks.php', 'network.php', 'firewalls.php',
        // RMM Phase 2 and 3 pages (shown only while the module and the sub-switch are on)
        'rmm_policies.php', 'rmm_script_library.php', 'rmm_script_run.php', 'rmm_starter_pack.php', 'rmm_schedules.php', 'rmm_approvals.php', 'rmm_exec_control.php', 'rmm_exec_audit.php', 'rmm_fields.php', 'rmm_agent_alerts.php', 'rmm_maintenance.php', 'rmm_escalations.php',
        // RMM Phase 8 (sub-switch `logs`)
        'rmm_logs.php', 'rmm_log_rules.php'],
    'backups'       => ['backups.php'],
];
$section_open = [];
foreach ($section_pages as $key => $pages) {
    $section_open[$key] = in_array($current_page, $pages, true);
}
?>
<!-- Main Sidebar (Tabler vertical navbar).
     data-bs-theme="dark" keeps the sidebar dark in both app themes, exactly as the
     AdminLTE 4 shell did.

     Collapsible groups use Tabler's .nav-item.dropdown shape but deliberately carry
     NO data-bs-toggle="dropdown": bootstrap.bundle.min.js would then wire them
     itself and fight js/shell.js, which owns this toggle. The hook shell.js binds
     is a.nav-link.dropdown-toggle[data-if-toggle="submenu"]; it flips .show on the
     toggle and on its #id-matched .dropdown-menu sibling, .active on the parent
     <li>, and aria-expanded on the toggle. -->
<aside class="navbar navbar-vertical navbar-expand-lg d-print-none" data-bs-theme="dark" aria-label="Main navigation">
    <div class="container-fluid">

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu" aria-controls="sidebar-menu" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="navbar-brand w-100">
            <a href="/agent/dashboard.php" class="d-flex align-items-center gap-2 w-100 text-reset text-decoration-none" style="min-width:0;">
                <?php if (!empty($session_company_logo)) { ?>
                    <img src="/uploads/settings/<?php echo nullable_htmlentities($session_company_logo); ?>" style="max-height:33px;width:auto;object-fit:contain;" alt="">
                <?php } else { ?>
                    <img src="<?= nullable_htmlentities(APP_LOGO_MARK_URL) ?>" width="33" height="33" alt="<?= nullable_htmlentities(APP_NAME) ?>">
                <?php } ?>
                <span class="text-truncate" title="<?php echo nullable_htmlentities($session_company_name); ?>"><?php echo nullable_htmlentities($session_company_name); ?></span>
            </a>
        </div>

        <div class="collapse navbar-collapse" id="sidebar-menu">
            <ul class="navbar-nav pt-lg-2">

                <li class="nav-item<?php if ($current_page == "dashboard.php" || $current_page == "my_dashboard.php") { echo " active"; } ?>">
                    <a href="/agent/dashboard.php" class="nav-link<?php if ($current_page == "dashboard.php" || $current_page == "my_dashboard.php") { echo " active"; } ?>">
                        <span class="nav-link-icon"><i class="fas fa-tachometer-alt"></i></span>
                        <span class="nav-link-title">Dashboard</span>
                    </a>
                </li>

                <?php if (lookupUserPermission("module_rmm_alerts") >= 1) { ?>
                <li class="nav-item<?php if ($current_page == "alerts.php") { echo " active"; } ?>">
                    <a href="/agent/alerts.php" class="nav-link<?php if ($current_page == "alerts.php") { echo " active"; } ?>">
                        <span class="nav-link-icon"><i class="fas fa-bell"></i></span>
                        <span class="nav-link-title">Alerts</span>
                        <?php
                        $num_central_alerts = intval(mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT
                            (SELECT COUNT(*) FROM rmm_alerts WHERE status='new') +
                            (SELECT COUNT(*) FROM comet_backup_alerts WHERE alert_status='new') AS c"))['c'] ?? 0);
                        if ($num_central_alerts) { ?>
                            <span class="ms-auto badge text-bg-danger" data-bs-toggle="tooltip" title="Open Alerts"><?php echo $num_central_alerts; ?></span>
                        <?php } ?>
                    </a>
                </li>
                <?php } ?>

                <?php if (lookupUserPermission("module_client") >= 1) { ?>
                <li class="nav-item dropdown mt-2<?php echo $section_open['organization'] ? ' active' : ''; ?>">
                    <a href="#nav-group-organization" class="nav-link dropdown-toggle<?php echo $section_open['organization'] ? ' show' : ''; ?>" data-if-toggle="submenu" role="button" aria-controls="nav-group-organization" aria-expanded="<?php echo $section_open['organization'] ? 'true' : 'false'; ?>">
                        <span class="nav-link-icon"><i class="fas fa-sitemap"></i></span>
                        <span class="nav-link-title">Organization</span>
                    </a>
                    <div class="dropdown-menu<?php echo $section_open['organization'] ? ' show' : ''; ?>" id="nav-group-organization">
                        <a href="/agent/clients.php" class="dropdown-item<?php if ($current_page == "clients.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-users"></i></span>
                            <span class="text-truncate">Clients</span>
                            <?php if ($num_active_clients) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Active Clients"><?php echo $num_active_clients; ?></span>
                            <?php } ?>
                        </a>
                        <a href="/agent/compliance_clients.php" class="dropdown-item<?php if ($current_page == "compliance_clients.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-clipboard-list"></i></span>
                            <span class="text-truncate">Client compliance</span>
                        </a>
                        <?php if (\RivetMSP\Core\CoreBridge::enabled('core.workflow.enabled')) { ?>
                        <a href="/agent/workflow_runs.php" class="dropdown-item<?php if ($current_page == "workflow_runs.php" || $current_page == "workflow_run.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-tasks"></i></span>
                            <span class="text-truncate" title="Onboarding &amp; Offboarding">Onboarding &amp; Offboarding</span>
                        </a>
                        <?php } ?>
                    </div>
                </li>
                <?php } ?>

                <?php if (lookupUserPermission("module_sales") >= 1) { ?>
                <li class="nav-item dropdown mt-2<?php echo $section_open['crm'] ? ' active' : ''; ?>">
                    <a href="#nav-group-crm" class="nav-link dropdown-toggle<?php echo $section_open['crm'] ? ' show' : ''; ?>" data-if-toggle="submenu" role="button" aria-controls="nav-group-crm" aria-expanded="<?php echo $section_open['crm'] ? 'true' : 'false'; ?>">
                        <span class="nav-link-icon"><i class="fas fa-funnel-dollar"></i></span>
                        <span class="nav-link-title">CRM</span>
                    </a>
                    <div class="dropdown-menu<?php echo $section_open['crm'] ? ' show' : ''; ?>" id="nav-group-crm">
                        <a href="/agent/pipeline.php" class="dropdown-item<?php if ($current_page == "pipeline.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-stream"></i></span>
                            <span class="text-truncate">Pipeline</span>
                        </a>
                        <a href="/agent/opportunities.php" class="dropdown-item<?php if ($current_page == "opportunities.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-funnel-dollar"></i></span>
                            <span class="text-truncate">Opportunities</span>
                        </a>
                        <a href="/agent/campaigns.php" class="dropdown-item<?php if ($current_page == "campaigns.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-paper-plane"></i></span>
                            <span class="text-truncate">Campaigns</span>
                        </a>
                        <a href="/agent/segments.php" class="dropdown-item<?php if ($current_page == "segments.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-layer-group"></i></span>
                            <span class="text-truncate">Segments</span>
                        </a>
                    </div>
                </li>
                <?php } ?>

                <?php if (lookupUserPermission("module_support") >= 1 && $config_module_enable_ticketing == 1) { ?>
                <li class="nav-item dropdown mt-2<?php echo $section_open['service_desk'] ? ' active' : ''; ?>">
                    <a href="#nav-group-service-desk" class="nav-link dropdown-toggle<?php echo $section_open['service_desk'] ? ' show' : ''; ?>" data-if-toggle="submenu" role="button" aria-controls="nav-group-service-desk" aria-expanded="<?php echo $section_open['service_desk'] ? 'true' : 'false'; ?>">
                        <span class="nav-link-icon"><i class="fas fa-life-ring"></i></span>
                        <span class="nav-link-title">Service Desk</span>
                        <?php if ($num_active_tickets) { ?>
                            <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Open Tickets"><?php echo $num_active_tickets; ?></span>
                        <?php } ?>
                    </a>
                    <div class="dropdown-menu<?php echo $section_open['service_desk'] ? ' show' : ''; ?>" id="nav-group-service-desk">
                        <a href="/agent/tickets.php" class="dropdown-item<?php if ($current_page == "tickets.php" || $current_page == "ticket.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-life-ring"></i></span>
                            <span class="text-truncate">Tickets</span>
                            <?php if ($num_active_tickets) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Open Tickets"><?php echo $num_active_tickets; ?></span>
                            <?php } ?>
                        </a>
                        <a href="/agent/recurring_tickets.php" class="dropdown-item<?php if ($current_page == "recurring_tickets.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-redo-alt"></i></span>
                            <span class="text-truncate">Recurring Tickets</span>
                            <?php if ($num_recurring_tickets) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Active Recurring Tickets"><?php echo $num_recurring_tickets; ?></span>
                            <?php } ?>
                        </a>
                        <a href="/agent/service_catalog.php" class="dropdown-item<?php if ($current_page == "service_catalog.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-th-large"></i></span>
                            <span class="text-truncate">Request service</span>
                        </a>
                        <?php if (!empty($config_ticket_csat_enable)) { ?>
                        <a href="/agent/csat.php" class="dropdown-item<?php if ($current_page == "csat.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-star"></i></span>
                            <span class="text-truncate">CSAT Ratings</span>
                        </a>
                        <?php } ?>
                        <a href="/agent/mail_requests.php" class="dropdown-item<?php if ($current_page == "mail_requests.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-envelope-open-text"></i></span>
                            <span class="text-truncate">Requests</span>
                            <?php if ($num_mail_requests) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Unknown-sender emails awaiting review"><?php echo $num_mail_requests; ?></span>
                            <?php } ?>
                        </a>
                        <?php if (\RivetMSP\Mcp\WriteConfig::enabled($mysqli) && lookupUserPermission('module_support') >= 2) { $num_mcp_actions = (new \RivetMSP\Mcp\PendingActions($mysqli))->pendingCount((int) $session_user_id); ?>
                        <a href="/agent/mcp_actions.php" class="dropdown-item<?php if ($current_page == "mcp_actions.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-user-check"></i></span>
                            <span class="text-truncate">AI actions</span>
                            <?php if ($num_mcp_actions) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="MCP proposals awaiting approval"><?php echo $num_mcp_actions; ?></span>
                            <?php } ?>
                        </a>
                        <?php } ?>
                        <?php if (\RivetMSP\Core\CoreBridge::enabled('core.itsm.enabled')) { ?>
                        <a href="/agent/problems.php" class="dropdown-item<?php if ($current_page == "problems.php" || $current_page == "problem_details.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-exclamation-circle"></i></span>
                            <span class="text-truncate">Problems</span>
                        </a>
                        <a href="/agent/changes.php" class="dropdown-item<?php if ($current_page == "changes.php" || $current_page == "change_details.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-exchange-alt"></i></span>
                            <span class="text-truncate">Changes</span>
                        </a>
                        <?php } ?>
                    </div>
                </li>
                <?php } ?>

                <li class="nav-item dropdown mt-2<?php echo $section_open['work'] ? ' active' : ''; ?>">
                    <a href="#nav-group-work" class="nav-link dropdown-toggle<?php echo $section_open['work'] ? ' show' : ''; ?>" data-if-toggle="submenu" role="button" aria-controls="nav-group-work" aria-expanded="<?php echo $section_open['work'] ? 'true' : 'false'; ?>">
                        <span class="nav-link-icon"><i class="fas fa-calendar-alt"></i></span>
                        <span class="nav-link-title">Work</span>
                    </a>
                    <div class="dropdown-menu<?php echo $section_open['work'] ? ' show' : ''; ?>" id="nav-group-work">
                        <?php if (lookupUserPermission("module_support") >= 1 && $config_module_enable_ticketing == 1) { ?>
                        <a href="/agent/projects.php" class="dropdown-item<?php if ($current_page == "projects.php" || $current_page == "project_details.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-project-diagram"></i></span>
                            <span class="text-truncate">Projects</span>
                            <?php if ($num_active_projects) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Open Projects"><?php echo $num_active_projects; ?></span>
                            <?php } ?>
                        </a>
                        <?php } ?>
                        <?php require_once __DIR__ . '/../../includes/todo_functions.php'; $todo_nav = rivetTodoNavBadge((int) $session_user_id); if ($todo_nav['show']) { ?>
                        <a href="/agent/todo.php" class="dropdown-item<?php if ($current_page == "todo.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-check-double"></i></span>
                            <span class="text-truncate">My to-do</span>
                            <?php if ($todo_nav['overdue'] > 0) { ?><span class="ms-auto badge bg-danger text-light" data-bs-toggle="tooltip" title="Overdue"><?php echo (int) $todo_nav['overdue']; ?></span><?php } ?>
                        </a>
                        <?php } ?>
                        <a href="/agent/calendar.php" class="dropdown-item<?php if ($current_page == "calendar.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-calendar-alt"></i></span>
                            <span class="text-truncate">Calendar</span>
                        </a>
                    </div>
                </li>

                <?php if ($config_module_enable_kb == 1 && lookupUserPermission("module_kb") >= 1) { ?>
                    <li class="nav-item<?php if ($current_page == "kb_articles.php" || $current_page == "kb_article.php") { echo " active"; } ?>">
                        <a href="/agent/kb_articles.php" class="nav-link<?php if ($current_page == "kb_articles.php" || $current_page == "kb_article.php") { echo " active"; } ?>">
                            <span class="nav-link-icon"><i class="fas fa-book"></i></span>
                            <span class="nav-link-title">Knowledge Base</span>
                        </a>
                    </li>
                <?php } ?>

                <?php if ($config_module_enable_accounting == 1 && lookupUserPermission("module_sales") >= 1) { ?>
                <li class="nav-item dropdown mt-2<?php echo $section_open['billing'] ? ' active' : ''; ?>">
                    <a href="#nav-group-billing" class="nav-link dropdown-toggle<?php echo $section_open['billing'] ? ' show' : ''; ?>" data-if-toggle="submenu" role="button" aria-controls="nav-group-billing" aria-expanded="<?php echo $section_open['billing'] ? 'true' : 'false'; ?>">
                        <span class="nav-link-icon"><i class="fas fa-file-invoice-dollar"></i></span>
                        <span class="nav-link-title">Billing</span>
                    </a>
                    <div class="dropdown-menu<?php echo $section_open['billing'] ? ' show' : ''; ?>" id="nav-group-billing">
                        <a href="/agent/quotes.php" class="dropdown-item<?php if ($current_page == "quotes.php" || $current_page == "quote.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-comment-dollar"></i></span>
                            <span class="text-truncate">Quotes</span>
                            <?php if ($num_open_quotes) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Active Quotes"><?php echo $num_open_quotes; ?></span>
                            <?php } ?>
                        </a>
                        <a href="/agent/invoices.php" class="dropdown-item<?php if ($current_page == "invoices.php" || $current_page == "invoice.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-file-invoice"></i></span>
                            <span class="text-truncate">Invoices</span>
                            <?php if ($num_open_invoices) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Open Invoices"><?php echo $num_open_invoices; ?></span>
                            <?php } ?>
                        </a>
                        <a href="/agent/recurring_invoices.php" class="dropdown-item<?php if ($current_page == "recurring_invoices.php" || $current_page == "recurring_invoice.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-redo-alt"></i></span>
                            <span class="text-truncate">Recurring Invoices</span>
                            <?php if ($num_recurring_invoices) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Active Recurring Invoices"><?php echo $num_recurring_invoices; ?></span>
                            <?php } ?>
                        </a>
                        <?php if (lookupUserPermission("module_financial") >= 1) { // the Revenues page needs the Financial module, not just Sales ?>
                        <a href="/agent/revenues.php" class="dropdown-item<?php if ($current_page == "revenues.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-hand-holding-usd"></i></span>
                            <span class="text-truncate">Revenues</span>
                        </a>
                        <?php } ?>
                        <a href="/agent/products.php" class="dropdown-item<?php if ($current_page == "products.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-box-open"></i></span>
                            <span class="text-truncate">Products</span>
                        </a>
                    </div>
                </li>
                <?php } elseif ($config_module_enable_ticket_charges == 1 && lookupUserPermission("module_sales") >= 1) { ?>
                <li class="nav-item<?php if ($current_page == "products.php") { echo " active"; } ?>">
                    <a href="/agent/products.php" class="nav-link<?php if ($current_page == "products.php") { echo " active"; } ?>">
                        <span class="nav-link-icon"><i class="fas fa-box-open"></i></span>
                        <span class="nav-link-title">Products</span>
                    </a>
                </li>
                <?php } ?>

                <?php if ($config_module_enable_accounting == 1) { ?>
                <li class="nav-item dropdown mt-2<?php echo $section_open['finance'] ? ' active' : ''; ?>">
                    <a href="#nav-group-finance" class="nav-link dropdown-toggle<?php echo $section_open['finance'] ? ' show' : ''; ?>" data-if-toggle="submenu" role="button" aria-controls="nav-group-finance" aria-expanded="<?php echo $section_open['finance'] ? 'true' : 'false'; ?>">
                        <span class="nav-link-icon"><i class="fas fa-piggy-bank"></i></span>
                        <span class="nav-link-title">Finance</span>
                    </a>
                    <div class="dropdown-menu<?php echo $section_open['finance'] ? ' show' : ''; ?>" id="nav-group-finance">
                        <?php if (lookupUserPermission("module_financial") >= 1) { ?>
                        <a href="/agent/payments.php" class="dropdown-item<?php if ($current_page == "payments.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-credit-card"></i></span>
                            <span class="text-truncate">Payments</span>
                        </a>
                        <a href="/agent/vendors.php" class="dropdown-item<?php if ($current_page == "vendors.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-building"></i></span>
                            <span class="text-truncate">Vendors</span>
                        </a>
                        <a href="/agent/expenses.php" class="dropdown-item<?php if ($current_page == "expenses.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-shopping-cart"></i></span>
                            <span class="text-truncate">Expenses</span>
                        </a>
                        <a href="/agent/recurring_expenses.php" class="dropdown-item<?php if ($current_page == "recurring_expenses.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-redo-alt"></i></span>
                            <span class="text-truncate">Recurring Expenses</span>
                            <?php if ($num_recurring_expenses) { ?>
                                <span class="ms-auto badge text-light" data-bs-toggle="tooltip" title="Recurring Expenses"><?php echo $num_recurring_expenses; ?></span>
                            <?php } ?>
                        </a>
                        <a href="/agent/accounts.php" class="dropdown-item<?php if ($current_page == "accounts.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-piggy-bank"></i></span>
                            <span class="text-truncate">Accounts</span>
                        </a>
                        <a href="/agent/transfers.php" class="dropdown-item<?php if ($current_page == "transfers.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-exchange-alt"></i></span>
                            <span class="text-truncate">Transfers</span>
                        </a>
                        <?php if ($config_module_enable_payroll && $session_is_admin) { ?>
                        <a href="/admin/payroll_periods.php" class="dropdown-item">
                            <span class="dropdown-item-icon"><i class="fas fa-money-check"></i></span>
                            <span class="text-truncate">Payroll</span>
                        </a>
                        <?php } ?>
                        <?php } ?>
<?php if (lookupUserPermission("module_financial") >= 1) { // the Trips page needs the Financial module ?>
                        <a href="/agent/trips.php" class="dropdown-item<?php if ($current_page == "trips.php") { echo " active"; } ?>">
                            <span class="dropdown-item-icon"><i class="fas fa-route"></i></span>
                            <span class="text-truncate">Trips</span>
                        </a>
<?php } ?>
                    </div>
                </li>
                <?php } ?>

                <?php
                // The built-in endpoint agent (optional RMM module, state file: no query) has its own page here even when the vendor RMM integrations are off.
                $rmm_nav_agent = false;
                if ($config_core_rmm_enabled && lookupUserPermission("module_rmm") >= 1) {
                    require_once dirname(__DIR__, 2) . '/includes/rmm_bootstrap.php';
                    $rmm_nav_agent = rivetRmmEnabled($mysqli);
                }
                ?>
                <?php if (($config_module_enable_rmm || $rmm_nav_agent) && lookupUserPermission("module_rmm") >= 1) { ?>
                <li class="nav-item dropdown mt-2<?php echo $section_open['endpoint'] ? ' active' : ''; ?>">
                    <a href="#nav-group-endpoints" class="nav-link dropdown-toggle<?php echo $section_open['endpoint'] ? ' show' : ''; ?>" data-if-toggle="submenu" role="button" aria-controls="nav-group-endpoints" aria-expanded="<?php echo $section_open['endpoint'] ? 'true' : 'false'; ?>">
                        <span class="nav-link-icon"><i class="fas fa-desktop"></i></span>
                        <span class="nav-link-title">Endpoints</span>
                    </a>
                    <div class="dropdown-menu<?php echo $section_open['endpoint'] ? ' show' : ''; ?>" id="nav-group-endpoints">
                        <?php
                        // Endpoints, grouped like RivetIT: every page stays reachable in two clicks (open the section, open the group). The group holding the
                        // current page is open, the others remember their state in this browser (script below). Module / permission hiding is unchanged.
                        require_once dirname(__DIR__, 2) . '/includes/rmm_nav_tabs.php';
                        $nav_ep = ['overview' => [], 'devices' => [], 'automation' => [], 'patching' => [], 'settings' => []];
                        $nav_add = static function (string $g, string $href, string $label, string $icon, array $pages) use (&$nav_ep): void { $nav_ep[$g][] = [$href, $label, $icon, $pages]; };
                        if ($config_module_enable_rmm) {
                            $nav_add('overview', '/agent/rmm_dashboard.php', 'RMM Dashboard', 'fa-tachometer-alt', ['rmm_dashboard.php']);
                        }
                        if ($rmm_nav_agent) {
                            $nav_add('overview', '/agent/rmm_fleet.php', 'Agent Fleet', 'fa-satellite', ['rmm_fleet.php']);
                            if (!empty($session_is_admin)) { $nav_add('devices', '/agent/rmm_add_device.php', 'Add device', 'fa-plus-circle', ['rmm_add_device.php']); }
                            $nav_add('devices', '/agent/rmm_groups.php', 'Device groups', 'fa-layer-group', ['rmm_groups.php']);
                            $nav_add('devices', '/agent/rmm_device_approvals.php', 'Device approvals', 'fa-user-clock', ['rmm_device_approvals.php']);   // no count badge: the count is not in the state file and the menu is built on every page
                            $nav_group_of = ['policies' => 'automation', 'scripts' => 'automation', 'alerting' => 'automation', 'logs' => 'automation', 'patching' => 'patching', 'software' => 'patching', 'hypervisor' => 'devices'];
                            foreach (rivetRmmAutoNav((int) $session_user_id) as $nav_auto) { // policies / scripts / alerting / patching / software / hypervisor sub-switches (state file; no query)
                                if (rivetRmmNavGroupOf(basename($nav_auto['href'])) !== null) { continue; } // a tab of Alerts / Automation / Patching and software: one entry per group, below
                                $g = $nav_group_of[$nav_auto['group']] ?? 'automation';
                                if ($nav_auto['href'] === '/agent/rmm_fields.php' || $nav_auto['href'] === '/agent/rmm_logs.php') { $g = 'settings'; }
                                if ($nav_auto['href'] === '/agent/rmm_approvals.php') { $g = 'devices'; } // the queue people with approval rights work from sits with the devices, not buried under Automation
                                $nav_add($g, $nav_auto['href'], $nav_auto['label'], $nav_auto['icon'], $nav_auto['pages']);
                            }
                        }
                        // Assets (and its Trash) are ONE entry now, drawn with the groups below (manifest entry `assets`: Active, Trash).
                        // ONE entry per group (Alerts, Automation, Patching and software: RivetCore navigation manifest): its pages are tabs across the top of each page (includes/rmm_nav_tabs.php). Same gates as before, per page.
                        foreach (rivetRmmNavGroupEntries((int) $session_user_id) as $gk_entry => $ge) {
                            if ($gk_entry === 'security') { continue; }   // the Security hub is its own section, below
                            $nav_add(['alerts' => 'overview', 'patching_software' => 'patching', 'assets' => 'devices'][$gk_entry] ?? 'automation', $ge['href'], $ge['title'], $ge['icon'], array_merge($ge['pages'], rivetRmmNavGroupExtraPages($gk_entry)));
                        }
                        $nav_add('devices', '/agent/network.php', 'Network', 'fa-network-wired', ['network.php', 'firewalls.php']);
                        $nav_titles = ['overview' => 'Overview', 'devices' => 'Devices', 'automation' => 'Automation', 'patching' => 'Patching and software', 'settings' => 'Logs'];
                        foreach ($nav_ep as $gk => $items) {
                            if (!$items) { continue; }
                            $g_active = false;
                            foreach ($items as $it) { if (in_array($current_page, $it[3], true)) { $g_active = true; } }
                            ?>
                        <?php $plain_link = count($items) === 1 && strcasecmp($items[0][1], $nav_titles[$gk]) === 0; // a heading over one entry of the same name is just that entry (manifest rule) ?>
                        <?php if ($plain_link) { [$it_href, $it_label, $it_icon, $it_pages] = $items[0]; ?>
                        <a href="<?php echo nullable_htmlentities($it_href); ?>" class="dropdown-item<?php if (in_array($current_page, $it_pages, true)) { echo ' active'; } ?>">
                            <span class="dropdown-item-icon"><i class="fas <?php echo nullable_htmlentities($it_icon); ?>"></i></span>
                            <span class="text-truncate"><?php echo nullable_htmlentities($it_label); ?></span>
                        </a>
                        <?php continue; } ?>
                        <details class="nav-subgroup" data-nav-group="endpoint-<?php echo $gk; ?>"<?php echo ($g_active || $gk === 'overview') ? ' open' : ''; ?>>
                            <summary class="nav-subgroup-title"><span><?php echo nullable_htmlentities($nav_titles[$gk]); ?></span><i class="fas fa-chevron-down nav-subgroup-chevron" aria-hidden="true"></i></summary>
                            <?php foreach ($items as [$it_href, $it_label, $it_icon, $it_pages]) { ?>
                            <a href="<?php echo nullable_htmlentities($it_href); ?>" class="dropdown-item<?php if (in_array($current_page, $it_pages, true)) { echo ' active'; } ?>"<?php echo $it_href === '/agent/rmm_add_device.php' ? ' data-nav-add-device' : ''; ?>>
                                <span class="dropdown-item-icon"><i class="fas <?php echo nullable_htmlentities($it_icon); ?>"></i></span>
                                <span class="text-truncate"><?php echo nullable_htmlentities($it_label); ?></span>
                            </a>
                            <?php } ?>
                        </details>
                        <?php } ?>
                        <script nonce="<?php echo htmlspecialchars($csp_nonce ?? ''); ?>">
                        (function () {
                            document.querySelectorAll('details.nav-subgroup[data-nav-group]').forEach(function (d) {
                                var k = 'rivetmsp.nav.' + d.getAttribute('data-nav-group');
                                try { var v = localStorage.getItem(k); if (v === '1' && !d.hasAttribute('data-keep')) { d.open = true; } else if (v === '0' && !d.querySelector('.dropdown-item.active')) { d.open = false; } } catch (e) {}
                                d.addEventListener('toggle', function () { try { localStorage.setItem(k, d.open ? '1' : '0'); } catch (e) {} });
                            });
                        })();
                        </script>
                    </div>
                </li>
                <?php } ?>

                <?php
                // Security (RivetCore rc.86 manifest hub): its own section, drawn only while a Security tab is available to this user (module and switches on, state file; no query).
                // With every Security switch off nothing here is printed.
                if ($rmm_nav_agent && lookupUserPermission("module_rmm") >= 1) {
                    require_once dirname(__DIR__, 2) . '/includes/rmm_nav_tabs.php';
                    {
                    $sec_entry = rivetRmmNavGroupEntries((int) $session_user_id)['security'] ?? null;
                    if ($sec_entry !== null) { ?>
                <li class="nav-item mt-3<?php if (in_array($current_page, $sec_entry['pages'], true)) { echo ' active'; } ?>">
                    <a href="<?php echo nullable_htmlentities($sec_entry['href']); ?>" class="nav-link<?php if (in_array($current_page, $sec_entry['pages'], true)) { echo ' active'; } ?>">
                        <span class="nav-link-icon"><i class="fas <?php echo nullable_htmlentities($sec_entry['icon']); ?>"></i></span>
                        <span class="nav-link-title"><?php echo nullable_htmlentities($sec_entry['title']); ?></span>
                    </a>
                </li>
                <?php }
                    }
                } ?>

                <?php if (!empty($config_comet_enabled) && lookupUserPermission("module_rmm") >= 1) { ?>
                <li class="nav-item mt-3<?php if ($current_page == 'backups.php') { echo ' active'; } ?>">
                    <a href="/agent/backups.php" class="nav-link<?php if ($current_page == 'backups.php') { echo ' active'; } ?>">
                        <span class="nav-link-icon"><i class="fas fa-cloud-upload-alt"></i></span>
                        <span class="nav-link-title">Backups</span>
                    </a>
                </li>
                <?php } ?>

                <?php if (lookupUserPermission("module_client") >= 1) { ?>
                <li class="nav-item mt-3">
                    <a href="/agent/contacts.php" class="nav-link">
                        <span class="nav-link-icon"><i class="fas fa-users"></i></span>
                        <span class="nav-link-title">Client Overview</span>
                        <i class="fas fa-angle-right ms-auto"></i>
                    </a>
                </li>
                <?php } ?>

                <?php if (lookupUserPermission("module_reporting") >= 1) { ?>
                    <li class="nav-item<?php echo (lookupUserPermission("module_client") >= 1) ? '' : ' mt-3'; ?><?php if ($in_reports_section) { echo " active"; } ?>">
                        <a href="/agent/reports/" class="nav-link<?php if ($in_reports_section) { echo " active"; } ?>">
                            <span class="nav-link-icon"><i class="fas fa-chart-line"></i></span>
                            <span class="nav-link-title">Reports</span>
                            <i class="fas fa-angle-right ms-auto"></i>
                        </a>
                    </li>
                <?php } ?>

                <?php
                $sql_custom_links = mysqli_query($mysqli, "SELECT * FROM custom_links WHERE custom_link_location = 1 AND custom_link_archived_at IS NULL
                    ORDER BY custom_link_order ASC, custom_link_name ASC"
                );

                while ($row = mysqli_fetch_assoc($sql_custom_links)) {
                    $custom_link_name = nullable_htmlentities($row['custom_link_name']);
                    $custom_link_uri = sanitize_url($row['custom_link_uri']);
                    $custom_link_icon_class = itflow_nav_icon_class($row['custom_link_icon']);
                    $custom_link_new_tab = intval($row['custom_link_new_tab']);
                    if ($custom_link_new_tab == 1) {
                        $target = "target='_blank' rel='noopener noreferrer'";
                    } else {
                        $target = "";
                    }

                    ?>

                <li class="nav-item<?php if ($current_page == basename($custom_link_uri)) { echo " active"; } ?>">
                    <a href="<?php echo $custom_link_uri; ?>" <?php echo $target; ?> class="nav-link<?php if ($current_page == basename($custom_link_uri)) { echo " active"; } ?>">
                        <span class="nav-link-icon"><i class="fas <?php echo $custom_link_icon_class; ?>"></i></span>
                        <span class="nav-link-title"><?php echo $custom_link_name; ?></span>
                        <i class="fas fa-angle-right ms-auto"></i>
                    </a>
                </li>

                <?php } ?>

            </ul>
            <div class="mb-3"></div>
        </div>
        <!-- /.navbar-collapse -->

    </div>
</aside>
