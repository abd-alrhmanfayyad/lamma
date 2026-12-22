<?php
// Opening the logout URL directly should leave the session alone.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

// account.php checks the form's CSRF token before logout runs.
require_once __DIR__ . '/includes/setup/account.php';
$auth->logout();

header('Location: index.php', true, 303);
exit;
