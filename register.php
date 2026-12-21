<?php
/** @var string $locale */

require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/includes/favorites/favorite-intent.php';

$authQuery = accountAuthQuery($_GET);
$destination = authDestination($authQuery, $locale);
$filters = $authQuery;

if ($accountUser !== null) {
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
        finishFavoriteIntent($pdo, $authQuery, (int) $_SESSION['user_id']);
        header('Location: ' . $destination, true, 303);
        exit;
    }
}

$pageTitle = $lang['register'];
$isRegister = true;
require __DIR__ . '/includes/layout/account-header.php';
require __DIR__ . '/includes/forms/auth-form.php';
