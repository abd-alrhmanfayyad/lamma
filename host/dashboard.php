<?php
$hostDestination = 'host-dashboard';
require_once __DIR__ . '/../includes/host.php';
require_once __DIR__ . '/../includes/host-reservations.php';

$listingCounts = $host->countByOwner($ownerId);
$bookingTotals = $hostReservations->summary($ownerId, $clock);
$reservations = $hostReservations->upcoming($ownerId, $clock);
$latest = $host->getByOwner($ownerId, 3);
$metrics = [
    ['host_all_properties', 'host', (int) $listingCounts['total']],
    ['host_checkins', 'date', $bookingTotals['upcoming']],
    ['host_received', 'wallet', displayAmount($bookingTotals['received']) . ' ' . $lang['jod']],
    ['host_awaiting', 'check', (int) $listingCounts['pending']],
];
$pageTitle = $lang['host_dashboard'];
$hostSection = 'dashboard.php';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <div class="page-title">
        <h1><?= sprintf($lang['host_welcome'], '<bdi>' . escapeHtml($user['name']) . '</bdi>') ?></h1>
        <?php if ($user['can_list_properties']): ?>
            <a class="primary" href="add-property.php"><?= $lang['host_add_property'] ?></a>
        <?php endif; ?>
    </div>
    <dl class="host-metrics">
        <?php foreach ($metrics as [$label, $glyph, $value]): ?>
            <div class="host-metric">
                <dt><span class="metric-icon"><?php icon($glyph); ?></span><?= $lang[$label] ?></dt>
                <dd><?= $value ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <section class="dashboard-section">
        <div class="section-title">
            <h2><?= $lang['host_checkins'] ?></h2>
            <a href="reservations.php"><?= $lang['incoming_reservations'] ?></a>
        </div>
        <?php if ($reservations): ?>
            <?php require __DIR__ . '/../includes/host-reservation-cards.php'; ?>
        <?php else: ?>
            <p class="host-empty muted"><?= $lang['host_no_checkins'] ?></p>
        <?php endif; ?>
    </section>
    <section class="dashboard-section">
        <div class="section-title">
            <h2><?= $lang['host_latest'] ?></h2>
            <a href="my-properties.php"><?= $lang['my_properties'] ?></a>
        </div>
        <?php if ($latest): ?>
            <div class="host-latest">
                <?php foreach ($latest as $place): ?>
                    <article>
                        <?php if ($place['image_path']): ?>
                            <img src="../<?= escapeHtml($place['image_path']) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <div class="no-photo"><?php icon('host'); ?></div>
                        <?php endif; ?>
                        <div>
                            <h3 dir="auto"><?= escapeHtml($place["name_$locale"]) ?></h3>
                            <span class="status <?= escapeHtml($place['approval_status']) ?>"><?= $lang[$place['approval_status']] ?></span>
                            <?php if (!$place['is_active']): ?>
                                <span class="status"><?= $lang['inactive'] ?></span>
                            <?php endif; ?>
                            <?php if ($place['price'] !== null): ?>
                                <p><?= $lang['from'] ?> <bdi><?= displayAmount($place['price']) ?></bdi> <?= $lang['currency'] ?></p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="host-empty muted"><?= $lang['no_listings'] ?></p>
        <?php endif; ?>
    </section>
</main>
</div>
</body>
</html>
