<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(404);
    showPageError($lang['review_closed']);
}

$error = null;
$reason = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $decision = formField('decision');
    $reason = trim(formField('reason'));
    try {
        // Submit the version the admin saw in the form.
        $error = $review->decide($id, (int) $user['id'], $decision, $reason, formField('version'));
        if ($error === 'admin_only') {
            http_response_code(403);
            showPageError($lang['admin_only']);
        }
        if ($error === null || $error === 'review_closed') {
            $_SESSION['listing_review_notice'] = $error ?? 'review_' . $decision;
            header('Location: properties.php?lang=' . $locale, true, 303);
            exit;
        }
    } catch (Throwable $exception) {
        error_log($exception->getMessage());
        $error = 'review_failed';
    }
    http_response_code($error === 'review_changed' ? 409 : 422);
}

// A host may have resubmitted the listing while this page was open.
$details = $review->getDetails($id);
if (!$details) {
    http_response_code(404);
    showPageError($lang['review_closed']);
}

$place = $details['place'];
$photos = $details['photos'];
$galleryClass = 'review-photos';
$filters = ['id' => $id];
$adminEditsPage = true;
$usesMap = $place['latitude'] !== null;
$pageTitle = $lang['open_review'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <a class="back d-inline-flex align-items-center" href="properties.php?lang=<?= $locale ?>"><?= $lang['review_listings'] ?></a>
    <h1><bdi><?= escapeHtml($place["name_$locale"]) ?></bdi></h1>
    <p class="muted">
        <?= escapeHtml($place["category_$locale"]) ?> · <?= (int) $place['capacity'] ?> <?= $lang['guests'] ?>
        · <?= $lang['listing_owner'] ?> <bdi><?= escapeHtml($place['owner_name'] ?? $lang['no_owner']) ?></bdi>
    </p>
    <span class="badge status pending"><?= $lang['pending'] ?></span>
    <?php if (!$place['is_active']): ?>
        <span class="badge status"><?= $lang['inactive'] ?></span>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="alert notice" role="alert" data-error-field="<?= $error === 'invalid_reason' ? 'reason' : '' ?>"><?= $lang[$error] ?></p>
    <?php endif; ?>
    <div class="review-layout d-grid align-items-start">
        <div class="review-details">
            <section>
                <h2><?= $lang['photos'] ?></h2>
                <?php if ($photos): ?>
                    <?php require __DIR__ . '/../includes/properties/property-photos.php'; ?>
                <?php else: ?>
                    <p class="muted"><?= $lang['review_no_photos'] ?></p>
                <?php endif; ?>
            </section>
            <section>
                <h2><?= $lang['basics'] ?></h2>
                <div class="pair grid">
                    <?php foreach ([$locale, $locale === 'ar' ? 'en' : 'ar'] as $language): ?>
                        <div class="review-copy g-col-2 g-col-sm-1 card" lang="<?= $language ?>" dir="<?= $language === 'ar' ? 'rtl' : 'ltr' ?>">
                            <strong><?= escapeHtml($place["name_$language"]) ?></strong>
                            <p class="muted"><?= escapeHtml(implode(' · ', array_filter([$place["city_$language"], $place["address_$language"]], 'strlen'))) ?></p>
                            <p class="review-description"><?= escapeHtml($place["description_$language"]) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php if ($usesMap): ?>
                <section>
                    <h2><?= $lang['map_location'] ?></h2>
                    <?php placeMap('pin', $place['latitude'], $place['longitude']); ?>
                    <a class="edit-link" href="<?= escapeHtml(MapLocation::googleMapsUrl($place)) ?>"
                       target="_blank" rel="noopener noreferrer"><?= $lang['map_google'] ?></a>
                </section>
            <?php endif; ?>
            <section>
                <h2><?= $lang['rates'] ?></h2>
                <?php if (!$details['options']): ?>
                    <p class="muted"><?= $lang['review_no_options'] ?></p>
                <?php endif; ?>
                <?php foreach ($details['options'] as $option): ?>
                    <div class="review-rate d-flex flex-wrap card">
                        <strong><?= $lang[$option['booking_type']] ?> · <?= displayAmount($option['price']) ?> <?= $lang['currency'] ?></strong>
                        <span><?= $lang['check_in'] ?> <bdi><?= substr($option['check_in'], 0, 5) ?></bdi></span>
                        <span><?= $lang[$option['booking_type'] === 'overnight' ? 'next_day' : 'check_out'] ?>
                            <bdi><?= substr($option['check_out'], 0, 5) ?></bdi>
                        </span>
                    </div>
                <?php endforeach; ?>
                <p><?= $lang['deposit'] ?> <bdi><?= displayAmount($place['deposit_percentage']) ?>%</bdi></p>
            </section>
            <section>
                <h2><?= $lang['review_amenities'] ?></h2>
                <?php if ($details['amenities']): ?>
                    <ul class="review-amenities d-flex flex-wrap">
                        <?php foreach ($details['amenities'] as $amenity): ?>
                            <li><?= escapeHtml($amenity["name_$locale"]) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="muted"><?= $lang['review_no_amenities'] ?></p>
                <?php endif; ?>
            </section>
        </div>

        <aside class="review-actions card" aria-labelledby="review-action-title">
            <h2 id="review-action-title"><?= $lang['review_decision'] ?></h2>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                <input type="hidden" name="version" value="<?= $details['version'] ?>">
                <button class="btn btn-primary" name="decision" value="approved" type="submit"><?= $lang['approve_listing'] ?></button>
            </form>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                <input type="hidden" name="version" value="<?= $details['version'] ?>">
                <label for="reason"><?= $lang['rejection_reason'] ?></label>
                <textarea class="form-control" id="reason" name="reason" rows="4" maxlength="500" dir="auto"
                          required><?= escapeHtml($reason) ?></textarea>
                <button class="review-reject" name="decision" value="rejected" type="submit"><?= $lang['reject_listing'] ?></button>
            </form>
        </aside>
    </div>
</main>
</body>
</html>
