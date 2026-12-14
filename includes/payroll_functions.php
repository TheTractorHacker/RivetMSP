<?php

/*
 * ITFlow - Payroll calculation engine (gross pay only, no tax withholding).
 *
 * Shared by admin/payroll_period.php (hours entry), admin/post/payroll_period.php
 * (Run Payroll) and admin/post/payroll_run.php (Recalculate/Finalize) so there is
 * one implementation of the actual math, not one per caller.
 *
 * Every payroll_run_line_items row is a SNAPSHOT taken at compute time (rate, pay
 * type, overtime rule, employee name) - later edits to payroll_pay_rates/settings/
 * users can never alter a run once it exists, draft or finalized. Finalizing just
 * additionally locks the period and blocks further recompute.
 */

/**
 * The company workweek anchor: null = legacy ('period': 7-day buckets restarting at every period start), or 0-6 (date('w'): 0 = Sunday ... 6 = Saturday) for a
 * FIXED company workweek. $value defaults to settings.config_payroll_workweek_start (the loaded global).
 */
function payrollWorkweekAnchor(?string $value = null): ?int {
    $value = strtolower(trim((string) ($value ?? ($GLOBALS['config_payroll_workweek_start'] ?? 'period'))));
    $days = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];
    return $days[$value] ?? null;
}

/**
 * Split a period into workweek buckets. Returns a list of ['start' => 'Y-m-d', 'end' => 'Y-m-d'].
 *
 * Legacy ($anchor null, the default): 7-day buckets anchored at the period's own start; the last bucket may be shorter (semimonthly), and every
 * bucket gets its own full overtime threshold - a 50-hour week that crosses the 15th/16th is paid with little or no overtime.
 *
 * Fixed workweek ($anchor = weekday, MSP-DS-39): buckets are the company's real 7-day workweeks (always whole weeks). A workweek belongs to the ONE period
 * that contains its START date, so consecutive periods (weekly, biweekly, semimonthly, monthly) tile the calendar without gaps or double counting and
 * overtime is judged on the whole week, whichever period it is paid in. The days of a period before its first anchor day belong to the week that began
 * in the previous period. Hours entries are keyed by the week's start date, so the same entry is never read by two periods.
 */
function payrollGetWeekBuckets(string $period_start, string $period_end, ?string $anchor = null): array {
    $buckets = [];
    $cursor = strtotime($period_start);
    $end_ts = strtotime($period_end);
    if ($cursor === false || $end_ts === false || $cursor > $end_ts) {
        return $buckets;
    }
    $anchor_day = payrollWorkweekAnchor($anchor);
    if ($anchor_day !== null) {
        while ((int) date('w', $cursor) !== $anchor_day) {
            $cursor = strtotime('+1 day', $cursor);
        }
        while ($cursor <= $end_ts) {
            $buckets[] = [
                'start' => date('Y-m-d', $cursor),
                'end'   => date('Y-m-d', strtotime('+6 days', $cursor)),
            ];
            $cursor = strtotime('+7 days', $cursor);
        }
        return $buckets;
    }
    while ($cursor <= $end_ts) {
        $bucket_end_ts = min(strtotime('+6 days', $cursor), $end_ts);
        $buckets[] = [
            'start' => date('Y-m-d', $cursor),
            'end'   => date('Y-m-d', $bucket_end_ts),
        ];
        $cursor = strtotime('+1 day', $bucket_end_ts);
    }
    return $buckets;
}

/**
 * Upsert one employee's hours for one workweek. $hours may exceed 24 (a workweek
 * total, not a single day) - MySQL TIME supports up to 838:59:59, so this is
 * never capped the way a single ticket-reply TIME entry's HH:MM:SS regex is.
 */
function payrollUpsertHoursEntry(mysqli $mysqli, int $user_id, string $week_start_date, int $hours, int $minutes): void {
    $hours = max(0, $hours);
    $minutes = max(0, min(59, $minutes));
    $time = sprintf('%02d:%02d:00', $hours, $minutes);
    $week_esc = mysqli_real_escape_string($mysqli, $week_start_date);
    mysqli_query(
        $mysqli,
        "INSERT INTO payroll_hours_entries
            (payroll_hours_entry_user_id, payroll_hours_entry_week_start_date, payroll_hours_entry_worked_time, payroll_hours_entry_source)
         VALUES
            ($user_id, '$week_esc', '$time', 'manual')
         ON DUPLICATE KEY UPDATE
            payroll_hours_entry_worked_time = VALUES(payroll_hours_entry_worked_time),
            payroll_hours_entry_source = 'manual'"
    );
}

