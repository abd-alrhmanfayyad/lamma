<?php
if (!isset($summary)) {
    http_response_code(404);
    exit;
}
?>
<?php if ($summary['payment_status'] === 'paid'): ?>
    <div><dt><?= $lang['payment_type_label'] ?></dt><dd><?= $lang['payment_type_' . $summary['payment_type']] ?></dd></div>
<?php endif; ?>
<div><dt><?= $lang['payment_status_label'] ?></dt><dd><?= $lang[$summary['payment_status'] === 'paid' ? ($summary['payment_method'] === 'mock' ? 'payment_mock_paid' : 'payment_paid') : 'payment_no_record'] ?></dd></div>
<?php if ($summary['payment_status'] === 'paid'): ?>
    <div><dt><?= $lang['payment_reference'] ?></dt><dd class="payment-reference"><bdi><?= escapeHtml($summary['transaction_id'] ?? '—') ?></bdi></dd></div>
<?php endif; ?>
<div><dt><?= $lang['payment_paid_amount'] ?></dt><dd><bdi><?= displayAmount($summary['paid_amount']) ?></bdi> <?= escapeHtml(($summary['currency'] ?? 'JOD') === 'JOD' ? $lang['jod'] : $summary['currency']) ?></dd></div>
<div><dt><?= $lang['payment_remaining'] ?></dt><dd><bdi><?= displayAmount($summary['remaining_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>