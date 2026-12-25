<?php
/**
 * @var array $user
 * @var string $locale
 */

require_once __DIR__ . '/../includes/property-edits/edit-setup.php';
require_once __DIR__ . '/../classes/properties/Category.php';

$positive = ['options' => ['min_range' => 1]];
$propertyId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, $positive);
$requestId = filter_input(INPUT_GET, 'request', FILTER_VALIDATE_INT, $positive);
$version = filter_input(INPUT_GET, 'version', FILTER_VALIDATE_INT, $positive);
$ownerId = (int) $user['id'];
$published = $propertyId ? $edits->getPublishedForOwner($propertyId, $ownerId) : null;
if (!$published || $requestId === false || $version === false || ($version && !$requestId)) {
    http_response_code(404);
    showPageError($lang['cannot_edit']);
}

$history = $editHistory->getHistoryForOwner($propertyId, $ownerId);
$selected = $requestId ?? $history[0]['id'] ?? null;
// A link to an older revision should still show what was submitted then.
$detail = $selected ? $editHistory->getForOwner($selected, $ownerId, $version) : null;
if ($selected && (!$detail || (int) $detail['property_id'] !== $propertyId)) {
    http_response_code(404);
    showPageError($lang['cannot_edit']);
}
$filters = ['id' => $propertyId, 'request' => $requestId, 'version' => $version];
$query = 'id=' . $propertyId . '&lang=' . $locale;
$pageTitle = $lang['edit_history'];
$hostSection = 'my-properties.php';
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page request-history">
    <a class="back d-inline-flex align-items-center" href="my-properties.php?lang=<?= $locale ?>#property-<?= $propertyId ?>"><?= $lang['my_properties'] ?></a>
    <h1><?= $pageTitle ?></h1>
    <p class="muted"><bdi><?= escapeHtml($published['place']['name_' . $locale]) ?></bdi></p>
    <?php if (!$history): ?>
        <p><?= $lang['edit_empty'] ?></p>
        <a class="edit-link" href="edit-property.php?<?= escapeHtml($query) ?>"><?= $lang['edit_start'] ?></a>
    <?php else: ?>
        <div class="request-grid d-grid align-items-start">
            <nav class="d-grid gap-2" aria-label="<?= $pageTitle ?>">
                <?php foreach ($history as $row): ?>
                    <a class="card" href="?<?= escapeHtml($query . '&request=' . $row['id']) ?>#changes"
                       <?= (int) $row['id'] === (int) $selected ? 'aria-current="page"' : '' ?>>
                        <strong><?= sprintf($lang['edit_number'], $row['id']) ?></strong>
                        <span class="badge status <?= escapeHtml($row['status']) ?>"><?= $lang['edit_' . $row['status']] ?></span>
                        <small class="w-100"><bdi><?= escapeHtml($row['created_at']) ?></bdi></small>
                    </a>
                <?php endforeach; ?>
            </nav>
            <section class="card" id="changes">
                <h2><?= sprintf($lang['edit_number'], $detail['id']) ?></h2>
                <span class="badge status <?= escapeHtml($detail['status']) ?>"><?= $lang['edit_' . $detail['status']] ?></span>
                <p class="muted"><?= $lang['edit_sent_at'] ?> <bdi><?= escapeHtml($detail['created_at']) ?></bdi></p>
                <?php if ($detail['decision']): ?>
                    <p><?= $lang['edit_closed_at'] ?> <bdi><?= escapeHtml($detail['decided_at']) ?></bdi>
                        · <?= sprintf($lang['edit_version_label'], $detail['decision_version']) ?></p>
                    <?php if ($detail['reason'] !== null): ?>
                        <p class="edit-reason"><strong><?= $lang['edit_reason'] ?></strong> <bdi><?= escapeHtml($detail['reason']) ?></bdi></p>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($detail['status'] === 'pending'): ?>
                    <a class="edit-link" href="edit-property.php?<?= escapeHtml($query . '&request=' . $selected) ?>"><?= $lang['edit_request'] ?></a>
                <?php elseif ($detail['status'] === 'rejected' && (int) $selected === (int) $history[0]['id']): ?>
                    <a class="edit-link" href="edit-property.php?<?= escapeHtml($query . '&retry=' . $selected) ?>"><?= $lang['edit_retry'] ?></a>
                <?php endif; ?>
                <div class="request-versions d-flex flex-wrap align-items-center">
                    <?php for ($v = (int) $detail['current_version']; $v >= 1; $v--): ?>
                        <a href="?<?= escapeHtml($query . '&request=' . $selected . '&version=' . $v) ?>#changes"
                           <?= $v === (int) $detail['version'] ? 'aria-current="page"' : '' ?>>
                            <?= sprintf($lang['edit_version_label'], $v) ?>
                        </a>
                    <?php endfor; ?>
                </div>
                <small><?= $lang['edit_updated_at'] ?> <bdi><?= escapeHtml($detail['revised_at']) ?></bdi></small>
                <?php require __DIR__ . '/../includes/property-edits/property-request-changes.php'; ?>
            </section>
        </div>
    <?php endif; ?>
</main>
</div>
</body>
</html>
