<?php
/**
 * @var array|null $accountUser
 * @var array $lang
 * @var string $locale
 * @var PDO $pdo
 * @var string $dir
 * @var string $pageTitle
 */

if (!isset($auth)) {
    http_response_code(404);
    exit;
}

$currentUser = $user ?? $accountUser;
$lang = array_merge($lang, require __DIR__ . "/../../languages/dashboard_$locale.php");
$hostPanel = $hostPanel ?? false;
$ownsPlace = false;
// Inside the host panel, the menu only needs a link back to browsing.
if ($currentUser && !$hostPanel) {
    require_once __DIR__ . '/../../classes/properties/HostProperty.php';
    $ownsPlace = (new HostProperty($pdo))->hasListings((int) $currentUser['id']);
}
$isAdmin = $currentUser && $currentUser['role'] === 'admin';
$primaryLinks = [];
if ($hostPanel) {
    $primaryLinks['back_browsing'] = 'index.php';
} else {
    if ($currentUser) {
        $primaryLinks['my_reservations'] = 'my-reservations.php';
        $primaryLinks['my_favorites'] = 'my-favorites.php';
    }
    if ($isAdmin) {
        $primaryLinks['admin_panel'] = 'admin/dashboard.php';
    }
    if ($ownsPlace && !$isAdmin) {
        $primaryLinks['host_dashboard'] = 'host/dashboard.php';
    } elseif (!$ownsPlace && (!$currentUser || $currentUser['can_list_properties'])) {
        $primaryLinks['host'] = 'host/add-property.php';
    }
}
$base = $base ?? '';
$path = $_SERVER['SCRIPT_NAME'] ?? '';
$script = basename($path);
$currentPage = $base === '../' ? basename(dirname($path)) . '/' . $script : $script;
$brandPage = $hostPanel ? 'host/dashboard.php' : 'index.php';
$pageState = static fn (string $target): string => $currentPage === $target ? ' aria-current="page"' : '';
$style = $style ?? ($isHome ? 'home' : 'account');
if (!empty($listingPage)) {
    $style = 'host';
}
// Keep the current filters when switching languages.
$languageLink = $filters ?? [];
$otherLocale = $locale === 'ar' ? 'en' : 'ar';
$languageLink['lang'] = $otherLocale;
$authSuffix = '?' . http_build_query(['lang' => $locale] + ($authQuery ?? []));
// Changing a file gives it a new URL so browsers pick up the update.
$asset = static fn (string $path): string => $base . $path . '?v=' . filemtime(dirname(__DIR__, 2) . '/' . $path);
if ($currentUser && !isset($notificationText)) {
    $notificationText = require __DIR__ . "/../../languages/notifications_$locale.php";
}

