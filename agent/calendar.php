<?php

// MSP-TENANT-1 (r3): declared before the layout include so a role without the module gets a real HTTP 403, not a 200 page after the header
$page_required_module = 'module_support';

// If client_id is in URI then show client Side Bar and client header
if (isset($_GET['client_id'])) {
    require_once "includes/inc_all_client.php";
    $client_event_query = "WHERE event_client_id = $client_id";
    $client_query = "WHERE 1 = 1 AND client_id = $client_id";
    $client_url = "&client_id=$client_id";
} else {
    require_once "includes/inc_all.php";
    // MSP-DS-124: a client-restricted tech only sees events of their clients (and the general ones, client 0)
    $client_event_query = ($client_access_string && !$session_is_admin) ? "WHERE (event_client_id = 0 OR event_client_id IN ($client_access_string))" : '';
    $client_query = 'WHERE 1 = 1';
    $client_url = '';
}

enforceUserPermission('module_support');   // MSP-DS-124 (the modal map already treats the calendar as module_support)

if (isset($_GET['calendar_id'])) {
    $calendar_selected_id = intval($_GET['calendar_id']);
}

?>

<!-- So that when hovering over a created event it turns into a hand instead of cursor -->
<style>
    .fc-event {
        cursor: pointer;
    }
</style>

