<?php
/**
 * @var string $locale
 * @var PDO $pdo
 */

$hostDestination = 'host-cancellation';
require_once __DIR__ . '/../includes/setup/host.php';
require_once __DIR__ . '/../includes/reservations/host-reservations.php';

$id = filter_input(INPUT_GET, 'reservation', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$reservation = $id ? $hostReservations->findForOwner($ownerId, $id, $clock) : null;
if (!$reservation) {
    http_response_code(404);
    showPageError($lang['host_cancel_unavailable']);
}

$day = $_GET['day'] ?? '';
$fromCalendar = is_string($day) && Property::bookingDate($day) !== null;
$filters = ['reservation' => $id, 'day' => $fromCalendar ? $day : null];
$pageUrl = 'cancellation.php?' . http_build_query($filters + ['lang' => $locale]);
$calendarQuery = ['property' => (int) $reservation['property_id'], 'day' => $day,
    'type' => $reservation['booking_type'], 'month' => $fromCalendar ? substr($day, 0, 7) : null];
$backUrl = $fromCalendar ? 'calendar.php?' . http_build_query($calendarQuery + ['lang' => $locale]) . '#host-calendar-details'
    : 'reservations.php?' . http_build_query(['lang' => $locale]);
$scope = [$ownerId, $id];
$cancellation = new HostCancellation($pdo, $hostReservations);
$stored = $_SESSION['host_cancel_review'] ?? null;
if ($stored && $stored['expires'] < time()) {
    unset($_SESSION['host_cancel_review']);
    $stored = null;
}
$review = null;
$notice = null;
$reason = '';
$note = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = formField('action');
    if ($action === 'review') {
        if (($stored['scope'] ?? null) === $scope) {
            unset($_SESSION['host_cancel_review']);
        }
        $reason = formField('reason');
        $rawNote = formField('note');
        $note = mb_substr($rawNote, 0, 500, 'UTF-8');
        $result = $cancellation->review($reservation, $clock, $reason, $rawNote);
        if (is_array($result)) {
            $review = $result + ['scope' => $scope, 'expires' => time() + 900, 'token' => bin2hex(random_bytes(32))];
            $_SESSION['host_cancel_review'] = $review;
        } else {
            $notice = $result;
        }
    } elseif (in_array($action, ['cancel', 'edit'], true)) {
        if (!$stored || $stored['scope'] !== $scope || !hash_equals($stored['token'], formField('review_token'))) {
            $notice = 'host_cancel_review_expired';
        } elseif ($action === 'edit') {
            $reason = $stored['reason'];
            $note = $stored['note'] ?? '';
            unset($_SESSION['host_cancel_review']);
        } elseif (formField('confirm') !== '1') {
            $notice = 'host_cancel_confirm_required';
            $review = $stored;
        } else {
            // Use the details saved at review time, even if the form was edited since.
            $result = $cancellation->cancel($ownerId, (int) $reservation['property_id'], $id, $stored);
            if (in_array($result, ['host_cancel_done', 'host_cancel_already_done'], true)) {
                $_SESSION['host_cancel_notice'] = ['scope' => $scope, 'message' => $result];
                header('Location: ' . $pageUrl, true, 303);
                exit;
            }
            unset($_SESSION['host_cancel_review']);
            $notice = $result;
            $reason = $stored['reason'];
            $note = $stored['note'] ?? '';
            $clock = Property::bookingClock();
            $reservation = $hostReservations->findForOwner($ownerId, $id, $clock);
            if (!$reservation) {
                http_response_code(404);
                showPageError($lang['host_cancel_unavailable']);
            }
        }
    }
} elseif (($_SESSION['host_cancel_notice']['scope'] ?? null) === $scope) {
    $notice = $_SESSION['host_cancel_notice']['message'];
    unset($_SESSION['host_cancel_notice']);
}

