<?php

function propertyEditPhotoKey(array $photo): string
{
    // Published photos and uploads can share the same numeric ID.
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
