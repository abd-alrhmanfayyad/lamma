<?php
/** @var string $locale */

$hostDestination = 'host-reservations';
require_once __DIR__ . '/../includes/setup/host.php';
require_once __DIR__ . '/../includes/reservations/host-reservations.php';

$statusLabels = [
    'all' => 'host_all_reservations',
    'upcoming' => 'host_checkins',
    'pending' => 'reservation_filter_pending',
    'confirmed' => 'reservation_filter_confirmed',
    'ongoing' => 'reservation_filter_ongoing',
    'previous' => 'reservation_filter_previous',
    'cancelled' => 'host_cancelled',
    'expired' => 'host_expired',
];
$filter = $_GET['filter'] ?? 'all';
if (!is_string($filter) || !isset($statusLabels[$filter])) {
    $filter = 'all';
}
$propertyId = filter_input(INPUT_GET, 'property', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$selectedId = filter_input(INPUT_GET, 'reservation', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$selected = $selectedId ? $hostReservations->findForOwner($ownerId, $selectedId, $clock) : null;
if (isset($_GET['reservation']) && !$selected) {
    http_response_code(404);
    showPageError($lang['host_no_reservations']);
}
$places = $host->getByOwner($ownerId);
if ($propertyId && !in_array($propertyId, array_map('intval', array_column($places, 'id')), true)) {
    http_response_code(404);
    showPageError($lang['host_no_reservations']);
}
// A notification can link straight to one booking outside the current filters.
$reservations = $selected ? [$selected] : $hostReservations->getByOwner($ownerId, $propertyId, $filter, $clock, $page);
$hasNext = count($reservations) > 20;
if ($hasNext) {
    array_pop($reservations);
}
$filters = ['property' => $propertyId, 'filter' => $filter, 'page' => $page];
if ($selected) {
    $filters = ['reservation' => $selectedId];
}
$manualPlaces = $host->manualBookingPlaces($ownerId);
$addBookingPropertyId = isset($manualPlaces[$propertyId]) ? $propertyId
    : (count($manualPlaces) === 1 ? array_key_first($manualPlaces) : null);
$pageUrl = static fn (int $number): string => '?' . escapeHtml(
    http_build_query(array_replace($filters, ['page' => $number, 'lang' => $locale]))
);
$pageTitle = $lang['incoming_reservations'];
$hostSection = 'reservations.php';
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <div class="page-title host-booking-heading d-flex align-items-center flex-wrap justify-content-between">
        <h1><?= $pageTitle ?></h1>
        <?php if (!$selected) require __DIR__ . '/../includes/reservations/host-add-booking.php'; ?>
    </div>
    <?php if ($selected): ?>
        <a class="back d-inline-flex align-items-center" href="reservations.php?lang=<?= $locale ?>"><?= $lang['host_all_reservations'] ?></a>
    <?php else: ?>
    <form class="host-filters d-flex flex-wrap align-items-end" method="get" data-host-filters>
        <input type="hidden" name="lang" value="<?= $locale ?>">
        <select name="property" aria-label="<?= escapeHtml($lang['place_name']) ?>">
            <option value=""><?= $lang['host_all_properties'] ?></option>
            <?php foreach ($places as $place): ?>
                <option value="<?= (int) $place['id'] ?>" <?= (int) $place['id'] === $propertyId ? 'selected' : '' ?>><?= escapeHtml($place["name_$locale"]) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="filter" aria-label="<?= escapeHtml($lang['reservation_filters']) ?>">
            <?php foreach ($statusLabels as $value => $label): ?>
                <option value="<?= $value ?>" <?= $filter === $value ? 'selected' : '' ?>><?= $lang[$label] ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>
    <?php if ($reservations): ?>
        <?php require __DIR__ . '/../includes/reservations/host-reservation-cards.php'; ?>
    <?php else: ?>
        <p class="host-empty muted card"><?= $lang['host_no_reservations'] ?></p>
    <?php endif; ?>
    <?php if (!$selected && ($page > 1 || $hasNext)): ?>
        <nav class="host-pages justify-content-center d-flex flex-wrap align-items-end" aria-label="<?= $lang['reservation_pages'] ?>">
            <?php if ($page > 1): ?><a href="<?= $pageUrl($page - 1) ?>"><?= $lang['reservation_previous_page'] ?></a><?php endif; ?>
            <bdi><?= $page ?></bdi>
            <?php if ($hasNext): ?><a href="<?= $pageUrl($page + 1) ?>"><?= $lang['reservation_next_page'] ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php require __DIR__ . '/../includes/payments/host-payment-dialog.php'; ?>
</main>
</div>
</body>
</html>
