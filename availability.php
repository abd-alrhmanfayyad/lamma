<?php

require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/Property.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'method']);
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$type = $_GET['type'] ?? '';
$monthInput = $_GET['month'] ?? '';
$month = is_string($monthInput) ? Property::bookingDate($monthInput . '-01') : null;
if (!$id || !$month || !in_array($type, ['day_use', 'overnight'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid']);
    exit;
}

try {
    $property = new Property((new Database())->connect());
    $place = $property->findVisible($id);
    $option = $place ? $property->findActiveOption($id, $type) : null;
    if (!$place || !$option) {
        http_response_code(404);
        echo json_encode(['error' => 'unavailable']);
        exit;
    }
    $clock = Property::bookingClock();
    $days = $property->monthlyAvailability($id, $month, $option, $clock, $place['booking_window_days']);
    echo json_encode([
        'days' => $days,
        'today' => $clock->format('Y-m-d'),
        'lastDate' => Property::lastBookingDay($clock, $place['booking_window_days'])->format('Y-m-d'),
    ]);
} catch (PDOException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'unavailable']);
}
