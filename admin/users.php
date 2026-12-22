<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/accounts/User.php';

$users = new User($pdo);
$adminId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int) filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $_SESSION['user_notice'] = $users->changeRole($adminId, $userId, formField('role')) ?? 'user_role_saved';
    header("Location: users.php?lang=$locale", true, 303);
    exit;
}

$notice = $_SESSION['user_notice'] ?? null;
unset($_SESSION['user_notice']);
$rows = $users->getAll();
$roles = ['admin', 'user'];
$adminEditsPage = true;
$pageTitle = $lang['admin_user_title'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <h1><?= $pageTitle ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>
    <?php if ($notice): ?>
        <p class="alert notice" role="<?= $notice === 'user_role_saved' ? 'status' : 'alert' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>

    <div class="admin-table">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= $lang['admin_user_number'] ?></th>
                    <th scope="col"><?= $lang['admin_user_name'] ?></th>
                    <th scope="col"><?= $lang['admin_user_email'] ?></th>
                    <th scope="col"><?= $lang['admin_user_phone'] ?></th>
                    <th scope="col"><?= $lang['admin_user_reservations'] ?></th>
                    <th scope="col"><?= $lang['admin_user_joined'] ?></th>
                    <th scope="col"><?= $lang['admin_user_role'] ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php $id = (int) $row['id']; ?>
                    <tr>
                        <td data-label="<?= escapeHtml($lang['admin_user_number']) ?>"><bdi>#<?= $id ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_user_name']) ?>"><bdi><?= escapeHtml($row['name']) ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_user_email']) ?>"><bdi><?= escapeHtml($row['email']) ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_user_phone']) ?>" class="admin-nowrap"><bdi dir="ltr"><?= escapeHtml($row['phone'] ?: '—') ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_user_reservations']) ?>"><?= (int) $row['reservation_count'] ?></td>
                        <td data-label="<?= escapeHtml($lang['admin_user_joined']) ?>" class="admin-nowrap"><bdi><?= escapeHtml(substr((string) $row['created_at'], 0, 10)) ?></bdi></td>
                        <td data-label="<?= escapeHtml($lang['admin_user_role']) ?>">
                            <?php if ($id === $adminId): ?>
                                <div>
                                    <?= $lang['admin_user_role_' . $row['role']] ?>
                                    <span class="muted"><?= $lang['admin_user_self'] ?></span>
                                </div>
                            <?php else: ?>
                                <form method="post" action="users.php?lang=<?= $locale ?>"
                                      data-confirm="<?= escapeHtml(sprintf($lang['admin_user_confirm_role'], $row['name'])) ?>"
                                      onsubmit="return confirm(this.dataset.confirm)">
                                    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                    <input type="hidden" name="user_id" value="<?= $id ?>">
                                    <select class="form-select" name="role"
                                            aria-label="<?= escapeHtml(sprintf($lang['admin_user_role_of'], $row['name'])) ?>">
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?= $role ?>" <?= $row['role'] === $role ? 'selected' : '' ?>><?= $lang['admin_user_role_' . $role] ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-primary"><?= $lang['admin_user_save'] ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
