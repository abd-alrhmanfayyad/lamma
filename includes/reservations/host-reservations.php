<?php
/**
 * @var array $lang
 * @var string $locale
 * @var PDO $pdo
 * @var array $user
 */

require_once __DIR__ . '/../properties/property-display.php';
require_once __DIR__ . '/../../classes/reservations/HostReservation.php';
require_once __DIR__ . '/../../classes/payments/HostPayment.php';
require_once __DIR__ . '/../../classes/reservations/HostCancellation.php';
require_once __DIR__ . '/../../classes/payments/HostPaymentAdjustment.php';

$lang = array_merge($lang, require __DIR__ . "/../../languages/booking_$locale.php",
    require __DIR__ . "/../../languages/reservations_$locale.php");
$hostReservations = new HostReservation($pdo);
$clock = Property::bookingClock();
$ownerId = (int) $user['id'];
// Mark finished stays for this host before loading the booking list.
Reservation::completeDue($pdo, $clock, $ownerId, asHost: true);
