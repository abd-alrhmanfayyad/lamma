<?php

require_once __DIR__ . '/../../classes/Site.php';

// Every page loads this file first, so the whole demo stays out of search results.
if (Site::isDemo()) {
    header('X-Robots-Tag: noindex, nofollow');
}

// On XAMPP, Stripe sends guests back to localhost, and a login cookie belongs to one name only.
// So always move 127.0.0.1 to localhost before session_start() and keep the query string.
if (in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
    && preg_match('/^127\.0\.0\.1(:[0-9]{1,5})?$/D', $_SERVER['HTTP_HOST'] ?? '', $host)
    && str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/')) {
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('Location: ' . $scheme . '://localhost' . ($host[1] ?? '') . $_SERVER['REQUEST_URI'], true, 302);
    exit;
}

// HttpOnly: JavaScript cannot read the cookie. Lax: other sites cannot send it with a POST, but the return from the payment page still works.
// Secure only on HTTPS, because it would break login on plain http://localhost.
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();