<div class="row">

    <div class="col-lg-3 cal-side">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Calendars</h3>
                <div class="card-tools">
                    <button type="button" class="btn btn-tool ajax-modal" data-modal-url="modals/calendar/calendar_add.php"><i class="fas fa-plus" title="New Calendar"></i></button>
                </div>
            </div>
            <div class="card-body cal-legend" role="group" aria-label="Show or hide calendars">
                <?php
                $sql = mysqli_query($mysqli, "SELECT * FROM calendars");
                while ($row = mysqli_fetch_assoc($sql)) {
                    $calendar_id = intval($row['calendar_id']);
                    $calendar_name = nullable_htmlentities($row['calendar_name']);
                    $calendar_color = nullable_htmlentities($row['calendar_color']);
                ?>
                <div class="cal-legend__row">
                    <label class="cal-legend__item"><input type="checkbox" class="cal-legend__check" data-src="cal-<?= $calendar_id ?>" checked><span class="cal-legend__dot" style="--c:<?= $calendar_color ?>;" aria-hidden="true"></span><span class="cal-legend__label"><?= $calendar_name ?></span></label>

                    <div class="dropdown dropright ml-auto">
                        <button class="btn btn-tool" type="button" data-bs-toggle="dropdown" data-boundary="window">
                            <i class="fas fa-ellipsis-v"></i>
                        </button>
                        <div class="dropdown-menu">
                            <a class="dropdown-item ajax-modal" href="#"
                                data-modal-url="modals/calendar/calendar_edit.php?id=<?= $calendar_id ?>">
                                <i class="fas fa-fw fa-pencil-alt me-2"></i>Rename
                            </a>
                            <?php if ($session_is_admin) { ?>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item text-danger text-bold confirm-link" href="post.php?delete_calendar=<?= $calendar_id ?>&csrf_token=<?= $_SESSION['csrf_token'] ?>">
                                    <i class="fas fa-fw fa-trash me-2"></i>Delete
                                </a>
                            <?php } ?>
                        </div>
                    </div>
                </div>
                <?php
                }
                ?>

            </div>
        </div>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Built-in</h3>
            </div>
            <div class="card-body cal-legend" role="group" aria-label="Show or hide built-in calendars">
                <?php
                $cal_builtin = [['invoices', 'blue', 'Invoices'], ['quotes', 'purple', 'Quotes'], ['tickets', 'red', 'Tickets (Created)'], ['recurring', 'grey', 'Recurring Tickets'], ['scheduled', 'grey', 'Tickets (Scheduled)'], ['vendors', 'brown', 'Vendors']];
                if (!isset($_GET['client_id'])) { $cal_builtin[] = ['clients', 'brown', 'Clients']; }
                foreach ($cal_builtin as [$cal_src, $cal_col, $cal_lbl]) { ?>
                <label class="cal-legend__item"><input type="checkbox" class="cal-legend__check" data-src="<?= $cal_src ?>" checked><span class="cal-legend__dot" style="--c:<?= $cal_col ?>;" aria-hidden="true"></span><span class="cal-legend__label"><?= $cal_lbl ?></span></label>
                <?php } ?>

            </div>
        </div>

        <!-- Outlook / Calendar Sync -->
        <?php
        // MSP-DS-49: a per-user random token, shown once right after it is generated (only its hash is stored)
        $cal_token = $_SESSION['calendar_feed_new_token'] ?? '';
        unset($_SESSION['calendar_feed_new_token']);
        $cal_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_calendar_token_hash, user_calendar_legacy_until FROM users WHERE user_id = " . intval($session_user_id)));
        $cal_has_token = !empty($cal_row['user_calendar_token_hash']);
        $cal_legacy_until = (!$cal_has_token && !empty($cal_row['user_calendar_legacy_until']) && strtotime($cal_row['user_calendar_legacy_until']) > time()) ? $cal_row['user_calendar_legacy_until'] : '';
        $feed_url   = $cal_token ? "https://$config_base_url/agent/calendar_feed.php?token=$cal_token" : '';
        $webcal_url = $cal_token ? "webcal://$config_base_url/agent/calendar_feed.php?token=$cal_token" : '';
        ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-sync-alt me-1"></i>Calendar Sync</h3>
            </div>
            <div class="card-body p-3">
                <p class="text-muted mb-3" style="font-size:.85rem;">Subscribe to your scheduled tickets in any calendar app. Refreshes automatically.</p>

                <?php if ($cal_token) { ?>
                <div class="alert alert-warning py-2" style="font-size:.85rem;">Copy your link now. For security it is shown only once.</div>
                <!-- Outlook Classic -->
                <p class="mb-1"><strong><i class="fas fa-envelope me-1"></i>Outlook (Classic)</strong></p>
                <div class="input-group input-group-sm mb-1">
                    <input type="text" class="form-control" id="cal_webcal_url" value="<?= htmlspecialchars($webcal_url, ENT_QUOTES) ?>" readonly>
                    <div class="input-group-append">
                        <button class="btn btn-outline-secondary copy-btn" type="button" data-target="cal_webcal_url">Copy</button>
                    </div>
                </div>
                <p class="text-muted mb-3" style="font-size:.8rem;">Calendar &rarr; Open Calendar &rarr; From Internet &rarr; paste above</p>

                <!-- Apple / Outlook New -->
                <p class="mb-1"><strong><i class="fab fa-apple me-1"></i>Apple / Outlook (New)</strong></p>
                <a href="<?= htmlspecialchars($webcal_url, ENT_QUOTES) ?>" class="btn btn-sm btn-outline-primary btn-block mb-3">
                    <i class="fas fa-calendar-plus me-1"></i>Subscribe Now
                </a>

                <!-- Google Calendar -->
                <p class="mb-1"><strong><i class="fab fa-google me-1"></i>Google Calendar</strong></p>
                <div class="input-group input-group-sm mb-1">
                    <input type="text" class="form-control" id="cal_https_url" value="<?= htmlspecialchars($feed_url, ENT_QUOTES) ?>" readonly>
                    <div class="input-group-append">
                        <button class="btn btn-outline-secondary copy-btn" type="button" data-target="cal_https_url">Copy</button>
                    </div>
                </div>
                <p class="text-muted mb-0" style="font-size:.8rem;">Settings &rarr; Add calendar &rarr; From URL &rarr; paste above</p>
                <?php } else { ?>
                <p class="text-muted mb-2" style="font-size:.85rem;">
                    <?php if ($cal_has_token) { ?>You have a personal feed link. It cannot be shown again; generate a new one to replace it.
                    <?php } elseif ($cal_legacy_until) { ?>Your existing link keeps working until <strong><?= htmlspecialchars($cal_legacy_until, ENT_QUOTES) ?></strong>. Generate a new personal link before then.
                    <?php } else { ?>You do not have a feed link yet.<?php } ?>
                </p>
                <?php } ?>
                <form action="post.php" method="post" class="mt-2">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <button type="submit" name="regenerate_calendar_feed_token" value="1" class="btn btn-sm btn-outline-secondary btn-block">
                        <i class="fas fa-sync-alt me-1"></i><?= $cal_has_token || $cal_legacy_until ? 'Generate a new link' : 'Generate my link' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-9 cal-main">
        <div class="card">
            <div id='calendar' class="cal-surface"></div>
        </div>
    </div>

</div>

<?php

require_once "modals/calendar/calendar_event_add.php";

