<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../includes/properties/property-display.php';
require_once __DIR__ . '/../classes/admin/AdminStats.php';

$stats = new AdminStats($pdo);
$revenue = $stats->revenue();
$metrics = [
    ['admin_stat_reservations', 'date', $stats->totalReservations()],
    ['admin_stat_occupancy', 'check', $stats->occupancyRate(Property::bookingClock()) . '%'],
    ['admin_stat_customers', 'people', $stats->totalCustomers()],
    ['admin_stat_revenue', 'wallet', displayAmount($revenue['total']) . ' ' . $lang['jod']],
];
$adminEditsPage = true;
$metricCards = true;
$pageTitle = $lang['admin_stat_title'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page admin-review">
    <h1><?= $pageTitle ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>
    <div class="host-metrics grid">
        <?php foreach ($metrics as [$label, $glyph, $value]): ?>
            <div class="host-metric g-col-2 g-col-md-1 card">
                <dl>
                    <dt><span class="metric-icon d-grid"><?php icon($glyph); ?></span><?= $lang[$label] ?></dt>
                    <dd><bdi><?= escapeHtml((string) $value) ?></bdi></dd>
                </dl>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ((float) $revenue['simulated'] !== 0.0): ?>
        <p class="muted">
            <?= sprintf($lang['admin_stat_simulated'], '<bdi>' . displayAmount($revenue['simulated']) . '</bdi> ' . $lang['jod']) ?>
        </p>
    <?php endif; ?>
</main>
</body>
</html>
