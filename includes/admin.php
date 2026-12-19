<?php
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/../classes/ListingReview.php';
require_once __DIR__ . '/../classes/PropertyEditRequest.php';

$user = $auth->currentUser();
if (!$user) {
    header('Location: ../login.php');
    exit;
}

$lang = array_merge(
    $lang,
    require __DIR__ . "/../languages/host_$locale.php",
    require __DIR__ . "/../languages/admin_$locale.php"
);
if ($user['role'] !== 'admin') {
    http_response_code(403);
    showPageError($lang['admin_only']);
}

$base = '../';
$isHome = false;
$listingPage = true;
$review = new ListingReview($pdo);
$edits = new PropertyEditRequest($pdo);
