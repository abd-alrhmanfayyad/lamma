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

$email = '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim(formField('email'));
    $password = formField('password');

    $error = $auth->login($email, $password);

    if ($error === null) {
        finishFavoriteIntent($pdo, $authQuery, (int) $_SESSION['user_id']);
        header('Location: ' . $destination, true, 303);
        exit;
    }
}

$pageTitle = $lang['login'];
$isRegister = false;
require __DIR__ . '/includes/layout/account-header.php';
require __DIR__ . '/includes/forms/auth-form.php';
