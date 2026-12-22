<?php

// The first list belongs to guest01, the second to guest02, and so on.
$choices = [
    ['sukun', 'sindian', 'nakheel', 'tilal'], ['yasmin', 'wadi', 'reef'],
    ['dabab', 'sindian'], ['ghurub', 'marjan'], ['zaytoun', 'reef'],
    ['marjan', 'sukun'], ['tilal', 'layl'], ['layl', 'yasmin'],
    ['reef', 'wadi'], ['sindian', 'dabab'], ['sukun', 'ghurub'],
    ['dabab', 'tilal'], ['nakheel'], ['ghurub'], ['layl'], ['marjan'],
    ['yasmin'], ['wadi'], ['reef'], ['zaytoun'],
];
$favorites = [];
foreach ($choices as $index => $keys) {
    $guest = sprintf('guest%02d', $index + 1);
    foreach ($keys as $property) {
        $favorites[] = compact('guest', 'property');
    }
}
return $favorites;
