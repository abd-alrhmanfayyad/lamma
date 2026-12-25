<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/admin/AdminReservation.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';

$lang = array_merge($lang, require __DIR__ . "/../languages/booking_$locale.php",
    require __DIR__ . "/../languages/reservations_$locale.php");
$bookings = new AdminReservation($pdo);
$clock = Property::bookingClock();
$filter = $_GET['filter'] ?? 'all';
if (!in_array($filter, AdminReservation::FILTERS, true)) {
    $filter = 'all';
}
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;

// ?user= shows the bookings of one user. With &view=host it shows the bookings on their places instead.
$person = null;
$personId = null;
if (isset($_GET['user'])) {
    $personId = filter_input(INPUT_GET, 'user', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $person = $personId ? $users->findById($personId) : null;
    if (!$person) {
        http_response_code(404);
        showPageError($lang['user_missing']);
    }
}
$hasListings = $person && (new HostProperty($pdo))->hasListings($personId);
$asHost = $hasListings && ($_GET['view'] ?? '') === 'host';
$guestId = $asHost ? null : $personId;
$hostId = $asHost ? $personId : null;

// The user and the view stay in every link, form and redirect.
$personFilters = $person ? ['user' => $personId] + ($asHost ? ['view' => 'host'] : []) : [];
$listUrl = static fn (string $filter, int $page = 1): string => 'reservations.php?' .
    http_build_query($personFilters + ['filter' => $filter, 'page' => $page, 'lang' => $locale]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reservationId = filter_input(INPUT_POST, 'reservation_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $noticeKey = 'admin_booking_unavailable';
    try {
        if ($reservationId && $bookings->cancel($reservationId, (int) $user['id'], $clock)) {
            $noticeKey = 'admin_booking_cancelled';
        }
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
    }
    $_SESSION['admin_booking_notice'] = $noticeKey;
    header('Location: ' . $listUrl($filter, $page), true, 303);
    exit;
}

$notice = $_SESSION['admin_booking_notice'] ?? null;
unset($_SESSION['admin_booking_notice']);
$pageCount = max(1, (int) ceil($bookings->count($filter, $clock, $guestId, $hostId) / AdminReservation::PAGE_SIZE));
$page = min($page, $pageCount);
$rows = $bookings->getPage($filter, $clock, $page, $guestId, $hostId);
$adminEditsPage = true;
$filters = $personFilters + ['filter' => $filter, 'page' => $page];
$pageTitle = $person ? sprintf($lang[$asHost ? 'admin_booking_on_places' : 'admin_booking_of'], $person['name']) : $lang['admin_booking_title'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <h1><?= escapeHtml($pageTitle) ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>
    <?php if ($notice): ?>
        <p class="alert notice" role="<?= $notice === 'admin_booking_cancelled' ? 'status' : 'alert' ?>"><?= $lang[$notice] ?></p>
    <?php endif; ?>
    <?php if ($person): ?>
        <p class="d-flex flex-wrap align-items-center gap-3">
            <?php if ($person['blocked_at'] !== null): ?>
                <span class="badge status rejected"><?= $lang['admin_user_is_blocked'] ?></span>
            <?php endif; ?>
            <a class="back d-inline-flex align-items-center" href="reservations.php?lang=<?= $locale ?>"><?= $lang['admin_booking_show_all'] ?></a>
        </p>
    <?php endif; ?>
    <?php if ($hasListings): ?>
        <nav class="admin-edit-tabs d-flex flex-wrap" aria-label="<?= $lang['admin_booking_views'] ?>">
            <?php foreach (['guest', 'host'] as $view): ?>
                <a href="reservations.php?<?= escapeHtml(http_build_query(['user' => $personId, 'view' => $view, 'lang' => $locale])) ?>"
                    <?= $asHost === ($view === 'host') ? 'aria-current="page"' : '' ?>><?= $lang["admin_booking_view_$view"] ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <nav class="admin-edit-tabs d-flex flex-wrap" aria-label="<?= $lang['reservation_filters'] ?>">
        <?php foreach (AdminReservation::FILTERS as $tab): ?>
            <a href="<?= escapeHtml($listUrl($tab)) ?>" <?= $filter === $tab ? 'aria-current="page"' : '' ?>>
                <?= $lang[$tab === 'all' ? 'reservation_filter_all' : 'booking_status_' . $tab] ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$rows): ?>
        <p class="muted"><?= $lang['reservation_empty'] ?></p>
    <?php else: ?>
        <div class="admin-table">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= $lang['admin_booking_number'] ?></th>
                        <th scope="col"><?= $lang['admin_booking_guest'] ?></th>
                        <th scope="col"><?= $lang['admin_booking_property'] ?></th>
                        <th scope="col"><?= $lang['admin_booking_dates'] ?></th>
                        <th scope="col"><?= $lang['admin_booking_amounts'] ?></th>
                        <th scope="col"><?= $lang['admin_booking_status'] ?></th>
                        <th scope="col"><?= $lang['admin_booking_actions'] ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php $id = (int) $row['id']; ?>
                        <tr>
                            <td data-label="<?= escapeHtml($lang['admin_booking_number']) ?>"><bdi>#<?= $id ?></bdi></td>
                            <td data-label="<?= escapeHtml($lang['admin_booking_guest']) ?>"><bdi><?= escapeHtml((string) $row['guest_name']) ?></bdi></td>
                            <td data-label="<?= escapeHtml($lang['admin_booking_property']) ?>"><bdi><?= escapeHtml($row["name_$locale"]) ?></bdi></td>
                            <td data-label="<?= escapeHtml($lang['admin_booking_dates']) ?>" class="admin-nowrap">
                                <?= $lang[$row['booking_type']] ?><br>
                                <?= $lang['check_in'] ?>: <bdi><?= escapeHtml(substr($row['start_datetime'], 0, 16)) ?></bdi><br>
                                <?= $lang['check_out'] ?>: <bdi><?= escapeHtml(substr($row['end_datetime'], 0, 16)) ?></bdi>
                            </td>
                            <td data-label="<?= escapeHtml($lang['admin_booking_amounts']) ?>" class="admin-nowrap">
                                <?= $lang['booking_total'] ?>: <bdi><?= displayAmount($row['total_price']) ?></bdi> <?= $lang['jod'] ?><br>
                                <?= $lang['payment_net_amount'] ?>: <bdi><?= displayAmount($row['paid_amount']) ?></bdi> <?= $lang['jod'] ?>
                            </td>
                            <td data-label="<?= escapeHtml($lang['admin_booking_status']) ?>"><span class="badge reservation-status" data-status="<?= $row['status'] ?>"><?= $lang['booking_status_' . $row['status']] ?></span></td>
                            <td data-label="<?= escapeHtml($lang['admin_booking_actions']) ?>">
                                <?php if (in_array($row['status'], ['pending', 'confirmed'], true)): ?>
                                    <form method="post" action="<?= escapeHtml($listUrl($filter, $page)) ?>"
                                          data-confirm="<?= escapeHtml(sprintf($lang['admin_booking_confirm_cancel'], $id)) ?>"
                                          onsubmit="return confirm(this.dataset.confirm)">
                                        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                        <input type="hidden" name="reservation_id" value="<?= $id ?>">
                                        <button class="admin-delete"
                                                aria-label="<?= escapeHtml($lang['admin_booking_cancel'] . ' #' . $id) ?>"><?= $lang['admin_booking_cancel'] ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($pageCount > 1): ?>
        <nav class="d-flex flex-wrap align-items-center gap-2" aria-label="<?= $lang['reservation_pages'] ?>">
            <?php if ($page > 1): ?><a class="edit-link" href="<?= escapeHtml($listUrl($filter, $page - 1)) ?>"><?= $lang['reservation_previous_page'] ?></a><?php endif; ?>
            <bdi><?= $page ?> / <?= $pageCount ?></bdi>
            <?php if ($page < $pageCount): ?><a class="edit-link" href="<?= escapeHtml($listUrl($filter, $page + 1)) ?>"><?= $lang['reservation_next_page'] ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</main>
</body>
</html>
