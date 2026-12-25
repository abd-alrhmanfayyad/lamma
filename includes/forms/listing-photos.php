<?php
/**
 * The photos on the form of a new or pending listing: remove saved ones and pick new ones.
 *
 * @var array $existingPhotos
 * @var array $removePhotos
 * @var array $lang
 */

if (!isset($existingPhotos)) {
    http_response_code(404);
    exit;
}
?>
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
