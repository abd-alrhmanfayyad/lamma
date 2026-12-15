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

$email = '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim(formField('email'));
    $password = formField('password');

    $error = $auth->login($email, $password);

    if ($error === null) {
        header('Location: ' . $destination, true, 303);
        exit;
    }
}

$pageTitle = $lang['login'];
$isRegister = false;
require __DIR__ . '/includes/account-header.php';
require __DIR__ . '/includes/auth-form.php';
