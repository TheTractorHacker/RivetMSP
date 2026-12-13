<?php
defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

$date = sanitizeInput($_POST['date']);
// R2 MONEY-8: finite, > 0, within DECIMAL(15,2); a negative transfer used to write a negative expense and a negative revenue (1e999 was HTTP 500)
$amount = parsePositiveMoney(str_replace(',', '', trim((string) ($_POST['amount'] ?? ''))));
$account_from = intval($_POST['account_from']);
$account_to = intval($_POST['account_to']);
$transfer_method = sanitizeInput($_POST['transfer_method']);
$notes = sanitizeInput($_POST['notes']);

if ($amount === null) {
    flash_alert("Transfer amount must be a number greater than zero", 'error');
    redirect();
}
if ($account_from === $account_to) {
    flash_alert("A transfer needs two different accounts", 'error');
    redirect();
}
