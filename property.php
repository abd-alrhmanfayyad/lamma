<?php
/**
 * @var string $locale
 * @var string $dir
 */

require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/classes/properties/Property.php';
require_once __DIR__ . '/classes/properties/PropertyReview.php';
require_once __DIR__ . '/classes/properties/MapLocation.php';
require_once __DIR__ . '/classes/favorites/Favorite.php';
require_once __DIR__ . '/classes/reservations/GuestReservation.php';

$searchKeys = array_flip(['category', 'city', 'date', 'type', 'guests', 'sort', 'page']);
$search = array_filter(array_intersect_key($_GET, $searchKeys), 'is_string');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$origin = $_GET['from'] ?? null;
$backLink = $origin === 'favorites' ? 'my-favorites.php?lang=' . $locale
    : 'index.php?' . http_build_query(['lang' => $locale] + $search);
if (in_array($origin, ['favorites', 'index'], true)) {
    $search['from'] = $origin;
}
$backLink .= $id && isset($search['from']) ? '#stay-' . $id : '#results';
$property = new Property($pdo);
$details = $id ? $property->bookingPage($id) : null;
$place = $details['place'] ?? null;
$photos = [];
$isHome = false;
$style = 'property';
$pageTitle = $lang['property_unavailable'];
$filters = $search;

