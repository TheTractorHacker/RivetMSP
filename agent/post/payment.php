<?php

/*
 * ITFlow - GET/POST request handler for credits & payments
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

// Accounting (QuickBooks Online) one-way sync enqueue helper. No-ops unless the
// accounting module + a connected integration with auto-push are configured.
require_once __DIR__ . '/../../includes/accounting_functions.php';
require_once __DIR__ . '/../../includes/billing_guards.php';

if (isset($_POST['add_payment'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);
    enforceUserPermission('module_financial', 2);

    $invoice_id = intval($_POST['invoice_id']);
    $date = sanitizeInput($_POST['date']);
    $amount = floatval($_POST['amount']);
    $account = intval($_POST['account']);
    $currency_code = '';   // MSP-MONEY-7: never taken from the form; it is the invoice's currency (set under the row lock below)
    $payment_method = sanitizeInput($_POST['payment_method']);
    $reference = sanitizeInput($_POST['reference']);
    $email_receipt = intval($_POST['email_receipt'] ?? 0);

    $client_id = intval(getFieldById('invoices', $invoice_id, 'invoice_client_id'));

    enforceClientAccess();

    // Recomputed server-side under a row lock - the submitted $_POST['balance'] is client-controlled, and
    // two simultaneous submits must not both pass the balance check.
    beginMoneyTransaction($mysqli);   // R3: READ COMMITTED (see billing_guards.php)
    $balance_row = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT invoice_status, invoice_currency_code, invoice_amount - IFNULL((SELECT SUM(payment_amount) FROM payments WHERE payment_invoice_id = invoice_id), 0) AS balance
         FROM invoices WHERE invoice_id = $invoice_id LIMIT 1 FOR UPDATE"));

    if (!$balance_row) {
        mysqli_rollback($mysqli);
        flash_alert("Invoice not found", 'error');
        redirect();
    }
    $currency_code = sanitizeInput($balance_row['invoice_currency_code']);

    // MSP-MONEY-7: the account must exist and not be archived, and the date must be a real date inside the accepted window
    if (($issue = paymentAccountIssue($mysqli, $account) ?? paymentDateIssue($_POST['date'] ?? '')) !== null) {
        mysqli_rollback($mysqli);
        flash_alert($issue, 'error');
        redirect();
    }

    // Only invoices that are open for payment can receive one (not Draft, Paid, Cancelled or Non-Billable)
    if (!invoiceStatusAcceptsPayment($balance_row['invoice_status'])) {
        mysqli_rollback($mysqli);
        flash_alert("Payments can not be added to an invoice with status " . htmlspecialchars($balance_row['invoice_status']), 'error');
        redirect();
    }

    // Amount must be a number greater than zero (a negative payment would silently un-pay an invoice)
    $valid_amount = parsePositiveMoney($_POST['amount'] ?? null);
    if ($valid_amount === null) {
        mysqli_rollback($mysqli);
        flash_alert("Payment amount must be greater than zero", 'error');
        redirect();
    }
    $amount = $valid_amount;

    $balance = floatval($balance_row['balance']);

    //Check to see if amount entered is greater than the balance of the invoice (compared in cents)
    if (!paymentFitsBalance($amount, $balance)) {
        mysqli_rollback($mysqli);
        flash_alert("Payment can not be more than the balance", 'error');
        redirect();
    } else {
        mysqli_query($mysqli,"INSERT INTO payments SET payment_date = '$date', payment_amount = $amount, payment_currency_code = '$currency_code', payment_account_id = $account, payment_method = '$payment_method', payment_reference = '$reference', payment_invoice_id = $invoice_id");

        // Get Payment ID for reference
        $payment_id = mysqli_insert_id($mysqli);
        mysqli_commit($mysqli);

        //Add up all the payments for the invoice and get the total amount paid to the invoice
        $sql_total_payments_amount = mysqli_query($mysqli,"SELECT SUM(payment_amount) AS payments_amount FROM payments WHERE payment_invoice_id = $invoice_id");
        $row = mysqli_fetch_assoc($sql_total_payments_amount);
        $total_payments_amount = floatval($row['payments_amount']);

        //Get the invoice total
        $sql = mysqli_query($mysqli,"SELECT * FROM invoices
            LEFT JOIN clients ON invoice_client_id = client_id
            LEFT JOIN contacts ON clients.client_id = contacts.contact_client_id AND contact_primary = 1
            WHERE invoice_id = $invoice_id"
        );

        $row = mysqli_fetch_assoc($sql);
        $invoice_amount = floatval($row['invoice_amount']);
        $invoice_prefix = sanitizeInput($row['invoice_prefix']);
        $invoice_number = intval($row['invoice_number']);
        $invoice_url_key = sanitizeInput($row['invoice_url_key']);
        $invoice_currency_code = sanitizeInput($row['invoice_currency_code']);
        $client_name = sanitizeInput($row['client_name']);
        $contact_name = sanitizeInput($row['contact_name']);
        $contact_email = sanitizeInput($row['contact_email']);
        $contact_phone = sanitizeInput(formatPhoneNumber($row['contact_phone'], $row['contact_phone_country_code']));
        $contact_extension = preg_replace("/[^0-9]/", '',$row['contact_extension']);
        $contact_mobile = sanitizeInput(formatPhoneNumber($row['contact_mobile'], $row['contact_mobile_country_code']));

        $sql = mysqli_query($mysqli,"SELECT * FROM companies WHERE company_id = 1");
        $row = mysqli_fetch_assoc($sql);

        $company_name = sanitizeInput($row['company_name']);
        $company_country = sanitizeInput($row['company_country']);
        $company_address = sanitizeInput($row['company_address']);
        $company_city = sanitizeInput($row['company_city']);
        $company_state = sanitizeInput($row['company_state']);
        $company_zip = sanitizeInput($row['company_zip']);
        $company_phone = sanitizeInput(formatPhoneNumber($row['company_phone'], $row['company_phone_country_code']));
        $company_email = sanitizeInput($row['company_email']);
        $company_website = sanitizeInput($row['company_website']);
        $company_logo = sanitizeInput($row['company_logo']);

        // Sanitize Config vars from get_settings.php
        $config_invoice_from_name = sanitizeInput($config_invoice_from_name);
        $config_invoice_from_email = sanitizeInput($config_invoice_from_email);

        //Calculate the Invoice balance
        $invoice_balance = $invoice_amount - $total_payments_amount;

        $email_data = [];

        //Determine if invoice has been paid then set the status accordingly
        if (invoiceStatusAfterPayment($invoice_amount, $total_payments_amount) === 'Paid') {

            $invoice_status = "Paid";

            if ($email_receipt == 1) {

                $subject = "Payment Received - Invoice $invoice_prefix$invoice_number";
                $body = "Hello $contact_name,<br><br>We have received your payment in full for the amount of " . numfmt_format_currency($currency_format, $amount, $invoice_currency_code) . " for invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a>. Please keep this email as a receipt for your records.<br><br>Amount Paid: " . numfmt_format_currency($currency_format, $amount, $invoice_currency_code) . "<br>Payment Method: $payment_method<br>Payment Reference: $reference<br><br>Thank you for your business!<br><br><br>--<br>$company_name - Billing Department<br>$config_invoice_from_email<br>$company_phone";

                // Queue Mail
                $email = [
                    'from' => $config_invoice_from_email,
                    'from_name' => $config_invoice_from_name,
                    'recipient' => $contact_email,
                    'recipient_name' => $contact_name,
                    'subject' => $subject,
                    'body' => $body
                ];

                $email_data[] = $email;

                // Add email to queue
                if (!empty($email)) {
                    addToMailQueue($email_data);
                }

                // Get Email ID for reference
                $email_id = mysqli_insert_id($mysqli);

                // Email Logging
                mysqli_query($mysqli,"INSERT INTO history SET history_status = 'Sent', history_description = 'Payment Receipt sent to mail queue ID: $email_id!', history_invoice_id = $invoice_id");
                logAction("Invoice", "Payment", "Payment receipt for invoice $invoice_prefix$invoice_number queued to $contact_email Email ID: $email_id", $client_id, $invoice_id);

            }

        } else {

            $invoice_status = "Partial";

            if ($email_receipt == 1) {

                $subject = "Partial Payment Received - Invoice $invoice_prefix$invoice_number";
                $body = "Hello $contact_name,<br><br>We have received partial payment in the amount of " . numfmt_format_currency($currency_format, $amount, $invoice_currency_code) . " and it has been applied to invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a>. Please keep this email as a receipt for your records.<br><br>Amount Paid: " . numfmt_format_currency($currency_format, $amount, $invoice_currency_code) . "<br>Payment Method: $payment_method<br>Payment Reference: $reference<br>Invoice Balance: " . numfmt_format_currency($currency_format, $invoice_balance, $invoice_currency_code) . "<br><br>Thank you for your business!<br><br><br>~<br>$company_name - Billing<br>$config_invoice_from_email<br>$company_phone";

                // Queue Mail
                $email = [
                    'from' => $config_invoice_from_email,
                    'from_name' => $config_invoice_from_name,
                    'recipient' => $contact_email,
                    'recipient_name' => $contact_name,
                    'subject' => $subject,
                    'body' => $body
                ];

                $email_data[] = $email;

                // Add email to queue
                if (!empty($email)) {
                    addToMailQueue($email_data);
                }

                // Get Email ID for reference
                $email_id = mysqli_insert_id($mysqli);

                // Email Logging
                mysqli_query($mysqli,"INSERT INTO history SET history_status = 'Sent', history_description = 'Payment Receipt sent to mail queue ID: $email_id!', history_invoice_id = $invoice_id");
                logAction("Invoice", "Payment", "Payment receipt for invoice $invoice_prefix$invoice_number queued to $contact_email Email ID: $email_id", $client_id, $invoice_id);

            }

        }

        //Update Invoice Status
        mysqli_query($mysqli,"UPDATE invoices SET invoice_status = '$invoice_status' WHERE invoice_id = $invoice_id");

        //Add Payment to History
        mysqli_query($mysqli,"INSERT INTO history SET history_status = '$invoice_status', history_description = 'Payment added', history_invoice_id = $invoice_id");

        logAction("Invoice", "Payment", "Payment amount of " . numfmt_format_currency($currency_format, $amount, $invoice_currency_code) . " added to invoice $invoice_prefix$invoice_number", $client_id, $invoice_id);

        customAction('invoice_pay', $invoice_id);

        // Enqueue a one-way push of this payment to the accounting provider
        // (the worker resolves the invoice dependency first).
        enqueueAccountingSync($mysqli, 'payment', $payment_id);

        flash_alert("Payment amount <strong>" . numfmt_format_currency($currency_format, $amount, $invoice_currency_code) . "</strong> added");

        redirect();

    }

}

if (isset($_POST['edit_payment'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 3);
    enforceUserPermission('module_financial', 3);

    $payment_id = intval($_POST['payment_id']);
    $date = sanitizeInput($_POST['date']);
    $amount = floatval($_POST['amount']);
    $account = intval($_POST['account']);
    $payment_method = sanitizeInput($_POST['payment_method']);
    $reference = sanitizeInput($_POST['reference']);

    // payments has no client column: resolve the client through the invoice it belongs to
    // (getFieldById silently falls back to the primary key for unknown columns).
    $payment_row = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT payment_invoice_id, invoice_client_id, invoice_amount, invoice_status
         FROM payments LEFT JOIN invoices ON payment_invoice_id = invoice_id
         WHERE payment_id = $payment_id LIMIT 1"));

    if (!$payment_row || $payment_row['invoice_client_id'] === null) {
        flash_alert("Payment not found", 'error');
        redirect();
    }

    $client_id = intval($payment_row['invoice_client_id']);
    $invoice_id = intval($payment_row['payment_invoice_id']);

    enforceClientAccess();

    $valid_amount = parsePositiveMoney($_POST['amount'] ?? null);
    if ($valid_amount === null) {
        flash_alert("Payment amount must be greater than zero", 'error');
        redirect();
    }
    $amount = $valid_amount;

    // MSP-MONEY-4: the invoice row is locked (as add_payment does) so an edit_invoice / item edit / second payment cannot slip between the balance
    // check and the UPDATE; the invoice and the payment are read again under the lock.
    beginMoneyTransaction($mysqli);   // R3: READ COMMITTED (see billing_guards.php)
    $payment_row = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT payment_invoice_id, payment_amount, payment_date, payment_account_id, payment_method, payment_reference, invoice_client_id, invoice_amount, invoice_status
         FROM invoices LEFT JOIN payments ON payment_invoice_id = invoice_id AND payment_id = $payment_id
         WHERE invoice_id = $invoice_id LIMIT 1 FOR UPDATE"));
    if (!$payment_row || $payment_row['payment_invoice_id'] === null) {
        mysqli_rollback($mysqli);
        flash_alert("Payment not found", 'error');
        redirect();
    }

    // MSP-MONEY-7: the account must exist and not be archived (an unchanged one stays), the date a real date in the accepted window
    $account_changed = intval($payment_row['payment_account_id']) !== $account;
    $date_changed = (string) $payment_row['payment_date'] !== (string) ($_POST['date'] ?? '');
    if (($issue = ($account_changed ? paymentAccountIssue($mysqli, $account) : null) ?? ($date_changed ? paymentDateIssue($_POST['date'] ?? '') : null)) !== null) {
        mysqli_rollback($mysqli);
        flash_alert($issue, 'error');
        redirect();
    }

    // The edited payment plus the other payments on the invoice must not exceed the invoice total
    $other_row = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT IFNULL(SUM(payment_amount), 0) AS other_paid FROM payments WHERE payment_invoice_id = $invoice_id AND payment_id != $payment_id"));
    $other_paid = floatval($other_row['other_paid']);
    if (!paymentFitsBalance($amount + $other_paid, floatval($payment_row['invoice_amount']))) {
        mysqli_rollback($mysqli);
        flash_alert("Payment can not be more than the balance", 'error');
        redirect();
    }

    mysqli_query($mysqli,"UPDATE payments SET payment_date = '$date', payment_amount = $amount, payment_account_id = $account, payment_method = '$payment_method', payment_reference = '$reference' WHERE payment_id = $payment_id");

    // Re-evaluate the invoice status, but only for invoices that are in the payment flow
    $current_status = $payment_row['invoice_status'];
    if (in_array($current_status, ['Paid', 'Partial', 'Sent', 'Viewed', 'Overdue'], true)) {
        $new_status = invoiceStatusAfterPayment($payment_row['invoice_amount'], $amount + $other_paid);
        if ($new_status === 'Partial' && $current_status !== 'Paid' && $current_status !== 'Partial') {
            $new_status = $current_status; // unchanged: still unpaid-open
        }
        if ($new_status !== $current_status) {
            $new_status_esc = sanitizeInput($new_status);
            mysqli_query($mysqli,"UPDATE invoices SET invoice_status = '$new_status_esc' WHERE invoice_id = $invoice_id");
            mysqli_query($mysqli,"INSERT INTO history SET history_status = '$new_status_esc', history_description = 'Payment edited', history_invoice_id = $invoice_id");
        }
    }
    mysqli_commit($mysqli);

    // MSP-MONEY-2: the audit trail carries what the amount, date and account were before and after
    logAction("Payment", "Edit", "Payment edited amount of " . numfmt_format_currency($currency_format, $amount, $session_company_currency) . " (was " . numfmt_format_currency($currency_format, floatval($payment_row['payment_amount']), $session_company_currency) . ")", $client_id, $invoice_id, [
        'payment_id' => $payment_id, 'audit_entity_id' => $payment_id, 'invoice_id' => $invoice_id,
        'old' => ['amount' => (float) $payment_row['payment_amount'], 'date' => (string) $payment_row['payment_date'], 'account_id' => (int) $payment_row['payment_account_id'], 'method' => (string) $payment_row['payment_method'], 'reference' => (string) $payment_row['payment_reference']],
        'new' => ['amount' => $amount, 'date' => (string) ($_POST['date'] ?? ''), 'account_id' => $account, 'method' => (string) ($_POST['payment_method'] ?? ''), 'reference' => (string) ($_POST['reference'] ?? '')],
    ]);

    flash_alert("Payment edited: amount is now <strong>" . numfmt_format_currency($currency_format, $amount, $session_company_currency) . "</strong>");

    redirect();

}

/*
Apply Credit Not ready for use 2025-08-27 - JQ

if (isset($_POST['apply_credit'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);
    enforceUserPermission('module_financial', 2);

    $invoice_id = intval($_POST['invoice_id']);
    $credit_amount_applied = floatval($_POST['credit_amount_applied']);

    $sql = mysqli_query($mysqli, "SELECT * FROM invoices LEFT JOIN clients ON invoice_client_id = client_id WHERE invoice_id = $invoice_id");
    $row = mysqli_fetch_assoc($sql);

    $invoice_prefix = sanitizeInput($row['invoice_prefix']);
    $invoice_number = intval($row['invoice_number']);
    $invoice_status = sanitizeInput($row['invoice_status']);
    $invoice_credit_amount = floatval($row['invoice_credit_amount']);
    $invoice_amount = floatval('invoice_amount');
    $client_id = intval($row['invoice_client_id']);

    enforceClientAccess();

    // Get Credit Balance
    $sql_credit_balance = mysqli_query($mysqli, "SELECT SUM(credit_amount) AS credit_balance FROM credits WHERE credit_client_id = $client_id");
    $row = mysqli_fetch_assoc($sql_credit_balance);

    $credit_balance = floatval($row['credit_balance']);

    // Get Invoice Balance
    $sql_amount_paid = mysqli_query($mysqli, "SELECT SUM(payment_amount) AS amount_paid FROM payments WHERE payment_invoice_id = $invoice_id");
    $row = mysqli_fetch_assoc($sql_amount_paid);
    $amount_paid = floatval($row['amount_paid']);

    $invoice_balance = $invoice_amount - $amount_paid;

    // Get Credit Tally applied to invoice
    $sql_credit_tally = mysqli_query($mysqli, "SELECT SUM(credit_tally) AS credit_balance FROM credits WHERE credit_invoice_id = $invoice_id");
    $row = mysqli_fetch_assoc($sql_credit_tally);

    $credit_tally = floatval($row['credit_tally']);

    // Check to see if amount entered is greater than the balance of the invoice
    if ($credit_amount_applied > $invoice_balance) {
        flash_alert("Credit can not be more than the balance", 'alert');
        redirect();
    }

    // Check to see if amount entered is greater than the credit balance
    if ($credit_amount_applied > $credit_balance) {
        flash_alert("Credit can not be more than the available credit", 'alert');
        redirect();
    }

    // Insert a new credit usage record linked to the invoice
    mysqli_query($mysqli, "
        INSERT INTO credits SET
            credit_amount = -$amount,
            credit_type = 'usage',
            credit_created_by = $session_user_id,
            credit_client_id = $client_id,
            credit_invoice_id = $invoice_id
    ");

    $new_invoice_amount = $invoice_amount - $credit_amount_applied;

    // Calculate updated invoice credit sum
    $result = mysqli_query($mysqli, "
        SELECT SUM(credit_amount) AS credit_total
        FROM credits
        WHERE credit_invoice_id = $invoice_id
    ");
    $total_credit_applied = floatval(mysqli_fetch_assoc($result)['credit_total']);

    // Get invoice amount
    $invoice_amount = floatval(getFieldByID('invoices', $invoice_id, 'invoice_amount'));

    // Determine new status
    $invoice_due = $invoice_amount + $total_credit_applied;
    $invoice_status = ($invoice_due <= 0) ? 'Paid' : 'Partial';

    // Update the invoice credit amount
    mysqli_query($mysqli, "
        UPDATE invoices
        SET invoice_credit_amount = $total_credit_applied
        WHERE invoice_id = $invoice_id
    ");

    // Update invoice status only (not invoice_credit_amount)
    mysqli_query($mysqli, "UPDATE invoices SET invoice_status = '$invoice_status' WHERE invoice_id = $invoice_id");

    // Log credit application in history
    mysqli_query($mysqli, "
        INSERT INTO history SET
            history_status = '$invoice_status',
            history_description = 'Credit applied',
            history_invoice_id = $invoice_id
    ");

    logAction("Invoice", "Payment", "Credit " . numfmt_format_currency($currency_format, $amount, $session_company_currency) . " applied to invoice $invoice_prefix$invoice_number", $client_id, $invoice_id);

    customAction('invoice_pay', $invoice_id);

    flash_alert("Credit amount <strong>" . numfmt_format_currency($currency_format, $amount, $session_company_currency) . "</strong> applied");

    redirect();

}

*/

