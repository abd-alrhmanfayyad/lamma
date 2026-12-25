<?php

require_once __DIR__ . '/../classes/Site.php';

// Keep the original HTTP status when a request ends before the layout is available.
function showPageError(string $message): never
{
    global $lang, $locale, $dir;
    $base = in_array(basename(dirname($_SERVER['SCRIPT_NAME'])), ['host', 'admin'], true) ? '../' : '';
    ?>
    <!doctype html>
    <html lang="<?= $locale ?>" dir="<?= $dir ?>">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= escapeHtml($lang['site_title']) ?></title>
        <script src="<?= $base ?>assets/js/theme.js"></script>
        <link rel="stylesheet" href="<?= $base ?>assets/css/style.css">
        <link rel="stylesheet" href="<?= $base ?>assets/css/errors.css">
        <script src="<?= $base ?>assets/js/errors.js" defer
                data-validation="<?= escapeHtml(json_encode($lang['validation'], JSON_UNESCAPED_UNICODE)) ?>"></script>
    </head>
    <body>
        <main class="error-page">
            <p role="alert"><?= escapeHtml($message) ?></p>
            <a href="<?= $base ?>index.php?lang=<?= $locale ?>"><?= escapeHtml($lang['home']) ?></a>
        </main>
    </body>
    </html>
    <?php
    exit;
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Prints an empty box that assets/js/map.js turns into a map.
// "pin" shows an exact place, and "picker" is the map on the listing form.
function placeMap(string $kind, string $latitude, string $longitude): void
{
    global $lang;
    ?>
    <div class="place-map" dir="ltr" role="region" aria-label="<?= escapeHtml($lang['map_location']) ?>"
         data-map="<?= $kind ?>" data-latitude="<?= escapeHtml($latitude) ?>" data-longitude="<?= escapeHtml($longitude) ?>"
         data-esri-key="<?= escapeHtml(Site::esriKey()) ?>"
         data-zoom-in="<?= escapeHtml($lang['map_zoom_in']) ?>" data-zoom-out="<?= escapeHtml($lang['map_zoom_out']) ?>"></div>
    <?php
}

// The two buttons over a map. A public demo without an Esri key has only the street map, so there is nothing to switch.
function mapSwitch(): void
{
    global $lang;
    if (!Site::hasSatelliteMap()) {
        return;
    }
    ?>
    <div class="map-switch" role="group" aria-label="<?= escapeHtml($lang['map_type']) ?>">
        <button type="button" data-map-view="satellite" aria-pressed="true"><?= $lang['map_satellite'] ?></button>
        <button type="button" data-map-view="streets" aria-pressed="false"><?= $lang['map_streets'] ?></button>
    </div>
    <?php
}

// The exact place of a property, with its two buttons.
function pinMap(array $place): void
{
    ?>
    <div class="pin-map">
        <?php placeMap('pin', $place['latitude'], $place['longitude']); ?>
        <div class="map-tools"><?php mapSwitch(); ?></div>
    </div>
    <?php
}

// Treat missing fields and array inputs like name[] as empty strings.
function formField(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }

    return $value;
}

function displayAmount(string $amount): string
{
    // Format the original digits directly to avoid rounding the amount.
    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
    $whole = preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', ',', $whole);
    $fraction = rtrim($fraction, '0');
    return $whole . ($fraction === '' ? '' : '.' . $fraction);
}
