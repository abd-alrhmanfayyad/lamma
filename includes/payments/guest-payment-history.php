<?php
/** @var array $lang */

if (!isset($guestPayments)) {
    http_response_code(404);
    exit;
}
?>
<ul class="guest-payment-history d-grid">
    <?php foreach ($guestPayments as $guestPayment): ?>
        <?php
        $kind = $guestPayment['entry_type'];
        $method = PaymentLedger::methodName($guestPayment['method'], $guestPayment['transaction_id']);
        // The refund label already tells the guest which way the money moved.
        $historyAmount = $kind === 'refund' ? ltrim($guestPayment['amount'], '-') : $guestPayment['amount'];
        ?>
        <li>
            <strong><bdi><?= $kind === 'correction' && PaymentLedger::mills($historyAmount) > 0 ? '+' : '' ?><?= displayAmount($historyAmount) ?></bdi> <?= $guestPayment['currency'] === 'JOD' ? $lang['jod'] : escapeHtml($guestPayment['currency']) ?></strong>
            <span><?= $kind === 'payment' ? ($lang['host_method_' . $method] ?? escapeHtml($method))
                : $lang['payment_entry_' . $kind] ?></span>
            <?php if ($kind === 'correction'): ?>
                <span><?= $lang['payment_corrected_amount'] ?> <bdi><?= displayAmount($guestPayment['corrected_amount']) ?></bdi> <?= $lang['jod'] ?></span>
            <?php endif; ?>
            <bdi><?= escapeHtml(substr($guestPayment['paid_at'] ?? '—', 0, 16)) ?></bdi>
        </li>
    <?php endforeach; ?>
</ul>
