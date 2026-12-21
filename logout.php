<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
require_once __DIR__ . '/includes/setup/account.php';
$auth->logout();
header('Location: index.php', true, 303);
exit;
