<?php

function propertyEditPhotoKey(array $photo): string
{
    // Published photos and uploads can share the same numeric ID.
    return $photo['kind'] . ':' . $photo['id'];
}

// Fills the form with the version that the host opened. $place has a city name, but the form needs the key of the city.
function propertyEditFormValues(array $place, array $options): array
{
    $form = $place;
    $form['city'] = JordanCity::keyOf($place);
    $form['deposit'] = $place['deposit_percentage'];
    foreach ($options as $type => $option) {
        $form[$type] = '1';
        $form[$type . '_price'] = $option['price'];
        foreach (['in', 'out'] as $time) {
            $value = $option[$time];
            $form[$type . '_' . $time] = substr($value, 5) === ':00' ? substr($value, 0, 5) : $value;
        }
    }
    return $form;
}

// Reads a list of photo keys from the form. A broken list gives an error and $fallback.
function readPropertyEditPhotoKeys(string $field, int $most, array $fallback, array &$errors): array
{
    $keys = $_POST[$field] ?? [];
    if (!is_array($keys) || !array_is_list($keys) || count($keys) > $most
        || count(array_filter($keys, 'is_string')) !== count($keys)) {
        $errors[] = 'invalid_photos';
        return $fallback;
    }
    return $keys;
}

// The photo cards of the form: "ref" names the photo and "src" shows it.
function propertyEditPublishedCards(PDO $pdo, int $propertyId): array
{
    $cards = [];
    foreach ((new Property($pdo))->getPhotos($propertyId) as $photo) {
        $reference = ['kind' => 'existing', 'id' => (int) $photo['id']];
        $cards[propertyEditPhotoKey($reference)] = ['ref' => $reference, 'src' => '../' . $photo['image_path']];
    }
    return $cards;
}

function propertyEditUploadCard(int $id): array
{
    return ['ref' => ['kind' => 'upload', 'id' => $id], 'src' => 'proposed-photo.php?id=' . $id];
}

function propertyEditUploadKeys(array $sources): array
{
    $ids = [];
    foreach ($sources as $key) {
        if (is_string($key) && preg_match('/^upload:([1-9][0-9]*)$/D', $key, $parts)
            && filter_var($parts[1], FILTER_VALIDATE_INT) !== false) {
            $ids[] = (int) $parts[1];
        }
    }
    return array_values(array_unique($ids));
}

function propertyEditUploadCards(
    PDO $pdo, int $propertyId, int $ownerId, ?int $requestId, array $ids
): array {
    if (!$ids) {
        return [];
    }
    $markers = implode(', ', array_fill(0, count($ids), '?'));
    // Allow unexpired drafts and uploads already attached to this request.
    $stmt = $pdo->prepare(
        "SELECT id FROM property_edit_uploads WHERE property_id = ? AND owner_id = ? AND id IN ($markers)
         AND ((request_id IS NULL AND expires_at > NOW()) OR (request_id = ? AND expires_at IS NULL))"
    );
    $stmt->execute([$propertyId, $ownerId, ...$ids, $requestId]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) {
        return [];
    }
    $store = editPhotos($pdo);
    $cards = [];
    foreach ($ids as $id) {
        if ($store->findForUser((int) $id, $ownerId) === null) {
            continue;
        }
        $cards['upload:' . $id] = propertyEditUploadCard((int) $id);
    }
    return $cards;
}

function stagePropertyEditFiles(
    PDO $pdo, int $propertyId, int $ownerId, array $removed, int $slots, array &$errors
): array {
    $upload = $_FILES['photos'] ?? null;
    if ($upload === null) {
        return [];
    }
    $codes = $upload['error'] ?? null;
    $paths = $upload['tmp_name'] ?? null;
    if (!is_array($codes) || !array_is_list($codes) || count($codes) > UploadedPhoto::LIMIT
        || !is_array($paths) || array_keys($codes) !== array_keys($paths)) {
        $errors[] = 'bad_photos';
        return [];
    }

    $limit = AttemptLimit::forVisitor();
    $staged = [];
    foreach ($codes as $index => $code) {
        $key = 'new:' . $index;
        // Skip removed files before counting how many slots are left.
        if ($code === UPLOAD_ERR_NO_FILE || in_array($key, $removed, true)) {
            continue;
        }
        if ($slots <= 0) {
            $errors[] = 'edit_too_many_photos';
            break;
        }
        if ($code !== UPLOAD_ERR_OK || !is_string($paths[$index])) {
            $errors[] = 'bad_photos';
            continue;
        }
        if (!$limit->photosAllowed()) {
            $errors[] = 'photo_limit';
            break;
        }
        $limit->add('photos');
        try {
            $id = editPhotos($pdo)->stage($propertyId, $ownerId, $paths[$index]);
        } catch (Throwable $error) {
            error_log($error->getMessage());
            $errors[] = 'edit_photo_save_failed';
            continue;
        }
        if ($id === null) {
            $errors[] = 'bad_photos';
            continue;
        }
        // Replace the file's position in the form with its saved upload ID.
        $staged[$key] = 'upload:' . $id;
        $slots--;
    }
    return $staged;
}
