<?php
/**
 * @var array|null $summary
 * @var array $lang
 * @var string $locale
 * @var array $place
 * @var array $search
 * @var bool $quoteReview
 * @var bool $quoteTypeRemoved
 * @var string $requestedType
 * @var array $options
 * @var string $quoteKey
 * @var string $today
 * @var string $lastDate
 * @var string $dir
 * @var array|null $user
 * @var Closure $asset
 */

if (!isset($booking)) {
    http_response_code(404);
    exit;
}
?>
<aside id="booking" class="stay-rates card" aria-labelledby="stay-rate-heading">
    <?php if ($summary): ?>
        <?php
        // The payment window can end before the reservation status updates.
        $remaining = $summary['status'] === 'pending' ? Reservation::secondsRemaining($summary) : 0;
        $status = $summary['status'] === 'pending' && $remaining === 0 ? 'expired' : $summary['status'];
        $showReceipt = in_array($status, ['confirmed', 'ongoing', 'completed'], true);
        ?>
        <h2 id="stay-rate-heading"><?= $lang['booking_summary'] ?> <bdi>#<?= (int) $summary['id'] ?></bdi></h2>
        <p><span class="badge reservation-status" id="booking-status" data-status="<?= $status ?>"><?= $lang['booking_status_' . $status] ?></span></p>
        <dl class="stay-booking-details">
