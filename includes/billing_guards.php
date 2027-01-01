<?php

/*
 * Pure (database-free) billing state and money guards shared by the invoice, quote and payment handlers.
 * Kept free of globals so tests/billing_guards.php can exercise it without a database.
 */

/**
 * Convert a money value to integer cents so comparisons never rely on float ==.
 */
function moneyToCents($value): int
{
    $f = ((float) $value) * 100;
    // R2 MONEY: (int) of an out-of-range float wraps modulo 2^64 on PHP 8.5 (a huge amount became a small positive one). Clamp instead.
    if (!is_finite($f)) {
        return 0;
    }
    if ($f >= 9.0e18) {
        return PHP_INT_MAX;
    }
    if ($f <= -9.0e18) {
        return PHP_INT_MIN;
    }
    return (int) round($f);
}

/** Largest accepted amount: 11 integer digits plus cents = 13 significant digits, so the float survives being interpolated into SQL (PHP prints floats with precision=14; R3 made this 99,999,999,999.99, the DECIMAL(15,2) column holds more). */
const MONEY_MAX_AMOUNT = 99999999999.99;

/**
 * Parse a posted payment amount. Returns the amount rounded to cents, or null when it is not a
 * finite number greater than zero.
 */
function parsePositiveMoney($raw): ?float
{
    if (!is_numeric($raw)) {
        return null;
    }
    $value = (float) $raw;
    if (!is_finite($value)) {
        return null;
    }
    if (abs($value) > MONEY_MAX_AMOUNT) {
        return null;
    }
    $cents = moneyToCents($value);
    if ($cents <= 0) {
        return null;
    }
    return $cents / 100;
}

/**
 * Invoice states that can still receive a payment.
 */
function invoiceStatusAcceptsPayment($status): bool
{
    return in_array((string) $status, ['Sent', 'Viewed', 'Partial', 'Overdue'], true);
}

/**
 * A Paid invoice is a closed financial record: no item edits, status changes, cancel or delete.
 */
function invoiceStatusIsLocked($status): bool
{
    return (string) $status === 'Paid';
}

/**
 * Status an invoice should have after a payment, comparing in cents (never float ==).
 * Returns 'Paid' when nothing is left, 'Partial' otherwise.
 */
function invoiceStatusAfterPayment($invoice_amount, $total_paid): string
{
    return moneyToCents($invoice_amount) - moneyToCents($total_paid) <= 0 ? 'Paid' : 'Partial';
}

/**
 * MSP-INJ-26(a): the amount to charge is what is STILL OWED (invoice total minus payments already recorded), never the full invoice total. A Partial invoice that was
 * set back to Sent used to be charged in full. Rounded to cents; zero or less means there is nothing to charge.
 */
function invoiceBalanceDue($mysqli, $invoice_id, $invoice_amount): float
{
    $invoice_id = intval($invoice_id);
    $paid = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COALESCE(SUM(payment_amount), 0) FROM payments WHERE payment_invoice_id = $invoice_id"))[0] ?? 0;

    // whole cents, so rounding can never leave 0.01 behind or ask for 0.01 too much
    return (moneyToCents($invoice_amount) - moneyToCents($paid)) / 100;
}

/**
 * Whether a payment of $amount fits within the remaining balance (cents comparison).
 */
function paymentFitsBalance($amount, $balance): bool
{
    return moneyToCents($amount) <= moneyToCents($balance);
}

/**
 * A quote may only be accepted or declined from Sent/Viewed, and not after it expired.
 * $expire is the quote_expire date string (may be empty); $now is a unix timestamp.
 */
function quoteCanBeAnswered($status, $expire, ?int $now = null): bool
{
    if (!in_array((string) $status, ['Sent', 'Viewed'], true)) {
        return false;
    }
    $now = $now ?? time();
    $expire = trim((string) $expire);
    if ($expire !== '' && strpos($expire, '0000-00-00') !== 0) {
        $ts = strtotime($expire . ' 23:59:59');
        if ($ts !== false && $ts < $now) {
            return false;
        }
    }
    return true;
}

/**
 * A quote may only be turned into an invoice once the client (or an agent) accepted it.
 * Re-invoicing an already Invoiced quote is refused.
 */
/**
 * MSP-DS-57: a quote's items, discount and dates are editable only while the client has not answered it. Accepted, Declined and
 * Invoiced quotes are read-only (the invoice must match what the client accepted).
 */
function quoteContentEditable($status): bool
{
    return !in_array((string) $status, ['Accepted', 'Declined', 'Invoiced'], true);
}

function quoteCanBeInvoiced($status): bool
{
    return (string) $status === 'Accepted';
}

/**
 * Idempotency key for creating a Stripe PaymentIntent: the same invoice, amount and saved method
 * within the same minute map to one key, so a double-click or parallel POST cannot charge twice.
 * (The minute bucket keeps a genuine retry after a decline possible.)
 */
function stripeChargeIdempotencyKey($invoice_id, $amount, $saved_method_id, ?int $now = null): string
{
    $now = $now ?? time();
    return 'rivetmsp-inv' . intval($invoice_id) . '-' . moneyToCents($amount) . '-pm' . intval($saved_method_id) . '-' . intval(floor($now / 60));
}

