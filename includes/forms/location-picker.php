<?php
/**
 * @var array $form
 * @var array $lang
 * @var string $locale
 * @var bool $editing
 * @var array $cities The choices from JordanCity.
 * @var array $errors
 * @var string|null $lastCity Host add page only: the city of the host's newest listing.
 * @var Closure $hostAsset
 */

if (!defined('LISTING_FIELDS')) {
    http_response_code(404);
    exit;
}

$pinError = array_values(array_intersect(['missing_pin', 'bad_location'], $errors))[0] ?? null;
$hasPin = ($form['latitude'] ?? '') !== '';
?>
<section class="location-picker" data-jordan="<?= escapeHtml(json_encode(MapLocation::JORDAN)) ?>"
         data-pin="<?= escapeHtml($lang['map_location']) ?>"
         data-pin-image="<?= $hostAsset('assets/images/map-pin.svg') ?>"
         data-pin-required="<?= $editing ? '' : '1' ?>"
         data-pin-missing="<?= escapeHtml($lang['missing_pin']) ?>"
         data-set="<?= escapeHtml($lang['location_set']) ?>"
         data-found="<?= escapeHtml($lang['location_found']) ?>"
         data-cleared="<?= escapeHtml($lang['location_cleared']) ?>"
         data-outside="<?= escapeHtml($lang['bad_location']) ?>"
         data-none="<?= escapeHtml($lang['location_none']) ?>"
         data-failed="<?= escapeHtml($lang['location_failed']) ?>"
         data-denied="<?= escapeHtml($lang['location_denied']) ?>"
         data-esri-key="<?= escapeHtml(Site::esriKey()) ?>"
         data-last-city="<?= escapeHtml($lastCity ?? '') ?>"
         data-nearest="<?= escapeHtml($lang['city_nearest']) ?>">
    <h2><?= $lang['map_location'] ?></h2>
    <p class="muted" id="location-help"><?= $lang['location_help'] ?></p>
    <p class="location-message" role="status"></p>
    <div class="picker-map">
        <?php placeMap('picker', $form['latitude'] ?? '', $form['longitude'] ?? ''); ?>
<?php /* The search box has no name, so it is not sent with the form. */ ?>
        <div class="location-search">
            <input class="form-control" type="search" dir="auto" autocomplete="off" maxlength="200" role="combobox"
                   placeholder="<?= escapeHtml($lang['location_placeholder']) ?>" aria-label="<?= escapeHtml($lang['location_search']) ?>"
                   aria-autocomplete="list" aria-expanded="false" aria-controls="location-results"
                   aria-describedby="location-help">
            <ul id="location-results" role="listbox" aria-label="<?= $lang['location_results'] ?>" hidden></ul>
        </div>
        <div class="map-tools">
            <?php if (Site::hasSatelliteMap()): ?>
                <div class="map-switch" role="group" aria-label="<?= escapeHtml($lang['map_type']) ?>">
                    <button type="button" data-map-view="satellite" aria-pressed="true"><?= $lang['map_satellite'] ?></button>
                    <button type="button" data-map-view="streets" aria-pressed="false"><?= $lang['map_streets'] ?></button>
                </div>
            <?php endif; ?>
            <button type="button" class="map-button" data-location-clear <?= $hasPin ? '' : 'hidden' ?>><?= $lang['location_clear'] ?></button>
        </div>
        <button type="button" class="map-button map-locate" data-location-current
                aria-label="<?= escapeHtml($lang['location_current']) ?>" title="<?= escapeHtml($lang['location_current']) ?>"><?php icon('locate'); ?></button>
        <p class="finger-hint" aria-hidden="true" hidden><?= $lang['map_two_fingers'] ?></p>
    </div>
    <p class="location-error" role="alert" tabindex="-1"><?= $pinError ? escapeHtml($lang[$pinError]) : '' ?></p>
    <label class="location-city"><?= $lang['city'] ?>
        <select class="form-select" name="city" required>
            <option value=""><?= $lang['choose_city'] ?></option>
            <?php foreach ($cities as $key => $city): ?>
                <option value="<?= escapeHtml($key) ?>" data-latitude="<?= $city['latitude'] ?>" data-longitude="<?= $city['longitude'] ?>"
                        <?= (string) $key === ($form['city'] ?? '') ? 'selected' : '' ?>><?= escapeHtml($city[$locale]) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <p class="muted location-nearest" role="status"></p>
    <p class="muted"><?= $lang['location_privacy'] ?></p>
    <details>
        <summary><?= $lang['location_google_title'] ?></summary>
        <p class="muted"><?= $lang['location_google_hint'] ?></p>
    </details>
    <input type="hidden" name="latitude" value="<?= escapeHtml($form['latitude'] ?? '') ?>">
    <input type="hidden" name="longitude" value="<?= escapeHtml($form['longitude'] ?? '') ?>">
<?php /* Remembers a city chosen by hand when the form comes back with an error. */ ?>
    <input type="hidden" name="city_by_hand" value="<?= ($form['city_by_hand'] ?? '') === '1' ? '1' : '' ?>">
</section>
