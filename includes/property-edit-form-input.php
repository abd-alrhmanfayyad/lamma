<?php

function readPropertyEditPlace(array $fields, array $categories, array &$errors): array
{
    $place = [];
    foreach ($fields as $field => $limit) {
        foreach (['ar', 'en'] as $language) {
            $key = $field . '_' . $language;
            $value = trim(formField($key));
            if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit) {
                $errors[] = 'missing_text';
            }
            $place[$key] = $value;
        }
    }

    $categoryId = filter_var(formField('category_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $capacity = filter_var(formField('capacity'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    $deposit = formField('deposit');
    if (!in_array($categoryId, array_map('intval', array_column($categories, 'id')), true)) {
        $errors[] = 'bad_category';
    }
    if ($capacity === false) {
        $errors[] = 'bad_capacity';
    }
    if (!preg_match('/^[0-9]{1,3}(\.[0-9]{1,2})?$/D', $deposit) || $deposit <= 0 || $deposit > 100) {
        $errors[] = 'bad_deposit';
    }
    return $place + ['category_id' => $categoryId, 'capacity' => $capacity, 'deposit_percentage' => $deposit];
}

function propertyEditPhotoKey(array $photo): string
{
    return $photo['kind'] . ':' . $photo['id'];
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
        $cards['upload:' . $id] = [
            'ref' => ['kind' => 'upload', 'id' => (int) $id],
            'src' => 'edit-photo.php?id=' . (int) $id,
        ];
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
    if (!is_array($codes) || !array_is_list($codes) || count($codes) > 6
        || !is_array($paths) || array_keys($codes) !== array_keys($paths)) {
        $errors[] = 'bad_photos';
        return [];
    }

    $staged = [];
    foreach ($codes as $index => $code) {
        $key = 'new:' . $index;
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
        $staged[$key] = 'upload:' . $id;
        $slots--;
    }
    return $staged;
}