/**
 * R2 MONEY: start a money transaction at READ COMMITTED. REPEATABLE READ fixes its snapshot at the first plain SELECT, which in these handlers comes BEFORE the product /
 * invoice lock wait ends, so the stock sum and balances were read from rows older than the lock (MSP-DS-56 oversell regression across two invoices); MariaDB 11.6+ with
 * innodb_snapshot_isolation even fails the locking read (error 1020) instead. Under READ COMMITTED every statement sees what is committed now, and the row locks
 * (invoice, product) still serialise the writers.
 */
function beginMoneyTransaction($mysqli): void
{
    // R3: InnoDB refuses READ COMMITTED writes under binlog_format=STATEMENT (error 1665 on every locked read and write): with the binary log on in that format the
    // transaction stays at the session default (the locking reads in the money paths do not depend on the isolation level).
    static $rc_ok = null;
    if ($rc_ok === null) {
        $rc_ok = true;
        try {
            $r = mysqli_query($mysqli, 'SELECT @@log_bin, @@binlog_format');
            $x = $r ? mysqli_fetch_row($r) : null;
            if ($x && (int) $x[0] === 1 && strtoupper((string) $x[1]) === 'STATEMENT') {
                $rc_ok = false;
            }
        } catch (\Throwable $e) {
            // unknown: try READ COMMITTED
        }
    }
    $GLOBALS['__money_tx_read_committed'] = false;
    if ($rc_ok) {
        try {
            @mysqli_query($mysqli, 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED');   // applies to the next transaction only; a no-op failure inside a running one is harmless
            $GLOBALS['__money_tx_read_committed'] = true;   // @@transaction_isolation does not show a one-shot SET TRANSACTION, so productStockMove() reads this
        } catch (\Throwable $e) {
            // keep the session default
        }
    }
    mysqli_begin_transaction($mysqli);
}

/**
 * Record a Stripe payment exactly once per PaymentIntent. Returns the new payment_id, or 0 when
 * a payment for this PaymentIntent already exists (recorded by the webhook, the portal, the agent
 * or autopay path). Works before and after the payment_provider_ref UNIQUE index migration:
 * the existence check runs on payment_reference, and the index (when present) closes the race.
 * $pi_id and $currency must already be sanitised by the caller.
 */
function insertStripePaymentOnce($mysqli, $date, $amount, $currency, $account_id, $method, $pi_id, $invoice_id): int
{
    // MSP-MONEY-4: a gateway payment is recorded under the same invoice row lock add_payment / edit_invoice use, so it cannot interleave with an edit
    // that lowers the total (the payment already happened at Stripe: the edit is what has to wait, then sees it and refuses).
    $GLOBALS['__stripe_payment_state'] = null;
    beginMoneyTransaction($mysqli);
    try {
        $lock = mysqli_query($mysqli, 'SELECT invoice_id, invoice_amount, invoice_status FROM invoices WHERE invoice_id = ' . intval($invoice_id) . ' FOR UPDATE');
        if (!$lock) {
            throw new \RuntimeException('the invoice row lock could not be taken (lock wait timeout): the payment was NOT recorded here, retry');   // never record without the lock, never report it as a duplicate
        }
        // R2 MONEY-4: the total and what is paid are read HERE, under the lock, not by the caller before the (possibly slow) gateway call: the caller's copy can
        // be stale (edit_invoice lowered the total meanwhile) and its status / mismatch flag were computed from it.
        $inv = mysqli_fetch_assoc($lock) ?: null;
        $paid_before = $inv ? (float) (mysqli_fetch_row(mysqli_query($mysqli, 'SELECT COALESCE(SUM(payment_amount), 0) FROM payments WHERE payment_invoice_id = ' . intval($invoice_id)))[0] ?? 0) : 0.0;
        $id = insertStripePaymentOnceLocked($mysqli, $date, $amount, $currency, $account_id, $method, $pi_id, $invoice_id);
        if ($inv && $id > 0) {
            $paid_after = $paid_before + floatval($amount);
            $status = invoiceStatusAfterPayment($inv['invoice_amount'], $paid_after);
            if (invoiceStatusAcceptsPayment($inv['invoice_status'])) {
                mysqli_query($mysqli, "UPDATE invoices SET invoice_status = '$status' WHERE invoice_id = " . intval($invoice_id));   // never flips a Cancelled / Draft invoice
            }
            $GLOBALS['__stripe_payment_state'] = [
                'invoice_amount' => (float) $inv['invoice_amount'], 'paid_before' => $paid_before, 'paid_after' => $paid_after, 'status' => $status, 'status_before' => (string) $inv['invoice_status'],
                'balance_before_cents' => moneyToCents($inv['invoice_amount']) - moneyToCents($paid_before),
                'overpaid_cents' => max(0, moneyToCents($paid_after) - moneyToCents($inv['invoice_amount'])),
            ];
        }
        mysqli_commit($mysqli);

        return $id;
    } catch (\Throwable $e) {
        mysqli_rollback($mysqli);
        throw $e;
    }
}

/**
 * R2 MONEY-4: what insertStripePaymentOnce() saw under the invoice lock for the payment it just recorded (null when it recorded nothing): the invoice total
 * and the paid sum at that moment, the balance before this payment, the status it set and how much the invoice is now overpaid, in cents.
 *
 * @return array{invoice_amount:float,paid_before:float,paid_after:float,status:string,status_before:string,balance_before_cents:int,overpaid_cents:int}|null
 */
function stripePaymentLockedState(): ?array
{
    return $GLOBALS['__stripe_payment_state'] ?? null;
}

/** R4: did the payment insertStripePaymentOnce() just recorded land on an invoice that was no longer payable? Then the caller sends no "Invoice Paid" notice, event or receipt. */
function stripePaymentNeedsReview(): bool
{
    $st = stripePaymentLockedState();

    return $st !== null && !invoiceStatusAcceptsPayment($st['status_before']);
}

/**
 * R2 MONEY-4: the status an invoice has after a gateway payment that insertStripePaymentOnce() just recorded, derived from the total and payments as they
 * were under the invoice lock (not from the copy the caller read before the Stripe call); flags an over-payment once. The status is written only when the
 * invoice could still receive a payment (a Cancelled or Draft invoice is not flipped to Paid by a payment that arrived late). Falls back to 'Paid' when the
 * recording left no state (an older caller).
 */
function stripePaymentFinalStatus($mysqli, $invoice_id, string $pi_id): string
{
    $st = stripePaymentLockedState();
    if ($st === null) {
        // an older caller left no state: still never flip an invoice that cannot take a payment
        mysqli_query($mysqli, "UPDATE invoices SET invoice_status = 'Paid' WHERE invoice_id = " . intval($invoice_id) . " AND invoice_status IN ('Sent', 'Viewed', 'Partial', 'Overdue')");

        return 'Paid';
    }
    // R3: the status was written ONCE, by insertStripePaymentOnce() under the invoice lock. It is not written again here after the commit (a second UPDATE from the
    // remembered state overwrote whatever a concurrent locked edit or payment had set in between, e.g. Paid over Partial).
    if (!invoiceStatusAcceptsPayment($st['status_before'])) {
        // the invoice was cancelled / put back to Draft / made Non-Billable after the caller's payable check: the money is recorded, the status is left alone and billing is told
        $row = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT invoice_prefix, invoice_number, invoice_client_id FROM invoices WHERE invoice_id = ' . intval($invoice_id))) ?: [];
        if (invoiceHistoryOnce($mysqli, intval($invoice_id), 'Payment needs review', 'Stripe payment recorded on an invoice that is no longer payable (' . preg_replace('/[^A-Za-z \-]/', '', (string) $st['status_before']) . '); refund or credit needed. Stripe PaymentIntent', $pi_id) && function_exists('appNotify')) {
            try {
                appNotify('Invoice Payment Needs Review', 'Stripe payment ' . $pi_id . ' for invoice ' . ($row['invoice_prefix'] ?? '') . ($row['invoice_number'] ?? '') . ' arrived after the invoice stopped being payable (' . $st['status_before'] . '). It was recorded and the status was left as it is: refund or credit it.', '/agent/invoice.php?invoice_id=' . intval($invoice_id), intval($row['invoice_client_id'] ?? 0));
            } catch (\Throwable $e) {
                // the history row is the record
            }
        }

        return (string) $st['status_before'];
    }
    if ($st['overpaid_cents'] > 0) {
        invoiceHistoryOnce($mysqli, intval($invoice_id), 'Payment overpaid', 'Invoice is now overpaid by ' . ($st['overpaid_cents'] / 100) . ' after an online payment. PaymentIntent', $pi_id);
    }

    return $st['status'];
}

function insertStripePaymentOnceLocked($mysqli, $date, $amount, $currency, $account_id, $method, $pi_id, $invoice_id): int
{
    static $has_provider_ref = null;

    $reference = "Stripe - $pi_id";

    $exists = mysqli_query($mysqli, "SELECT payment_id FROM payments WHERE payment_reference = '$reference' LIMIT 1");
    if ($exists && mysqli_num_rows($exists) > 0) {
        return 0;
    }

    if ($has_provider_ref === null) {
        $col = mysqli_query($mysqli, "SHOW COLUMNS FROM payments LIKE 'payment_provider_ref'");
        $has_provider_ref = ($col && mysqli_num_rows($col) > 0);
    }

    $account_id = intval($account_id);
    $invoice_id = intval($invoice_id);
    $amount = floatval($amount);
    $ref_sql = $has_provider_ref ? ", payment_provider_ref = '$reference'" : '';

    $sql = "INSERT INTO payments SET payment_date = '$date', payment_amount = $amount, payment_currency_code = '$currency', payment_account_id = $account_id, payment_method = '$method', payment_reference = '$reference'$ref_sql, payment_invoice_id = $invoice_id";

    try {
        $ok = mysqli_query($mysqli, $sql);
    } catch (\mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1062) {
            return 0;
        }
        throw $e;
    }
    if (!$ok) {
        return 0; // duplicate (errno 1062) or any failed insert: nothing was recorded
    }

    return (int) mysqli_insert_id($mysqli);
}