/**
 * Compute one employee's gross-pay breakdown for one period. Reads current
 * payroll_hours_entries / payroll_employee_deductions / payroll_job_hours_entries
 * - callers persist the result as a snapshot, this function itself has no side
 * effects.
 */
function payrollComputeEmployeeLineItem(mysqli $mysqli, array $employee, int $period_id, string $period_start, string $period_end, float $overtime_threshold, float $overtime_multiplier, ?string $workweek_anchor = null): array {
    $user_id   = intval($employee['user_id']);
    $pay_type  = $employee['payroll_pay_rate_type'] === 'salary' ? 'salary' : 'hourly';
    $rate      = round(floatval($employee['payroll_pay_rate_amount']), 2);

    $regular_hours  = 0.0;
    $overtime_hours = 0.0;
    $regular_pay    = 0.0;
    $overtime_pay   = 0.0;

    if ($pay_type === 'salary') {
        // Flat amount per period - no proration for partial periods (v1 limitation).
        $gross_pay = $rate;
    } else {
        foreach (payrollGetWeekBuckets($period_start, $period_end, $workweek_anchor) as $bucket) {
            $row = mysqli_fetch_assoc(mysqli_query(
                $mysqli,
                "SELECT payroll_hours_entry_worked_time FROM payroll_hours_entries
                 WHERE payroll_hours_entry_user_id = $user_id AND payroll_hours_entry_week_start_date = '{$bucket['start']}'
                 LIMIT 1"
            ));
            $worked_time = $row['payroll_hours_entry_worked_time'] ?? '00:00:00';
            $parts = array_map('intval', explode(':', $worked_time));
            $h = $parts[0] ?? 0;
            $m = $parts[1] ?? 0;
            $s = $parts[2] ?? 0;
            $hours_decimal = $h + ($m / 60) + ($s / 3600);

            $regular_bucket  = min($hours_decimal, $overtime_threshold);
            $overtime_bucket = max(0, $hours_decimal - $overtime_threshold);
            $regular_hours  += $regular_bucket;
            $overtime_hours += $overtime_bucket;
        }
        $regular_pay  = round($regular_hours * $rate, 2);
        $overtime_pay = round($overtime_hours * $rate * $overtime_multiplier, 2);
        $gross_pay    = round($regular_pay + $overtime_pay, 2);
    }

    // Per-job pay-rate overrides: hours logged against a specific ticket at a
    // one-off rate, kept separate from the weekly overtime bucket entirely -
    // always paid flat as hours x that job's rate, on top of the regular/
    // overtime/salary pay above. Applies regardless of pay_type (a salaried
    // employee can still pick up occasional job-rate work).
    $jobs = [];
    $job_hours_total = 0.0;
    $job_pay_total = 0.0;
    $job_sql = mysqli_query(
        $mysqli,
        "SELECT j.payroll_job_hours_entry_id, j.payroll_job_hours_entry_ticket_id, j.payroll_job_hours_entry_worked_time, j.payroll_job_hours_entry_rate,
                t.ticket_prefix, t.ticket_number, t.ticket_subject
         FROM payroll_job_hours_entries j
         LEFT JOIN tickets t ON t.ticket_id = j.payroll_job_hours_entry_ticket_id
         WHERE j.payroll_job_hours_entry_period_id = $period_id AND j.payroll_job_hours_entry_user_id = $user_id"
    );
    while ($jrow = mysqli_fetch_assoc($job_sql)) {
        $jparts = array_map('intval', explode(':', $jrow['payroll_job_hours_entry_worked_time']));
        $jh = $jparts[0] ?? 0;
        $jm = $jparts[1] ?? 0;
        $js = $jparts[2] ?? 0;
        $j_hours_decimal = round($jh + ($jm / 60) + ($js / 3600), 2);
        $j_rate = round(floatval($jrow['payroll_job_hours_entry_rate']), 2);
        $j_pay  = round($j_hours_decimal * $j_rate, 2);

        $ticket_label = $jrow['ticket_subject'] !== null
            ? trim((string) $jrow['ticket_prefix'] . $jrow['ticket_number'] . ' - ' . $jrow['ticket_subject'])
            : 'Ticket #' . intval($jrow['payroll_job_hours_entry_ticket_id']) . ' (deleted)';

        $jobs[] = [
            'ticket_id'    => intval($jrow['payroll_job_hours_entry_ticket_id']),
            'ticket_label' => $ticket_label,
            'hours'        => $j_hours_decimal,
            'rate'         => $j_rate,
            'pay'          => $j_pay,
        ];
        $job_hours_total += $j_hours_decimal;
        $job_pay_total   += $j_pay;
    }
    $job_hours_total = round($job_hours_total, 2);
    $job_pay_total   = round($job_pay_total, 2);
    $gross_pay = round($gross_pay + $job_pay_total, 2);

    $deductions = [];
    $total_deductions = 0.0;
    $ded_sql = mysqli_query(
        $mysqli,
        "SELECT ed.payroll_employee_deduction_amount, c.payroll_deduction_category_id, c.payroll_deduction_category_name
         FROM payroll_employee_deductions ed
         JOIN payroll_deduction_categories c ON c.payroll_deduction_category_id = ed.payroll_employee_deduction_category_id
         WHERE ed.payroll_employee_deduction_user_id = $user_id AND ed.payroll_employee_deduction_archived_at IS NULL"
    );
    while ($drow = mysqli_fetch_assoc($ded_sql)) {
        $amount = round(floatval($drow['payroll_employee_deduction_amount']), 2);
        $deductions[] = [
            'category_id'   => intval($drow['payroll_deduction_category_id']),
            'category_name' => (string) $drow['payroll_deduction_category_name'],
            'amount'        => $amount,
        ];
        $total_deductions += $amount;
    }
    $total_deductions = round($total_deductions, 2);
    $net_pay = round($gross_pay - $total_deductions, 2);

    return [
        'user_id'           => $user_id,
        'employee_name'     => (string) $employee['user_name'],
        'pay_type'          => $pay_type,
        'rate'              => $rate,
        'regular_hours'     => round($regular_hours, 2),
        'overtime_hours'    => round($overtime_hours, 2),
        'regular_pay'       => $regular_pay,
        'overtime_pay'      => $overtime_pay,
        'job_hours'         => $job_hours_total,
        'job_pay'           => $job_pay_total,
        'jobs'              => $jobs,
        'gross_pay'         => $gross_pay,
        'total_deductions'  => $total_deductions,
        'net_pay'           => $net_pay,
        'deductions'        => $deductions,
    ];
}

