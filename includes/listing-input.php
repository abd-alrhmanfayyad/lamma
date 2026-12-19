<?php

function readListingIds(string $field, array $rows, string $error, array &$errors): array
{
    $ids = $_POST[$field] ?? [];
    $allowed = array_map('intval', array_column($rows, 'id'));
    if (!is_array($ids)) {
        $errors[] = $error;
        return [];
    }
    foreach ($ids as $id) {
        if (!is_string($id) || !ctype_digit($id) || !in_array((int) $id, $allowed, true)) {
            $errors[] = $error;
            return [];
        }
    }
    return array_unique(array_map('intval', $ids));
}

// Keep prices as decimal strings for the database.
function readOptions(array &$errors, bool $withSeconds = false): array
{
    $options = [];
    foreach (['day_use', 'overnight'] as $type) {
        if (formField($type) !== '1') {
            continue;
        }
        $price = trim(formField($type . '_price'));
        $in = formField($type . '_in');
        $out = formField($type . '_out');
        $timeFormat = '/^([01][0-9]|2[0-3]):[0-5][0-9]' . ($withSeconds ? '(:[0-5][0-9])?' : '') . '$/D';

        if (!preg_match('/^[0-9]{1,7}(\.[0-9]{1,3})?$/D', $price) || $price <= 0) {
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
        $photos[] = ['tmp' => $tmp, 'extension' => $extensions[$mime]];
    }
    return $photos;
}
