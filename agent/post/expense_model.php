<?php
defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

$date = sanitizeInput($_POST['date']);
// MSP-MONEY-8: a finite number greater than zero (1e999 / nan used to reach the INSERT). A refund is an explicit, negative entry (the Refund modal posts
// is_refund=1; so does the edit form of an expense that already is one): the sign is only accepted together with that flag.
$expense_is_refund = ($_POST['is_refund'] ?? '') === '1';
$expense_raw_amount = str_replace(',', '', trim((string) ($_POST['amount'] ?? '')));
$expense_amount_value = parsePositiveMoney($expense_is_refund ? ltrim($expense_raw_amount, '-') : $expense_raw_amount);
if ($expense_amount_value === null) {
    flash_alert($expense_is_refund ? "A refund needs an amount that is a number greater than zero" : "Expense amount must be a number greater than zero (use the Refund action to record a refund)", 'error');
    redirect();
}
$amount = $expense_is_refund ? -$expense_amount_value : $expense_amount_value;
$account = intval($_POST['account'] ?? 0);
$vendor = intval($_POST['vendor'] ?? 0);
$client_id = intval($_POST['client_id'] ?? 0);
$category = intval($_POST['category'] ?? 0);
// R3 M3: a refund marker is only ever written by the server; one typed or pasted into a description would count against another expense
// R6: the size cap is checked on the RAW posted text first (the strip below rescans the text once per nesting level: unbounded input must not reach it)
$expense_raw_description = sanitizeInput($_POST['description']);
if (strlen(stripslashes($expense_raw_description)) > EXPENSE_DESCRIPTION_MAX_BYTES) {
    flash_alert("The description is too long (more than " . EXPENSE_DESCRIPTION_MAX_BYTES . " bytes)", 'error');
    redirect();
}
$description = expenseStripRefundMarkers($expense_raw_description);
// R5: after the strip nothing that still looks like a refund marker may remain (R6: marker-shaped text only; a marker nested deeper than the bounded strip handles too)
if (expenseRefundMarkerRemains($description) || expenseHasRefundMarkerLookalike($description)) {
    flash_alert("The description may not contain text that looks like a refund marker (\"[refund of expense #...]\")", 'error');
    redirect();
}
$reference = sanitizeInput($_POST['reference']);
// R4: the refund marker is appended to this text and must fit in the TEXT column whole (a cut-off marker frees the refund's share of the original's cap in a relaxed sql_mode)
// R5: measured on the text as stored (not the SQL-escaped copy, which is longer whenever there are quotes or backslashes)
if (strlen(stripslashes($description)) > EXPENSE_DESCRIPTION_MAX_BYTES) {
    flash_alert("The description is too long (more than " . EXPENSE_DESCRIPTION_MAX_BYTES . " bytes)", 'error');
    redirect();
}
