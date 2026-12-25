<?php
/**
 * @var array $user
 * @var PDO $pdo
 * @var HostProperty $host
 * @var string $locale
 */

$allowMissingEditTables = true;
require_once __DIR__ . '/../includes/property-edits/edit-setup.php';

$states = $editReady ? ['pending', 'edits'] : ['pending'];
$status = in_array($_GET['status'] ?? '', $states, true) ? $_GET['status'] : null;
$filters = ['status' => $status];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'property_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (formField('action') === 'withdraw') {
        $requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $version = filter_input(INPUT_POST, 'version', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $notice = 'edit_conflict';
        if ($editReady && $id && $requestId && $version) {
            try {
                if ($edits->withdraw($id, $requestId, (int) $user['id'], $version) === null) {
                    $notice = 'edit_withdrawn_notice';
                    cleanEditPhotos($pdo);
                }
            } catch (Throwable $error) {
                error_log($error->getMessage());
                $notice = 'edit_saved_error';
            }
        }
        $_SESSION['edit_notice'] = $notice;
        header('Location: my-properties.php?lang=' . $locale . '#property-' . (int) $id, true, 303);
        exit;
    }
    // The booking window takes effect without waiting for an edit review.
    $days = Property::bookingWindowDays(formField('booking_window_days'));
    $notice = 'bad_booking_window';
    if ($id && $days !== null) {
        try {
            $notice = $host->updateBookingWindow($id, (int) $user['id'], $days) ? 'booking_window_saved' : 'cannot_edit';
        } catch (PDOException $error) {
            error_log($error->getMessage());
            $notice = 'save_failed';
        }
    }
    $_SESSION['booking_window_notice'] = $notice;
    header('Location: my-properties.php?' . http_build_query($filters + ['lang' => $locale]), true, 303);
    exit;
}