function icon(string $name): void
{
    global $base;
    echo '<svg class="icon" aria-hidden="true"><use href="' . $base . 'assets/images/icons.svg#' . $name . '"></use></svg>';
}
?>
<!doctype html>
<html lang="<?= $locale ?>" dir="<?= $dir ?>" data-date-locale="<?= $lang['date_locale'] ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escapeHtml($pageTitle) ?> | <?= $lang['site_title'] ?></title>
    <link rel="icon" href="<?= $base ?>assets/images/lamma.svg">
    <script src="<?= $asset('assets/js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= $asset('assets/vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= $asset('assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= $asset("assets/css/$style.css") ?>">
    <?php if (isset($lang['rv_title'])): ?>
        <?php require_once __DIR__ . '/../reviews/review-display.php'; ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/reviews.css') ?>">
        <?php if ($style !== 'home'): ?>
            <script src="<?= $asset('assets/js/reviews.js') ?>" defer></script>
        <?php endif; ?>
    <?php endif; ?>
    <script src="<?= $asset('assets/js/errors.js') ?>" defer
            data-validation="<?= escapeHtml(json_encode($lang['validation'], JSON_UNESCAPED_UNICODE)) ?>"></script>
    <?php if (isset($favoritePage)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/favorites.css') ?>">
        <script src="<?= $asset('assets/js/favorites.js') ?>" defer></script>
    <?php endif; ?>
    <?php if ($hostPanel || !empty($metricCards)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/dashboard.css') ?>">
    <?php endif; ?>
    <?php if ($hostPanel): ?>
        <script src="<?= $asset('assets/js/number-step.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (!empty($adminPage)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/admin.css') ?>">
    <?php elseif (!empty($propertyEditForm)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/property-edit.css') ?>">
    <?php elseif (!empty($editReady)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/property-requests.css') ?>">
    <?php endif; ?>
    <?php if (in_array($hostSection ?? '', ['calendar.php', 'reservations.php', 'dashboard.php', 'payment.php', 'cancellation.php', 'payment-adjustment.php'], true)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/host-payment.css') ?>">
    <?php endif; ?>
    <?php if (in_array($hostSection ?? '', ['calendar.php', 'reservations.php', 'dashboard.php', 'payment.php', 'payment-adjustment.php'], true)): ?>
        <script src="<?= $asset('assets/js/host-dialog.js') ?>" defer></script>
        <script src="<?= $asset('assets/js/host-payment.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (in_array($hostSection ?? '', ['calendar.php', 'reservations.php'], true)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/host-calendar.css') ?>">
        <script src="<?= $asset('assets/js/host-booking-dialog.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (($hostSection ?? '') === 'calendar.php'): ?>
        <script src="<?= $asset('assets/js/host-calendar.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (in_array($hostSection ?? '', ['my-properties.php', 'reservations.php', 'earnings.php'], true)): ?>
        <script src="<?= $asset('assets/js/host-filters.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (!empty($usesMap)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/vendor/leaflet/leaflet.css') ?>">
        <link rel="stylesheet" href="<?= $asset('assets/css/map.css') ?>">
        <script src="<?= $asset('assets/vendor/leaflet/leaflet.js') ?>" defer></script>
        <script src="<?= $asset('assets/js/map.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (!empty($photos)): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/photo-viewer.css') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= $asset('assets/css/errors.css') ?>">
    <link rel="stylesheet" href="<?= $asset('assets/css/header.css') ?>">
    <script src="<?= $asset('assets/js/header.js') ?>" defer></script>
    <?php if ($currentUser): ?>
        <link rel="stylesheet" href="<?= $asset('assets/css/notifications.css') ?>">
        <script src="<?= $asset('assets/js/notifications.js') ?>" defer></script>
    <?php endif; ?>
</head>
<body>
<header class="navbar container <?= $hostPanel ? 'host-navbar' : '' ?>">
    <a class="brand" href="<?= $base . $brandPage ?>?lang=<?= $locale ?>" aria-label="<?= $lang[$hostPanel ? 'host_dashboard' : 'home'] ?>"<?= $pageState($brandPage) ?>>
        <img src="<?= $base ?>assets/images/lamma.svg" width="52" height="46" alt="">
        <?= $lang['site_title'] ?>
    </a>

    <nav class="header-actions">
        <?php foreach ($primaryLinks as $label => $path): ?>
            <?php if ($label !== 'my_favorites'): ?>
                <a class="desktop d-none d-xl-flex header-link" href="<?= $base . $path ?>?lang=<?= $locale ?>"<?= $pageState($path) ?>><?= $lang[$label] ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="header-tools d-flex align-items-center">
            <?php if (isset($primaryLinks['my_favorites'])): ?>
                <a class="desktop d-none d-xl-flex header-link favorites-link" href="<?= $base . $primaryLinks['my_favorites'] ?>?lang=<?= $locale ?>"
                   aria-label="<?= escapeHtml($lang['my_favorites']) ?>"
                   title="<?= escapeHtml($lang['my_favorites']) ?>"<?= $pageState($primaryLinks['my_favorites']) ?>>
                    <?php icon('heart'); ?>
                </a>
            <?php endif; ?>
            <?php if ($currentUser) require __DIR__ . '/notification-bell.php'; ?>
            <a class="language" href="?<?= escapeHtml(http_build_query($languageLink)) ?>" hreflang="<?= $otherLocale ?>" aria-label="<?= $lang['switch_language'] ?>">
                <?php icon('globe'); ?> <bdi lang="<?= $otherLocale ?>"><?= $otherLocale === 'en' ? 'EN' : 'عربي' ?></bdi>
            </a>
            <button type="button" id="theme" aria-label="<?= $lang['theme'] ?>" aria-pressed="false">
                <?php icon('moon'); icon('sun'); ?>
            </button>
        </div>
        <?php if (!$currentUser): ?>
            <a class="desktop d-none d-xl-flex header-link" href="<?= $base ?>login.php<?= escapeHtml($authSuffix) ?>"<?= $pageState('login.php') ?>><?= $lang['login'] ?></a>
            <a class="desktop d-none d-xl-flex btn btn-primary" href="<?= $base ?>register.php<?= escapeHtml($authSuffix) ?>"<?= $pageState('register.php') ?>><?= $lang['register'] ?></a>
        <?php endif; ?>

        <details class="menu <?= $currentUser ? '' : 'd-xl-none' ?>">
            <summary aria-label="<?= $lang['menu'] ?>">
                <?php if ($currentUser): ?>
                    <span class="avatar d-grid"><?= escapeHtml(mb_substr($currentUser['name'], 0, 1)) ?></span>
                    <bdi class="d-none d-xl-block"><?= escapeHtml($currentUser['name']) ?></bdi>
                    <?php icon('down'); ?>
                <?php else: ?>
                    <?php icon('menu'); ?>
                <?php endif; ?>
            </summary>
            <div class="dropdown">
<?php /* Reuse the desktop links in the mobile menu. */ ?>
                <?php if ($primaryLinks): ?>
                    <div class="mobile-menu d-xl-none">
                        <?php foreach ($primaryLinks as $label => $path): ?>
                            <a href="<?= $base . $path ?>?lang=<?= $locale ?>"<?= $pageState($path) ?>>
                                <?php if ($label === 'my_favorites') icon('heart'); ?>
                                <?= $lang[$label] ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($currentUser): ?>
                    <div class="menu-identity d-grid">
                        <strong dir="auto"><?= escapeHtml($currentUser['name']) ?></strong>
                        <bdi><?= escapeHtml($currentUser['email']) ?></bdi>
                    </div>
                    <a href="<?= $base ?>profile.php?lang=<?= $locale ?>"<?= $pageState('profile.php') ?>><?= $lang['account'] ?></a>
                    <?php if ($isAdmin && $ownsPlace): ?>
                        <a href="<?= $base ?>host/dashboard.php?lang=<?= $locale ?>"<?= $pageState('host/dashboard.php') ?>><?= $lang['host_dashboard'] ?></a>
                    <?php endif; ?>
                    <form action="<?= $base ?>logout.php" method="post">
                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                        <button><?= $lang['logout'] ?></button>
                    </form>
                <?php else: ?>
                    <a href="<?= $base ?>login.php<?= escapeHtml($authSuffix) ?>"<?= $pageState('login.php') ?>><?= $lang['login'] ?></a>
                    <a href="<?= $base ?>register.php<?= escapeHtml($authSuffix) ?>"<?= $pageState('register.php') ?>><?= $lang['register'] ?></a>
                <?php endif; ?>
            </div>
        </details>
    </nav>
</header>