/**
 * Why an invoice may not be edited/cancelled/deleted right now, or null when the change is allowed.
 * A Paid invoice is closed. With $block_if_payments, any invoice that already has payments recorded
 * is also refused (cancel / non-billable / delete would orphan or destroy the financial record).
 */
function invoiceChangeBlockReason($mysqli, $invoice_id, bool $block_if_payments = false): ?string
{
    $invoice_id = intval($invoice_id);
    $res = mysqli_query($mysqli, "SELECT invoice_status FROM invoices WHERE invoice_id = $invoice_id LIMIT 1");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) {
        return 'Invoice not found';
    }
    if (invoiceStatusIsLocked($row['invoice_status'])) {
        return 'A paid invoice is a closed record and cannot be changed';
    }
    if ($block_if_payments) {
        $pay = mysqli_query($mysqli, "SELECT COUNT(*) AS c FROM payments WHERE payment_invoice_id = $invoice_id");
        $prow = $pay ? mysqli_fetch_assoc($pay) : null;
        if ($prow && intval($prow['c']) > 0) {
            return 'This invoice has payments recorded; remove or reconcile the payments first';
        }
    }
    return null;
}

/**
 * MSP-DS-68 / MSP-DS-129 (review R15): the invoice amount after adding a line of $line_total - every existing line plus the new one, minus the
 * discount, never below zero (same formula the line-item handlers use after saving).
 */
