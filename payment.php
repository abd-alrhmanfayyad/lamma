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
$checkIn = substr($summary['start_datetime'] ?? '', 0, 16);
$checkOut = substr($summary['end_datetime'] ?? '', 0, 16);
$gateway = new StripeSandbox();
$payment = new SandboxCheckout($pdo, $gateway);
$pageUrl = 'payment.php?' . http_build_query(['reservation' => $reservationId, 'lang' => $locale]);

if (!$summary) {
    http_response_code(404);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = formField('payment_type');
    // These invisible marks do the job of <bdi> on Stripe's page. They keep dates in order inside Arabic text.
    $ltr = static fn (string $date): string => "\u{2066}$date\u{2069}";
    try {
        $result = $payment->start($reservationId, $userId, $type, [
            'locale' => $locale, 'name' => $summary["name_$locale"], 'note' => $lang['payment_stripe_note'],
            'dates' => "{$lang['check_in']} {$ltr($checkIn)} · {$lang['check_out']} {$ltr($checkOut)}",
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
$paid = $summary && $summary['status'] === 'confirmed' && Payment::mills($summary['paid_amount']) > 0;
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
        <?php /* On phones the payment card comes before the details, so the button is easy to reach. */ ?>
        <div class="payment-layout grid align-items-start">
            <header class="payment-place g-col-4 g-col-lg-2 card">
                <img class="<?= $placePhoto ? '' : 'payment-photo-fallback' ?>" src="<?= escapeHtml($placePhoto ?: 'assets/images/lamma.svg') ?>" alt="">
                <div>
                    <h2><?= escapeHtml($summary["name_$locale"]) ?></h2>
                    <p><?= escapeHtml($summary["city_$locale"]) ?> · <bdi>#<?= $reservationId ?></bdi></p>
                </div>
            </header>
            <section class="payment-card payment-main g-col-4 g-col-lg-2 card" aria-labelledby="payment-status">
                <?php if (!$paid): ?>
                    <h2 id="payment-status"><?= $lang['booking_status_' . $summary['status']] ?></h2>
                <?php endif; ?>
                <?php if ($notice && $notice !== 'payment_confirmed'): ?>
                    <p class="alert payment-notice" role="alert"><?= $lang[$notice] ?></p>
                <?php endif; ?>
                <?php require __DIR__ . '/includes/payments/' . ($canPay ? 'payment-form.php' : 'payment-result.php'); ?>
                <?php if ($summary['property_visible'] && in_array($summary['status'], ['expired', 'cancelled', 'completed'], true)): ?>
                    <a class="payment-link" href="property.php?id=<?= (int) $summary['property_id'] ?>&amp;rebook=<?= $reservationId ?>&amp;lang=<?= $locale ?>#booking"><?= $lang['reservation_rebook'] ?></a>
                <?php elseif ($summary['property_visible'] && $canPay): ?>
                    <a class="payment-link" href="property.php?id=<?= (int) $summary['property_id'] ?>&amp;lang=<?= $locale ?>#booking"><?= $lang['booking_back'] ?></a>
                <?php endif; ?>
            </section>
            <section class="payment-card g-col-4 g-col-lg-2 card" aria-labelledby="payment-booking">
                <h2 id="payment-booking"><?= $lang['booking_summary'] ?></h2>
                <dl class="payment-details">
                    <div><dt><?= $lang['check_in'] ?></dt><dd><bdi><?= escapeHtml($checkIn) ?></bdi></dd></div>
                    <div><dt><?= $lang['check_out'] ?></dt><dd><bdi><?= escapeHtml($checkOut) ?></bdi></dd></div>
                    <div><dt><?= $lang['booking_type'] ?></dt><dd><?= $lang[$summary['booking_type']] ?></dd></div>
                    <div><dt><?= $lang['booking_guests'] ?></dt><dd><?= (int) $summary['guests_count'] ?></dd></div>
                    <div><dt><?= $lang['booking_total'] ?></dt><dd><bdi><?= displayAmount($summary['total_price']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                    <div><dt><?= $lang['reservation_created'] ?></dt><dd><bdi><?= escapeHtml(substr($summary['created_at'] ?? '—', 0, 16)) ?></bdi></dd></div>
                </dl>
            </section>
            <?php if ($location): ?>
                <section class="payment-card g-col-4 card" aria-labelledby="payment-location">
                    <h2 id="payment-location"><?= $lang['map_location'] ?></h2>
                    <?php placeMap('pin', $location['latitude'], $location['longitude']); ?>
                    <a class="payment-link" href="<?= escapeHtml(MapLocation::googleMapsUrl($location)) ?>"
                       target="_blank" rel="noopener noreferrer"><?php icon('pin'); ?> <?= $lang['map_google'] ?></a>
                </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</main>
<script src="assets/js/payment.js" defer></script>
</body>
</html>