$places = $host->getByOwner($user['id'], status: $status === 'pending' ? 'pending' : null);
// Fetch the latest request once for all the owner's cards.
$latest = $editReady ? $editHistory->latestForOwner((int) $user['id']) : [];
if ($status === 'edits') {
    $places = array_filter($places, fn($place) => ($latest[$place['id']]['status'] ?? '') === 'pending');
}
if ($editReady) {
    cleanEditPhotos($pdo);
}
$pageTitle = $lang['my_properties'];
$hostSection = 'my-properties.php';
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <div class="page-title d-flex align-items-center flex-wrap justify-content-between">
        <h1><?= $pageTitle ?></h1>
        <?php if ($user['can_list_properties']): ?>
            <a class="btn btn-primary" href="add-property.php"><?= $lang['host_add_property'] ?></a>
        <?php endif; ?>
    </div>
    <form class="host-filters d-flex flex-wrap align-items-end" method="get" data-host-filters>
        <input type="hidden" name="lang" value="<?= $locale ?>">
        <select name="status" aria-label="<?= escapeHtml($lang['host_approval_filter']) ?>">
            <option value=""><?= $lang['host_all_properties'] ?></option>
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>><?= $lang['host_awaiting'] ?></option>
            <?php if ($editReady): ?>
                <option value="edits" <?= $status === 'edits' ? 'selected' : '' ?>><?= $lang['edit_filter'] ?></option>
            <?php endif; ?>
        </select>
    </form>
    <?php if (isset($_SESSION['edit_notice'])): ?>
        <?php $notice = $_SESSION['edit_notice']; unset($_SESSION['edit_notice']); ?>
        <p class="alert notice" role="<?= in_array($notice, ['edit_conflict', 'edit_saved_error'], true) ? 'alert' : 'status' ?>"><?= escapeHtml($lang[$notice]) ?></p>
    <?php endif; ?>
    <?php if (isset($_SESSION['listing_saved'])): ?>
        <p class="alert notice" role="status"><?= $lang[$_SESSION['listing_saved'] === 'listing_updated' ? 'listing_updated' : 'submitted'] ?></p>
        <?php unset($_SESSION['listing_saved']); ?>
    <?php endif; ?>
    <?php if (isset($_SESSION['booking_window_notice'])): ?>
        <p class="alert notice" role="<?= $_SESSION['booking_window_notice'] === 'booking_window_saved' ? 'status' : 'alert' ?>"><?= $lang[$_SESSION['booking_window_notice']] ?></p>
        <?php unset($_SESSION['booking_window_notice']); ?>
    <?php endif; ?>
    <?php if (!$places): ?>
        <p class="muted"><?= $lang[match ($status) { 'pending' => 'host_no_pending_properties', 'edits' => 'edit_no_pending', default => 'no_listings' }] ?></p>
    <?php endif; ?>
    <div class="places d-grid">
        <?php foreach ($places as $place): ?>
            <?php
            $propertyId = (int) $place['id'];
            $canEdit = $editReady && $place['approval_status'] === 'approved';
            $request = $canEdit ? ($latest[$propertyId] ?? null) : null;
            ?>
            <article class="card" id="property-<?= (int) $place['id'] ?>">
                <?php if ($place['image_path']): ?>
                    <img src="../<?= escapeHtml($place['image_path']) ?>" alt="" loading="lazy">
                <?php else: ?>
                    <div class="no-photo"><?php icon('host'); ?></div>
                <?php endif; ?>
                <div class="preview-text">
                    <span class="badge status <?= $place['approval_status'] ?>"><?= $lang[$place['approval_status']] ?></span>
                    <?php if ($request): ?>
                        <span class="badge status <?= escapeHtml($request['status']) ?>"><?= $lang['edit_' . $request['status']] ?></span>
                    <?php endif; ?>
                    <?php if (!$place['is_active']): ?>
                        <span class="badge status"><?= $lang['inactive'] ?></span>
                    <?php endif; ?>
                    <h2><?= escapeHtml($place["name_$locale"]) ?></h2>
                    <p class="muted"><?= escapeHtml($place["category_$locale"]) ?> · <?= escapeHtml($place["city_$locale"]) ?> · <?= (int) $place['capacity'] ?> <?= $lang['guests'] ?></p>
                    <?php if ($place['price'] !== null): ?>
                        <strong><?= $lang['from'] ?> <?= displayAmount($place['price']) ?> <?= $lang['currency'] ?></strong>
                    <?php endif; ?>
                    <?php if ($canEdit): ?>
                        <?php require __DIR__ . '/../includes/property-edits/property-request-actions.php'; ?>
                    <?php elseif ($place['approval_status'] === 'approved' && $place['is_active']): ?>
                        <a class="edit-link" href="../property.php?id=<?= (int) $place['id'] ?>&amp;lang=<?= $locale ?>"><?= $lang['host_view_listing'] ?></a>
                    <?php endif; ?>
                    <?php if ($place['approval_status'] === 'rejected'): ?>
                        <p><?= escapeHtml($place['rejection_reason'] ?? '') ?></p>
                    <?php endif; ?>
                    <?php if ($place['approval_status'] === 'pending'): ?>
                        <a class="edit-link" href="add-property.php?edit=<?= (int) $place['id'] ?>"><?= $lang['edit_listing'] ?></a>
                    <?php endif; ?>
                    <form class="booking-window-form d-flex flex-wrap align-items-end" method="post">
                        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                        <input type="hidden" name="property_id" value="<?= (int) $place['id'] ?>">
                        <label class="fw-bold"><?= $lang['booking_window_days'] ?>
                            <input class="form-control" name="booking_window_days" type="number" min="1" max="<?= Property::MAX_BOOKING_WINDOW ?>"
                                   value="<?= (int) $place['booking_window_days'] ?>" required>
                        </label>
                        <button class="btn btn-primary" type="submit"><?= $lang['booking_window_save'] ?></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</main>
</div>
</body>
</html>
