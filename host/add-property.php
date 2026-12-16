<?php
require_once __DIR__ . '/../includes/host.php';
require_once __DIR__ . '/../classes/Category.php';
require_once __DIR__ . '/../includes/listing-input.php';

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editing = isset($_GET['edit']);
$existingPhotos = [];
$property = new Property($pdo);

if ($editing) {
    $place = $editId ? $host->findPending($editId, $user['id']) : null;
    if (!$place) {
        http_response_code(404);
        exit(escapeHtml($lang['cannot_edit']));
    }

    $existingPhotos = $property->getPhotos($editId);
    $filters = ['edit' => $editId];
} elseif (!$user['can_list_properties']) {
    http_response_code(403);
    exit(escapeHtml($lang['listing_disabled']));
}

$category = new Category($pdo);
$categories = $category->getAll();
$amenities = $host->getAmenities();
$selected = [];
$errors = [];
$photos = [];
$removePhotos = [];
$fields = ['name' => 150, 'city' => 80, 'address' => 255, 'description' => 5000];
$times = ['day_use' => ['12:00', '22:00'], 'overnight' => ['12:00', '10:00']];
$form = ['deposit' => '20', 'day_use' => '1', 'booking_window_days' => (string) Property::DEFAULT_BOOKING_WINDOW];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = array_filter($_POST, 'is_string');
    $data = [];
    foreach ($fields as $field => $limit) {
        foreach (['ar', 'en'] as $language) {
            $key = $field . '_' . $language;
            $data[$key] = trim(formField($key));
            if ($data[$key] === '' || mb_strlen($data[$key], 'UTF-8') > $limit) {
                $errors[] = 'missing_text';
            }
        }
    }

    $data['category_id'] = formField('category_id');
    $data['capacity'] = formField('capacity');
    $data['deposit'] = formField('deposit');
    $data['booking_window_days'] = Property::bookingWindowDays(formField('booking_window_days'));
    if (!ctype_digit($data['category_id']) || !in_array((int) $data['category_id'], array_column($categories, 'id'))) {
        $errors[] = 'bad_category';
    }
    if (!ctype_digit($data['capacity']) || $data['capacity'] < 1 || $data['capacity'] > 2147483647) {
        $errors[] = 'bad_capacity';
    }
    if (!preg_match('/^[0-9]{1,3}(\.[0-9]{1,2})?$/D', $data['deposit'])
        || $data['deposit'] <= 0 || $data['deposit'] > 100) {
        $errors[] = 'bad_deposit';
    }
    if ($data['booking_window_days'] === null) {
        $errors[] = 'bad_booking_window';
    }

    $selected = readListingIds('amenities', $amenities, 'bad_amenities', $errors);
    $removePhotos = readListingIds('remove_photos', $existingPhotos, 'bad_photos', $errors);
    $options = readOptions($errors);
    $photos = readPhotos($errors);

    if (!$errors) {
        try {
            $error = $host->save($user['id'], $data, $options, $selected, $photos, $editId, $removePhotos);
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
} elseif ($editing) {
    $form = $place;
    $form['deposit'] = $place['deposit_percentage'];
    $selected = $host->getSelectedAmenities($editId);
    foreach ($property->getOptions($editId) as $option) {
        $type = $option['booking_type'];
        $form[$type] = '1';
        $form[$type . '_price'] = $option['price'];
        $form[$type . '_in'] = substr($option['check_in'], 0, 5);
        $form[$type . '_out'] = substr($option['check_out'], 0, 5);
    }
}

$pageTitle = $editing ? $lang['edit_listing'] : $lang['host_add_property'];
$hostSection = $editing ? 'my-properties.php' : 'add-property.php';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/host-sidebar.php';
require __DIR__ . '/../includes/listing-form.php';
