<?php
/**
 * @var PDO $pdo
 * @var string $locale
 * @var array $lang
 * @var string $beforeLabel
 * @var string $afterLabel
 */

if (!isset($before, $after, $adminId)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../classes/properties/Category.php';
require_once __DIR__ . '/../../classes/properties/HostProperty.php';

$categories = array_column((new Category($pdo))->getAll(), 'name_' . $locale, 'id');
$amenities = array_column((new HostProperty($pdo))->getAmenities(), 'name_' . $locale, 'id');
$left = $before['place'];
$right = $after['place'];
$basics = [];
foreach (['name', 'description', 'city', 'address'] as $field) {
    foreach ([$locale, $locale === 'ar' ? 'en' : 'ar'] as $language) {
        $key = $field . '_' . $language;
        // New listings have no address, so there is nothing to compare.
        if ($field === 'address' && $left[$key] === '' && $right[$key] === '') {
            continue;
        }
        $basics[] = [$lang[$field] . ' ' . $lang[$language], $left[$key], $right[$key], $language];
    }
}
// Compare category IDs even if two categories share a translated name.
$basics[] = [
    $lang['category'],
    $categories[$left['category_id']] ?? '#' . $left['category_id'],
    $categories[$right['category_id']] ?? '#' . $right['category_id'],
    null,
    $left['category_id'] !== $right['category_id'],
];
$oldLocation = MapLocation::text($left);
$newLocation = MapLocation::text($right);
$basics[] = [$lang['map_location'], $oldLocation, $newLocation];
$basics[] = [$lang['capacity'], (string) $left['capacity'], (string) $right['capacity']];

// Present equivalent decimal and time formats identically on both sides.
$decimal = static fn (string $value): string => str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
$clock = static fn (string $value): string => preg_replace('/^([0-9]{2}:[0-9]{2}):00$/D', '$1', $value);
$deposit = [[$lang['deposit'], $decimal($left['deposit_percentage']) . '%', $decimal($right['deposit_percentage']) . '%']];
$groups = [$lang['basics'] => $basics, $lang['rates'] => $deposit];
foreach (['day_use', 'overnight'] as $type) {
    $oldOption = $before['options'][$type] ?? null;
    $newOption = $after['options'][$type] ?? null;
    $groups[$lang[$type]] = [
        [
            $lang['admin_edit_booking_type'],
            $lang[$oldOption ? 'admin_edit_option_on' : 'admin_edit_option_off'],
            $lang[$newOption ? 'admin_edit_option_on' : 'admin_edit_option_off'],
        ],
        [
            $lang['price'],
            $oldOption ? $decimal($oldOption['price']) : null,
            $newOption ? $decimal($newOption['price']) : null,
        ],
        [$lang['check_in'], $oldOption ? $clock($oldOption['in']) : null, $newOption ? $clock($newOption['in']) : null],
        [
            $lang[$type === 'overnight' ? 'next_day' : 'check_out'],
            $oldOption ? $clock($oldOption['out']) : null,
            $newOption ? $clock($newOption['out']) : null,
        ],
    ];
}
$amenityNames = static function (array $ids) use ($amenities, $lang): string {
    return $ids ? implode(' · ', array_map(static fn (int $id): string => $amenities[$id] ?? '#' . $id, $ids))
        : $lang['review_no_amenities'];
};
$groups[$lang['review_amenities']] = [[
    $lang['review_amenities'],
    $amenityNames($before['amenities']),
    $amenityNames($after['amenities']),
    null,
    $before['amenities'] !== $after['amenities'],
]];
?>
<?php foreach ($groups as $heading => $rows): ?>
    <section class="admin-edit-values">
        <h2><?= escapeHtml($heading) ?></h2>
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= $beforeLabel ?></th>
                    <th scope="col"><?= $afterLabel ?></th>
                </tr>
            </thead>
            <?php foreach ($rows as $row): ?>
                <?php
                [$label, $beforeValue, $afterValue] = $row;
                $language = $row[3] ?? null;
                // Use the ID comparison when available, otherwise compare the displayed values.
                $changed = $row[4] ?? ($beforeValue !== $afterValue);
                ?>
                <tbody<?= $changed ? ' class="admin-edit-changed"' : '' ?>>
                    <tr>
                        <th scope="rowgroup" colspan="2">
                            <?= escapeHtml($label) ?>
                            <?php if ($changed): ?><small><?= $lang['admin_edit_changed'] ?></small><?php endif; ?>
                        </th>
                    </tr>
                    <tr>
                        <?php foreach ([$beforeValue, $afterValue] as $value): ?>
                            <td<?= $language ? ' lang="' . $language . '"' : '' ?>>
                                <bdi><?= escapeHtml($value ?? '—') ?></bdi>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                </tbody>
            <?php endforeach; ?>
        </table>
    </section>
<?php endforeach; ?>
<?php if ($newLocation !== null && $newLocation !== $oldLocation): ?>
    <section class="admin-edit-map">
        <h2><?= $lang['map_location'] ?> · <?= $afterLabel ?></h2>
        <?php placeMap('pin', $right['latitude'], $right['longitude']); ?>
        <a class="edit-link" href="<?= escapeHtml(MapLocation::googleMapsUrl($right)) ?>"
           target="_blank" rel="noopener noreferrer"><?= $lang['map_google'] ?></a>
    </section>
<?php endif; ?>
