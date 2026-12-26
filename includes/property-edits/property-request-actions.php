<?php
/**
 * @var int $propertyId
 * @var string $locale
 * @var array $lang
 * @var array|null $request
 * @var array $place
 */

if (empty($canEdit)) {
    http_response_code(404);
    exit;
}
// Pending requests can be resumed or withdrawn. Rejected ones can be retried.
$pending = ($request['status'] ?? '') === 'pending';
$rejected = ($request['status'] ?? '') === 'rejected';
$query = 'id=' . $propertyId . '&lang=' . $locale;
?>
<?php if ($rejected): ?>
    <p class="edit-reason"><strong><?= $lang['edit_reason'] ?></strong> <bdi><?= escapeHtml($request['reason']) ?></bdi></p>
<?php endif; ?>
<div class="request-actions d-flex flex-wrap align-items-center">
    <a href="edit-property.php?<?= escapeHtml($query . ($pending ? '&request=' . $request['id'] : '')) ?>">
        <?= $lang[$pending ? 'edit_request' : 'edit_start'] ?>
    </a>
    <?php if ($rejected): ?>
        <a href="edit-property.php?<?= escapeHtml($query . '&retry=' . $request['id']) ?>"><?= $lang['edit_retry'] ?></a>
    <?php endif; ?>
    <a href="property-history.php?<?= escapeHtml($query) ?>"><?= $lang['edit_history'] ?></a>
    <?php if ($place['is_active']): ?>
        <a href="../property.php?<?= escapeHtml($query) ?>"><?= $lang['host_view_listing'] ?></a>
    <?php endif; ?>
</div>
<?php if ($pending): ?>
    <details class="request-withdraw">
        <summary class="btn btn-danger"><?= $lang['edit_withdraw'] ?></summary>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="withdraw">
            <input type="hidden" name="property_id" value="<?= $propertyId ?>">
            <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
<?php /* Include the version so a stale form cannot withdraw a newer edit. */ ?>
            <input type="hidden" name="version" value="<?= (int) $request['current_version'] ?>">
            <p><?= $lang['edit_confirm'] ?></p>
            <button class="btn btn-danger" type="submit"><?= $lang['edit_confirm_button'] ?></button>
        </form>
    </details>
<?php endif; ?>
