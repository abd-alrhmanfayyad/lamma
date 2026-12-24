<?php
/**
 * The payment card after the guest pays, or when the booking is closed.
 *
 * @var array $lang
 * @var array $summary
 * @var bool $paid
 */

if (!isset($summary, $paid)) {
    http_response_code(404);
    exit;
}
?>
<?php if ($paid): ?>
    <div class="payment-success reservation-status" data-status="confirmed" role="status">
        <span><?php icon('check'); ?></span>
        <div>
            <h2 id="payment-status"><?= $lang['payment_success'] ?></h2>
            <p><?= $lang['payment_success_text'] ?></p>
        </div>
    </div>
    <dl class="payment-details">
        <div class="payment-total"><dt><?= $lang['payment_paid'] ?></dt>
            <dd><strong><bdi><?= displayAmount($summary['paid_amount']) ?></bdi> <?= $lang['jod'] ?></strong></dd></div>
        <?php if (Payment::mills($summary['refunded_amount']) > 0): ?>
            <div><dt><?= $lang['payment_amount_returned'] ?></dt>
                <dd><bdi><?= displayAmount($summary['refunded_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
        <?php endif; ?>
        <div><dt><?= $lang['payment_remaining'] ?></dt>
            <dd><bdi><?= displayAmount($summary['remaining_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
    </dl>
<?php else: ?>
    <?php if ($summary['status'] === 'cancelled' && Payment::mills($summary['paid_amount']) > 0): ?>
        <p class="payment-note"><?= $lang['reservation_no_refund'] ?></p>
    <?php endif; ?>
    <dl class="payment-details"><?php require __DIR__ . '/payment-receipt.php'; ?></dl>
<?php endif; ?>
<?php if ($summary['payments']): ?>
    <h3><?= $lang['reservation_payment_history'] ?></h3>
    <p class="payment-small"><?= $lang['reservation_payment_clock'] ?></p>
    <?php $guestPayments = $summary['payments']; require __DIR__ . '/guest-payment-history.php'; ?>
<?php endif; ?>