/**
 * (Re)compute every enrolled employee's line item for a run, deleting whatever
 * line items currently exist for it first. Used both by the initial "Run
 * Payroll" and by "Recalculate" (draft runs only - callers must check status).
 */
function payrollComputeRunLineItems(mysqli $mysqli, int $run_id, int $period_id, string $currency_code): void {
    $period = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM payroll_periods WHERE payroll_period_id = $period_id LIMIT 1"));
    if (!$period) {
        return;
    }
    $settings = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM settings WHERE company_id = 1 LIMIT 1"));
    $workweek_anchor = (string) ($settings['config_payroll_workweek_start'] ?? 'period');
    $overtime_threshold  = floatval($settings['config_payroll_overtime_threshold_hours'] ?? 40);
    $overtime_multiplier = floatval($settings['config_payroll_overtime_multiplier'] ?? 1.5);
    $currency_esc = mysqli_real_escape_string($mysqli, $currency_code);

    // Wipe existing line items (+ their itemized deductions) for a clean recompute.
    $existing_ids = [];
    $eres = mysqli_query($mysqli, "SELECT payroll_run_line_item_id FROM payroll_run_line_items WHERE payroll_run_line_item_run_id = $run_id");
    while ($r = mysqli_fetch_assoc($eres)) {
        $existing_ids[] = intval($r['payroll_run_line_item_id']);
    }
    if (!empty($existing_ids)) {
        mysqli_query($mysqli, "DELETE FROM payroll_run_line_item_deductions WHERE payroll_run_line_item_deduction_line_item_id IN (" . implode(',', $existing_ids) . ")");
        mysqli_query($mysqli, "DELETE FROM payroll_run_line_item_jobs WHERE payroll_run_line_item_job_line_item_id IN (" . implode(',', $existing_ids) . ")");
    }
    mysqli_query($mysqli, "DELETE FROM payroll_run_line_items WHERE payroll_run_line_item_run_id = $run_id");

    $employees_sql = mysqli_query(
        $mysqli,
        "SELECT u.user_id, u.user_name, r.payroll_pay_rate_type, r.payroll_pay_rate_amount
         FROM users u
         JOIN payroll_pay_rates r ON r.payroll_pay_rate_user_id = u.user_id AND r.payroll_pay_rate_archived_at IS NULL
         WHERE u.user_type = 1 AND u.user_archived_at IS NULL
         ORDER BY u.user_name ASC"
    );

    $total_gross = 0.0;
    $total_deductions_sum = 0.0;
    $total_net = 0.0;

    while ($emp = mysqli_fetch_assoc($employees_sql)) {
        $calc = payrollComputeEmployeeLineItem($mysqli, $emp, $period_id, $period['payroll_period_start_date'], $period['payroll_period_end_date'], $overtime_threshold, $overtime_multiplier, $workweek_anchor);

        $name_esc = mysqli_real_escape_string($mysqli, $calc['employee_name']);
        $pay_type_esc = $calc['pay_type'];

        mysqli_query(
            $mysqli,
            "INSERT INTO payroll_run_line_items SET
                payroll_run_line_item_run_id = $run_id,
                payroll_run_line_item_user_id = {$calc['user_id']},
                payroll_run_line_item_employee_name_snapshot = '$name_esc',
                payroll_run_line_item_pay_type_snapshot = '$pay_type_esc',
                payroll_run_line_item_rate_snapshot = {$calc['rate']},
                payroll_run_line_item_overtime_threshold_snapshot = $overtime_threshold,
                payroll_run_line_item_overtime_multiplier_snapshot = $overtime_multiplier,
                payroll_run_line_item_regular_hours = {$calc['regular_hours']},
                payroll_run_line_item_overtime_hours = {$calc['overtime_hours']},
                payroll_run_line_item_regular_pay = {$calc['regular_pay']},
                payroll_run_line_item_overtime_pay = {$calc['overtime_pay']},
                payroll_run_line_item_job_hours = {$calc['job_hours']},
                payroll_run_line_item_job_pay = {$calc['job_pay']},
                payroll_run_line_item_gross_pay = {$calc['gross_pay']},
                payroll_run_line_item_total_deductions = {$calc['total_deductions']},
                payroll_run_line_item_net_pay = {$calc['net_pay']},
                payroll_run_line_item_currency_code = '$currency_esc'"
        );
        $line_item_id = mysqli_insert_id($mysqli);

        foreach ($calc['jobs'] as $job) {
            $ticket_label_esc = mysqli_real_escape_string($mysqli, $job['ticket_label']);
            $ticket_id_sql = $job['ticket_id'] > 0 ? $job['ticket_id'] : 'NULL';
            mysqli_query(
                $mysqli,
                "INSERT INTO payroll_run_line_item_jobs SET
                    payroll_run_line_item_job_line_item_id = $line_item_id,
                    payroll_run_line_item_job_ticket_id = $ticket_id_sql,
                    payroll_run_line_item_job_ticket_label_snapshot = '$ticket_label_esc',
                    payroll_run_line_item_job_hours = {$job['hours']},
                    payroll_run_line_item_job_rate = {$job['rate']},
                    payroll_run_line_item_job_pay = {$job['pay']}"
            );
        }

        foreach ($calc['deductions'] as $ded) {
            $cat_name_esc = mysqli_real_escape_string($mysqli, $ded['category_name']);
            mysqli_query(
                $mysqli,
                "INSERT INTO payroll_run_line_item_deductions SET
                    payroll_run_line_item_deduction_line_item_id = $line_item_id,
                    payroll_run_line_item_deduction_category_id = {$ded['category_id']},
                    payroll_run_line_item_deduction_category_name_snapshot = '$cat_name_esc',
                    payroll_run_line_item_deduction_amount = {$ded['amount']}"
            );
        }

        $total_gross += $calc['gross_pay'];
        $total_deductions_sum += $calc['total_deductions'];
        $total_net += $calc['net_pay'];
    }

    $total_gross = round($total_gross, 2);
    $total_deductions_sum = round($total_deductions_sum, 2);
    $total_net = round($total_net, 2);

    mysqli_query($mysqli, "UPDATE payroll_runs SET payroll_run_total_gross = $total_gross, payroll_run_total_deductions = $total_deductions_sum, payroll_run_total_net = $total_net WHERE payroll_run_id = $run_id");
}

