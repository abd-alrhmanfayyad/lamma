<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/admin/AdminReservation.php';
require_once __DIR__ . '/../classes/admin/AdminStats.php';
require_once __DIR__ . '/../classes/accounts/User.php';
require_once __DIR__ . '/../classes/properties/Category.php';

$stats = new AdminStats($pdo);
// February 2027 has 28 days.
$today = new DateTimeImmutable('2027-02-15');
$pdo->beginTransaction();
try {
    check($stats->totalReservations() === 0 && $stats->totalCustomers() === 0
        && $stats->revenue() === ['total' => '0.000', 'simulated' => '0.000'], 'empty admin totals');
    check($stats->occupancyRate($today) === 0.0, 'zero occupancy without properties');

    $addUser = static function (string $role) use ($pdo): int {
        $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Test', ?, 'x', ?)")
            ->execute([bin2hex(random_bytes(8)) . '@example.test', $role]);
        return (int) $pdo->lastInsertId();
    };
    $owner = $addUser('user');
    $addUser('user');
    $addUser('admin');
    check($stats->totalCustomers() === 2, 'administrators are not customers');

    $addOption = static function (int $property, string $type) use ($pdo): int {
        $pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
            VALUES ($property, '$type', 100, '10:00', '18:00')");
        return (int) $pdo->lastInsertId();
    };
    $addProperty = static function (string $approval, int $active) use ($pdo, $owner): int {
        $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
            city_ar, city_en, address_ar, address_en, capacity, approval_status, is_active)
            VALUES ($owner, 1, 'دار', 'House', 'وصف', 'Test', 'عمان', 'Amman', 'شارع', 'Street', 4, '$approval', $active)");
        return (int) $pdo->lastInsertId();
    };
    $first = $addProperty('approved', 1);
    $second = $addProperty('approved', 1);
    $inactive = $addProperty('approved', 0);
    $addProperty('pending', 1);
    $day = $addOption($first, 'day_use');
    $night = $addOption($first, 'overnight');
    $other = $addOption($second, 'day_use');
    $hidden = $addOption($inactive, 'day_use');

    $book = static function (int $option, string $start, string $status) use ($pdo): int {
        $pdo->prepare("INSERT INTO reservations (booking_option_id, start_datetime, end_datetime,
            guests_count, total_price, deposit_amount, payment_type, status)
            VALUES (?, ?, ? + INTERVAL 2 HOUR, 1, 100, 20, 'full', ?)")
            ->execute([$option, $start, $start, $status]);
        return (int) $pdo->lastInsertId();
    };
    $paid = $book($day, '2027-02-10 10:00', 'confirmed');
    $book($night, '2027-02-10 16:00', 'confirmed');
    check($stats->occupancyRate($today) === 1.8, 'same property and day counts once');
    $returned = $book($day, '2027-02-11 10:00', 'completed');
    $book($other, '2027-02-28 10:00', 'confirmed');
    $book($other, '2027-02-12 10:00', 'cancelled');
    $book($other, '2027-02-13 10:00', 'pending');
    $book($other, '2027-03-01 00:00', 'confirmed');
    $book($other, '2027-01-31 10:00', 'confirmed');
    $book($hidden, '2027-02-14 10:00', 'confirmed');
    // Three booked days out of two properties x 28 days.
    check($stats->occupancyRate($today) === 5.4,
        'occupancy skips cancelled, pending, other months and inactive properties');
    check($stats->totalReservations() === 9, 'reservation total includes every status');

    $pdo->exec("INSERT INTO payments (reservation_id, amount, currency, payment_method, payment_status) VALUES
        ($paid, 30.000, 'JOD', 'mock', 'paid'), ($returned, 50.500, 'JOD', 'cash', 'paid'),
        ($returned, 99.000, 'JOD', 'cash', 'failed'), ($returned, 7.000, 'USD', 'cash', 'paid')");
    check($stats->revenue() === ['total' => '80.500', 'simulated' => '30.000'], 'paid JOD revenue and simulated part');
    $pdo->exec("INSERT INTO payment_adjustments (reservation_id, adjustment_type, amount, payment_method,
        recorded_at, recorded_by_host_id, attempt_id) VALUES
        ($returned, 'refund', 5.250, 'cash', NOW(), $owner, REPEAT('a', 32)),
        ($paid, 'refund', 4.000, 'mock', NOW(), $owner, REPEAT('b', 32))");
    check($stats->revenue() === ['total' => '71.250', 'simulated' => '26.000'], 'refunds reduce revenue');

    $categories = new Category($pdo);
    check($categories->create('خيم', 'Tents') === null, 'admin adds a category');
    check($categories->create('خيم', 'Camps') === 'category_exists', 'duplicate Arabic category name refused');
    check($categories->create('مخيمات', 'Tents') === 'category_exists', 'duplicate English category name refused');
    check($categories->create('', 'Camps') === 'category_bad_name'
        && $categories->create('مخيمات', str_repeat('a', 81)) === 'category_bad_name',
        'empty and too long category names refused');
    $tents = (int) $pdo->query("SELECT id FROM categories WHERE name_en = 'Tents'")->fetchColumn();
    check($categories->update($tents, 'مخيمات', 'Camps') === null
        && $categories->update($tents, 'مخيمات', 'Camps') === null
        && $categories->find($tents)['name_en'] === 'Camps', 'category update, also with the same names');
    check($categories->delete(1) === 'category_in_use' && $categories->find(1) !== null,
        'a category in use cannot be deleted');
    check($categories->delete($tents) === null && $categories->find($tents) === null, 'unused category is deleted');

    $admin = $addUser('admin');
    $guest = $addUser('user');
    $upcoming = $book($day, '2027-02-20 10:00', 'confirmed');
    $pdo->exec("UPDATE reservations SET user_id = $guest WHERE id = $upcoming");
    $bookings = new AdminReservation($pdo);
    $clock = new DateTimeImmutable('2027-02-15 12:00');
    // Nine bookings from above plus this one. Confirmed and upcoming: Feb 20, Feb 28 and Mar 1.
    check($bookings->count('all', $clock) === 10 && $bookings->count('confirmed', $clock) === 3
        && $bookings->count('completed', $clock) === 5, 'admin booking counts by displayed status');
    $confirmed = $bookings->getPage('confirmed', $clock, 1);
    check(count($confirmed) === 3 && array_unique(array_column($confirmed, 'status')) === ['confirmed']
        && (int) $confirmed[0]['id'] === $upcoming, 'status filter returns only that status, newest first');
    check(count($bookings->getPage('all', $clock, 1)) === 10 && $bookings->getPage('all', $clock, 2) === [],
        'one page of bookings leaves page two empty');
    // 30 paid minus the 4 refunded.
    $all = array_column($bookings->getPage('all', $clock, 1), null, 'id');
    check($all[$paid]['paid_amount'] === '26.000' && $all[$upcoming]['guest_name'] === 'Test',
        'admin list shows the net paid amount and the guest name');

    $column = static fn (string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    check($bookings->cancel($upcoming, $admin, $clock), 'admin cancels an upcoming booking');
    check($pdo->query("SELECT status, cancelled_by_host_id, cancellation_reason, cancelled_at
        FROM reservations WHERE id = $upcoming")->fetch(PDO::FETCH_NUM)
        == ['cancelled', $admin, 'other', '2027-02-15 12:00:00'], 'admin cancellation is stored');
    check(!$bookings->cancel($upcoming, $admin, $clock), 'a second admin cancel is refused');
    check(!$bookings->cancel($paid, $admin, $clock) && !$bookings->cancel(999999999, $admin, $clock),
        'a past booking and a missing booking cannot be cancelled');
    check($column("SELECT event_key FROM notifications WHERE user_id = $guest AND type = 'booking_cancelled'")
        === ["booking_cancelled:$upcoming"], 'the guest is told exactly once');
    $manual = (int) $confirmed[1]['id'];
    check($bookings->cancel($manual, $admin, $clock)
        && $column("SELECT id FROM notifications WHERE subject_id = $manual AND type = 'booking_cancelled'") === [],
        'a booking without a guest account is cancelled without a notification');

    $users = new User($pdo);
    $listed = array_column($users->getAll(), null, 'id');
    check(isset($listed[$owner], $listed[$admin], $listed[$guest]) && !isset($listed[$guest]['password_hash']),
        'user list contains the users without password hashes');
    check((int) $listed[$guest]['reservation_count'] === 1 && (int) $listed[$owner]['reservation_count'] === 0,
        'user list counts reservations per user');
    check($users->changeRole($admin, $guest, 'admin') === null && $users->findById($guest)['role'] === 'admin',
        'admin promotes a user');
    check($users->changeRole($admin, $guest, 'admin') === null, 'saving the same role again succeeds');
    check($users->changeRole($admin, $guest, 'user') === null && $users->findById($guest)['role'] === 'user',
        'admin removes the admin role');
    check($users->changeRole($admin, $admin, 'user') === 'user_own_role' && $users->findById($admin)['role'] === 'admin',
        'an admin cannot change their own role');
    check($users->changeRole($admin, $guest, 'owner') === 'user_bad_role'
        && $users->changeRole($admin, $guest, '') === 'user_bad_role'
        && $users->findById($guest)['role'] === 'user', 'an unknown role is refused');
    check($users->changeRole($admin, 999999999, 'admin') === 'user_missing', 'a missing user is refused');
} finally {
    $pdo->rollBack();
}
