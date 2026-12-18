<?php
if (!isset($fields)) {
    http_response_code(404);
    exit;
}

$coverPath = '../assets/images/chalet.jpg';
$hasCover = false;
foreach ($existingPhotos as $photo) {
    if (!in_array((int) $photo['id'], $removePhotos, true)) {
        $coverPath = '../' . $photo['image_path'];
        $hasCover = true;
        break;
    }
}
?>
<main class="host-page">
    <a class="back" href="my-properties.php"><?= $lang['my_properties'] ?></a>
    <h1><?= $pageTitle ?></h1>
    <p class="muted"><?= $lang[$editing ? 'edit_hint' : 'review_hint'] ?></p>

    <?php if ($errors): ?>
        <div class="notice" role="alert" data-error-field="<?= count($errors) === 1 ? match ($errors[0]) {
            'bad_category' => 'category_id',
            'bad_capacity' => 'capacity',
            'bad_deposit' => 'deposit',
            'bad_booking_window' => 'booking_window_days',
            'bad_photos', 'too_many_photos' => 'photos[]',
            default => '',
        } : '' ?>">
            <?php foreach (array_unique($errors) as $error): ?>
                <div><?= $lang[$error] ?></div>
            <?php endforeach; ?>
            <?php if ($photos): ?>
                <div><?= $lang['reselect'] ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="listing">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <div class="fields">
            <section>
                <h2><?= $lang['basics'] ?></h2>
                <div class="pair">
                    <label><?= $lang['category'] ?>
                        <select name="category_id" required>
                            <option value=""><?= $lang['choose'] ?></option>
                            <?php foreach ($categories as $item): ?>
                                <option value="<?= (int) $item['id'] ?>" <?= ($form['category_id'] ?? null) == $item['id'] ? 'selected' : '' ?>>
                                    <?= escapeHtml($item["name_$locale"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><?= $lang['capacity'] ?>
                        <input name="capacity" type="number" required min="1" placeholder="8"
                               value="<?= escapeHtml($form['capacity'] ?? '') ?>">
                    </label>
                    <label><?= $lang['booking_window_days'] ?>
                        <input name="booking_window_days" type="number" required min="1"
                               max="<?= Property::MAX_BOOKING_WINDOW ?>"
                               value="<?= escapeHtml($form['booking_window_days'] ?? '') ?>">
                    </label>
                </div>
                <?php foreach ($fields as $field => $limit): ?>
                    <div class="pair">
                        <?php foreach ([$locale, $locale === 'ar' ? 'en' : 'ar'] as $language): ?>
                            <?php $key = $field . '_' . $language; ?>
                            <label><?= $lang[$field] ?> <small><?= $lang[$language] ?></small>
                                <?php if ($field === 'description'): ?>
                                    <textarea name="<?= $key ?>" dir="auto" maxlength="<?= $limit ?>" rows="4" required><?= escapeHtml($form[$key] ?? '') ?></textarea>
                                <?php else: ?>
                                    <input name="<?= $key ?>" dir="auto" maxlength="<?= $limit ?>" required
                                           value="<?= escapeHtml($form[$key] ?? '') ?>">
                                <?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </section>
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
                <?php foreach ($times as $type => $defaults): ?>
                    <?php $enabled = ($form[$type] ?? '') === '1'; ?>
                    <div class="rate">
                        <label>
                            <input type="checkbox" name="<?= $type ?>" value="1" <?= $enabled ? 'checked' : '' ?>>
                            <?php icon($type === 'day_use' ? 'sun' : 'moon'); ?> <?= $lang[$type] ?>
                        </label>
                        <div class="rate-inputs">
                            <label><?= $lang['price'] ?>
                                <input type="number" name="<?= $type ?>_price" min="0.001" max="9999999.999" step="0.001"
                                       value="<?= escapeHtml($form[$type . '_price'] ?? '') ?>">
                            </label>
                            <label><?= $lang['check_in'] ?>
                                <input type="time" name="<?= $type ?>_in" value="<?= escapeHtml($form[$type . '_in'] ?? $defaults[0]) ?>">
                            </label>
                            <label><?= $type === 'overnight' ? $lang['next_day'] : $lang['check_out'] ?>
                                <input type="time" name="<?= $type ?>_out" value="<?= escapeHtml($form[$type . '_out'] ?? $defaults[1]) ?>">
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
                <label class="deposit"><?= $lang['deposit'] ?>
                    <input type="number" name="deposit" min="0.01" max="100" step="0.01" required
                           value="<?= escapeHtml($form['deposit'] ?? '') ?>">
                </label>
            </section>
            <section>
                <h2><?= $lang['photos'] ?></h2>
                <?php if ($existingPhotos): ?>
                    <div class="saved-photos">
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
            </section>
            <button class="primary" type="submit"><?= $lang[$editing ? 'save_changes' : 'submit'] ?></button>
        </div>

        <aside class="preview">
            <h2><?= $lang['preview'] ?></h2>
            <div class="preview-photo">
                <img src="<?= escapeHtml($coverPath) ?>" data-sample="../assets/images/chalet.jpg" alt="" id="cover">
                <small id="sample" <?= $hasCover ? 'hidden' : '' ?>><?= $lang['sample'] ?></small>
            </div>
            <div class="preview-text">
                <h3 id="preview-name" dir="auto"><?= $lang['place_name'] ?></h3>
                <div class="muted"><?php icon('pin'); ?><bdi id="preview-city"><?= $lang['city'] ?></bdi></div>
                <div class="muted"><?php icon('people'); ?><span id="preview-capacity"></span> <?= $lang['guests'] ?></div>
            </div>
        </aside>
    </form>
</main>
</div>
<script src="../assets/js/host.js"></script>
</body>
</html>
