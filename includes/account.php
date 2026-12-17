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

function accountAuthQuery(array $query): array
{
    $next = $query['next'] ?? '';
    if (!in_array($next, ['host', 'host-dashboard', 'host-properties', 'host-reservations', 'host-calendar', 'host-cancellation', 'host-payment-adjustment',
        'host-earnings', 'booking', 'reservations', 'payment'], true)) {
        return [];
    }
    $keys = match ($next) {
        'reservations' => ['filter', 'page'],
        'payment' => ['reservation'],
        'host-properties' => ['status'],
        'host-reservations' => ['property', 'filter', 'page'],
        'host-calendar' => ['property', 'type', 'month', 'day', 'open'],
        'host-cancellation' => ['reservation', 'day'],
        'host-payment-adjustment' => ['reservation', 'type', 'payment'],
        'host-earnings' => ['property', 'period', 'month', 'page'],
        default => [],
    };
    return ['next' => $next] + array_filter(array_intersect_key($query, array_flip($keys)), 'is_string');
}

function authDestination(array $query, string $locale): string
{
    $next = $query['next'] ?? '';
    if (in_array($next, ['reservations', 'payment'], true)) {
        unset($query['next']);
        $path = $next === 'reservations' ? 'my-reservations.php' : 'payment.php';
        return $path . '?' . http_build_query($query + ['lang' => $locale]);
    }
    if ($next === 'host') {
        return 'host/add-property.php';
    }
    $hostPath = match ($next) {
        'host-dashboard' => 'host/dashboard.php',
        'host-properties' => 'host/my-properties.php',
        'host-reservations' => 'host/reservations.php',
        'host-calendar' => 'host/calendar.php',
        'host-cancellation' => 'host/cancellation.php',
        'host-payment-adjustment' => 'host/payment-adjustment.php',
        'host-earnings' => 'host/earnings.php',
        default => null,
    };
    if ($hostPath !== null) {
        unset($query['next']);
        return $hostPath . '?' . http_build_query($query + ['lang' => $locale]);
    }
    if ($next === 'booking' && isset($_SESSION['booking_draft'])) {
        return 'property.php?' . http_build_query($_SESSION['booking_draft']['filters']) . '#booking';
    }
    return 'index.php';
}
