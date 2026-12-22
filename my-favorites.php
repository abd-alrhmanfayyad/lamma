<?php
/** @var string $locale */

require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/classes/properties/Property.php';
require_once __DIR__ . '/classes/properties/PropertyReview.php';
require_once __DIR__ . '/classes/favorites/FavoritePriceAlert.php';
require_once __DIR__ . '/includes/properties/property-display.php';

header('Cache-Control: private, no-store');
if ($accountUser === null) {
    header('Location: login.php?next=favorites&lang=' . $locale);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $alertId = filter_input(INPUT_POST, 'dismiss', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($alertId) {
        // Dismissing the price notice leaves the property in favorites.
        (new FavoritePriceAlert($pdo))->dismiss((int) $accountUser['id'], $alertId);
    }
    header('Location: my-favorites.php?lang=' . $locale, true, 303);
    exit;
}

try {
    $properties = (new Property($pdo))->getVisible(null, [], (int) $accountUser['id']);
} catch (PDOException $error) {
    if ($error->getCode() !== '42S02') {
        throw $error;
    }
    http_response_code(503);
    showPageError($lang['favorite_failed']);
}
$favoriteStates = array_fill_keys(array_column($properties, 'id'), true);
$priceAlerts = (new FavoritePriceAlert($pdo))->forUser((int) $accountUser['id']);
$lang = array_merge($lang, require __DIR__ . "/languages/reviews_$locale.php");
$reviewRatings = (new PropertyReview($pdo))->ratingsForProperties(array_column($properties, 'id'));
$favoritePage = 'favorites';
$isHome = false;
$style = 'home';
$filters = [];
$pageTitle = $lang['my_favorites'];
require __DIR__ . '/includes/layout/header.php';
?>
<main class="container favorites-page">
    <h1><?= escapeHtml($pageTitle) ?> <span class="favorites-count" aria-live="polite" data-favorites-count><?= count($properties) ?></span></h1>
    <?php require __DIR__ . '/includes/favorites/favorite-feedback.php'; ?>
    <div class="favorites-empty" data-favorites-empty <?= $properties ? 'hidden' : '' ?>>
        <?php icon('heart'); ?>
        <p><?= escapeHtml($lang['favorites_empty']) ?></p>
        <a class="btn btn-primary" href="index.php?lang=<?= $locale ?>#results"><?= escapeHtml($lang['favorites_explore']) ?></a>
    </div>
    <?php require __DIR__ . '/includes/properties/stay-cards.php'; ?>
</main>
</body>
</html>
