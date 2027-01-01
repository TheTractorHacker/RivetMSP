<?php
/*
 * Client Portal
 * Invoices for PTC
 */

header("Content-Security-Policy: default-src 'self'");

require_once "includes/inc_all.php";


if ($session_contact_primary == 0 && !$session_contact_is_billing_contact) {
    flash_alert("You do not have access to that page.", 'danger');
    header("Location: index.php");
    exit();
}

$invoices_sql = mysqli_query($mysqli, "SELECT * FROM invoices WHERE invoice_client_id = $session_client_id AND invoice_status != 'Draft' ORDER BY invoice_date DESC");
?>

<div class="row mb-4">
    <div class="col">
        <h3><i class="fas fa-fw fa-file-invoice-dollar me-2"></i>Invoices</h3>
    </div>
</div>
<div class="row">

    <div class="col-md-12">

        <div class="card card-outline card-primary">
            <div class="card-body p-0">
<link rel="stylesheet" href="/css/itflow_phone_rows.css">
                <div class="table-responsive">
                <table class="table table-hover mb-0 phone-rows">
            <thead class="thead-light">
            <tr>
                <th>#</th>
                <th>Scope</th>
                <th>Amount</th>
                <th>Date</th>
                <th>Due</th>
                <th>Status</th>
            </tr>
            </thead>
            <tbody>

            <?php
            if (mysqli_num_rows($invoices_sql) == 0) { ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">No invoices found.</td>
                </tr>
            <?php }
            while ($row = mysqli_fetch_assoc($invoices_sql)) {
                $invoice_id = intval($row['invoice_id']);
                $invoice_prefix = nullable_htmlentities($row['invoice_prefix']);
                $invoice_number = intval($row['invoice_number']);
                $invoice_scope = nullable_htmlentities($row['invoice_scope']);
                $invoice_status = nullable_htmlentities($row['invoice_status']);
                $invoice_date = nullable_htmlentities($row['invoice_date']);
                $invoice_due = nullable_htmlentities($row['invoice_due']);
                $invoice_amount = floatval($row['invoice_amount']);
                $invoice_url_key = nullable_htmlentities($row['invoice_url_key']);

                if (empty($invoice_scope)) {
                    $invoice_scope_display = "-";
                } else {
                    $invoice_scope_display = $invoice_scope;
                }

                $now = time();
                if (($invoice_status == "Sent" || $invoice_status == "Partial" || $invoice_status == "Viewed") && strtotime($invoice_due) + 86400 < $now) {
                    $overdue_color = "text-danger fw-bold";
                } else {
                    $overdue_color = "";
                }

                if ($invoice_status == "Sent") {
                    $invoice_badge_color = "warning text-dark";
                } elseif ($invoice_status == "Viewed") {
                    $invoice_badge_color = "info";
                } elseif ($invoice_status == "Partial") {
                    $invoice_badge_color = "primary";
                } elseif ($invoice_status == "Paid") {
                    $invoice_badge_color = "success";
                } elseif ($invoice_status == "Cancelled") {
                    $invoice_badge_color = "danger";
                } else{
                    $invoice_badge_color = "secondary";
                }
                ?>

                <tr>
                    <td data-label="Invoice" class="text-nowrap"><a target="_blank" href="//<?php echo $config_base_url ?>/guest/guest_view_invoice.php?invoice_id=<?php echo "$invoice_id&url_key=$invoice_url_key"?>"> <?php echo "$invoice_prefix$invoice_number"; ?></a></td>
                    <td data-label="Scope"><?php echo $invoice_scope_display; ?></td>
                    <td data-label="Amount" class="text-nowrap"><?php echo numfmt_format_currency($currency_format, $invoice_amount, $session_company_currency); ?></td>
                    <td data-label="Date" class="text-nowrap"><?php echo $invoice_date; ?></td>
                    <td data-label="Due" class="text-nowrap <?php echo $overdue_color; ?>"><?php echo $invoice_due; ?></td>
                    <td data-label="Status">
                        <span class="p-2 badge badge-<?php echo $invoice_badge_color; ?>">
                            <?php echo $invoice_status; ?>
                        </span>
                    </td>
                </tr>
            <?php } ?>

            </tbody>
        </table>
                </div>
            </div>
        </div>

    </div>

</div>


<?php
require_once "includes/footer.php";
