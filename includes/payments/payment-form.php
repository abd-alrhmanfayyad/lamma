<?php
/**
 * The payment card before the guest pays.
 *
 * @var array $lang
 * @var array $summary
 * @var int $remaining
 * @var string $pageUrl
 * @var string|null $lockedType
 * @var string|null $previousType
 */

if (!isset($summary, $gateway)) {
    http_response_code(404);
    exit;
}
$hasDeposit = Payment::depositAvailable($summary);
$types = $lockedType ? [$lockedType] : ($hasDeposit ? ['deposit', 'full'] : ['full']);
$selected = $lockedType ?? ($hasDeposit && $previousType !== 'full' ? 'deposit' : 'full');
$amounts = ['deposit' => $summary['deposit_amount'], 'full' => $summary['total_price']];
$balances = ['deposit' => displayAmount($summary['deposit_remaining']), 'full' => '0'];
?>
<div data-hold-seconds="<?= $remaining ?>" data-hold-status="payment-status">
    <p class="payment-time" data-hold-timer><?= $lang['payment_time_left'] ?>
        <bdi data-countdown><?= sprintf('%02d:%02d', intdiv($remaining, 60), $remaining % 60) ?></bdi></p>
    <p data-hold-expired role="status" hidden><?= $lang['booking_status_expired'] ?></p>
    <form method="post" action="<?= escapeHtml($pageUrl) ?>" data-hold-action>
        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
        <fieldset class="payment-options">
            <legend><?= $lang['payment_type_label'] ?></legend>
            <?php foreach ($types as $type): ?>
                <label class="payment-option d-flex align-items-center gap-2">
                    <input type="radio" name="payment_type" value="<?= $type ?>"
                        data-due="<?= displayAmount($amounts[$type]) ?>"
                        data-due-usd="<?= StripeSandbox::usdText($amounts[$type]) ?>"
                        data-balance="<?= $balances[$type] ?>"
                        <?= $type === $selected ? 'checked' : '' ?>>
                    <?= $lang['payment_type_' . $type] ?>
                    <strong><bdi><?= displayAmount($amounts[$type]) ?></bdi> <?= $lang['jod'] ?></strong>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <dl class="payment-total" aria-live="polite">
            <div>
                <dt><?= $lang['payment_due'] ?></dt>
                <dd><strong><bdi data-payment-due><?= displayAmount($amounts[$selected]) ?></bdi> <?= $lang['jod'] ?></strong>
                    <span><?= sprintf($lang['payment_about_usd'],
                        '<bdi data-payment-usd>' . StripeSandbox::usdText($amounts[$selected]) . '</bdi>') ?></span></dd>
            </div>
            <div class="payment-small">
                <dt><?= $lang['payment_remaining'] ?></dt>
                <dd><bdi data-payment-balance><?= $balances[$selected] ?></bdi> <?= $lang['jod'] ?></dd>
            </div>
        </dl>
        <p class="payment-small"><?= $lang['payment_usd_note'] ?></p>
        <?php if ($gateway->configured()): ?>
            <button class="btn btn-primary btn-booking payment-button" type="submit"><?= $lang[$lockedType ? 'payment_recheck' : 'payment_gateway'] ?></button>
        <?php else: ?>
            <p role="status"><?= $lang['payment_setup'] ?></p>
        <?php endif; ?>
        <p class="payment-note"><?= $lang['payment_simulated'] ?></p>
        <p class="payment-small"><?= $lang['reservation_no_refund'] ?></p>
    </form>
</div>
