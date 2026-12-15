<?php
if (!isset($auth)) {
    http_response_code(404);
    exit;
}

$currentUser = $user ?? $auth->currentUser();
$base = $base ?? '';
$style = $style ?? ($isHome ? 'home' : 'account');
if (!empty($listingPage)) {
    $style = 'host';
}
$languageLink = $filters ?? [];
$languageLink['lang'] = $locale === 'ar' ? 'en' : 'ar';
$authSuffix = !empty($authQuery) ? '?' . http_build_query($authQuery) : '';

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
    <link rel="stylesheet" href="<?= $base ?>assets/css/style.css">
    <link rel="stylesheet" href="<?= $base ?>assets/css/<?= $style ?>.css">
    <?php if (!empty($photos)): ?>
        <link rel="stylesheet" href="<?= $base ?>assets/css/photo-viewer.css">
    <?php endif; ?>
    <script src="<?= $base ?>assets/js/header.js" defer></script>
</head>
<body>
<header class="navbar container">
    <a class="brand" href="<?= $base ?>index.php" aria-label="<?= $lang['home'] ?>">
        <img src="<?= $base ?>assets/images/lamma.svg" width="52" height="46" alt="">
        <?= $lang['site_title'] ?>
    </a>

    <?php if (!$currentUser || $currentUser['can_list_properties']): ?>
        <a class="host-link" href="<?= $base ?>host/add-property.php">
            <?php icon('host'); ?> <?= $lang['host'] ?>
        </a>
    <?php endif; ?>

    <nav>
        <a class="language" href="?<?= escapeHtml(http_build_query($languageLink)) ?>" aria-label="<?= $lang['switch_language'] ?>">
            <?php icon('globe'); ?> <?= $locale === 'ar' ? 'EN' : 'عربي' ?>
        </a>
        <button id="theme" aria-label="<?= $lang['theme'] ?>">
            <?php icon('moon'); icon('sun'); ?>
        </button>
        <?php if (!$currentUser): ?>
            <a class="desktop" href="login.php<?= escapeHtml($authSuffix) ?>"><?= $lang['login'] ?></a>
            <a class="desktop primary" href="register.php<?= escapeHtml($authSuffix) ?>"><?= $lang['register'] ?></a>
        <?php endif; ?>

        <details class="menu <?= $currentUser ? '' : 'mobile-only' ?>">
            <summary aria-label="<?= $lang['menu'] ?>">
                <?php if ($currentUser): ?>
                    <span class="avatar"><?= escapeHtml(mb_substr($currentUser['name'], 0, 1)) ?></span>
                    <bdi><?= escapeHtml($currentUser['name']) ?></bdi>
                    <?php icon('down'); ?>
                <?php else: ?>
                    <?php icon('menu'); ?>
                <?php endif; ?>
            </summary>
            <div class="dropdown">
                <?php if ($currentUser): ?>
                    <a href="<?= $base ?>profile.php"><?= $lang['account'] ?></a>
                    <a href="<?= $base ?>host/my-properties.php"><?= $lang['my_properties'] ?></a>
                    <?php if ($currentUser['role'] === 'admin'): ?>
                        <a href="<?= $base ?>admin/properties.php"><?= $lang['review_listings'] ?></a>
                    <?php endif; ?>
                    <?php if ($currentUser['can_list_properties']): ?>
                        <a class="mobile-only" href="<?= $base ?>host/add-property.php"><?= $lang['host'] ?></a>
                    <?php endif; ?>
                    <form action="<?= $base ?>logout.php" method="post">
                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                        <button><?= $lang['logout'] ?></button>
                    </form>
                <?php else: ?>
                    <a href="login.php<?= escapeHtml($authSuffix) ?>"><?= $lang['login'] ?></a>
                    <a href="register.php<?= escapeHtml($authSuffix) ?>"><?= $lang['register'] ?></a>
                    <a href="host/add-property.php"><?= $lang['host'] ?></a>
                <?php endif; ?>
            </div>
        </details>
    </nav>
</header>
