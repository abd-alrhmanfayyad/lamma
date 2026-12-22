<?php
/**
 * @var array $lang
 * @var string $locale
 */

if (!isset($locale)) {
    http_response_code(404);
    exit;
}

$adminPages = ['dashboard.php' => 'admin_nav_dashboard', 'properties.php' => 'admin_nav_review', 'categories.php' => 'admin_nav_categories'];
$adminScript = basename($_SERVER['SCRIPT_NAME']);
?>
<nav class="admin-edit-tabs d-flex flex-wrap" aria-label="<?= $lang['admin_nav_label'] ?>">
    <?php foreach ($adminPages as $page => $label): ?>
        <a href="<?= $page ?>?lang=<?= $locale ?>" <?= $adminScript === $page ? 'aria-current="page"' : '' ?>><?= $lang[$label] ?></a>
    <?php endforeach; ?>
</nav>
