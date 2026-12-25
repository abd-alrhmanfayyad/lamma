<?php
/**
 * @var array $existingPhotos
 * @var array $removePhotos
 * @var array $lang
 * @var string $pageTitle
 * @var bool $editing
 * @var string $editHistoryUrl
 * @var int|false|null $retryId
 * @var array $errors
 * @var string $editReloadUrl
 * @var string $editActionUrl
 * @var string $baseFingerprint
 * @var array $categories
 * @var string $locale
 * @var array $amenities
 * @var array $cities The choices from JordanCity.
 * @var array $selected
 * @var int|false|null $requestId
 * @var Closure $hostAsset
 * @var array|null $owners Admin add page only: the hosts to choose from.
 * @var bool|null $hidePhotos Admin edit page only: photos are changed by the host.
 * @var array|null $place The listing being edited, or null for a new one.
 * @var array $published Edit request only: the published listing.
 * @var array $snapshot Edit request only: the version that the form opened with.
 */

if (!defined('LISTING_FIELDS')) {
    http_response_code(404);
    exit;
}

$propertyEditForm = $propertyEditForm ?? false;
$oldPlaces = $propertyEditForm ? [$published['place'], $snapshot['place'] ?? null] : [$place];
// These errors have a field name as the key and are shown beside their fields. The box at the top shows the others.
$textErrors = array_filter($errors, 'is_string', ARRAY_FILTER_USE_KEY);
$errors = array_diff_key($errors, $textErrors);
$photosLost = !empty($photos) && !$propertyEditForm;
$coverPath = $editCoverPath ?? '../assets/images/chalet.jpg';
$hasCover = false;
if ($propertyEditForm) {
    $hasCover = isset($editCoverPath);
} else {
    // Preview the first photo the host plans to keep.
    foreach ($existingPhotos as $photo) {
        if (!in_array((int) $photo['id'], $removePhotos, true)) {
            $coverPath = '../' . $photo['image_path'];
            $hasCover = true;
            break;
        }
    }
}
?>
<main class="host-page">
    <a class="back d-inline-flex align-items-center" href="<?= escapeHtml($editBackUrl ?? 'my-properties.php') ?>"><?= $lang['my_properties'] ?></a>
    <h1><?= $pageTitle ?></h1>
    <p class="muted"><?= $lang[$propertyEditForm ? 'edit_request_hint' : ($editing ? 'edit_hint' : 'review_hint')] ?></p>
    <?php if ($propertyEditForm): ?>
        <a class="back d-inline-flex align-items-center" href="<?= escapeHtml($editHistoryUrl) ?>"><?= $lang['edit_request_history'] ?></a>
        <?php if ($retryId && !empty($details['reason'])): ?>
            <p class="alert notice"><strong><?= $lang['edit_reason'] ?></strong> <bdi><?= escapeHtml($details['reason']) ?></bdi></p>
        <?php endif; ?>
        <?php if ($editRetryPhotos): ?>
            <p class="alert notice" role="status"><?= $lang['edit_retry_photos'] ?></p>
        <?php endif; ?>
        <?php if ($editStagedNotice && !$editLocked): ?>
            <p class="alert notice" role="status"><?= $lang['edit_photos_staged'] ?></p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($errors || ($textErrors && $photosLost)): ?>
        <div class="alert notice" role="alert" data-error-field="<?= count($errors) === 1 ? match ($errors[0]) {
            'bad_category' => 'category_id',
            'bad_capacity' => 'capacity',
            'bad_city' => 'city',
            'bad_deposit' => 'deposit',
            'bad_booking_window' => 'booking_window_days',
            'bad_photos', 'too_many_photos', 'photo_limit' => 'photos[]',
            default => '',
        } : '' ?>">
            <?php foreach (array_unique($errors) as $error): ?>
                <div><?= escapeHtml($lang[$error] ?? $lang['save_failed']) ?></div>
            <?php endforeach; ?>
            <?php if ($photosLost): ?>
                <div><?= $lang['reselect'] ?></div>
            <?php endif; ?>
            <?php if (!empty($editLocked)): ?>
                <a class="back d-inline-flex align-items-center" href="<?= escapeHtml($editReloadUrl) ?>"><?= $lang['edit_reload'] ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($editLocked)): ?>
    <form method="post" enctype="multipart/form-data" class="listing<?= $propertyEditForm ? ' property-edit' : '' ?>"
          <?= $propertyEditForm ? 'action="' . escapeHtml($editActionUrl) . '"' : '' ?>>
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <?php if ($propertyEditForm): ?>
<?php /* Send the request version and original listing fingerprint to detect stale edits. */ ?>
            <input type="hidden" name="edit_version" value="<?= $version ?>">
            <input type="hidden" name="edit_base" value="<?= escapeHtml($baseFingerprint) ?>">
            <button type="submit" name="edit_action" value="save" hidden><?= $lang['submit'] ?></button>
        <?php endif; ?>
        <div class="fields">
            <section>
                <h2><?= $lang['basics'] ?></h2>
                <div class="pair grid">
                    <?php if (!empty($owners)): ?>
                        <label class="g-col-2 g-col-sm-1"><?= $lang['admin_property_owner'] ?>
                            <select class="form-select" name="owner_id" required>
                                <option value=""><?= $lang['choose'] ?></option>
                                <?php foreach ($owners as $item): ?>
                                    <option value="<?= (int) $item['id'] ?>" <?= ($form['owner_id'] ?? null) == $item['id'] ? 'selected' : '' ?>>
                                        <?= escapeHtml($item['name'] . ' (' . $item['email'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                    <label class="g-col-2 g-col-sm-1"><?= $lang['category'] ?>
                        <select class="form-select" name="category_id" required>
                            <option value=""><?= $lang['choose'] ?></option>
                            <?php foreach ($categories as $item): ?>
                                <option value="<?= (int) $item['id'] ?>" <?= ($form['category_id'] ?? null) == $item['id'] ? 'selected' : '' ?>>
                                    <?= escapeHtml($item["name_$locale"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="g-col-2 g-col-sm-1"><?= $lang['capacity'] ?>
                        <input class="form-control" name="capacity" type="number" required min="1" placeholder="8"
                               value="<?= escapeHtml($form['capacity'] ?? '') ?>">
                    </label>
                    <?php if (!$propertyEditForm): ?>
                        <label class="g-col-2 g-col-sm-1"><?= $lang['booking_window_days'] ?>
                            <input class="form-control" name="booking_window_days" type="number" required min="1"
                                   max="<?= Property::MAX_BOOKING_WINDOW ?>"
                                   value="<?= escapeHtml($form['booking_window_days'] ?? '') ?>">
                        </label>
                    <?php endif; ?>
                </div>
<?php /* Show the current language first in each pair. */ ?>
                <?php foreach (LISTING_FIELDS as $field => $limit): ?>
                    <div class="pair grid">
                        <?php foreach ([$locale, $locale === 'ar' ? 'en' : 'ar'] as $language): ?>
                            <?php $key = $field . '_' . $language; ?>
                            <div class="g-col-2 g-col-sm-1">
                                <label class="d-block"><?= $lang[$field] ?> <small><?= $lang[$language] ?></small>
                                    <?php if ($field === 'description'): ?>
                                        <textarea class="form-control" name="<?= $key ?>" dir="auto" maxlength="<?= $limit ?>" rows="4" required<?php languageAttributes($key, $textErrors, ...$oldPlaces); ?>><?= escapeHtml($form[$key] ?? '') ?></textarea>
                                    <?php else: ?>
                                        <input class="form-control" name="<?= $key ?>" dir="auto" maxlength="<?= $limit ?>" required<?php languageAttributes($key, $textErrors, ...$oldPlaces); ?>
                                               value="<?= escapeHtml($form[$key] ?? '') ?>">
                                    <?php endif; ?>
                                </label>
                                <?php languageError($key, $textErrors); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </section>
            <?php require __DIR__ . '/location-picker.php'; ?>
            <section>
                <h2><?= $lang['amenities'] ?></h2>
                <div class="amenities">
                    <?php foreach ($amenities as $item): ?>
                        <label>
                            <input type="checkbox" name="amenities[]" value="<?= (int) $item['id'] ?>"
                                   <?= in_array($item['id'], $selected) ? 'checked' : '' ?>>
                            <?= escapeHtml($item["name_$locale"]) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </section>
            <section>
                <h2><?= $lang['rates'] ?></h2>
                <p class="muted"><?= $lang['rate_hint'] ?></p>
                <?php foreach (LISTING_TIMES as $type => $defaults): ?>
                    <?php $enabled = ($form[$type] ?? '') === '1'; ?>
                    <div class="rate">
                        <label>
                            <input type="checkbox" name="<?= $type ?>" value="1" <?= $enabled ? 'checked' : '' ?>>
                            <?php icon($type === 'day_use' ? 'sun' : 'moon'); ?> <?= $lang[$type] ?>
                        </label>
                        <div class="rate-inputs">
                            <label><?= $lang['price'] ?>
                                <input class="form-control" type="number" name="<?= $type ?>_price" min="0.01" max="9999999.99" step="0.01"
                                       value="<?= escapeHtml($form[$type . '_price'] ?? '') ?>">
                            </label>
                            <label><?= $lang['check_in'] ?>
                                <input type="time" name="<?= $type ?>_in" value="<?= escapeHtml($form[$type . '_in'] ?? $defaults[0]) ?>"
                                       <?= $propertyEditForm && strlen($form[$type . '_in'] ?? '') === 8 ? 'step="1"' : '' ?>>
                            </label>
                            <label><?= $type === 'overnight' ? $lang['next_day'] : $lang['check_out'] ?>
                                <input type="time" name="<?= $type ?>_out" value="<?= escapeHtml($form[$type . '_out'] ?? $defaults[1]) ?>"
                                       <?= $propertyEditForm && strlen($form[$type . '_out'] ?? '') === 8 ? 'step="1"' : '' ?>>
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
                <label class="deposit"><?= $lang['deposit'] ?>
                    <input class="form-control" type="number" name="deposit" min="0.01" max="100" step="0.01" required
                           value="<?= escapeHtml($form['deposit'] ?? '') ?>">
                </label>
            </section>
            <?php if (empty($hidePhotos)): ?>
            <section>
                <h2><?= $lang['photos'] ?></h2>
<?php /* Edit requests let the host choose a cover from saved and newly uploaded photos. */ ?>
                <?php if ($propertyEditForm): ?>
                    <?php require __DIR__ . '/../property-edits/property-edit-form-photos.php'; ?>
                <?php else: ?>
                <?php if ($existingPhotos): ?>
                    <div class="saved-photos d-grid">
                        <?php foreach ($existingPhotos as $photo): ?>
                            <label>
                                <img src="../<?= escapeHtml($photo['image_path']) ?>" alt="">
                                <span>
                                    <input type="checkbox" name="remove_photos[]" value="<?= (int) $photo['id'] ?>"
                                           <?= in_array((int) $photo['id'], $removePhotos, true) ? 'checked' : '' ?>>
                                    <?= $lang['remove_photo'] ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <p class="muted"><?= $lang['photo_hint'] ?></p>
                <label class="upload">
                    <input id="photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp"
                           data-error="<?= escapeHtml($lang['bad_photos']) ?>"
                           data-limit-error="<?= escapeHtml($lang['too_many_photos']) ?>" multiple>
                    <span><?= $lang['pick_photos'] ?></span>
                </label>
                <div id="thumbnails"></div>
                <?php endif; ?>
            </section>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit"><?= $lang[($propertyEditForm ? $requestId : $editing) ? 'save_changes' : 'submit'] ?></button>
        </div>

        <aside class="preview card">
            <h2><?= $lang['preview'] ?></h2>
            <div class="preview-photo">
                <img src="<?= escapeHtml($coverPath) ?>" data-sample="../assets/images/chalet.jpg" alt="" id="cover">
                <small id="sample" <?= $hasCover ? 'hidden' : '' ?>><?= $lang['sample'] ?></small>
            </div>
            <div class="preview-text">
                <h3 id="preview-name" dir="auto" data-placeholder="<?= escapeHtml($lang['place_name']) ?>"><?= escapeHtml($propertyEditForm ? ($form['name_' . $locale] ?? $lang['place_name']) : $lang['place_name']) ?></h3>
                <div class="muted"><?php icon('pin'); ?><bdi id="preview-city" data-placeholder="<?= escapeHtml($lang['city']) ?>"><?= escapeHtml($cities[$form['city'] ?? ''][$locale] ?? $lang['city']) ?></bdi></div>
                <div class="muted"><?php icon('people'); ?><span id="preview-capacity" data-placeholder=""><?= escapeHtml($propertyEditForm ? (string) ($form['capacity'] ?? '') : '') ?></span> <?= $lang['guests'] ?></div>
            </div>
        </aside>
    </form>
    <?php endif; ?>
</main>
</div>
<?php if (empty($editLocked)): ?>
<script src="<?= $hostAsset('assets/js/listing-form.js') ?>"></script>
<script src="<?= $hostAsset('assets/js/language-fields.js') ?>"></script>
<?php /* Deferred, because it needs Leaflet and map.js from the page head. */ ?>
<script src="<?= $hostAsset('assets/js/location-picker.js') ?>" defer></script>
<?php if ($propertyEditForm): ?>
    <script src="<?= $hostAsset('assets/js/property-edit.js') ?>"></script>
<?php endif; ?>
<?php endif; ?>
</body>
</html>
