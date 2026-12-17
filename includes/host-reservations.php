<?php
require_once __DIR__ . '/property-display.php';
require_once __DIR__ . '/../classes/HostReservation.php';
require_once __DIR__ . '/../classes/HostPayment.php';
require_once __DIR__ . '/../classes/HostCancellation.php';
require_once __DIR__ . '/../classes/HostPaymentAdjustment.php';

$lang = array_merge($lang, require __DIR__ . "/../languages/booking_$locale.php",
    require __DIR__ . "/../languages/reservations_$locale.php");
$hostReservations = new HostReservation($pdo);
$clock = Property::bookingClock();
Reservation::completeDue($pdo, $clock);
$ownerId = (int) $user['id'];
