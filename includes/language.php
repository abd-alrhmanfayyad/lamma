<?php

session_start();

if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}

$locale = $_SESSION['lang'] ?? 'ar';

$dir = $locale === 'ar' ? 'rtl' : 'ltr';

$lang = require __DIR__ . "/../languages/{$locale}.php";