if (isset($_POST['add_payment_stripe'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);
    enforceUserPermission('module_financial', 2);

    $invoice_id = intval($_POST['invoice_id']);
    $saved_payment_id = intval($_POST['saved_payment_id']);

    // Get invoice details
    $sql = mysqli_query($mysqli,"SELECT * FROM invoices
            LEFT JOIN clients ON invoice_client_id = client_id
            LEFT JOIN contacts ON client_id = contact_client_id AND contact_primary = 1
            WHERE invoice_id = $invoice_id"
    );
    $row = mysqli_fetch_assoc($sql);
    $invoice_number = intval($row['invoice_number']);
    $invoice_status = sanitizeInput($row['invoice_status']);
    $invoice_amount = floatval($row['invoice_amount']);
    $invoice_prefix = sanitizeInput($row['invoice_prefix']);
    $invoice_number = intval($row['invoice_number']);
    $invoice_url_key = sanitizeInput($row['invoice_url_key']);
    $invoice_currency_code = sanitizeInput($row['invoice_currency_code']);
    $client_id = intval($row['client_id']);
    $client_name = sanitizeInput($row['client_name']);
    $contact_name = sanitizeInput($row['contact_name']);
    $contact_email = sanitizeInput($row['contact_email']);
    $contact_phone = sanitizeInput(formatPhoneNumber($row['contact_phone'], $row['contact_phone_country_code']));
    $contact_extension = preg_replace("/[^0-9]/", '',$row['contact_extension']);
    $contact_mobile = sanitizeInput(formatPhoneNumber($row['contact_mobile'], $row['contact_mobile_country_code']));

    enforceClientAccess();

    // Get ITFlow company details
    $sql = mysqli_query($mysqli,"SELECT * FROM companies WHERE company_id = 1");
    $row = mysqli_fetch_assoc($sql);
    $company_name = sanitizeInput($row['company_name']);
    $company_country = sanitizeInput($row['company_country']);
    $company_address = sanitizeInput($row['company_address']);
    $company_city = sanitizeInput($row['company_city']);
    $company_state = sanitizeInput($row['company_state']);
    $company_zip = sanitizeInput($row['company_zip']);
    $company_phone = sanitizeInput(formatPhoneNumber($row['company_phone'], $row['company_phone_country_code']));
    $company_email = sanitizeInput($row['company_email']);
    $company_website = sanitizeInput($row['company_website']);

    // Sanitize Config vars from get_settings.php
    $config_invoice_from_name = sanitizeInput($config_invoice_from_name);
    $config_invoice_from_email = sanitizeInput($config_invoice_from_email);

    // Get Client Payment Details - must belong to THIS invoice's client, otherwise a
    // saved_payment_id belonging to a different client could be charged for this invoice.
    $sql = mysqli_query($mysqli, "SELECT * FROM client_saved_payment_methods LEFT JOIN payment_providers ON saved_payment_provider_id = payment_provider_id LEFT JOIN client_payment_provider ON client_payment_provider.client_id = saved_payment_client_id AND client_payment_provider.payment_provider_id = saved_payment_provider_id WHERE saved_payment_id = $saved_payment_id AND saved_payment_client_id = $client_id LIMIT 1");
    $row = mysqli_fetch_assoc($sql);

    if (!$row) {
        flash_alert("Saved payment method not found", 'error');
        redirect();
    }

    $provider_id = intval($row['payment_provider_id']);
    $public_key = sanitizeInput($row['payment_provider_public_key']);
    $private_key = sanitizeInput($row['payment_provider_private_key']);
    $account_id = intval($row['payment_provider_account']);
    $expense_category_id = intval($row['payment_provider_expense_category']);
    $expense_vendor_id = intval($row['payment_provider_expense_vendor']);
    $expense_percentage_fee = floatval($row['payment_provider_expense_percentage_fee']);
    $expense_flat_fee = floatval($row['payment_provider_expense_flat_fee']);
    $payment_provider_client = sanitizeInput($row['payment_provider_client']);
    $saved_payment_method = sanitizeInput($row['saved_payment_provider_method']);
    $saved_payment_description = sanitizeInput($row['saved_payment_description']);

    // Sanity checks
    if (!$payment_provider_client || !$saved_payment_method) {
        flash_alert("Stripe not enabled or no client card saved", 'error');
        redirect();
    } elseif ($invoice_status !== 'Sent' && $invoice_status !== 'Viewed') {
        flash_alert("Invalid invoice state (draft/partial/paid/not billable)", 'error');
        redirect();
    } elseif ($invoice_amount == 0) {
        flash_alert("Invalid invoice amount", 'error');
        redirect();
    }

    // Initialize the payment provider (Stripe) via the factory
    require_once __DIR__ . '/../../includes/payment_provider_factory.php';
    $provider = getPaymentProvider($provider_id);

    // MSP-DS-166 / MSP-DS-32: claim the charge (row-locked invoice, balance read under the lock, one shared idempotency key) BEFORE Stripe is called
    $charge_claim = chargeAttemptClaim($mysqli, $invoice_id, 'agent', $saved_payment_id, chargeAttemptProviderLookup($provider));   // M3-1: an open guest-page intent is canceled first
    if (!$charge_claim['ok']) {
        flash_alert($charge_claim['message'], $charge_claim['reason'] === 'nothing_due' ? 'error' : 'warning');
        redirect();
    }
    $balance_to_pay = $charge_claim['balance'];   // MSP-INJ-26(a): the balance, not the invoice total
    $charge_attempt_id = $charge_claim['attempt_id'];
    $pi_description = "RivetMSP: $client_name payment of $invoice_currency_code $balance_to_pay for $invoice_prefix$invoice_number";

    // Charge the saved payment method (off-session) with the claim's idempotency key (same scheme as portal, guest and autopay).
    try {
        $payment_intent = chargeAttemptSend(fn (array $charge_params) => $provider->chargeSavedMethod($charge_params, $charge_claim['key']), [   // M5-7: one shared send (takeover idempotency conflicts)
            'amount' => stripeAmountToMinor($balance_to_pay, $invoice_currency_code), // Times by 100 as Stripe expects values in cents - round before truncating so float representation error can't undercharge by a cent
            'currency' => $invoice_currency_code,
            'customer' => $payment_provider_client,
            'payment_method' => $saved_payment_method,
            'off_session' => true,
            'confirm' => true,
            'description' => $pi_description,
            'metadata' => [
                'itflow_client_id' => $client_id,
                'itflow_client_name' => $client_name,
                'itflow_invoice_number' => $invoice_prefix . $invoice_number,
                'itflow_invoice_id' => $invoice_id,
                'itflow_install' => stripeInstallMarker(),
                'rivet_attempt_key' => $charge_claim['key'],
            ]
        ], !empty($charge_claim['reused']));

        // Get details from PI
        $pi_id = sanitizeInput($payment_intent->id);
        $pi_date = date('Y-m-d', $payment_intent->created);
        $pi_amount_paid = stripeAmountFromMinor($payment_intent->amount_received, $payment_intent->currency);
        $pi_currency = strtoupper(sanitizeInput($payment_intent->currency));
        $pi_livemode = $payment_intent->livemode;
        chargeAttemptStoreResult($mysqli, $charge_attempt_id, $payment_intent->status, $pi_id);   // MSP-DS-166: pending (ACH) / failed / succeeded-not-yet-recorded

    } catch (Exception $e) {
        $payment_intent = null;
        chargeAttemptStoreException($mysqli, $charge_attempt_id, $e);   // a timeout keeps the attempt (and its key) claimed
        $error = $e->getMessage();
        error_log("Stripe payment error - encountered exception during payment intent for invoice ID $invoice_id / $invoice_prefix$invoice_number: $error");
        logApp("Stripe", "error", "Exception during PI for invoice ID $invoice_id: $error");
    }

    if ($payment_intent && $payment_intent->status == "succeeded" && moneyToCents($balance_to_pay) === moneyToCents($pi_amount_paid)) {

        // Record the payment first, exactly once per PaymentIntent (the webhook may have recorded it already)
        try {
            $stripe_payment_id = insertStripePaymentOnce($mysqli, $pi_date, $pi_amount_paid, $pi_currency, $account_id, 'Stripe', $pi_id, $invoice_id);
            chargeAttemptFinish($mysqli, $charge_attempt_id, 'succeeded');
        } catch (\Throwable $e) {
            // R2 MONEY: charged at Stripe, invoice lock timed out: the webhook records it; leave the attempt claimed
            error_log("Stripe payment $pi_id for invoice $invoice_id taken but not recorded now: " . $e->getMessage());
            logApp("Stripe", "error", "Payment $pi_id for invoice ID $invoice_id was taken at Stripe but could not be recorded now (" . $e->getMessage() . "); the webhook will record it");
            flash_alert("The card was charged but the invoice was busy, so the payment is not recorded yet. The Stripe webhook will record it; do not charge again.", 'error');
            redirect();
        }
        if (!$stripe_payment_id) {
            flash_alert("Payment already recorded", 'info');
            redirect();
        }

        // Update Invoice Status
        $stripe_final_status = stripePaymentFinalStatus($mysqli, $invoice_id, $pi_id);
        $payment_needs_review = stripePaymentNeedsReview();   // R5: money on an invoice that is no longer payable is recorded and billing was told: no receipt, 'Invoice Paid' notice or event
        mysqli_query($mysqli, "INSERT INTO history SET history_status = '$stripe_final_status', history_description = 'Online Payment added (agent)', history_invoice_id = $invoice_id");

        // Enqueue a one-way push of this payment to the accounting provider.
        enqueueAccountingSync($mysqli, 'payment', intval($stripe_payment_id));

        // Email receipt
        if ((!empty($config_smtp_host) || !empty($config_smtp_provider)) && !$payment_needs_review) {
            $subject = "Payment Received - Invoice $invoice_prefix$invoice_number";
            $body = "Hello $contact_name,<br><br>We have received online payment for the amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " for invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a>. Please keep this email as a receipt for your records.<br><br>Amount Paid: " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . "<br><br>Thank you for your business!<br><br><br>--<br>$company_name - Billing Department<br>$config_invoice_from_email<br>$company_phone";

            // Queue Mail
            $data = [
                [
                    'from' => $config_invoice_from_email,
                    'from_name' => $config_invoice_from_name,
                    'recipient' => $contact_email,
                    'recipient_name' => $contact_name,
                    'subject' => $subject,
                    'body' => $body,
                ]
            ];

            // Email the internal notification address too
            if (!empty($config_invoice_paid_notification_email)) {
                $subject = "Payment Received - $client_name - Invoice $invoice_prefix$invoice_number";
                $body = "Hello, <br><br>This is a notification that an invoice has been paid in RivetMSP. Below is a copy of the receipt sent to the client:-<br><br>--------<br><br>Hello $contact_name,<br><br>We have received online payment for the amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " for invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a>. Please keep this email as a receipt for your records.<br><br>Amount Paid: " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . "<br><br>Thank you for your business!<br><br><br>--<br>$company_name - Billing Department<br>$config_invoice_from_email<br>$company_phone";

                $data[] = [
                    'from' => $config_invoice_from_email,
                    'from_name' => $config_invoice_from_name,
                    'recipient' => $config_invoice_paid_notification_email,
                    'recipient_name' => $contact_name,
                    'subject' => $subject,
                    'body' => $body,
                ];
            }

            $mail = addToMailQueue($data);

            // Email Logging
            $email_id = mysqli_insert_id($mysqli);
            mysqli_query($mysqli,"INSERT INTO history SET history_status = 'Sent', history_description = 'Payment Receipt sent to mail queue ID: $email_id!', history_invoice_id = $invoice_id");
            logAction("Invoice", "Payment", "Payment receipt for invoice $invoice_prefix$invoice_number queued to $contact_email Email ID: $email_id", $client_id, $invoice_id);
        }

        // Log info
        $extended_log_desc = '';
        if (!$pi_livemode) {
            $extended_log_desc = '(DEV MODE)';
        }

        // Create Stripe payment gateway fee as an expense (if configured)
        if ($expense_vendor_id > 0 && $expense_category_id > 0) {
            $gateway_fee = round($invoice_amount * $expense_percentage_fee + $expense_flat_fee, 2);
            mysqli_query($mysqli,"INSERT INTO expenses SET expense_date = '$pi_date', expense_amount = $gateway_fee, expense_currency_code = '$invoice_currency_code', expense_account_id = $account_id, expense_vendor_id = $expense_vendor_id, expense_client_id = $client_id, expense_category_id = $expense_category_id, expense_description = 'Stripe Transaction for Invoice $invoice_prefix$invoice_number In the Amount of $balance_to_pay', expense_reference = 'Stripe - $pi_id $extended_log_desc'");
        }

        // Notify/log
        if (!$payment_needs_review) { appNotify("Invoice Paid", "Invoice $invoice_prefix$invoice_number automatically paid", "/agent/invoice.php?invoice_id=$invoice_id", $client_id); }
        logAction("Invoice", "Payment", "$session_name initiated Stripe payment amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " added to invoice $invoice_prefix$invoice_number - $pi_id $extended_log_desc", $client_id, $invoice_id);
        if (!$payment_needs_review) { customAction('invoice_pay', $invoice_id); }

        flash_alert("Payment amount <strong>" . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . "</strong> added");

        redirect();

    } elseif ($payment_intent && $payment_intent->status == 'processing') {
        // MSP-DS-32: a bank (ACH) debit is accepted and settles days later: not a failure, and the attempt stays 'pending' so nobody charges it again;
        // the webhook records the payment (or fails the attempt) when Stripe reports the result.
        mysqli_query($mysqli, "INSERT INTO history SET history_status = 'Payment pending', history_description = 'Bank payment submitted and processing (not yet settled). Stripe PaymentIntent $pi_id', history_invoice_id = $invoice_id");
        logAction("Invoice", "Payment", "Bank payment for invoice $invoice_prefix$invoice_number submitted and processing - $pi_id", $client_id, $invoice_id);
        flash_alert("Bank payment submitted. It is processing and will be recorded when it clears; do not pay this invoice again", 'info');

        redirect();

    } else {
        if ($payment_intent && $payment_intent->status == 'succeeded') {
            // money was taken but the amount differs from the balance claimed: keep the attempt closed (no second charge) and flag it
            chargeAttemptFinish($mysqli, $charge_attempt_id, 'succeeded', 'amount received differs from the balance charged');
            appNotify("Invoice Payment Needs Review", "Stripe took a payment for invoice $invoice_prefix$invoice_number ($pi_id) whose amount differs from the balance; it was not recorded. Check it in Stripe.", "/agent/invoice.php?invoice_id=$invoice_id", $client_id);
        }
        mysqli_query($mysqli, "INSERT INTO history SET history_status = 'Payment failed', history_description = 'Stripe pay failed due to payment error', history_invoice_id = $invoice_id");

        logAction("Invoice", "Payment", "Failed online payment amount of invoice $invoice_prefix$invoice_number due to Stripe payment error", $client_id, $invoice_id);
        flash_alert("Payment failed", 'error');

        redirect();
    }

}

/*
if (isset($_GET['add_payment_stripe'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_sales', 2);
    enforceUserPermission('module_financial', 2);

    $invoice_id = intval($_GET['invoice_id']);

    // Get invoice details
    $sql = mysqli_query($mysqli,"SELECT * FROM invoices
            LEFT JOIN clients ON invoice_client_id = client_id
            LEFT JOIN contacts ON clients.client_id = contacts.contact_client_id AND contact_primary = 1
            WHERE invoice_id = $invoice_id"
    );
    $row = mysqli_fetch_assoc($sql);
    $invoice_number = intval($row['invoice_number']);
    $invoice_status = sanitizeInput($row['invoice_status']);
    $invoice_amount = floatval($row['invoice_amount']);
    $invoice_prefix = sanitizeInput($row['invoice_prefix']);
    $invoice_number = intval($row['invoice_number']);
    $invoice_url_key = sanitizeInput($row['invoice_url_key']);
    $invoice_currency_code = sanitizeInput($row['invoice_currency_code']);
    $client_id = intval($row['client_id']);
    $client_name = sanitizeInput($row['client_name']);
    $contact_name = sanitizeInput($row['contact_name']);
    $contact_email = sanitizeInput($row['contact_email']);
    $contact_phone = sanitizeInput(formatPhoneNumber($row['contact_phone'], $row['contact_phone_country_code']));
    $contact_extension = preg_replace("/[^0-9]/", '',$row['contact_extension']);
    $contact_mobile = sanitizeInput(formatPhoneNumber($row['contact_mobile'], $row['contact_mobile_country_code']));

    // Get ITFlow company details
    $sql = mysqli_query($mysqli,"SELECT * FROM companies WHERE company_id = 1");
    $row = mysqli_fetch_assoc($sql);
    $company_name = sanitizeInput($row['company_name']);
    $company_country = sanitizeInput($row['company_country']);
    $company_address = sanitizeInput($row['company_address']);
    $company_city = sanitizeInput($row['company_city']);
    $company_state = sanitizeInput($row['company_state']);
    $company_zip = sanitizeInput($row['company_zip']);
    $company_phone = sanitizeInput(formatPhoneNumber($row['company_phone'], $row['company_phone_country_code']));
    $company_email = sanitizeInput($row['company_email']);
    $company_website = sanitizeInput($row['company_website']);

    // Sanitize Config vars from get_settings.php
    $config_invoice_from_name = sanitizeInput($config_invoice_from_name);
    $config_invoice_from_email = sanitizeInput($config_invoice_from_email);

    // Get Client Stripe details
    $stripe_client_details = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM client_stripe WHERE client_id = $client_id LIMIT 1"));
    $stripe_id = sanitizeInput($stripe_client_details['stripe_id']);
    $stripe_pm = sanitizeInput($stripe_client_details['stripe_pm']);

    // Sanity checks
    if (empty($config_stripe_enable) || !$stripe_id || !$stripe_pm) {
        flash_alert("Stripe not enabled or no client card saved", 'error');
        redirect();
    } elseif ($invoice_status !== 'Sent' && $invoice_status !== 'Viewed') {
        flash_alert("Invalid invoice state (draft/partial/paid/not billable)", 'error');
        redirect();
    } elseif ($invoice_amount == 0) {
        flash_alert("Invalid invoice amount", 'error');
        redirect();
    }

    // Initialize Stripe
    require_once __DIR__ . '/../plugins/stripe-php/init.php';
    $stripe = new \Stripe\StripeClient($config_stripe_secret);

    // MSP-DS-166 / MSP-DS-32: claim the charge (row-locked invoice, balance read under the lock, one shared idempotency key) BEFORE Stripe is called
    $charge_claim = chargeAttemptClaim($mysqli, $invoice_id, 'agent', 0, chargeAttemptStripeLookup($stripe));
    if (!$charge_claim['ok']) {
        flash_alert($charge_claim['message'], $charge_claim['reason'] === 'nothing_due' ? 'error' : 'warning');
        redirect();
    }
    $balance_to_pay = $charge_claim['balance'];   // MSP-INJ-26(a): the balance, not the invoice total
    $charge_attempt_id = $charge_claim['attempt_id'];
    $pi_description = "RivetMSP: $client_name payment of $invoice_currency_code $balance_to_pay for $invoice_prefix$invoice_number";

    // Create a payment intent
    try {
        $payment_intent = chargeAttemptSend(fn (array $charge_params) => $stripe->paymentIntents->create($charge_params, ['idempotency_key' => $charge_claim['key']]), [   // M5-7
            'amount' => stripeAmountToMinor($balance_to_pay, $invoice_currency_code), // Times by 100 as Stripe expects values in cents - round before truncating so float representation error can't undercharge by a cent
            'currency' => $invoice_currency_code,
            'customer' => $stripe_id,
            'payment_method' => $stripe_pm,
            'off_session' => true,
            'confirm' => true,
            'description' => $pi_description,
            'metadata' => [
                'itflow_client_id' => $client_id,
                'itflow_client_name' => $client_name,
                'itflow_invoice_number' => $invoice_prefix . $invoice_number,
                'itflow_invoice_id' => $invoice_id,
                'itflow_install' => stripeInstallMarker(),
                'rivet_attempt_key' => $charge_claim['key'],
            ]
        ], !empty($charge_claim['reused']));

        // Get details from PI
        $pi_id = sanitizeInput($payment_intent->id);
        $pi_date = date('Y-m-d', $payment_intent->created);
        $pi_amount_paid = stripeAmountFromMinor($payment_intent->amount_received, $payment_intent->currency);
        $pi_currency = strtoupper(sanitizeInput($payment_intent->currency));
        $pi_livemode = $payment_intent->livemode;
        chargeAttemptStoreResult($mysqli, $charge_attempt_id, $payment_intent->status, $pi_id);   // MSP-DS-166: pending (ACH) / failed / succeeded-not-yet-recorded

    } catch (Exception $e) {
        $payment_intent = null;
        chargeAttemptStoreException($mysqli, $charge_attempt_id, $e);   // a timeout keeps the attempt (and its key) claimed
        $error = $e->getMessage();
        error_log("Stripe payment error - encountered exception during payment intent for invoice ID $invoice_id / $invoice_prefix$invoice_number: $error");
        logApp("Stripe", "error", "Exception during PI for invoice ID $invoice_id: $error");
    }

    if ($payment_intent && $payment_intent->status == "succeeded" && moneyToCents($balance_to_pay) === moneyToCents($pi_amount_paid)) {

        // Record the payment first, exactly once per PaymentIntent (the webhook may have recorded it already)
        try {
            $stripe_payment_recorded = insertStripePaymentOnce($mysqli, $pi_date, $pi_amount_paid, $pi_currency, $config_stripe_account, 'Stripe', $pi_id, $invoice_id);
            chargeAttemptFinish($mysqli, $charge_attempt_id, 'succeeded');
        } catch (\Throwable $e) {
            error_log("Stripe payment $pi_id for invoice $invoice_id taken but not recorded now: " . $e->getMessage());
            logApp("Stripe", "error", "Payment $pi_id for invoice ID $invoice_id was taken at Stripe but could not be recorded now (" . $e->getMessage() . "); the webhook will record it");
            flash_alert("The card was charged but the invoice was busy, so the payment is not recorded yet. The Stripe webhook will record it; do not charge again.", 'error');
            redirect();
        }
        if (!$stripe_payment_recorded) {
            flash_alert("Payment already recorded", 'info');
            redirect();
        }

        // Update Invoice Status
        $stripe_final_status = stripePaymentFinalStatus($mysqli, $invoice_id, $pi_id);
        $payment_needs_review = stripePaymentNeedsReview();   // R5: money on an invoice that is no longer payable is recorded and billing was told: no receipt, 'Invoice Paid' notice or event
        mysqli_query($mysqli, "INSERT INTO history SET history_status = '$stripe_final_status', history_description = 'Online Payment added (agent)', history_invoice_id = $invoice_id");

        // Email receipt
        if ((!empty($config_smtp_host) || !empty($config_smtp_provider)) && !$payment_needs_review) {
            $subject = "Payment Received - Invoice $invoice_prefix$invoice_number";
            $body = "Hello $contact_name,<br><br>We have received online payment for the amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " for invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a>. Please keep this email as a receipt for your records.<br><br>Amount Paid: " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . "<br><br>Thank you for your business!<br><br><br>--<br>$company_name - Billing Department<br>$config_invoice_from_email<br>$company_phone";

            // Queue Mail
            $data = [
                [
                    'from' => $config_invoice_from_email,
                    'from_name' => $config_invoice_from_name,
                    'recipient' => $contact_email,
                    'recipient_name' => $contact_name,
                    'subject' => $subject,
                    'body' => $body,
                ]
            ];

            // Email the internal notification address too
            if (!empty($config_invoice_paid_notification_email)) {
                $subject = "Payment Received - $client_name - Invoice $invoice_prefix$invoice_number";
                $body = "Hello, <br><br>This is a notification that an invoice has been paid in RivetMSP. Below is a copy of the receipt sent to the client:-<br><br>--------<br><br>Hello $contact_name,<br><br>We have received online payment for the amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " for invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a>. Please keep this email as a receipt for your records.<br><br>Amount Paid: " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . "<br><br>Thank you for your business!<br><br><br>--<br>$company_name - Billing Department<br>$config_invoice_from_email<br>$company_phone";

                $data[] = [
                    'from' => $config_invoice_from_email,
                    'from_name' => $config_invoice_from_name,
                    'recipient' => $config_invoice_paid_notification_email,
                    'recipient_name' => $contact_name,
                    'subject' => $subject,
                    'body' => $body,
                ];
            }

            $mail = addToMailQueue($data);

            // Email Logging
            $email_id = mysqli_insert_id($mysqli);
            mysqli_query($mysqli,"INSERT INTO history SET history_status = 'Sent', history_description = 'Payment Receipt sent to mail queue ID: $email_id!', history_invoice_id = $invoice_id");
            logAction("Invoice", "Payment", "Payment receipt for invoice $invoice_prefix$invoice_number queued to $contact_email Email ID: $email_id", $client_id, $invoice_id);
        }

        // Log info
        $extended_log_desc = '';
        if (!$pi_livemode) {
            $extended_log_desc = '(DEV MODE)';
        }

        // Create Stripe payment gateway fee as an expense (if configured)
        if ($config_stripe_expense_vendor > 0 && $config_stripe_expense_category > 0) {
            $gateway_fee = round($invoice_amount * $config_stripe_percentage_fee + $config_stripe_flat_fee, 2);
            mysqli_query($mysqli,"INSERT INTO expenses SET expense_date = '$pi_date', expense_amount = $gateway_fee, expense_currency_code = '$invoice_currency_code', expense_account_id = $config_stripe_account, expense_vendor_id = $config_stripe_expense_vendor, expense_client_id = $client_id, expense_category_id = $config_stripe_expense_category, expense_description = 'Stripe Transaction for Invoice $invoice_prefix$invoice_number In the Amount of $balance_to_pay', expense_reference = 'Stripe - $pi_id $extended_log_desc'");
        }

        // Notify/log
        if (!$payment_needs_review) { appNotify("Invoice Paid", "Invoice $invoice_prefix$invoice_number automatically paid", "invoice.php?invoice_id=$invoice_id", $client_id); }
        logAction("Invoice", "Payment", "$session_name initiated Stripe payment amount of " . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . " added to invoice $invoice_prefix$invoice_number - $pi_id $extended_log_desc", $client_id, $invoice_id);
        if (!$payment_needs_review) { customAction('invoice_pay', $invoice_id); }

        flash_alert("Payment amount <strong>" . numfmt_format_currency($currency_format, $invoice_amount, $invoice_currency_code) . "</strong> added");

        redirect();

    } else {
        mysqli_query($mysqli, "INSERT INTO history SET history_status = 'Payment failed', history_description = 'Stripe pay failed due to payment error', history_invoice_id = $invoice_id");

        logAction("Invoice", "Payment", "Failed online payment amount of invoice $invoice_prefix$invoice_number due to Stripe payment error", $client_id, $invoice_id);
        flash_alert("Payment failed", 'error');

        redirect();
    }

}
*/

if (isset($_POST['add_bulk_payment'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_sales', 2);
    enforceUserPermission('module_financial', 2);

    $client_id = intval($_POST['client_id']);
    $date = sanitizeInput($_POST['date']);
    $account = intval($_POST['account']);
    $currency_code = '';   // MSP-MONEY-7: never taken from the form; each payment carries its invoice's currency
    $payment_method = sanitizeInput($_POST['payment_method']);
    $reference = sanitizeInput($_POST['reference']);
    $email_receipt = intval($_POST['email_receipt'] ?? 0);
    $email_body_invoices = '';
    $applied_payment_ids = [];
    $alert_message = '';

    enforceClientAccess();

    // Amount must be a number greater than zero (nightly MSP-5). Working in integer cents from here on.
    $valid_amount = parsePositiveMoney($_POST['amount'] ?? null);
    if ($valid_amount === null) {
        flash_alert("Payment amount must be greater than zero", 'error');
        redirect();
    }
    $bulk_payment_amount_static = $valid_amount;
    $bulk_cents_left = moneyToCents($valid_amount);

    // The balance field submitted by the form is client-controlled and never trusted: balances are recomputed here under
    // row locks, so two simultaneous submits cannot both spend the same balance.
    beginMoneyTransaction($mysqli);   // R3: READ COMMITTED (see billing_guards.php)

    // Only invoices open for payment (not Draft, Paid, Cancelled or Non-Billable), balance computed in SQL
    $result_invoices = mysqli_query($mysqli,
        "SELECT invoice_id, invoice_prefix, invoice_number, invoice_amount, invoice_status, invoice_url_key, invoice_currency_code,
            invoice_amount - IFNULL((SELECT SUM(payment_amount) FROM payments WHERE payment_invoice_id = invoice_id), 0) AS invoice_balance
         FROM invoices
         WHERE invoice_client_id = $client_id
         AND invoice_status IN ('Sent', 'Viewed', 'Partial', 'Overdue')
         ORDER BY invoice_number ASC
         FOR UPDATE");

    $open_invoices = [];
    $total_balance_cents = 0;
    while ($inv = mysqli_fetch_assoc($result_invoices)) {
        $inv['balance_cents'] = moneyToCents($inv['invoice_balance']);
        if ($inv['balance_cents'] <= 0) {
            continue;
        }
        $total_balance_cents += $inv['balance_cents'];
        $open_invoices[] = $inv;
    }

    // MSP-MONEY-7: account and date are checked like a single payment; one payment cannot be spread across invoices in different currencies.
    // R3 M2: the payment applies to the currency the form posts (field "currency", chosen from the currencies of the client's open invoices). It is checked against the
    // open invoices and NEVER defaulted to the company currency: with several currencies open and none posted the payment is refused (an old form that posts none still
    // works for a client with one currency), and a posted currency with no open invoice is refused instead of being applied to another currency.
    $bulk_currencies = array_values(array_unique(array_map(fn ($i) => strtoupper((string) $i['invoice_currency_code']), $open_invoices)));
    $bulk_multi_issue = null;
    $bulk_pick = strtoupper(trim((string) ($_POST['currency'] ?? '')));
    if ($bulk_pick !== '' && !in_array($bulk_pick, $bulk_currencies, true)) {
        $bulk_multi_issue = 'This client has no open invoice in ' . htmlspecialchars(mb_substr($bulk_pick, 0, 10), ENT_QUOTES, 'UTF-8') . ' (open: ' . (implode(', ', $bulk_currencies) ?: 'none') . '); choose the currency of the payment.';
    } elseif ($bulk_pick === '' && count($bulk_currencies) > 1) {
        $bulk_multi_issue = 'This client has open invoices in several currencies (' . implode(', ', $bulk_currencies) . '); choose the currency of the payment.';
    } elseif ($bulk_pick !== '') {
        $open_invoices = array_values(array_filter($open_invoices, fn ($i) => strtoupper((string) $i['invoice_currency_code']) === $bulk_pick));
        $total_balance_cents = array_sum(array_column($open_invoices, 'balance_cents'));
        $bulk_currencies = [$bulk_pick];
    }
    if (($issue = paymentAccountIssue($mysqli, $account) ?? paymentDateIssue($_POST['date'] ?? '') ?? $bulk_multi_issue) !== null) {
        mysqli_rollback($mysqli);
        flash_alert($issue, 'error');
        redirect();
    }
    $currency_code = sanitizeInput($bulk_currencies[0] ?? '');

    // Check if the payment exceeds the client's real outstanding balance
    if ($bulk_cents_left > $total_balance_cents) {
        mysqli_rollback($mysqli);
        flash_alert("Payment exceeds Client Balance.", 'error');
        redirect();
    }

    // Loop Through Each Invoice
    foreach ($open_invoices as $row) {
        if ($bulk_cents_left <= 0) {
            break; // No payment amount is left
        }

        $invoice_id = intval($row['invoice_id']);
        $invoice_prefix = sanitizeInput($row['invoice_prefix']);
        $invoice_number = intval($row['invoice_number']);
        $invoice_url_key = sanitizeInput($row['invoice_url_key']);

        $payment_cents = min($bulk_cents_left, $row['balance_cents']);
        $invoice_status = ($payment_cents >= $row['balance_cents']) ? "Paid" : "Partial";
        $bulk_cents_left -= $payment_cents;

        $invoice_balance = $row['balance_cents'] / 100;
        $payment_amount = $payment_cents / 100;
        $remaining_invoice_balance = ($row['balance_cents'] - $payment_cents) / 100;

        // Add Payment
        mysqli_query($mysqli, "INSERT INTO payments (payment_date, payment_amount, payment_currency_code, payment_account_id, payment_method, payment_reference, payment_invoice_id) VALUES ('{$date}', {$payment_amount}, '{$currency_code}', {$account}, '{$payment_method}', '{$reference}', {$invoice_id})");
        $payment_id = mysqli_insert_id($mysqli);

        // Update Invoice Status
        mysqli_query($mysqli, "UPDATE invoices SET invoice_status = '{$invoice_status}' WHERE invoice_id = {$invoice_id}");

        // Add Payment to History
        mysqli_query($mysqli, "INSERT INTO history (history_status, history_description, history_invoice_id) VALUES ('{$invoice_status}', 'Payment added', {$invoice_id})");

        // Add to Email Body Invoice Portion
        $email_body_invoices .= "<br>Invoice <a href='https://$config_base_url/guest/guest_view_invoice.php?invoice_id=$invoice_id&url_key=$invoice_url_key'>$invoice_prefix$invoice_number</a> - Outstanding Amount: " . numfmt_format_currency($currency_format, $invoice_balance, $currency_code) . " - Payment Applied: " . numfmt_format_currency($currency_format, $payment_amount, $currency_code) . " - New Balance: " . numfmt_format_currency($currency_format, $remaining_invoice_balance, $currency_code);

        $applied_payment_ids[] = [$invoice_id, $payment_id];

    } // End Invoice Loop

    mysqli_commit($mysqli);

    // Side effects only after the payments are committed
    foreach ($applied_payment_ids as [$applied_invoice_id, $applied_payment_id]) {
        customAction('invoice_pay', $applied_invoice_id);

        // Enqueue a one-way push of this payment to the accounting provider.
        enqueueAccountingSync($mysqli, 'payment', $applied_payment_id);
    }

    // Send Email
    if ($email_receipt == 1) {

        // Get Client / Contact Info
        $sql_client = mysqli_query($mysqli,"SELECT * FROM clients
            LEFT JOIN contacts ON clients.client_id = contacts.contact_client_id
            AND contact_primary = 1
            WHERE client_id = $client_id"
        );

        $row = mysqli_fetch_assoc($sql_client);
        $client_name = sanitizeInput($row['client_name']);
        $contact_name = sanitizeInput($row['contact_name']);
        $contact_email = sanitizeInput($row['contact_email']);

        $sql_company = mysqli_query($mysqli,"SELECT company_name, company_phone, company_phone_country_code FROM companies WHERE company_id = 1");
        $row = mysqli_fetch_assoc($sql_company);

        $company_name = sanitizeInput($row['company_name']);
        $company_phone = sanitizeInput(formatPhoneNumber($row['company_phone'], $row['company_phone_country_code']));

        // Sanitize Config vars from get_settings.php
        $config_invoice_from_name = sanitizeInput($config_invoice_from_name);
        $config_invoice_from_email = sanitizeInput($config_invoice_from_email);

        $subject = "Payment Received - Multiple Invoices";
        $body = "Hello $contact_name,<br><br>Thank you for your payment of " . numfmt_format_currency($currency_format, $bulk_payment_amount_static, $currency_code) . " We\'ve applied your payment to the following invoices, updating their balances accordingly:<br><br>$email_body_invoices<br><br><br>We appreciate your continued business!<br><br>Sincerely,<br>$company_name - Billing<br>$config_invoice_from_email<br>$company_phone";

        // Queue Mail
        mysqli_query($mysqli, "INSERT INTO email_queue SET email_recipient = '$contact_email', email_recipient_name = '$contact_name', email_from = '$config_invoice_from_email', email_from_name = '$config_invoice_from_name', email_subject = '$subject', email_content = '$body'");

        // Get Email ID for reference
        $email_id = mysqli_insert_id($mysqli);

        // Email Logging
        logAction("Payment", "Email", "Bulk Payment receipt for multiple Invoices queued to $contact_email Email ID: $email_id", $client_id);

        $alert_message .= "Email receipt queued and ";

    } // End Email

    logAction("Invoice", "Payment", "Bulk Payment amount of " . numfmt_format_currency($currency_format, $bulk_payment_amount_static, $currency_code) . " applied to multiple invoices", $client_id);

    flash_alert("$alert_message Bulk Payment added (" . htmlspecialchars($currency_code, ENT_QUOTES, 'UTF-8') . ")");

    redirect();

}

if (isset($_GET['delete_payment'])) {

    validateCSRFToken($_GET['csrf_token']);

    // MSP-INJ-26(d): deleting a payment reopens a paid invoice, so it needs the same level as editing one (3/3), not 2/2
    enforceUserPermission('module_sales', 3);
    enforceUserPermission('module_financial', 3);

    $payment_id = intval($_GET['delete_payment']);

    // payments has no client column: resolve the client through the invoice (payments has no client of its own), so the
    // per-client access check below really applies (nightly MSP-5)
    $row = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT payment_invoice_id, payment_amount, invoice_client_id FROM payments
         LEFT JOIN invoices ON payment_invoice_id = invoice_id WHERE payment_id = $payment_id LIMIT 1"));
    if (!$row || $row['invoice_client_id'] === null) {
        flash_alert("Payment not found", 'error');
        redirect();
    }
    $invoice_id = intval($row['payment_invoice_id']);
    $deleted_payment_amount = floatval($row['payment_amount']);
    $client_id = intval($row['invoice_client_id']);

    enforceClientAccess();

    // MSP-MONEY-4: serialise with add_payment / edit_invoice on the invoice row, and read the payment again under the lock
    beginMoneyTransaction($mysqli);   // R3: READ COMMITTED (see billing_guards.php)
    mysqli_query($mysqli, "SELECT invoice_id FROM invoices WHERE invoice_id = $invoice_id FOR UPDATE");
    $again = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payment_amount, payment_date, payment_account_id FROM payments WHERE payment_id = $payment_id"));
    if (!$again) {
        mysqli_rollback($mysqli);
        flash_alert("Payment not found", 'error');
        redirect();
    }
    $deleted_payment_amount = floatval($again['payment_amount']);

    //Add up all the payments for the invoice and get the total amount paid to the invoice
    $sql_total_payments_amount = mysqli_query($mysqli,"SELECT SUM(payment_amount) AS total_payments_amount FROM payments WHERE payment_invoice_id = $invoice_id");
    $row = mysqli_fetch_assoc($sql_total_payments_amount);
    $total_payments_amount = floatval($row['total_payments_amount']);

    // Get the invoice total and details
    $sql = mysqli_query($mysqli,"SELECT * FROM invoices WHERE invoice_id = $invoice_id");
    $row = mysqli_fetch_assoc($sql);
    $invoice_prefix = sanitizeInput($row['invoice_prefix']);
    $invoice_number = intval($row['invoice_number']);
    $invoice_amount = floatval($row['invoice_amount']);

    //Calculate the Invoice balance
    $invoice_balance = $invoice_amount - $total_payments_amount + $deleted_payment_amount;

    //Determine if invoice has been paid
    // (compared in cents, never float ==)
    $invoice_status = (moneyToCents($invoice_balance) <= 0) ? "Paid" : "Partial";
    // Nothing left paid after this deletion: the invoice is simply outstanding again, not "Partial"
    if (moneyToCents($total_payments_amount - $deleted_payment_amount) <= 0) {
        $invoice_status = (moneyToCents($invoice_balance) <= 0) ? "Paid" : "Sent";
    }

    //Update Invoice Status
    mysqli_query($mysqli,"UPDATE invoices SET invoice_status = '$invoice_status' WHERE invoice_id = $invoice_id");

    //Add Payment to History
    mysqli_query($mysqli,"INSERT INTO history SET history_status = '$invoice_status', history_description = 'Payment deleted', history_invoice_id = $invoice_id");

    mysqli_query($mysqli,"DELETE FROM payments WHERE payment_id = $payment_id");
    mysqli_commit($mysqli);

    // MSP-MONEY-2: what was deleted goes into the audit trail (the amount, date and account are gone from the database after this)
    logAction("Payment", "Delete", "$session_name deleted Payment of " . numfmt_format_currency($currency_format, $deleted_payment_amount, $session_company_currency) . " on Invoice $invoice_prefix$invoice_number", $client_id, $invoice_id, [
        'payment_id' => $payment_id, 'audit_entity_id' => $payment_id, 'invoice_id' => $invoice_id, 'old' => ['amount' => $deleted_payment_amount, 'date' => (string) $again['payment_date'], 'account_id' => (int) $again['payment_account_id']], 'invoice_status_after' => $invoice_status,
    ]);
    logAction("Invoice", "Edit", "$session_name deleted Payment on Invoice $invoice_prefix$invoice_number", $client_id, $invoice_id);

    flash_alert("Payment deleted", 'error');
    if (!empty($config_stripe_enable)) {
       flash_alert("Payment deleted - Stripe payments must be manually refunded in Stripe", 'error');
    }

    redirect();

}

if (isset($_POST['export_payments_csv'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_financial');

    if ($_POST['client_id']) {
        $client_id = intval($_POST['client_id']);
        $client_query = "AND invoice_client_id = $client_id";
        $client_name = getFieldById('clients', $client_id, 'client_name');
        $file_name_prepend = "$client_name-";
        enforceClientAccess();
    } else {
        $client_query = '1=1';
        $client_name = '';
        $file_name_prepend = "$session_company_name-";
    }

    $sql = mysqli_query($mysqli,"SELECT * FROM payments LEFT JOIN invoices ON invoice_id = payment_invoice_id LEFT JOIN clients ON client_id = invoice_client_id WHERE $client_query $access_permission_query ORDER BY payment_date ASC");

    $num_rows = mysqli_num_rows($sql);

    if ($num_rows > 0) {
        $delimiter = ",";
        $enclosure = '"';
        $escape    = '';   // empty: plain RFC 4180 quoting; a backslash escape lets  x\",=2+5  split into a formula cell (MSP-DS-99, review R21)
        $filename = sanitize_filename($file_name_prepend . "Payments-" . date('Y-m-d_H-i-s') . ".csv");

        //create a file pointer
        $f = fopen('php://memory', 'w');

        //set column headers
        $fields = array('Payment Date', 'Invoice Date', 'Invoice Number', 'Invoice Amount', 'Payment Amount', 'Payment Method', 'Reference');
        fputcsv($f, $fields, $delimiter, $enclosure, $escape);

        //output each row of the data, format line as csv and write to file pointer
        while($row = $sql->fetch_assoc()){
            $lineData = array($row['payment_date'], $row['invoice_date'], $row['invoice_prefix'] . $row['invoice_number'], $row['invoice_amount'], $row['payment_amount'], $row['payment_method'], $row['payment_reference']);
            fputcsv($f, csvSafeRow($lineData), $delimiter, $enclosure, $escape);
        }

        //move back to beginning of file
        fseek($f, 0);

        //set headers to download file rather than displayed
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '";');

        //output all remaining data on a file pointer
        fpassthru($f);
    }

    logAction("Payments", "Export", "$session_name exported $num_rows payments to CSV file");

    exit;

}