function invoiceAmountAfterLine($mysqli, $invoice_id, $line_total): float
{
    $invoice_id = intval($invoice_id);
    $items = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COALESCE(SUM(item_total), 0) FROM invoice_items WHERE item_invoice_id = $invoice_id"))[0] ?? 0;
    $disc = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COALESCE(invoice_discount_amount, 0) FROM invoices WHERE invoice_id = $invoice_id"))[0] ?? 0;
    return max(0, moneyToCents(floatval($items) + floatval($line_total) - floatval($disc)) / 100);
}

/**
 * Reason a line of $line_total (negative = credit) cannot be added to an existing invoice, or null. A line that would take the invoice total
 * below what has already been paid leaves a Partial invoice no payment path accepts (MSP-DS-129), so it is refused.
 */
function invoiceLineBlockReason($mysqli, $invoice_id, $line_total): ?string
{
    if (invoiceBalanceDue($mysqli, $invoice_id, invoiceAmountAfterLine($mysqli, $invoice_id, $line_total)) < 0) {
        return 'This line would take the invoice total below the amount already paid; reconcile the payments first';
    }
    return null;
}

/**
 * After an invoice total change: a Partial invoice whose payments now exactly cover the total is Paid (invoiceStatusAfterPayment).
 */
function invoiceSettleStatus($mysqli, $invoice_id): void
{
    $invoice_id = intval($invoice_id);
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT invoice_status, invoice_amount FROM invoices WHERE invoice_id = $invoice_id LIMIT 1"));
    if ($row && $row['invoice_status'] === 'Partial' && invoiceBalanceDue($mysqli, $invoice_id, $row['invoice_amount']) <= 0) {
        mysqli_query($mysqli, "UPDATE invoices SET invoice_status = 'Paid' WHERE invoice_id = $invoice_id LIMIT 1");
    }
}

/**
 * MSP-DS-35: write one invoice-history row per (invoice, PaymentIntent, kind) and say whether this call wrote it. $pi_id must already be
 * SQL-escaped by the caller (sanitizeInput). Used for the two Stripe cases that must never be silent: a bank debit that is still 'processing'
 * when the customer returns to the pay page, and a succeeded PaymentIntent the webhook could not record against a payable invoice.
 * Returns true only for the call that inserted the row, so the caller notifies once however often the page or the event is replayed.
 */
function invoiceHistoryOnce($mysqli, int $invoice_id, string $status, string $description_prefix, string $pi_id): bool
{
    $description = $description_prefix . ' ' . $pi_id;
    mysqli_query($mysqli, "INSERT INTO history (history_status, history_description, history_invoice_id)
        SELECT '$status', '$description', $invoice_id FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM history WHERE history_invoice_id = $invoice_id AND history_description = '$description')");

    return mysqli_affected_rows($mysqli) >= 1;
}

/**
 * MSP-DS-161: Stripe amounts are in the currency's smallest unit. Zero-decimal currencies (JPY, KRW, VND ...) are whole units,
 * three-decimal currencies (KWD, BHD ...) use 1000. ISK/UGX stay at 100: Stripe's API still wants two decimals for them.
 */
function stripeMinorFactor($currency): int
{
    $c = strtoupper((string) $currency);
    if (in_array($c, ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true)) {
        return 1;
    }
    if (in_array($c, ['BHD', 'JOD', 'KWD', 'OMR', 'TND'], true)) {
        return 1000;
    }
    return 100;
}

/** Major-unit amount -> the integer Stripe expects. Three-decimal currencies must end in 0 (Stripe rule), so round to 10 minor units. */
function stripeAmountToMinor($amount, $currency): int
{
    $f = stripeMinorFactor($currency);
    $minor = intval(round(floatval($amount) * $f));   // round before truncating so float error (19.99*100) cannot undercharge
    return $f === 1000 ? intval(round($minor / 10) * 10) : $minor;
}

/** Integer from Stripe -> major-unit amount recorded in the books. */
function stripeAmountFromMinor($minor, $currency): float
{
    return floatval($minor) / stripeMinorFactor($currency);
}

/**
 * MSP-DS-164: marker put into every PaymentIntent's metadata so a Stripe account shared by two installs (production + beta,
 * white-label ...) does not record one install's payments on the other's invoice with the same numeric id.
 * Not the raw installation id (it also appears in lock file names); a one-way digest of it.
 */
function stripeInstallMarker(): string
{
    $id = (string) ($GLOBALS['installation_id'] ?? '');
    return $id === '' ? '' : substr(hash('sha256', 'stripe-install|' . $id), 0, 16);
}

/**
 * MSP-DS-164: does this PaymentIntent belong to this install's invoice? A marker from another install, another client, or a
 * different currency means "not ours". Intents created before the marker existed carry none and are matched on client and currency only.
 */
