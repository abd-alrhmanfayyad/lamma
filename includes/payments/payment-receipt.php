<?php
/** @var array $lang */

if (!isset($summary)) {
    http_response_code(404);
    exit;
}
// Cancellation takes priority even when the booking has a payment history.
if ($summary['status'] === 'cancelled') {
    $receiptStatus = 'payment_cancelled_no_balance';
} elseif (!$summary['payments']) {
    $receiptStatus = 'payment_no_record';
} elseif (Payment::mills($summary['paid_amount']) === 0) {
    $receiptStatus = 'payment_no_credit';
} elseif (Payment::mills($summary['remaining_amount']) > 0) {
    $receiptStatus = 'payment_partially_paid';
} elseif ($summary['paid_amount'] === $summary['simulated_amount']) {
    $receiptStatus = 'payment_mock_paid';
} else {
    $receiptStatus = 'payment_paid';
}
?>
<div><dt><?= $lang['payment_status_label'] ?></dt><dd><?= $lang[$receiptStatus] ?></dd></div>
<div><dt><?= $lang['payment_net_amount'] ?></dt><dd><bdi><?= displayAmount($summary['paid_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
<?php if (Payment::mills($summary['refunded_amount']) > 0): ?>
    <div><dt><?= $lang['payment_amount_returned'] ?></dt><dd><bdi><?= displayAmount($summary['refunded_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
<?php endif; ?>
<?php if (Payment::mills($summary['simulated_amount']) > 0): ?>
    <div><dt><?= $lang['payment_includes_simulated'] ?></dt><dd><bdi><?= displayAmount($summary['simulated_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
<?php endif; ?>
<div><dt><?= $lang['payment_balance_due'] ?></dt><dd><bdi><?= displayAmount($summary['remaining_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
