<?php
require_once __DIR__ . '/includes/account.php';
require_once __DIR__ . '/classes/Property.php';
require_once __DIR__ . '/classes/Reservation.php';
require_once __DIR__ . '/includes/property-display.php';

$searchKeys = array_flip(['category', 'city', 'date', 'type', 'guests']);
$search = array_filter(array_intersect_key($_GET, $searchKeys), 'is_string');
$backLink = 'index.php' . ($search ? '?' . http_build_query($search) : '') . '#results';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$property = new Property($pdo);
$place = $id ? $property->findVisible($id) : null;
$photos = [];
$isHome = false;
$style = 'property';
$pageTitle = $lang['property_unavailable'];
$filters = $search;

if ($place) {
    $lang = array_merge($lang, require __DIR__ . "/languages/host_$locale.php",
        require __DIR__ . "/languages/booking_$locale.php");
    $photos = $property->getPhotos($id);
    $amenities = $property->getAmenities($id);
    $options = $property->getOptions($id);
    $pageTitle = $place["name_$locale"];
    $filters = ['id' => $id] + $search;
    $booking = new Reservation($pdo, $property);
    $user = $auth->currentUser();
    $clock = Property::bookingClock();
    $today = $clock->format('Y-m-d');
    $lastDate = Property::lastBookingDay($clock, $place['booking_window_days'])->format('Y-m-d');
    $choices = $search;
    $bookingError = null;
    $summary = null;
    $reservationId = filter_input(INPUT_GET, 'reservation', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $choices = ['type' => formField('type'), 'date' => formField('date'), 'guests' => formField('guests')];
        if (!$user) {
            $_SESSION['booking_draft'] = ['filters' => $filters, 'choices' => $choices];
            header('Location: login.php?next=booking', true, 303);
            exit;
        }
        $result = $booking->create($id, (int) $user['id'], $choices['type'], $choices['date'], $choices['guests']);
        if (is_int($result)) {
            header('Location: property.php?' . http_build_query($filters + ['reservation' => $result]) . '#booking', true, 303);
            exit;
        }
        $bookingError = $result;
    } elseif ($user && ($_SESSION['booking_draft']['filters']['id'] ?? null) === $id) {
        $choices = $_SESSION['booking_draft']['choices'];
        unset($_SESSION['booking_draft']);
    }

    $rebookId = filter_input(INPUT_GET, 'rebook', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($user && ($reservationId || $rebookId)) {
        Reservation::completeDue($pdo, $clock);
    }
    if ($user && $rebookId && !$reservationId && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $previous = $booking->findForUser($rebookId, (int) $user['id'], $id, $clock);
        if ($previous && in_array($previous['status'], ['completed', 'cancelled', 'expired'], true)) {
            $choices = [
                'type' => $previous['booking_type'],
                'guests' => (string) min((int) $place['capacity'], (int) $previous['guests_count']),
            ];
            $filters['rebook'] = $rebookId;
        }
    }
    if ($user && $reservationId) {
        header('Cache-Control: no-store');
        $summary = $booking->findForUser($reservationId, (int) $user['id'], $id, $clock);
        if ($summary) {
            $filters['reservation'] = $reservationId;
        }
    }
} else {
    http_response_code(404);
}
require __DIR__ . '/includes/header.php';
?>
<main class="stay-page">
    <a class="stay-back" href="<?= escapeHtml($backLink) ?>">
        <?php icon($dir === 'rtl' ? 'right' : 'left'); ?> <?= $lang['browse_results'] ?>
    </a>

    <?php if (!$place): ?>
        <h1><span role="alert"><?= $pageTitle ?></span></h1>
    <?php else: ?>
        <header class="stay-intro">
            <span class="stay-category"><?= escapeHtml($place["category_$locale"]) ?></span>
            <h1><?= escapeHtml($pageTitle) ?></h1>
            <p class="stay-meta">
                <span><?php icon('pin'); ?> <bdi><?= escapeHtml($place["city_$locale"]) ?></bdi></span>
                <span><?php icon('people'); ?> <?= sprintf($lang['guest_capacity'], (int) $place['capacity']) ?></span>
            </p>
        </header>

        <?php if ($photos): ?>
            <section class="stay-gallery" data-photo-count="<?= count($photos) ?>" aria-label="<?= $lang['photos'] ?>">
                <?php $galleryClass = 'stay-photo-grid'; ?>
                <?php require __DIR__ . '/includes/property-photos.php'; ?>
                <?php if (count($photos) > 1): ?>
                    <a class="see-photos" data-open-photos href="<?= escapeHtml($photos[0]['image_path']) ?>"
                       target="_blank" rel="noopener"><?= $lang['show_photos'] ?> <bdi>(<?= count($photos) ?>)</bdi></a>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <div class="stay-layout">
            <div class="stay-copy">
                <section>
                    <h2><?= $lang['place_about'] ?></h2>
                    <p class="stay-description" dir="auto"><?= escapeHtml($place["description_$locale"]) ?></p>
                </section>
                <?php if ($amenities): ?>
                    <section>
                        <h2><?= $lang['place_amenities'] ?></h2>
                        <ul class="stay-amenities">
                            <?php foreach ($amenities as $item): ?>
                                <li><?php icon('check'); ?> <?= escapeHtml($item["name_$locale"]) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            </div>

            <?php require __DIR__ . '/includes/booking-form.php'; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
