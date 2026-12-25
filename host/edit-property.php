<?php
/**
 * @var string $locale
 * @var array $user
 * @var PDO $pdo
 * @var HostProperty $host
 */

$hostDestination = 'host-properties';
$propertyEditForm = true;
require_once __DIR__ . '/../includes/property-edits/edit-setup.php';
require_once __DIR__ . '/../classes/properties/Category.php';
require_once __DIR__ . '/../includes/forms/listing-input.php';
require_once __DIR__ . '/../includes/property-edits/property-edit-form-input.php';

$lang = array_merge($lang, require __DIR__ . "/../languages/property_edit_$locale.php");
$idRule = ['options' => ['min_range' => 1]];
$propertyId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, $idRule);
$requestId = filter_input(INPUT_GET, 'request', FILTER_VALIDATE_INT, $idRule);
$retryId = filter_input(INPUT_GET, 'retry', FILTER_VALIDATE_INT, $idRule);
$ownerId = (int) $user['id'];
$posting = $_SERVER['REQUEST_METHOD'] === 'POST';

if (!$propertyId || $requestId === false || $retryId === false || ($requestId && $retryId)) {
    http_response_code(404);
    showPageError($lang['cannot_edit']);
}
$published = $edits->getPublishedForOwner($propertyId, $ownerId);
if ($published === null) {
    http_response_code(404);
    showPageError($lang['cannot_edit']);
}

$filters = ['id' => $propertyId];
$editBackUrl = 'my-properties.php?lang=' . $locale . '#property-' . $propertyId;
$editHistoryUrl = 'property-history.php?' . http_build_query(['id' => $propertyId, 'lang' => $locale]);
$editReloadUrl = 'edit-property.php?' . http_build_query($filters + ['lang' => $locale]);
$errors = [];
$editLocked = false;
$editRetryPhotos = false;
$editStagedNotice = false;
$details = null;

if ($requestId || $retryId) {
    $details = $editHistory->getForOwner($requestId ?: $retryId, $ownerId);
    if ($details === null || (int) $details['property_id'] !== $propertyId
        || ($retryId && $details['status'] !== 'rejected')) {
        http_response_code(404);
        showPageError($lang['cannot_edit']);
    }
}

if (!$requestId) {
    foreach ($editHistory->getHistoryForOwner($propertyId, $ownerId) as $pastRequest) {
        if ($pastRequest['status'] !== 'pending') {
            continue;
        }
        if (!$posting && !$retryId) {
            $requestId = (int) $pastRequest['id'];
            $details = $editHistory->getForOwner($requestId, $ownerId);
        } else {
            $errors[] = 'already_pending';
            $editLocked = true;
        }
        break;
    }
}

if ($requestId) {
    $filters['request'] = $requestId;
    if (($details['status'] ?? null) !== 'pending') {
        $errors[] = 'review_closed';
        $editLocked = true;
    }
} elseif ($retryId) {
    $filters['retry'] = $retryId;
}

$version = $requestId ? (int) ($details['current_version'] ?? 0) : 0;
// Remember which published details the host started editing.
$baseFingerprint = PropertyEditSnapshot::fingerprint($published);
if ($posting && !$editLocked && (formField('edit_version') !== (string) $version
    || !hash_equals($baseFingerprint, formField('edit_base')))) {
    $errors[] = 'review_changed';
    $editLocked = true;
}

$editing = true;
$pageTitle = $lang[$requestId ? 'edit_revision_title' : 'edit_request_title'];
$hostSection = 'my-properties.php';
$editActionUrl = 'edit-property.php?' . http_build_query($filters + ['lang' => $locale]);
$usesMap = true;
$editPhotoLimit = UploadedPhoto::limit(count($published['photos']));

