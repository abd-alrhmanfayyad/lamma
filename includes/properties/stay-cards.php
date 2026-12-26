<?php
/**
 * @var string $locale
 * @var array $filters
 * @var array $lang
 * @var string $dir
 */

if (!isset($properties)) {
    http_response_code(404);
    exit;
}
?>
<div class="stay-cards d-grid">
    <?php foreach ($properties as $row): ?>
<?php /* Pass the source page and filters along so the back link can restore the search. */ ?>
        <?php $detailsLink = http_build_query(['id' => $row['id'], 'from' => $favoritePage, 'lang' => $locale] + $filters); ?>
        <article class="stay-card" id="stay-<?= (int) $row['id'] ?>">
            <a class="card" href="property.php?<?= escapeHtml($detailsLink) ?>">
                <div class="stay-card-photo d-grid">
                    <?php if ($row['image_path']): ?>
                        <img src="<?= escapeHtml($row['image_path']) ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <?php icon('host'); ?>
                    <?php endif; ?>
                    <span class="stay-card-category"><?= escapeHtml($row["category_$locale"]) ?></span>
                </div>
                <div class="stay-card-info">
                    <div class="rv-heading">
                        <h3><?= escapeHtml($row["name_$locale"]) ?></h3>
                        <?php reviewScore($reviewRatings[$row['id']] ?? [], $lang, true); ?>
                    </div>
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
<?php /* Only the favorites page shows price drops beside each listing. */ ?>
            <?php if ($favoritePage === 'favorites' && !empty($priceAlerts[$row['id']])): ?>
                <div>
                    <?php foreach ($priceAlerts[$row['id']] as $alert): ?>
                        <form class="price-alert d-flex flex-wrap align-items-center justify-content-between" method="post" action="my-favorites.php?lang=<?= $locale ?>#stay-<?= (int) $row['id'] ?>">
                            <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                            <div>
                                <strong><?= sprintf($lang['price_drop'], $lang[$alert['booking_type']]) ?></strong>
                                <div><s><bdi><?= displayAmount($alert['old_price']) ?></bdi> <?= $lang['jod'] ?></s>
                                    <b><bdi><?= displayAmount($alert['new_price']) ?></bdi> <?= $lang['jod'] ?></b>
                                </div>
                            </div>
                            <button class="btn btn-danger" name="dismiss" value="<?= (int) $alert['id'] ?>"><?= $lang['price_dismiss'] ?></button>
                        </form>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php
            $favoriteProperty = $row;
            require __DIR__ . '/../favorites/favorite-button.php';
            ?>
        </article>
    <?php endforeach; ?>
</div>
