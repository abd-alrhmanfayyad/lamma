<?php
/** @var string $locale */

require_once __DIR__ . '/account.php';
require_once __DIR__ . '/../../classes/properties/HostProperty.php';

header('Cache-Control: no-store');
$user = $accountUser;
// Keep the host's destination so login can return to the right screen.
if (!$user) {
    $returnQuery = accountAuthQuery(['next' => $hostDestination ?? 'host'] + $_GET);
    header('Location: ../login.php?' . http_build_query($returnQuery + ['lang' => $locale]));
    exit;
}

$base = '../';
$isHome = false;
$listingPage = true;
$hostPanel = true;
$lang = array_merge($lang, require __DIR__ . "/../../languages/host_$locale.php",
    require __DIR__ . "/../../languages/dashboard_$locale.php");
$host = new HostProperty($pdo);
