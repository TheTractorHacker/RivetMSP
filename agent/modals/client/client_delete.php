<?php
// MSP-MONEY-3: a client with a financial record is archived; only an administrator can destroy it, after confirming.
$cd_money = clientFinancialFootprint($mysqli, (int) $client_id);
$cd_can_delete = (!$cd_money['has_money'] || !empty($session_is_admin)) && (int) lookupUserPermission('module_sales') >= 3 && (int) lookupUserPermission('module_financial') >= 3;
?>
<div class="modal" id="deleteClientModal<?php echo $client_id; ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-body">
                <div class="mb-4" style="text-align: center;">
                    <i class="far fa-10x fa-times-circle text-danger mb-3 mt-3"></i>
                    <h2>Are you really, really, really sure?</h2>
                    <h6 class="mb-4 text-secondary">Do you really want to <b>delete <i><?php echo $client_name; ?></i> and ALL associated data</b>? This includes <i><?php echo $client_name; ?></i>'s documents, tickets, files, payments, invoices, logs, etc.<br>See <a href="https://forum.itflow.org/d/1147-deleting-a-client-deletes-payments" target="_blank">this</a> forum post.<br><br>This process cannot be undone.</h6>
                    <?php if ($cd_money['has_money']) { ?>
                        <div class="alert alert-danger text-start">
                            This client has a financial record: <?php echo (int) $cd_money['invoices']; ?> invoice(s), <?php echo (int) $cd_money['payments']; ?> payment(s) (<?php echo number_format((float) $cd_money['payments_total'], 2); ?>), <?php echo (int) $cd_money['revenues']; ?> revenue(s).
                            <?php echo $cd_can_delete ? 'Deleting destroys that history. The counts are written to the audit trail first. Archive the client instead unless the financial history really must go.' : 'Deleting is not available to your role. Archive the client instead.'; ?>
                        </div>
                    <?php } ?>
                    <?php if ($cd_can_delete) { ?>
                    <div class="form-group">
                        <input type="hidden" id="clientName<?php echo $client_id ?>" value="<?php echo $client_name; ?>">
                        <input class="form-control js-validate-client-delete" type="text" id="clientNameProvided<?php echo $client_id ?>" data-client-id="<?php echo $client_id ?>" placeholder="Type '<?php echo $client_name; ?>' to confirm data deletion">
                    </div>
                    <?php if ($cd_can_delete) { ?><button type="button" class="btn btn-outline-secondary btn-lg px-5 me-4" data-bs-dismiss="modal">Cancel</button><?php } ?>
                    <a class="btn btn-danger btn-lg px-5 disabled" id="clientDeleteButton<?php echo $client_id ?>" href="post.php?delete_client=<?php echo $client_id; ?>&csrf_token=<?php echo $_SESSION['csrf_token'] ?><?php echo $cd_money['has_money'] ? '&confirm_ledger_delete=1' : ''; ?>">Yes, Delete!</a>
                    <?php } else { ?>
                    <button type="button" class="btn btn-outline-secondary btn-lg px-5" data-bs-dismiss="modal">Close</button>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="/agent/js/client_delete_confirm.js"></script>
