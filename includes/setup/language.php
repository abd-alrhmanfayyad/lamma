<?php

require_once __DIR__ . '/session.php';

// Ignore unknown language codes so a bad link cannot reset the saved choice.
if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}

$locale = $_SESSION['lang'] ?? 'ar';

$dir = $locale === 'ar' ? 'rtl' : 'ltr';

$lang = require __DIR__ . "/../../languages/{$locale}.php";
