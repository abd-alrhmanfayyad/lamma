<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';

$properties = new AdminProperty($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $propertyId = (int) filter_input(INPUT_POST, 'property_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    // The form sends the wanted value, so sending it twice is harmless.
    $active = formField('active');
    $noticeKey = 'admin_property_not_saved';
    if ($propertyId && in_array($active, ['1', '0'], true)) {
        $noticeKey = $properties->setActive($propertyId, $active === '1')
            ?? ($active === '1' ? 'admin_property_activated' : 'admin_property_deactivated');
    }
    $_SESSION['admin_property_notice'] = $noticeKey;
    header("Location: property-list.php?lang=$locale", true, 303);
    exit;
}

$notice = $_SESSION['admin_property_notice'] ?? null;
unset($_SESSION['admin_property_notice']);
$rows = $properties->getAll();
$adminPage = true;
$pageTitle = $lang['admin_property_title'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <h1><?= $pageTitle ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>
    <?php if ($notice): ?>
        <p class="alert notice" role="<?= in_array($notice, ['admin_property_not_saved', 'admin_property_owner_blocked'], true) ? 'alert' : 'status' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>
    <p><a class="btn btn-primary" href="property-form.php?lang=<?= $locale ?>"><?= $lang['admin_property_add'] ?></a></p>

    <div class="admin-table">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= $lang['admin_property_number'] ?></th>
                    <th scope="col"><?= $lang['admin_property_name'] ?></th>
                    <th scope="col"><?= $lang['admin_property_owner'] ?></th>
                    <th scope="col"><?= $lang['admin_property_category'] ?></th>
                    <th scope="col"><?= $lang['admin_property_city'] ?></th>
                    <th scope="col"><?= $lang['admin_property_price'] ?></th>
                    <th scope="col"><?= $lang['admin_property_status'] ?></th>
                    <th scope="col"><?= $lang['admin_property_actions'] ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $id = (int) $row['id'];
                    $name = $row["name_$locale"];
                    ?>
                    <tr>
                        <td data-label="<?= escapeHtml($lang['admin_property_number']) ?>"><bdi>#<?= $id ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_property_name']) ?>"><bdi><?= escapeHtml($name) ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_property_owner']) ?>"><bdi><?= escapeHtml($row['owner_name'] ?? $lang['no_owner']) ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_property_category']) ?>"><?= escapeHtml($row["category_$locale"]) ?></td>
                        <td data-label="<?= escapeHtml($lang['admin_property_city']) ?>"><bdi><?= escapeHtml($row["city_$locale"]) ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_property_price']) ?>" class="admin-nowrap">
                            <?php if ($row['price'] !== null): ?>
                                <?= $lang['from'] ?> <bdi><?= displayAmount($row['price']) ?></bdi> <?= $lang['currency'] ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td data-label="<?= escapeHtml($lang['admin_property_status']) ?>">
                            <span class="badge status <?= $row['approval_status'] ?>"><?= $lang[$row['approval_status']] ?></span>
                            <?php if (!$row['is_active']): ?>
                                <span class="badge status"><?= $lang['inactive'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?= escapeHtml($lang['admin_property_actions']) ?>">
                            <div>
                                <a class="edit-link" href="property-form.php?id=<?= $id ?>&amp;lang=<?= $locale ?>"
                                   aria-label="<?= escapeHtml($lang['admin_property_edit'] . ' ' . $name) ?>"><?= $lang['admin_property_edit'] ?></a>
                                <?php if ($row['approval_status'] === 'pending'): ?>
                                    <a class="edit-link" href="review-property.php?id=<?= $id ?>&amp;lang=<?= $locale ?>"
                                       aria-label="<?= escapeHtml($lang['open_review'] . ' ' . $name) ?>"><?= $lang['open_review'] ?></a>
                                <?php endif; ?>
                                <form method="post" action="property-list.php?lang=<?= $locale ?>"
                                    <?php if ($row['is_active']): ?>
                                      data-confirm="<?= escapeHtml(sprintf($lang['admin_property_confirm_deactivate'], $name)) ?>"
                                      onsubmit="return confirm(this.dataset.confirm)"
                                    <?php endif; ?>>
                                    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                    <input type="hidden" name="property_id" value="<?= $id ?>">
                                    <input type="hidden" name="active" value="<?= $row['is_active'] ? '0' : '1' ?>">
                                    <?php $action = $lang[$row['is_active'] ? 'admin_property_deactivate' : 'admin_property_activate']; ?>
                                    <button class="btn <?= $row['is_active'] ? 'btn-neutral' : 'btn-primary' ?>" aria-label="<?= escapeHtml($action . ' ' . $name) ?>"><?= $action ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
