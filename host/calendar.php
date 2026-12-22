<?php
/**
 * @var PDO $pdo
 * @var string $locale
 */

$hostDestination = 'host-calendar';
$hostSection = 'calendar.php';
require_once __DIR__ . '/../includes/setup/host.php';
require_once __DIR__ . '/../includes/reservations/host-reservations.php';
require_once __DIR__ . '/../classes/reservations/HostCalendar.php';
require_once __DIR__ . '/../classes/reservations/HostCalendarActions.php';

$places = array_column($host->getByOwner($ownerId), null, 'id');
$propertyId = filter_input(INPUT_GET, 'property', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($propertyId !== null && ($propertyId === false || !isset($places[$propertyId]))) {
    http_response_code(404);
    showPageError($lang['host_property_unavailable']);
}
$openManualBooking = ($_GET['open'] ?? '') === 'manual';
$manualFragment = ($_GET['view'] ?? '') === 'manual';
$manualPlaces = $host->manualBookingPlaces($ownerId);
$addBookingPropertyId = isset($manualPlaces[$propertyId]) ? $propertyId
    : (count($manualPlaces) === 1 ? array_key_first($manualPlaces) : null);
$manualNeedsPlace = $manualFragment && $openManualBooking && count($manualPlaces) > 1 && $addBookingPropertyId === null;
if ($openManualBooking && $addBookingPropertyId !== null) {
    $propertyId = $addBookingPropertyId;
}
$propertyId ??= array_key_first($manualPlaces) ?? array_key_first($places);
$property = new Property($pdo);
$options = $propertyId === null ? [] : array_column($property->getOptions($propertyId), null, 'booking_type');
$type = $_GET['type'] ?? '';
$manualPlaceType = in_array($type, ['day_use', 'overnight'], true) ? $type : '';
if (!is_string($type) || !isset($options[$type])) {
    $type = array_key_first($options);
}
$today = $clock->format('Y-m-d');
$monthInput = $_GET['month'] ?? '';
$month = is_string($monthInput) && $monthInput < '9999' ? Property::bookingDate($monthInput . '-01') : null;
$month ??= $clock->modify('first day of this month')->setTime(0, 0);
$monthValue = $month->format('Y-m');
$day = $_GET['day'] ?? '';
if (!is_string($day) || !Property::bookingDate($day) || substr($day, 0, 7) !== $monthValue) {
    $day = substr($today, 0, 7) === $monthValue ? $today : $month->format('Y-m-d');
}
$filters = ['property' => $propertyId, 'month' => $monthValue, 'type' => $type, 'day' => $day];
$actionUrl = '?' . http_build_query($filters + ['lang' => $locale, 'view' => $manualFragment ? 'manual' : null]);
$activePlace = $propertyId !== null && $places[$propertyId]['approval_status'] === 'approved' && $places[$propertyId]['is_active'];
$availability = new PropertyAvailability($pdo);
$actions = new HostCalendarActions($pdo, $availability);
$scope = ['owner' => $ownerId, 'property' => $propertyId, 'day' => $day];
$flashKey = $manualFragment ? 'host_manual_booking_flash' : 'host_calendar_flash';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = formField('action');
    if ($manualFragment && !in_array($action, ['review', 'book'], true)) {
        http_response_code(400);
        exit;
    }
    // The monthly calendar submits all its pending changes together.
    if ($action === 'save_calendar') {
        $payload = formField('changes');
        $changes = strlen($payload) <= 100000 ? json_decode($payload, true, 8) : null;
        $message = !$activePlace ? 'host_action_inactive' : (is_array($changes)
            ? $actions->saveCalendarChanges($ownerId, $propertyId, $changes) : 'host_monthly_invalid');
        $_SESSION[$flashKey] = ['scope' => $scope, 'message' => $message, 'success' => $message === 'host_monthly_saved',
            'action' => $action, 'input' => []];
        header('Location: ' . $actionUrl, true, 303);
        exit;
    }
    $fields = match ($action) {
        'close' => ['close_mode', 'first_day', 'last_day', 'range_start', 'range_end', 'type', 'reason'],
        'reopen' => ['closure', 'original_start', 'original_end', 'reopen_mode', 'open_start', 'open_end', 'reopen_confirm'],
        'review' => ['booking_day', 'type', 'guests', 'guest_name', 'phone', 'notes',
            'payment', 'amount', 'method', 'reference', 'payment_notes'],
        default => [],
    };
    $input = [];
    foreach ($fields as $field) {
        $input[$field] = substr(formField($field), 0, 4001);
    }
    $message = 'host_action_inactive';
    // Only the quote kept in the session can confirm this manual booking.
    $review = $_SESSION['host_calendar_review'] ?? null;
    unset($_SESSION['host_calendar_review']);
    if ($activePlace) {
        $message = match ($action) {
            'close' => $actions->close($ownerId, $propertyId, $input),
            'reopen' => $actions->reopen($ownerId, $propertyId, $input),
            'review' => $actions->manualQuote($ownerId, $propertyId, $input),
            'book' => 'host_action_review_expired',
            default => 'host_action_failed',
        };
        if ($action === 'review' && is_array($message)) {
            $_SESSION['host_calendar_review'] = [
                'scope' => $scope, 'token' => bin2hex(random_bytes(32)), 'expires' => time() + 900,
                'quote' => $message, 'input' => $input,
            ];
            $message = null;
        } elseif ($action === 'book' && $review && $review['scope'] === $scope
            && $review['expires'] >= time() && hash_equals($review['token'], formField('review_token'))) {
            $input = $review['input'];
            $message = $actions->book($ownerId, $propertyId, $input + ['payment_received' => formField('payment_received')], $review['quote']);
        }
    }
    $success = in_array($message, ['host_action_closed', 'host_action_reopened', 'host_action_booked'], true);
    $_SESSION[$flashKey] = ['scope' => $scope, 'message' => $message, 'success' => $success,
        'action' => $action, 'input' => $success ? [] : $input];
    header('Location: ' . $actionUrl . ($manualFragment ? '' : '#host-calendar-actions'), true, 303);
    exit;
}
$flash = $_SESSION[$flashKey] ?? [];
unset($_SESSION[$flashKey]);
if (($flash['scope'] ?? null) !== $scope) {
    $flash = [];
}
if ($openManualBooking) {
    unset($_SESSION['host_calendar_review']);
}
$review = $_SESSION['host_calendar_review'] ?? null;
if (!$review || $review['scope'] !== $scope || $review['expires'] < time() || !$activePlace) {
    $review = null;
}
if ($manualFragment) {
    require __DIR__ . '/../includes/reservations/host-calendar-actions.php';
    exit;
}
$selectionStart = Property::bookingDate($day);
$calendarOptions = array_replace(array_intersect_key(['day_use' => [], 'overnight' => []], $options), $options);
$calendar = $propertyId === null ? null : (new HostCalendar($availability, $hostReservations, $actions))
    ->month($ownerId, $places[$propertyId], $month, $calendarOptions, $selectionStart, $clock);
