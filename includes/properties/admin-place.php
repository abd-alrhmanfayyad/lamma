<?php
/**
 * @var array $lang
 * @var string $locale
 */

// The photo and the main details of one place, for the admin cards and for the page of the place.
if (!isset($listed)) {
    http_response_code(404);
    exit;
}
?>
<?php if ($listed['image_path']): ?>
    <img src="../<?= escapeHtml($listed['image_path']) ?>" alt="" loading="lazy">
<?php else: ?>
    <div class="no-photo"><?php icon('host'); ?></div>
<?php endif; ?>
<div>
    <h2><bdi><?= escapeHtml($listed["name_$locale"]) ?></bdi></h2>
    <p class="muted"><bdi>#<?= (int) $listed['id'] ?></bdi> · <bdi><?= escapeHtml($listed["city_$locale"]) ?></bdi></p>
    <p><?= $lang['listing_owner'] ?>: <bdi><?= escapeHtml($listed['owner_name'] ?? $lang['no_owner']) ?></bdi></p>
    <?php if ($listed['approval_status'] !== 'approved'): ?>
        <span class="badge status <?= $listed['approval_status'] ?>"><?= $lang[$listed['approval_status']] ?></span>
    <?php endif; ?>
    <?php if (!$listed['is_active']): ?>
        <span class="badge status"><?= $lang['inactive'] ?></span>
    <?php endif; ?>
    <?php if (isset($closureCount)): ?>
        <p><?= $lang['admin_calendar_upcoming'] ?>: <bdi><?= (int) $closureCount ?></bdi></p>
    <?php endif; ?>
</div>
