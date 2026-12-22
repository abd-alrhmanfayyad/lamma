<?php
/**
 * @var string $pageTitle
 * @var bool $canRecord
 * @var bool $success
 * @var string $locale
 * @var array $lang
 * @var array|null $review
 * @var array $input
 * @var bool $showHistory
 * @var array $payments
 * @var bool $fragment
 * @var bool $historyOnly
 */

if (!isset($reservation, $pageUrl, $id)) {
    http_response_code(404);
    exit;
}
$total = displayAmount($reservation['total_price']);
$paid = displayAmount($reservation['paid_amount']);
$remaining = displayAmount($reservation['remaining_amount']);
// Show how much of the paid total came from simulated payments.
$simulated = Payment::mills($reservation['simulated_amount']) > 0 ? displayAmount($reservation['simulated_amount']) : null;
?>
<section class="host-payment-panel d-grid" data-host-payment-panel data-reservation="<?= $id ?>"
    data-payment-title="<?= escapeHtml($pageTitle) ?>" data-can-record="<?= $canRecord ? '1' : '0' ?>"
    data-total-price="<?= $total ?>" data-paid-amount="<?= $paid ?>" data-remaining-amount="<?= $remaining ?>"
    <?= $success ? 'data-payment-recorded' : '' ?>>
    <p class="host-payment-context d-flex flex-wrap">
        <bdi class="host-payment-guest"><?= escapeHtml($reservation['guest_name'] ?? '—') ?></bdi>
        <span><bdi><?= escapeHtml($reservation["name_$locale"]) ?></bdi> ·
            <bdi>#<?= $id ?></bdi> · <bdi><?= escapeHtml(substr($reservation['start_datetime'], 0, 16)) ?></bdi>
            · <?= $lang['booking_status_' . $reservation['status']] ?>
        </span>
    </p>
    <?php if ($notice): ?>
        <p class="host-payment-message" role="<?= $success ? 'status' : 'alert' ?>" tabindex="-1"
            data-error-field="<?= $notice === 'host_collection_bad_amount' ? 'amount' : '' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>
    <?php if ($review): ?>
        <dl class="host-payment-review">
            <div><dt><?= $lang['booking_total'] ?></dt><dd><bdi><?= $total ?></bdi> <?= $lang['jod'] ?></dd></div>
            <div>
                <dt><?= $lang['host_collection_paid_before'] ?></dt>
                <dd>
                    <bdi><?= $paid ?></bdi> <?= $lang['jod'] ?>
                    <?php if ($simulated !== null): ?>
                        <small><?= sprintf($lang['host_collection_simulated_part'], "<bdi>$simulated</bdi> " . $lang['jod']) ?></small>
                    <?php endif; ?>
                </dd>
            </div>
            <div><dt><?= $lang['host_collection_current_payment'] ?></dt><dd><bdi><?= displayAmount(Payment::money($review['amount'])) ?></bdi> <?= $lang['jod'] ?></dd></div>
            <div><dt><?= $lang['host_collection_after'] ?></dt><dd><bdi><?= displayAmount(Payment::money($review['balance'] - $review['amount'])) ?></bdi> <?= $lang['jod'] ?></dd></div>
            <div><dt><?= $lang['host_payment_method'] ?></dt><dd><?= $lang['host_method_' . $review['method']] ?></dd></div>
            <?php if ($review['reference'] !== null): ?>
                <div><dt><?= $lang['host_collection_reference'] ?></dt><dd><bdi><?= escapeHtml($review['reference']) ?></bdi></dd></div>
            <?php endif; ?>
            <?php if ($review['payment_notes'] !== null): ?>
                <div><dt><?= $lang['host_collection_notes'] ?></dt><dd><bdi class="host-payment-notes"><?= escapeHtml($review['payment_notes']) ?></bdi></dd></div>
            <?php endif; ?>
        </dl>
<?php /* Recording the payment requires the host to confirm receipt. */ ?>
        <form method="post" action="<?= escapeHtml($pageUrl) ?>" class="host-payment-review-form d-grid">
            <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
            <input type="hidden" name="review_token" value="<?= escapeHtml($review['token']) ?>">
            <?php foreach (['mode', 'amount', 'method', 'reference', 'payment_notes'] as $field): ?>
                <input type="hidden" name="<?= $field ?>" value="<?= escapeHtml($input[$field]) ?>">
            <?php endforeach; ?>
            <label class="host-payment-confirmation d-flex align-items-start gap-2">
                <input type="checkbox" name="payment_received" value="1" required>
                <?= $lang['host_collection_received_confirm'] ?>
            </label>
            <div class="host-payment-buttons d-grid">
                <button class="btn btn-primary" type="submit" name="action" value="record"><?= $lang['host_collection_confirm'] ?></button>
                <button class="host-payment-secondary" type="submit" name="action" value="edit" formnovalidate><?= $lang['host_collection_edit'] ?></button>
            </div>
        </form>
    <?php elseif (!$showHistory): ?>
        <dl class="host-payment-balance d-flex align-items-center justify-content-between">
            <dt><?= $lang['host_collection_balance'] ?></dt>
            <dd><bdi><?= $remaining ?></bdi> <?= $lang['jod'] ?></dd>
        </dl>
        <form method="post" action="<?= escapeHtml($pageUrl) ?>" class="host-payment-entry d-grid" data-host-payment-entry>
            <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="review">
