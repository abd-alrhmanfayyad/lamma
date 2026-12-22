<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/admin/AdminCalendar.php';

// No surrounding transaction here, because close() opens its own.
// 2027-02-15 is a Monday.
$clock = new DateTimeImmutable('2027-02-15 12:00:00', new DateTimeZone('Asia/Amman'));
$availability = new PropertyAvailability($pdo);
$calendar = new AdminCalendar($pdo, $availability);

$addUser = static function () use ($pdo): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash) VALUES ('Test', ?, 'x')")
        ->execute([bin2hex(random_bytes(8)) . '@example.test']);
    return (int) $pdo->lastInsertId();
};
$owner = $addUser();
$guest = $addUser();
$addProperty = static function () use ($pdo, $owner): int {
    $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, booking_window_days, approval_status, is_active)
        VALUES ($owner, 1, 'دار', 'House', 'وصف', 'Test', 'عمان', 'Amman', 'شارع', 'Street', 4, 60, 'approved', 1)");
    return (int) $pdo->lastInsertId();
};
$addOption = static function (int $property, string $type, string $checkIn, string $checkOut) use ($pdo): int {
    $pdo->prepare('INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
        VALUES (?, ?, 100, ?, ?)')->execute([$property, $type, $checkIn, $checkOut]);
    return (int) $pdo->lastInsertId();
};
$property = $addProperty();
$other = $addProperty();
$dayUse = $addOption($property, 'day_use', '10:00', '18:00');
$overnight = $addOption($property, 'overnight', '12:00', '14:00');
$elsewhere = $addOption($other, 'day_use', '10:00', '18:00');

$book = static function (int $option, string $start, string $end, string $status = 'confirmed',
    ?string $expires = null) use ($pdo, $guest): void {
    $pdo->prepare("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
        guests_count, total_price, deposit_amount, payment_type, status, expires_at)
        VALUES (?, ?, ?, ?, 2, 100, 20, 'deposit', ?, ?)")->execute([$guest, $option, $start, $end, $status, $expires]);
};
$count = static function () use ($pdo): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM blocked_dates')->fetchColumn();
};
$refused = static function (string $first, string $last, string $key, string $label, ?int $id = null)
    use ($pdo, $calendar, $clock, $count, $property): void {
    $before = $count();
    $result = $calendar->close($id ?? $property, $first, $last, $clock);
    check($result === $key && $count() === $before && !$pdo->inTransaction(), $label);
};
$free = static function (string $date) use ($pdo, $availability, $property, $clock): bool {
    $option = $availability->findActiveOption($property, 'day_use');
    return (bool) $availability->availablePeriod($property, Property::bookingDate($date), $option, $clock, 60);
};
$periods = static function (int $id) use ($calendar, $clock): array {
    return array_map(static fn (array $row): string => $row['start_datetime'] . ' / ' . $row['end_datetime'],
        $calendar->closures($id, $clock));
};

check($calendar->close($property, '2027-02-20', '2027-02-21', $clock) === null && !$pdo->inTransaction(),
    'admin closes a two day range');
check($periods($property) === ['2027-02-20 00:00:00 / 2027-02-22 00:00:00'],
    'the closure runs from the first day to midnight after the last day and is listed');
check(!$free('2027-02-20') && !$free('2027-02-21') && $free('2027-02-22'),
    'a closed day cannot be booked and the day after can');
check($calendar->close($property, '2027-02-24', '2027-02-24', $clock) === null
    && $periods($property)[1] === '2027-02-24 00:00:00 / 2027-02-25 00:00:00', 'one day can be closed');
check($calendar->close($property, '2027-02-15', '2027-02-15', $clock) === null, 'today can be closed when nothing is booked');
$today = (int) $calendar->closures($property, $clock)[0]['id'];
check($calendar->reopen($property, $today), 'the closure for today is reopened');

foreach ([
    ['2027-02-14', '2027-02-16', 'a past first day'],
    ['2027-02-19', '2027-02-18', 'a last day before the first'],
    ['', '', 'empty dates'],
    ['abc', '2027-02-19', 'a text date'],
    ['2027-02-30', '2027-03-02', 'an impossible date'],
    ['2027-02-19', '9999-12-31', 'a date past the database limit'],
] as [$first, $last, $label]) {
    $refused($first, $last, 'admin_calendar_bad_range', "$label is refused and nothing is written");
}

$book($dayUse, '2027-02-15 10:00:00', '2027-02-15 18:00:00');
$refused('2027-02-15', '2027-02-15', 'admin_calendar_has_booking', 'a stay in progress blocks closing');
$book($dayUse, '2027-03-01 10:00:00', '2027-03-01 18:00:00');
$refused('2027-02-27', '2027-03-02', 'admin_calendar_has_booking', 'a confirmed reservation blocks closing');
$book($dayUse, '2027-03-04 10:00:00', '2027-03-04 18:00:00', 'pending', '2027-02-15 12:10:00');
$refused('2027-03-04', '2027-03-04', 'admin_calendar_has_booking', 'an open payment hold blocks closing');
$book($overnight, '2027-03-09 12:00:00', '2027-03-10 14:00:00');
$refused('2027-03-10', '2027-03-10', 'admin_calendar_has_booking', 'a night ending on the first closed morning blocks closing');

$book($dayUse, '2027-03-13 10:00:00', '2027-03-13 18:00:00', 'pending', '2027-02-15 11:59:00');
check($calendar->close($property, '2027-03-13', '2027-03-13', $clock) === null, 'an expired hold does not block closing');
$book($dayUse, '2027-03-15 10:00:00', '2027-03-15 18:00:00', 'cancelled');
check($calendar->close($property, '2027-03-15', '2027-03-15', $clock) === null, 'a cancelled reservation does not block closing');
$book($elsewhere, '2027-03-17 10:00:00', '2027-03-17 18:00:00');
check($calendar->close($property, '2027-03-17', '2027-03-17', $clock) === null,
    'a reservation at another property does not block closing');

$refused('2027-02-21', '2027-02-23', 'admin_calendar_already_closed', 'an overlapping closure is refused');
check($calendar->close($property, '2027-02-22', '2027-02-22', $clock) === null, 'a range right after a closure can be closed');
$refused('2027-03-20', '2027-03-20', 'admin_calendar_missing', 'an unknown property is refused', 999999);

$pdo->exec("INSERT INTO blocked_dates (property_id, start_datetime, end_datetime, reason)
    VALUES ($property, '2027-02-01 00:00:00', '2027-02-02 00:00:00', 'old'),
           ($other, '2027-03-20 00:00:00', '2027-03-21 00:00:00', 'other')");
check(count($periods($property)) === 6 && $periods($other) === ['2027-03-20 00:00:00 / 2027-03-21 00:00:00'],
    'the list leaves out ended closures and other properties');

$first = (int) $calendar->closures($property, $clock)[0]['id'];
$before = $count();
check(!$calendar->reopen($other, $first) && $count() === $before, 'a closure cannot be reopened through another property');
check($calendar->reopen($property, $first) && $count() === $before - 1 && $free('2027-02-20') && !$free('2027-02-22'),
    'reopening removes only that closure and the day is free again');
check(!$calendar->reopen($property, $first) && $count() === $before - 1, 'reopening twice is refused');
