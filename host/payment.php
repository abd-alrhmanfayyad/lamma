<?php
/**
 * @var string $locale
 * @var PDO $pdo
 */

$hostDestination = 'host-reservations';
$hostSection = 'payment.php';
require_once __DIR__ . '/../includes/setup/host.php';
require_once __DIR__ . '/../includes/reservations/host-reservations.php';

$id = filter_input(INPUT_GET, 'reservation', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$reservation = $id ? $hostReservations->findForOwner($ownerId, $id, $clock) : null;
if (!$reservation) {
    http_response_code(404);
    showPageError($lang['host_collection_unavailable']);
}

$fragment = ($_GET['view'] ?? '') === 'fragment';
$historyOnly = ($_GET['mode'] ?? '') === 'history';
$filters = ['reservation' => $id, 'mode' => $historyOnly ? 'history' : null];
$pageUrl = 'payment.php?' . http_build_query($filters + ['lang' => $locale, 'view' => $fragment ? 'fragment' : null]);
$notice = null;
$review = null;
$input = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$historyOnly) {
    $collection = new HostPayment($pdo, $_SESSION['host_payment_key'] ??= bin2hex(random_bytes(32)));
    $action = formField('action');
    if ($action === 'record') {
        $notice = $collection->record($ownerId, $id, formField('review_token'), formField('payment_received'));
        if (!$fragment) {
            $_SESSION['host_payment_notice'] = ['reservation' => $id, 'message' => $notice];
            header('Location: ' . $pageUrl, true, 303);
            exit;
        }
        // Reload the balance after the write, including when another tab got there first.
        $reservation = $hostReservations->findForOwner($ownerId, $id, $clock);
        if (!$reservation) {
            http_response_code(404);
            showPageError($lang['host_collection_unavailable']);
        }
    } elseif (in_array($action, ['review', 'edit'], true)) {
        foreach (['mode', 'expected_balance', 'expected_adjustment_version', 'amount', 'method', 'reference', 'payment_notes'] as $field) {
            $input[$field] = substr(formField($field), 0, 2500);
        }
        if ($action === 'review') {
            $result = $collection->review($ownerId, $reservation, $input);
            if (is_array($result)) {
                $review = $result;
            } else {
                $notice = $result;
            }
        }
    }
} elseif (!$fragment && ($_SESSION['host_payment_notice']['reservation'] ?? null) === $id) {
    $notice = $_SESSION['host_payment_notice']['message'];
    unset($_SESSION['host_payment_notice']);
}

if ($historyOnly && !$fragment && ($_SESSION['host_adjustment_notice']['reservation'] ?? null) === $id) {
    $notice = $_SESSION['host_adjustment_notice']['message'];
    unset($_SESSION['host_adjustment_notice']);
}
$success = in_array($notice, ['host_collection_recorded', 'host_refund_saved', 'host_correction_saved'], true);
$canRecord = HostPayment::canRecord($reservation);
$showHistory = $historyOnly || $success || !$canRecord;
$payments = $showHistory ? (new HostEarnings($pdo))->forReservation($ownerId, $id) : [];
$pageTitle = $lang[match (true) {
    $showHistory => 'host_collection_history',
    $review !== null => 'host_collection_review_step',
    default => 'host_collection_entry_step',
}];

if ($fragment) {
    require __DIR__ . '/../includes/payments/host-payment-panel.php';
    exit;
}

require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <div class="page-title host-booking-heading d-flex align-items-center flex-wrap justify-content-between">
        <h1><?= $pageTitle ?></h1>
        <a class="host-payment-link" href="reservations.php?lang=<?= $locale ?>"><?= $lang['incoming_reservations'] ?></a>
    </div>
    <div class="host-payment-page">
        <?php require __DIR__ . '/../includes/payments/host-payment-panel.php'; ?>
    </div>
</main>
</div>
</body>
</html>