//loop through IDs and create a modal for each
$sql = mysqli_query($mysqli, "SELECT * FROM calendar_events LEFT JOIN calendars ON event_calendar_id = calendar_id $client_event_query");
while ($row = mysqli_fetch_assoc($sql)) {
    $event_id = intval($row['event_id']);
    $event_title = nullable_htmlentities($row['event_title']);
    $event_description = nullable_htmlentities($row['event_description']);
    $event_location = nullable_htmlentities($row['event_location']);
    $event_start = nullable_htmlentities($row['event_start']);
    $event_end = nullable_htmlentities($row['event_end']);
    $event_repeat = nullable_htmlentities($row['event_repeat']);
    $calendar_id = intval($row['calendar_id']);
    $calendar_name = nullable_htmlentities($row['calendar_name']);
    $calendar_color = nullable_htmlentities($row['calendar_color']);
    $client_id = intval($row['event_client_id']);
}

?>

<?php require_once "../includes/footer.php";
?>

<script src='/plugins/fullcalendar/dist/index.global.js'></script>

<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>">
    document.addEventListener('DOMContentLoaded', function() {
        var calendarEl = document.getElementById('calendar');

        var calendar = new FullCalendar.Calendar(calendarEl, {
            themeSystem: 'bootstrap',
            initialView: 'dayGridMonth',
            customButtons: {
                newEvent: {
                    text: 'New Event',
                    bootstrapFontAwesome: 'fas fa-plus',
                    click: function() {
                        // jQuery's bare $(...).modal() only initializes the instance under
                        // Bootstrap 5's jQuery interface (it no longer defaults show:true like
                        // Bootstrap 4 did), so it silently never opened. Use the native BS5 API,
                        // matching js/ajax_modal.js elsewhere in the app.
                        var addEventModalEl = document.getElementById('addCalendarEventModal');
                        if (addEventModalEl) {
                            bootstrap.Modal.getOrCreateInstance(addEventModalEl).show();
                        }
                    }
                }
            },
            headerToolbar: {
                left: 'prev,next today title',
                center: '',
                right: 'dayGridMonth,timeGridWeek,timeGridDay,listMonth newEvent'
            },
            buttonText: { today: 'Today', month: 'Month', week: 'Week', day: 'Day', list: 'List' },
            <?php if (!$session_mobile) {
            ?>aspectRatio: 2.5,
        <?php } else { ?>
            aspectRatio: 0.7,
        <?php } ?>
        navLinks: true, // can click day/week names to navigate views
        selectable: true,
        height: '90vh',

        selectMirror: true,
        eventDidMount: function(info) {
                // the chip takes its colour from the calendar it belongs to
                var c = info.event.backgroundColor || info.event.borderColor || '';
                if (c) { info.el.style.setProperty('--ev-color', c); }
            // Always show full title when hovering
            info.el.setAttribute('title', info.event.title);
        },
        eventClick: function(editEvent) {
            var eventId = editEvent.event.id;
            var $link = $('<a>', {
                href: '#',
                'class': 'ajax-modal',
                'data-modal-url': 'modals/calendar/calendar_event_edit.php?<?php echo $client_url; ?>&id=' + eventId
            });

            $('body').append($link); // Append to the body
            $link.trigger('click');  // Trigger the modal
            $link.remove(); // Cleanup
        },
        dayMaxEvents: true, // allow "more" link when too many events
        views: {
            timeGrid: {
                dayMaxEventRows: 3, // adjust to 6 only for timeGridWeek/timeGridDay
                expandRows: true,
                nowIndicator: true,
                eventMaxStack: 1,
            },
            dayGrid: {
                dayMaxEvents: 3, // adjust to 6 only for timeGridWeek/timeGridDay
                expandRows: true,
            },

        },
        events: [
            <?php
            $sql = mysqli_query($mysqli, "SELECT * FROM calendar_events LEFT JOIN calendars ON event_calendar_id = calendar_id $client_event_query");
            while ($row = mysqli_fetch_assoc($sql)) {
                $event_id = intval($row['event_id']);
                $event_title = json_encode($row['event_title']);
                $event_start = json_encode($row['event_start']);
                $event_end = json_encode($row['event_end']);
                $calendar_id = intval($row['calendar_id']);
                $calendar_name = json_encode($row['calendar_name']);
                $calendar_color = json_encode($row['calendar_color']);

                echo "{ id: $event_id, title: $event_title, start: $event_start, end: $event_end, color: $calendar_color, extendedProps: { src: 'cal-$calendar_id' } },";
            }

            // Invoices Created (MSP-DS-124: only for roles with the sales module)
            $sql = lookupUserPermission('module_sales') >= 1 ? mysqli_query($mysqli, "SELECT * FROM clients LEFT JOIN invoices ON client_id = invoice_client_id $client_query $access_permission_query") : false;
            while ($sql && ($row = mysqli_fetch_assoc($sql))) {
                $event_id = intval($row['invoice_id']);
                $scope = strval($row['invoice_scope']);
                if (empty($scope)) {
                    $scope = "Not Set";
                }
                $event_title = json_encode($row['invoice_prefix'] . $row['invoice_number'] . " created -scope: " . $scope);
                $event_start = json_encode($row['invoice_date']);


                echo "{ id: $event_id, title: $event_title, start: $event_start, extendedProps: { src: 'invoices', baseDisplay: 'list-item' }, display: 'list-item', color: 'blue', url: 'invoice.php?invoice_id=$event_id$client_url' },";
            }

            // Quotes Created (MSP-DS-124: only for roles with the sales module)
            $sql = lookupUserPermission('module_sales') >= 1 ? mysqli_query($mysqli, "SELECT * FROM clients LEFT JOIN quotes ON client_id = quote_client_id $client_query $access_permission_query") : false;
            while ($sql && ($row = mysqli_fetch_assoc($sql))) {
                $event_id = intval($row['quote_id']);
                $event_title = json_encode($row['quote_prefix'] . $row['quote_number'] . " " . $row['quote_scope']);
                $event_start = json_encode($row['quote_date']);

                echo "{ id: $event_id, title: $event_title, start: $event_start, extendedProps: { src: 'quotes', baseDisplay: 'list-item' }, display: 'list-item', color: 'purple', url: 'quote.php?quote_id=$event_id$client_url' },";
            }

            // Tickets Created
            $sql = mysqli_query($mysqli, "SELECT * FROM clients
                LEFT JOIN tickets ON client_id = ticket_client_id
                LEFT JOIN ticket_statuses ON ticket_status = ticket_status_id
                LEFT JOIN users ON ticket_assigned_to = user_id
                $client_query $access_permission_query"
            );
            while ($row = mysqli_fetch_assoc($sql)) {
                $event_id = intval($row['ticket_id']);
                $ticket_status = intval($row['ticket_status']);
                $ticket_status_name = strval($row['ticket_status_name']);
                $username = $row['user_name'];
                if (empty($username)) {
                    $username = "";
                } else {
                    //Limit to  characters and add ...
                    $username = "[". substr($row['user_name'], 0, 9) . "...]";
                }

                $event_title = json_encode($row['ticket_prefix'] . $row['ticket_number'] . " created - " . $row['ticket_subject'] . " " . $username . "{" . $ticket_status_name . "}");
                $event_start = json_encode($row['ticket_created_at']);

                if ($ticket_status == 1) {
                    $event_color = "red";
                } elseif ($ticket_status == 2) {
                    $event_color = "blue";
                }  elseif ($ticket_status == 3) {
                    $event_color = "grey";
                } else {
                    $event_color = "black";
                }

                echo "{ id: $event_id, title: $event_title, start: $event_start, extendedProps: { src: 'tickets' }, color: '$event_color', url: 'ticket.php?ticket_id=$event_id$client_url' },";
            }

            // Recurring Tickets
            $sql = mysqli_query($mysqli, "SELECT * FROM clients
                LEFT JOIN recurring_tickets ON client_id = recurring_ticket_client_id
                LEFT JOIN users ON recurring_ticket_assigned_to = user_id
                $client_query $access_permission_query"
            );
            while ($row = mysqli_fetch_assoc($sql)) {
                $event_id = intval($row['recurring_ticket_id']);
                $client_id = intval($row['client_id']);
                $username = $row['user_name'];
                $frequency = $row['recurring_ticket_frequency'];
                if (empty($username)) {
                    $username = "";
                } else {
                    //Limit to  characters and add ...
                    $username = "[". substr($row['user_name'], 0, 9) . "...]";
                }

                $event_title = json_encode("R Ticket ($frequency) - " . $row['recurring_ticket_subject'] . " " . $username);
                $event_start = json_encode($row['recurring_ticket_next_run']);

                echo "{ id: $event_id, title: $event_title, start: $event_start, extendedProps: { src: 'recurring' }, color: '$event_color', url: 'recurring_tickets.php?client_id=$client_id$client_url' },";
            }

            // Tickets Scheduled
            $sql = mysqli_query($mysqli, "SELECT * FROM clients
                LEFT JOIN tickets ON client_id = ticket_client_id
                LEFT JOIN ticket_statuses ON ticket_status = ticket_status_id
                LEFT JOIN users ON ticket_assigned_to = user_id
                $client_query $access_permission_query AND ticket_schedule IS NOT NULL"
            );
            while ($row = mysqli_fetch_assoc($sql)) {
                $event_id = intval($row['ticket_id']);
                $username = $row['user_name'];
                if (empty($username)) {
                    $username = "";
                } else {
                    $username = substr($row['user_name'], 0, 9) . "...";
                }

                // Use the assigned tech's personal color; fall back to red (past) / grey (future)
                if (!empty($row['user_color'])) {
                    $event_color = nullable_htmlentities($row['user_color']);
                } elseif (strtotime($row['ticket_schedule']) < time()) {
                    $event_color = "red";
                } else {
                    $event_color = "grey";
                }

                $ticket_status = strval($row['ticket_status_name']);
                $event_title = json_encode($row['ticket_prefix'] . $row['ticket_number'] . " scheduled - " . $row['ticket_subject'] . " [" . $username . "]{" . $ticket_status . "}");
                $event_start = json_encode($row['ticket_schedule']);
                $event_end   = $row['ticket_schedule_end'] ? json_encode($row['ticket_schedule_end']) : 'null';

                echo "{ id: $event_id, title: $event_title, start: $event_start, extendedProps: { src: 'scheduled' }, end: $event_end, color: '$event_color', url: 'ticket.php?ticket_id=$event_id$client_url' },";
            }

            // ticket_schedules table entries (new-style multi-schedule per ticket)
            $sql_ts = mysqli_query($mysqli, "SELECT ts.schedule_id, ts.schedule_start, ts.schedule_end,
                t.ticket_id, t.ticket_prefix, t.ticket_number, t.ticket_subject,
                st.ticket_status_name, u.user_name, u.user_color
            FROM clients
            LEFT JOIN tickets t ON t.ticket_client_id = clients.client_id
            LEFT JOIN ticket_schedules ts ON ts.schedule_ticket_id = t.ticket_id
            LEFT JOIN ticket_statuses st ON t.ticket_status = st.ticket_status_id
            LEFT JOIN users u ON u.user_id = ts.schedule_tech_id
            $client_query $access_permission_query AND ts.schedule_archived_at IS NULL");
            while ($row = mysqli_fetch_assoc($sql_ts)) {
                $event_id  = intval($row['ticket_id']) * 100000 + intval($row['schedule_id']);
                $tech_name = $row['user_name'] ? substr($row['user_name'], 0, 9) . '...' : '';
                if (!empty($row['user_color'])) {
                    $event_color = nullable_htmlentities($row['user_color']);
                } elseif (strtotime($row['schedule_start']) < time()) {
                    $event_color = 'red';
                } else {
                    $event_color = 'grey';
                }
                $tkt_status  = strval($row['ticket_status_name']);
                $event_title = json_encode($row['ticket_prefix'] . $row['ticket_number'] . ' scheduled - ' . $row['ticket_subject'] . ($tech_name ? ' [' . $tech_name . ']' : '') . '{' . $tkt_status . '}');
                $event_start = json_encode($row['schedule_start']);
                $event_end   = $row['schedule_end'] ? json_encode($row['schedule_end']) : 'null';
                $ticket_id_link = intval($row['ticket_id']);
                echo "{ id: $event_id, title: $event_title, start: $event_start, extendedProps: { src: 'scheduled' }, end: $event_end, color: '$event_color', url: 'ticket.php?ticket_id=$ticket_id_link$client_url' },";
            }

            // Vendors Added Created
            $sql = mysqli_query($mysqli, "SELECT * FROM clients LEFT JOIN vendors ON client_id = vendor_client_id $client_query $access_permission_query");
            while ($row = mysqli_fetch_assoc($sql)) {
                $event_id = intval($row['vendor_id']);
                $client_id = intval($row['client_id']);
                $event_title = json_encode("Vendor : '" . $row['vendor_name'] . "' created");
                $event_start = json_encode($row['vendor_created_at']);

                echo "{ id: $event_id, title: $event_title, start: $event_start, extendedProps: { src: 'vendors' }, color: 'brown', url: 'vendors.php?$client_url' },";
            }

            if (!isset($_GET['client_id'])) {
                //Clients Added
                $sql = mysqli_query($mysqli, "SELECT client_id, client_name, client_created_at FROM clients WHERE client_archived_at IS NULL $access_permission_query");   // review R17: client-scoped, no archived
                while ($row = mysqli_fetch_assoc($sql)) {
                    $event_id = intval($row['client_id']);
                    $event_title = json_encode("Client: '" . $row['client_name'] . "' created");
                    $event_start = json_encode($row['client_created_at']);

                    echo "{ id: $event_id, title: $event_title, start: $event_start, extendedProps: { src: 'clients' }, color: 'brown', url: 'client_overview.php?client_id=$event_id' },";
                }
            }
            ?>
        ],
        eventOrder: 'allDay,start,-duration,title',

        <?php
        // User preference for Calendar start day (Sunday/Monday)
        // Fetch User Dashboard Settings
        $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_config_calendar_first_day FROM user_settings WHERE user_id = $session_user_id"));
        $user_config_calendar_first_day = intval($row['user_config_calendar_first_day']);
        ?>
        firstDay: <?php echo $user_config_calendar_first_day ?>,
        });

        calendar.render();
        // Legend check boxes show/hide a calendar's events; the choice is remembered in this browser only.
        var hiddenKey = 'rivetmsp_calendar_hidden_' + <?= intval($session_user_id) ?>;
        var hidden = [];
        try { hidden = JSON.parse(localStorage.getItem(hiddenKey) || '[]') || []; } catch (e) { hidden = []; }
        function applyHidden() {
            calendar.getEvents().forEach(function (ev) {
                var src = ev.extendedProps && ev.extendedProps.src;
                if (!src) { return; }
                var off = hidden.indexOf(src) !== -1;
                var base = (ev.extendedProps && ev.extendedProps.baseDisplay) || 'auto';
                if ((ev.display === 'none') !== off) { ev.setProp('display', off ? 'none' : base); }
            });
        }
        document.querySelectorAll('.cal-legend__check').forEach(function (box) {
            box.checked = hidden.indexOf(box.dataset.src) === -1;
            box.addEventListener('change', function () {
                var i = hidden.indexOf(box.dataset.src);
                if (box.checked && i !== -1) { hidden.splice(i, 1); }
                if (!box.checked && i === -1) { hidden.push(box.dataset.src); }
                try { localStorage.setItem(hiddenKey, JSON.stringify(hidden)); } catch (e) { /* remembering is a convenience */ }
                applyHidden();
            });
        });
        applyHidden();
        // prev/next chevrons are decorative <span role=img> inside labelled buttons
        calendarEl.querySelectorAll('.fc-icon[role="img"]').forEach(function (i) { i.setAttribute('aria-hidden', 'true'); i.removeAttribute('role'); });
    });
</script>

<!-- Automatically set new event end date to 1 hr after start date -->
<script nonce="<?= htmlspecialchars($csp_nonce ?? '') ?>">
    // Function - called when user leaves field (onblur)
    function updateIncrementEndTime() {

        // Get the start date
        let start = document.getElementById("event_add_start").value;

        // Create a date object
        let new_end = new Date(start);

        // Get the time zone offset in minutes, convert it to milliseconds
        let offsetInMilliseconds = new_end.getTimezoneOffset() * 60 * 1000;

        // Adjust the date by the time zone offset before adding an hour
        new_end = new Date(new_end.getTime() - offsetInMilliseconds);

        // Set the end date to 1 hr in the future
        new_end.setHours(new_end.getHours() + 1);

        // Get the date back as a string, with the milliseconds trimmed off
        new_end = new_end.toISOString().replace(/.\d+Z$/g, "");

        // Update the end date field
        document.getElementById("event_add_end").value = new_end;
    }

    // Copy button for calendar sync URLs
    document.querySelectorAll('.copy-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var el = document.getElementById(this.getAttribute('data-target'));
            el.select();
            document.execCommand('copy');
            var orig = this.innerHTML;
            this.innerHTML = '<i class="fas fa-check"></i> Copied!';
            var b = this;
            setTimeout(function() { b.innerHTML = orig; }, 2000);
        });
    });
</script>
