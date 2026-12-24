<?php
/**
 * @var array $form
 * @var array $lang
 */

if (!defined('LISTING_FIELDS')) {
    http_response_code(404);
    exit;
}
?>
<section class="location-picker" data-jordan="<?= escapeHtml(json_encode(MapLocation::JORDAN)) ?>"
         data-pin="<?= escapeHtml($lang['map_location']) ?>"
         data-set="<?= escapeHtml($lang['location_set']) ?>"
         data-cleared="<?= escapeHtml($lang['location_cleared']) ?>"
         data-outside="<?= escapeHtml($lang['bad_location']) ?>"
         data-none="<?= escapeHtml($lang['location_none']) ?>"
         data-failed="<?= escapeHtml($lang['location_failed']) ?>"
         data-denied="<?= escapeHtml($lang['location_denied']) ?>">
    <h2><?= $lang['map_location'] ?></h2>
    <p class="muted"><?= $lang['location_hint'] ?></p>
<?php /* The search box has no name, so only the two hidden fields are sent with the form. */ ?>
    <div class="location-search">
        <label><?= $lang['location_search'] ?>
            <input class="form-control" type="search" dir="auto" autocomplete="off" maxlength="200" role="combobox"
                   aria-autocomplete="list" aria-expanded="false" aria-controls="location-results"
                   aria-describedby="location-google-hint">
        </label>
        <ul id="location-results" role="listbox" aria-label="<?= $lang['location_results'] ?>" hidden></ul>
    </div>
    <p class="muted" id="location-google-hint"><?= $lang['location_google_hint'] ?></p>
    <div class="location-actions d-flex flex-wrap gap-2">
        <button type="button" data-location-current><?php icon('pin'); ?> <?= $lang['location_current'] ?></button>
        <button type="button" data-location-clear><?= $lang['location_clear'] ?></button>
    </div>
    <p class="location-message" role="status"></p>
    <?php placeMap('picker', $form['latitude'] ?? '', $form['longitude'] ?? ''); ?>
    <input type="hidden" name="latitude" value="<?= escapeHtml($form['latitude'] ?? '') ?>">
    <input type="hidden" name="longitude" value="<?= escapeHtml($form['longitude'] ?? '') ?>">
</section>
