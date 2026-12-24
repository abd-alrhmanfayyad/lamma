<?php
/** @var string $locale */

require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/includes/favorites/favorite-intent.php';
require_once __DIR__ . '/classes/AttemptLimit.php';

$authQuery = accountAuthQuery($_GET);
$destination = authDestination($authQuery, $locale);
// Keep the return destination when the user switches languages.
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

    $limit = AttemptLimit::forVisitor();
    if ($limit->isReached('register')) {
        http_response_code(429);
        $error = 'too_many_attempts';
    } else {
        $error = $auth->register($name, $email, $password, $confirm);
    }

    if ($error === null) {
        $limit->add('register');
        // Registration starts a session, so the pending favorite now has an owner.
        finishFavoriteIntent($pdo, $authQuery, (int) $_SESSION['user_id']);
        header('Location: ' . $destination, true, 303);
        exit;
    }
}

$pageTitle = $lang['register'];
// Show the name and password confirmation fields on the shared form.
$isRegister = true;
require __DIR__ . '/includes/layout/account-header.php';
require __DIR__ . '/includes/forms/auth-form.php';
