<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/check.php';
require_once __DIR__ . '/../classes/Site.php';
require_once __DIR__ . '/../classes/AttemptLimit.php';
require_once __DIR__ . '/../database/seeders/SeedFixtures.php';

$example = require __DIR__ . '/../config/site.example.php';
$demoGuest = SeedFixtures::email('guest01');
Site::useSettings($example);
check(Site::url('index.php') === 'https://lamma.example.com/index.php' && Site::isDemo(), 'the example is a demo over HTTPS');
check(Site::isSharedAccount($demoGuest) && Site::isSharedAccount(SeedFixtures::email('host05')),
    'the demo accounts of the seeder are locked on the demo');
check(!Site::isSharedAccount('sara@example.test'), 'accounts that visitors create stay open');
check(!Site::hasSatelliteMap(), 'a demo without an Esri key has no satellite map');
Site::useSettings(['esri_key' => 'test-key'] + $example);
check(Site::hasSatelliteMap() && Site::esriKey() === 'test-key', 'a demo with an Esri key has the satellite map');

// From here on, all tests use the settings of XAMPP.
Site::useSettings([]);
check(Site::url('index.php') === 'http://localhost/reservation-system/index.php' && !Site::isDemo(),
    'XAMPP needs no site settings');
check(!Site::isSharedAccount($demoGuest), 'the demo accounts are not locked on XAMPP');
check(Site::hasSatelliteMap() && Site::esriKey() === '', 'XAMPP shows the satellite map without a key');

$file = tempnam(sys_get_temp_dir(), 'lamma');
try {
    $visitor = new AttemptLimit($file, '192.0.2.1');
    $other = new AttemptLimit($file, '192.0.2.2');
    $visitor->add('login', 9);
    check(!$visitor->isReached('login'), 'nine wrong passwords are allowed');
    $visitor->add('login');
    check($visitor->isReached('login'), 'the tenth one closes the sign-in');
    check(!$visitor->isReached('register') && !$other->isReached('login'), 'other actions and visitors stay open');
    $visitor->add('photos', 60);
    check(!$visitor->photosAllowed() && $other->photosAllowed(), 'photos have their own limit');

    // Pretend that everything happened 16 minutes ago.
    $entries = array_map(static fn (array $entry): array => [$entry[0], $entry[1], $entry[2] - 960],
        json_decode(file_get_contents($file), true));
    file_put_contents($file, json_encode($entries));
    check(!$visitor->isReached('login') && !$visitor->photosAllowed(), 'sign-in opens again after 15 minutes, photos later');

    file_put_contents($file, 'broken');
    check(!$visitor->isReached('login'), 'a broken file does not block anyone');
} finally {
    unlink($file);
}
