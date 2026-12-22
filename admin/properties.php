<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';

$places = $review->getPending();
// Keep the listing queue available while the edit tables are being installed.
$editReady = $editHistory->isReady();
$pendingEdits = $editReady ? $editHistory->getPendingForAdmin((int) $user['id']) : [];
$showEdits = $editReady && ($_GET['tab'] ?? null) === 'edits';
$noticeKey = $showEdits ? 'edit_review_notice' : 'listing_review_notice';
$notice = $_SESSION[$noticeKey] ?? null;
unset($_SESSION[$noticeKey]);
$adminEditsPage = true;
$filters = $showEdits ? ['tab' => 'edits'] : [];
$pageTitle = $lang['review_listings'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <h1><?= $pageTitle ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>
    <?php if ($editReady): ?>
        <nav class="admin-edit-tabs d-flex flex-wrap" aria-label="<?= $lang['admin_review_queues'] ?>">
            <a href="properties.php?lang=<?= $locale ?>" <?= !$showEdits ? 'aria-current="page"' : '' ?>>
                <?= $lang['admin_review_new'] ?> <bdi><?= count($places) ?></bdi>
            </a>
            <a href="properties.php?tab=edits&amp;lang=<?= $locale ?>" <?= $showEdits ? 'aria-current="page"' : '' ?>>
                <?= $lang['admin_review_edits'] ?> <bdi><?= count($pendingEdits) ?></bdi>
            </a>
        </nav>
    <?php endif; ?>
    <?php if ($notice): ?>
        <p class="alert notice" role="<?= $notice === 'review_closed' ? 'alert' : 'status' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>
    <?php if ($showEdits): ?>
        <?php if (!$pendingEdits): ?>
            <p class="muted"><?= $lang['admin_edit_queue_empty'] ?></p>
        <?php else: ?>
            <ul class="admin-edit-queue">
                <?php foreach ($pendingEdits as $request): ?>
                    <li>
                        <?php if ($request['image_path']): ?>
                            <img src="../<?= escapeHtml($request['image_path']) ?>" alt="" loading="lazy">
                        <?php endif; ?>
                        <div>
                            <h2><bdi><?= escapeHtml($request["name_$locale"]) ?></bdi></h2>
                            <p><?= $lang['listing_owner'] ?> <bdi><?= escapeHtml($request['owner_name']) ?></bdi></p>
                            <p class="muted">
                                <?= sprintf($lang['admin_edit_number'], $request['id']) ?>
                                · <?= sprintf($lang['admin_edit_version'], $request['current_version']) ?>
                                · <bdi><?= escapeHtml($request['updated_at']) ?></bdi>
                            </p>
                        </div>
                        <a class="edit-link" href="review-edit.php?id=<?= (int) $request['id'] ?>&amp;lang=<?= $locale ?>"
                           aria-label="<?= escapeHtml($lang['admin_open_edit'] . ' ' . $request["name_$locale"]) ?>">
                            <?= $lang['admin_open_edit'] ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php else: ?>
        <?php if (!$places): ?>
            <p class="muted"><?= $lang['no_pending'] ?></p>
        <?php endif; ?>
        <div class="places d-grid">
            <?php foreach ($places as $place): ?>
                <article class="card">
                    <?php if ($place['image_path']): ?>
                        <img src="../<?= escapeHtml($place['image_path']) ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <div class="no-photo"><?php icon('host'); ?></div>
                    <?php endif; ?>
                    <div class="preview-text">
                        <span class="badge status pending"><?= $lang['pending'] ?></span>
                        <h2><bdi><?= escapeHtml($place["name_$locale"]) ?></bdi></h2>
                        <p class="muted"><?= escapeHtml($place["category_$locale"]) ?> · <?= escapeHtml($place["city_$locale"]) ?></p>
                        <p><?= $lang['listing_owner'] ?> <bdi><?= escapeHtml($place['owner_name'] ?? $lang['no_owner']) ?></bdi></p>
                        <a class="edit-link" href="review-property.php?id=<?= (int) $place['id'] ?>&amp;lang=<?= $locale ?>"
                           aria-label="<?= escapeHtml($lang['open_review'] . ' ' . $place["name_$locale"]) ?>"><?= $lang['open_review'] ?></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
