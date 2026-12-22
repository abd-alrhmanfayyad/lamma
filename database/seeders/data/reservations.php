<?php

// Property, guest number (0 for manual), Amman day offset and party size.
$stays = [
    ['sukun', 1, -85, 5], ['yasmin', 2, -81, 12], ['sindian', 3, -76, 2],
    ['ghurub', 4, -73, 7], ['zaytoun', 5, -68, 9], ['marjan', 6, -64, 8],
    ['tilal', 7, -63, 4], ['layl', 8, -60, 6], ['reef', 9, -57, 14],
    ['dabab', 10, -54, 2], ['sukun', 11, -52, 7], ['yasmin', 12, -48, 10],
    ['sindian', 13, -44, 3], ['ghurub', 14, -41, 5], ['zaytoun', 15, -39, 10],
    ['marjan', 16, -36, 9], ['tilal', 17, -32, 5], ['layl', 18, -30, 4],
    ['reef', 19, -26, 13], ['dabab', 20, -22, 3], ['sukun', 2, -19, 6],
    ['yasmin', 3, -16, 8], ['sindian', 4, -13, 2], ['ghurub', 5, -9, 6],
    ['sukun', 6, -6, 4], ['wadi', 1, -4, 8], ['nakheel', 7, -3, 9],
    ['sukun', 1, 7, 4], ['marjan', 9, 12, 8], ['dabab', 12, 18, 2],
    ['reef', 0, 24, 12], ['sindian', 1, null, 2], ['yasmin', 14, null, 9],
    ['tilal', 1, null, 4], ['layl', 15, null, 5],
    ['ghurub', 1, 14, 6], ['zaytoun', 11, -8, 7], ['nakheel', 19, 19, 10],
    ['wadi', 1, null, 5], ['marjan', 8, null, 4],
];

$reservations = [];
foreach ($stays as $index => [$property, $number, $day, $guests]) {
    $n = $index + 1;
    // Row order sets each booking's status and its key in reviews.php.
    $status = match (true) {
        $n <= 27 => 'completed',
        $n <= 31 => 'confirmed',
        $n <= 33 => 'ongoing',
        $n <= 35 => 'pending',
        $n <= 38 => 'cancelled',
        default => 'expired',
    };
    $guest = $number ? sprintf('guest%02d', $number) : null;
    // The two cabins only offer overnight stays.
    $type = in_array($property, ['sindian', 'dabab'], true) || $day === null || $n % 2 === 0
        ? 'overnight' : 'day_use';
    $payment = match (true) {
        !$guest, $n > 33 => 'none',
        $n >= 28 && $n % 2 === 0 => 'deposit',
        default => 'full',
    };
    $entry = compact('property', 'guest', 'type', 'status', 'guests', 'payment');
    if ($day !== null) $entry['day'] = $day;
    if (!$guest) $entry['manual_name'] = 'نادر غيث';
    $reservations[sprintf('stay%02d', $n)] = $entry;
}
return $reservations;
