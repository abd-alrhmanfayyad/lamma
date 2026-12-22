<?php
/** @var string $locale */

require_once __DIR__ . '/../includes/setup/admin.php';
require_once __DIR__ . '/../classes/admin/AdminStats.php';
require_once __DIR__ . '/../classes/admin/AdminReservation.php';

$lang = array_merge($lang, require __DIR__ . "/../languages/booking_$locale.php",
    require __DIR__ . "/../languages/reservations_$locale.php");
$clock = Property::bookingClock();
$stats = new AdminStats($pdo);
$revenue = $stats->revenue();
$metrics = [
    ['admin_stat_revenue', 'wallet', displayAmount($revenue['total']) . ' ' . $lang['jod']],
    ['admin_stat_reservations', 'date', $stats->totalReservations()],
    ['admin_stat_occupancy', 'check', $stats->occupancyRate($clock) . '%'],
    ['admin_stat_customers', 'people', $stats->totalCustomers()],
];
$months = $stats->monthlyRevenue($clock);
$monthNames = explode('|', $lang['host_month_names']);
$topProperties = $stats->topProperties();
// The admin list is already sorted from newest to oldest.
$latest = array_slice((new AdminReservation($pdo))->getPage('all', $clock, 1), 0, 5);

// The largest value fills its bar. Refunds can make a month negative, so its bar stays empty.
$barSize = static fn (float $value, float $largest): string =>
    ($largest > 0 ? round(max(0, $value) / $largest * 100, 1) : 0) . '%';
$bestMonth = (float) max($months);
$mostBooked = (float) ($topProperties[0]['bookings'] ?? 0);

$adminEditsPage = true;
$metricCards = true;
$pageTitle = $lang['admin_stat_title'];
require __DIR__ . '/../includes/layout/header.php';
?>
<main class="host-page dashboard-page admin-review">
    <h1><?= $pageTitle ?></h1>
    <?php require __DIR__ . '/../includes/layout/admin-nav.php'; ?>

    <div class="host-metrics grid">
        <?php foreach ($metrics as [$label, $glyph, $value]): ?>
            <div class="host-metric g-col-2 g-col-md-1 card <?= $label === 'admin_stat_revenue' ? 'dash-highlight' : '' ?>">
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

    <div class="dash-panels">
        <section class="dash-panel card">
            <h2><?= $lang['admin_stat_months'] ?> (<?= $lang['jod'] ?>)</h2>
            <ul class="dash-bars dash-months">
                <?php foreach ($months as $month => $total): ?>
                    <li>
                        <span class="dash-label"><?= $monthNames[(int) substr($month, 5) - 1] ?></span>
                        <span class="dash-bar"><span style="--size: <?= $barSize((float) $total, $bestMonth) ?>"></span></span>
                        <bdi><?= displayAmount($total) ?></bdi>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="dash-panel card">
            <h2><?= $lang['admin_stat_top'] ?></h2>
            <?php if (!$topProperties): ?>
                <p class="muted"><?= $lang['admin_stat_top_empty'] ?></p>
            <?php endif; ?>
            <ul class="dash-bars">
                <?php foreach ($topProperties as $place): ?>
                    <li>
                        <bdi class="dash-label"><?= escapeHtml($place["name_$locale"]) ?></bdi>
                        <span class="dash-bar"><span style="--size: <?= $barSize((float) $place['bookings'], $mostBooked) ?>"></span></span>
                        <bdi><?= (int) $place['bookings'] ?></bdi>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>

    <section class="dash-panel card">
        <div class="section-title">
            <h2><?= $lang['admin_stat_latest'] ?></h2>
            <a href="reservations.php?lang=<?= $locale ?>"><?= $lang['admin_stat_view_all'] ?></a>
        </div>
        <?php if (!$latest): ?>
            <p class="muted"><?= $lang['admin_stat_latest_empty'] ?></p>
        <?php else: ?>
            <table class="table dash-latest">
                <thead>
                    <tr>
                        <th scope="col"><?= $lang['admin_booking_guest'] ?></th>
                        <th scope="col"><?= $lang['admin_booking_property'] ?></th>
                        <th scope="col"><?= $lang['check_in'] ?></th>
                        <th scope="col"><?= $lang['admin_booking_status'] ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($latest as $row): ?>
                        <tr>
                            <td><bdi><?= escapeHtml((string) $row['guest_name']) ?></bdi></td>
                            <td><bdi><?= escapeHtml($row["name_$locale"]) ?></bdi></td>
                            <td data-label="<?= escapeHtml($lang['check_in']) ?>"><bdi><?= escapeHtml(substr($row['start_datetime'], 0, 16)) ?></bdi></td>
                            <td><span class="badge admin-status" data-status="<?= $row['status'] ?>"><?= $lang['booking_status_' . $row['status']] ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
