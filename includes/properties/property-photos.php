<?php
/**
 * @var string $base
 * @var Closure $hostAsset
 * @var array $lang
 * @var string $dir
 */
if (empty($photos)) { return; } ?>
<div class="<?= $galleryClass ?>" id="property-photos">
    <?php foreach ($photos as $index => $photo): ?>
        <?php $image = $base . $photo['image_path']; ?>
<?php /* Each photo still opens in a new tab if the viewer script fails. */ ?>
        <a href="<?= escapeHtml($image) ?>" target="_blank" rel="noopener">
            <img src="<?= escapeHtml($image) ?>"
                 alt="<?= escapeHtml($index === 0 ? $lang['cover_photo'] : $lang['photos'] . ' ' . ($index + 1)) ?>"
                 loading="<?= $index === 0 ? 'eager' : 'lazy' ?>">
        </a>
    <?php endforeach; ?>
</div>
<dialog class="photo-viewer" id="photo-viewer" aria-label="<?= escapeHtml($lang['photos']) ?>">
    <div class="photo-toolbar d-flex align-items-center justify-content-between">
        <bdi class="photo-count" dir="ltr" aria-live="polite"></bdi>
        <form method="dialog">
            <button autofocus aria-label="<?= escapeHtml($lang['close_photos']) ?>">×</button>
        </form>
    </div>
    <div class="photo-stage d-grid align-items-center gap-2">
<?php /* Match the direction of the arrows to the page language. */ ?>
        <button class="photo-previous" type="button" aria-label="<?= escapeHtml($lang['previous']) ?>"
                <?= count($photos) === 1 ? 'hidden' : '' ?>>
            <?php icon($dir === 'rtl' ? 'right' : 'left'); ?>
        </button>
        <img class="photo-full" alt="">
        <button class="photo-next" type="button" aria-label="<?= escapeHtml($lang['next']) ?>"
                <?= count($photos) === 1 ? 'hidden' : '' ?>>
            <?php icon($dir === 'rtl' ? 'left' : 'right'); ?>
        </button>
    </div>
</dialog>
<script src="<?= $hostAsset('assets/js/photo-viewer.js') ?>" defer></script>
