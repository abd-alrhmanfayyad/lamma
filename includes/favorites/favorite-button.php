<?php
/**
 * @var array $lang
 * @var string $locale
 * @var array $filters
 */

if (!isset($favoritePage, $favoriteProperty)) {
    http_response_code(404);
    exit;
}
$favoriteId = (int) $favoriteProperty['id'];
$isFavorite = isset($favoriteStates[$favoriteId]);
$favoriteLabel = sprintf($lang['favorite_toggle'], $favoriteProperty["name_$locale"]);
?>
<form class="favorite-form" method="post" action="favorite.php?lang=<?= $locale ?>" data-favorite-form>
    <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
    <input type="hidden" name="property_id" value="<?= $favoriteId ?>">
    <input type="hidden" name="page" value="<?= $favoritePage ?>">
    <?php if (isset($filters['from'])): ?>
        <input type="hidden" name="from" value="<?= escapeHtml($filters['from']) ?>">
    <?php endif; ?>
    <input type="hidden" name="action" value="<?= $isFavorite ? 'remove' : 'add' ?>">
<?php /* Keep the search filters so the guest can return to the same results. */ ?>
    <?php foreach (array_intersect_key($filters, array_flip(['category', 'city', 'date', 'type', 'guests', 'sort'])) as $key => $value): ?>
        <input type="hidden" name="<?= $key ?>" value="<?= escapeHtml((string) $value) ?>">
    <?php endforeach; ?>
<?php /* "page" already holds the name of this page, so the page number has its own field. */ ?>
    <?php if (isset($filters['page'])): ?>
        <input type="hidden" name="results_page" value="<?= escapeHtml((string) $filters['page']) ?>">
    <?php endif; ?>
    <button type="submit" class="favorite-button d-grid" aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>"
            aria-label="<?= escapeHtml($favoriteLabel) ?>">
        <?php icon('heart'); ?>
    </button>
</form>
