<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/properties/MapLocation.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/property-edits/PropertyEditRequest.php';
require_once __DIR__ . '/../classes/reservations/GuestReservation.php';
require_once __DIR__ . '/../includes/forms/listing-input.php';
require_once __DIR__ . '/../includes/helpers.php';

foreach (['Aqaba' => ['29.5267', '35.0000'], 'Tala Bay' => ['29.409', '34.978'], 'Umm Qais' => ['32.6535', '35.6870'],
    'Dead Sea' => ['31.7180', '35.5870'], 'Ruwaished' => ['32.5010', '38.2010']] as $name => $point) {
    check(MapLocation::read(...$point) !== null, "$name is inside Jordan");
}
foreach (['Cairo' => ['30.04', '31.23'], 'Beirut' => ['33.89', '35.50'], 'Riyadh' => ['24.71', '46.67'],
    'swapped numbers' => ['35.75', '32.33'], 'half a location' => ['32.33', ''], 'text' => ['32.33', 'abc'],
    'a second line' => ["32.33\n", '35.75'], 'a negative number' => ['-32.33', '35.75']] as $name => $point) {
    check(MapLocation::read(...$point) === null, "refuse $name");
}
check(MapLocation::read('', '') === ['latitude' => null, 'longitude' => null], 'an old listing can have no location');
check(MapLocation::read('32.3326', '35.7517') === ['latitude' => '32.332600', 'longitude' => '35.751700'],
    'coordinates use six decimals');
check(MapLocation::googleMapsUrl(['latitude' => '32.332600', 'longitude' => '35.751700'])
    === 'https://www.google.com/maps/search/?api=1&query=32.332600%2C35.751700', 'Google Maps link');

$addUser = static function (string $role) use ($pdo): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Map user', ?, 'x', ?)")
        ->execute([bin2hex(random_bytes(8)) . '@example.test', $role]);
    return (int) $pdo->lastInsertId();
};
$owner = $addUser('user');
$guest = $addUser('user');
$stranger = $addUser('user');
$adminId = $addUser('admin');

// A new listing keeps the exact pin from the form.
$form = ['category_id' => '1', 'capacity' => '6', 'deposit' => '20', 'city' => 'Ajloun', 'latitude' => '32.336789', 'longitude' => '35.754321'];
foreach (array_keys(LISTING_FIELDS) as $field) {
    $form += [$field . '_ar' => 'نص', $field . '_en' => 'Text'];
}
$categories = [['id' => 1]];
$errors = [];
$data = readListingPlace($form, $categories, JordanCity::ALL, null, $errors) + ['booking_window_days' => 30];
check($errors === [], 'the form accepts a pin in Jordan');
$errors = [];
readListingPlace(['latitude' => '30.04', 'longitude' => '31.23'] + $form, $categories, JordanCity::ALL, null, $errors);
check($errors === ['bad_location'], 'the form refuses a pin outside Jordan');

$host = new HostProperty($pdo);
$options = ['day_use' => ['price' => '100', 'in' => '10:00', 'out' => '18:00']];
check($host->save($owner, $data, $options, [], []) === null, 'save a listing with a pin');
$id = (int) $pdo->query("SELECT id FROM properties WHERE owner_id = $owner")->fetchColumn();
$stored = static fn (): array => $pdo->query("SELECT latitude, longitude FROM properties WHERE id = $id")
    ->fetch(PDO::FETCH_ASSOC);
check($stored() === ['latitude' => '32.336789', 'longitude' => '35.754321'], 'the exact pin is stored');
$pdo->exec("UPDATE properties SET approval_status = 'approved' WHERE id = $id");

// Everyone sees the exact place on the public page, before booking.
$place = (new Property($pdo))->bookingPage($id)['place'];
check($place['latitude'] === '32.336789' && $place['longitude'] === '35.754321', 'the public page gets the exact pin');
foreach (['pending', 'rejected'] as $status) {
    $pdo->exec("UPDATE properties SET approval_status = '$status' WHERE id = $id");
    check((new Property($pdo))->findVisible($id) === null, "a $status listing does not show its place");
}
$pdo->exec("UPDATE properties SET approval_status = 'approved' WHERE id = $id");

