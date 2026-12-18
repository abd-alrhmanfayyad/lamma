<?php
require_once __DIR__ . '/includes/account.php';
require_once __DIR__ . '/classes/Property.php';
require_once __DIR__ . '/classes/Category.php';
require_once __DIR__ . '/includes/property-display.php';

date_default_timezone_set('Asia/Amman');
$today = date('Y-m-d');
$categoryId = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT) ?: null;
$city = trim(filter_input(INPUT_GET, 'city') ?: '');
$guests = filter_input(INPUT_GET, 'guests', FILTER_VALIDATE_INT);
$date = filter_input(INPUT_GET, 'date') ?: '';
$type = filter_input(INPUT_GET, 'type') === 'overnight' ? 'overnight' : 'day_use';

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
if (isset($_GET['type']) || isset($filters['date'])) {
    $filters['type'] = $type;
}

$property = new Property($pdo);
$properties = $property->getVisible($categoryId, $filters);
$category = new Category($pdo);
$categories = $category->getAll();

$heroSlides = [
    ['image' => 'assets/images/chalet.jpg', 'label' => $lang['hero_photo_chalet']],
    ['image' => 'assets/images/farm.jpg', 'label' => $lang['hero_photo_farm']],
    ['image' => 'assets/images/cabin.jpg', 'label' => $lang['hero_photo_cabin']],
    ['image' => 'assets/images/villa.jpg', 'label' => $lang['hero_photo_villa']],
];
$slideCount = count($heroSlides);
$rotationIcon = 'assets/images/icons.svg?v=' . filemtime(__DIR__ . '/assets/images/icons.svg');
$photoLabel = static fn (int $index): string => sprintf(
    $lang['hero_photo_number'], $index + 1, $slideCount, $heroSlides[$index]['label']
);
$pageTitle = $lang['properties'];
$isHome = true;
require __DIR__ . '/includes/header.php';
?>
<main class="container">
    <section class="hero"<?= $slideCount > 1 ? ' data-hero-carousel' : '' ?>>
        <?php foreach ($heroSlides as $index => $slide): ?>
            <div class="hero-slide<?= $index === 0 ? ' is-current' : '' ?>" aria-hidden="true">
                <?php if ($index === 0): ?>
                    <img src="<?= escapeHtml($slide['image']) ?>" alt="" fetchpriority="high">
                <?php else: ?>
                    <template><img src="<?= escapeHtml($slide['image']) ?>" alt=""></template>
                <?php endif; ?>
            </div>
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
                <div class="hero-indicators">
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

    <form class="search" method="get" action="#results">
        <?php if ($categoryId): ?>
            <input type="hidden" name="category" value="<?= $categoryId ?>">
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
            <span><?= $lang['date'] ?></span>
            <input type="date" name="date" min="<?= $today ?>" value="<?= $filters['date'] ?? '' ?>"
                   aria-label="<?= $lang['date'] ?>">
        </label>
        <label>
            <?php icon('sun'); ?>
            <select name="type" aria-label="<?= $lang['type'] ?>">
                <option value="day_use"><?= $lang['day_use'] ?></option>
                <option value="overnight" <?= $type === 'overnight' ? 'selected' : '' ?>><?= $lang['overnight'] ?></option>
            </select>
            <?php icon('down'); ?>
        </label>
        <label>
            <?php icon('people'); ?>
            <input type="number" name="guests" min="1" value="<?= $filters['guests'] ?? '' ?>"
                   aria-label="<?= $lang['guests'] ?>" placeholder="<?= $lang['guests'] ?>">
        </label>
        <button class="primary"><?php icon('search'); ?> <?= $lang['search'] ?></button>
    </form>

    <section id="results">
        <div class="result-heading">
            <h2><?= $lang['properties'] ?></h2>
            <?php if ($filters): ?>
                <a href="index.php#results"><?= $lang['clear'] ?></a>
            <?php endif; ?>
        </div>
        <form class="categories" method="get" action="#results">
            <?php foreach ($filters as $key => $value): ?>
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
        <?php if (empty($properties)): ?>
            <p class="empty"><?= $filters ? $lang['no_match'] : $lang['no_properties'] ?></p>
        <?php endif; ?>
        <div class="stay-cards">
            <?php foreach ($properties as $row): ?>
                <?php $detailsLink = http_build_query(['id' => $row['id']] + $filters); ?>
                <article class="stay-card">
                    <a href="property.php?<?= escapeHtml($detailsLink) ?>">
                        <div class="stay-card-photo">
                            <?php if ($row['image_path']): ?>
                                <img src="<?= escapeHtml($row['image_path']) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <?php icon('host'); ?>
                            <?php endif; ?>
                            <span class="stay-card-category"><?= escapeHtml($row["category_$locale"]) ?></span>
                        </div>
                        <div class="stay-card-info">
                            <h3><?= escapeHtml($row["name_$locale"]) ?></h3>
                            <p class="stay-card-meta">
                                <span><?php icon('pin'); ?> <bdi><?= escapeHtml($row["city_$locale"]) ?></bdi></span>
                                <span><?php icon('people'); ?> <?= sprintf($lang['guest_capacity'], (int) $row['capacity']) ?></span>
                            </p>
                            <div class="stay-card-footer">
                                <?php if ($row['price'] !== null): ?>
                                    <span class="stay-card-price"><?= $lang['starting_at'] ?>
                                        <strong><bdi><?= displayAmount($row['price']) ?></bdi> <?= $lang['jod'] ?></strong>
                                    </span>
                                <?php else: ?>
                                    <span class="stay-card-price"><?= $lang['no_rates'] ?></span>
                                <?php endif; ?>
                                <span class="stay-card-link"><?= $lang['view_property'] ?> <?php icon($dir === 'rtl' ? 'left' : 'right'); ?></span>
                            </div>
                        </div>
                    </a>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</main>
<script src="assets/js/home.js?v=<?= filemtime(__DIR__ . '/assets/js/home.js') ?>" defer></script>
</body>
</html>