function stripeIntentMatchesInvoice($metadata, $pi_currency, $invoice_client_id, $invoice_currency_code, string $our_marker): bool
{
    $theirs = (string) ($metadata->itflow_install ?? '');
    if ($theirs !== '' && $our_marker !== '' && !hash_equals($our_marker, $theirs)) {
        return false;
    }
    $pi_client = (string) ($metadata->itflow_client_id ?? '');
    if ($pi_client !== '' && intval($pi_client) !== intval($invoice_client_id)) {
        return false;
    }
    return strtoupper((string) $pi_currency) === strtoupper((string) $invoice_currency_code);
}

/**
 * MSP-DS-164 (review R29): whether a succeeded PaymentIntent that found no PAYABLE invoice is still this install's money, i.e. worth a
 * "payment received but not recorded, refund needed" alert. $invoice is the unfiltered invoice row (needs invoice_client_id and
 * invoice_currency_code) or null when the id is unknown here. Another install's intent (marker, client or currency mismatch) is not ours to report.
 */
function stripeUnrecordedIntentIsOurs($metadata, $pi_currency, ?array $invoice, string $our_marker): bool
{
    if ($invoice === null) {
        // no invoice to compare client/currency against: only the install marker can say it is foreign
        $theirs = (string) ($metadata->itflow_install ?? '');
        return !($theirs !== '' && $our_marker !== '' && !hash_equals($our_marker, $theirs));
    }
    return stripeIntentMatchesInvoice($metadata, $pi_currency, intval($invoice['invoice_client_id']), (string) $invoice['invoice_currency_code'], $our_marker);
}

/**
 * MSP-DS-102: the active payment provider's card threshold (Admin > Payment Providers: invoices at or above it are not paid by card), enforced where the card
 * is charged, not only where the Pay button is shown. 0 means no limit. Same comparison as the button in guest_view_invoice.php / client/unpaid_invoices.php.
 */
function cardPaymentAllowedForInvoice($mysqli, $invoice_amount, ?int $provider_id = null): bool
{
    // R2 MONEY-6: the threshold of the provider that is actually charging (the saved card's provider in autopay and the portal), not "whichever active provider the database
    // returns first". Without an id (the guest pages) it is the active Stripe provider, then the lowest active id: deterministic, never arbitrary.
    $where = $provider_id !== null && $provider_id > 0 ? 'payment_provider_id = ' . intval($provider_id) . ' AND payment_provider_active = 1' : 'payment_provider_active = 1';
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payment_provider_threshold FROM payment_providers WHERE $where ORDER BY (payment_provider_name = 'Stripe') DESC, payment_provider_id ASC LIMIT 1")) ?: [];
    if ($row === [] && $provider_id !== null && $provider_id > 0) {
        return false;   // R3: the named provider is inactive or unknown: its threshold is not known, so "no limit" would fail open; the card is not charged through it
    }
    $threshold = floatval($row['payment_provider_threshold'] ?? 0);
    return $threshold == 0 || $threshold > floatval($invoice_amount);
}

/**
 * MSP-DS-56: move stock for a stocked product ATOMICALLY. Call inside a transaction (mysqli_begin_transaction): the product row is locked
 * (SELECT ... FOR UPDATE) so two concurrent invoice edits serialise on it, the available quantity is summed under that lock, and a decrement is
 * refused (false, nothing written) when it would take the stock below zero. $delta > 0 puts stock back, < 0 takes it. The lock is released by the
 * caller's commit/rollback, so the stock row and the invoice line it belongs to are written (or undone) together.
 */
function productStockMove($mysqli, $product_id, float $delta, string $note): bool
{
    $product_id = intval($product_id);
    if ($delta == 0.0) {
        return true;
    }
    try {
        if (!mysqli_query($mysqli, "SELECT product_id FROM products WHERE product_id = $product_id FOR UPDATE")) {
            return false;   // the product row lock was not obtained (lock wait timeout with mysqli errors off): never move stock unserialised
        }
        if ($delta < 0) {
            // R2 MONEY (MSP-DS-56 regression): the sum must come from the latest COMMITTED rows, not from the snapshot the caller's transaction fixed before it waited for the
            // product lock (two invoices both saw the last unit). R3: under READ COMMITTED (beginMoneyTransaction) a plain read already does that, and the product row lock
            // above has serialised every other writer of THIS product; the R2 "SUM ... FOR UPDATE" locked every row of the unindexed product_stock table (cross-product lock
            // waits, a deadlock with delete_invoice), so it is kept only as the fallback for a transaction that is not READ COMMITTED.
            $read_committed = !empty($GLOBALS['__money_tx_read_committed']);   // set by beginMoneyTransaction() for the transaction it opened
            $avail_res = mysqli_query($mysqli, "SELECT COALESCE(SUM(stock_qty), 0) FROM product_stock WHERE stock_product_id = $product_id" . ($read_committed ? '' : ' FOR UPDATE'));
            if (!$avail_res) {
                return false;   // the read failed (lock timeout, snapshot conflict): never take stock on a guess
            }
            $available = floatval(mysqli_fetch_row($avail_res)[0] ?? 0);
            if ($available + $delta < 0) {
                return false;
            }
        }
    } catch (\Throwable $e) {
        return false;   // mysqli throws (STRICT) on a lock wait timeout or a deadlock: the caller rolls back and reports that the line could not be saved
    }
    $note = mysqli_real_escape_string($mysqli, $note);
    try {
        mysqli_query($mysqli, "INSERT INTO product_stock SET stock_qty = $delta, stock_note = '$note', stock_product_id = $product_id");
    } catch (\Throwable $e) {
        return false;
    }
    return mysqli_affected_rows($mysqli) === 1;
}