$calendarUrl = static fn (array $changes) => '?' . escapeHtml(http_build_query($changes + $filters + ['lang' => $locale]));
$addBookingFilters = ['month' => $monthValue, 'day' => $day, 'type' => $type];
$months = explode('|', $lang['host_month_names']);
$pageTitle = $lang['host_calendar'];
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <div class="page-title host-booking-heading d-flex align-items-center flex-wrap justify-content-between">
        <h1><?= $pageTitle ?></h1>
        <?php require __DIR__ . '/../includes/reservations/host-add-booking.php'; ?>
    </div>
    <?php if (!$places): ?>
        <p class="host-empty muted card"><?= $lang['no_listings'] ?></p>
    <?php else: ?>
        <?php if (count($places) > 1): ?>
        <form class="host-filters d-flex flex-wrap align-items-end" method="get" data-calendar-property-filter
            data-discard-message="<?= escapeHtml($lang['host_monthly_discard_on_switch']) ?>">
            <input type="hidden" name="lang" value="<?= $locale ?>">
            <input type="hidden" name="month" value="<?= $monthValue ?>">
            <input type="hidden" name="day" value="<?= $day ?>">
            <select name="property" aria-label="<?= escapeHtml($lang['place_name']) ?>">
                <?php foreach ($places as $place): ?>
                    <option value="<?= (int) $place['id'] ?>" <?= (int) $place['id'] === $propertyId ? 'selected' : '' ?>><?= escapeHtml($place["name_$locale"]) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php endif; ?>
        <?php require __DIR__ . '/../includes/reservations/host-monthly-calendar.php'; ?>
    <?php endif; ?>
    <?php require __DIR__ . '/../includes/payments/host-payment-dialog.php'; ?>
</main>
</div>
</body>
</html>
