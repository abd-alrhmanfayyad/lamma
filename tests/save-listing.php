<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/accounts/User.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';
require_once __DIR__ . '/../classes/property-edits/PropertyEditRequest.php';
require_once __DIR__ . '/../classes/properties/JordanCity.php';
require_once __DIR__ . '/../includes/property-edits/property-edit-form-input.php';

$users = new User($pdo);
$owner = $users->create('Photo host', 'photo-host@example.test', bin2hex(random_bytes(16)));
$admin = $users->create('Photo admin', 'photo-admin@example.test', bin2hex(random_bytes(16)));
$pdo->exec("UPDATE users SET role = 'admin' WHERE id = $admin");
$host = new HostProperty($pdo);
$property = new Property($pdo);
$data = ['category_id' => 1, 'name_ar' => 'دار', 'name_en' => 'House', 'description_ar' => 'وصف', 'description_en' => 'Text',
    'city_ar' => 'عمان', 'city_en' => 'Amman', 'address_ar' => '', 'address_en' => '', 'latitude' => null, 'longitude' => null,
    'capacity' => 4, 'deposit_percentage' => '20', 'booking_window_days' => 30];
$rates = ['day_use' => ['price' => '40', 'in' => '10:00', 'out' => '18:00'], 'overnight' => ['price' => '60', 'in' => '16:00', 'out' => '09:00']];

