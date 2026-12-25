<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/properties/Property.php';

$properties = new Property($pdo);
$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO users (name, email, password_hash) VALUES ('Test', ?, 'x')")
        ->execute([bin2hex(random_bytes(8)) . '@example.test']);
    $user = (int) $pdo->lastInsertId();

    $addProperty = static function (string $nameAr, string $nameEn, string $cityAr, string $cityEn, int $category = 1)
        use ($pdo, $user): int {
        $pdo->prepare("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
            city_ar, city_en, address_ar, address_en, capacity, approval_status)
            VALUES (?, ?, ?, ?, 'وصف', 'Test', ?, ?, 'شارع', 'Street', 4, 'approved')")
            ->execute([$user, $category, $nameAr, $nameEn, $cityAr, $cityEn]);
        return (int) $pdo->lastInsertId();
    };
    $addOption = static function (int $property, string $type, int $price, int $active = 1) use ($pdo): int {
        $pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out, is_active)
            VALUES ($property, '$type', $price, '10:00', '18:00', $active)");
        return (int) $pdo->lastInsertId();
    };
    // Each review needs its own reservation.
    $review = static function (int $property, int $option, int $stars) use ($pdo, $user): void {
        $pdo->exec("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
            guests_count, total_price, deposit_amount, payment_type, status)
            VALUES ($user, $option, '2027-01-10 10:00', '2027-01-10 12:00', 1, 100, 20, 'full', 'completed')");
        $reservation = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO property_reviews (reservation_id, property_id, user_id, stars, created_at, updated_at)
            VALUES ($reservation, $property, $user, $stars, NOW(6), NOW(6))");
    };
    $ids = static fn (array $filters = [], ?int $category = null): array
        => array_map('intval', array_column($properties->getVisible($category, $filters), 'id'));
    $search = static fn (string $text): array => $ids(['city' => $text]);

    $mist = $addProperty('كوخ الضباب', 'Mist Cabin', 'عجلون', 'Ajloun', 3);
    $irbid = $addProperty('مزرعة الريف', 'Countryside Farm', 'إربد', 'Irbid', 2);
    $aqaba = $addProperty('فيلا مُنى', 'Mona Villa', 'العقبة', 'Aqaba', 4);
    $amman = $addProperty('شاليه الآفاق', 'Horizon 100% Chalet', 'عمّان', 'Amman');
    $petra = $addProperty('شاليه أحمد', 'Rose_City Chalet', 'وادي موسى', 'Wadi Musa');

    check($search('كوخ الضباب') === [$mist] && $search('الضبا') === [$mist], 'search by all or part of an Arabic name');
    check($search('Mist Cabin') === [$mist] && $search('st cab') === [$mist], 'search by all or part of an English name');
    check($search('عجل') === [$mist] && $search('irb') === [$irbid], 'search by part of a city');
    check($search('اربد') === [$irbid] && $search('أربد') === [$irbid], 'alef with and without hamza match');
    check($search('الافاق') === [$amman] && $search('إحمد') === [$petra], 'alef with madda matches');
    check($search('العقبه') === [$aqaba] && $search('مزرعه') === [$irbid], 'ta marbuta and ha match');
    check($search('موسي') === [$petra] && $search('مني') === [$aqaba], 'alef maqsura and ya match');
    check($search('عمان') === [$amman] && $search('عمّان') === [$amman] && $search('عَمَّان') === [$amman],
        'tashkeel is ignored');
    check($search('%') === [$amman] && $search('100%') === [$amman] && $search('_') === [$petra]
        && $search('\\') === [] && $search('M%n') === [], 'wildcards only match themselves');
    check($search('Cabin Ajloun') === [] && $search('nowhere') === [], 'a match stays inside one name or city');

    // The cheapest place by day is not the cheapest overall, and Petra has no active price.
    $mistOption = $addOption($mist, 'overnight', 75);
    $irbidOption = $addOption($irbid, 'day_use', 100);
    $addOption($irbid, 'overnight', 60);
    $aqabaOption = $addOption($aqaba, 'day_use', 90);
    $addOption($aqaba, 'overnight', 290);
    $ammanOption = $addOption($amman, 'day_use', 1000);
    $petraOption = $addOption($petra, 'day_use', 10, 0);
    $newest = [$petra, $amman, $aqaba, $irbid, $mist];
    check($ids() === $newest && $ids(['sort' => 'newest']) === $newest, 'newest first by default');
    check($ids(['sort' => 'price']) === $newest && $ids(['sort' => 'p.id']) === $newest, 'unknown sort values are ignored');
    check($ids(['sort' => 'price_low']) === [$irbid, $mist, $aqaba, $amman, $petra],
        'lowest price first, places without a price last');
    check($ids(['sort' => 'price_high']) === [$amman, $aqaba, $mist, $irbid, $petra],
        'highest price first, places without a price last');
    check($ids(['sort' => 'price_low', 'type' => 'day_use']) === [$aqaba, $irbid, $amman]
        && $ids(['sort' => 'price_high', 'type' => 'overnight']) === [$aqaba, $mist, $irbid],
        'price order uses the price of the selected type');

    foreach ([[$mist, $mistOption, [5]], [$irbid, $irbidOption, [5, 4]], [$petra, $petraOption, [5, 4]], [$amman, $ammanOption, [2]]]
        as [$property, $option, $stars]) {
        foreach ($stars as $count) {
            $review($property, $option, $count);
        }
    }
    check($ids(['sort' => 'rating']) === [$mist, $petra, $irbid, $amman, $aqaba],
        'best rated first, newest first when equal, places without reviews last');
    check($ids(['sort' => 'rating', 'city' => 'شاليه']) === [$petra, $amman]
        && $ids(['sort' => 'price_low', 'city' => 'chalet'], 1) === [$amman, $petra]
        && $ids(['sort' => 'price_low', 'city' => 'chalet'], 2) === [], 'sort works with the search and category');

    // Exact availability is checked after the query and must keep its order.
    $day = Property::bookingClock()->modify('+3 days')->format('Y-m-d');
    check($ids(['sort' => 'price_high', 'type' => 'day_use', 'date' => $day]) === [$amman, $irbid, $aqaba],
        'sort works with a date');
    check($ids(['city' => 'nowhere', 'type' => 'day_use', 'date' => $day]) === [], 'a date search without matching places is empty');

    // A long list: every third place is closed on the day, and every fourth has a closed weekday.
    $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, approval_status)
        SELECT $user, 1, 'كثير', 'Many', 'وصف', 'Test', 'معان', 'Maan', 'شارع', 'Street', 4, 'approved' FROM seq_1_to_1100");
    $many = array_reverse($ids(['city' => 'Maan']));
    $from = $many[0];
    $weekday = (int) (new DateTime($day))->format('N') - 1;
    $pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
        SELECT id, 'day_use', 50, '10:00', '18:00' FROM properties WHERE id >= $from");
    $pdo->exec("INSERT INTO blocked_dates (property_id, start_datetime, end_datetime)
        SELECT id, '$day 12:00', '$day 13:00' FROM properties WHERE id >= $from AND id % 3 = 0");
    $pdo->exec("INSERT INTO property_weekly_closures SELECT id, $weekday FROM properties WHERE id >= $from AND id % 4 = 0");
    $open = array_filter(array_reverse($many), static fn (int $id): bool => $id % 3 && $id % 4);
    check(count($many) === 1100 && $ids(['city' => 'Maan', 'type' => 'day_use', 'date' => $day]) === array_values($open),
        'a date search checks every place of a long list and keeps the order');
} finally {
    $pdo->rollBack();
}
