<?php
$hostDestination = 'host-calendar';
$hostSection = 'calendar.php';
require_once __DIR__ . '/../includes/host.php';
require_once __DIR__ . '/../includes/host-reservations.php';
require_once __DIR__ . '/../classes/HostCalendar.php';

$places = array_column($host->getByOwner($ownerId), null, 'id');
$propertyId = filter_input(INPUT_GET, 'property', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($propertyId !== null && ($propertyId === false || !isset($places[$propertyId]))) {
    http_response_code(404);
    exit(escapeHtml($lang['host_property_unavailable']));
}
$propertyId ??= array_key_first($places);
$property = new Property($pdo);
$options = $propertyId === null ? [] : array_column($property->getOptions($propertyId), null, 'booking_type');
$type = $_GET['type'] ?? '';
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
$calendar = $type === null ? null : (new HostCalendar($property, $hostReservations))
    ->month($ownerId, $places[$propertyId], $month, $options[$type], $clock);
$calendarUrl = static fn (array $changes) => '?' . escapeHtml(http_build_query($changes + $filters + ['lang' => $locale]));
$symbols = ['available' => '✓', 'confirmed' => '●', 'held' => '◷', 'blocked' => '×', 'outside' => '○', 'past' => '−'];
$months = explode('|', $lang['host_month_names']);
$pageTitle = $lang['host_calendar'];
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <h1><?= $pageTitle ?></h1>
    <?php if (!$places): ?>
        <p class="host-empty muted"><?= $lang['no_listings'] ?></p>
    <?php else: ?>
        <form class="host-filters" method="get">
            <input type="hidden" name="lang" value="<?= $locale ?>">
            <input type="hidden" name="month" value="<?= $monthValue ?>">
            <input type="hidden" name="day" value="<?= $day ?>">
            <label><?= $lang['place_name'] ?>
                <select name="property">
                    <?php foreach ($places as $place): ?>
                        <option value="<?= (int) $place['id'] ?>" <?= (int) $place['id'] === $propertyId ? 'selected' : '' ?>><?= escapeHtml($place["name_$locale"]) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if ($options): ?>
                <label><?= $lang['booking_type'] ?>
                    <select name="type">
                        <?php foreach ($options as $optionType => $option): ?>
                            <option value="<?= escapeHtml($optionType) ?>" <?= $optionType === $type ? 'selected' : '' ?>><?= $lang[$optionType] ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <button class="primary" type="submit"><?= $lang['host_filter'] ?></button>
        </form>
        <?php if (!$calendar): ?>
            <p class="host-empty muted"><?= $lang['host_no_booking_options'] ?></p>
        <?php else: ?>
            <div class="host-calendar" data-refresh-seconds="<?= $calendar['refreshAfter'] ?>">
                <div class="host-calendar-heading">
                    <h2><?= $months[(int) $month->format('n') - 1] ?> <bdi><?= $month->format('Y') ?></bdi></h2>
                    <nav aria-label="<?= $lang['host_calendar'] ?>">
                        <?php if ($monthValue > '1000-01'): ?>
                            <a href="<?= $calendarUrl(['month' => $month->modify('-1 month')->format('Y-m'), 'day' => null]) ?>"><?= $lang['host_previous_month'] ?></a>
                        <?php endif; ?>
                        <a href="<?= $calendarUrl(['month' => substr($today, 0, 7), 'day' => $today]) ?>"><?= $lang['host_today'] ?></a>
                        <?php if ($monthValue < '9998-12'): ?>
                            <a href="<?= $calendarUrl(['month' => $month->modify('+1 month')->format('Y-m'), 'day' => null]) ?>"><?= $lang['host_next_month'] ?></a>
                        <?php endif; ?>
                    </nav>
                </div>
                <div class="host-calendar-grid">
                    <?php foreach (explode('|', $lang['host_weekdays']) as $weekday): ?>
                        <span class="host-calendar-weekday"><?= $weekday ?></span>
                    <?php endforeach; ?>
                    <?php for ($gap = 1; $gap < (int) $month->format('N'); $gap++): ?><span aria-hidden="true"></span><?php endfor; ?>
                    <?php foreach ($calendar['days'] as $date => $status): ?>
                        <a href="<?= $calendarUrl(['day' => $date]) ?>" data-day="<?= $date ?>" data-status="<?= $status ?>"
                            <?= $date === $day ? 'aria-current="true"' : '' ?> <?= $date === $today ? 'data-today' : '' ?>
                            aria-label="<?= $date ?> · <?= $lang['host_calendar_' . $status] ?><?= $date === $today ? ' · ' . $lang['host_today'] : '' ?>">
                            <bdi><?= (int) substr($date, -2) ?></bdi><span aria-hidden="true"><?= $symbols[$status] ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <ul class="host-calendar-legend">
                    <?php foreach ($symbols as $status => $symbol): ?>
                        <li data-status="<?= $status ?>"><span aria-hidden="true"><?= $symbol ?></span> <?= $lang['host_calendar_' . $status] ?></li>
                    <?php endforeach; ?>
                </ul>
                <section class="dashboard-section" aria-labelledby="host-calendar-details">
                    <h2 id="host-calendar-details" aria-live="polite"><?= $lang['host_calendar_bookings'] ?> <bdi data-selected-date><?= $day ?></bdi></h2>
                    <p class="host-empty muted" data-no-bookings <?= isset($calendar['bookings'][$day]) ? 'hidden' : '' ?>><?= $lang['host_no_day_bookings'] ?></p>
                    <?php $showHoldExpiry = true; ?>
                    <?php foreach ($calendar['bookings'] as $date => $reservations): ?>
                        <div data-bookings="<?= $date ?>" <?= $date !== $day ? 'hidden' : '' ?>>
                            <?php require __DIR__ . '/../includes/host-reservation-cards.php'; ?>
                        </div>
                    <?php endforeach; ?>
                </section>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>
</div>
</body>
</html>
