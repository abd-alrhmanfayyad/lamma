<?php
/** @var string $locale */

$favoriteEndpoint = true;
require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/includes/favorites/favorite-intent.php';

header('Cache-Control: no-store');
$propertyId = filter_input(INPUT_POST, 'property_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action = formField('action');
$return = favoriteReturnUrl(formField('page'), $propertyId ?: 0, $_POST, $locale);
// The same form works with fetch and with a regular page submission.
$respond = static function (int $status, array $payload) use ($return): never {
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload);
    } else {
        header('Location: ' . ($payload['redirect'] ?? $return), true, 303);
        if (isset($payload['error'])) {
            $_SESSION['favorite_notice'] = $payload['error'];
        }
    }
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if ($action === 'state' && $accountUser !== null) {
    $respond(200, ['ids' => (new Favorite($pdo))->visibleIds((int) $accountUser['id'])]);
}
if (!$propertyId || !in_array($action, ['add', 'remove'], true)) {
    $respond(400, ['error' => 'favorite_failed']);
}

if ($accountUser === null) {
    if ($action !== 'add') {
        $respond(401, ['error' => 'favorite_failed']);
    }
    $token = bin2hex(random_bytes(16));
    // Tie this save request to the login link we are about to send.
    $_SESSION['favorite_intent'] = [
        'property_id' => $propertyId,
        'return' => $return,
        'token' => $token,
        'expires_at' => time() + 1800,
    ];
    $respond(200, ['redirect' => 'login.php?' . http_build_query([
        'next' => 'favorite', 'intent' => $token, 'lang' => $locale,
    ])]);
}

$favorites = new Favorite($pdo);
$userId = (int) $accountUser['id'];
try {
    if ($action === 'remove') {
        $favorites->remove($userId, $propertyId);
        $respond(200, ['saved' => false]);
    }
    if (!$favorites->add($userId, $propertyId)) {
        $respond(404, ['error' => 'favorite_unavailable']);
    }
    $respond(200, ['saved' => true]);
} catch (PDOException $error) {
    error_log('Favorite update failed: ' . $error->getCode());
    $respond(500, ['error' => 'favorite_failed']);
}
