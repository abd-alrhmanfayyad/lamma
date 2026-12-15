<?php

// The language file starts the session and selects the language.
require_once __DIR__ . '/language.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Auth.php';

$accountText = require __DIR__ . "/../languages/account_$locale.php";
$lang = array_merge($lang, $accountText);

$db = new Database();
$pdo = $db->connect();
$users = new User($pdo);
$auth = new Auth($users);

// Check the session token on every form submission.
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = formField('csrf');
    if (!hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        exit(escapeHtml($lang['expired']));
    }
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formField(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }

    return $value;
}

function authDestination(string $next): string
{
    if ($next === 'host') {
        return 'host/add-property.php';
    }
    if ($next === 'booking' && isset($_SESSION['booking_draft'])) {
        return 'property.php?' . http_build_query($_SESSION['booking_draft']['filters']) . '#booking';
    }
    return 'index.php';
}
