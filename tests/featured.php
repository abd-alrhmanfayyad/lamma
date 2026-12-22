<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/properties/Property.php';

$properties = new Property($pdo);
$pdo->beginTransaction();
try {
    check($properties->getFeatured() === [], 'no featured properties without properties');

    $pdo->prepare("INSERT INTO users (name, email, password_hash) VALUES ('Test', ?, 'x')")
        ->execute([bin2hex(random_bytes(8)) . '@example.test']);
    $user = (int) $pdo->lastInsertId();

    $addProperty = static function (string $approval = 'approved', int $active = 1, bool $photo = true) use ($pdo, $user): int {
        $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
            city_ar, city_en, address_ar, address_en, capacity, approval_status, is_active)
            VALUES ($user, 1, 'دار', 'House', 'وصف', 'Test', 'عمان', 'Amman', 'شارع', 'Street', 4, '$approval', $active)");
        $id = (int) $pdo->lastInsertId();
        if ($photo) {
            $pdo->exec("INSERT INTO property_images (property_id, image_path) VALUES ($id, 'uploads/$id.jpg')");
        }
        return $id;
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

    $best = $addProperty();
    $bestOption = $addOption($best, 'day_use', 90);
    $addOption($best, 'overnight', 50, 0);
    $review($best, $bestOption, 5);
    $good = $addProperty();
    $goodOption = $addOption($good, 'day_use', 120);
    $addOption($good, 'overnight', 80);
    $review($good, $goodOption, 5);
    $review($good, $goodOption, 2);
    $olderUnrated = $addProperty();
    $newerUnrated = $addProperty();
    $addProperty('pending');
    $addProperty('approved', 0);
    $addProperty('approved', 1, false);
    $pdo->exec("INSERT INTO property_images (property_id, image_path, is_main) VALUES ($best, 'uploads/main.jpg', 1)");

    $featured = $properties->getFeatured();
    $ids = array_map('intval', array_column($featured, 'id'));
    check($ids === [$best, $good, $newerUnrated, $olderUnrated],
        'featured order is rating then newest, without pending, inactive or photo-less properties');
    check((float) $featured[0]['rating'] === 5.0 && (float) $featured[1]['rating'] === 3.5
        && $featured[2]['rating'] === null, 'featured rating is the average of the reviews');
    check((float) $featured[0]['price'] === 90.0 && (float) $featured[1]['price'] === 80.0
        && $featured[2]['price'] === null, 'featured price is the lowest active price');
    check($featured[0]['image_path'] === 'uploads/main.jpg', 'featured photo is the main photo');
    check(array_map('intval', array_column($properties->getFeatured(2), 'id')) === [$best, $good],
        'featured limit works');
    $addProperty();
    $addProperty();
    check(count($properties->getFeatured()) === 5, 'five featured properties by default');
} finally {
    $pdo->rollBack();
}