/** Non-redirecting twin of enforceClientAccess(): may the signed-in user work with this client? (admins, users without client restrictions, or a permitted client) */
function userMayAccessClient(int $client_id): bool
{
    global $mysqli, $session_user_id, $session_is_admin;
    if (!empty($session_is_admin)) {
        return true;
    }
    $uid = intval($session_user_id ?? 0);
    if ($client_id <= 0 || $uid <= 0) {
        return false;
    }
    $any = mysqli_query($mysqli, "SELECT client_id FROM user_client_permissions WHERE user_id = $uid LIMIT 1");
    if ($any && mysqli_num_rows($any) === 0) {
        return true;
    }
    $hit = mysqli_query($mysqli, "SELECT client_id FROM user_client_permissions WHERE user_id = $uid AND client_id = $client_id LIMIT 1");

    return (bool) ($hit && mysqli_num_rows($hit) > 0);
}

/**
 * R3 M3: the refund marker. It is only ever written by the server (a posted description has every marker removed), and always at the end of the description.
 * R4: the strip is case-insensitive and tolerant of spaces and an accented e (and repeated until nothing changes, so a marker nested inside another one cannot
 * reassemble), and the sum below counts only the exact server-written (lower-case, binary) marker at the end of the description: a look-alike a collation
 * would fold ("[Refund Of Expense #5]", "[réfund ...]") neither survives the strip nor counts against another expense.
 */
const EXPENSE_REFUND_MARKER_PATTERN = '/\s*\[\s*r[eé]fund\s+of\s+expense\s*#\s*\d+\s*\]/iu';

/**
 * Remove every refund marker from a description (posted text is never trusted to carry one: a marker for another expense would count against it).
 * R6: the passes are bounded (EXPENSE_STRIP_MAX_PASSES): each pass removes one nesting level and rescans the whole text, so an unbounded loop was quadratic CPU
 * on hostile nested input. No honest text nests markers at all; when the bound is reached the text still holds a marker and expenseRefundMarkerRemains() says so
 * (the callers refuse it). The raw posted text is also length-checked BEFORE this runs (expense_model.php).
 */
const EXPENSE_STRIP_MAX_PASSES = 8;

function expenseStripRefundMarkers(string $description): string
{
    for ($i = 0; $i < EXPENSE_STRIP_MAX_PASSES; $i++) {
        $next = preg_replace(EXPENSE_REFUND_MARKER_PATTERN, '', $description);
        if ($next === null || $next === $description) {
            break;
        }
        $description = $next;
    }

    return trim($description);
}

/** R6: does a refund marker survive the (bounded) strip? Only deeply nested hostile input does. A pattern error fails closed. */
function expenseRefundMarkerRemains(string $description): bool
{
    $r = preg_match(EXPENSE_REFUND_MARKER_PATTERN, $description);

    return $r === 1 || $r === false;
}

/**
 * R5: does the (already stripped) text still hold something that looks like a refund marker ('[' then 'refund', then 'of expense': any case, accents, spaces, zero-width
 * characters)? Posts that do are refused rather than guessed at. R6: only the marker-SHAPED text is refused, not every '[refund': ordinary descriptions such as
 * '[Refund] Amazon return' or '[Refunded by airline]' are fine (the sum counts only the exact server-written marker at the end, compared binary, so no other
 * text can count against an expense), and an existing expense carrying such text stays editable.
 */
function expenseHasRefundMarkerLookalike(string $description): bool
{
    $ws = '[\s\x{00A0}\x{200B}-\x{200D}\x{2060}\x{00AD}\x{FEFF}]*';
    $r = preg_match('/\[' . $ws . 'r\p{L}?\p{M}*' . $ws . 'f' . $ws . 'u' . $ws . 'n' . $ws . 'd' . $ws . 'o' . $ws . 'f' . $ws . 'e' . $ws . 'x' . $ws . 'p/iu', $description);

    return $r === 1 || $r === false; // an invalid-UTF-8 text (false) fails closed
}

/** R4: the longest description a posted expense may carry (the column is TEXT, 65,535 bytes: the marker is appended to the posted text and must never be cut off). */
const EXPENSE_DESCRIPTION_MAX_BYTES = 60000;

/** The expense id a STORED refund description names (0 when it does not end with a server-written marker). */
function expenseRefundMarkerId(string $description): int
{
    return preg_match('/\[refund of expense #(\d+)\]$/D', $description, $m) === 1 ? (int) $m[1] : 0;
}

/** What is already refunded against an expense (positive number), leaving $exclude_id (the refund being edited) out. */
function expenseRefundedSoFar($mysqli, int $original_id, int $exclude_id = 0): float
{
    $marker = '[refund of expense #' . intval($original_id) . ']';
    $r = mysqli_query($mysqli, "SELECT COALESCE(SUM(-expense_amount), 0) FROM expenses WHERE expense_amount < 0 AND expense_id <> " . intval($exclude_id) . " AND expense_description LIKE BINARY '%" . mysqli_real_escape_string($mysqli, str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $marker)) . "'");

    return $r ? (float) (mysqli_fetch_row($r)[0] ?? 0) : 0.0;
}

