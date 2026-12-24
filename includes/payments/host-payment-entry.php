<?php
/**
 * @var array $lang
 * @var array $payment
 */

if (!isset($payment)) {
    http_response_code(404);
    exit;
}
// The transaction ID distinguishes a balance payment from the first payment.
$balancePayment = HostPayment::isBalancePayment($payment['transaction_id']);
$entryType = $payment['entry_type'];
$method = PaymentLedger::methodName($payment['payment_method'], $payment['transaction_id']);
$adjusted = $entryType !== 'payment';
$entryLabel = $adjusted ? 'payment_entry_' . $entryType
    : ($balancePayment ? 'host_collection_balance_entry' : 'host_collection_initial_entry');
$entryAmount = $entryType === 'refund' ? ltrim($payment['amount'], '-') : $payment['amount'];
// For corrections, label the difference separately from the revised amount.
$amountLabel = match ($entryType) {
    'correction' => 'host_correction_delta',
    'refund' => 'host_refund_amount',
    default => 'payment_paid_amount',
};
?>
<dl>
    <div><dt><?= $lang[$adjusted ? 'host_adjustment_recorded_at' : 'host_paid_at'] ?></dt><dd><bdi><?= escapeHtml($payment['paid_at'] ?? '—') ?></bdi></dd></div>
    <div><dt><?= $lang['host_collection_entry_type'] ?></dt><dd>
        <?= $lang[$entryLabel] ?>
        <?php if (!$adjusted && !$balancePayment && isset($lang['payment_type_' . $payment['payment_type']])): ?>
            · <?= $lang['payment_type_' . $payment['payment_type']] ?>
        <?php endif; ?>
    </dd></div>
    <div><dt><?= $lang[$amountLabel] ?></dt><dd><bdi><?= $entryType === 'correction' && PaymentLedger::mills($entryAmount) > 0 ? '+' : '' ?><?= displayAmount($entryAmount) ?></bdi> <?= $payment['currency'] === 'JOD' ? $lang['jod'] : escapeHtml($payment['currency']) ?></dd></div>
    <?php if ($entryType === 'correction'): ?>
        <div><dt><?= $lang['host_adjustment_source'] ?></dt><dd><bdi>#<?= (int) $payment['payment_id'] ?></bdi></dd></div>
        <div><dt><?= $lang['host_correction_amount'] ?></dt><dd><bdi><?= displayAmount($payment['corrected_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
    <?php endif; ?>
    <?php if ($entryType !== 'correction'): ?>
        <div><dt><?= $lang['host_payment_method'] ?></dt><dd><?= $lang['host_method_' . $method] ?? escapeHtml($method) ?></dd></div>
    <?php endif; ?>
    <?php if ($adjusted): ?>
        <div><dt><?= $lang['host_adjustment_recorded_by'] ?></dt><dd><bdi><?= escapeHtml($payment['entry_recorder'] ?? '#' . $payment['recorded_by_host_id']) ?></bdi></dd></div>
    <?php endif; ?>
    <?php if ($payment['transfer_reference'] !== null): ?>
        <div><dt><?= $lang['host_action_reference'] ?></dt><dd><bdi><?= escapeHtml($payment['transfer_reference']) ?></bdi></dd></div>
    <?php endif; ?>
    <?php if ($payment['host_payment_notes'] !== null): ?>
        <div><dt><?= $lang[$entryType === 'correction' ? 'host_correction_reason' : 'host_action_private_notes'] ?></dt><dd dir="auto"><?= escapeHtml($payment['host_payment_notes']) ?></dd></div>
    <?php endif; ?>
</dl>
