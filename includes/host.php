<?php
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/../classes/HostProperty.php';

$user = $auth->currentUser();
if (!$user) {
    header('Location: ../login.php?next=host');
    exit;
}

$base = '../';
$isHome = false;
$listingPage = true;
$lang = array_merge($lang, require __DIR__ . "/../languages/host_$locale.php");
$host = new HostProperty($pdo);
