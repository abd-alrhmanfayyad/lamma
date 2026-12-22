<?php
/** @var string $locale */

$reviewJson = $_SERVER['REQUEST_METHOD'] === 'POST'
    && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/includes/properties/property-display.php';
require_once __DIR__ . '/classes/reservations/GuestReservation.php';
require_once __DIR__ . '/classes/properties/PropertyReview.php';

header('Cache-Control: no-store');
$lang = array_merge($lang, require __DIR__ . "/languages/reviews_$locale.php");
$respondToReview = static function (string $key, int $status, bool $success = false) use ($lang): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['key' => $key, 'success' => $success, 'message' => $lang[$key]]);
    exit;
};
$filter = $_GET['filter'] ?? 'all';
if (!in_array($filter, GuestReservation::listFilters(), true)) {
    $filter = 'all';
}
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$user = $accountUser;
if (!$user) {
    if ($reviewJson) {
        $respondToReview('review_sign_in', 401);
    }
    header('Location: login.php?' . http_build_query([
        'next' => 'reservations', 'filter' => $filter, 'page' => $page, 'lang' => $locale,
    ]), true, 303);
    exit;
}

$lang = array_merge($lang, require __DIR__ . "/languages/booking_$locale.php",
    require __DIR__ . "/languages/reservations_$locale.php");
