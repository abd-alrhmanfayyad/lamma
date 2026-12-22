<?php
/**
 * @var string $locale
 * @var PDO $pdo
 */

// account.php rejects a POST with a wrong CSRF token.
require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/classes/reservations/GuestReservation.php';

header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    $text = require __DIR__ . "/languages/reservations_$locale.php";
    showPageError($text['reservation_cancel_unavailable']);
}
if (!$accountUser) {
    header('Location: login.php?' . http_build_query(['next' => 'reservations', 'lang' => $locale]), true, 303);
    exit;
}

$id = filter_input(INPUT_POST, 'reservation_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    // The user id comes from the session only, never from the form.
    $done = $id && (new GuestReservation($pdo))->cancel($id, (int) $accountUser['id'], Property::bookingClock());
} catch (PDOException $error) {
    error_log($error->getMessage());
    $done = false;
}
// One message for every refusal, so it does not reveal whether a booking exists.
$_SESSION['cancel_notice'] = $done ? 'reservation_cancel_done' : 'reservation_cancel_unavailable';
header('Location: my-reservations.php?' . http_build_query([
    'filter' => formField('filter'), 'page' => formField('page'), 'lang' => $locale,
]), true, 303);
exit;
