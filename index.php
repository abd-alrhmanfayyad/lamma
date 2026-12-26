<?php
/**
 * @var string $locale
 * @var string $dir
 */

require_once __DIR__ . '/includes/setup/account.php';
require_once __DIR__ . '/classes/properties/Property.php';
require_once __DIR__ . '/classes/properties/PropertyReview.php';
require_once __DIR__ . '/classes/favorites/Favorite.php';
require_once __DIR__ . '/classes/properties/Category.php';

date_default_timezone_set('Asia/Amman');
$today = date('Y-m-d');
$categoryId = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT) ?: null;
$city = trim(filter_input(INPUT_GET, 'city') ?: '');
$guests = filter_input(INPUT_GET, 'guests', FILTER_VALIDATE_INT);
$date = filter_input(INPUT_GET, 'date') ?: '';
$type = filter_input(INPUT_GET, 'type');
$sort = filter_input(INPUT_GET, 'sort') ?: 'newest';

$filters = [];
if ($categoryId) {
    $filters['category'] = $categoryId;
}
if ($city !== '') {
    $filters['city'] = $city;
}
if ($guests > 0) {
    $filters['guests'] = $guests;
}
if ($date !== '' && $date >= $today && date('Y-m-d', strtotime($date)) === $date) {
    $filters['date'] = $date;
}
if (in_array($type, ['day_use', 'overnight'], true)) {
    $filters['type'] = $type;
} elseif (isset($filters['date'])) {
    // A date needs a booking type to determine the actual hours.
    $filters['type'] = 'day_use';
}
$isFiltered = (bool) $filters;
// The sort travels with the filters, but it does not hide any places.
if ($sort !== 'newest' && isset(Property::SORTS[$sort])) {
    $filters['sort'] = $sort;
}

$property = new Property($pdo);
$results = Property::pageOf($property->getVisible($categoryId, $filters), $_GET['page'] ?? null);
// From here on, only the places of this page are loaded and shown.
$properties = $results['places'];
$page = $results['page'];
$pageCount = $results['page_count'];
$previousPhotos = $results['previous_photos'];
$nextPhotos = $results['next_photos'];
// The forms leave out the page number, so a new search, category or sort starts at page 1.
$formFilters = $filters;
if ($page > 1) {
    $filters['page'] = $page;
}
$lang = array_merge($lang, require __DIR__ . "/languages/reviews_$locale.php",
    require __DIR__ . "/languages/reservations_$locale.php");
// Load the ratings together before rendering the cards.
$reviewRatings = (new PropertyReview($pdo))->ratingsForProperties(array_column($properties, 'id'));
$category = new Category($pdo);
$categories = $category->getAll();

