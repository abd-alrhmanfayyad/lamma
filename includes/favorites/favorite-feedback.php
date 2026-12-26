<?php
/**
 * @var array|null $accountUser
 * @var array $lang
 */

if (!isset($favoritePage)) {
    http_response_code(404);
    exit;
}
$favoriteNotice = $_SESSION['favorite_notice'] ?? null;
// A refresh should not show the same notice twice.
unset($_SESSION['favorite_notice']);
?>
<div class="favorite-feedback" data-favorite-feedback
     <?php if ($accountUser): ?>data-sync-token="<?= escapeHtml($_SESSION['csrf']) ?>"<?php endif; ?>
     data-added="<?= escapeHtml($lang['favorite_added']) ?>"
     data-removed="<?= escapeHtml($lang['favorite_removed']) ?>"
     data-failed="<?= escapeHtml($lang['favorite_failed']) ?>"
     data-unavailable="<?= escapeHtml($lang['favorite_unavailable']) ?>"
     data-expired="<?= escapeHtml($lang['expired']) ?>">
    <p role="status"><?= $favoriteNotice ? escapeHtml($lang[$favoriteNotice]) : '' ?></p>
    <button type="button" class="btn btn-primary" data-favorite-undo hidden><?= escapeHtml($lang['favorite_undo']) ?></button>
</div>
