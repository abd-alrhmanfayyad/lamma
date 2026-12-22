<?php
/** @var string $locale */

$notificationEndpoint = true;
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

$respond = static function (array $result, int $status = 200): never {
    http_response_code($status);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
};

try {
    require_once __DIR__ . '/includes/setup/account.php';
    require_once __DIR__ . '/classes/notifications/NotificationInbox.php';
    if (!$accountUser) {
        $respond(['error' => 'sign_in'], 401);
    }
    $inbox = new NotificationInbox($pdo, (int) $accountUser['id'], $accountUser['role'] === 'admin');
    $method = $_SERVER['REQUEST_METHOD'];
    $number = static fn ($value): int|false => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($method === 'GET') {
        $state = $_GET['state'] ?? 'all';
        $group = $_GET['group'] ?? 'all';
        $before = isset($_GET['before']) ? $number($_GET['before']) : 0;
        $view = $_GET['view'] ?? 'count';
        if (!in_array($state, ['all', 'unread'], true) || !in_array($view, ['count', 'preview', 'page'], true)
            || !in_array($group, ['all', ...array_keys(NotificationInbox::GROUPS)], true) || $before === false) {
            $respond(['error' => 'invalid'], 400);
        }
        session_write_close();
        $status = $inbox->status();
        $respond($view === 'count' ? $status : $status + $inbox->page(
            $state, $group, $before, $view === 'preview' ? 5 : 20, $locale
        ));
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        $respond(['error' => 'invalid'], 405);
    }

    $action = formField('action');
    // Stop at the last unread ID the client actually saw.
    if ($action === 'read_all') {
        $snapshot = $number(formField('snapshot'));
        if (!$snapshot) {
            $respond(['error' => 'invalid'], 400);
        }
        $inbox->markAll($snapshot);
        $respond($inbox->status());
    }
    $id = $number(formField('id'));
    if (!$id || !in_array($action, ['read', 'unread', 'open'], true)) {
        $respond(['error' => 'invalid'], 400);
    }
    if ($action === 'open') {
        $url = $inbox->open($id, $locale);
        $respond($inbox->status() + ['url' => $url]);
    }
    $inbox->setRead($id, $action === 'read');
    $respond($inbox->status());
} catch (PDOException $error) {
    error_log('Notification request failed: ' . $error->getCode());
    $respond(['error' => 'unavailable'], 503);
}