/**
 * Create a new draft run for a period and compute its line items. Caller must
 * have already checked no non-archived run exists for this period.
 */
function payrollCreateRun(mysqli $mysqli, int $period_id, int $created_by_user_id, string $currency_code): int {
    $currency_esc = mysqli_real_escape_string($mysqli, $currency_code);
    try {
        $inserted = mysqli_query($mysqli, "INSERT INTO payroll_runs SET payroll_run_period_id = $period_id, payroll_run_status = 'draft', payroll_run_created_by = $created_by_user_id, payroll_run_currency_code = '$currency_esc'");
    } catch (\mysqli_sql_exception $e) {
        $inserted = false;
    }
    if (!$inserted) {
        // MSP-DS-39: UNIQUE(live run per period) refused a second run (double submit / concurrent request): hand back the existing one, create nothing
        $existing = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payroll_run_id FROM payroll_runs WHERE payroll_run_period_id = $period_id AND payroll_run_archived_at IS NULL LIMIT 1"));
        return $existing ? intval($existing['payroll_run_id']) : 0;
    }
    $run_id = mysqli_insert_id($mysqli);
    payrollComputeRunLineItems($mysqli, $run_id, $period_id, $currency_code);
    return $run_id;
}

/**
 * Finalize a draft run: locks the run (no more Recalculate/Edit Hours) and its
 * parent period. No-ops if already finalized or not found - callers that need
 * to distinguish "already finalized" for a user-facing message should check
 * payroll_run_status themselves before calling this.
 */
