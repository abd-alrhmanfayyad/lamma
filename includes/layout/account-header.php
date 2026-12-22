<?php
if (!isset($pageTitle)) {
    http_response_code(404);
    exit;
}

// Use the account layout when loading the shared header.
$isHome = false;
require __DIR__ . '/header.php';
?>
<main class="account card">
    <a href="index.php"><?= $lang['back'] ?></a>
