<div class="host-bookings">
    <?php foreach ($reservations as $row): ?>
        <article class="host-booking">
            <header>
                <div>
                    <h3 dir="auto"><?= escapeHtml($row["name_$locale"]) ?></h3>
                    <p class="muted"><bdi>#<?= (int) $row['id'] ?></bdi> · <?= $lang['host_guest'] ?> <bdi><?= escapeHtml($row['guest_name']) ?></bdi></p>
                </div>
                <span class="host-booking-status" data-status="<?= escapeHtml($row['status']) ?>"><?= $lang['booking_status_' . $row['status']] ?></span>
            </header>
            <dl>
                <div><dt><?= $lang['booking_type'] ?></dt><dd><?= $lang[$row['booking_type']] ?></dd></div>
                <div><dt><?= $lang['booking_guests'] ?></dt><dd><?= (int) $row['guests_count'] ?></dd></div>
                <div><dt><?= $lang['check_in'] ?></dt><dd><bdi><?= escapeHtml(substr($row['start_datetime'], 0, 16)) ?></bdi></dd></div>
                <div><dt><?= $lang['check_out'] ?></dt><dd><bdi><?= escapeHtml(substr($row['end_datetime'], 0, 16)) ?></bdi></dd></div>
                <?php if (!empty($showHoldExpiry) && $row['status'] === 'pending' && $row['expires_at'] !== null): ?>
                    <div><dt><?= $lang['host_hold_expiry'] ?></dt><dd><bdi><?= escapeHtml(substr(min($row['expires_at'], $row['start_datetime']), 0, 16)) ?></bdi></dd></div>
                <?php endif; ?>
                <?php foreach (['total_price' => 'booking_total', 'paid_amount' => 'payment_paid_amount', 'remaining_amount' => 'host_remaining'] as $field => $label): ?>
                    <div><dt><?= $lang[$label] ?></dt><dd><bdi><?= displayAmount($row[$field]) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </article>
    <?php endforeach; ?>
</div>
