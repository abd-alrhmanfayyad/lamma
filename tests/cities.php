<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/properties/HostProperty.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/property-edits/PropertyEditRequest.php';
require_once __DIR__ . '/../includes/forms/listing-input.php';

$cities = JordanCity::choices();
check(count($cities) === 15, 'the list has 12 governorate centres and 3 places');
foreach ($cities as $key => $city) {
    check($city['en'] === $key && preg_match('/^[\p{Arabic}\s]+$/u', $city['ar']) === 1
        && MapLocation::read((string) $city['latitude'], (string) $city['longitude']) !== null, "$key has both names and a centre in Jordan");
}

// The same calculation as nearestCity() in assets/js/location-picker.js.
$nearest = static function (float $latitude, float $longitude) use ($cities): string {
    $distances = array_map(static function (array $city) use ($latitude, $longitude): float {
        $north = $latitude - $city['latitude'];
        $east = ($longitude - $city['longitude']) * cos(deg2rad($latitude));
        return $north * $north + $east * $east;
    }, $cities);
    return array_search(min($distances), $distances, true);
};
foreach (require __DIR__ . '/../database/seeders/data/properties.php' as $key => $place) {
    $city = $cities[$nearest((float) $place['latitude'], (float) $place['longitude'])];
    check($city['ar'] === $place['city_ar'] && $city['en'] === $place['city_en'], "the nearest city of $key is its saved city");
}
// Suburbs between two centres are the easiest to get wrong.
foreach (['Dabouq' => [31.9881, 35.8113, 'Amman'], 'Abdoun' => [31.9450, 35.8850, 'Amman'], 'Marka' => [31.9800, 35.9900, 'Amman'],
    'Fuheis' => [32.0100, 35.7700, 'Salt'], 'Russeifa' => [32.0180, 36.0460, 'Zarqa'], 'Wadi Musa' => [30.3200, 35.4800, 'Petra'],
    'Sweimeh' => [31.7650, 35.6020, 'Dead Sea'], 'Tala Bay' => [29.4110, 34.9780, 'Aqaba']] as $name => [$latitude, $longitude, $city]) {
    check($nearest($latitude, $longitude) === $city, "$name belongs to $city");
}

$form = ['category_id' => '1', 'capacity' => '6', 'deposit' => '20', 'latitude' => '32.336789', 'longitude' => '35.754321',
    'name_ar' => 'بيت', 'name_en' => 'House', 'description_ar' => 'وصف', 'description_en' => 'Text', 'city' => 'Ajloun'];
$read = static function (array $changes = [], ?array $saved = null) use ($form): array {
    $errors = [];
    $data = readListingPlace($changes + $form, [['id' => 1]], JordanCity::choices($saved), $saved, $errors);
    return [$data + ['booking_window_days' => 30], $errors];
};

[$data, $errors] = $read();
check($errors === [] && $data['city_ar'] === 'عجلون' && $data['city_en'] === 'Ajloun', 'both city names come from the list');
[$data] = $read(['city_ar' => 'مدينة', 'city_en' => 'Anywhere', 'address_ar' => 'شارع', 'address_en' => 'Street']);
check($data['city_en'] === 'Ajloun' && $data['address_ar'] === '' && $data['address_en'] === '',
    'city names and addresses sent by hand are ignored');
foreach (['', 'Cairo', 'ajloun', 'عجلون'] as $city) {
    check($read(['city' => $city])[1] === ['bad_city'], "refuse the city '$city'");
}
check($read(['latitude' => '', 'longitude' => ''])[1] === ['missing_pin'], 'a new listing needs a pin');
foreach (['ar', 'en'] as $language) {
    $text = require __DIR__ . "/../languages/host_$language.php";
    check($text['missing_pin'] !== '' && $text['bad_city'] !== '', "messages for a missing pin and city in $language");
}

$addUser = static function (string $role) use ($pdo): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('City user', ?, 'x', ?)")
        ->execute([bin2hex(random_bytes(8)) . '@example.test', $role]);
    return (int) $pdo->lastInsertId();
};
$owner = $addUser('user');
$adminId = $addUser('admin');
$host = new HostProperty($pdo);
$admin = new AdminProperty($pdo);
$options = ['day_use' => ['price' => '100', 'in' => '10:00', 'out' => '18:00']];

check($host->save($owner, $data, $options, [], []) === null, 'save a listing without an address');
$new = $admin->find((int) $pdo->query("SELECT id FROM properties WHERE owner_id = $owner")->fetchColumn());
check($new['city_ar'] === 'عجلون' && $new['address_ar'] === '' && $new['address_en'] === '', 'a new listing saves an empty address');

