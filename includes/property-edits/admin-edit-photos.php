<?php
/**
 * @var PDO $pdo
 * @var int $propertyId
 * @var string $status
 * @var array $lang
 * @var array $before
 * @var array $after
 * @var string $beforeLabel
 * @var string $afterLabel
 */

if (!isset($before, $after, $adminId)) {
    http_response_code(404);
    exit;
}

$publishedImages = array_column((new Property($pdo))->getPhotos($propertyId), 'image_path', 'id');
$photoUrl = static function (array $photo) use ($publishedImages, $status): ?string {
    $id = (int) $photo['id'];
    // New uploads are available for preview while the request is pending.
    if ($photo['kind'] === 'upload') {
        return $status === 'pending' ? '../host/proposed-photo.php?id=' . $id : null;
    }
    return isset($publishedImages[$id]) ? '../' . $publishedImages[$id] : null;
};
?>
<section class="admin-edit-photos<?= $before['photos'] === $after['photos'] && $before['cover'] === $after['cover'] ? ' admin-photos-unchanged' : '' ?>">
    <h2><?= $lang['photos'] ?></h2>
    <div class="admin-edit-photo-columns d-grid align-items-start">
        <?php foreach ([[$before, $after, $beforeLabel, false], [$after, $before, $afterLabel, true]] as [$side, $other, $title, $proposal]): ?>
            <div>
                <h3><?= $title ?></h3>
                <?php if (!$side['photos']): ?>
                    <p class="muted"><?= $lang['admin_edit_no_photos'] ?></p>
                <?php else: ?>
                    <ul>
                        <?php foreach ($side['photos'] as $index => $photo): ?>
                            <?php
                            $url = $photoUrl($photo);
                            $cover = $photo === $side['cover'];
                            // A photo that only moved keeps its reference on both sides.
                            $onlyOnThisSide = !in_array($photo, $other['photos'], true);
                            $caption = sprintf($lang['admin_edit_photo_position'], $index + 1);
                            ?>
                            <li<?= $cover ? ' class="admin-edit-cover"' : '' ?>>
                                <figure>
                                    <?php if ($url): ?>
                                        <a href="<?= escapeHtml($url) ?>" target="_blank" rel="noopener">
                                            <img src="<?= escapeHtml($url) ?>" alt="<?= escapeHtml($caption) ?>" loading="lazy">
                                        </a>
                                    <?php else: ?>
                                        <p class="muted"><?= $lang['admin_edit_photo_missing'] ?></p>
                                    <?php endif; ?>
                                    <figcaption>
                                        <span><?= escapeHtml($caption) ?></span>
                                        <?php if ($cover): ?>
                                            <strong><?= $lang['cover_photo'] ?></strong>
                                        <?php endif; ?>
                                        <?php if ($onlyOnThisSide): ?>
                                            <strong><?= $lang[$proposal ? 'admin_edit_photo_added' : 'admin_edit_photo_removed'] ?></strong>
                                        <?php endif; ?>
                                    </figcaption>
                                </figure>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>
