<?php
/** @var PDO $pdo */

require_once __DIR__ . '/../includes/setup/host.php';
require_once __DIR__ . '/../classes/properties/Category.php';
require_once __DIR__ . '/../includes/forms/listing-input.php';

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editing = isset($_GET['edit']);
$existingPhotos = [];
$property = new Property($pdo);

// Published properties go through the separate edit request form.
$place = $editing && $editId ? $host->findPending($editId, $user['id']) : null;
if ($editing) {
    if (!$place) {
        http_response_code(404);
        showPageError($lang['cannot_edit']);
    }

    $existingPhotos = $property->getPhotos($editId);
    $filters = ['edit' => $editId];
} elseif (!$user['can_list_properties']) {
    http_response_code(403);
    showPageError($lang['listing_disabled']);
}

$categories = (new Category($pdo))->getAll();
$amenities = $host->getAmenities();
$selected = [];
$errors = [];
$photos = [];
$removePhotos = [];
$form = ['deposit' => '20', 'day_use' => '1', 'booking_window_days' => (string) Property::DEFAULT_BOOKING_WINDOW];
$cities = JordanCity::choices($place);
// Without a pin or a city, the map opens at the city of the host's newest listing.
$newest = $host->getByOwner($user['id'], 1)[0] ?? null;
$lastCity = $newest ? JordanCity::keyOf($newest) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = array_filter($_POST, 'is_string');
    [$data, $options, $selected] = readListingForm($form, $categories, $cities, $amenities, $place, $errors);
    $removePhotos = readListingIds('remove_photos', $existingPhotos, 'bad_photos', $errors);
    $photos = readPhotos($errors);

    if (!$errors) {
        try {
            $error = $host->save($user['id'], $data, $options, $selected, $photos, $editId, $removePhotos);
            if ($error === 'listing_disabled') {
                http_response_code(403);
                showPageError($lang['listing_disabled']);
            }
            if ($error === null) {
                $_SESSION['listing_saved'] = $editing ? 'listing_updated' : 'submitted';
                header('Location: my-properties.php', true, 303);
                exit;
            }
            $errors[] = $error;
        } catch (Throwable $error) {
            error_log($error->getMessage());
            $errors[] = 'save_failed';
        }
    }
    http_response_code(422);
} elseif ($place) {
    $form = savedListingForm($place, $property->getOptions($editId));
    $selected = $host->getSelectedAmenities($editId);
}

$pageTitle = $editing ? $lang['edit_listing'] : $lang['host_add_property'];
$hostSection = $editing ? 'my-properties.php' : 'add-property.php';
$usesMap = true;
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
require __DIR__ . '/../includes/forms/listing-form.php';