/** R4: is this expense row the money side of an account transfer? (A transfer is not an expense that can be refunded, and its amount is not edited as one.) */
function expenseIsTransferRow($mysqli, int $expense_id): bool
{
    $r = mysqli_query($mysqli, 'SELECT 1 FROM transfers WHERE transfer_expense_id = ' . intval($expense_id) . ' LIMIT 1');

    return (bool) ($r && mysqli_num_rows($r) > 0);
}

/**
 * R4: copy the account, vendor, category and client of an expense onto the refunds booked against it, so a bulk or single edit of the ORIGINAL moves its refunds
 * with it (a refund keeps the attributes of the expense it refunds). $cols maps column => value (integers only).
 *
 * @param array<string,int> $cols
 */
function expenseCascadeToRefunds($mysqli, int $original_id, array $cols): int
{
    $allowed = ['expense_account_id', 'expense_vendor_id', 'expense_category_id', 'expense_client_id'];
    $set = [];
    foreach ($cols as $c => $v) {
        if (in_array($c, $allowed, true)) {
            $set[] = $c . ' = ' . intval($v);
        }
    }
    if ($set === []) {
        return 0;
    }
    $marker = '[refund of expense #' . intval($original_id) . ']';
    mysqli_query($mysqli, 'UPDATE expenses SET ' . implode(', ', $set) . " WHERE expense_amount < 0 AND expense_description LIKE BINARY '%" . mysqli_real_escape_string($mysqli, str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $marker)) . "'");

    return max(0, (int) mysqli_affected_rows($mysqli));
}

/**
 * R5: set account/vendor/category/client of ONE normal expense and move its refunds with it, in one short transaction: the original is locked first (the same order a
 * refund edit uses: original, then refund), the cascade runs only when refunds are booked, and a lock timeout or deadlock rolls back whole (original and refunds never
 * end up out of step). With $own_transaction false the caller's transaction is used and a lock conflict is thrown to it. Returns 'ok', 'skipped' (a refund, or the row is gone) or 'busy' (lock conflict: nothing changed for this row).
 *
 * @param array<string,int> $cols
 */
function expenseUpdateAttributes($mysqli, int $expense_id, array $cols, bool $own_transaction = true): string
{
    $allowed = ['expense_account_id', 'expense_vendor_id', 'expense_category_id', 'expense_client_id'];
    $set = [];
    foreach ($cols as $c => $v) {
        if (in_array($c, $allowed, true)) {
            $set[] = $c . ' = ' . intval($v);
        }
    }
    if ($set === []) {
        return 'skipped';
    }
    try {
        if ($own_transaction) {
            beginMoneyTransaction($mysqli);
        }
        $r = mysqli_query($mysqli, 'SELECT expense_amount FROM expenses WHERE expense_id = ' . intval($expense_id) . ' FOR UPDATE');
        $row = $r ? mysqli_fetch_assoc($r) : null;
        if (!$row || moneyToCents($row['expense_amount']) < 0) {
            if ($own_transaction) {
                mysqli_rollback($mysqli);
            }

            return 'skipped';
        }
        mysqli_query($mysqli, 'UPDATE expenses SET ' . implode(', ', $set) . ' WHERE expense_id = ' . intval($expense_id));
        if (expenseRefundedSoFar($mysqli, intval($expense_id)) > 0) {
            expenseCascadeToRefunds($mysqli, intval($expense_id), $cols);
        }
        if ($own_transaction) {
            mysqli_commit($mysqli);
        }

        return 'ok';
    } catch (mysqli_sql_exception $e) {
        if (!$own_transaction || !in_array((int) $e->getCode(), [1205, 1213], true)) {
            throw $e;
        }
        try { mysqli_rollback($mysqli); } catch (Throwable $ignored) { }

        return 'busy';
    }
}

/**
 * R2 MONEY-8: a refund is bound to the expense it refunds. Returns ['error' => string] or ['original' => row, 'remaining' => float, 'marker' => string]. The original must
 * exist and be a positive expense (a refund cannot be refunded); the refund may not exceed the original minus the refunds already booked against it. Earlier refunds are
 * recognised by the marker this function adds to the refund's description (no schema change).
 *
 * R3 M3: $lock reads the original FOR UPDATE (the caller has a transaction open), so two refunds of the same expense are serialised and cannot both pass the cap;
 * $exclude_id leaves the refund being EDITED out of the sum (its own amount is what is being replaced).
 *
 * @return array<string,mixed>
 */