$root = dirname(__DIR__) . '/';
$files = [];
// A photo the way the site saves one: a random name in the uploads folder and one row.
$addPhoto = static function (int $place, bool $cover = false, ?string $path = null) use ($pdo, $root, &$files): string {
    if ($path === null) {
        $path = 'uploads/' . bin2hex(random_bytes(16)) . '.jpg';
        file_put_contents($root . $path, 'test');
        $files[] = $root . $path;
    }
    $pdo->prepare('INSERT INTO property_images (property_id, image_path, is_main) VALUES (?, ?, ?)')->execute([$place, $path, (int) $cover]);
    return $path;
};
$photos = static fn (int $place): array => array_column($property->getPhotos($place), 'image_path', 'id');
$notices = static fn (int $place): array => $pdo->query("SELECT type, COUNT(*) FROM notifications
    WHERE property_id = $place AND user_id = $admin GROUP BY type")->fetchAll(PDO::FETCH_KEY_PAIR);
$options = static fn (int $place): array => $pdo->query("SELECT booking_type, id, is_active FROM booking_options
    WHERE property_id = $place")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$newest = static fn (): int => (int) $pdo->query("SELECT MAX(id) FROM properties WHERE owner_id = $owner")->fetchColumn();

try {
    check($host->save($owner, $data, $rates, [1, 2], []) === null, 'save a listing for the photo tests');
    $place = $newest();
    check($notices($place) === ['listing_submitted' => 1], 'a new listing tells the administrators once');
    check($host->save($owner, $data, $rates, [1, 2], [], $place) === null && $notices($place) === ['listing_submitted' => 1],
        'saving an unchanged listing sends no second notice');
    $before = $options($place);
    check($host->save($owner, ['capacity' => 5] + $data, ['day_use' => $rates['day_use']], [2, 3], [], $place) === null
        && $notices($place) == ['listing_submitted' => 1, 'listing_resubmitted' => 1], 'a changed listing sends one more notice');
    $after = $options($place);
    check($after['day_use'] === $before['day_use'] && $after['overnight']['id'] === $before['overnight']['id']
        && (int) $after['overnight']['is_active'] === 0, 'a removed option is turned off and keeps its number');
    check($host->save($owner, $data, $rates, [2, 3], [], $place) === null && $options($place) === $before,
        'an option that comes back keeps its number');
    check(array_map('intval', $host->getSelectedAmenities($place)) === [2, 3], 'only the chosen amenities are kept');

    // Photos: the cover, one more, and a picture of the site itself that a demo place can use.
    [$cover, $second] = [$addPhoto($place, true), $addPhoto($place)];
    $bundled = $addPhoto($place, false, 'assets/images/chalet.jpg');
    $ids = array_flip($photos($place));
    check($host->save($owner, $data, $rates, [], [], $place, [$ids[$cover]]) === null
        && array_values($photos($place)) === [$second, $bundled], 'a removed photo leaves the listing');
    check(!is_file($root . $cover) && is_file($root . $second), 'a removed photo leaves the disk and the others stay');
    check((int) $pdo->query("SELECT is_main FROM property_images WHERE id = {$ids[$second]}")->fetchColumn() === 1
        && (int) $pdo->query("SELECT SUM(is_main) FROM property_images WHERE property_id = $place")->fetchColumn() === 1,
        'the next photo becomes the cover');
    check($host->save($owner, $data, $rates, [], [], $place, [$ids[$bundled]]) === null
        && array_values($photos($place)) === [$second] && is_file($root . $bundled), 'a picture of the site itself is never deleted');

    // Another place cannot lose a photo through this form.
    check($host->save($owner, $data, $rates, [], []) === null, 'save another listing');
    $other = $newest();
    $foreign = $addPhoto($other, true);
    check($host->save($owner, $data, $rates, [], [], $place, [array_flip($photos($other))[$foreign]]) === null
        && array_values($photos($other)) === [$foreign] && is_file($root . $foreign), 'a photo of another place is not removed');

    // Six photos at most. An older place with more keeps them, but gets no new ones.
    $upload = ['tmp' => $root . 'missing.jpg', 'mime' => 'image/jpeg'];
    for ($number = 2; $number <= 6; $number++) {
        $addPhoto($place);
    }
    $six = $photos($place);
    check($host->save($owner, ['capacity' => 9] + $data, $rates, [], [$upload], $place) === 'too_many_photos'
        && $photos($place) === $six && (int) $host->findPending($place, $owner)['capacity'] === 4 && !$pdo->inTransaction(),
        'a seventh photo is refused and nothing changes');
    $addPhoto($place);
    check($host->save($owner, $data, $rates, [], [], $place) === null && count($photos($place)) === 7
        && $host->save($owner, $data, $rates, [], [$upload], $place) === 'too_many_photos', 'an older place keeps its seven photos');

    // When a photo cannot be saved, everything goes back, also the photo that was removed in the same form.
    $seven = $photos($place);
    $failed = false;
    try {
        @$host->save($owner, ['capacity' => 9] + $data, [], [1], [$upload], $place, [array_key_first($seven)]);
    } catch (RuntimeException) {
        $failed = true;
    }
    check($failed && !$pdo->inTransaction() && $photos($place) === $seven && is_file($root . reset($seven))
        && (int) $host->findPending($place, $owner)['capacity'] === 4 && $host->getSelectedAmenities($place) === []
        && array_column($options($place), 'is_active') == [1, 1], 'a photo that cannot be saved changes nothing');

    // The same rules when an administrator publishes an edit of an approved place.
    $pdo->exec("UPDATE properties SET approval_status = 'approved' WHERE id IN ($place, $other)");
    $addPhoto($place, false, $foreign);
    $edits = new PropertyEditRequest($pdo);
    $proposal = $edits->getPublishedForOwner($place, $owner);
    $kept = array_slice($proposal['photos'], 1, 6);
    $removed = array_diff_key($photos($place), array_flip(array_column($kept, 'id')));
    check(count($removed) === 2 && in_array($foreign, $removed, true), 'the edit removes the cover and a photo that two places share');
    $request = $edits->submit($place, $owner, ['photos' => $kept, 'cover' => $kept[0]] + $proposal);
    check(is_array($request) && $edits->approve($place, $request['request_id'], $admin, 1) === null
        && count($photos($place)) === 6, 'the edit is published with six photos');
    check(!is_file($root . reset($removed)) && is_file($root . $foreign), 'a photo that another place still uses stays on the disk');

    // The edit request form starts with the saved values.
    $form = propertyEditFormValues($data, ['day_use' => ['price' => '40.00', 'in' => '10:00:00', 'out' => '18:30:15']]);
    check($form['city'] === 'Amman' && $form['deposit'] === '20' && $form['name_ar'] === 'دار' && $form['day_use'] === '1'
        && $form['day_use_price'] === '40.00' && !isset($form['overnight']), 'the edit form shows the saved place and its booking types');
    check($form['day_use_in'] === '10:00' && $form['day_use_out'] === '18:30:15', 'a time hides its seconds only when they are zero');
    $cards = propertyEditPublishedCards($pdo, $place);
    check(array_keys($cards) === array_map(static fn (int $id): string => "existing:$id", array_keys($photos($place)))
        && array_column($cards, 'src') === array_map(static fn (string $path): string => '../' . $path, array_values($photos($place))),
        'every published photo has a card in the edit form');

    // Broken photo lists from a changed form are refused.
    $errors = [];
    $readKeys = static function (mixed $keys) use (&$errors): array {
        $_POST = ['photo_refs' => $keys];
        $errors = [];
        return readPropertyEditPhotoKeys('photo_refs', 2, ['old'], $errors);
    };
    check($readKeys(['b', 'a']) === ['b', 'a'] && $errors === [] && $readKeys(null) === [] && $errors === [],
        'the photo keys keep their order and may be missing');
    foreach (['a text' => 'a', 'a named' => ['x' => 'a'], 'a nested' => [['a']], 'a long' => ['a', 'b', 'c']] as $label => $keys) {
        check($readKeys($keys) === ['old'] && $errors === ['invalid_photos'], "$label photo list is refused");
    }
} finally {
    $_POST = [];
    foreach (array_filter($files, 'is_file') as $file) {
        unlink($file);
    }
}
