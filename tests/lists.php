<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';
require_once __DIR__ . '/../classes/property-edits/PropertyEditHistory.php';
require_once __DIR__ . '/../classes/reservations/GuestReservation.php';
require_once __DIR__ . '/../classes/reservations/HostReservation.php';

$pdo->beginTransaction();
try {
    $addUser = static function (string $role) use ($pdo): int {
        $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Test', ?, 'x', ?)")
            ->execute([bin2hex(random_bytes(8)) . '@example.test', $role]);
        return (int) $pdo->lastInsertId();
    };
    [$owner, $guest, $admin] = [$addUser('user'), $addUser('user'), $addUser('admin')];
    $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, approval_status)
        VALUES ($owner, 1, 'دار', 'House', 'وصف', 'Test', 'عمان', 'Amman', '', '', 4, 'approved')");
    $place = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
        VALUES ($place, 'day_use', 60, '10:00', '18:00'), ($place, 'overnight', 80, '16:00', '09:00')");
    $option = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO property_images (property_id, image_path) VALUES ($place, 'first.jpg'), ($place, 'second.jpg')");
    $day = Property::bookingClock()->modify('+3 days')->format('Y-m-d');
    $pdo->exec("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
        guests_count, total_price, deposit_amount, payment_type, status)
        VALUES ($guest, $option, '$day 10:00', '$day 18:00', 1, 60, 12, 'full', 'confirmed')");
    $booking = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO property_edit_requests (property_id, owner_id, base_snapshot) VALUES ($place, $owner, '{}')");

    // Every list that shows the photo or the price of a place.
    $clock = Property::bookingClock();
    $properties = new Property($pdo);
    $find = static fn (array $rows): array => array_column($rows, null, 'id')[$place];
    $lists = static fn (): array => [
        'the home page' => $find($properties->getVisible()),
        'the slider' => $find($properties->getFeatured(1000)),
        'the search suggestions' => $find($properties->destinations()),
        'the places of the host' => $find((new HostProperty($pdo))->getByOwner($owner)),
        'the admin list' => $find((new AdminProperty($pdo))->getAll()),
        'the edit requests' => array_column((new PropertyEditHistory($pdo))->getPendingForAdmin($admin), null, 'property_id')[$place],
        'my reservations' => (new GuestReservation($pdo))->getByUser($guest, 'all', $clock, 1)[0],
        'one reservation' => (new GuestReservation($pdo))->findForUser($booking, $guest),
    ];
    $photoIs = static function (?string $path, string $label) use ($lists): void {
        foreach ($lists() as $name => $row) {
            check($row['image_path'] === $path, "$label on $name");
        }
    };
    $priceIs = static function (?string $price, string $label) use ($lists): void {
        foreach (array_intersect_key($lists(), array_flip(['the home page', 'the slider', 'the places of the host', 'the admin list'])) as $name => $row) {
            check($row['price'] === $price, "$label on $name");
        }
    };
    $photoIs('first.jpg', 'without a cover, the oldest photo is shown');
    $pdo->exec("UPDATE property_images SET is_main = 1 WHERE property_id = $place AND image_path = 'second.jpg'");
    $photoIs('second.jpg', 'the cover photo is shown');
    $priceIs('60.000', 'the lowest price is shown');
    $pdo->exec("UPDATE booking_options SET is_active = 0 WHERE property_id = $place AND booking_type = 'day_use'");
    $priceIs('80.000', 'the price of a closed option is not shown');
    $pdo->exec("UPDATE booking_options SET is_active = 0 WHERE property_id = $place");
    $priceIs(null, 'a place without a rate has no price');
    $pdo->exec("DELETE FROM property_images WHERE property_id = $place");
    check($find((new AdminProperty($pdo))->getAll())['image_path'] === null
        && (new GuestReservation($pdo))->findForUser($booking, $guest)['image_path'] === null, 'a place without photos has no photo path');

    // 24 more reservations, one per day, to fill the pages of the guest and the host.
    for ($number = 1; $number <= 24; $number++) {
        $pdo->exec("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
            guests_count, total_price, deposit_amount, payment_type, status)
            VALUES ($guest, $option, '$day 10:00' + INTERVAL $number DAY, '$day 18:00' + INTERVAL $number DAY, 1, 60, 12, 'full', 'confirmed')");
    }
    $guestPages = array_map(static fn (int $page): array => array_column((new GuestReservation($pdo))->getByUser($guest, 'all', $clock, $page), 'id'), [1, 2, 3, 4]);
    check(array_map('count', $guestPages) === [10, 10, 5, 0] && count(array_unique(array_merge(...$guestPages))) === 25,
        'my reservations shows 10 on a page and each one once');
    // The host list reads one extra reservation, which only says that there is a next page.
    $hostPages = array_map(static fn (int $page): array => array_column((new HostReservation($pdo))->getByOwner($owner, null, 'all', $clock, $page), 'id'), [1, 2, 3]);
    check(array_map('count', $hostPages) === [21, 5, 0] && $hostPages[0][20] === $hostPages[1][0],
        'the host list shows 20 on a page and knows if there is a next one');
} finally {
    $pdo->rollBack();
}