if ($place) {
    $lang = array_merge($lang, require __DIR__ . "/languages/host_$locale.php",
        require __DIR__ . "/languages/booking_$locale.php");
    $filters = ['id' => $id] + $search;
    $booking = new Reservation($pdo);
    $guestBookings = new GuestReservation($pdo);
    $user = $accountUser;
    $quoteKey = $_SESSION['booking_quote_key'] ??= bin2hex(random_bytes(32));
    $clock = Property::bookingClock();
    $today = $clock->format('Y-m-d');
    $choices = $search;
    $bookingError = null;
    $draftQuote = null;
    $summary = null;
    $reservationId = filter_input(INPUT_GET, 'reservation', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $choices = ['type' => formField('type'), 'date' => formField('date'), 'guests' => formField('guests')];
        $quotes = $_POST['quote'] ?? [];
        $submittedQuote = is_array($quotes) ? ($quotes[$choices['type']] ?? '') : '';
        $submittedQuote = is_string($submittedQuote) && strlen($submittedQuote) === 64 ? $submittedQuote : '';
        if (!$user) {
            // Keep the original quote with the draft so we can spot a price change after login.
            $_SESSION['booking_draft'] = ['filters' => $filters, 'choices' => $choices, 'quote' => $submittedQuote];
            header('Location: login.php?next=booking&lang=' . $locale, true, 303);
            exit;
        }
        $result = $booking->create($id, (int) $user['id'], $choices['type'], $choices['date'], $choices['guests'],
            $submittedQuote, $quoteKey);
        if (is_int($result)) {
            header('Location: property.php?' . http_build_query($filters + ['reservation' => $result, 'lang' => $locale]) . '#booking', true, 303);
            exit;
        }
        $bookingError = $result;
        if ($bookingError === 'booking_quote_changed') {
            // Publication may have completed after the initial page read.
            $details = $property->bookingPage($id);
            $place = $details['place'] ?? null;
            if (!$place) {
                header('Location: property.php?' . http_build_query($filters) . '#booking', true, 303);
                exit;
            }
        }
    } elseif ($user && ($_SESSION['booking_draft']['filters']['id'] ?? null) === $id) {
        $choices = $_SESSION['booking_draft']['choices'];
        $draftQuote = $_SESSION['booking_draft']['quote'] ?? '';
        unset($_SESSION['booking_draft']);
    }

    $rebookId = filter_input(INPUT_GET, 'rebook', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($user && ($reservationId || $rebookId)) {
        Reservation::completeDue($pdo, $clock, (int) $user['id'], $reservationId ?: $rebookId);
    }
    if ($user && $rebookId && !$reservationId && $_SERVER['REQUEST_METHOD'] === 'GET') {
        // Only reuse choices from this guest's stay at the same property.
        $previous = $guestBookings->findForUser($rebookId, (int) $user['id'], $id, $clock);
        if ($previous && in_array($previous['status'], ['completed', 'cancelled', 'expired'], true)) {
            $choices = [
                'type' => $previous['booking_type'],
                'guests' => (string) min((int) $place['capacity'], (int) $previous['guests_count']),
            ];
            $filters['rebook'] = $rebookId;
        }
    }
    if ($user && $reservationId) {
        $summary = $guestBookings->findForUser($reservationId, (int) $user['id'], $id, $clock);
        if ($summary) {
            $filters['reservation'] = $reservationId;
        }
    }
    $pageTitle = $place["name_$locale"];
    $photos = $details['photos'];
    $amenities = $details['amenities'];
    $options = $details['options'];
    $optionsByType = array_column($options, null, 'booking_type');
    $lastDate = PropertyAvailability::lastBookingDay($clock, $place['booking_window_days'])->format('Y-m-d');
    $requestedType = $choices['type'] ?? '';
    $requestedOption = $optionsByType[$requestedType] ?? null;
    // A previous stay must never preselect a different booking type.
    if (isset($filters['rebook']) && !$requestedOption) {
        $bookingError = 'booking_quote_changed';
    }
    if ($draftQuote !== null && (!$requestedOption
        || !hash_equals(Reservation::quoteToken($place, $requestedOption, $quoteKey), $draftQuote))) {
        $bookingError = 'booking_quote_changed';
    }
    $quoteReview = $bookingError === 'booking_quote_changed';
    $quoteTypeRemoved = $quoteReview && !$requestedOption && in_array($requestedType, ['day_use', 'overnight'], true);
    if ($quoteReview) {
        $date = $choices['date'] ?? '';
        if (!Property::bookingDate($date) || $date < $today || $date > $lastDate) {
            $choices['date'] = '';
        }
        $guests = $choices['guests'] ?? '';
        if (!ctype_digit($guests) || filter_var($guests, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => (int) $place['capacity']]]) === false) {
            $choices['guests'] = '';
        }
    }
    $lang = array_merge($lang, require __DIR__ . "/languages/reviews_$locale.php");
    $requestedReviewsPage = filter_input(INPUT_GET, 'reviews_page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    $focusedReview = filter_input(INPUT_GET, 'review', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $reviewResults = (new PropertyReview($pdo))->publicPage($id, $requestedReviewsPage, $focusedReview);
    $reviewSummary = $reviewResults['summary'];
    $propertyReviews = $reviewResults['reviews'];
    $reviewsPage = $reviewResults['page'];
    $reviewsUrl = static fn (int $page): string => 'property.php?' . http_build_query(
        $filters + ['lang' => $locale] + ($page > 1 ? ['reviews_page' => $page] : [])
    ) . '#reviews';
    $previousReviewsUrl = $reviewsPage > 1 ? $reviewsUrl($reviewsPage - 1) : null;
    $moreReviewsUrl = $reviewsPage < $reviewResults['page_count'] ? $reviewsUrl($reviewsPage + 1) : null;
    if ($reviewsPage > 1) {
        $filters['reviews_page'] = $reviewsPage;
    }
} else {
    http_response_code(404);
}
$favoritePage = 'property';
$usesMap = $place && MapLocation::text($place) !== null;
header('Cache-Control: private, no-store');
$favoriteStates = $place && $accountUser ? (new Favorite($pdo))->stateForProperties(
    (int) $accountUser['id'], [$id]
) : [];
require __DIR__ . '/includes/layout/header.php';
?>
<main class="stay-page">
    <a class="stay-back" href="<?= escapeHtml($backLink) ?>">
        <?php icon($dir === 'rtl' ? 'right' : 'left'); ?> <?= $lang[$origin === 'favorites' ? 'back_favorites' : 'browse_results'] ?>
    </a>

    <?php require __DIR__ . '/includes/favorites/favorite-feedback.php'; ?>

    <?php if (!$place): ?>
        <h1><span role="alert"><?= $pageTitle ?></span></h1>
    <?php else: ?>
        <header class="stay-intro">
            <span class="stay-category"><?= escapeHtml($place["category_$locale"]) ?></span>
            <div class="favorite-title d-flex align-items-center">
                <h1><?= escapeHtml($pageTitle) ?></h1>
                <?php $favoriteProperty = $place; require __DIR__ . '/includes/favorites/favorite-button.php'; ?>
            </div>
            <p class="stay-meta">
                <span><?php icon('pin'); ?> <bdi><?= escapeHtml($place["city_$locale"]) ?></bdi></span>
                <span><?php icon('people'); ?> <?= sprintf($lang['guest_capacity'], (int) $place['capacity']) ?></span>
                <?php require __DIR__ . '/includes/reviews/review-link.php'; ?>
            </p>
        </header>

        <?php if ($photos): ?>
            <section class="stay-gallery" data-photo-count="<?= count($photos) ?>" aria-label="<?= $lang['photos'] ?>">
                <?php $galleryClass = 'stay-photo-grid'; ?>
                <?php require __DIR__ . '/includes/properties/property-photos.php'; ?>
                <?php if (count($photos) > 1): ?>
                    <a class="see-photos" data-open-photos href="<?= escapeHtml($photos[0]['image_path']) ?>"
                       target="_blank" rel="noopener"><?= $lang['show_photos'] ?> <bdi>(<?= count($photos) ?>)</bdi></a>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <div class="stay-layout d-grid align-items-start">
            <div class="stay-copy">
                <section>
                    <h2><?= $lang['place_about'] ?></h2>
                    <p class="stay-description" dir="auto"><?= escapeHtml($place["description_$locale"]) ?></p>
                </section>
                <?php if ($amenities): ?>
                    <section>
                        <h2><?= $lang['place_amenities'] ?></h2>
                        <ul class="stay-amenities d-grid">
                            <?php foreach ($amenities as $item): ?>
                                <li><?php icon('check'); ?> <?= escapeHtml($item["name_$locale"]) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
                <?php if ($usesMap): ?>
                    <section>
                        <h2><?= $lang['map_location'] ?></h2>
                        <?php pinMap($place); ?>
                        <a class="stay-map-link" href="<?= escapeHtml(MapLocation::googleMapsUrl($place)) ?>"
                           target="_blank" rel="noopener noreferrer"><?php icon('pin'); ?> <?= $lang['map_google'] ?></a>
                    </section>
                    <section class="stay-weather" aria-live="polite" hidden>
                        <div class="d-flex align-items-baseline flex-wrap gap-2 mb-2">
                            <h2 class="mb-0"><?= $lang['weather_title'] ?></h2>
                            <bdi class="stay-muted mb-0" data-weather-date></bdi>
                        </div>
                        <p class="stay-muted" data-weather-later hidden><?= $lang['weather_later'] ?></p>
                        <div data-weather-forecast>
                            <div class="stay-weather-day d-flex align-items-center flex-wrap gap-3">
                                <?php foreach (['sun', 'cloud', 'fog', 'rain', 'snow', 'storm'] as $condition): ?>
                                    <strong data-weather-icon="<?= $condition ?>" hidden>
                                        <?php icon($condition); ?> <?= $lang["weather_$condition"] ?>
                                    </strong>
                                <?php endforeach; ?>
                                <dl class="d-flex justify-content-between flex-wrap gap-2">
                                    <div><dt><?= $lang['weather_high'] ?></dt><dd><bdi dir="ltr" data-weather-high></bdi></dd></div>
                                    <div><dt><?= $lang['weather_low'] ?></dt><dd><bdi dir="ltr" data-weather-low></bdi></dd></div>
                                    <div><dt><?= $lang['weather_chance'] ?></dt><dd><bdi dir="ltr" data-weather-chance></bdi></dd></div>
                                </dl>
                            </div>
                            <small><?= $lang['weather_source'] ?> <a href="https://open-meteo.com/" dir="ltr" target="_blank" rel="noopener noreferrer">Open-Meteo</a></small>
                        </div>
                    </section>
                    <script src="<?= $hostAsset('assets/js/weather.js') ?>" defer></script>
                <?php endif; ?>
                <?php require __DIR__ . '/includes/reviews/property-reviews.php'; ?>
            </div>

            <?php require __DIR__ . '/includes/forms/booking-form.php'; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
