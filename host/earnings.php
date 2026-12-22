<?php
/**
 * @var PDO $pdo
 * @var string $locale
 */

$hostDestination = 'host-earnings';
$hostSection = 'earnings.php';
require_once __DIR__ . '/../includes/setup/host.php';
require_once __DIR__ . '/../includes/reservations/host-reservations.php';

$places = array_column($host->getByOwner($ownerId), null, 'id');
$propertyInput = $_GET['property'] ?? '';
$propertyId = $propertyInput === '' ? null
    : filter_input(INPUT_GET, 'property', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($propertyInput !== '' && (!$propertyId || !isset($places[$propertyId]))) {
    http_response_code(404);
    showPageError($lang['host_property_unavailable']);
}
$periods = ['all' => 'host_period_all', 'current' => 'host_period_current',
    'previous' => 'host_period_previous', 'custom' => 'host_period_custom'];
$period = $_GET['period'] ?? 'all';
if (!is_string($period) || !isset($periods[$period])) {
    $period = 'all';
}
$currentMonth = $clock->modify('first day of this month')->setTime(0, 0);
$monthInput = $_GET['month'] ?? '';
$customMonth = is_string($monthInput) && $monthInput < '9999' ? Property::bookingDate($monthInput . '-01') : null;
if ($period === 'custom' && array_key_exists('month', $_GET) && !$customMonth) {
    $period = 'all';
}
$month = match ($period) {
    'current' => $currentMonth,
    'previous' => $currentMonth->modify('-1 month'),
    'custom' => $customMonth ?? $currentMonth,
    default => null,
};
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$earnings = new HostEarnings($pdo);
// Apply the same property and month to both the totals and the rows.
$totals = $earnings->totals($ownerId, $propertyId, $month);
$payments = $earnings->payments($ownerId, $propertyId, $month, $page);
$hasNext = count($payments) > HostEarnings::PAGE_SIZE;
if ($hasNext) {
    array_pop($payments);
}
$monthValue = $period === 'custom' ? $month->format('Y-m') : '';
$filters = ['property' => $propertyId, 'period' => $period, 'month' => $monthValue, 'page' => $page];
$pageUrl = static fn (int $number): string => '?' . escapeHtml(
    http_build_query(['page' => $number, 'lang' => $locale] + $filters)
);
$pageTitle = $lang['host_earnings'];
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <h1><?= $pageTitle ?></h1>
    <form class="host-filters d-flex flex-wrap align-items-end" method="get" data-host-filters>
        <input type="hidden" name="lang" value="<?= $locale ?>">
        <select name="property" aria-label="<?= escapeHtml($lang['place_name']) ?>">
            <option value=""><?= $lang['host_all_properties'] ?></option>
            <?php foreach ($places as $place): ?>
                <option value="<?= (int) $place['id'] ?>" <?= (int) $place['id'] === $propertyId ? 'selected' : '' ?>><?= escapeHtml($place["name_$locale"]) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="period" aria-label="<?= escapeHtml($lang['host_period']) ?>">
            <?php foreach ($periods as $key => $label): ?>
                <option value="<?= $key ?>" <?= $key === $period ? 'selected' : '' ?>><?= $lang[$label] ?></option>
            <?php endforeach; ?>
        </select>
        <input type="month" name="month" min="1000-01" max="9998-12" value="<?= $monthValue ?>"
            aria-label="<?= escapeHtml($lang['host_month_year']) ?>">
    </form>
    <p class="host-earnings-notice d-flex align-items-center gap-2"><?php icon('wallet'); ?> <?= $lang['host_earnings_payment_notice'] ?></p>
    <p class="muted"><?= $lang['host_earnings_filter_basis'] ?></p>
    <dl class="host-metrics host-earnings-metrics">
        <?php foreach (['total' => ['host_earnings_total', 'date'], 'received' => ['host_received', 'wallet'],
            'simulated' => ['host_earnings_simulated', 'check'],
            'refunded' => ['payment_amount_returned', 'wallet'],
            'remaining' => ['host_remaining', 'overview']] as $field => [$label, $glyph]): ?>
            <div class="host-metric card">
                <dt><span class="metric-icon d-grid"><?php icon($glyph); ?></span><?= $lang[$label] ?></dt>
                <dd><bdi><?= displayAmount($totals[$field]) ?></bdi> <?= $lang['jod'] ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <section class="dashboard-section">
        <h2><?= $lang['host_payment_history'] ?></h2>
        <?php if (!$payments): ?>
            <p class="host-empty muted card"><?= $lang['host_no_payments'] ?></p>
        <?php else: ?>
            <div class="host-bookings d-grid">
                <?php foreach ($payments as $payment): ?>
                    <article class="host-booking card">
                        <header>
                            <div>
                                <h3 dir="auto"><?= escapeHtml($payment["name_$locale"]) ?></h3>
                                <p class="muted"><bdi>#<?= (int) $payment['id'] ?></bdi> · <?= $lang['host_guest'] ?> <bdi><?= escapeHtml($payment['guest_name']) ?></bdi></p>
                            </div>
                            <div class="host-booking-badges d-flex flex-wrap">
                                <?php if ($payment['booking_source'] === 'manual'): ?>
                                    <span class="badge host-booking-status"><?= $lang['host_action_manual_badge'] ?></span>
                                <?php endif; ?>
                                <?php if ($payment['status'] === 'cancelled'): ?>
                                    <span class="badge host-booking-status" data-status="cancelled"><?= $lang['booking_status_cancelled'] ?></span>
                                <?php endif; ?>
                            </div>
                        </header>
                        <?php require __DIR__ . '/../includes/payments/host-payment-entry.php'; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($page > 1 || $hasNext): ?>
            <nav class="host-pages justify-content-center d-flex flex-wrap align-items-end" aria-label="<?= $lang['reservation_pages'] ?>">
                <?php if ($page > 1): ?><a href="<?= $pageUrl($page - 1) ?>"><?= $lang['reservation_previous_page'] ?></a><?php endif; ?>
                <bdi><?= $page ?></bdi>
                <?php if ($hasNext): ?><a href="<?= $pageUrl($page + 1) ?>"><?= $lang['reservation_next_page'] ?></a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</main>
</div>
</body>
</html>
