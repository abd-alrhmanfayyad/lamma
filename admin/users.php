<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/accounts/User.php';
require_once __DIR__ . '/../classes/admin/AdminUser.php';
require_once __DIR__ . '/../classes/payments/SandboxCheckout.php';

$lang = array_merge($lang, require __DIR__ . "/../languages/reservations_$locale.php");
$users = new User($pdo);
$adminUsers = new AdminUser($pdo);
$checkouts = new SandboxCheckout($pdo, new StripeSandbox());
$adminId = (int) $user['id'];
$clock = Property::bookingClock();

$search = trim((string) filter_input(INPUT_GET, 'search'));
// The database refuses broken text, so treat it as no search.
if (!mb_check_encoding($search, 'UTF-8')) {
    $search = '';
}
$found = $adminUsers->count($search);
$pageCount = max(1, (int) ceil($found / AdminUser::PAGE_SIZE));
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$page = min($page, $pageCount);

// The search and the page stay in every link, form and redirect.
$filters = [];
if ($search !== '') {
    $filters['search'] = $search;
}
if ($page > 1) {
    $filters['page'] = $page;
}
$listUrl = 'users.php?' . http_build_query($filters + ['lang' => $locale]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int) filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $notice = 'user_not_saved';
    switch (formField('action')) {
        case 'role':
            $notice = $users->changeRole($adminId, $userId, formField('role')) ?? 'user_role_saved';
            break;
        case 'block':
            $notice = $adminUsers->block($adminId, $userId, $clock) ?? 'user_blocked';
            // The block is saved now, so a slow answer from Stripe cannot hold it back.
            if ($notice === 'user_blocked') {
                $checkouts->settleBlocked($userId);
            }
            break;
        case 'unblock':
            $notice = $adminUsers->unblock($userId) ?? 'user_unblocked';
            break;
        case 'check_payments':
            $notice = $checkouts->settleBlocked($userId) === 0 ? 'user_payments_checked' : 'user_payments_waiting';
            break;
    }
    $_SESSION['user_notice'] = $notice;
    header('Location: ' . $listUrl, true, 303);
    exit;
}

