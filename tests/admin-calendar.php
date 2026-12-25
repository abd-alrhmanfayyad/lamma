<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/admin/AdminCalendar.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';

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

// The cards show the same closures as the list: today's closure counts, and an ended one does not.
$empty = $addProperty();
$pdo->exec("INSERT INTO blocked_dates (property_id, start_datetime, end_datetime)
    VALUES ($other, '2027-02-15 00:00:00', '2027-02-16 00:00:00'),
           ($other, '2027-02-14 00:00:00', '2027-02-15 12:00:00')");
$counts = $calendar->closureCounts([$property, $other, $empty], $clock);
check($counts[$property] === count($periods($property)) && $counts[$other] === 2,
    'one query counts the closures of every place without the ended ones');
check(!isset($counts[$empty]) && $calendar->closureCounts([$other], $clock) === [$other => 2]
    && $calendar->closureCounts([], $clock) === [], 'a place without closures or outside the page is left out');

// The place search.
$places = new AdminProperty($pdo);
$addPlace = static function (string $host, string $nameAr, string $nameEn, string $cityAr, string $cityEn) use ($pdo): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash) VALUES (?, ?, 'x')")
        ->execute([$host, bin2hex(random_bytes(8)) . '@example.test']);
    $pdo->prepare("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, approval_status, is_active)
        VALUES (?, 1, ?, ?, 'وصف', 'Test', ?, ?, 'شارع', 'Street', 4, 'pending', 0)")
        ->execute([(int) $pdo->lastInsertId(), $nameAr, $nameEn, $cityAr, $cityEn]);
    return (int) $pdo->lastInsertId();
};
$found = static fn (string $text): array => array_map('intval', array_column($places->getAll($text), 'id'));
$farm = $addPlace('أحمد القاضي', 'مزرعة الزيتونة', 'Olive Grove Farm', 'الأزرق', 'Azraq');
$lodge = $addPlace('Lina Haddad', 'نُزل الوادي', 'Valley_Lodge 100%', 'مأدبا', 'Madaba');

check($found('زيتون') === [$farm] && $found('grove') === [$farm], 'a place is found by part of its Arabic or English name');
check($found('مأدبا') === [$lodge] && $found('azra') === [$farm], 'a place is found by its Arabic or English city');
check($found('القاضي') === [$farm] && $found('lina h') === [$lodge], 'a place is found by the name of its host');
check($found('مزرعه الزيتونه') === [$farm] && $found('الازرق') === [$farm] && $found('احمد القاضى') === [$farm]
    && $found('نزل') === [$lodge], 'the admin search follows the Arabic spelling rules of the home search');
check($found('%') === [$lodge] && $found('_') === [$lodge] && $found('100%') === [$lodge] && $found('\\') === []
    && $found('Ol%ve') === [], 'a typed % or _ only matches itself');
check($found("#$farm") === [$farm] && $found((string) $farm) === [$farm]
    && $found('#' . strtr((string) $farm, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥',
        '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩'])) === [$farm], 'a number finds that place with or without #');
check($found("#{$farm}0") === [] && $found('#0') === [] && $found("#-$farm") === [] && $found("##$farm") === []
    && $found('#99999999999999999999') === [], 'only the exact number finds a place');
check($found('nowhere') === [] && $found('Farm Azraq') === [], 'no result, and a match stays inside one field');
check($found('') === array_map('intval', array_column($places->getAll(), 'id'))
    && array_intersect([$property, $farm, $lodge], $found('')) === [$property, $farm, $lodge],
    'without a search every place is listed, also a pending or inactive one');

$pdo->exec("INSERT INTO property_images (property_id, image_path, is_main)
    VALUES ($farm, 'assets/images/chalet.jpg', 0), ($farm, 'assets/images/farm.jpg', 1)");
$header = $places->findListed($farm);
check($header === $places->getAll("#$farm")[0] && $header['image_path'] === 'assets/images/farm.jpg'
    && $header['owner_name'] === 'أحمد القاضي', 'the page of a place shows the same details as its card');
check($places->findListed(999999) === null, 'an unknown place has no page');

// 14 lodges: a full page and one more place, with the search in the page links.
for ($number = 1; $number <= 13; $number++) {
    $addPlace('Test', "نزل $number", "Lodge $number", 'عمان', 'Amman');
}
$lodges = $places->getAll('lodge');
$first = Property::pageOf($lodges, '1');
$second = Property::pageOf($lodges, '2');
check(count($lodges) === 14 && count($first['places']) === 12 && $first['page_count'] === 2
    && array_column([...$first['places'], ...$second['places']], 'id') === array_column($lodges, 'id'),
    'a search shows 12 places per page and every place once');
$showPages = static function (array $filters, array $results): string {
    $locale = 'en';
    $dir = 'ltr';
    $lang = array_merge(require __DIR__ . '/../languages/en.php', require __DIR__ . '/../languages/reservations_en.php');
    $page = $results['page'];
    $pageCount = $results['page_count'];
    $pagesFile = 'calendar.php';
    ob_start();
    require __DIR__ . '/../includes/properties/property-pages.php';
    return ob_get_clean();
};
check(str_contains($showPages(['search' => 'نزل & #1'], $first), 'href="calendar.php?'
    . http_build_query(['search' => 'نزل & #1', 'page' => 2, 'lang' => 'en'], '', '&amp;') . '#results"'),
    'the page links stay on the closing page and keep the search');