function payrollFinalizeRun(mysqli $mysqli, int $run_id, int $finalized_by_user_id): bool {
    $run = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM payroll_runs WHERE payroll_run_id = $run_id LIMIT 1"));
    if (!$run || $run['payroll_run_status'] === 'finalized') {
        return false;
    }
    // MSP-DS-39: the draft -> finalized flip is one conditional UPDATE, so two concurrent finalizes (or a finalize racing an edit) cannot both win
    mysqli_query($mysqli, "UPDATE payroll_runs SET payroll_run_status = 'finalized', payroll_run_finalized_at = NOW(), payroll_run_finalized_by = $finalized_by_user_id WHERE payroll_run_id = $run_id AND payroll_run_status = 'draft'");
    if (mysqli_affected_rows($mysqli) < 1) {
        return false;
    }
    mysqli_query($mysqli, "UPDATE payroll_periods SET payroll_period_status = 'locked' WHERE payroll_period_id = " . intval($run['payroll_run_period_id']));
    return true;
}

/**
 * Re-review M3-9: how a duplicate payroll run / period is resolved (the 2.6.139 database update refuses until none is left).
 * Rows are never deleted: "archive" sets *_archived_at and the reason is written to the audit log.
 *
 * Would archiving $run_id be allowed? Returns ['ok' => bool, 'reason' => why not, 'finalized' => bool, 'period_id' => int].
 * A run may be archived only while ANOTHER live run exists in the same period (a period's only run is never archived this way), and a FINALIZED run only
 * while another live FINALIZED run exists there, so a finalized pay record is never the one that disappears from view.
 */
function payrollRunArchiveCheck(mysqli $mysqli, int $run_id, bool $lock = false): array {
    $lk = $lock ? ' FOR UPDATE' : '';   // M4-2: the archive itself re-checks INSIDE its transaction with the rows locked
    $run = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payroll_run_id, payroll_run_period_id, payroll_run_status FROM payroll_runs WHERE payroll_run_id = $run_id AND payroll_run_archived_at IS NULL LIMIT 1$lk"));
    if (!$run) {
        return ['ok' => false, 'reason' => 'Payroll run not found.', 'finalized' => false, 'period_id' => 0];
    }
    $pid = (int) $run['payroll_run_period_id'];
    $fin = $run['payroll_run_status'] === 'finalized';
    $where = $fin ? " AND payroll_run_status = 'finalized'" : '';
    $others = (int) mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM payroll_runs WHERE payroll_run_period_id = $pid AND payroll_run_id <> $run_id AND payroll_run_archived_at IS NULL$where$lk"))[0];
    if ($others < 1) {
        return ['ok' => false, 'finalized' => $fin, 'period_id' => $pid, 'reason' => $fin
            ? 'This is the only finalized run of its pay period, so it is not a duplicate and cannot be archived here.'
            : 'This is the only run of its pay period, so it is not a duplicate and cannot be archived here.'];
    }
    return ['ok' => true, 'reason' => '', 'finalized' => $fin, 'period_id' => $pid];
}

/**
 * Archive one duplicate run (see payrollRunArchiveCheck). $reason is required. Returns [bool ok, string message]. Never deletes.
 * M4-2: the check and the UPDATE run in ONE transaction with the period row and its runs locked (SELECT ... FOR UPDATE), so two concurrent archives of the two
 * finalized copies serialize: the second sees the first one gone and is refused instead of both being hidden. $reauthed = the caller already verified the admin's password.
 */
