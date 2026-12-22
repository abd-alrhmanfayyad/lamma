<?php
/**
 * @var string $base
 * @var string $locale
 * @var array $notificationText
 */

// The bell links directly to the inbox until the preview is ready.
$notificationUrl = $base . 'notifications.php?lang=' . $locale;
?>
<div class="notification-bell" data-notification-bell data-base="<?= escapeHtml($base) ?>"
     data-csrf="<?= escapeHtml($_SESSION['csrf']) ?>"
     data-text="<?= escapeHtml(json_encode($notificationText, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
    <a class="notification-trigger" data-bell-link href="<?= escapeHtml($notificationUrl) ?>" aria-label="<?= $notificationText['title'] ?>">
        <?php icon('bell'); ?>
    </a>
    <button type="button" class="notification-trigger" data-bell-button aria-label="<?= $notificationText['title'] ?>"
            aria-expanded="false" aria-controls="notification-preview" aria-haspopup="dialog" hidden>
        <?php icon('bell'); ?>
        <span class="notification-badge" data-unread-count aria-hidden="true" hidden></span>
    </button>
    <dialog class="notification-preview" id="notification-preview" aria-labelledby="notification-preview-title" data-notification-view="preview">
        <div class="notification-heading d-flex align-items-center justify-content-between">
            <h2 id="notification-preview-title"><?= $notificationText['title'] ?></h2>
            <button type="button" class="notification-close" data-bell-close aria-label="<?= $notificationText['close'] ?>" autofocus>
                <?php icon('close'); ?>
            </button>
        </div>
        <div class="notification-toolbar d-flex align-items-center justify-content-between">
            <div class="notification-states d-flex flex-wrap gap-1" role="group" aria-label="<?= $notificationText['filters'] ?>">
                <button type="button" data-state="all" aria-pressed="true"><?= $notificationText['all'] ?></button>
                <button type="button" data-state="unread" aria-pressed="false"><?= $notificationText['unread'] ?></button>
            </div>
            <button type="button" class="notification-action" data-mark-all disabled
                    aria-label="<?= escapeHtml($notificationText['markAll']) ?>"><?php icon('check-double'); ?></button>
        </div>
        <div class="notification-preview-body">
            <p class="notification-status" data-view-status aria-live="polite"></p>
            <button type="button" class="notification-action notification-retry" data-retry hidden><?= $notificationText['retry'] ?></button>
            <div data-notification-list></div>
        </div>
        <a class="notification-view-all" href="<?= escapeHtml($notificationUrl) ?>"><?= $notificationText['viewAll'] ?></a>
    </dialog>
</div>
