<?php
/**
 * @var array $flash
 * @var array $options
 * @var array $lang
 * @var array|null $review
 * @var string $today
 * @var string $day
 * @var bool $manualFragment
 * @var array $manualPlaces
 * @var bool $manualNeedsPlace
 * @var int|null $propertyId
 * @var string $locale
 * @var string $monthValue
 * @var string $manualPlaceType
 * @var string $actionUrl
 * @var string|null $type
 * @var array $places
 */

$csrf = escapeHtml($_SESSION['csrf']);
$selected = static fn (string $actual, string $expected): string => $actual === $expected ? ' selected' : '';
$kinds = ['none', 'deposit', 'full', 'custom'];
// Restore the host's entries after a review or a failed booking attempt.
$manualInput = $review['input'] ?? (in_array($flash['action'] ?? '', ['review', 'book'], true) ? $flash['input'] : []);
$formValue = static fn (array $values, string $key, string $fallback = ''): string => escapeHtml($values[$key] ?? $fallback);
$optionLabels = [];
foreach ($options as $key => $option) {
    $labelKey = $key === 'overnight' ? 'host_action_option_overnight_hours' : 'host_action_option_hours';
    // Keep the times left to right inside Arabic option labels.
    $optionLabels[$key] = sprintf($lang[$labelKey], $lang[$key],
        "\u{2066}" . substr($option['check_in'], 0, 5) . "\u{2069}",
        "\u{2066}" . substr($option['check_out'], 0, 5) . "\u{2069}");
}
// Default to today if the selected calendar day has passed.
$firstFutureDay = max($today, $day);
$manualSuccess = ($flash['message'] ?? '') === 'host_action_booked';
?>
<section class="dashboard-section host-actions d-grid" id="host-calendar-actions"
    <?= $manualFragment ? 'data-manual-booking-fragment' : '' ?> <?= $manualSuccess ? 'data-manual-booking-success' : '' ?>>
    <?php if ($manualFragment && isset($flash['message'])): ?>
        <p class="host-action-message" tabindex="-1"
            data-error-field="<?= match ($flash['message']) {
                'host_action_bad_amount' => 'amount',
                'booking_bad_guests' => 'guests',
                'bad_phone' => 'phone',
                default => '',
            } ?>" role="<?= $flash['success'] ? 'status' : 'alert' ?>"><?= $lang[$flash['message']] ?></p>
    <?php endif; ?>
    <?php if ($manualFragment && !$manualPlaces): ?>
        <p role="status"><?= $lang['host_no_bookable_place'] ?></p>
    <?php endif; ?>
    <?php if ($manualFragment && $manualPlaces && !$manualSuccess): ?>
            <?php $canEnterManual = !$manualNeedsPlace && isset($manualPlaces[$propertyId]); ?>
            <div class="host-booking card" id="host-manual-booking">
                <?php if (count($manualPlaces) > 1 || !$canEnterManual): ?>
                    <form action="calendar.php#host-manual-booking" method="get" class="host-action-form" data-manual-place-form>
                        <input type="hidden" name="lang" value="<?= $locale ?>">
                        <input type="hidden" name="open" value="manual">
                        <?php if ($manualFragment): ?><input type="hidden" name="view" value="manual"><?php endif; ?>
                        <input type="hidden" name="month" value="<?= $monthValue ?>">
                        <input type="hidden" name="day" value="<?= $day ?>">
                        <input type="hidden" name="type" value="<?= escapeHtml($manualNeedsPlace ? $manualPlaceType : ($type ?? '')) ?>">
                        <label><?= $lang['place_name'] ?>
                            <select name="property" required>
                                <?php if (!$canEnterManual): ?>
                                    <option value=""><?= $lang['host_booking_choose_place'] ?></option>
                                <?php endif; ?>
                                <?php foreach ($manualPlaces as $manualPlace): ?>
                                    <option value="<?= (int) $manualPlace['id'] ?>"<?= $canEnterManual
                                        ? $selected((string) $propertyId, (string) $manualPlace['id']) : '' ?>>
                                        <?= escapeHtml($manualPlace["name_$locale"]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button class="btn btn-primary" type="submit"><?= $lang['host_booking_use_place'] ?></button>
                    </form>
                <?php else: ?>
                    <p class="muted"><?= $lang['place_name'] ?> <bdi><?= escapeHtml($manualPlaces[$propertyId]["name_$locale"]) ?></bdi></p>
                <?php endif; ?>
                <?php if ($canEnterManual): ?>
                <?php if ($review): ?>
                    <div class="host-manual-review" data-manual-review>
                    <?php $quote = $review['quote']; ?>
                    <h3 class="host-manual-review-title" tabindex="-1"><?= $lang['host_action_review_title'] ?></h3>
                    <dl>
                        <?php if (isset($quote['terms'])): ?>
                            <div><dt><?= $lang['place_name'] ?></dt><dd><bdi><?= escapeHtml($quote["place_name_$locale"]) ?></bdi></dd></div>
                            <div><dt><?= $lang['city'] ?></dt><dd><bdi><?= escapeHtml($quote["city_$locale"]) ?></bdi></dd></div>
                            <div><dt><?= $lang['capacity'] ?></dt><dd><bdi><?= $quote['capacity'] ?></bdi></dd></div>
                        <?php endif; ?>
                        <div><dt><?= $lang['booking_type'] ?></dt><dd><?= $lang[$quote['type']] ?></dd></div>
                        <div><dt><?= $lang['host_guest'] ?></dt><dd><bdi><?= escapeHtml($quote['name']) ?></bdi></dd></div>
                        <div><dt><?= $lang['host_action_phone'] ?></dt><dd><bdi><?= escapeHtml($quote['phone']) ?></bdi></dd></div>
                        <div><dt><?= $lang['booking_guests'] ?></dt><dd><bdi><?= (int) $quote['guests'] ?></bdi></dd></div>
                        <?php foreach (['start' => 'check_in', 'end' => 'check_out'] as $key => $label): ?>
                            <?php $time = str_ends_with($quote[$key], ':00') ? substr($quote[$key], 0, -3) : $quote[$key]; ?>
                            <div><dt><?= $lang[$label] ?></dt><dd><bdi><?= escapeHtml($time) ?></bdi></dd></div>
                        <?php endforeach; ?>
                        <?php foreach (['total' => 'booking_total', 'deposit' => 'stay_deposit',
                            'amount' => 'host_action_payment_amount', 'remaining' => 'host_remaining'] as $key => $label): ?>
                            <div>
                                <dt>
                                    <?= $lang[$label] ?>
                                    <?php if ($key === 'deposit' && isset($quote['deposit_percentage'])): ?>
                                        <bdi>(<?= displayAmount($quote['deposit_percentage']) ?>%)</bdi>
                                    <?php endif; ?>
                                </dt>
                                <dd><bdi><?= displayAmount($quote[$key]) ?></bdi> <?= $lang['jod'] ?></dd>
                            </div>
                        <?php endforeach; ?>
                        <div><dt><?= $lang['payment_type_label'] ?></dt><dd><?= $lang['payment_type_' . $quote['payment']] ?></dd></div>
                        <?php if ($quote['method']): ?>
                            <div><dt><?= $lang['host_payment_method'] ?></dt><dd><?= $lang['host_method_' . $quote['method']] ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <form action="<?= escapeHtml($actionUrl) ?>" method="post" class="host-action-form">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="book">
                        <input type="hidden" name="review_token" value="<?= escapeHtml($review['token']) ?>">
<?php /* Only ask the host to confirm receipt when a payment is included. */ ?>
                        <?php if ($quote['method']): ?>
                            <label class="host-action-checkbox"><input type="checkbox" name="payment_received" value="1" required> <?= $lang['host_action_payment_confirm'] ?></label>
                        <?php endif; ?>
                        <button class="btn btn-primary" type="submit"><?= $lang['host_action_book_save'] ?></button>
                        <?php if ($manualFragment): ?>
                            <button type="button" class="host-manual-edit" data-manual-edit><?= $lang['host_booking_edit'] ?></button>
                        <?php endif; ?>
                    </form>
                    </div>
                <?php endif; ?>
                <form action="<?= escapeHtml($actionUrl) ?>" method="post" class="host-action-form" data-mode-form data-manual-booking-form <?= $review && $manualFragment ? 'hidden' : '' ?>>
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="review">
                    <label><?= $lang['host_action_check_in_date'] ?>
                        <input type="date" name="booking_day" min="<?= $today ?>" value="<?= $formValue($manualInput, 'booking_day', $firstFutureDay) ?>" required>
                    </label>
                    <label><?= $lang['booking_type'] ?>
                        <select name="type">
                            <?php foreach ($optionLabels as $key => $label): ?>
                                <option value="<?= $key ?>"<?= $selected($manualInput['type'] ?? $type, $key) ?>><?= escapeHtml($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><?= $lang['host_guest'] ?>
                        <input name="guest_name" maxlength="120" value="<?= $formValue($manualInput, 'guest_name') ?>" dir="auto" required>
                    </label>
                    <label><?= $lang['host_action_phone'] ?>
                        <input type="tel" name="phone" placeholder="0791234567" value="<?= $formValue($manualInput, 'phone') ?>" dir="ltr" required>
                    </label>
                    <label><?= $lang['booking_guests'] ?>
                        <input type="number" name="guests" min="1" max="<?= (int) $places[$propertyId]['capacity'] ?>" value="<?= $formValue($manualInput, 'guests', '1') ?>" required>
                    </label>
                    <label><?= $lang['host_action_payment'] ?>
                        <select name="payment" data-mode>
                            <?php foreach ($kinds as $kind): ?>
                                <option value="<?= $kind ?>"<?= $selected($manualInput['payment'] ?? 'none', $kind) ?>><?= $lang['payment_type_' . $kind] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label data-modes="custom"><?= $lang['host_action_payment_amount'] ?> (<?= $lang['jod'] ?>)
                        <input type="number" name="amount" min="0.001" step="0.001" data-required value="<?= $formValue($manualInput, 'amount') ?>">
                    </label>
                    <label data-modes="deposit full custom"><?= $lang['host_payment_method'] ?>
                        <select name="method" data-required>
                            <option value=""><?= $lang['host_action_choose_method'] ?></option>
                            <?php foreach (HostCalendarActions::PAYMENT_METHODS as $method): ?>
                                <option value="<?= $method ?>"<?= $selected($manualInput['method'] ?? '', $method) ?>><?= $lang['host_method_' . $method] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label data-modes="deposit full custom"><?= $lang['host_action_reference'] ?>
                        <input name="reference" maxlength="120" dir="auto" value="<?= $formValue($manualInput, 'reference') ?>">
                    </label>
                    <label data-modes="deposit full custom"><?= $lang['host_action_payment_notes'] ?>
                        <textarea name="payment_notes" maxlength="500" rows="2" dir="auto"><?= $formValue($manualInput, 'payment_notes') ?></textarea>
                    </label>
                    <label class="host-action-wide"><?= $lang['host_action_private_notes'] ?>
                        <textarea name="notes" maxlength="500" rows="2" dir="auto"><?= $formValue($manualInput, 'notes') ?></textarea>
                    </label>
                    <button class="btn btn-primary" type="submit"><?= $lang[$review ? 'host_action_review_again' : 'host_action_review_button'] ?></button>
                </form>
                <?php endif; ?>
            </div>
    <?php endif; ?>
</section>
