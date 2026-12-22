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
    showPageError($text['reservation_date_refused']);
}
if (!$accountUser) {
    header('Location: login.php?' . http_build_query(['next' => 'reservations', 'lang' => $locale]), true, 303);
    exit;
}

$id = filter_input(INPUT_POST, 'reservation_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
// The user id comes from the session only, never from the form.
$key = $id
    ? (new GuestReservation($pdo))->changeDate($id, (int) $accountUser['id'], formField('date'), Property::bookingClock())
    : 'reservation_date_refused';
$_SESSION['date_notice'] = $key ?? 'reservation_date_changed';
header('Location: my-reservations.php?' . http_build_query([
    'filter' => formField('filter'), 'page' => formField('page'), 'lang' => $locale,
]), true, 303);
exit;