<?php /* Send both values to catch changes made while the form was open. */ ?>
            <input type="hidden" name="expected_balance" value="<?= escapeHtml($reservation['remaining_amount']) ?>">
            <input type="hidden" name="expected_adjustment_version" value="<?= escapeHtml((string) $reservation['adjustment_version']) ?>">
            <div class="host-payment-field-pair d-grid align-items-end">
                <label><?= $lang['host_collection_payment_type'] ?>
                    <select class="form-select" name="mode">
                        <option value="full"><?= $lang['host_collection_full'] ?></option>
                        <option value="partial" <?= ($input['mode'] ?? '') === 'partial' ? 'selected' : '' ?>><?= $lang['host_collection_partial'] ?></option>
                    </select>
                </label>
                <label data-partial-payment><?= $lang['host_collection_partial_amount'] ?>
                    <input class="form-control" name="amount" type="text" inputmode="decimal" maxlength="11" dir="ltr"
                        value="<?= escapeHtml($input['amount'] ?? '') ?>">
                </label>
            </div>
            <div class="host-payment-field-pair d-grid align-items-end">
                <label><?= $lang['host_payment_method'] ?>
                    <select class="form-select" name="method">
                        <?php foreach (Payment::HOST_METHODS as $method): ?>
                            <option value="<?= $method ?>" <?= ($input['method'] ?? '') === $method ? 'selected' : '' ?>><?= $lang['host_method_' . $method] ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label data-payment-reference><?= $lang['host_collection_optional_reference'] ?>
                    <input class="form-control" name="reference" maxlength="120" dir="auto" value="<?= escapeHtml($input['reference'] ?? '') ?>">
                </label>
            </div>
            <label><?= $lang['host_collection_optional_notes'] ?>
                <textarea class="form-control" name="payment_notes" maxlength="500" rows="2" dir="auto">
<?= escapeHtml($input['payment_notes'] ?? '') ?></textarea>
            </label>
            <button class="btn btn-primary" type="submit"><?= $lang['host_collection_review'] ?></button>
        </form>
    <?php else: ?>
        <dl class="host-payment-summary d-grid">
            <div><dt><?= $lang['booking_total'] ?></dt><dd><bdi><?= $total ?></bdi> <?= $lang['jod'] ?></dd></div>
            <div><dt><?= $lang['payment_net_amount'] ?></dt><dd><bdi><?= $paid ?></bdi> <?= $lang['jod'] ?></dd></div>
            <div><dt><?= $lang['host_remaining'] ?></dt><dd><bdi><?= $remaining ?></bdi> <?= $lang['jod'] ?></dd></div>
            <?php if (Payment::mills($reservation['refunded_amount']) > 0): ?>
                <div><dt><?= $lang['payment_amount_returned'] ?></dt><dd><bdi><?= displayAmount($reservation['refunded_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
            <?php endif; ?>
            <?php if ($simulated !== null): ?>
                <div><dt><?= $lang['payment_includes_simulated'] ?></dt><dd><bdi><?= $simulated ?></bdi> <?= $lang['jod'] ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php if (HostPaymentAdjustment::canRefund($reservation)): ?>
            <a class="host-payment-link" href="<?= escapeHtml('payment-adjustment.php?' . http_build_query([
                'reservation' => $id, 'type' => 'refund', 'lang' => $locale,
            ])) ?>"><?= $lang['host_refund_title'] ?></a>
        <?php endif; ?>
        <?php if (!$payments): ?>
            <p class="muted"><?= $lang['host_no_payments'] ?></p>
        <?php else: ?>
            <section class="host-payment-history d-grid" aria-label="<?= escapeHtml($lang['host_collection_history']) ?>">
                <p class="muted"><?= $lang['host_collection_clock'] ?></p>
<?php /* Check correction eligibility separately for each payment. */ ?>
                <?php foreach ($payments as $payment): ?>
                    <article class="host-booking card">
                        <?php require __DIR__ . '/host-payment-entry.php'; ?>
                        <?php if (HostPaymentAdjustment::canCorrect($reservation, $payment)): ?>
                            <a class="host-payment-link" href="<?= escapeHtml('payment-adjustment.php?' . http_build_query([
                                'reservation' => $id, 'type' => 'correction', 'payment' => (int) $payment['payment_id'], 'lang' => $locale,
                            ])) ?>"><?= $lang['host_correction_title'] ?></a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
        <?php if (!$fragment && !$historyOnly && $success && $canRecord): ?>
            <a class="host-payment-link" href="<?= escapeHtml($pageUrl) ?>"><?= $lang['host_collection_title'] ?></a>
        <?php endif; ?>
    <?php endif; ?>
</section>
