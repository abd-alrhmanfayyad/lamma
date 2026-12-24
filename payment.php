<?php
/** @var string $locale */

require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/classes/reservations/GuestReservation.php';
require_once __DIR__ . '/classes/payments/SandboxCheckout.php';
require_once __DIR__ . '/classes/properties/MapLocation.php';

header('Cache-Control: no-store');
$reservationId = filter_input(INPUT_GET, 'reservation', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$user = $accountUser;
if (!$user) {
    header('Location: login.php?' . http_build_query([
        'next' => 'payment', 'reservation' => $reservationId ?: '', 'lang' => $locale,
    ]), true, 303);
    exit;
}
$userId = (int) $user['id'];
$booking = new GuestReservation($pdo);
if ($reservationId) {
    // The guest may come back to this page after the stay has ended.
    Reservation::completeDue($pdo, Property::bookingClock(), $userId, $reservationId);
}
$clock = Property::bookingClock();
$summary = $reservationId ? $booking->findForUser($reservationId, $userId, clock: $clock) : null;
$lang = array_merge($lang, require __DIR__ . "/languages/host_$locale.php", require __DIR__ . "/languages/booking_$locale.php", require __DIR__ . "/languages/reservations_$locale.php");
$gateway = new StripeSandbox();
$payment = new SandboxCheckout($pdo, $gateway);
$pageUrl = 'payment.php?' . http_build_query(['reservation' => $reservationId, 'lang' => $locale]);

if (!$summary) {
    http_response_code(404);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = formField('payment_type');
    try {
        $result = $payment->start($reservationId, $userId, $type, [
            'locale' => $locale, 'name' => $summary["name_$locale"], 'note' => $lang['payment_stripe_note'],
        ]);
    } catch (StripeException $error) {
        $result = $error->getMessage();
    } catch (Throwable $error) {
        error_log('Sandbox checkout failed: ' . get_class($error));
        $result = 'payment_error';
    }
    // Only Stripe's payment page can take the guest off the site.
    if (StripeSandbox::validUrl($result)) {
        header('Location: ' . $result, true, 303);
        exit;
    }
    $_SESSION['payment_notice'] = [
        'reservation' => $reservationId, 'message' => $result, 'type' => $type === 'full' ? 'full' : null,
    ];
    header('Location: ' . $pageUrl, true, 303);
    exit;
}

$notice = null;
$previousType = null;
if ($summary && ($_SESSION['payment_notice']['reservation'] ?? null) === $reservationId) {
    $notice = $_SESSION['payment_notice']['message'];
    $previousType = $_SESSION['payment_notice']['type'];
    unset($_SESSION['payment_notice']);
}
$remaining = ($summary['status'] ?? null) === 'pending' ? Reservation::secondsRemaining($summary, $clock) : 0;
$canPay = $summary && $summary['status'] === 'pending' && !$summary['payment_status'] && $remaining > 0;
if (!$canPay && $notice === 'payment_pending') {
    // The hold ended, so there is nothing left to pay.
    $notice = null;
}
$checkout = $canPay && $gateway->configured() ? $payment->find($reservationId) : null;
$lockedType = !empty($checkout['checkout_url']) ? $checkout['payment_type'] : null;
$placePhoto = $summary['image_path'] ?? null;
$location = $summary ? $booking->confirmedLocation($reservationId, $userId, $clock) : null;
$usesMap = $location !== null;
$style = 'payment';
$pageTitle = $lang['payment_title'];
$filters = $reservationId ? ['reservation' => $reservationId] : [];
require __DIR__ . '/includes/layout/header.php';
?>
<main class="payment-page">
    <a class="payment-link" href="my-reservations.php?lang=<?= $locale ?>"><?= $lang['my_reservations'] ?></a>
    <h1><?= $canPay ? $pageTitle : $lang['reservation_details'] ?></h1>
    <?php if (!$summary): ?>
        <p role="alert"><?= $lang['payment_unavailable'] ?></p>
        <a class="payment-link" href="index.php"><?= $lang['home'] ?></a>
    <?php else: ?>
        <div class="payment-layout grid align-items-start">
            <section class="payment-card g-col-4 g-col-lg-2 card" aria-labelledby="payment-property">
                <img class="payment-photo<?= $placePhoto ? '' : ' payment-photo-fallback' ?>" src="<?= escapeHtml($placePhoto ?: 'assets/images/lamma.svg') ?>" alt="">
                <h2 id="payment-property"><?= escapeHtml($summary["name_$locale"]) ?></h2>
                <p><?= escapeHtml($summary["city_$locale"]) ?></p>
                <p><?= $lang['booking_summary'] ?> <bdi>#<?= $reservationId ?></bdi></p>
                <dl class="payment-details">
                    <div><dt><?= $lang['booking_type'] ?></dt><dd><?= $lang[$summary['booking_type']] ?></dd></div>
                    <div><dt><?= $lang['check_in'] ?></dt><dd><bdi><?= escapeHtml(substr($summary['start_datetime'], 0, 16)) ?></bdi></dd></div>
                    <div><dt><?= $lang['check_out'] ?></dt><dd><bdi><?= escapeHtml(substr($summary['end_datetime'], 0, 16)) ?></bdi></dd></div>
                    <div><dt><?= $lang['booking_guests'] ?></dt><dd><?= (int) $summary['guests_count'] ?></dd></div>
                    <div><dt><?= $lang['booking_total'] ?></dt><dd><bdi><?= displayAmount($summary['total_price']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                    <?php if ($canPay): ?>
                        <div><dt><?= $lang['payment_paid_amount'] ?></dt><dd><bdi><?= displayAmount($summary['paid_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                    <?php endif; ?>
                    <div><dt><?= $lang['reservation_created'] ?></dt><dd><bdi><?= escapeHtml(substr($summary['created_at'] ?? '—', 0, 16)) ?></bdi></dd></div>
                </dl>
            </section>
            <section class="payment-card g-col-4 g-col-lg-2 card" aria-labelledby="payment-status">
                <h2 id="payment-status"><?= $lang['booking_status_' . $summary['status']] ?></h2>
                <?php if ($notice && $notice !== 'payment_confirmed'): ?>
                    <p class="alert payment-notice" role="alert"><?= $lang[$notice] ?></p>
                <?php endif; ?>
                <?php if ($canPay): ?>
                    <div data-hold-seconds="<?= $remaining ?>" data-hold-status="payment-status">
                        <p data-hold-timer><?= $lang['payment_time_left'] ?> <bdi data-countdown><?= sprintf('%02d:%02d', intdiv($remaining, 60), $remaining % 60) ?></bdi></p>
                        <p data-hold-expired role="status" hidden><?= $lang['booking_status_expired'] ?></p>
                        <form method="post" action="<?= escapeHtml($pageUrl) ?>" data-hold-action>
                            <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                            <?php
                            $hasDeposit = Payment::depositAvailable($summary);
                            $selected = $lockedType ?? ($hasDeposit && $previousType !== 'full' ? 'deposit' : 'full');
                            ?>
                            <fieldset class="payment-options">
                                <legend><?= $lang['payment_type_label'] ?></legend>
                                <?php foreach ($lockedType ? [$lockedType] : ($hasDeposit ? ['deposit', 'full'] : ['full']) as $type): ?>
                                    <?php $due = $summary[$type === 'deposit' ? 'deposit_amount' : 'total_price']; ?>
                                    <label class="payment-option d-flex align-items-center gap-2">
                                        <input type="radio" name="payment_type" value="<?= $type ?>"
                                            data-due="<?= displayAmount($due) ?>"
                                            data-due-usd="<?= StripeSandbox::usdText($due) ?>"
                                            data-balance="<?= $type === 'deposit' ? displayAmount($summary['deposit_remaining']) : '0' ?>"
                                            <?= $type === $selected ? 'checked' : '' ?>>
                                        <?= $lang['payment_type_' . $type] ?>
                                        <strong><bdi><?= displayAmount($due) ?></bdi> <?= $lang['jod'] ?></strong>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                            <?php $due = $summary[$selected === 'deposit' ? 'deposit_amount' : 'total_price']; ?>
                            <dl class="payment-details" aria-live="polite">
                                <div><dt><?= $lang['payment_due'] ?></dt><dd><bdi data-payment-due><?= displayAmount($due) ?></bdi> <?= $lang['jod'] ?>
                                    <?= sprintf($lang['payment_about_usd'], '<bdi data-payment-usd>' . StripeSandbox::usdText($due) . '</bdi>') ?></dd></div>
                                <div><dt><?= $lang['payment_remaining'] ?></dt><dd><bdi data-payment-balance><?= $selected === 'deposit' ? displayAmount($summary['deposit_remaining']) : '0' ?></bdi> <?= $lang['jod'] ?></dd></div>
                            </dl>
                            <p><?= $lang['payment_usd_note'] ?></p>
                            <p class="alert payment-notice"><?= $lang['payment_simulated'] ?></p>
                            <p><?= $lang['reservation_no_refund'] ?></p>
                            <div class="payment-actions d-grid gap-2">
                                <?php if ($gateway->configured()): ?>
                                    <button class="btn btn-booking" type="submit"><?= $lang[$lockedType ? 'payment_recheck' : 'payment_gateway'] ?></button>
                                <?php else: ?>
                                    <p role="status"><?= $lang['payment_setup'] ?></p>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <?php if ($summary['status'] === 'cancelled' && Payment::mills($summary['paid_amount']) > 0): ?>
                        <p class="alert payment-notice"><?= $lang['reservation_no_refund'] ?></p>
                    <?php endif; ?>
                    <dl class="payment-details"><?php require __DIR__ . '/includes/payments/payment-receipt.php'; ?></dl>
                    <?php if ($summary['payments']): ?>
                        <h3><?= $lang['reservation_payment_history'] ?></h3>
                        <p><?= $lang['reservation_payment_clock'] ?></p>
                        <?php $guestPayments = $summary['payments']; require __DIR__ . '/includes/payments/guest-payment-history.php'; ?>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($summary['property_visible'] && in_array($summary['status'], ['expired', 'cancelled', 'completed'], true)): ?>
                    <a class="payment-link" href="property.php?id=<?= (int) $summary['property_id'] ?>&amp;rebook=<?= $reservationId ?>&amp;lang=<?= $locale ?>#booking"><?= $lang['reservation_rebook'] ?></a>
                <?php elseif ($summary['property_visible'] && $canPay): ?>
                    <a class="payment-link" href="property.php?id=<?= (int) $summary['property_id'] ?>&amp;lang=<?= $locale ?>#booking"><?= $lang['booking_back'] ?></a>
                <?php endif; ?>
            </section>
            <?php if ($location): ?>
                <section class="payment-card g-col-4 card" aria-labelledby="payment-location">
                    <h2 id="payment-location"><?= $lang['map_location'] ?></h2>
                    <?php placeMap('pin', $location['latitude'], $location['longitude']); ?>
                    <a class="payment-link" href="<?= escapeHtml(MapLocation::googleMapsUrl($location)) ?>"
                       target="_blank" rel="noopener noreferrer"><?= $lang['map_google'] ?></a>
                </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</main>
<script src="assets/js/payment.js" defer></script>
</body>
</html>
