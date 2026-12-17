<?php
if (!isset($payment)) {
    http_response_code(404);
    exit;
}
$balancePayment = HostPayment::isBalancePayment($payment['transaction_id']);
?>
<dl>
    <div><dt><?= $lang['host_paid_at'] ?></dt><dd><bdi><?= escapeHtml($payment['paid_at'] ?? '—') ?></bdi></dd></div>
    <div><dt><?= $lang['host_collection_entry_type'] ?></dt><dd>
        <?= $lang[$balancePayment ? 'host_collection_balance_entry' : 'host_collection_initial_entry'] ?>
        <?php if (!$balancePayment && isset($lang['payment_type_' . $payment['payment_type']])): ?>
            · <?= $lang['payment_type_' . $payment['payment_type']] ?>
        <?php endif; ?>
    </dd></div>
    <div><dt><?= $lang['payment_paid_amount'] ?></dt><dd><bdi><?= displayAmount($payment['amount']) ?></bdi> <?= $payment['currency'] === 'JOD' ? $lang['jod'] : escapeHtml($payment['currency']) ?></dd></div>
    <div><dt><?= $lang['host_payment_method'] ?></dt><dd><?= $lang['host_method_' . $payment['payment_method']] ?? escapeHtml($payment['payment_method']) ?></dd></div>
    <?php if ($payment['transfer_reference'] !== null): ?>
        <div><dt><?= $lang['host_action_reference'] ?></dt><dd><bdi><?= escapeHtml($payment['transfer_reference']) ?></bdi></dd></div>
    <?php endif; ?>
    <?php if ($payment['host_payment_notes'] !== null): ?>
        <div><dt><?= $lang['host_action_private_notes'] ?></dt><dd dir="auto"><?= escapeHtml($payment['host_payment_notes']) ?></dd></div>
    <?php endif; ?>
</dl>
