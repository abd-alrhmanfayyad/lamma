<?php
/**
 * @var array $user
 * @var string $hostSection
 * @var bool $fromCalendar
 * @var array $lang
 * @var string $locale
 * @var Closure $hostAsset
 */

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
// Keep cancellations under the section the host came from.
$hostNavSection = match ($hostSection) {
    'payment.php', 'payment-adjustment.php' => 'reservations.php',
    'cancellation.php' => $fromCalendar ? 'calendar.php' : 'reservations.php',
    default => $hostSection,
};
?>
<div class="host-layout d-grid align-items-start">
    <aside class="host-sidebar">
        <details class="host-side-menu" open>
            <summary>
                <?php icon('menu'); ?>
                <span>
                    <?= $lang['host_navigation'] ?>
                    <?php if (isset($hostLinks[$hostNavSection])): ?>
                        <small><?= $lang[$hostLinks[$hostNavSection][0]] ?></small>
                    <?php endif; ?>
                </span>
                <?php icon('down'); ?>
            </summary>
            <nav aria-label="<?= $lang['host_navigation'] ?>">
                <?php foreach ($hostLinks as $path => [$label, $glyph]): ?>
                    <?php $current = $hostSection === $path ? 'page' : 'location'; ?>
                    <a href="<?= $path ?>?lang=<?= $locale ?>"
                       <?php if ($hostNavSection === $path): ?>aria-current="<?= $current ?>"<?php endif; ?>>
                        <?php icon($glyph); ?> <?= $lang[$label] ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </details>
    </aside>
    <script src="<?= $hostAsset('assets/js/host-navigation.js') ?>" defer></script>