$heroSlides = [];
foreach ($property->getFeatured() as $row) {
    $heroSlides[] = [
        'image' => $row['image_path'],
        'label' => $row["name_$locale"],
        'id' => (int) $row['id'],
        'city' => $row["city_$locale"],
        'price' => $row['price'],
    ];
}
// A new installation has nothing to feature yet, so show the stock photos.
if (!$heroSlides) {
    $heroSlides = [
        ['image' => 'assets/images/chalet.jpg', 'label' => $lang['hero_photo_chalet']],
        ['image' => 'assets/images/farm.jpg', 'label' => $lang['hero_photo_farm']],
        ['image' => 'assets/images/cabin.jpg', 'label' => $lang['hero_photo_cabin']],
        ['image' => 'assets/images/villa.jpg', 'label' => $lang['hero_photo_villa']],
    ];
}
$slideCount = count($heroSlides);
$rotationIcon = 'assets/images/icons.svg?v=' . filemtime(__DIR__ . '/assets/images/icons.svg');
$photoLabel = static fn (int $index): string => sprintf(
    $lang['hero_photo_number'], $index + 1, $slideCount, $heroSlides[$index]['label']
);
$pageTitle = $lang['properties'];
$favoritePage = 'index';
header('Cache-Control: private, no-store');
$favoriteStates = $accountUser ? (new Favorite($pdo))->stateForProperties(
    (int) $accountUser['id'], array_column($properties, 'id')
) : [];
$isHome = true;
require __DIR__ . '/includes/layout/header.php';
?>
<main class="container">
    <section class="hero d-flex align-items-center"<?= $slideCount > 1 ? ' data-hero-carousel' : '' ?>>
        <?php foreach ($heroSlides as $index => $slide): ?>
            <div class="hero-slide<?= $index === 0 ? ' is-current' : '' ?>" aria-hidden="true">
                <?php if ($index === 0): ?>
                    <img src="<?= escapeHtml($slide['image']) ?>" alt="" fetchpriority="high">
                <?php else: ?>
                    <template><img src="<?= escapeHtml($slide['image']) ?>" alt=""></template>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php foreach ($heroSlides as $index => $slide): ?>
            <?php if (isset($slide['id'])): ?>
                <a class="hero-caption" data-hero-caption href="property.php?id=<?= $slide['id'] ?>&amp;lang=<?= $locale ?>"<?= $index === 0 ? '' : ' hidden' ?>>
                    <span class="hero-caption-tag"><?= $lang['hero_featured'] ?></span>
                    <bdi class="hero-caption-name"><?= escapeHtml($slide['label']) ?></bdi>
                    <span class="hero-caption-meta">
                        <bdi class="hero-caption-city"><?= escapeHtml($slide['city']) ?></bdi>
                        <?php if ($slide['price'] !== null): ?>
                            <span class="hero-caption-price"><?= $lang['starting_at'] ?> <bdi><?= displayAmount($slide['price']) ?></bdi> <?= $lang['jod'] ?></span>
                        <?php endif; ?>
                    </span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="headline">
            <h1><?= $lang['hero'] ?></h1>
            <p><?= $lang['subtitle'] ?></p>
        </div>
        <?php if ($slideCount > 1): ?>
            <div class="hero-controls" data-hero-controls role="group" aria-label="<?= escapeHtml($lang['hero_photo_controls']) ?>" hidden>
                <button type="button" class="hero-control" data-hero-rotation
                    data-play-label="<?= escapeHtml($lang['hero_play']) ?>" data-pause-label="<?= escapeHtml($lang['hero_pause']) ?>"
                    aria-label="<?= escapeHtml($lang['hero_pause']) ?>">
                    <svg class="icon" aria-hidden="true"><use href="<?= escapeHtml($rotationIcon) ?>#pause"></use></svg>
                </button>
                <button type="button" class="hero-control" data-hero-step="-1" aria-label="<?= $lang['previous'] ?>"
                    title="<?= $lang['previous'] ?>"><?php icon($dir === 'rtl' ? 'right' : 'left'); ?></button>
                <div class="hero-indicators d-flex align-items-center">
                    <?php foreach ($heroSlides as $index => $slide): ?>
                        <button type="button" data-hero-index="<?= $index ?>" aria-label="<?= escapeHtml($photoLabel($index)) ?>"
                            <?= $index === 0 ? 'aria-current="true"' : '' ?>></button>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="hero-control" data-hero-step="1" aria-label="<?= $lang['next'] ?>"
                    title="<?= $lang['next'] ?>"><?php icon($dir === 'rtl' ? 'left' : 'right'); ?></button>
            </div>
            <span class="hero-announcement" data-hero-announcement aria-live="off" aria-atomic="true"><?= escapeHtml($photoLabel(0)) ?></span>
        <?php endif; ?>
    </section>

    <form class="search d-grid align-items-center" method="get" action="#results">
        <?php if ($categoryId): ?>
            <input type="hidden" name="category" value="<?= $categoryId ?>">
        <?php endif; ?>
        <?php if (isset($filters['sort'])): ?>
            <input type="hidden" name="sort" value="<?= $filters['sort'] ?>">
        <?php endif; ?>
        <label class="destination-field">
            <?php icon('pin'); ?>
            <input name="city" value="<?= escapeHtml($city) ?>" maxlength="150" autocomplete="off"
                   aria-label="<?= $lang['destination'] ?>" placeholder="<?= $lang['destination'] ?>">
        </label>
        <div class="destination-menu" hidden>
            <div id="destinations" role="listbox" aria-label="<?= $lang['destination'] ?>"
                 data-cities="<?= $lang['destination_cities'] ?>" data-stays="<?= $lang['properties'] ?>"></div>
            <p role="status" hidden><?= $lang['destination_empty'] ?></p>
            <template><span class="destination-icon"><?php icon('pin'); ?></span></template>
        </div>
        <label class="date-field">
            <?php icon('date'); ?>
            <span class="w-100"><?= $lang['date'] ?></span>
            <input type="date" name="date" min="<?= $today ?>" value="<?= $filters['date'] ?? '' ?>"
                   aria-label="<?= $lang['date'] ?>">
        </label>
        <label>
            <?php icon('sun'); ?>
            <select name="type" aria-label="<?= $lang['type'] ?>">
                <option value=""><?= $lang['type'] ?></option>
                <?php foreach (['day_use', 'overnight'] as $value): ?>
                    <option value="<?= $value ?>" <?= ($filters['type'] ?? '') === $value ? 'selected' : '' ?>><?= $lang[$value] ?></option>
                <?php endforeach; ?>
            </select>
            <?php icon('down'); ?>
        </label>
        <label>
            <?php icon('people'); ?>
            <input type="number" name="guests" min="1" value="<?= $filters['guests'] ?? '' ?>"
                   aria-label="<?= $lang['guests'] ?>" placeholder="<?= $lang['guests'] ?>">
        </label>
        <button class="btn btn-primary"><?php icon('search'); ?> <?= $lang['search'] ?></button>
    </form>

    <section id="results">
        <?php require __DIR__ . '/includes/favorites/favorite-feedback.php'; ?>
        <div class="result-heading d-flex flex-wrap align-items-center justify-content-between">
            <h2><?= $lang['properties'] ?></h2>
            <?php if ($isFiltered): ?>
                <a href="index.php<?= isset($filters['sort']) ? '?sort=' . $filters['sort'] : '' ?>#results"><?= $lang['clear'] ?></a>
            <?php endif; ?>
        </div>
        <div class="result-controls d-flex flex-wrap align-items-center justify-content-between">
            <form class="categories d-flex flex-wrap align-items-center" method="get" action="#results">
                <?php foreach ($formFilters as $key => $value): ?>
                    <?php if ($key !== 'category'): ?>
                        <input type="hidden" name="<?= $key ?>" value="<?= escapeHtml($value) ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <button aria-pressed="<?= !$categoryId ? 'true' : 'false' ?>"><?= $lang['all'] ?></button>
                <?php foreach ($categories as $item): ?>
                    <button name="category" value="<?= (int) $item['id'] ?>"
                            aria-pressed="<?= $categoryId === (int) $item['id'] ? 'true' : 'false' ?>">
                        <?= escapeHtml($item["name_$locale"]) ?>
                    </button>
                <?php endforeach; ?>
            </form>
            <form class="sort-form" method="get" action="#results">
                <?php foreach ($formFilters as $key => $value): ?>
                    <?php if ($key !== 'sort'): ?>
                        <input type="hidden" name="<?= $key ?>" value="<?= escapeHtml($value) ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <label class="d-flex align-items-center">
                    <span><?= $lang['sort'] ?></span>
                    <select name="sort">
                        <?php foreach (array_keys(Property::SORTS) as $value): ?>
                            <option value="<?= $value ?>" <?= ($filters['sort'] ?? 'newest') === $value ? 'selected' : '' ?>><?= $lang["sort_$value"] ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php icon('down'); ?>
                </label>
            </form>
        </div>
        <?php if (empty($properties)): ?>
            <p class="empty"><?= $isFiltered ? $lang['no_match'] : $lang['no_properties'] ?></p>
        <?php endif; ?>
        <?php require __DIR__ . '/includes/properties/stay-cards.php'; ?>
        <?php require __DIR__ . '/includes/layout/page-links.php'; ?>
    </section>
</main>
<script src="<?= $asset('assets/js/home.js') ?>" defer></script>
<script src="<?= $asset('assets/js/destination-search.js') ?>" defer></script>
</body>
</html>
