<?php
$hostDestination = 'host-properties';
require_once __DIR__ . '/../includes/host.php';

$status = ($_GET['status'] ?? '') === 'pending' ? 'pending' : null;
$filters = ['status' => $status];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'property_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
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

$places = $host->getByOwner($user['id'], status: $status);
$pageTitle = $lang['my_properties'];
$hostSection = 'my-properties.php';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <div class="page-title">
        <h1><?= $pageTitle ?></h1>
        <?php if ($user['can_list_properties']): ?>
            <a class="primary" href="add-property.php"><?= $lang['host_add_property'] ?></a>
        <?php endif; ?>
    </div>
    <form class="host-filters" method="get" data-host-filters>
        <input type="hidden" name="lang" value="<?= $locale ?>">
        <select name="status" aria-label="<?= escapeHtml($lang['host_approval_filter']) ?>">
            <option value=""><?= $lang['host_all_properties'] ?></option>
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>><?= $lang['host_awaiting'] ?></option>
        </select>
    </form>
    <?php if (isset($_SESSION['listing_saved'])): ?>
        <p class="notice" role="status"><?= $lang[$_SESSION['listing_saved'] === 'listing_updated' ? 'listing_updated' : 'submitted'] ?></p>
        <?php unset($_SESSION['listing_saved']); ?>
    <?php endif; ?>
    <?php if (isset($_SESSION['booking_window_notice'])): ?>
        <p class="notice" role="<?= $_SESSION['booking_window_notice'] === 'booking_window_saved' ? 'status' : 'alert' ?>"><?= $lang[$_SESSION['booking_window_notice']] ?></p>
        <?php unset($_SESSION['booking_window_notice']); ?>
    <?php endif; ?>
    <?php if (!$places): ?>
        <p class="muted"><?= $lang[$status === 'pending' ? 'host_no_pending_properties' : 'no_listings'] ?></p>
    <?php endif; ?>
    <div class="places">
        <?php foreach ($places as $place): ?>
            <article id="property-<?= (int) $place['id'] ?>">
                <?php if ($place['image_path']): ?>
                    <img src="../<?= escapeHtml($place['image_path']) ?>" alt="" loading="lazy">
                <?php else: ?>
                    <div class="no-photo"><?php icon('host'); ?></div>
                <?php endif; ?>
                <div class="preview-text">
                    <span class="status <?= $place['approval_status'] ?>"><?= $lang[$place['approval_status']] ?></span>
                    <?php if (!$place['is_active']): ?>
                        <span class="status"><?= $lang['inactive'] ?></span>
                    <?php endif; ?>
                    <h2><?= escapeHtml($place["name_$locale"]) ?></h2>
                    <p class="muted"><?= escapeHtml($place["category_$locale"]) ?> · <?= escapeHtml($place["city_$locale"]) ?> · <?= (int) $place['capacity'] ?> <?= $lang['guests'] ?></p>
                    <?php if ($place['price'] !== null): ?>
                        <strong><?= $lang['from'] ?> <?= escapeHtml($place['price']) ?> <?= $lang['currency'] ?></strong>
                    <?php endif; ?>
                    <?php if ($place['approval_status'] === 'approved' && $place['is_active']): ?>
                        <a class="edit-link" href="../property.php?id=<?= (int) $place['id'] ?>&amp;lang=<?= $locale ?>"><?= $lang['host_view_listing'] ?></a>
                    <?php endif; ?>
                    <?php if ($place['approval_status'] === 'rejected'): ?>
                        <p><?= escapeHtml($place['rejection_reason'] ?? '') ?></p>
                    <?php endif; ?>
                    <?php if ($place['approval_status'] === 'pending'): ?>
                        <a class="edit-link" href="add-property.php?edit=<?= (int) $place['id'] ?>"><?= $lang['edit_listing'] ?></a>
                    <?php endif; ?>
                    <form class="booking-window-form" method="post">
                        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                        <input type="hidden" name="property_id" value="<?= (int) $place['id'] ?>">
                        <label><?= $lang['booking_window_days'] ?>
                            <input name="booking_window_days" type="number" min="1" max="<?= Property::MAX_BOOKING_WINDOW ?>"
                                   value="<?= (int) $place['booking_window_days'] ?>" required>
                        </label>
                        <button class="primary" type="submit"><?= $lang['booking_window_save'] ?></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</main>
</div>
</body>
</html>