if (!$editLocked) {
    $categories = (new Category($pdo))->getAll();
    $amenities = $host->getAmenities();
    $snapshot = $details['snapshot'] ?? $published;
    // A request from before the map has no coordinates, so take them from the published listing.
    $form = $snapshot['place'] + $published['place'];
    $form['city'] = JordanCity::keyOf($form);
    $cities = JordanCity::choices($published['place'], $snapshot['place']);
    $form['deposit'] = $form['deposit_percentage'];
    $selected = $snapshot['amenities'];
    foreach ($snapshot['options'] as $type => $option) {
        $form[$type] = '1';
        $form[$type . '_price'] = $option['price'];
        foreach (['in', 'out'] as $time) {
            $value = $option[$time];
            $form[$type . '_' . $time] = substr($value, 5) === ':00' ? substr($value, 0, 5) : $value;
        }
    }

    $publishedCards = [];
    foreach ((new Property($pdo))->getPhotos($propertyId) as $photo) {
        $reference = ['kind' => 'existing', 'id' => (int) $photo['id']];
        $publishedCards[propertyEditPhotoKey($reference)] = ['ref' => $reference, 'src' => '../' . $photo['image_path']];
    }
    $snapshotKeys = array_map('propertyEditPhotoKey', $snapshot['photos']);
    $selectedPhotoKeys = $snapshotKeys;
    $photoOrder = $snapshotKeys;
    $coverKey = $snapshot['cover'] !== null ? propertyEditPhotoKey($snapshot['cover']) : '';
    $removed = [];
    if ($posting) {
        $form = array_filter($_POST, 'is_string');
        $photoOrder = $_POST['photo_refs'] ?? [];
        $removed = $_POST['remove_photos'] ?? [];
        if (!is_array($photoOrder) || !array_is_list($photoOrder)
            || count($photoOrder) > count($publishedCards) + 2 * $editPhotoLimit
            || count(array_filter($photoOrder, 'is_string')) !== count($photoOrder)) {
            $photoOrder = $snapshotKeys;
            $errors[] = 'invalid_photos';
        }
        if (!is_array($removed) || !array_is_list($removed) || count($removed) > count($photoOrder) + UploadedPhoto::LIMIT
            || count(array_filter($removed, 'is_string')) !== count($removed)) {
            $removed = [];
            $errors[] = 'invalid_photos';
        }
        $selectedPhotoKeys = array_values(array_filter($photoOrder, static fn ($key) => !in_array($key, $removed, true)));
        $coverKey = formField('photo_cover');
    }

    // Retry keeps the available published references. Closed requests no longer own live uploads.
    $uploadKeys = $retryId && !$posting ? [] : propertyEditUploadKeys([...$snapshotKeys, ...$photoOrder]);
    try {
        $availableCards = $publishedCards + propertyEditUploadCards($pdo, $propertyId, $ownerId, $requestId, $uploadKeys);
    } catch (Throwable $error) {
        error_log($error->getMessage());
        http_response_code(503);
        showPageError($lang['edit_photo_save_failed']);
    }
    $retained = array_values(array_unique(array_intersect($selectedPhotoKeys, array_keys($availableCards))));
    if (count($retained) !== count($selectedPhotoKeys)) {
        if ($retryId && !$posting) {
            $editRetryPhotos = true;
        } else {
            $errors[] = 'edit_photos_unavailable';
        }
    }

    $selectedPhotoKeys = $retained;
    $staged = [];
    $proposal = null;
    if ($posting) {
        $stageOnly = formField('edit_action') === 'photos';
        $selected = readListingIds('amenities', $amenities, 'bad_amenities', $errors);
        if (!$stageOnly) {
            $proposal = [
                'place' => readListingPlace($form, $categories, $cities, $published['place'], $errors, $snapshot['place']),
                'options' => readOptions($form, $errors, true),
                'amenities' => array_values($selected),
            ];
        }
        if (count($selectedPhotoKeys) > $editPhotoLimit) {
            $errors[] = 'edit_too_many_photos';
        }
        $staged = stagePropertyEditFiles($pdo, $propertyId, $ownerId, $removed, $editPhotoLimit - count($retained), $errors);
        foreach ($staged as $key) {
            [, $id] = explode(':', $key);
            $availableCards[$key] = [
                'ref' => ['kind' => 'upload', 'id' => (int) $id],
                'src' => 'edit-photo.php?id=' . (int) $id,
            ];
            $selectedPhotoKeys[] = $key;
            $photoOrder[] = $key;
        }
        $coverKey = $staged[$coverKey] ?? $coverKey;
        $editStagedNotice = (bool) $staged;
    }

    if (!in_array($coverKey, $selectedPhotoKeys, true)) {
        $coverKey = $selectedPhotoKeys[0] ?? '';
    }

    if ($proposal !== null && !$errors) {
        $proposal += [
            'photos' => array_map(static fn ($key) => $availableCards[$key]['ref'], $selectedPhotoKeys),
            'cover' => $availableCards[$coverKey]['ref'] ?? null,
        ];
        try {
            // A revision keeps the same request ID and adds a new version.
            $result = $requestId
                ? $edits->saveRevision($propertyId, $requestId, $ownerId, $version, $proposal, $baseFingerprint)
                : $edits->submit($propertyId, $ownerId, $proposal, $baseFingerprint);
            if (is_array($result)) {
                cleanEditPhotos($pdo);
                $_SESSION['edit_notice'] = $requestId ? 'edit_revised' : 'edit_submitted';
                header('Location: ' . $editBackUrl, true, 303);
                exit;
            }
            $errors[] = $result;
            $editLocked = in_array($result, ['review_closed', 'review_changed', 'already_pending', 'cannot_edit'], true);
        } catch (Throwable $error) {
            error_log($error->getMessage());
            $errors[] = 'save_failed';
        }
    }
    if ($staged) {
        cleanEditPhotos($pdo);
    }

    $editPhotoCards = [];
    foreach ([...$photoOrder, ...array_keys($publishedCards)] as $key) {
        if (!is_string($key) || !isset($availableCards[$key])) {
            continue;
        }
        // The pending snapshot can restore its own images. Removed unsubmitted uploads can expire.
        if (isset($publishedCards[$key]) || in_array($key, $selectedPhotoKeys, true) || in_array($key, $snapshotKeys, true)) {
            $editPhotoCards[$key] = $availableCards[$key];
        }
    }
    $editCoverPath = $availableCards[$coverKey]['src'] ?? null;
}

if ($editLocked || ($posting && $errors)) {
    http_response_code($editLocked ? 409 : 422);
}
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
require __DIR__ . '/../includes/forms/listing-form.php';
