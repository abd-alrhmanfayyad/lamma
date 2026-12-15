<?php
require_once __DIR__ . '/includes/account.php';

$next = $_GET['next'] ?? '';
$authQuery = in_array($next, ['host', 'booking'], true) ? ['next' => $next] : [];
$destination = authDestination($authQuery['next'] ?? '');
$filters = $authQuery;

if ($auth->currentUser() !== null) {
    header('Location: ' . $destination);
    exit;
}

$name = '';
$email = '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(formField('name'));
    $email = trim(formField('email'));
    $password = formField('password');
    $confirm = formField('confirm');

    $error = $auth->register($name, $email, $password, $confirm);

    if ($error === null) {
        header('Location: ' . $destination, true, 303);
        exit;
    }
}

$pageTitle = $lang['register'];
$isRegister = true;
require __DIR__ . '/includes/account-header.php';
require __DIR__ . '/includes/auth-form.php';