function payrollArchiveDuplicateRun(mysqli $mysqli, int $run_id, int $actor_user_id, string $reason, bool $reauthed = true): array {
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) {
        return [false, 'Enter a reason (at least 5 characters) - it is written to the audit log.'];
    }
    $pre = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payroll_run_period_id FROM payroll_runs WHERE payroll_run_id = $run_id AND payroll_run_archived_at IS NULL LIMIT 1"));
    if (!$pre) {
        return [false, 'Payroll run not found.'];
    }
    $pid = (int) $pre['payroll_run_period_id'];
    try {
        $mysqli->begin_transaction();
        // lock order everywhere: period rows (ascending id), then their runs (ascending id)
        mysqli_query($mysqli, "SELECT payroll_period_id FROM payroll_periods WHERE payroll_period_id = $pid FOR UPDATE");
        mysqli_query($mysqli, "SELECT payroll_run_id FROM payroll_runs WHERE payroll_run_period_id = $pid ORDER BY payroll_run_id FOR UPDATE");
        $chk = payrollRunArchiveCheck($mysqli, $run_id, true);
        if (!$chk['ok']) {
            $mysqli->rollback();
            return [false, $chk['reason']];
        }
        if ($chk['finalized'] && !$reauthed) {
            $mysqli->rollback();
            return [false, 'Archiving a finalized payroll run needs your current password.'];
        }
        mysqli_query($mysqli, "UPDATE payroll_runs SET payroll_run_archived_at = NOW() WHERE payroll_run_id = $run_id AND payroll_run_archived_at IS NULL");
        if (mysqli_affected_rows($mysqli) < 1) {
            $mysqli->rollback();
            return [false, 'Payroll run not found.'];
        }
        $state = $chk['finalized'] ? 'finalized' : 'draft';
        $desc = mb_substr("MSP-DS-39: user #$actor_user_id archived duplicate $state payroll run #$run_id of period #{$chk['period_id']} (not deleted). Reason: $reason", 0, 1000, 'UTF-8');
        $d = mysqli_real_escape_string($mysqli, $desc);
        mysqli_query($mysqli, "INSERT INTO `logs` SET log_type = 'Payroll', log_action = 'Archive', log_description = '$d', log_user_id = $actor_user_id, log_entity_id = $run_id");
        $mysqli->commit();
        // MSP-MONEY-2: the archive is a payroll event: it also goes to the hash-chained audit trail (after the commit, never inside the transaction)
        if (class_exists(\RivetMSP\Core\CoreBridge::class)) { \RivetMSP\Core\CoreBridge::recordAction('Payroll', 'Archive', $desc, intval($actor_user_id), intval($run_id)); }
    } catch (Throwable $e) {
        try { $mysqli->rollback(); } catch (Throwable $e2) { }
        return [false, 'The archive could not be completed (the database was busy). Nothing was changed - try again.'];
    }
    return [true, "Duplicate $state payroll run #$run_id archived (it is kept, not deleted)."];
}

/** May this pay period be archived as an empty duplicate? Needs: live, no live run, and another live period with the same dates. */
function payrollPeriodArchiveCheck(mysqli $mysqli, int $period_id, bool $lock = false): array {
    $lk = $lock ? ' FOR UPDATE' : '';
    $p = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payroll_period_start_date AS sd, payroll_period_end_date AS ed FROM payroll_periods WHERE payroll_period_id = $period_id AND payroll_period_archived_at IS NULL LIMIT 1$lk"));
    if (!$p) {
        return ['ok' => false, 'reason' => 'Pay period not found.'];
    }
    $runs = (int) mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM payroll_runs WHERE payroll_run_period_id = $period_id AND payroll_run_archived_at IS NULL$lk"))[0];
    if ($runs > 0) {
        return ['ok' => false, 'reason' => 'This pay period still has a payroll run. Archive its duplicate run first (open the run), then archive the empty period.'];
    }
    $sd = mysqli_real_escape_string($mysqli, $p['sd']);
    $ed = mysqli_real_escape_string($mysqli, $p['ed']);
    $dups = (int) mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM payroll_periods WHERE payroll_period_id <> $period_id AND payroll_period_archived_at IS NULL AND payroll_period_start_date = '$sd' AND payroll_period_end_date = '$ed'$lk"))[0];
    if ($dups < 1) {
        return ['ok' => false, 'reason' => 'No other pay period has these dates, so this one is not a duplicate and cannot be archived here.'];
    }
    return ['ok' => true, 'reason' => ''];
}

/**
 * M4-2: lock every live pay period with the same dates as $period_id (ascending id) and then all their runs (ascending id), inside the caller's transaction.
 * Returns false when the period is not live. Same lock order as payrollArchiveDuplicateRun (periods, then runs), so the two cannot deadlock each other.
 */
