<?php
/**
 * @var PDO $pdo
 * @var string $locale
 */

require_once __DIR__ . '/../includes/setup/admin.php';

header('Cache-Control: private, no-store');
if (!$editHistory->isReady()) {
    http_response_code(503);
    showPageError($lang['admin_edits_unavailable']);
}

$positive = ['options' => ['min_range' => 1]];
$requestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, $positive);
$adminId = (int) $user['id'];
$detail = $requestId ? $editHistory->getForAdmin($requestId, $adminId) : null;
if (!$detail) {
    http_response_code(404);
    showPageError($lang['admin_edit_missing']);
}

$propertyId = (int) $detail['property_id'];
$ownerId = (int) $detail['owner_id'];
$status = $detail['status'];
$version = (int) $detail['current_version'];
$published = $edits->getPublishedForOwner($propertyId, $ownerId);
// Check whether the comparison still starts from the live listing.
$baseMatches = $published !== null && PropertyEditSnapshot::matches($published, $detail['base_snapshot']);
$reason = '';
$error = null;
$baseChanged = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $decision = formField('decision');
    $submittedVersion = filter_input(INPUT_POST, 'version', FILTER_VALIDATE_INT, $positive);
    if ($status !== 'pending') {
        $error = 'review_closed';
    } elseif ($submittedVersion !== $version || !$baseMatches) {
        $error = 'review_changed';
        $baseChanged = !$baseMatches;
    } elseif ($decision === 'approved' && formField('confirm_publish') !== '1') {
        $error = 'confirm_publish_required';
    } elseif (!in_array($decision, ['approved', 'rejected'], true)) {
        $error = 'invalid_decision';
    } else {
        require_once __DIR__ . '/../includes/property-edits/edit-photo-storage.php';
        try {
            if ($decision === 'approved') {
                $error = $edits->approve($propertyId, $requestId, $adminId, $version);
            } else {
                $reason = trim(formField('reason'));
                $error = $edits->reject($propertyId, $requestId, $adminId, $version, $reason);
            }
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $error = 'publish_failed';
        }

        if ($error === null) {
            cleanEditPhotos($pdo);
            $_SESSION['edit_review_notice'] = 'admin_edit_' . $decision . '_notice';
            header('Location: properties.php?tab=edits&lang=' . $locale, true, 303);
            exit;
        }
    }

    if ($error === 'admin_only') {
        http_response_code(403);
        showPageError($lang['admin_only']);
    }
    if (in_array($error, ['review_changed', 'review_closed'], true)) {
        // Show the latest state after a concurrent revision, withdrawal or decision.
        $detail = $editHistory->getForAdmin($requestId, $adminId);
        if (!$detail) {
            http_response_code(409);
            showPageError($lang['admin_edit_missing']);
        }
        $status = $detail['status'];
        $version = (int) $detail['current_version'];
        $published = $edits->getPublishedForOwner($propertyId, $ownerId);
        $baseMatches = $published !== null && PropertyEditSnapshot::matches($published, $detail['base_snapshot']);
        $reason = '';
        if ($status !== 'pending') {
            $error = 'review_closed';
        }
    }

    http_response_code(match ($error) {
        'review_changed', 'review_closed', 'capacity_conflict', 'photos_unavailable', 'history_not_ready' => 409,
        'publish_failed' => 500,
        default => 422,
    });
}

if ($status === 'pending' && (!$baseMatches || $baseChanged)) {
    $error = 'review_changed';
    $baseChanged = true;
}

$errorKey = match ($error) {
    null => null,
    'review_changed' => $baseChanged ? 'admin_edit_base_changed' : 'admin_edit_revision_changed',
    'review_closed' => 'admin_edit_closed',
    'invalid_decision' => 'admin_edit_invalid_decision',
    default => isset($lang[$error]) ? $error : 'publish_failed',
};
$errorField = match ($error) {
    'invalid_reason' => 'reason',
    'confirm_publish_required' => 'confirm_publish',
    default => '',
};

$baseline = $status === 'pending' ? $published : null;
$before = $baseline ?? $detail['base_snapshot'];
$after = $detail['snapshot'];
$beforeLabel = $lang[$baseline !== null ? 'admin_edit_current' : 'admin_edit_at_submission'];
$afterLabel = $lang['admin_edit_proposed'];
$allowDecision = $status === 'pending' && $baseMatches && !$baseChanged;
$filters = ['id' => $requestId];
$adminEditsPage = true;
$usesMap = true;
$pageTitle = $lang['admin_open_edit'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review admin-edit-review">
    <a class="back d-inline-flex align-items-center" href="properties.php?tab=edits&amp;lang=<?= $locale ?>"><?= $lang['admin_review_edits'] ?></a>
    <h1><bdi><?= escapeHtml($before['place']["name_$locale"]) ?></bdi></h1>
    <p class="muted">
        <?= $lang['listing_owner'] ?> <bdi><?= escapeHtml($detail['owner_name']) ?></bdi>
        · <?= sprintf($lang['admin_edit_number'], $requestId) ?>
        · <?= sprintf($lang['admin_edit_version'], $version) ?>
        · <bdi><?= escapeHtml($detail['revised_at']) ?></bdi>
    </p>
    <span class="badge status <?= escapeHtml($status) ?>"><?= $lang['admin_edit_status_' . $status] ?></span>
    <?php if ($detail['decided_at'] !== null): ?>
        <small><?= $lang['admin_edit_closed_at'] ?> <bdi><?= escapeHtml($detail['decided_at']) ?></bdi></small>
    <?php endif; ?>
    <?php if ($detail['reason'] !== null): ?>
        <p class="admin-edit-reason">
            <strong><?= $lang['rejection_reason'] ?></strong>
            <bdi><?= escapeHtml($detail['reason']) ?></bdi>
        </p>
    <?php endif; ?>
    <?php if ($errorKey !== null): ?>
        <p class="alert notice" role="alert" data-error-code="<?= escapeHtml($error) ?>"
           data-error-field="<?= $errorField ?>"><?= $lang[$errorKey] ?></p>
    <?php endif; ?>
    <div class="<?= $allowDecision ? 'review-layout d-grid align-items-start' : 'admin-edit-comparison' ?>">
        <div class="review-details">
            <label class="admin-changes-only d-flex align-items-center gap-2">
                <input type="checkbox" checked>
                <?= $lang['admin_changes_only'] ?>
            </label>
            <?php require __DIR__ . '/../includes/property-edits/admin-edit-comparison.php'; ?>
            <?php require __DIR__ . '/../includes/property-edits/admin-edit-photos.php'; ?>
        </div>
        <?php if ($allowDecision): ?>
            <aside class="review-actions card" aria-labelledby="review-action-title">
                <h2 id="review-action-title"><?= $lang['review_decision'] ?></h2>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                    <input type="hidden" name="version" value="<?= $version ?>">
                    <label class="admin-edit-confirm">
                        <input type="checkbox" name="confirm_publish" value="1" required>
                        <span><?= $lang['admin_edit_confirm_publish'] ?></span>
                    </label>
                    <button class="btn btn-primary" name="decision" value="approved" type="submit"><?= $lang['admin_edit_approve'] ?></button>
                </form>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                    <input type="hidden" name="version" value="<?= $version ?>">
                    <label for="reason"><?= $lang['rejection_reason'] ?></label>
                    <textarea class="form-control" id="reason" name="reason" rows="4" maxlength="500" dir="auto" required><?= escapeHtml($reason) ?></textarea>
                    <button class="review-reject" name="decision" value="rejected" type="submit"><?= $lang['admin_edit_reject'] ?></button>
                </form>
            </aside>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
