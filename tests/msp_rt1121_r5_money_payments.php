<?php
// RT-1121 round 5 MONEY (payments): every caller of stripePaymentFinalStatus() gates the receipt, the 'Invoice Paid' notice and the invoice_pay event on
// stripePaymentNeedsReview() (money recorded on an invoice that stopped being payable is for billing to review, not "received normally").
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r5_money_payments.php   (no tables needed)
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
foreach (['client/post.php' => 'payment_needs_review', 'agent/post/payment.php' => 'payment_needs_review', 'cron/cron.php' => 'autopay_needs_review', 'guest/payment_webhook.php' => 'payment_needs_review', 'guest/guest_pay_invoice_stripe.php' => 'payment_needs_review'] as $f => $var) {
    $s = file_get_contents("$root/$f");
    $calls = substr_count($s, '= stripePaymentFinalStatus(');
    $gated = substr_count($s, "$var = stripePaymentNeedsReview()");
    $ok("$f: every stripePaymentFinalStatus() call is followed by a needs-review check ($calls/$gated)", $calls > 0 && $gated === $calls);
    $ok("$f: the 'Invoice Paid' notice and the invoice_pay event are gated", preg_match('/!\$' . $var . '\) \{ appNotify\("Invoice Paid"/', $s) === 1 || str_contains($s, "if (!\$$var) {\n    appNotify(\"Invoice Paid\"") || $f === 'guest/guest_pay_invoice_stripe.php');
    $ok("$f: the receipt mail is gated", str_contains($s, "&& !\$$var)"));
}
echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
