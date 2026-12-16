<?php
$hostLinks = [
    'dashboard.php' => ['host_overview', 'overview'],
    'my-properties.php' => ['my_properties', 'host'],
    'reservations.php' => ['incoming_reservations', 'date'],
    'calendar.php' => ['host_calendar', 'date'],
    'earnings.php' => ['host_earnings', 'wallet'],
];
if ($user['can_list_properties']) {
    $hostLinks['add-property.php'] = ['host_add_property', 'plus'];
}
?>
<div class="host-layout">
    <aside class="host-sidebar">
        <details class="host-side-menu" open>
            <summary><?php icon('menu'); ?> <?= $lang['host_navigation'] ?> <?php icon('down'); ?></summary>
            <nav aria-label="<?= $lang['host_navigation'] ?>">
                <?php foreach ($hostLinks as $path => [$label, $glyph]): ?>
                    <a href="<?= $path ?>?lang=<?= $locale ?>" <?= $hostSection === $path ? 'aria-current="page"' : '' ?>>
                        <?php icon($glyph); ?> <?= $lang[$label] ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </details>
    </aside>