function payrollLockPeriodGroup(mysqli $mysqli, int $period_id): bool {
    $p = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payroll_period_start_date AS sd, payroll_period_end_date AS ed FROM payroll_periods WHERE payroll_period_id = $period_id AND payroll_period_archived_at IS NULL LIMIT 1"));
    if (!$p) {
        return false;
    }
    $sd = mysqli_real_escape_string($mysqli, $p['sd']);
    $ed = mysqli_real_escape_string($mysqli, $p['ed']);
    $ids = [];
    $r = mysqli_query($mysqli, "SELECT payroll_period_id FROM payroll_periods WHERE payroll_period_start_date = '$sd' AND payroll_period_end_date = '$ed' ORDER BY payroll_period_id FOR UPDATE");
    while ($r && ($x = mysqli_fetch_row($r))) {
        $ids[] = (int) $x[0];
    }
    if ($ids) {
        mysqli_query($mysqli, "SELECT payroll_run_id FROM payroll_runs WHERE payroll_run_period_id IN (" . implode(',', $ids) . ") ORDER BY payroll_run_id FOR UPDATE");
    }
    return true;
}

/** Archive one empty duplicate pay period. $reason is required. Returns [bool ok, string message]. Never deletes. Check + UPDATE are one locked transaction (M4-2). */
function payrollArchiveDuplicatePeriod(mysqli $mysqli, int $period_id, int $actor_user_id, string $reason): array {
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) {
        return [false, 'Enter a reason (at least 5 characters) - it is written to the audit log.'];
    }
    try {
        $mysqli->begin_transaction();
        if (!payrollLockPeriodGroup($mysqli, $period_id)) {
            $mysqli->rollback();
            return [false, 'Pay period not found.'];
        }
        $chk = payrollPeriodArchiveCheck($mysqli, $period_id, true);
        if (!$chk['ok']) {
            $mysqli->rollback();
            return [false, $chk['reason']];
        }
        mysqli_query($mysqli, "UPDATE payroll_periods SET payroll_period_archived_at = NOW() WHERE payroll_period_id = $period_id AND payroll_period_archived_at IS NULL");
        if (mysqli_affected_rows($mysqli) < 1) {
            $mysqli->rollback();
            return [false, 'Pay period not found.'];
        }
        $desc = mb_substr("MSP-DS-39: user #$actor_user_id archived empty duplicate pay period #$period_id (not deleted). Reason: $reason", 0, 1000, 'UTF-8');
        $d = mysqli_real_escape_string($mysqli, $desc);
        mysqli_query($mysqli, "INSERT INTO `logs` SET log_type = 'Payroll', log_action = 'Archive', log_description = '$d', log_user_id = $actor_user_id, log_entity_id = $period_id");
        $mysqli->commit();
        // MSP-MONEY-2: the archive is a payroll event: it also goes to the hash-chained audit trail (after the commit, never inside the transaction)
        if (class_exists(\RivetMSP\Core\CoreBridge::class)) { \RivetMSP\Core\CoreBridge::recordAction('Payroll', 'Archive', $desc, intval($actor_user_id), intval($period_id)); }
    } catch (Throwable $e) {
        try { $mysqli->rollback(); } catch (Throwable $e2) { }
        return [false, 'The archive could not be completed (the database was busy). Nothing was changed - try again.'];
    }
    return [true, "Duplicate pay period #$period_id archived (it is kept, not deleted)."];
}

/**
 * M4-2 (MSP-DS-39): may this pay period be archived TOGETHER with its live run(s)? This is the way out when two live periods have the same dates and each holds
 * one live run (neither run is "a duplicate within its period" and neither period is empty). Needs: the period is live, ANOTHER live period has the same dates AND
 * holds a live run, and - if this period holds a FINALIZED run - a kept same-date period still holds a finalized run (finalized pay is never the only record lost).
 * Returns ['ok', 'reason', 'finalized' => bool, 'run_ids' => int[]].
 */
