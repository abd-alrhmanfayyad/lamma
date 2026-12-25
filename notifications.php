<?php
/** @var string $locale */

require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/classes/notifications/NotificationInbox.php';

header('Cache-Control: private, no-store');
if (!$accountUser) {
    header('Location: login.php?next=notifications&lang=' . $locale, true, 303);
    exit;
}
$notificationText = require __DIR__ . "/languages/notifications_$locale.php";
$pageTitle = $notificationText['title'];
$isHome = false;
// The inbox and the header bell share the same notification feed.
require __DIR__ . '/includes/layout/header.php';
?>
<main class="container notifications-page" data-notification-view="page">
    <div class="notification-heading d-flex align-items-center justify-content-between">
        <h1><?= escapeHtml($pageTitle) ?></h1>
        <button type="button" class="notification-action" data-mark-all disabled
                aria-label="<?= escapeHtml($notificationText['markAll']) ?>"><?php icon('check-double'); ?></button>
    </div>
    <div class="notification-toolbar d-flex align-items-center justify-content-between">
        <div class="notification-states d-flex flex-wrap gap-1" role="group" aria-label="<?= $notificationText['filters'] ?>">
            <button type="button" data-state="all" aria-pressed="true"><?= $notificationText['all'] ?></button>
            <button type="button" data-state="unread" aria-pressed="false"><?= $notificationText['unread'] ?></button>
        </div>
        <label class="notification-category d-flex align-items-center gap-2">
            <?= $notificationText['category'] ?>
            <select data-group>
                <?php foreach (['all', ...array_keys(NotificationInbox::GROUPS)] as $group): ?>
                    <option value="<?= $group ?>"><?= $notificationText[$group] ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <noscript><p class="notification-status"><?= $notificationText['noscript'] ?></p></noscript>
    <p class="notification-status" data-view-status aria-live="polite"></p>
    <button type="button" class="notification-action notification-retry" data-retry hidden><?= $notificationText['retry'] ?></button>
    <div data-notification-list></div>
    <button type="button" class="notification-more" data-more hidden><?= $notificationText['more'] ?></button>
</main>
</body>
</html>
