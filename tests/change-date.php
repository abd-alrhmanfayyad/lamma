<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/reservations/GuestReservation.php';
require_once __DIR__ . '/../classes/notifications/NotificationInbox.php';

// No surrounding transaction here, because changeDate() opens its own.
// 2027-02-15 is a Monday.
$clock = new DateTimeImmutable('2027-02-15 12:00:00', new DateTimeZone('Asia/Amman'));
$bookings = new GuestReservation($pdo);

$addUser = static function () use ($pdo): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash) VALUES ('Test', ?, 'x')")
        ->execute([bin2hex(random_bytes(8)) . '@example.test']);
    return (int) $pdo->lastInsertId();
};
$owner = $addUser();
$guest = $addUser();
$stranger = $addUser();
$addProperty = static function () use ($pdo, $owner): int {
    $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, booking_window_days, approval_status, is_active)
        VALUES ($owner, 1, 'دار', 'House', 'وصف', 'Test', 'عمان', 'Amman', 'شارع', 'Street', 4, 30, 'approved', 1)");
    return (int) $pdo->lastInsertId();
};
$addOption = static function (int $property, string $type, string $checkIn, string $checkOut) use ($pdo): int {
    $pdo->prepare('INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
        VALUES (?, ?, 100, ?, ?)')->execute([$property, $type, $checkIn, $checkOut]);
    return (int) $pdo->lastInsertId();
};
$property = $addProperty();
$dayUse = $addOption($property, 'day_use', '10:00', '18:00');
// Check-out is later than the next day's check-in, so neighbouring nights overlap.
$overnight = $addOption($property, 'overnight', '12:00', '14:00');
$elsewhere = $addOption($addProperty(), 'day_use', '10:00', '18:00');

$book = static function (?int $user, string $date, string $status = 'confirmed', ?string $expires = null,
    ?int $option = null, string $time = '10:00:00') use ($pdo, $dayUse): int {
    $start = "$date $time";
    $pdo->prepare("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
        guests_count, total_price, deposit_amount, payment_type, status, expires_at)
        VALUES (?, ?, ?, ? + INTERVAL 2 HOUR, 2, 100, 20, 'deposit', ?, ?)")
        ->execute([$user, $option ?? $dayUse, $start, $start, $status, $expires]);
    return (int) $pdo->lastInsertId();
};
$row = static function (int $id) use ($pdo): array {
    return $pdo->query("SELECT * FROM reservations WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
};
$paymentsOf = static function (int $id) use ($pdo): array {
    return $pdo->query("SELECT * FROM payments WHERE reservation_id = $id")->fetchAll(PDO::FETCH_ASSOC);
};
// Every notification about one booking, for any user.
$told = static function (int $id) use ($pdo): array {
    return $pdo->query("SELECT user_id, type FROM notifications WHERE subject_id = $id")->fetchAll(PDO::FETCH_NUM);
};
$refused = static function (int $id, string $date, string $key, string $label, ?int $user = null)
    use ($pdo, $bookings, $clock, $row, $told, $guest): void {
    $before = [$row($id), $told($id)];
    $result = $bookings->changeDate($id, $user ?? $guest, $date, $clock);
    check($result === $key && [$row($id), $told($id)] === $before && !$pdo->inTransaction(), $label);
};

$mine = $book($guest, '2027-02-20');
$pdo->exec("INSERT INTO payments (reservation_id, amount, currency, payment_method, payment_status)
    VALUES ($mine, 20.000, 'JOD', 'cash', 'paid')");
$before = $row($mine);
$payments = $paymentsOf($mine);
$pdo->exec("UPDATE booking_options SET price = 150 WHERE id = $dayUse");
check($bookings->changeDate($mine, $guest, '2027-02-22', $clock) === null && !$pdo->inTransaction(),
    'guest moves own reservation to a free date');
check($told($mine) === [[$owner, 'booking_guest_moved']], 'only the host is told about the new date');
$after = $row($mine);
check($after['start_datetime'] === '2027-02-22 10:00:00' && $after['end_datetime'] === '2027-02-22 18:00:00',
    'the moved stay uses the option check-in and check-out times');
unset($before['start_datetime'], $before['end_datetime'], $after['start_datetime'], $after['end_datetime']);
check($after === $before && $paymentsOf($mine) === $payments,
    'price, deposit, option, guests, status and payments stay unchanged');
$availability = new PropertyAvailability($pdo);
$ranges = static fn (string $date): int => count($availability->availabilityConflicts($property,
    "$date 10:00:00", "$date 18:00:00", $clock)['ranges']);
check($ranges('2027-02-20') === 0 && $ranges('2027-02-22') === 1, 'the old date is free and the new date is taken');
$refused($mine, '2027-02-22', 'reservation_date_same', 'the same date is refused and nothing is written');

$book($stranger, '2027-02-23');
$refused($mine, '2027-02-23', 'reservation_date_unavailable', 'a date with a confirmed booking is refused');
$book($stranger, '2027-02-24', 'pending', '2027-02-15 12:10:00');
$refused($mine, '2027-02-24', 'reservation_date_unavailable', 'a date with an open payment hold is refused');
$book($stranger, '2027-02-25', 'pending', '2027-02-15 11:59:00');
check($bookings->changeDate($mine, $guest, '2027-02-25', $clock) === null, 'an expired hold does not block the date');
$book($stranger, '2027-02-26', 'confirmed', null, $elsewhere);
check($bookings->changeDate($mine, $guest, '2027-02-26', $clock) === null,
    'a booking at another property does not block the date');

$pdo->exec("INSERT INTO blocked_dates (property_id, start_datetime, end_datetime)
    VALUES ($property, '2027-02-27 00:00:00', '2027-02-28 00:00:00')");
$refused($mine, '2027-02-27', 'reservation_date_unavailable', 'a closed date is refused');
// Day 4 is Friday, counting from Monday as 0.
$pdo->exec("INSERT INTO property_weekly_closures (property_id, day_of_week) VALUES ($property, 4)");
$refused($mine, '2027-03-05', 'reservation_date_unavailable', 'a weekly closure day is refused');
$refused($mine, '2027-02-14', 'reservation_date_unavailable', 'a past date is refused');
$refused($mine, '2027-02-15', 'reservation_date_unavailable', 'today is refused after check-in time');
$refused($mine, '2027-03-18', 'reservation_date_unavailable', 'a date outside the booking window is refused');
foreach (['' => 'an empty date', 'abc' => 'a text date', '2027-02-30' => 'an impossible date'] as $date => $label) {
    $refused($mine, $date, 'reservation_date_unavailable', "$label is refused");
}

$refused($mine, '2027-03-10', 'reservation_date_refused', "another guest cannot move the reservation", $stranger);
$refused($book(null, '2027-03-01'), '2027-03-10', 'reservation_date_refused', 'a manual booking cannot be moved by a guest');
foreach ([
    ['2027-03-02', '10:00:00', 'pending', '2027-02-15 12:10:00', 'a pending reservation'],
    ['2027-03-03', '10:00:00', 'cancelled', null, 'a cancelled reservation'],
    ['2027-02-10', '10:00:00', 'completed', null, 'a completed reservation'],
    ['2027-02-15', '11:00:00', 'confirmed', null, 'a stay in progress'],
    ['2027-02-15', '12:00:00', 'confirmed', null, 'a stay starting now'],
] as [$date, $time, $status, $expires, $label]) {
    $refused($book($guest, $date, $status, $expires, null, $time), '2027-03-10', 'reservation_date_refused',
        "$label cannot be moved");
}

$pdo->exec("UPDATE properties SET is_active = 0 WHERE id = $property");
$refused($mine, '2027-03-10', 'reservation_date_refused', 'a reservation at an inactive property cannot be moved');
$pdo->exec("UPDATE properties SET is_active = 1 WHERE id = $property");
$pdo->exec("UPDATE booking_options SET is_active = 0 WHERE id = $dayUse");
$refused($mine, '2027-03-10', 'reservation_date_unavailable', 'a deactivated booking type has no free date');

$night = $book($guest, '2027-03-08', 'confirmed', null, $overnight, '12:00:00');
$pdo->exec("UPDATE reservations SET end_datetime = '2027-03-09 14:00:00' WHERE id = $night");
check($bookings->changeDate($night, $guest, '2027-03-09', $clock) === null
    && $row($night)['start_datetime'] === '2027-03-09 12:00:00' && $row($night)['end_datetime'] === '2027-03-10 14:00:00',
    'a move that overlaps only its own old period succeeds');
$neighbour = $book($stranger, '2027-03-11', 'confirmed', null, $overnight, '12:00:00');
$refused($night, '2027-03-10', 'reservation_date_unavailable', 'a move that overlaps another guest is refused');

// The other property has no bookings on these dates.
$often = $book($guest, '2027-03-01', 'confirmed', null, $elsewhere);
foreach (['2027-03-02', '2027-03-01', '2027-03-02'] as $date) {
    check($bookings->changeDate($often, $guest, $date, $clock) === null, "the same booking moves to $date");
}
check($told($often) === array_fill(0, 3, [$owner, 'booking_guest_moved']),
    'every move gives a new notification, also when a date comes back');
$own = $book($owner, '2027-03-04', 'confirmed', null, $elsewhere);
check($bookings->changeDate($own, $owner, '2027-03-05', $clock) === null && !$told($own),
    'a host who moves a booking at their own place gets no notification');

// If the notification cannot be saved, the date must stay as it was.
$pdo->exec("CREATE TRIGGER change_date_test BEFORE INSERT ON notifications
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test failure'");
$refused($often, '2027-03-03', 'reservation_date_failed', 'without the notification the booking is not moved either');
$pdo->exec('DROP TRIGGER change_date_test');

$inbox = new NotificationInbox($pdo, $owner, false);
$items = $inbox->page('all', 'bookings', 0, 3, 'en')['items'];
check(array_column($items, 'type') === array_fill(0, 3, 'booking_guest_moved') && $items[0]['available'],
    'the moves are in the bookings filter of the host inbox');
foreach (['ar', 'en'] as $locale) {
    check($inbox->open((int) $items[0]['id'], $locale) === "host/reservations.php?reservation=$often&lang=$locale",
        "the $locale notification opens the moved booking of the host");
}