function payrollPeriodWithRunsArchiveCheck(mysqli $mysqli, int $period_id, bool $lock = false): array {
    $lk = $lock ? ' FOR UPDATE' : '';
    $no = fn (string $why, bool $fin = false, array $ids = []) => ['ok' => false, 'reason' => $why, 'finalized' => $fin, 'run_ids' => $ids];
    $p = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payroll_period_start_date AS sd, payroll_period_end_date AS ed FROM payroll_periods WHERE payroll_period_id = $period_id AND payroll_period_archived_at IS NULL LIMIT 1$lk"));
    if (!$p) {
        return $no('Pay period not found.');
    }
    $ids = [];
    $fin = false;
    $r = mysqli_query($mysqli, "SELECT payroll_run_id, payroll_run_status FROM payroll_runs WHERE payroll_run_period_id = $period_id AND payroll_run_archived_at IS NULL ORDER BY payroll_run_id$lk");
    while ($r && ($x = mysqli_fetch_assoc($r))) {
        $ids[] = (int) $x['payroll_run_id'];
        $fin = $fin || $x['payroll_run_status'] === 'finalized';
    }
    if (!$ids) {
        return $no('This pay period has no payroll run - use "Archive this duplicate period" instead.');
    }
    $sd = mysqli_real_escape_string($mysqli, $p['sd']);
    $ed = mysqli_real_escape_string($mysqli, $p['ed']);
    $base = "FROM payroll_runs r JOIN payroll_periods q ON q.payroll_period_id = r.payroll_run_period_id
        WHERE q.payroll_period_id <> $period_id AND q.payroll_period_archived_at IS NULL AND q.payroll_period_start_date = '$sd' AND q.payroll_period_end_date = '$ed' AND r.payroll_run_archived_at IS NULL";
    $kept_runs = (int) mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) $base$lk"))[0];
    if ($kept_runs < 1) {
        return $no('No other pay period with these dates holds a payroll run, so this one is not a duplicate and cannot be archived here.', $fin, $ids);
    }
    if ($fin) {
        $kept_fin = (int) mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) $base AND r.payroll_run_status = 'finalized'$lk"))[0];
        if ($kept_fin < 1) {
            return $no('This period holds a finalized payroll run and the other period with these dates has none, so archiving it would hide the only finalized pay record. Not allowed.', true, $ids);
        }
    }
    return ['ok' => true, 'reason' => '', 'finalized' => $fin, 'run_ids' => $ids];
}

/**
 * M4-2: archive a duplicate pay period TOGETHER with its live run(s), in one transaction (the runs get the archive stamp too). Never deletes; logged with reason.
 * $reauthed = the caller verified the admin's password (required when the period holds a finalized run). Check + UPDATEs run with the same-date periods and their
 * runs locked, so two concurrent archives cannot hide both finalized copies. Returns [bool ok, string message].
 */
function payrollArchiveDuplicatePeriodWithRuns(mysqli $mysqli, int $period_id, int $actor_user_id, string $reason, bool $reauthed = false): array {
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) {
        return [false, 'Enter a reason (at least 5 characters) - it is written to the audit log.'];
    }
    try {
        $mysqli->begin_transaction();
        if (!payrollLockPeriodGroup($mysqli, $period_id)) {
            $mysqli->rollback();
            return [false, 'Pay period not found.'];
        }
        $chk = payrollPeriodWithRunsArchiveCheck($mysqli, $period_id, true);
        if (!$chk['ok']) {
            $mysqli->rollback();
            return [false, $chk['reason']];
        }
        if ($chk['finalized'] && !$reauthed) {
            $mysqli->rollback();
            return [false, 'Archiving a pay period with a finalized payroll run needs your current password.'];
        }
        mysqli_query($mysqli, "UPDATE payroll_runs SET payroll_run_archived_at = NOW() WHERE payroll_run_period_id = $period_id AND payroll_run_archived_at IS NULL");
        $n_runs = mysqli_affected_rows($mysqli);
        mysqli_query($mysqli, "UPDATE payroll_periods SET payroll_period_archived_at = NOW() WHERE payroll_period_id = $period_id AND payroll_period_archived_at IS NULL");
        if ($n_runs < 1 || mysqli_affected_rows($mysqli) < 1) {
            $mysqli->rollback();
            return [false, 'Pay period not found.'];
        }
        $state = $chk['finalized'] ? 'finalized' : 'draft';
        $desc = mb_substr("MSP-DS-39: user #$actor_user_id archived duplicate pay period #$period_id with its $state payroll run(s) #" . implode(', #', $chk['run_ids']) . " (not deleted). Reason: $reason", 0, 1000, 'UTF-8');
        $d = mysqli_real_escape_string($mysqli, $desc);
        mysqli_query($mysqli, "INSERT INTO `logs` SET log_type = 'Payroll', log_action = 'Archive', log_description = '$d', log_user_id = $actor_user_id, log_entity_id = $period_id");
        $mysqli->commit();
        // MSP-MONEY-2: the archive is a payroll event: it also goes to the hash-chained audit trail (after the commit, never inside the transaction)
        if (class_exists(\RivetMSP\Core\CoreBridge::class)) { \RivetMSP\Core\CoreBridge::recordAction('Payroll', 'Archive', $desc, intval($actor_user_id), intval($period_id)); }
    } catch (Throwable $e) {
        try { $mysqli->rollback(); } catch (Throwable $e2) { }
        return [false, 'The archive could not be completed (the database was busy). Nothing was changed - try again.'];
    }
    return [true, "Duplicate pay period #$period_id archived together with its payroll run(s) (kept, not deleted)."];
}