<?php /* Show the original name or city only if it has changed. */ ?>
            <?php foreach (['name' => 'place_name', 'city' => 'city'] as $field => $label): ?>
                <?php $key = "{$field}_$locale"; ?>
                <?php $historicValue = $summary[$key] ?? $place[$key]; ?>
                <?php if ($historicValue !== $place[$key]): ?>
                    <div><dt><?= $lang[$label] ?></dt><dd><bdi><?= escapeHtml($historicValue) ?></bdi></dd></div>
                <?php endif; ?>
            <?php endforeach; ?>
            <div><dt><?= $lang['booking_type'] ?></dt><dd><?= $lang[$summary['booking_type']] ?></dd></div>
            <div><dt><?= $lang['check_in'] ?></dt><dd><bdi><?= escapeHtml(substr($summary['start_datetime'], 0, 16)) ?></bdi></dd></div>
            <div><dt><?= $lang['check_out'] ?></dt><dd><bdi><?= escapeHtml(substr($summary['end_datetime'], 0, 16)) ?></bdi></dd></div>
            <div><dt><?= $lang['booking_guests'] ?></dt><dd><?= (int) $summary['guests_count'] ?></dd></div>
            <div><dt><?= $lang['booking_total'] ?></dt><dd><bdi><?= displayAmount($summary['total_price']) ?></bdi> <?= $lang['jod'] ?></dd></div>
            <?php if ($showReceipt): ?>
                <?php require __DIR__ . '/../payments/payment-receipt.php'; ?>
            <?php elseif ($status === 'pending'): ?>
                <div><dt><?= $lang['stay_deposit'] ?></dt><dd><bdi><?= displayAmount($summary['deposit_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($status === 'pending' && !$summary['payment_status']): ?>
            <div data-hold-seconds="<?= $remaining ?>" data-hold-status="booking-status">
                <p data-hold-timer><?= $lang['payment_time_left'] ?> <bdi data-countdown><?= sprintf('%02d:%02d', intdiv($remaining, 60), $remaining % 60) ?></bdi></p>
                <p data-hold-expired class="stay-expired" role="status" hidden><?= $lang['booking_status_expired'] ?></p>
                <a class="btn btn-primary btn-booking stay-booking-submit stay-payment-link" data-hold-action href="payment.php?reservation=<?= (int) $summary['id'] ?>"><?= $lang['payment_continue'] ?></a>
            </div>
            <script src="<?= $asset('assets/js/payment.js') ?>" defer></script>
        <?php endif; ?>
        <?php if ($showReceipt): ?>
            <a class="stay-back" href="index.php"><?= $lang['home'] ?></a>
        <?php else: ?>
            <a class="stay-back" href="property.php?<?= escapeHtml(http_build_query(['id' => $id] + $search)) ?>#booking"><?= $lang['booking_back'] ?></a>
        <?php endif; ?>
    <?php else: ?>
        <h2 id="stay-rate-heading"><?= $lang['place_rates'] ?></h2>
        <?php if ($bookingError): ?>
            <p class="stay-booking-error" role="alert" data-error-field="<?= $bookingError === 'booking_bad_guests' ? 'guests' : '' ?>"><?= $lang[$bookingError] ?></p>
        <?php endif; ?>
        <?php if ($quoteReview): ?>
            <p><strong><bdi><?= escapeHtml($place["name_$locale"]) ?></bdi></strong>
                · <bdi><?= escapeHtml($place["city_$locale"]) ?></bdi>
                · <?= sprintf($lang['guest_capacity'], (int) $place['capacity']) ?></p>
        <?php endif; ?>
        <?php if ($quoteTypeRemoved): ?>
            <p class="stay-muted"><?= sprintf($lang['booking_quote_type_removed'], $lang[$requestedType]) ?></p>
        <?php endif; ?>
        <?php if (!$options): ?>
            <p class="stay-muted"><?= $lang['no_rates'] ?></p>
        <?php else: ?>
            <?php
            // If the requested rate disappeared, let the guest choose a replacement.
            $selected = $requestedOption ?? ($quoteTypeRemoved ? null : $options[0]);
            $depositPercentage = displayAmount($place['deposit_percentage']);
            $rateTime = static fn (string $time): string => str_ends_with($time, ':00') ? substr($time, 0, 5) : $time;
            ?>
            <p class="stay-muted"><?= $lang['whole_place'] ?></p>
            <form class="stay-booking d-grid" method="post" action="property.php?<?= escapeHtml(http_build_query(['id' => $id, 'lang' => $locale] + $search)) ?>#booking">
                <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                <fieldset>
                    <legend class="stay-field-label"><?= $lang['booking_type'] ?></legend>
                    <?php foreach ($options as $option): ?>
                        <?php $overnight = $option['booking_type'] === 'overnight'; ?>
<?php /* Each rate needs its own token to catch changes before booking. */ ?>
                        <input type="hidden" name="quote[<?= escapeHtml($option['booking_type']) ?>]"
                               value="<?= escapeHtml(Reservation::quoteToken($place, $option, $quoteKey)) ?>">
                        <label class="stay-rate">
                            <span class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span class="stay-rate-name d-flex align-items-center gap-2 fw-bold">
                                    <input type="radio" name="type" value="<?= escapeHtml($option['booking_type']) ?>"
                                           data-price="<?= displayAmount($option['price']) ?>"
                                           data-deposit="<?= displayAmount($option['deposit_amount']) ?>"
                                           <?= ($selected['booking_type'] ?? null) === $option['booking_type'] ? 'checked' : '' ?> required>
                                    <?php icon($overnight ? 'moon' : 'sun'); ?> <?= $lang[$option['booking_type']] ?>
                                </span>
                                <strong><bdi><?= displayAmount($option['price']) ?></bdi> <?= $lang['jod'] ?></strong>
                            </span>
                            <span class="stay-rate-times d-flex flex-wrap">
                                <span><?= $lang['check_in'] ?> <bdi><?= escapeHtml($rateTime($option['check_in'])) ?></bdi></span>
                                <span><?= $lang[$overnight ? 'next_day' : 'check_out'] ?> <bdi><?= escapeHtml($rateTime($option['check_out'])) ?></bdi></span>
                            </span>
                            <noscript>
                                <span class="stay-rate-times d-flex flex-wrap"><?= $lang['stay_deposit'] ?> <bdi>(<?= $depositPercentage ?>%)</bdi>
                                    <bdi><?= displayAmount($option['deposit_amount']) ?></bdi> <?= $lang['jod'] ?></span>
                            </noscript>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <label class="stay-field" data-native-date>
                    <?= $lang['booking_date'] ?>
                    <input type="date" name="date" min="<?= $today ?>" max="<?= $lastDate ?>"
                           value="<?= escapeHtml($choices['date'] ?? '') ?>" required>
                </label>
                <section class="stay-calendar" aria-label="<?= $lang['booking_date'] ?>" hidden
                         data-property="<?= (int) $id ?>"
                         data-available="<?= $lang['calendar_available'] ?>"
                         data-blocked="<?= $lang['calendar_blocked'] ?>"
                         data-held="<?= $lang['calendar_held'] ?>"
                         data-outside="<?= $lang['calendar_outside'] ?>"
                         data-loading="<?= $lang['calendar_loading'] ?>"
                         data-required="<?= $lang['calendar_required'] ?>"
                         data-lost="<?= $lang['calendar_lost'] ?>"
                         data-error="<?= $lang['calendar_error'] ?>">
                    <div class="stay-calendar-selection">
                        <strong><?= $lang['booking_date'] ?></strong>
                        <bdi data-calendar-selection aria-live="polite"></bdi>
                        <button type="button" class="stay-calendar-refresh" data-calendar-return hidden><?= $lang['calendar_return'] ?></button>
                    </div>
                    <div class="stay-calendar-heading d-grid align-items-center">
                        <button type="button" data-calendar-prev aria-label="<?= $lang['calendar_prev'] ?>"><?php icon($dir === 'rtl' ? 'right' : 'left'); ?></button>
                        <strong data-calendar-month aria-live="polite"></strong>
                        <button type="button" data-calendar-next aria-label="<?= $lang['calendar_next'] ?>"><?php icon($dir === 'rtl' ? 'left' : 'right'); ?></button>
                    </div>
                    <div class="stay-calendar-grid d-grid" data-calendar-days></div>
                    <ul class="stay-calendar-legend d-flex flex-wrap gap-1">
                        <?php foreach (['available', 'blocked', 'held', 'outside'] as $status): ?>
                            <li class="stay-calendar-<?= $status ?>"><?= $lang['calendar_' . $status] ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <button class="stay-calendar-refresh" type="button" data-calendar-refresh><?= $lang['calendar_refresh'] ?></button>
                </section>
                <p class="stay-calendar-message" data-calendar-message role="status" hidden></p>
                <label class="stay-field">
                    <?= $lang['booking_guests'] ?>
                    <input type="number" name="guests" min="1" max="<?= (int) $place['capacity'] ?>"
                           value="<?= escapeHtml($choices['guests'] ?? '1') ?>" required>
                </label>
                <dl class="stay-booking-details" data-booking-totals aria-live="polite" hidden>
                    <div><dt><?= $lang['booking_total'] ?></dt><dd><bdi data-booking-price></bdi> <?= $lang['jod'] ?></dd></div>
                    <div><dt><?= $lang['stay_deposit'] ?> <bdi>(<?= $depositPercentage ?>%)</bdi></dt>
                        <dd><bdi data-booking-deposit></bdi> <?= $lang['jod'] ?></dd></div>
                </dl>
                <button class="btn btn-primary btn-booking stay-booking-submit" type="submit"><?= $lang[$user ? ($quoteReview ? 'booking_quote_confirm' : 'booking_submit') : 'booking_login'] ?></button>
            </form>
            <script src="<?= $asset('assets/js/booking.js') ?>" defer></script>
        <?php endif; ?>
    <?php endif; ?>
</aside>
