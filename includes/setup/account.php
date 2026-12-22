<?php

// The language file starts the session and selects the language.
require_once __DIR__ . '/language.php';
require_once __DIR__ . '/login-redirect.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../../classes/Database.php';
require_once __DIR__ . '/../../classes/accounts/User.php';
require_once __DIR__ . '/../../classes/accounts/Auth.php';

$accountText = require __DIR__ . "/../../languages/account_$locale.php";
$lang = array_merge($lang, $accountText);

$db = new Database();
$pdo = $db->connect();
$users = new User($pdo);
$auth = new Auth($users);
// Guests and users with an expired session both get null.
$accountUser = $auth->currentUser();

// Forms in other tabs can reuse this token until the session rotates.
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = formField('csrf');
    if (!hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        // Review forms expect a message, while favorites and notifications use an error key.
        if (!empty($reviewJson)) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            echo json_encode(['key' => 'expired', 'success' => false, 'message' => $lang['expired']]);
            exit;
        }
        if (!empty($notificationEndpoint)
            || (!empty($favoriteEndpoint) && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json'))) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            echo json_encode(['error' => 'expired']);
            exit;
        }
        showPageError($lang['expired']);
    }
}
