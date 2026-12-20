<?php
if (!isset($auth)) {
    http_response_code(404);
    exit;
}

$currentUser = $user ?? $accountUser;
$lang = array_merge($lang, require __DIR__ . "/../languages/dashboard_$locale.php");
$hostPanel = $hostPanel ?? false;
$ownsPlace = false;
if ($currentUser && !$hostPanel) {
    require_once __DIR__ . '/../classes/HostProperty.php';
    $ownsPlace = (new HostProperty($pdo))->hasListings((int) $currentUser['id']);
}
$isAdmin = $currentUser && $currentUser['role'] === 'admin';
$primaryLinks = [];
$priceAlerts = [];
$priceNotice = '';
if ($hostPanel) {
    $primaryLinks['back_browsing'] = 'index.php';
} else {
    if ($currentUser) {
        $primaryLinks['my_reservations'] = 'my-reservations.php';
        $primaryLinks['my_favorites'] = 'my-favorites.php';
        require_once __DIR__ . '/../classes/FavoritePriceAlert.php';
        $priceAlerts = (new FavoritePriceAlert($pdo))->forUser((int) $currentUser['id'], ($favoritePage ?? '') !== 'favorites');
        if ($priceAlerts) {
            $noticeLabel = escapeHtml($lang['price_drop_notice']);
            $priceNotice = '<span class="price-notice" data-price-notice role="img" title="' . $noticeLabel
                . '" aria-label="' . $noticeLabel . '"></span>';
        }
    }
    if ($isAdmin) {
        $primaryLinks['admin_panel'] = 'admin/properties.php';
    }
    if ($ownsPlace && !$isAdmin) {
        $primaryLinks['host_dashboard'] = 'host/dashboard.php';
    } elseif (!$ownsPlace && (!$currentUser || $currentUser['can_list_properties'])) {
        $primaryLinks['host'] = 'host/add-property.php';
    }
}
$currentLink = ($favoritePage ?? null) === 'favorites' ? 'my_favorites' : null;
$base = $base ?? '';
$style = $style ?? ($isHome ? 'home' : 'account');
if (!empty($listingPage)) {
    $style = 'host';
}
$languageLink = $filters ?? [];
$languageLink['lang'] = $locale === 'ar' ? 'en' : 'ar';
$authSuffix = !empty($authQuery) ? '?' . http_build_query($authQuery) : '';
$hostAsset = static fn (string $path): string => $base . $path . '?v=' . filemtime(__DIR__ . '/../' . $path);

function icon(string $name): void
{
    global $base;
    echo '<svg class="icon" aria-hidden="true"><use href="' . $base . 'assets/images/icons.svg#' . $name . '"></use></svg>';
}
?>
<!doctype html>
<html lang="<?= $locale ?>" dir="<?= $dir ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escapeHtml($pageTitle) ?> | <?= $lang['site_title'] ?></title>
    <link rel="icon" href="<?= $base ?>assets/images/lamma.svg">
    <script src="<?= $base ?>assets/js/theme.js"></script>
    <link rel="stylesheet" href="<?= $hostAsset('assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= $style === 'home' ? $hostAsset('assets/css/home.css') : $base . 'assets/css/' . $style . '.css' ?>">
    <?php if (isset($lang['rv_title'])): ?>
        <?php require_once __DIR__ . '/review-display.php'; ?>
        <link rel="stylesheet" href="<?= $hostAsset('assets/css/reviews.css') ?>">
        <?php if ($style !== 'home'): ?>
            <script src="<?= $hostAsset('assets/js/reviews.js') ?>" defer></script>
        <?php endif; ?>
    <?php endif; ?>
    <script src="<?= $hostAsset('assets/js/errors.js') ?>" defer
            data-validation="<?= escapeHtml(json_encode($lang['validation'], JSON_UNESCAPED_UNICODE)) ?>"></script>
    <?php if (isset($favoritePage)): ?>
        <link rel="stylesheet" href="<?= $hostAsset('assets/css/favorites.css') ?>">
        <script src="<?= $hostAsset('assets/js/favorites.js') ?>" defer></script>
    <?php endif; ?>
    <?php if ($hostPanel): ?>
        <link rel="stylesheet" href="<?= $hostAsset('assets/css/dashboard.css') ?>">
        <script src="<?= $hostAsset('assets/js/number-step.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (!empty($adminEditsPage)): ?>
        <link rel="stylesheet" href="<?= $hostAsset('assets/css/admin-edits.css') ?>">
    <?php elseif (!empty($propertyEditForm)): ?>
        <link rel="stylesheet" href="<?= $hostAsset('assets/css/property-edit.css') ?>">
    <?php elseif (!empty($editReady)): ?>
        <link rel="stylesheet" href="<?= $hostAsset('assets/css/property-requests.css') ?>">
    <?php endif; ?>
    <?php if (in_array($hostSection ?? '', ['calendar.php', 'reservations.php', 'dashboard.php', 'payment.php', 'cancellation.php', 'payment-adjustment.php'], true)): ?>
        <link rel="stylesheet" href="<?= $hostAsset('assets/css/host-payment.css') ?>">
    <?php endif; ?>
    <?php if (in_array($hostSection ?? '', ['calendar.php', 'reservations.php', 'dashboard.php', 'payment.php', 'payment-adjustment.php'], true)): ?>
        <script src="<?= $hostAsset('assets/js/host-payment.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (in_array($hostSection ?? '', ['calendar.php', 'reservations.php'], true)): ?>
        <link rel="stylesheet" href="<?= $hostAsset('assets/css/host-calendar.css') ?>">
        <script src="<?= $hostAsset('assets/js/host-calendar.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (in_array($hostSection ?? '', ['my-properties.php', 'reservations.php', 'earnings.php'], true)): ?>
        <script src="<?= $hostAsset('assets/js/host-filters.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (!empty($photos)): ?>
        <link rel="stylesheet" href="<?= $base ?>assets/css/photo-viewer.css">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= $hostAsset('assets/css/errors.css') ?>">
    <script src="<?= $base ?>assets/js/header.js" defer></script>