function expenseRefundBinding($mysqli, int $original_id, float $refund_amount, int $exclude_id = 0, bool $lock = false): array
{
    $res = mysqli_query($mysqli, 'SELECT * FROM expenses WHERE expense_id = ' . intval($original_id) . ' LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
    $orig = $res ? mysqli_fetch_assoc($res) : null;
    // The access check comes BEFORE any detail (amount, remaining, positivity) is returned, and an unknown id and one the user may not see give the SAME generic error.
    if (!$orig || (intval($orig['expense_client_id']) > 0 && !userMayAccessClient(intval($orig['expense_client_id'])))) {
        return ['error' => 'Expense not found'];
    }
    if (moneyToCents($orig['expense_amount']) <= 0 || expenseIsTransferRow($mysqli, $original_id)) {
        return ['error' => 'Only a normal (positive) expense can be refunded'];   // R4: the expense row of an account transfer is not one
    }
    $marker = '[refund of expense #' . intval($original_id) . ']';
    $earlier = expenseRefundedSoFar($mysqli, $original_id, $exclude_id);
    $remaining = (moneyToCents($orig['expense_amount']) - moneyToCents($earlier)) / 100;
    if (moneyToCents($refund_amount) > moneyToCents($remaining)) {
        return ['error' => 'The refund is more than what is left of the original expense (' . number_format(max(0, $remaining), 2, '.', '') . ')'];
    }

    return ['original' => $orig, 'remaining' => $remaining, 'marker' => $marker];
}

require_once __DIR__ . '/charge_attempts.php';   // MSP-DS-166 / MSP-DS-32: the shared charge-attempt scheme

/**
 * MSP-MONEY-3: what money a client carries, for the delete-client guard, the confirmation modal and the audit event written before a delete.
 * Counts and totals only (no row data). Draft invoices and quotes are not money yet; everything else (sent, paid, cancelled, accepted ...) is
 * part of the financial record. 'has_money' is true when any of the money tables the delete would remove holds such a row.
 *
 * @return array{invoices:int,invoices_total:float,payments:int,payments_total:float,revenues:int,revenues_total:float,recurring_invoices:int,quotes:int,trips:int,has_money:bool}
 */
function clientFinancialFootprint($mysqli, int $client_id): array
{
    $one = function (string $sql) use ($mysqli): array {
        $res = mysqli_query($mysqli, $sql);
        $row = $res ? mysqli_fetch_row($res) : null;

        return [(int) ($row[0] ?? 0), (float) ($row[1] ?? 0)];
    };
    [$inv, $inv_total] = $one("SELECT COUNT(*), COALESCE(SUM(invoice_amount), 0) FROM invoices WHERE invoice_client_id = $client_id AND invoice_status <> 'Draft'");
    [$pay, $pay_total] = $one("SELECT COUNT(*), COALESCE(SUM(payment_amount), 0) FROM payments WHERE payment_invoice_id IN (SELECT invoice_id FROM invoices WHERE invoice_client_id = $client_id)");
    [$rev, $rev_total] = $one("SELECT COUNT(*), COALESCE(SUM(revenue_amount), 0) FROM revenues WHERE revenue_client_id = $client_id");
    [$rec] = $one("SELECT COUNT(*) FROM recurring_invoices WHERE recurring_invoice_client_id = $client_id");
    [$quo] = $one("SELECT COUNT(*) FROM quotes WHERE quote_client_id = $client_id AND quote_status <> 'Draft'");
    [$trips] = $one("SELECT COUNT(*) FROM trips WHERE trip_client_id = $client_id");

    return [
        'invoices' => $inv, 'invoices_total' => round($inv_total, 2),
        'payments' => $pay, 'payments_total' => round($pay_total, 2),
        'revenues' => $rev, 'revenues_total' => round($rev_total, 2),
        'recurring_invoices' => $rec, 'quotes' => $quo, 'trips' => $trips,
        'has_money' => ($inv + $pay + $rev + $rec + $quo + $trips) > 0,
    ];
}

/**
 * MSP-MONEY-7: why a posted payment date cannot be accepted, or null. It must be a real Y-m-d date, not further in the future than the window
 * (default 7 days, $GLOBALS['config_payment_date_future_days'] overrides it) and not before 2000. Dates before the invoice date are NOT refused:
 * paying a deposit first or back-dating an entry is legitimate.
 */
function paymentDateIssue($date, ?int $now = null): ?string
{
    $date = trim((string) $date);
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        return 'The payment date is not a valid date (use YYYY-MM-DD)';
    }
    $days = max(0, (int) ($GLOBALS['config_payment_date_future_days'] ?? 7));
    if ($d->getTimestamp() > ($now ?? time()) + $days * 86400) {
        return "The payment date is more than $days days in the future (an administrator can raise the window with \$config_payment_date_future_days in config.php)";
    }
    if ((int) $d->format('Y') < 2000) {
        return 'The payment date is before the year 2000';
    }

    return null;
}

/** MSP-MONEY-7: why a payment cannot be booked to this account (it does not exist, or is archived), or null. The account's currency is deliberately not compared. */
function paymentAccountIssue($mysqli, $account_id): ?string
{
    $account_id = intval($account_id);
    $res = mysqli_query($mysqli, "SELECT account_archived_at FROM accounts WHERE account_id = $account_id LIMIT 1");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) {
        return 'The payment account does not exist';
    }
    if ($row['account_archived_at'] !== null) {
        return 'The payment account is archived';
    }

    return null;
}

/**
 * MSP-MONEY-4: open a transaction that holds the invoice row lock (SELECT ... FOR UPDATE), the same lock add_payment takes, so an invoice edit, a line
 * edit and a payment cannot interleave between "check the balance" and "write the total". Returns the locked row (read under the lock), or null after
 * rolling back when the invoice does not exist. The caller commits (or rolls back); it must not START another transaction in between (that commits this one).
 *
 * @return array<string,mixed>|null
 */
function invoiceLockForUpdate($mysqli, $invoice_id): ?array
{
    $invoice_id = intval($invoice_id);
    beginMoneyTransaction($mysqli);
    $res = mysqli_query($mysqli, "SELECT * FROM invoices WHERE invoice_id = $invoice_id LIMIT 1 FOR UPDATE");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) {
        mysqli_rollback($mysqli);

        return null;
    }

    return $row;
}
