<?php
/**
 * @var array $reservations
 * @var string $locale
 * @var string $hostSection
 * @var string $day
 * @var array $lang
 * @var DateTimeImmutable $clock
 */
?>
<div class="host-bookings d-grid">
    <?php foreach ($reservations as $row): ?>
        <?php
        $reservationId = (int) $row['id'];
        $paymentLink = 'payment.php?' . http_build_query(['reservation' => $reservationId, 'lang' => $locale]);
        // Keep the selected day when opening cancellation from the calendar.
        $cancellationLink = 'cancellation.php?' . http_build_query([
            'reservation' => $reservationId, 'lang' => $locale,
            'day' => $hostSection === 'calendar.php' ? $day : null,
        ]);
        ?>
        <article class="host-booking card" data-host-payment-card="<?= $reservationId ?>">
            <header>
                <div>
                    <h3 dir="auto"><?= escapeHtml($row["name_$locale"]) ?></h3>
                    <p class="muted"><bdi>#<?= $reservationId ?></bdi> · <?= $lang['host_guest'] ?> <bdi><?= escapeHtml($row['guest_name'] ?? '—') ?></bdi></p>
                </div>
                <div class="host-booking-badges d-flex flex-wrap">
                    <?php if ($row['booking_source'] === 'manual'): ?>
                        <span class="badge host-booking-status"><?= $lang['host_action_manual_badge'] ?></span>
                    <?php endif; ?>
                    <span class="badge host-booking-status" data-status="<?= escapeHtml($row['status']) ?>"><?= $lang['booking_status_' . $row['status']] ?></span>
                </div>
            </header>
            <dl>
                <div><dt><?= $lang['booking_type'] ?></dt><dd><?= $lang[$row['booking_type']] ?></dd></div>
                <div><dt><?= $lang['booking_guests'] ?></dt><dd><?= (int) $row['guests_count'] ?></dd></div>
                <?php if ($row['booking_source'] === 'manual'): ?>
                    <div><dt><?= $lang['host_action_phone'] ?></dt><dd><bdi><?= escapeHtml($row['manual_guest_phone'] ?? '') ?></bdi></dd></div>
                    <?php if ($row['manual_notes']): ?>
                        <div><dt><?= $lang['host_action_private_notes'] ?></dt><dd dir="auto"><?= escapeHtml($row['manual_notes']) ?></dd></div>
                    <?php endif; ?>
                <?php endif; ?>
                <div><dt><?= $lang['check_in'] ?></dt><dd><bdi><?= escapeHtml(substr($row['start_datetime'], 0, 16)) ?></bdi></dd></div>
                <div><dt><?= $lang['check_out'] ?></dt><dd><bdi><?= escapeHtml(substr($row['end_datetime'], 0, 16)) ?></bdi></dd></div>
<?php /* A hold ends at check-in if its expiry would fall later. */ ?>
                <?php if (!empty($showHoldExpiry) && $row['status'] === 'pending' && $row['expires_at'] !== null): ?>
                    <div><dt><?= $lang['host_hold_expiry'] ?></dt><dd><bdi><?= escapeHtml(substr(min($row['expires_at'], $row['start_datetime']), 0, 16)) ?></bdi></dd></div>
                <?php endif; ?>
                <?php foreach (['total_price' => 'booking_total', 'paid_amount' => 'payment_net_amount', 'remaining_amount' => 'host_remaining'] as $field => $label): ?>
                    <div><dt><?= $lang[$label] ?></dt><dd><bdi data-payment-total="<?= $field ?>"><?= displayAmount($row[$field]) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <?php endforeach; ?>
                <?php if (Payment::mills($row['refunded_amount']) > 0): ?>
                    <div><dt><?= $lang['payment_amount_returned'] ?></dt><dd><bdi><?= displayAmount($row['refunded_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <?php endif; ?>
                <?php if (Payment::mills($row['simulated_amount']) > 0): ?>
                    <div><dt><?= $lang['payment_includes_simulated'] ?></dt><dd><bdi><?= displayAmount($row['simulated_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <?php endif; ?>
            </dl>
            <div class="host-payment-actions d-flex flex-wrap">
                <?php if (HostPayment::canRecord($row)): ?>
                    <a class="btn btn-primary" data-host-payment-open="record" aria-haspopup="dialog"
                        href="<?= escapeHtml($paymentLink) ?>"><?= $lang['host_collection_title'] ?></a>
                <?php endif; ?>
                <a class="host-payment-link" data-host-payment-open="history" aria-haspopup="dialog"
                    href="<?= escapeHtml($paymentLink . '&mode=history') ?>"><?= $lang['host_collection_history'] ?></a>
<?php /* For a cancelled booking, the same link opens the cancellation details. */ ?>
                <?php if ($row['status'] === 'cancelled' || HostCancellation::canCancel($row, $clock)): ?>
                    <a class="host-payment-link" href="<?= escapeHtml($cancellationLink) ?>"><?= $lang[
                        $row['status'] === 'cancelled' ? 'host_cancel_details' : 'host_cancel_title'
                    ] ?></a>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>
