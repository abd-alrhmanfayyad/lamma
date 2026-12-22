<?php
/** @var string $locale */

require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/includes/favorites/favorite-intent.php';

$authQuery = accountAuthQuery($_GET);
$destination = authDestination($authQuery, $locale);
// Keep the return destination when the user switches languages.
$filters = $authQuery;

if ($accountUser !== null) {
    header('Location: ' . $destination);
    exit;
}

$email = '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Trim the email only. Spaces are part of the submitted password.
    $email = trim(formField('email'));
    $password = formField('password');

    $error = $auth->login($email, $password);

    if ($error === null) {
        // Save any pending favorite now that we have a user ID.
        finishFavoriteIntent($pdo, $authQuery, (int) $_SESSION['user_id']);
        // Follow the redirect with GET so a refresh won't resubmit the form.
        header('Location: ' . $destination, true, 303);
        exit;
    }
}

$pageTitle = $lang['login'];
$isRegister = false;
require __DIR__ . '/includes/layout/account-header.php';
require __DIR__ . '/includes/forms/auth-form.php';
