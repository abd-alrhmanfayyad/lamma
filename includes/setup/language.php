<?php

// MyFatoorah accepts the loopback IP for its callback. Return to the local
// site's cookie origin before opening a session, including on that callback.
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

if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}

$locale = $_SESSION['lang'] ?? 'ar';

$dir = $locale === 'ar' ? 'rtl' : 'ltr';

$lang = require __DIR__ . "/../../languages/{$locale}.php";
