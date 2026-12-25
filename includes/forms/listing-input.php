<?php

require_once __DIR__ . '/../../classes/properties/MapLocation.php';
require_once __DIR__ . '/../../classes/properties/JordanCity.php';
require_once __DIR__ . '/../../classes/properties/UploadedPhoto.php';
require_once __DIR__ . '/../../classes/AttemptLimit.php';
require_once __DIR__ . '/../../classes/LanguageText.php';

const LISTING_FIELDS = ['name' => 150, 'description' => 5000];
const LISTING_TIMES = ['day_use' => ['12:00', '22:00'], 'overnight' => ['12:00', '10:00']];

// Reads the form that the host and the admin use to add or edit a listing.
// Returns the listing, its booking options and the ids of its amenities.
function readListingForm(
    array $form, array $categories, array $cities, array $amenities, ?array $saved, array &$errors
): array {
    $place = readListingPlace($form, $categories, $cities, $saved, $errors);
    $place['booking_window_days'] = Property::bookingWindowDays(formField('booking_window_days'));
    if ($place['booking_window_days'] === null) {
        $errors[] = 'bad_booking_window';
    }
    $selected = readListingIds('amenities', $amenities, 'bad_amenities', $errors);
    return [$place, readOptions($form, $errors), $selected];
}

// Fills the same form with a saved listing.
function savedListingForm(array $place, array $options): array
{
    $form = $place;
    $form['city'] = JordanCity::keyOf($place);
    $form['deposit'] = $place['deposit_percentage'];
    foreach ($options as $option) {
        $type = $option['booking_type'];
        $form[$type] = '1';
        $form[$type . '_price'] = $option['price'];
        $form[$type . '_in'] = substr($option['check_in'], 0, 5);
        $form[$type . '_out'] = substr($option['check_out'], 0, 5);
    }
    return $form;
}

// Both forms pass only string fields. Keep the database names in the result.
// $cities comes from JordanCity::choices(). $saved is the listing being edited, or null for a new one.
// $draft is an edit request that the host opened again.
// A text in the wrong language uses its field as the key, such as $errors['name_ar']. All other errors are a plain list.
function readListingPlace(
    array $form, array $categories, array $cities, ?array $saved, array &$errors, ?array $draft = null
): array {
    $place = [];
    foreach (LISTING_FIELDS as $field => $limit) {
        foreach (['ar', 'en'] as $language) {
            $key = $field . '_' . $language;
            $value = trim($form[$key] ?? '');
            if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit) {
                $errors[] = 'missing_text';
            }
            $place[$key] = $value;
        }
    }
    $errors += LanguageText::errors(array_keys(LISTING_FIELDS), $place, $saved, $draft);

    $city = $cities[$form['city'] ?? ''] ?? null;
    if ($city === null) {
        $errors[] = 'bad_city';
    }
    foreach (['ar', 'en'] as $language) {
        $place['city_' . $language] = $city[$language] ?? '';
        // The form has no address. An old listing keeps the one it has.
        $place['address_' . $language] = $saved['address_' . $language] ?? '';
    }

    $category = $form['category_id'] ?? '';
    $capacity = $form['capacity'] ?? '';
    $deposit = $form['deposit'] ?? '';
    if (!ctype_digit($category) || !in_array((int) $category, array_map('intval', array_column($categories, 'id')), true)) {
        $errors[] = 'bad_category';
    }
    if (!ctype_digit($capacity) || $capacity < 1 || $capacity > 2147483647) {
        $errors[] = 'bad_capacity';
    }
    if (!preg_match('/^[0-9]{1,3}(\.[0-9]{1,2})?$/D', $deposit) || $deposit <= 0 || $deposit > 100) {
        $errors[] = 'bad_deposit';
    }
    $location = MapLocation::read($form['latitude'] ?? '', $form['longitude'] ?? '');
    if ($location === null) {
        $errors[] = 'bad_location';
    } elseif ($saved === null && $location['latitude'] === null) {
        $errors[] = 'missing_pin';
    }
    return $place + ['category_id' => (int) $category, 'capacity' => (int) $capacity, 'deposit_percentage' => $deposit]
        + ($location ?? []);
}

function readListingIds(string $field, array $rows, string $error, array &$errors): array
{
    $ids = $_POST[$field] ?? [];
    $allowed = array_map('intval', array_column($rows, 'id'));
    if (!is_array($ids)) {
        $errors[] = $error;
        return [];
    }
    // Reject the selection if any ID falls outside the choices we offered.
    foreach ($ids as $id) {
        if (!is_string($id) || !ctype_digit($id) || !in_array((int) $id, $allowed, true)) {
            $errors[] = $error;
            return [];
        }
    }
    return array_unique(array_map('intval', $ids));
}

// Keep prices as decimal strings for the database.
function readOptions(array $form, array &$errors, bool $withSeconds = false): array
{
    $options = [];
    foreach (array_keys(LISTING_TIMES) as $type) {
        if (($form[$type] ?? '') !== '1') {
            continue;
        }
        $price = trim($form[$type . '_price'] ?? '');
        $in = $form[$type . '_in'] ?? '';
        $out = $form[$type . '_out'] ?? '';
        $timeFormat = '/^([01][0-9]|2[0-3]):[0-5][0-9]' . ($withSeconds ? '(:[0-5][0-9])?' : '') . '$/D';

        // Prices have two decimals. The database adds a third digit, so a last 0 is fine.
        if (!preg_match('/^[0-9]{1,7}(\.[0-9]{1,2}0?)?$/D', $price) || $price <= 0) {
            $errors[] = 'bad_price';
        }
        if (!preg_match($timeFormat, $in) || !preg_match($timeFormat, $out)) {
            $errors[] = 'bad_time';
        } elseif ($type === 'day_use' && (strlen($out) === 5 ? $out . ':00' : $out)
            <= (strlen($in) === 5 ? $in . ':00' : $in)) {
            $errors[] = 'bad_day';
        }
        $options[$type] = ['price' => $price, 'in' => $in, 'out' => $out];
    }
    if (!$options) {
        $errors[] = 'missing_option';
    }
    return $options;
}

function readPhotos(array &$errors): array
{
    $photos = [];
    $files = $_FILES['photos'] ?? null;
    if (!$files) {
        return [];
    }
    if (!is_array($files['error']) || count($files['error']) > 6) {
        $errors[] = 'bad_photos';
        return [];
    }

    // Check the actual file contents instead of trusting the original filename.
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $info = new finfo(FILEINFO_MIME_TYPE);
    foreach ($files['error'] as $index => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $tmp = $files['tmp_name'][$index];
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($tmp) || filesize($tmp) > 5 * 1024 * 1024) {
            $errors[] = 'bad_photos';
            return [];
        }
        $mime = $info->file($tmp);
        $image = @getimagesize($tmp);
        if (!isset($extensions[$mime]) || !$image || $image['mime'] !== $mime) {
            $errors[] = 'bad_photos';
            return [];
        }
        $photos[] = ['tmp' => $tmp, 'extension' => $extensions[$mime], 'mime' => $mime];
    }
    // A form with other mistakes is not saved, so its photos do not count.
    if ($photos && !$errors) {
        $limit = AttemptLimit::forVisitor();
        if (!$limit->photosAllowed()) {
            $errors[] = 'photo_limit';
            return [];
        }
        $limit->add('photos', count($photos));
        foreach ($photos as $photo) {
            if (!UploadedPhoto::clean($photo['tmp'], $photo['mime'])) {
                $errors[] = 'bad_photos';
                return [];
            }
        }
    }
    return $photos;
}