$booking = new GuestReservation($pdo);
$reviews = new PropertyReview($pdo);
$clock = Property::bookingClock();
$userId = (int) $user['id'];
// Finish past stays before checking which ones the guest can review.
Reservation::completeDue($pdo, $clock, $userId);
$listUrl = static fn (string $filter, int $page = 1): string => 'my-reservations.php?' .
    http_build_query(['filter' => $filter, 'page' => $page, 'lang' => $locale]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reservationId = filter_input(INPUT_POST, 'reservation_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $stars = formField('stars');
    $comment = $_POST['comment'] ?? '';
    $key = $reservationId ? $reviews->save($userId, $reservationId, formField('review_action'), $stars, $comment)
        : 'review_unavailable';
    $success = in_array($key, ['review_created', 'review_updated'], true);
    $needsReload = $success || in_array($key, ['review_exists', 'review_edit_closed'], true);
    if (!$reviewJson || $needsReload) {
        $_SESSION['review_notice'] = ['key' => $key, 'reservation_id' => $reservationId ?: 0];
        unset($_SESSION['review_draft']);
        if (!$reviewJson && in_array($key, ['review_invalid_stars', 'review_invalid_comment', 'review_failed'], true)) {
            $_SESSION['review_draft'] = [
                'stars' => strlen($stars) === 1 ? $stars : '',
                'comment' => is_string($comment) && strlen($comment) <= PropertyReview::MAX_COMMENT_LENGTH * 4
                    && mb_check_encoding($comment, 'UTF-8') ? $comment : '',
            ];
        }
    }
    if ($reviewJson) {
        $status = match ($key) {
            'review_created', 'review_updated' => 200,
            'review_invalid_stars', 'review_invalid_comment' => 422,
            'review_exists', 'review_edit_closed' => 409,
            'review_unavailable' => 404,
            default => 500,
        };
        $respondToReview($key, $status, $success);
    }
    $location = $listUrl($filter, $page) . ($reservationId ? '#review-' . $reservationId : '');
    header('Location: ' . $location, true, 303);
    exit;
}

$reviewNotice = $_SESSION['review_notice'] ?? null;
$reviewDraft = $_SESSION['review_draft'] ?? null;
unset($_SESSION['review_notice'], $_SESSION['review_draft']);
$cancelNotice = $_SESSION['cancel_notice'] ?? null;
unset($_SESSION['cancel_notice']);
$dateNotice = $_SESSION['date_notice'] ?? null;
unset($_SESSION['date_notice']);
$pageCount = max(1, (int) ceil($booking->countByUser($userId, $filter, $clock) / 10));
$page = min($page, $pageCount);
$reservations = $booking->getByUser($userId, $filter, $clock, $page);
// Look up review eligibility for this page only.
$reviewEntries = $reviews->forReservations($userId, array_column($reservations, 'id'), $clock);
$filters = ['filter' => $filter, 'page' => $page];
$style = 'reservations';
$pageTitle = $lang['my_reservations'];
require __DIR__ . '/includes/layout/header.php';
?>
<main class="reservations-page container">
    <h1><?= $pageTitle ?></h1>
    <?php if ($cancelNotice): ?>
        <p class="alert" role="<?= $cancelNotice === 'reservation_cancel_done' ? 'status' : 'alert' ?>"><?= $lang[$cancelNotice] ?></p>
    <?php endif; ?>
    <?php if ($dateNotice): ?>
        <p class="alert" role="<?= $dateNotice === 'reservation_date_changed' ? 'status' : 'alert' ?>"><?= $lang[$dateNotice] ?></p>
    <?php endif; ?>
    <?php require __DIR__ . '/includes/reviews/review-feedback.php'; ?>
    <nav class="reservation-filters d-flex flex-wrap align-items-center gap-2" aria-label="<?= $lang['reservation_filters'] ?>">
        <?php foreach (GuestReservation::listFilters() as $tab): ?>
            <a href="<?= escapeHtml($listUrl($tab)) ?>" <?= $filter === $tab ? 'aria-current="page"' : '' ?>><?= $lang['reservation_filter_' . $tab] ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$reservations): ?>
        <section class="reservation-card reservation-empty card">
            <p><?= $lang['reservation_empty'] ?></p>
            <a href="index.php?lang=<?= $locale ?>#results"><?= $lang['reservation_browse'] ?></a>
        </section>
    <?php endif; ?>
    <div class="reservation-list d-grid gap-3">
        <?php foreach ($reservations as $row): ?>
            <?php
            $id = (int) $row['id'];
            $status = $row['status'];
            $seconds = $status === 'pending' ? Reservation::secondsRemaining($row, $clock) : 0;
            $pending = $status === 'pending' && !$row['payment_status'];
            $details = 'payment.php?' . escapeHtml(http_build_query(['reservation' => $id, 'lang' => $locale]));
            $place = 'property.php?' . escapeHtml(http_build_query(['id' => $row['property_id'], 'lang' => $locale]));
            ?>
            <article class="reservation-card card" <?php if ($pending): ?>data-hold-seconds="<?= $seconds ?>"
                data-hold-status="reservation-status-<?= $id ?>" data-hold-refresh<?php endif; ?>>
                <img class="reservation-photo" src="<?= escapeHtml($row['image_path'] ?: 'assets/images/lamma.svg') ?>" alt="" loading="lazy">
                <div class="reservation-body">
                    <header>
                        <div>
                            <h2><?= escapeHtml($row["name_$locale"]) ?></h2>
                            <p><?= escapeHtml($row["city_$locale"]) ?> · <bdi>#<?= $id ?></bdi></p>
                        </div>
                        <span id="reservation-status-<?= $id ?>" class="badge reservation-status" data-status="<?= $status ?>"><?= $lang['booking_status_' . $status] ?></span>
                    </header>
                    <dl class="reservation-data d-grid">
                        <div><dt><?= $lang['booking_type'] ?></dt><dd><?= $lang[$row['booking_type']] ?></dd></div>
                        <div><dt><?= $lang['check_in'] ?></dt><dd><bdi><?= escapeHtml(substr($row['start_datetime'], 0, 16)) ?></bdi></dd></div>
                        <div><dt><?= $lang['check_out'] ?></dt><dd><bdi><?= escapeHtml(substr($row['end_datetime'], 0, 16)) ?></bdi></dd></div>
                        <div><dt><?= $lang['booking_guests'] ?></dt><dd><?= (int) $row['guests_count'] ?></dd></div>
                        <?php foreach (['total_price' => 'booking_total', 'paid_amount' => 'payment_net_amount', 'remaining_amount' => 'payment_balance_due'] as $field => $label): ?>
                            <div><dt><?= $lang[$label] ?></dt><dd><bdi><?= displayAmount($row[$field]) ?></bdi> <?= $lang['jod'] ?></dd></div>
                        <?php endforeach; ?>
                        <?php if (Payment::mills($row['refunded_amount']) > 0): ?>
                            <div><dt><?= $lang['payment_amount_returned'] ?></dt><dd><bdi><?= displayAmount($row['refunded_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                        <?php endif; ?>
                        <?php if (Payment::mills($row['simulated_amount']) > 0): ?>
                            <div><dt><?= $lang['payment_includes_simulated'] ?></dt><dd><bdi><?= displayAmount($row['simulated_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <?php if ($row['payments']): ?>
                        <details class="reservation-payment-history">
                            <summary><?= $lang['reservation_payment_history'] ?></summary>
                            <p><?= $lang['reservation_payment_clock'] ?></p>
                            <?php $guestPayments = $row['payments']; require __DIR__ . '/includes/payments/guest-payment-history.php'; ?>
                        </details>
                    <?php endif; ?>
                    <?php if ($pending): ?>
                        <p data-hold-timer><?= $lang['payment_time_left'] ?> <bdi data-countdown><?= sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60) ?></bdi></p>
                        <span hidden data-hold-expired><?= $lang['booking_status_expired'] ?></span>
                    <?php endif; ?>
                    <?php $reviewEntry = $reviewEntries[$id] ?? null; require __DIR__ . '/includes/reviews/reservation-review.php'; ?>
                    <div class="reservation-actions d-flex flex-wrap align-items-center gap-2">
                        <?php if ($pending): ?>
                            <a class="reservation-primary" data-hold-action href="<?= $details ?>"><?= $lang['payment_continue'] ?></a>
                        <?php endif; ?>
                        <?php if ($status !== 'expired'): ?>
                            <a href="<?= $details ?>"><?= $lang[$row['payments'] ? 'reservation_receipt' : 'reservation_details'] ?></a>
                        <?php endif; ?>
                        <?php if ($row['property_visible']): ?>
                            <?php if (in_array($status, ['completed', 'cancelled', 'expired'], true)): ?>
                                <a href="<?= $place ?>&amp;rebook=<?= $id ?>#booking"><?= $lang['reservation_rebook'] ?></a>
                            <?php endif; ?>
                            <a href="<?= $place ?>"><?= $lang['reservation_place'] ?></a>
                        <?php endif; ?>
                        <?php if ($status === 'confirmed' && $row['property_visible']): ?>
                            <details class="reservation-date">
                                <summary><?= $lang['reservation_date_button'] ?></summary>
                                <form method="post" action="change-reservation-date.php?lang=<?= $locale ?>">
                                    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                    <input type="hidden" name="reservation_id" value="<?= $id ?>">
                                    <input type="hidden" name="filter" value="<?= escapeHtml($filter) ?>">
                                    <input type="hidden" name="page" value="<?= $page ?>">
                                    <label><?= $lang['reservation_date_label'] ?>
                                        <input class="form-control" type="date" name="date" required
                                               min="<?= $clock->format('Y-m-d') ?>" value="<?= escapeHtml(substr($row['start_datetime'], 0, 10)) ?>">
                                    </label>
                                    <button type="submit"><?= $lang['reservation_date_save'] ?></button>
                                    <p><?= $lang['reservation_date_hint'] ?></p>
                                </form>
                            </details>
                        <?php endif; ?>
                        <?php if (in_array($status, ['pending', 'confirmed'], true)): ?>
                            <?php
                            $confirmText = $lang['reservation_cancel_confirm'];
                            if (Payment::mills($row['paid_amount']) > 0) {
                                $confirmText .= ' ' . $lang['reservation_cancel_confirm_paid'];
                            }
                            ?>
                            <form method="post" action="cancel-reservation.php?lang=<?= $locale ?>"
                                  data-confirm="<?= escapeHtml($confirmText) ?>" onsubmit="return confirm(this.dataset.confirm)">
                                <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                                <input type="hidden" name="reservation_id" value="<?= $id ?>">
                                <input type="hidden" name="filter" value="<?= escapeHtml($filter) ?>">
                                <input type="hidden" name="page" value="<?= $page ?>">
                                <button type="submit"><?= $lang['reservation_cancel_button'] ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ($pageCount > 1): ?>
        <nav class="reservation-pages justify-content-center d-flex flex-wrap align-items-center gap-2" aria-label="<?= $lang['reservation_pages'] ?>">
            <?php if ($page > 1): ?><a href="<?= escapeHtml($listUrl($filter, $page - 1)) ?>"><?= $lang['reservation_previous_page'] ?></a><?php endif; ?>
            <bdi><?= $page ?> / <?= $pageCount ?></bdi>
            <?php if ($page < $pageCount): ?><a href="<?= escapeHtml($listUrl($filter, $page + 1)) ?>"><?= $lang['reservation_next_page'] ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</main>
<script src="assets/js/payment.js" defer></script>
</body>
</html>
