<?php

// The language file starts the session and selects the language.
require_once __DIR__ . '/language.php';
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

// Keep the original HTTP status when a request ends before the layout is available.
function showPageError(string $message): never
{
    global $lang, $locale, $dir;
    $base = in_array(basename(dirname($_SERVER['SCRIPT_NAME'])), ['host', 'admin'], true) ? '../' : '';
    ?>
    <!doctype html>
    <html lang="<?= $locale ?>" dir="<?= $dir ?>">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= escapeHtml($lang['site_title']) ?></title>
        <script src="<?= $base ?>assets/js/theme.js"></script>
        <link rel="stylesheet" href="<?= $base ?>assets/css/style.css">
        <link rel="stylesheet" href="<?= $base ?>assets/css/errors.css">
        <script src="<?= $base ?>assets/js/errors.js" defer
                data-validation="<?= escapeHtml(json_encode($lang['validation'], JSON_UNESCAPED_UNICODE)) ?>"></script>
    </head>
    <body>
        <main class="error-page">
            <p role="alert"><?= escapeHtml($message) ?></p>
            <a href="<?= $base ?>index.php?lang=<?= $locale ?>"><?= escapeHtml($lang['home']) ?></a>
        </main>
    </body>
    </html>
    <?php
    exit;
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Treat missing fields and array inputs like name[] as empty strings.
function formField(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }

    return $value;
}

// Keep only the parameters needed to resume this page after sign-in.
function accountAuthQuery(array $query): array
{
    $next = $query['next'] ?? '';
    if (!in_array($next, ['host', 'host-dashboard', 'host-properties', 'host-reservations', 'host-calendar', 'host-cancellation', 'host-payment-adjustment',
        'host-earnings', 'booking', 'reservations', 'payment', 'favorite', 'favorites', 'notifications'], true)) {
        return [];
    }
    $keys = match ($next) {
        'favorite' => ['intent'],
        'reservations' => ['filter', 'page'],
        'payment' => ['reservation'],
        'host-properties' => ['status'],
        'host-reservations' => ['property', 'filter', 'page', 'reservation'],
        'host-calendar' => ['property', 'type', 'month', 'day', 'open'],
        'host-cancellation' => ['reservation', 'day'],
        'host-payment-adjustment' => ['reservation', 'type', 'payment'],
        'host-earnings' => ['property', 'period', 'month', 'page'],
        default => [],
    };
    return ['next' => $next] + array_filter(array_intersect_key($query, array_flip($keys)), 'is_string');
}

// Match the sign-in link to the pending favorite saved in this session.
function activeFavoriteIntent(array $query): ?array
{
    $intent = $_SESSION['favorite_intent'] ?? null;
    if (($query['next'] ?? '') !== 'favorite' || $intent === null || $intent['expires_at'] < time()) {
        return null;
    }
    return hash_equals($intent['token'], $query['intent'] ?? '') ? $intent : null;
}

// Resolve a known page name here so the form never supplies a redirect URL.
function authDestination(array $query, string $locale): string
{
    $next = $query['next'] ?? '';
    if ($next === 'favorite') {
        $intent = activeFavoriteIntent($query);
        return $intent === null ? 'index.php?lang=' . $locale
            : preg_replace('/([?&]lang=)(ar|en)(?=[&#]|$)/', '${1}' . $locale, $intent['return'], 1);
    }
    if ($next === 'favorites') {
        return 'my-favorites.php?lang=' . $locale;
    }
    if ($next === 'notifications') {
        return 'notifications.php?lang=' . $locale;
    }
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