// Listings from before the list: another spelling, a city outside the list, an address and no pin.
$addOld = static function (string $cityAr, string $cityEn, string $status) use ($pdo, $owner, $admin): array {
    $pdo->prepare("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, deposit_percentage, approval_status)
        VALUES (?, 1, 'بيت', 'House', 'وصف', 'Text', ?, ?, 'شارع قديم', 'Old street', 6, 20, ?)")
        ->execute([$owner, $cityAr, $cityEn, $status]);
    $id = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
        VALUES ($id, 'day_use', 100, '10:00', '18:00')");
    return $admin->find($id);
};
$noPin = ['latitude' => '', 'longitude' => ''];
$names = static fn (array $place): array => [$place['city_ar'], $place['city_en'], $place['address_ar'], $place['address_en']];

$village = $addOld('الفحيص', 'Fuheis', 'pending');
$choices = JordanCity::choices($village);
check(count($choices) === 16 && JordanCity::keyOf($village) === 'Fuheis' && $choices['Fuheis']['latitude'] === null,
    'an old city outside the list is an extra choice without a centre');
[$data, $errors] = $read($noPin + ['city' => 'Fuheis'], $village);
check($errors === [], 'an old listing can be saved without a pin');
check($host->save($owner, $data, $options, [], [], (int) $village['id']) === null
    && $names($admin->find((int) $village['id'])) === $names($village), 'a host edit keeps the old city and address');
[$data] = $read(['city' => 'Salt'], $village);
check($data['city_ar'] === 'السلط' && $data['address_ar'] === 'شارع قديم', 'the host can move an old listing to a city in the list');
check($read(['city' => 'Fuheis'])[1] === ['bad_city'], 'other listings cannot use that city');

$spelling = $addOld('السلط', 'As-Salt', 'approved');
check(JordanCity::keyOf($spelling) === 'Salt' && count(JordanCity::choices($spelling)) === 15,
    'another spelling is the same city, not a second one');
[$data, $errors] = $read($noPin + ['city' => 'Salt'], $spelling);
check($errors === [] && $names($data) === $names($spelling), 'an unchanged city keeps its old spelling');
check($admin->update((int) $spelling['id'], $adminId, $data, $options, []) === null
    && $names($admin->find((int) $spelling['id'])) === $names($spelling), 'an admin edit keeps the old city and address');

// The edit request compares the whole listing, so an address must never look like a change.
$edits = new PropertyEditRequest($pdo);
$published = $edits->getPublishedForOwner((int) $spelling['id'], $owner);
[$data] = $read($noPin + ['city' => 'Salt'], $published['place']);
unset($data['booking_window_days']);
check($edits->submit((int) $spelling['id'], $owner, ['place' => $data] + $published) === 'no_changes',
    'an edit request without changes has no address change');
$request = $edits->submit((int) $spelling['id'], $owner, ['place' => ['name_en' => 'New name'] + $data] + $published);
$snapshot = (new PropertyEditHistory($pdo))->getForAdmin($request['request_id'], $adminId)['snapshot'];
check(array_diff_assoc($snapshot['place'], $published['place']) === ['name_en' => 'New name'], 'only the new name is a change');
check($edits->approve((int) $spelling['id'], $request['request_id'], $adminId, 1) === null
    && $names($admin->find((int) $spelling['id'])) === $names($spelling), 'approval keeps the old address');

// The same request for a listing that never had an address.
$pdo->exec("UPDATE properties SET approval_status = 'approved' WHERE id = {$new['id']}");
$published = $edits->getPublishedForOwner((int) $new['id'], $owner);
$published['place']['name_en'] = 'New name';
$request = $edits->submit((int) $new['id'], $owner, $published);
check(is_array($request) && $edits->approve((int) $new['id'], $request['request_id'], $adminId, 1) === null
    && $admin->find((int) $new['id'])['address_en'] === '', 'a listing without an address can be edited and approved');

// The form tells the map which city to open at: the newest listing of the host, whatever its status is.
$lastCity = static fn (int $ownerId): array => array_map([JordanCity::class, 'keyOf'], $host->getByOwner($ownerId, 1));
check($lastCity($owner) === ['Salt'], 'the map opens at the city of the newest listing');
$addOld('البترا', 'Petra', 'rejected');
check($lastCity($owner) === ['Petra'], 'a rejected listing also counts as the newest one');
check($lastCity($addUser('user')) === [], 'a host without listings has no last city');

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../classes/Site.php';
// The page header normally defines this. The check below does not need the drawings.
function icon(string $name): void
{
}
$showPicker = static function (?string $lastCity) use ($cities): string {
    global $lang;
    $before = $lang;
    $lang = array_merge(require __DIR__ . '/../languages/en.php', require __DIR__ . '/../languages/host_en.php');
    $locale = 'en';
    $editing = false;
    $form = $errors = [];
    $hostAsset = static fn (string $path): string => $path;
    ob_start();
    require __DIR__ . '/../includes/forms/location-picker.php';
    $lang = $before;
    return ob_get_clean();
};
$picker = $showPicker('Petra');
check(str_contains($picker, 'data-last-city="Petra"') && !str_contains($picker, ' selected')
    && str_contains($picker, 'name="latitude" value=""'), 'the last city only moves the map: no city and no pin are chosen');
check(str_contains($showPicker(null), 'data-last-city=""'), 'the admin form sends no last city');
check(str_contains($picker, '<option value="Amman" data-latitude="31.96" data-longitude="35.88"'), 'the map finds Amman in the list');
check(!str_contains(file_get_contents(__DIR__ . '/../admin/property-form.php'), 'lastCity'), 'an admin who adds a listing skips the last city');
check(str_contains($picker, 'data-map-view="satellite"') && str_contains($picker, 'data-esri-key=""'),
    'XAMPP keeps the satellite button without a key');
Site::useSettings(['demo' => true]);
check(!str_contains($showPicker(null), 'data-map-view'), 'a demo without a key shows only the street map');
Site::useSettings(['demo' => true, 'esri_key' => 'test-key']);
$picker = $showPicker(null);
check(str_contains($picker, 'data-map-view="satellite"') && str_contains($picker, 'data-esri-key="test-key"'),
    'a demo with a key gives it to the map');
Site::useSettings([]);
