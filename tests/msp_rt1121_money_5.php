<?php
// RT-1121 MSP-MONEY-5: the guest Stripe return page (guest/guest_pay_invoice_stripe.php) took itflow_invoice_id / client id from the PaymentIntent metadata and
// recorded it without the MSP-DS-164 binding the webhook applies (install marker, client, currency): a JPY 200 intent from another install settled a USD 200.00
// invoice. The binding now covers the processing, requires_action and succeeded branches. Binding rules themselves: tests/msp_ds_164_stripe_webhook_binding.php.
// Run: php tests/msp_rt1121_money_5.php
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
require __DIR__ . '/../includes/billing_guards.php';
$GLOBALS['installation_id'] = 'installA'; $mine = stripeInstallMarker(); $GLOBALS['installation_id'] = 'installB'; $theirs = stripeInstallMarker(); $GLOBALS['installation_id'] = 'installA';
$md = fn (array $a) => (object) $a;
$ok('the attack: JPY intent with a foreign install marker for a USD invoice is not ours', !stripeIntentMatchesInvoice($md(['itflow_install' => $theirs, 'itflow_client_id' => '7']), 'jpy', 7, 'USD', $mine));
$ok('a same-currency intent of our own install and client is ours', stripeIntentMatchesInvoice($md(['itflow_install' => $mine, 'itflow_client_id' => '7']), 'usd', 7, 'USD', $mine));
$g = file_get_contents(__DIR__ . '/../guest/guest_pay_invoice_stripe.php');
$ret = substr($g, strpos($g, "isset(\$_GET['payment_intent'], \$_GET['payment_intent_client_secret'])"));
$bind = strpos($ret, 'stripeIntentMatchesInvoice(');
$ok('the return handler applies the binding', $bind !== false);
$ok('the binding runs before the processing branch (history row, notification, chargeAttemptSettleIntent)', $bind < strpos($ret, '$pi_obj->status === "processing"') && $bind < strpos($ret, 'chargeAttemptSettleIntent('));
$ok("the binding guard names processing, requires_action and succeeded", preg_match("/in_array\\(\\\$pi_obj->status, \\['processing', 'requires_action', 'succeeded'\\], true\\) && !\\\$guest_intent_is_ours\\(\\)/", $ret) === 1);
$ok('the guard compares the currency and the install marker', str_contains($ret, 'stripeInstallMarker()') && str_contains($ret, '$pi_obj->currency'));
$ok('a second check runs against the invoice row before the payment is inserted', substr_count($ret, 'stripeIntentMatchesInvoice(') >= 2 && strrpos(substr($ret, 0, strpos($ret, 'insertStripePaymentOnce(')), 'stripeIntentMatchesInvoice(') !== false);
exit($fail ? 1 : 0);
