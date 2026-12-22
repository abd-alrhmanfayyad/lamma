<?php
/**
 * @var array $lang
 * @var string $locale
 */

if (!isset($locale)) {
    http_response_code(404);
    exit;
}

$adminPages = [
    'dashboard.php' => 'admin_nav_dashboard',
    'properties.php' => 'admin_nav_review',
    'property-list.php' => 'admin_nav_properties',
    'categories.php' => 'admin_nav_categories',
    'reservations.php' => 'admin_nav_reservations',
    'calendar.php' => 'admin_nav_calendar',
    'users.php' => 'admin_nav_users',
];
$adminScript = basename($_SERVER['SCRIPT_NAME']);
?>
<nav class="admin-edit-tabs d-flex flex-wrap" aria-label="<?= $lang['admin_nav_label'] ?>">
    <?php foreach ($adminPages as $navPage => $navLabel): ?>
        <a href="<?= $navPage ?>?lang=<?= $locale ?>" <?= $adminScript === $navPage ? 'aria-current="page"' : '' ?>><?= $lang[$navLabel] ?></a>
    <?php endforeach; ?>
</nav>
