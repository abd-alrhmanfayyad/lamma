<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/reservations/GuestReservation.php';

$clock = new DateTimeImmutable('2027-02-15 12:00:00', new DateTimeZone('Asia/Amman'));
$bookings = new GuestReservation($pdo);
$pdo->beginTransaction();
try {
    $addUser = static function () use ($pdo): int {
        $pdo->prepare("INSERT INTO users (name, email, password_hash) VALUES ('Test', ?, 'x')")
            ->execute([bin2hex(random_bytes(8)) . '@example.test']);
        return (int) $pdo->lastInsertId();
    };
    $owner = $addUser();
    $guest = $addUser();
    $stranger = $addUser();
    $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, approval_status, is_active)
        VALUES ($owner, 1, 'دار', 'House', 'وصف', 'Test', 'عمان', 'Amman', 'شارع', 'Street', 4, 'approved', 1)");
    $property = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
        VALUES ($property, 'day_use', 100, '10:00', '18:00')");
    $option = (int) $pdo->lastInsertId();

    // Every stay lasts two hours. Confirmed stays have no payment deadline.
    $book = static function (?int $user, string $start, string $status, ?string $expires = null) use ($pdo, $option): int {
        $pdo->prepare("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
            guests_count, total_price, deposit_amount, payment_type, status, expires_at)
            VALUES (?, ?, ?, ? + INTERVAL 2 HOUR, 1, 100, 20, 'full', ?, ?)")
            ->execute([$user, $option, $start, $start, $status, $expires]);
        return (int) $pdo->lastInsertId();
    };
    $row = static function (int $id) use ($pdo): array {
        return $pdo->query("SELECT status, cancelled_at, cancelled_by_host_id, cancellation_reason
            FROM reservations WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    };

    $upcoming = $book($guest, '2027-02-20 10:00:00', 'confirmed');
    $pdo->exec("INSERT INTO payments (reservation_id, amount, currency, payment_method, payment_status)
        VALUES ($upcoming, 20.000, 'JOD', 'cash', 'paid')");
    $payment = $pdo->query("SELECT * FROM payments WHERE reservation_id = $upcoming")->fetchAll(PDO::FETCH_ASSOC);
    check($bookings->cancel($upcoming, $guest, $clock) && $row($upcoming)['status'] === 'cancelled',
        'guest cancels own upcoming reservation');
    $stored = $row($upcoming);
    check($stored['cancelled_at'] === '2027-02-15 12:00:00' && (int) $stored['cancelled_by_host_id'] === $guest
        && $stored['cancellation_reason'] === 'guest_request', 'guest cancellation records time, user and reason');
    check(!$bookings->cancel($upcoming, $guest, $clock->modify('+1 hour')) && $row($upcoming) === $stored,
        'cancelling twice changes nothing');
    check($pdo->query("SELECT * FROM payments WHERE reservation_id = $upcoming")->fetchAll(PDO::FETCH_ASSOC) === $payment,
        'guest cancellation leaves payments untouched');
    $listed = array_column($bookings->getByUser($guest, 'cancelled', $clock, 1), 'status', 'id');
    check(($listed[$upcoming] ?? null) === 'cancelled', 'cancelled reservation shows as cancelled in the guest list');

    $others = $book($guest, '2027-02-21 10:00:00', 'confirmed');
    check(!$bookings->cancel($others, $stranger, $clock) && $row($others)['status'] === 'confirmed',
        'another guest cannot cancel the reservation');
    $manual = $book(null, '2027-02-22 10:00:00', 'confirmed');
    check(!$bookings->cancel($manual, $guest, $clock) && $row($manual)['status'] === 'confirmed',
        'a manual booking cannot be cancelled by a guest');

    $held = $book($guest, '2027-02-23 10:00:00', 'pending', '2027-02-15 12:10:00');
    check($bookings->cancel($held, $guest, $clock) && $row($held)['status'] === 'cancelled',
        'pending reservation with an open hold is cancelled');
    foreach (['2027-02-15 12:00:00' => 'ends now', '2027-02-15 11:59:00' => 'has passed'] as $expires => $label) {
        $lapsed = $book($guest, '2027-02-24 10:00:00', 'pending', $expires);
        check(!$bookings->cancel($lapsed, $guest, $clock) && $row($lapsed)['status'] === 'pending',
            "pending reservation is refused when the hold $label");
    }

    foreach ([
        ['2027-02-15 12:00:00', 'confirmed', 'a stay starting now'],
        ['2027-02-15 11:00:00', 'confirmed', 'a stay in progress'],
        ['2027-02-10 10:00:00', 'completed', 'a completed stay'],
        ['2027-02-25 10:00:00', 'expired', 'an expired reservation'],
    ] as [$start, $status, $label]) {
        $closed = $book($guest, $start, $status);
        check(!$bookings->cancel($closed, $guest, $clock) && $row($closed)['status'] === $status,
            "$label cannot be cancelled");
    }

    $slot = $book($guest, '2027-02-26 10:00:00', 'confirmed');
    $availability = new PropertyAvailability($pdo);
    $taken = static fn (): int => count($availability->availabilityConflicts($property,
        '2027-02-26 10:00:00', '2027-02-26 12:00:00', $clock)['ranges']);
    check($taken() === 1, 'a confirmed reservation holds its slot');
    check($bookings->cancel($slot, $guest, $clock) && $taken() === 0, 'guest cancellation frees the slot');
} finally {
    $pdo->rollBack();
}
