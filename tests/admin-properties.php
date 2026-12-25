<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';

// No outer transaction here: AdminProperty::update() opens its own.
$admin = new AdminProperty($pdo);
$visible = new Property($pdo);
$host = new HostProperty($pdo);

$addUser = static function (string $name, int $canList = 1) use ($pdo): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash, can_list_properties) VALUES (?, ?, 'x', ?)")
        ->execute([$name, bin2hex(random_bytes(8)) . '@example.test', $canList]);
    return (int) $pdo->lastInsertId();
};
$owner = $addUser('Property owner');
$blocked = $addUser('Blocked owner', 0);
$guest = $addUser('Property guest');

$addProperty = static function (string $status) use ($pdo, $owner): int {
    $pdo->prepare("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, approval_status, is_active)
        VALUES (?, 1, 'دار', 'House', 'وصف', 'Test', 'عمان', 'Amman', 'شارع', 'Street', 6, ?, 1)")
        ->execute([$owner, $status]);
    return (int) $pdo->lastInsertId();
};
$property = $addProperty('approved');
$pending = $addProperty('pending');
$rejected = $addProperty('rejected');
$pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out, is_active)
    VALUES ($property, 'day_use', 100, '10:00', '18:00', 1), ($property, 'overnight', 80, '16:00', '09:00', 1),
           ($pending, 'day_use', 50, '10:00', '18:00', 0), ($pending, 'overnight', 70, '16:00', '09:00', 1)");
$pdo->exec("INSERT INTO property_amenities (property_id, amenity_id) VALUES ($property, 1)");
$pdo->exec("INSERT INTO property_images (property_id, image_path, is_main)
    VALUES ($property, 'assets/images/chalet.jpg', 1)");

$listed = array_column($admin->getAll(), null, 'id');
check($listed[$property]['approval_status'] === 'approved' && $listed[$pending]['approval_status'] === 'pending'
    && $listed[$rejected]['approval_status'] === 'rejected', 'admin lists properties of every approval state');
check($listed[$property]['owner_name'] === 'Property owner' && $listed[$property]['price'] === '80.000'
    && $listed[$pending]['price'] === '70.000' && $listed[$rejected]['price'] === null,
    'admin property list shows the owner and the lowest active price');
$ownerIds = array_column($admin->getOwners(), 'id');
check(in_array($owner, $ownerIds) && !in_array($blocked, $ownerIds), 'only users who may list can own a new property');

check($admin->setActive($property, false) === null && $visible->findVisible($property) === null,
    'deactivated property is hidden');
check($admin->setActive($property, false) === null, 'deactivating twice is still a success');
check($admin->setActive($property, true) === null && $visible->findVisible($property) !== null,
    'activated property is visible again');
check($admin->setActive(999999, true) === 'admin_property_not_saved', 'unknown property cannot be activated');

$data = [
    'category_id' => 2, 'name_ar' => 'بيت', 'name_en' => 'New house', 'description_ar' => 'وصف جديد',
    'description_en' => 'New description', 'city_ar' => 'إربد', 'city_en' => 'Irbid',
    'address_ar' => 'شارع جديد', 'address_en' => 'New street', 'latitude' => '32.550000', 'longitude' => '35.850000', 'capacity' => 5,
    'deposit_percentage' => '35.00', 'booking_window_days' => 45,
];
$options = [
    'day_use' => ['price' => '120', 'in' => '11:00', 'out' => '19:00'],
    'overnight' => ['price' => '75', 'in' => '15:00', 'out' => '10:00'],
];
$row = static fn(): array => $admin->find($property);
$rates = static fn(): array => array_column($pdo->query("SELECT booking_type, id, price, is_active
    FROM booking_options WHERE property_id = $property")->fetchAll(PDO::FETCH_ASSOC), null, 'booking_type');
$images = static fn(): array => $pdo->query("SELECT * FROM property_images WHERE property_id = $property")
    ->fetchAll(PDO::FETCH_ASSOC);
$state = static fn(): array => [$row(), $rates(), $host->getSelectedAmenities($property), $images()];

$before = $state();
check($admin->update($property, $owner, $data, $options, [2, 3]) === null && !$pdo->inTransaction(),
    'admin saves property changes');
$saved = $row();
check($saved['name_en'] === 'New house' && $saved['name_ar'] === 'بيت' && (int) $saved['category_id'] === 2
    && (int) $saved['capacity'] === 5 && $saved['deposit_percentage'] === '35.00'
    && (int) $saved['booking_window_days'] === 45 && $saved['latitude'] === '32.550000', 'names, category, capacity, deposit and booking window change');
check($rates()['day_use']['price'] === '120.000' && $rates()['overnight']['price'] === '75.000', 'prices change');
$selected = $host->getSelectedAmenities($property);
sort($selected);
check($selected == [2, 3], 'amenities change');
check($saved['owner_id'] === $before[0]['owner_id'] && $saved['approval_status'] === 'approved'
    && $saved['is_active'] === $before[0]['is_active'] && $images() === $before[3],
    'owner, approval, activation and photos are kept');

unset($options['overnight']);
$nightId = $rates()['overnight']['id'];
check($admin->update($property, $owner, $data, $options, []) === null
    && $host->getSelectedAmenities($property) === [], 'unticking all amenities clears them');
check((int) $rates()['overnight']['is_active'] === 0 && $rates()['overnight']['id'] === $nightId,
    'a dropped booking type is disabled and keeps its id');

$dayId = $rates()['day_use']['id'];
$start = Property::bookingClock()->modify('+3 days')->format('Y-m-d');
$pdo->exec("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime, guests_count,
    total_price, deposit_amount, payment_type, status)
    VALUES ($guest, $dayId, '$start 11:00', '$start 19:00', 4, 120, 40, 'full', 'confirmed')");
$before = $state();
$changed = ['name_en' => 'Refused', 'capacity' => 3, 'booking_window_days' => 9] + $data;
check($admin->update($property, $owner, $changed, $options, [1]) === 'capacity_conflict'
    && $state() === $before && !$pdo->inTransaction(), 'capacity below an upcoming booking changes nothing');

$pdo->exec("INSERT INTO property_edit_requests (property_id, owner_id, base_snapshot)
    VALUES ($property, $owner, '{}')");
$changed['capacity'] = 5;
check($admin->update($property, $owner, $changed, $options, [1]) === 'admin_property_request_pending'
    && $state() === $before && !$pdo->inTransaction(), 'a waiting host request blocks admin changes');

check($admin->update(999999, $owner, $data, $options, []) === 'cannot_edit' && !$pdo->inTransaction(),
    'unknown property cannot be edited');