$notice = $_SESSION['user_notice'] ?? null;
unset($_SESSION['user_notice']);
$isGoodNews = in_array($notice, ['user_role_saved', 'user_blocked', 'user_unblocked', 'user_payments_checked'], true);
$rows = $adminUsers->getPage($search, $page, $clock);
$waiting = $checkouts->blockedWaiting();
$roles = ['admin', 'user'];
$adminPage = true;
$pageTitle = $lang['admin_user_title'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <h1><?= $pageTitle ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>
    <?php if ($notice): ?>
        <p class="alert notice" role="<?= $isGoodNews ? 'status' : 'alert' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>
    <?php /* This comes from the database, so it stays until the result of every payment is known. */ ?>
    <?php foreach ($waiting as $guest): ?>
        <div class="alert notice admin-payment-check" role="alert">
            <p><?= sprintf($lang['admin_user_payments_warning'], '<bdi>' . escapeHtml($guest['name']) . '</bdi>', '<bdi>#' . str_replace(', ', '</bdi>, <bdi>#', $guest['bookings']) . '</bdi>') ?></p>
            <form method="post" action="<?= escapeHtml($listUrl) ?>">
                <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="check_payments">
                <input type="hidden" name="user_id" value="<?= (int) $guest['id'] ?>">
                <button class="btn btn-primary"
                        aria-label="<?= escapeHtml($lang['admin_user_check_payments'] . ': ' . $guest['name']) ?>"><?= $lang['admin_user_check_payments'] ?></button>
            </form>
        </div>
    <?php endforeach; ?>

    <section class="card admin-form">
        <form method="get" action="users.php" role="search">
            <input type="hidden" name="lang" value="<?= $locale ?>">
            <label><?= $lang['admin_user_search'] ?>
                <input class="form-control" type="search" name="search" value="<?= escapeHtml($search) ?>" dir="auto" aria-describedby="search-hint">
            </label>
            <button class="btn btn-primary"><?= $lang['search'] ?></button>
        </form>
        <small id="search-hint"><?= $lang['admin_user_search_hint'] ?></small>
    </section>

    <div id="results">
        <p class="d-flex flex-wrap align-items-center gap-3">
            <?php if ($found): ?>
                <span><?= $lang['admin_user_count'] ?>: <bdi><?= $found ?></bdi></span>
            <?php else: ?>
                <span><?= sprintf($lang['admin_user_no_match'], '<bdi>' . escapeHtml($search) . '</bdi>') ?></span>
            <?php endif; ?>
            <?php if ($search !== ''): ?>
                <a class="back d-inline-flex align-items-center" href="users.php?lang=<?= $locale ?>"><?= $lang['admin_calendar_clear'] ?></a>
            <?php endif; ?>
        </p>
        <?php if ($rows): ?>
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
                            <th scope="col"><?= $lang['admin_user_actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $id = (int) $row['id'];
                            $isBlocked = $row['blocked_at'] !== null;
                            ?>
                            <tr>
                                <td data-label="<?= escapeHtml($lang['admin_user_number']) ?>"><bdi>#<?= $id ?></bdi></td>
                                <td data-label="<?= escapeHtml($lang['admin_user_name']) ?>">
                                    <bdi><?= escapeHtml($row['name']) ?></bdi>
                                    <?php if ($isBlocked): ?>
                                        <span class="badge status rejected"><?= $lang['admin_user_is_blocked'] ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?= escapeHtml($lang['admin_user_email']) ?>"><bdi><?= escapeHtml($row['email']) ?></bdi></td>
                                <td data-label="<?= escapeHtml($lang['admin_user_phone']) ?>" class="admin-nowrap"><bdi dir="ltr"><?= escapeHtml($row['phone'] ?: '—') ?></bdi></td>
                                <td data-label="<?= escapeHtml($lang['admin_user_reservations']) ?>">
                                    <a class="edit-link" href="reservations.php?user=<?= $id ?>&amp;lang=<?= $locale ?>"
                                       aria-label="<?= escapeHtml(sprintf($lang['admin_booking_of'], $row['name']) . ': ' . $row['reservation_count']) ?>"><?= (int) $row['reservation_count'] ?></a>
                                </td>
                                <td data-label="<?= escapeHtml($lang['admin_user_joined']) ?>" class="admin-nowrap"><bdi><?= escapeHtml(substr((string) $row['created_at'], 0, 10)) ?></bdi></td>
                                <td data-label="<?= escapeHtml($lang['admin_user_role']) ?>">
                                    <?php if ($id === $adminId || $isBlocked): ?>
                                        <?= $lang['admin_user_role_' . $row['role']] ?>
                                        <?php if ($id === $adminId): ?>
                                            <span class="muted"><?= $lang['admin_user_self'] ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <form method="post" action="<?= escapeHtml($listUrl) ?>"
                                              data-confirm="<?= escapeHtml(sprintf($lang['admin_user_confirm_role'], $row['name'])) ?>"
                                              onsubmit="return confirm(this.dataset.confirm)">
                                            <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                            <input type="hidden" name="action" value="role">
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
                                <td data-label="<?= escapeHtml($lang['admin_user_actions']) ?>">
                                    <?php if ($row['role'] !== 'admin'): ?>
                                        <?php
                                        $action = $isBlocked ? 'unblock' : 'block';
                                        $question = sprintf($lang["admin_user_confirm_$action"], $row['name'], $row['upcoming_as_guest'], $row['upcoming_as_host']);
                                        ?>
                                        <form method="post" action="<?= escapeHtml($listUrl) ?>" data-confirm="<?= escapeHtml($question) ?>"
                                              onsubmit="return confirm(this.dataset.confirm)">
                                            <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                            <input type="hidden" name="action" value="<?= $action ?>">
                                            <input type="hidden" name="user_id" value="<?= $id ?>">
                                            <button class="btn <?= $isBlocked ? 'btn-primary' : 'btn-danger' ?>"
                                                    aria-label="<?= escapeHtml($lang["admin_user_$action"] . ' ' . $row['name']) ?>"><?= $lang["admin_user_$action"] ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php
        $pagesFile = 'users.php';
        $pagesLabel = $lang['admin_user_pages'];
        require __DIR__ . '/../includes/layout/page-links.php';
        ?>
    </div>
</main>
</body>
</html>
