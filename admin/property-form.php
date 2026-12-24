<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/properties/Category.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';
require_once __DIR__ . '/../includes/forms/listing-input.php';

$adminProperties = new AdminProperty($pdo);
$hostProperties = new HostProperty($pdo);
$property = new Property($pdo);
$adminId = (int) $user['id'];

// ?id= edits a listing. Without an id the page adds a new one.
$editing = isset($_GET['id']);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$place = $editing && $id ? $adminProperties->find($id) : null;
if ($editing && !$place) {
    http_response_code(404);
    showPageError($lang['cannot_edit']);
}

$categories = (new Category($pdo))->getAll();
$amenities = $hostProperties->getAmenities();
$owners = $editing ? [] : $adminProperties->getOwners();
$ownerIds = array_map('intval', array_column($owners, 'id'));
$existingPhotos = $editing ? $property->getPhotos($id) : [];
$selected = [];
$errors = [];
$photos = [];
$removePhotos = [];
$form = ['deposit' => '20', 'day_use' => '1', 'booking_window_days' => (string) Property::DEFAULT_BOOKING_WINDOW];
$cities = JordanCity::choices($place);
if (in_array($adminId, $ownerIds, true)) {
    $form['owner_id'] = $adminId;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = array_filter($_POST, 'is_string');
    $data = readListingPlace($form, $categories, $cities, $place, $errors);
    $data['booking_window_days'] = Property::bookingWindowDays(formField('booking_window_days'));
    if ($data['booking_window_days'] === null) {
        $errors[] = 'bad_booking_window';
    }

    $selected = readListingIds('amenities', $amenities, 'bad_amenities', $errors);
    $options = readOptions($form, $errors);
    if (!$editing) {
        $ownerId = (int) formField('owner_id');
        if (!in_array($ownerId, $ownerIds, true)) {
            $errors[] = 'admin_property_bad_owner';
        }
        $photos = readPhotos($errors);
    }

    if (!$errors) {
        try {
            $error = $editing
                ? $adminProperties->update($id, $adminId, $data, $options, $selected)
                : $hostProperties->save($ownerId, $data, $options, $selected, $photos);
            if ($error === null) {
                $_SESSION['admin_property_notice'] = $editing ? 'admin_property_saved' : 'admin_property_added';
                header("Location: property-list.php?lang=$locale", true, 303);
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
    $form['city'] = JordanCity::keyOf($place);
    $form['deposit'] = $place['deposit_percentage'];
    $selected = $hostProperties->getSelectedAmenities($id);
    foreach ($property->getOptions($id) as $option) {
        $type = $option['booking_type'];
        $form[$type] = '1';
        $form[$type . '_price'] = $option['price'];
        $form[$type . '_in'] = substr($option['check_in'], 0, 5);
        $form[$type . '_out'] = substr($option['check_out'], 0, 5);
    }
}

$hidePhotos = $editing;
$filters = $editing ? ['id' => $id] : [];
$editBackUrl = 'property-list.php?lang=' . $locale;
$adminEditsPage = true;
$usesMap = true;
$pageTitle = $editing ? $lang['edit_listing'] : $lang['admin_property_add'];
require __DIR__ . '/../includes/layout/header.php';

// Same form as the host, with admin wording.
$lang['my_properties'] = $lang['admin_property_title'];
if ($editing) {
    $lang['edit_hint'] = $lang['admin_property_edit_hint'];
}
?>
<div>
<?php
require __DIR__ . '/../includes/forms/listing-form.php';
