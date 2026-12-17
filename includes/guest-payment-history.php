<?php
if (!isset($guestPayments)) {
    http_response_code(404);
    exit;
}
?>
<ul class="guest-payment-history">
    <?php foreach ($guestPayments as $guestPayment): ?>
        <li>
            <strong><bdi><?= displayAmount($guestPayment['amount']) ?></bdi> <?= $guestPayment['currency'] === 'JOD' ? $lang['jod'] : escapeHtml($guestPayment['currency']) ?></strong>
            <span><?= $lang['host_method_' . $guestPayment['method']] ?? escapeHtml($guestPayment['method']) ?></span>
            <bdi><?= escapeHtml(substr($guestPayment['paid_at'] ?? '—', 0, 16)) ?></bdi>
        </li>
    <?php endforeach; ?>
</ul>
