<?php
/**
 * @var array $lang
 * @var int $editPhotoLimit
 * @var array $editPhotoCards
 * @var string $coverKey
 * @var array $selectedPhotoKeys
 */
if (empty($propertyEditForm)) { return; } ?>
<p class="muted" id="edit-photo-hint"><?= escapeHtml(sprintf($lang['edit_photo_hint'], $editPhotoLimit)) ?></p>
<div class="edit-photo-grid" id="edit-photo-grid">
    <?php foreach ($editPhotoCards as $key => $card): ?>
        <div class="edit-photo-card" data-edit-photo>
<?php /* Send the photo reference even when the host marks it for removal. */ ?>
            <input type="hidden" name="photo_refs[]" value="<?= escapeHtml($key) ?>">
            <img src="<?= escapeHtml($card['src']) ?>" alt="" loading="lazy">
            <div class="edit-photo-controls">
                <label>
                    <input type="radio" name="photo_cover" value="<?= escapeHtml($key) ?>"
                           <?= $key === $coverKey ? 'checked' : '' ?>>
                    <?= $lang['edit_photo_cover'] ?>
                </label>
                <label>
                    <input type="checkbox" name="remove_photos[]" value="<?= escapeHtml($key) ?>"
                           <?= in_array($key, $selectedPhotoKeys, true) ? '' : 'checked' ?>>
                    <?= $lang['remove_photo'] ?>
                </label>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<template id="edit-photo-template">
    <div class="edit-photo-card" data-edit-photo data-new-photo>
        <img alt="">
        <div class="edit-photo-controls">
            <label><input type="radio" name="photo_cover"> <?= $lang['edit_photo_cover'] ?></label>
            <label><input type="checkbox" name="remove_photos[]"> <?= $lang['remove_photo'] ?></label>
        </div>
    </div>
</template>
<label class="upload">
    <input id="edit-photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple
           aria-describedby="edit-photo-hint"
           data-limit="<?= $editPhotoLimit ?>"
           data-limit-error="<?= escapeHtml($lang['edit_too_many_photos']) ?>"
           data-file-error="<?= escapeHtml($lang['bad_photos']) ?>">
    <span><?= $lang['pick_photos'] ?></span>
</label>
<?php /* Let the host add photos before filling out the rest of the form. */ ?>
<button class="btn btn-primary edit-stage-photos" type="submit" name="edit_action" value="photos" formnovalidate>
    <?= $lang['edit_add_photos'] ?>
</button>
