<?php
/**
 * @var PDO $pdo
 * @var string $locale
 * @var int $propertyId
 * @var array $lang
 */

if (!isset($detail, $host)) {
    http_response_code(404);
    exit;
}

$categories = array_column((new Category($pdo))->getAll(), 'name_' . $locale, 'id');
$amenities = array_column($host->getAmenities(), 'name_' . $locale, 'id');
$publishedImages = array_column((new Property($pdo))->getPhotos($propertyId), 'image_path', 'id');
$photoName = static fn(array $ref) => sprintf($lang[$ref['kind'] === 'existing' ? 'edit_photo_ref' : 'edit_photo_new'], $ref['id']);
// Format both versions the same way before comparing the fields.
$describe = static function (array $snapshot) use ($lang, $categories, $amenities, $photoName) {
    $place = $snapshot['place'];
    $values = [];
    foreach (['name', 'description', 'city', 'address'] as $field) {
        foreach (['ar', 'en'] as $language) {
            $values[$lang[$field] . ' ' . $lang[$language]] = $place[$field . '_' . $language];
        }
    }
    $values[$lang['map_location']] = MapLocation::text($place) ?? $lang['edit_none'];
    $values[$lang['category']] = $categories[$place['category_id']] ?? '#' . $place['category_id'];
    $values[$lang['capacity']] = (string) $place['capacity'];
    $values[$lang['deposit']] = displayAmount($place['deposit_percentage']) . '%';
    foreach (['day_use', 'overnight'] as $type) {
        $option = $snapshot['options'][$type] ?? null;
        $values[$lang[$type]] = $option
            ? displayAmount($option['price']) . ' ' . $lang['currency'] . ' · ' . $lang['check_in'] . ' ' . preg_replace('/^(\d\d:\d\d):00$/', '$1', $option['in'])
                . ' · ' . $lang[$type === 'overnight' ? 'next_day' : 'check_out'] . ' ' . preg_replace('/^(\d\d:\d\d):00$/', '$1', $option['out'])
            : $lang['edit_off'];
    }
    $names = array_map(fn($id) => $amenities[$id] ?? '#' . $id, $snapshot['amenities']);
    $values[$lang['place_amenities']] = $names ? implode(' · ', $names) : $lang['edit_none'];
    $values[$lang['photos']] = $snapshot['photos'] ? implode(' · ', array_map($photoName, $snapshot['photos'])) : $lang['edit_none'];
    $values[$lang['cover_photo']] = $snapshot['cover'] ? $photoName($snapshot['cover']) : $lang['edit_none'];
    return $values;
};
// Start from the listing as it was when the request was made.
$before = $describe($detail['base_snapshot']);
$after = $describe($detail['snapshot']);
?>
<h3><?= $lang['edit_changes'] ?></h3>
<?php foreach ($after as $label => $value): ?>
    <?php if ($value === $before[$label]) { continue; } ?>
    <div class="request-change d-grid">
        <strong><?= escapeHtml($label) ?></strong>
        <div><small class="d-block"><?= $lang['edit_base'] ?></small><bdi><?= escapeHtml($before[$label]) ?></bdi></div>
        <div><small class="d-block"><?= $lang['edit_proposed'] ?></small><bdi><?= escapeHtml($value) ?></bdi></div>
    </div>
<?php endforeach; ?>
<?php if ($detail['base_snapshot']['photos'] !== $detail['snapshot']['photos']
    || $detail['base_snapshot']['cover'] !== $detail['snapshot']['cover']): ?>
    <div class="request-gallery d-grid">
        <?php $missing = false; ?>
        <?php foreach ($detail['snapshot']['photos'] as $ref): ?>
            <?php
            $id = (int) $ref['id'];
            if ($ref['kind'] === 'existing') {
                $url = isset($publishedImages[$id]) ? '../' . $publishedImages[$id] : null;
            } else {
                // Only the current version of a pending request can preview new uploads.
                $url = $detail['status'] === 'pending' && (int) $detail['version'] === (int) $detail['current_version']
                    ? 'proposed-photo.php?id=' . $id : null;
            }
            if (!$url) {
                $missing = true;
                continue;
            }
            ?>
            <figure>
                <img src="<?= escapeHtml($url) ?>" alt="<?= escapeHtml($photoName($ref)) ?>" loading="lazy">
                <figcaption><?= escapeHtml($photoName($ref)) ?><?= $ref === $detail['snapshot']['cover'] ? ' · ' . $lang['cover_photo'] : '' ?></figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
    <?php if ($missing): ?><small><?= $lang['edit_photo_missing'] ?></small><?php endif; ?>
<?php endif; ?>
