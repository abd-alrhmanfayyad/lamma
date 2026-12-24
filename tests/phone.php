<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/check.php';
require_once __DIR__ . '/../classes/PhoneNumber.php';

foreach (['0791234567', '079 123 4567', '079-123-4567', '(079) 1234567', '+962791234567', '00962791234567', '+9620791234567',
    '009620791234567', '+962 (0)79 123 4567', '٠٧٩١٢٣٤٥٦٧', '+٩٦٢ ٧٩ ١٢٣ ٤٥٦٧'] as $phone) {
    check(PhoneNumber::clean($phone) === '+962791234567', "$phone is saved as +962791234567");
}
check(PhoneNumber::clean('0771234567') === '+962771234567' && PhoneNumber::clean('0781234567') === '+962781234567',
    '077 and 078 are Jordanian mobiles too');
check(PhoneNumber::clean('+962791234567') === PhoneNumber::clean(PhoneNumber::clean('0791234567')), 'a clean number stays the same');

foreach (['+44 20 7946 0958' => '+442079460958', '00442079460958' => '+442079460958', '+12345678' => '+12345678',
    '+123456789012345' => '+123456789012345'] as $phone => $clean) {
    check(PhoneNumber::clean($phone) === $clean, "$phone is a foreign number");
}

foreach (['' => 'an empty number', '   ' => 'only spaces', '- - -' => 'only hyphens', '()' => 'only brackets', '+' => 'only a plus',
    '1111111' => '1111111', '123' => '123', '0751234567' => '075', '0691234567' => '069', '079123456' => 'one digit short', '07912345678' => 'one digit long',
    '+96279123456' => 'one digit short with +962', '+9627912345678' => 'one digit long with +962',
    '0096279123456' => 'one digit short with 00962', '+96207912345678' => 'one digit long with +9620',
    '+962751234567' => '075 with +962', '+96265001234' => 'a Jordanian landline', '+96200791234567' => 'two zeros after +962',
    '791234567' => 'no 0 at the start', '962791234567' => 'a country code without +', '442079460958' => 'a foreign number without +',
    '+0791234567' => 'a country code that starts with 0', '000791234567' => 'three zeros', '+1234567' => 'a foreign number with 7 digits',
    '+1234567890123456' => 'a foreign number with 16 digits', '++962791234567' => 'two plus signs', '079+1234567' => 'a plus in the middle',
    '07900abc00' => 'letters', 'abc' => 'only letters', '0791234567x' => 'a letter at the end', '079.123.4567' => 'dots',
    "0791234567\xff" => 'broken text'] as $phone => $label) {
    // PHP turns array keys such as "123" into integers.
    check(PhoneNumber::clean((string) $phone) === null, "$label is refused");
}
