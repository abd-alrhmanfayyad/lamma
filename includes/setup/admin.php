<?php
/** @var string $locale */

require_once __DIR__ . '/account.php';
require_once __DIR__ . '/../../classes/properties/ListingReview.php';
require_once __DIR__ . '/../../classes/property-edits/PropertyEditRequest.php';

header('Cache-Control: private, no-store');
$user = $accountUser;
if (!$user) {
    header('Location: ../login.php');
    exit;
}

$lang = array_merge(
    $lang,
    require __DIR__ . "/../../languages/host_$locale.php",
    require __DIR__ . "/../../languages/admin_$locale.php"
);
// A signed-in user without the admin role gets a translated error.
if ($user['role'] !== 'admin') {
    http_response_code(403);
    showPageError($lang['admin_only']);
}

$base = '../';
$isHome = false;
$listingPage = true;
$review = new ListingReview($pdo);
$edits = new PropertyEditRequest($pdo);
$editHistory = new PropertyEditHistory($pdo);
