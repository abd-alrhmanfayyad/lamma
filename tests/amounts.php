<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/check.php';
require_once __DIR__ . '/../classes/payments/Payment.php';

// Amounts are counted in fils: 1 JOD is 1000 fils.
foreach (['0' => 0, '2.5' => 2500, '15.125' => 15125, '9999999.999' => 9999999999, '٢٫٥' => 2500, '١٢٣٤٥٦٧٫٨٩٠' => 1234567890,
    '٢.٥' => 2500, '2٫5' => 2500] as $text => $mills) {
    check(Payment::mills((string) $text) === $mills, "$text JOD is $mills fils");
}
foreach (['', '-1', '1.', '.5', '1,5', '1.2345', '12345678', ' 1', '1 ', 'abc', '١٫٢٫٣'] as $text) {
    check(Payment::mills($text) === null, "'$text' is not an amount");
}
check(Payment::money(2500) === '2.500' && Payment::money(5) === '0.005', 'fils are written with three decimals');
