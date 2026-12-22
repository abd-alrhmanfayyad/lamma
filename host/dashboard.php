<?php
/** @var string $locale */

$hostDestination = 'host-dashboard';
require_once __DIR__ . '/../includes/setup/host.php';
require_once __DIR__ . '/../includes/reservations/host-reservations.php';

$listingCounts = $host->countByOwner($ownerId);
$bookingTotals = $hostReservations->summary($ownerId, $clock);
$upcoming = $hostReservations->upcoming($ownerId, $clock);
$ongoing = $hostReservations->ongoing($ownerId, $clock);
// Keep the full list on My Properties.
$latest = $host->getByOwner($ownerId, 3);
$dashboardUrl = static fn (string $path, array $query = []): string => escapeHtml(
    $path . '?' . http_build_query($query + ['lang' => $locale])
);
$metrics = [
    ['host_all_properties', 'host', (int) $listingCounts['total'], $dashboardUrl('my-properties.php')],
    ['host_checkins', 'date', $bookingTotals['upcoming'], $dashboardUrl('reservations.php', ['filter' => 'upcoming'])],
    ['host_received', 'wallet', displayAmount($bookingTotals['received']) . ' ' . $lang['jod'], $dashboardUrl('earnings.php')],
    ['host_awaiting', 'check', (int) $listingCounts['pending'], $dashboardUrl('my-properties.php', ['status' => 'pending'])],
];
$pageTitle = $lang['host_dashboard'];
$hostSection = 'dashboard.php';
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page dashboard-page" data-host-dashboard>
    <div class="page-title d-flex align-items-center flex-wrap justify-content-between">
        <h1><?= sprintf($lang['host_welcome'], '<bdi>' . escapeHtml($user['name']) . '</bdi>') ?></h1>
        <?php if ($user['can_list_properties']): ?>
            <a class="btn btn-primary" href="add-property.php"><?= $lang['host_add_property'] ?></a>
        <?php endif; ?>
    </div>
    <div class="host-metrics grid">
        <?php foreach ($metrics as [$label, $glyph, $value, $url]): ?>
            <a class="host-metric host-card-link g-col-2 g-col-md-1 card" href="<?= $url ?>">
                <dl>
                    <dt><span class="metric-icon d-grid"><?php icon($glyph); ?></span><?= $lang[$label] ?></dt>
                    <dd><?= $value ?></dd>
                </dl>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if ($ongoing): ?>
        <section class="dashboard-section">
            <div class="section-title">
                <h2><?= $lang['host_ongoing_bookings'] ?></h2>
                <a href="<?= $dashboardUrl('reservations.php', ['filter' => 'ongoing']) ?>"><?= $lang['incoming_reservations'] ?></a>
            </div>
            <?php $reservations = $ongoing; require __DIR__ . '/../includes/reservations/host-reservation-cards.php'; ?>
        </section>
    <?php endif; ?>
    <section class="dashboard-section">
        <div class="section-title">
            <h2><?= $lang['host_checkins'] ?></h2>
            <a href="<?= $dashboardUrl('reservations.php') ?>"><?= $lang['incoming_reservations'] ?></a>
        </div>
        <?php if ($upcoming): ?>
            <?php $reservations = $upcoming; require __DIR__ . '/../includes/reservations/host-reservation-cards.php'; ?>
        <?php else: ?>
            <p class="host-empty muted card"><?= $lang['host_no_checkins'] ?></p>
        <?php endif; ?>
    </section>
    <section class="dashboard-section">
        <div class="section-title">
            <h2><?= $lang['host_latest'] ?></h2>
            <a href="<?= $dashboardUrl('my-properties.php') ?>"><?= $lang['my_properties'] ?></a>
        </div>
        <?php if ($latest): ?>
            <div class="host-latest d-grid">
                <?php foreach ($latest as $place): ?>
                    <?php
                    $placeId = (int) $place['id'];
                    $url = $place['approval_status'] === 'approved' && $place['is_active']
                        ? $dashboardUrl('../property.php', ['id' => $placeId])
                        : $dashboardUrl('my-properties.php') . '#property-' . $placeId;
                    ?>
                    <a class="host-card-link card" href="<?= $url ?>">
                        <?php if ($place['image_path']): ?>
                            <img src="../<?= escapeHtml($place['image_path']) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <div class="no-photo"><?php icon('host'); ?></div>
                        <?php endif; ?>
                        <div>
                            <h3 dir="auto"><?= escapeHtml($place["name_$locale"]) ?></h3>
                            <span class="badge status <?= escapeHtml($place['approval_status']) ?>"><?= $lang[$place['approval_status']] ?></span>
                            <?php if (!$place['is_active']): ?>
                                <span class="badge status"><?= $lang['inactive'] ?></span>
                            <?php endif; ?>
                            <?php if ($place['price'] !== null): ?>
                                <p><?= $lang['from'] ?> <bdi><?= displayAmount($place['price']) ?></bdi> <?= $lang['currency'] ?></p>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="host-empty muted card"><?= $lang['no_listings'] ?></p>
        <?php endif; ?>
    </section>
    <?php require __DIR__ . '/../includes/payments/host-payment-dialog.php'; ?>
</main>
</div>
</body>
</html>
