<?php
require_once __DIR__ . '/../includes/admin.php';

$places = $review->getPending();
$notice = $_SESSION['listing_review_notice'] ?? null;
unset($_SESSION['listing_review_notice']);
$pageTitle = $lang['review_listings'];
require __DIR__ . '/../includes/header.php';
?>
<main class="host-page">
    <h1><?= $pageTitle ?></h1>
    <?php if ($notice): ?>
        <p class="notice" role="<?= $notice === 'review_closed' ? 'alert' : 'status' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>
    <?php if (!$places): ?>
        <p class="muted"><?= $lang['no_pending'] ?></p>
    <?php endif; ?>
    <div class="places">
        <?php foreach ($places as $place): ?>
            <article>
                <?php if ($place['image_path']): ?>
                    <img src="../<?= escapeHtml($place['image_path']) ?>" alt="" loading="lazy">
                <?php else: ?>
                    <div class="no-photo"><?php icon('host'); ?></div>
                <?php endif; ?>
                <div class="preview-text">
                    <span class="status pending"><?= $lang['pending'] ?></span>
                    <h2><?= escapeHtml($place["name_$locale"]) ?></h2>
                    <p class="muted"><?= escapeHtml($place["category_$locale"]) ?> · <?= escapeHtml($place["city_$locale"]) ?></p>
                    <p><?= $lang['listing_owner'] ?> <bdi><?= escapeHtml($place['owner_name'] ?? $lang['no_owner']) ?></bdi></p>
                    <a class="edit-link" href="review-property.php?id=<?= (int) $place['id'] ?>"
                       aria-label="<?= escapeHtml($lang['open_review'] . ' ' . $place["name_$locale"]) ?>"><?= $lang['open_review'] ?></a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</main>
</body>
</html>