</head>
<body>
<header class="navbar container <?= $hostPanel ? 'host-navbar' : '' ?>">
    <a class="brand" href="<?= $base ?><?= $hostPanel ? 'host/dashboard.php' : 'index.php' ?>?lang=<?= $locale ?>" aria-label="<?= $lang[$hostPanel ? 'host_dashboard' : 'home'] ?>">
        <img src="<?= $base ?>assets/images/lamma.svg" width="52" height="46" alt="">
        <?= $lang['site_title'] ?>
    </a>

    <nav class="header-actions">
        <?php foreach ($primaryLinks as $label => $path): ?>
            <?php if ($label !== 'my_favorites'): ?>
                <a class="desktop header-link" href="<?= $base . $path ?>?lang=<?= $locale ?>"><?= $lang[$label] ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="header-tools">
            <?php if (isset($primaryLinks['my_favorites'])): ?>
                <a class="desktop header-link favorites-link" href="<?= $base . $primaryLinks['my_favorites'] ?>?lang=<?= $locale ?>"
                   aria-label="<?= escapeHtml($lang['my_favorites'] . ($priceNotice ? ' · ' . $lang['price_drop_notice'] : '')) ?>"
                   title="<?= escapeHtml($lang['my_favorites']) ?>"<?= $currentLink === 'my_favorites' ? ' aria-current="page"' : '' ?>>
                    <?php icon('heart'); ?><?= $priceNotice ?>
                </a>
            <?php endif; ?>
            <a class="language" href="?<?= escapeHtml(http_build_query($languageLink)) ?>" aria-label="<?= $lang['switch_language'] ?>">
                <?php icon('globe'); ?> <?= $locale === 'ar' ? 'EN' : 'عربي' ?>
            </a>
            <button id="theme" aria-label="<?= $lang['theme'] ?>">
                <?php icon('moon'); icon('sun'); ?>
            </button>
        </div>
        <?php if (!$currentUser): ?>
            <a class="desktop" href="<?= $base ?>login.php<?= escapeHtml($authSuffix) ?>"><?= $lang['login'] ?></a>
            <a class="desktop primary" href="<?= $base ?>register.php<?= escapeHtml($authSuffix) ?>"><?= $lang['register'] ?></a>
        <?php endif; ?>

        <details class="menu <?= $currentUser ? '' : 'mobile-trigger' ?>">
            <summary aria-label="<?= $lang['menu'] ?>">
                <?php if ($currentUser): ?>
                    <span class="avatar"><?= escapeHtml(mb_substr($currentUser['name'], 0, 1)) ?><?= $priceNotice ?></span>
                    <bdi class="desktop"><?= escapeHtml($currentUser['name']) ?></bdi>
                    <?php icon('down'); ?>
                <?php else: ?>
                    <?php icon('menu'); ?>
                <?php endif; ?>
            </summary>
            <div class="dropdown">
                <div class="mobile-menu">
                    <?php foreach ($primaryLinks as $label => $path): ?>
                        <a href="<?= $base . $path ?>?lang=<?= $locale ?>"<?= $label === $currentLink ? ' aria-current="page"' : '' ?>>
                            <?php if ($label === 'my_favorites') icon('heart'); ?>
                            <?= $lang[$label] ?><?= $label === 'my_favorites' ? $priceNotice : '' ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php if ($currentUser): ?>
                    <div class="menu-identity">
                        <strong dir="auto"><?= escapeHtml($currentUser['name']) ?></strong>
                        <bdi><?= escapeHtml($currentUser['email']) ?></bdi>
                    </div>
                    <a href="<?= $base ?>profile.php"><?= $lang['account'] ?></a>
                    <?php if ($isAdmin && $ownsPlace): ?>
                        <a href="<?= $base ?>host/dashboard.php"><?= $lang['host_dashboard'] ?></a>
                    <?php endif; ?>
                    <form action="<?= $base ?>logout.php" method="post">
                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                        <button><?= $lang['logout'] ?></button>
                    </form>
                <?php else: ?>
                    <a href="<?= $base ?>login.php<?= escapeHtml($authSuffix) ?>"><?= $lang['login'] ?></a>
                    <a href="<?= $base ?>register.php<?= escapeHtml($authSuffix) ?>"><?= $lang['register'] ?></a>
                <?php endif; ?>
            </div>
        </details>
    </nav>
</header>
