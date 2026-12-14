<?php

require_once '../../../includes/modal_header.php';

$client_id = intval($_GET['client_id']);
enforceClientAccess($client_id);

$sql = mysqli_query(
    $mysqli,
    "SELECT * FROM clients
    LEFT JOIN contacts ON clients.client_id = contacts.contact_client_id AND contact_primary = 1
    WHERE client_id = $client_id"
);

$row = mysqli_fetch_assoc($sql);
$client_name = nullable_htmlentities($row['client_name']);
$client_currency_code = nullable_htmlentities($row['client_currency_code']);
$client_currency_raw = (string) $row['client_currency_code'];
$contact_name = nullable_htmlentities($row['contact_name']);
$contact_email = nullable_htmlentities($row['contact_email']);

// R3 M2: the balance is worked out PER CURRENCY over the same invoices the handler applies a batch payment to (open for payment, balance above zero), so the
// amount offered always belongs to one currency and the payment goes to that currency's invoices.
$sql_open = mysqli_query($mysqli, "SELECT invoice_currency_code,
        invoice_amount - IFNULL((SELECT SUM(payment_amount) FROM payments WHERE payment_invoice_id = invoice_id), 0) AS invoice_balance
    FROM invoices WHERE invoice_client_id = $client_id AND invoice_status IN ('Sent', 'Viewed', 'Partial', 'Overdue')");
$balances = [];   // currency => balance in cents
while ($inv = mysqli_fetch_assoc($sql_open)) {
    $cents = moneyToCents($inv['invoice_balance']);
    if ($cents > 0) {
        $cur = strtoupper((string) $inv['invoice_currency_code']);
        $balances[$cur] = ($balances[$cur] ?? 0) + $cents;
    }
}
ksort($balances);
// Default: the client's own currency when it has open invoices, else the company currency, else the first one
$default_currency = array_key_first($balances);
foreach ([strtoupper((string) $row['client_currency_code']), strtoupper((string) $session_company_currency)] as $candidate) {
    if (isset($balances[$candidate])) {
        $default_currency = $candidate;
        break;
    }
}
$balance = $default_currency !== null ? $balances[$default_currency] / 100 : 0;

ob_start();

?>

<div class="modal-header bg-dark">
    <h5 class="modal-title"><i class="fa fa-fw fa-credit-card me-2"></i>Make Batch Payment</h5>
    <button type="button" class="close text-white" data-bs-dismiss="modal">
        <span>&times;</span>
    </button>
</div>
<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <input type="hidden" name="client_id" value="<?php echo $client_id; ?>">
    <input type="hidden" name="balance" value="<?php echo $balance; ?>">
    <div class="modal-body">

        <div class="alert alert-info">
            <h5>Batch Payment Notice</h5>
            Batch Payment will settle invoices in order from the oldest to the newest.
        </div>

        <div class="form-row">
            <div class="col-md">

                <div class="form-group">
                    <label>Date <strong class="text-danger">*</strong></label>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><i class="fa fa-fw fa-calendar"></i></span>
                        </div>
                        <input type="date" class="form-control" name="date" max="2999-12-31" value="<?php echo date("Y-m-d"); ?>" required>
                    </div>
                </div>

            </div>

            <div class="col-md">

                <div class="form-group">
                    <label>Amount <strong class="text-danger">*</strong></label>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><i class="fa fa-fw fa-dollar-sign"></i></span>
                        </div>
                        <input type="text" class="form-control" inputmode="decimal" pattern="[0-9]*\.?[0-9]{0,2}" name="amount" id="bulk_amount" value="<?php echo number_format($balance, 2, '.', ''); ?>" placeholder="0.00" required>
                    </div>
                </div>

            </div>

        </div>

        <div class="form-group">
            <label>Currency <strong class="text-danger">*</strong></label>
            <select class="form-control" name="currency" id="bulk_currency" required>
                <?php if (!$balances) { ?>
                    <option value="">- No open invoices -</option>
                <?php } ?>
                <?php foreach ($balances as $cur => $cents) { ?>
                    <option value="<?php echo nullable_htmlentities($cur); ?>" data-balance="<?php echo number_format($cents / 100, 2, '.', ''); ?>"<?php if ($cur === $default_currency) { echo ' selected'; } ?>><?php echo nullable_htmlentities($cur); ?> - open balance <?php echo number_format($cents / 100, 2); ?></option>
                <?php } ?>
            </select>
            <small class="text-muted">The payment is applied to this currency's open invoices only, oldest first.</small>
        </div>
        <script>
            document.getElementById('bulk_currency').addEventListener('change', function () {
                var o = this.options[this.selectedIndex];
                if (o && o.dataset.balance) { document.getElementById('bulk_amount').value = o.dataset.balance; }
            });
        </script>

        <div class="form-group">
            <label>Account <strong class="text-danger">*</strong></label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-fw fa-piggy-bank"></i></span>
                </div>
                <select class="form-control select2" name="account" required>
                    <option value="">- Select an Account -</option>
                    <?php

                    $sql = mysqli_query($mysqli, "SELECT * FROM accounts WHERE account_archived_at IS NULL ORDER BY account_name ASC");
                    while ($row = mysqli_fetch_assoc($sql)) {
                        $account_id = intval($row['account_id']);
                        $account_name = nullable_htmlentities($row['account_name']);
                        $opening_balance = floatval($row['opening_balance']);

                        $sql_payments = mysqli_query($mysqli, "SELECT SUM(payment_amount) AS total_payments FROM payments WHERE payment_account_id = $account_id");
                        $row = mysqli_fetch_assoc($sql_payments);
                        $total_payments = floatval($row['total_payments']);

                        $sql_revenues = mysqli_query($mysqli, "SELECT SUM(revenue_amount) AS total_revenues FROM revenues WHERE revenue_account_id = $account_id");
                        $row = mysqli_fetch_assoc($sql_revenues);
                        $total_revenues = floatval($row['total_revenues']);

                        $sql_expenses = mysqli_query($mysqli, "SELECT SUM(expense_amount) AS total_expenses FROM expenses WHERE expense_account_id = $account_id");
                        $row = mysqli_fetch_assoc($sql_expenses);
                        $total_expenses = floatval($row['total_expenses']);

                        $account_balance = $opening_balance + $total_payments + $total_revenues - $total_expenses;

                    ?>
                        <option <?php if ($config_default_payment_account == $account_id) { echo "selected"; } ?>
                            value="<?php echo $account_id; ?>">
                            <?php echo $account_name; ?> [$<?php echo number_format($account_balance, 2); ?>]
                        </option>

                    <?php
                    }
                    ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label>Payment Method <strong class="text-danger">*</strong></label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-fw fa-money-check-alt"></i></span>
                </div>
                <select class="form-control select2" name="payment_method" required>
                    <option value="">- Method of Payment -</option>
                    <?php

                    $sql = mysqli_query($mysqli, "SELECT * FROM payment_methods ORDER BY payment_method_name ASC");
                    while ($row = mysqli_fetch_assoc($sql)) {
                        $payment_method_name = nullable_htmlentities($row['payment_method_name']);
                    ?>
                        <option <?php if ($config_default_payment_method == $payment_method_name) { echo "selected"; } ?>><?php echo $payment_method_name; ?></option>

                    <?php
                    }
                    ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label>Reference</label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-fw fa-file-alt"></i></span>
                </div>
                <input type="text" class="form-control" name="reference" placeholder="Check #, Trans #, etc" maxlength="200">
            </div>
        </div>

        <?php if ((!empty($config_smtp_host) || !empty($config_smtp_provider)) && !empty($contact_email)) { ?>

            <div class="form-group">
                <label>Email Receipt</label>
                <div class="form-check form-check">
                    <input type="checkbox" class="form-check-input" id="customControlAutosizing" name="email_receipt" value="1" checked>
                    <label class="form-check-label" for="customControlAutosizing"><?php echo $contact_email; ?></label>
                </div>
            </div>

        <?php } ?>

    </div>

    <div class="modal-footer">
        <button type="submit" name="add_bulk_payment" class="btn btn-primary text-bold"><i class="fas fa-check me-2"></i>Pay</button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Cancel</button>
    </div>
</form>

<?php
require_once '../../../includes/modal_footer.php';