$isCancelled = $reservation['status'] === 'cancelled';
$canCancel = HostCancellation::canCancel($reservation, $clock);
// Keep the cancellation details available when the owner opens the booking again.
$audit = $isCancelled ? $cancellation->detailsForOwner($ownerId, $id) : null;
$success = in_array($notice, ['host_cancel_done', 'host_cancel_already_done'], true);
$pageTitle = $lang[$isCancelled ? 'host_cancel_details' : ($review ? 'host_cancel_review' : 'host_cancel_title')];
$hostSection = 'cancellation.php';
$simulated = Payment::mills($reservation['simulated_amount']);
$received = Payment::money(Payment::mills($reservation['paid_amount']) - $simulated);
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <div class="page-title host-booking-heading d-flex align-items-center flex-wrap justify-content-between">
        <h1><?= $pageTitle ?></h1>
        <a class="host-payment-link" href="<?= escapeHtml($backUrl) ?>"><?= $lang[$fromCalendar ? 'host_calendar' : 'incoming_reservations'] ?></a>
    </div>
    <div class="host-payment-page">
        <section class="host-payment-panel d-grid">
            <p class="host-payment-context d-flex flex-wrap">
                <bdi class="host-payment-guest"><?= escapeHtml($reservation['guest_name'] ?? '—') ?></bdi>
                <span><bdi><?= escapeHtml($reservation["name_$locale"]) ?></bdi> · <bdi>#<?= $id ?></bdi>
                    · <?= $lang['booking_status_' . $reservation['status']] ?></span>
            </p>
            <?php if ($notice): ?>
                <p class="host-payment-message" role="<?= $success ? 'status' : 'alert' ?>"><?= $lang[$notice] ?></p>
                <?php if ($success && HostPaymentAdjustment::canRefund($reservation)): ?>
                    <a class="host-payment-link" href="<?= escapeHtml('payment-adjustment.php?' . http_build_query([
                        'reservation' => $id, 'type' => 'refund', 'lang' => $locale,
                    ])) ?>"><?= $lang['host_cancel_refund'] ?></a>
                <?php endif; ?>
            <?php elseif (!$canCancel && !$isCancelled): ?>
                <p class="host-payment-message" role="alert"><?= $lang['host_cancel_unavailable'] ?></p>
            <?php endif; ?>
            <dl class="host-payment-review">
                <div><dt><?= $lang['booking_type'] ?></dt><dd><?= $lang[$reservation['booking_type']] ?></dd></div>
                <div><dt><?= $lang['check_in'] ?></dt><dd><bdi><?= escapeHtml(substr($reservation['start_datetime'], 0, 16)) ?></bdi></dd></div>
                <div><dt><?= $lang['check_out'] ?></dt><dd><bdi><?= escapeHtml(substr($reservation['end_datetime'], 0, 16)) ?></bdi></dd></div>
                <div><dt><?= $lang['booking_guests'] ?></dt><dd><bdi><?= (int) $reservation['guests_count'] ?></bdi></dd></div>
                <div><dt><?= $lang['booking_total'] ?></dt><dd><bdi><?= displayAmount($reservation['total_price']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <div><dt><?= $lang['host_adjustment_real_net'] ?></dt><dd><bdi><?= displayAmount($received) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <?php if (Payment::mills($reservation['refunded_amount']) > 0): ?>
                    <div><dt><?= $lang['payment_amount_returned'] ?></dt><dd><bdi><?= displayAmount($reservation['refunded_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <?php endif; ?>
                <?php if ($simulated > 0): ?>
                    <div><dt><?= $lang['host_earnings_simulated'] ?></dt><dd><bdi><?= displayAmount($reservation['simulated_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <?php endif; ?>
                <div><dt><?= $lang[$isCancelled ? 'host_remaining' : 'host_cancel_current_due'] ?></dt><dd><bdi><?= displayAmount($reservation['remaining_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                <?php if ($audit): ?>
                    <div><dt><?= $lang['host_cancel_at'] ?></dt><dd><bdi><?= escapeHtml($audit['cancelled_at']) ?></bdi></dd></div>
                    <div><dt><?= $lang['host_cancel_by'] ?></dt><dd><bdi><?= escapeHtml($audit['name'] ?? '#' . $audit['cancelled_by_host_id']) ?></bdi></dd></div>
                <?php endif; ?>
                <?php if ($details = $audit ?? ($canCancel ? $review : null)): ?>
                    <?php $detailReason = $details['cancellation_reason'] ?? $details['reason'] ?? ''; ?>
                    <?php $detailNote = $details['cancellation_note'] ?? $details['note'] ?? null; ?>
                    <?php if (isset($lang['host_cancel_reason_' . $detailReason])): ?>
                        <div><dt><?= $lang['host_cancel_reason'] ?></dt><dd><?= $lang['host_cancel_reason_' . $detailReason] ?></dd></div>
                    <?php endif; ?>
                    <?php if ($detailNote !== null): ?>
                        <div><dt><?= $lang['host_action_private_notes'] ?></dt><dd dir="auto" class="host-payment-notes"><?= escapeHtml($detailNote) ?></dd></div>
                    <?php endif; ?>
                <?php endif; ?>
            </dl>

            <?php if ($canCancel && $review): ?>
                <p class="host-payment-message"><?= $lang['host_cancel_effect'] ?></p>
                <form class="host-payment-review-form d-grid" method="post" action="<?= escapeHtml($pageUrl) ?>">
                    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                    <input type="hidden" name="review_token" value="<?= escapeHtml($review['token']) ?>">
                    <label class="host-payment-confirmation d-flex align-items-start gap-2">
                        <input type="checkbox" name="confirm" value="1" required>
                        <?= $lang['host_cancel_confirm_check'] ?>
                    </label>
                    <div class="host-payment-buttons d-grid">
                        <button class="btn btn-primary" type="submit" name="action" value="cancel"><?= $lang['host_cancel_confirm'] ?></button>
                        <button class="host-payment-secondary" type="submit" name="action" value="edit" formnovalidate><?= $lang['host_collection_edit'] ?></button>
                    </div>
                </form>
            <?php elseif ($canCancel): ?>
                <form class="host-payment-entry d-grid" method="post" action="<?= escapeHtml($pageUrl) ?>">
                    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                    <label><?= $lang['host_cancel_reason'] ?>
                        <select class="form-select" name="reason" required>
                            <option value=""><?= $lang['host_cancel_select_reason'] ?></option>
                            <?php foreach (HostCancellation::REASONS as $option): ?>
                                <option value="<?= $option ?>" <?= $reason === $option ? 'selected' : '' ?>><?= $lang['host_cancel_reason_' . $option] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><?= $lang['host_cancel_optional_note'] ?>
                        <textarea class="form-control" name="note" maxlength="500" rows="2" dir="auto">
<?= escapeHtml($note) ?></textarea>
                    </label>
                    <button class="btn btn-primary" type="submit" name="action" value="review"><?= $lang['host_cancel_review'] ?></button>
                </form>
            <?php elseif ($isCancelled): ?>
                <a class="host-payment-link" href="<?= escapeHtml('payment.php?' . http_build_query([
                    'reservation' => $id, 'lang' => $locale, 'mode' => 'history',
                ])) ?>"><?= $lang['host_collection_history'] ?></a>
            <?php endif; ?>
        </section>
    </div>
</main>
</div>
</body>
</html>
