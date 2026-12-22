<?php

// The sandbox comes back to 127.0.0.1, but the login cookie belongs to localhost.
// Redirect before session_start() and keep the callback's query string.
if (in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
    && preg_match('/^127\.0\.0\.1(:[0-9]{1,5})?$/D', $_SERVER['HTTP_HOST'] ?? '', $host)
    && str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/')) {
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('Location: ' . $scheme . '://localhost' . ($host[1] ?? '') . $_SERVER['REQUEST_URI'], true, 302);
    exit;
}

session_start();