$showPin = static function (string $language) use ($place): string {
    global $lang;
    $before = $lang;
    $lang = require __DIR__ . "/../languages/$language.php";
    ob_start();
    pinMap($place);
    $lang = $before;
    return ob_get_clean();
};
foreach (['ar' => 'قمر صناعي', 'en' => 'Satellite'] as $language => $button) {
    $map = $showPin($language);
    check(str_contains($map, 'data-map="pin" data-latitude="32.336789" data-longitude="35.754321"')
        && str_contains($map, 'data-esri-key=""'), "the map has the exact pin in $language");
    check(str_contains($map, 'data-map-view="satellite" aria-pressed="true">' . $button)
        && str_contains($map, 'data-map-view="streets" aria-pressed="false"'), "the map opens on satellite with a street button in $language");
}
Site::useSettings(['demo' => true]);
check(!str_contains($showPin('en'), '<button') && str_contains($showPin('en'), 'data-map="pin"'),
    'a demo without a key shows the pin on the street map, without buttons');
Site::useSettings(['demo' => true, 'esri_key' => 'test-key']);
check(str_contains($showPin('en'), 'data-map-view="satellite"') && str_contains($showPin('en'), 'data-esri-key="test-key"'),
    'a demo with a key gives it to the pin map');
Site::useSettings([]);

// A host edit waits for the admin like every other change.
$edits = new PropertyEditRequest($pdo);
$proposal = $edits->getPublishedForOwner($id, $owner);
$published = $stored();
$proposal['place'] = ['latitude' => '29.5267', 'longitude' => '35.0001'] + $proposal['place'];
$request = $edits->submit($id, $owner, $proposal);
check(is_array($request) && $stored() === $published, 'a new pin waits for approval');
$snapshot = (new PropertyEditHistory($pdo))->getForAdmin($request['request_id'], $adminId);
check(MapLocation::text($snapshot['base_snapshot']['place']) === '32.336789, 35.754321'
    && MapLocation::text($snapshot['snapshot']['place']) === '29.526700, 35.000100', 'the admin can compare both pins');
$proposal['place']['longitude'] = '31.23';
check($edits->saveRevision($id, $request['request_id'], $owner, 1, $proposal) === 'invalid_location',
    'an edit request refuses a pin outside Jordan');
check($edits->approve($id, $request['request_id'], $adminId, 1) === null
    && $stored() === ['latitude' => '29.526700', 'longitude' => '35.000100'], 'approval publishes the pin');
$same = $edits->getPublishedForOwner($id, $owner);
$same['place'] = ['latitude' => '29.5267', 'longitude' => '35.0001'] + $same['place'];
check($edits->submit($id, $owner, $same) === 'no_changes', 'the same pin is not a change');

// A request written before the map existed has no coordinates at all.
$old = $edits->getPublishedForOwner($id, $owner);
unset($old['place']['latitude'], $old['place']['longitude']);
$empty = $old;
$empty['place'] += ['latitude' => null, 'longitude' => null];
check(PropertyEditSnapshot::matches($old, $empty) && MapLocation::text($old['place']) === null,
    'an old request without coordinates still works');

// The reservation page shows the pin only to its guest, while the booking is confirmed.
$clock = Property::bookingClock();
$option = (int) $pdo->query("SELECT id FROM booking_options WHERE property_id = $id")->fetchColumn();
$book = static function (string $status, string $start) use ($pdo, $guest, $option, $clock): int {
    $pdo->prepare("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime, guests_count,
        total_price, deposit_amount, payment_type, status) VALUES (?, ?, ?, ?, 2, 100, 20, 'full', ?)")
        ->execute([$guest, $option, $clock->modify($start)->format('Y-m-d H:i:s'),
            $clock->modify($start)->modify('+8 hours')->format('Y-m-d H:i:s'), $status]);
    return (int) $pdo->lastInsertId();
};
$bookings = new GuestReservation($pdo);
$confirmed = $book('confirmed', '+3 days');
check($bookings->confirmedLocation($confirmed, $guest, $clock) === $stored(), 'a confirmed guest sees the pin on the reservation page');
check($bookings->confirmedLocation($book('confirmed', '-1 hour'), $guest, $clock) !== null, 'the pin stays during the stay');
check($bookings->confirmedLocation($confirmed, $stranger, $clock) === null, 'another user does not see the pin');
foreach (['pending', 'cancelled', 'expired', 'completed'] as $status) {
    check($bookings->confirmedLocation($book($status, '+4 days'), $guest, $clock) === null, "no pin on the reservation page for $status");
}
check($bookings->confirmedLocation($book('confirmed', '-2 days'), $guest, $clock) === null, 'no pin on the reservation page after the stay');

// The admin form can remove the pin, and the public map disappears with it.
$data = ['latitude' => null, 'longitude' => null] + $data;
check((new AdminProperty($pdo))->update($id, $adminId, $data, $options, []) === null
    && $stored() === ['latitude' => null, 'longitude' => null], 'an admin can remove the pin');
check(MapLocation::text((new Property($pdo))->findVisible($id)) === null
    && $bookings->confirmedLocation($confirmed, $guest, $clock) === null, 'no pin means no map');
