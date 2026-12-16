<?php
$hostDestination = 'host-earnings';
$hostSection = 'earnings.php';
require_once __DIR__ . '/../includes/host.php';
require_once __DIR__ . '/../includes/host-reservations.php';

$places = array_column($host->getByOwner($ownerId), null, 'id');
$propertyInput = $_GET['property'] ?? '';
$propertyId = $propertyInput === '' ? null
    : filter_input(INPUT_GET, 'property', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($propertyInput !== '' && (!$propertyId || !isset($places[$propertyId]))) {
    http_response_code(404);
    exit(escapeHtml($lang['host_property_unavailable']));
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
$month = match ($period) {
    'current' => $currentMonth,
    'previous' => $currentMonth->modify('-1 month'),
    'custom' => $customMonth ?? $currentMonth,
    default => null,
};
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$earnings = new HostEarnings($pdo);
$totals = $earnings->totals($ownerId, $propertyId, $month);
$payments = $earnings->payments($ownerId, $propertyId, $month, $page);
$hasNext = count($payments) > HostEarnings::PAGE_SIZE;
if ($hasNext) {
    array_pop($payments);
}
$monthValue = ($customMonth ?? $currentMonth)->format('Y-m');
$filters = ['property' => $propertyId, 'period' => $period, 'month' => $monthValue, 'page' => $page];
$pageUrl = static fn (int $number): string => '?' . escapeHtml(
    http_build_query(['page' => $number, 'lang' => $locale] + $filters)
);
$pageTitle = $lang['host_earnings'];
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/host-sidebar.php';
?>
<main class="host-page dashboard-page">
    <h1><?= $pageTitle ?></h1>
    <p class="host-earnings-notice"><?php icon('wallet'); ?> <?= $lang['payment_simulated'] ?></p>
    <p class="muted"><?= $lang['host_earnings_filter_basis'] ?></p>
    <form class="host-filters" method="get">
        <input type="hidden" name="lang" value="<?= $locale ?>">
        <label><?= $lang['place_name'] ?>
            <select name="property">
                <option value=""><?= $lang['host_all_properties'] ?></option>
                <?php foreach ($places as $place): ?>
                    <option value="<?= (int) $place['id'] ?>" <?= (int) $place['id'] === $propertyId ? 'selected' : '' ?>><?= escapeHtml($place["name_$locale"]) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><?= $lang['host_period'] ?>
            <select name="period">
                <?php foreach ($periods as $key => $label): ?>
                    <option value="<?= $key ?>" <?= $key === $period ? 'selected' : '' ?>><?= $lang[$label] ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><?= $lang['host_month_year'] ?>
            <input type="month" name="month" min="1000-01" max="9998-12" value="<?= $monthValue ?>">
        </label>
        <button class="primary" type="submit"><?= $lang['host_filter'] ?></button>
    </form>
    <dl class="host-metrics host-earnings-metrics">
        <?php foreach (['total' => ['host_earnings_total', 'date'], 'received' => ['host_received', 'wallet'],
            'remaining' => ['host_remaining', 'overview']] as $field => [$label, $glyph]): ?>
            <div class="host-metric">
                <dt><span class="metric-icon"><?php icon($glyph); ?></span><?= $lang[$label] ?></dt>
                <dd><bdi><?= displayAmount($totals[$field]) ?></bdi> <?= $lang['jod'] ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <section class="dashboard-section">
        <h2><?= $lang['host_payment_history'] ?></h2>
        <?php if (!$payments): ?>
            <p class="host-empty muted"><?= $lang['host_no_payments'] ?></p>
        <?php else: ?>
            <div class="host-bookings">
                <?php foreach ($payments as $payment): ?>
                    <article class="host-booking">
                        <header>
                            <div>
                                <h3 dir="auto"><?= escapeHtml($payment["name_$locale"]) ?></h3>
                                <p class="muted"><bdi>#<?= (int) $payment['id'] ?></bdi> · <?= $lang['host_guest'] ?> <bdi><?= escapeHtml($payment['guest_name']) ?></bdi></p>
                            </div>
                        </header>
                        <dl>
                            <div><dt><?= $lang['host_paid_at'] ?></dt><dd><bdi><?= escapeHtml($payment['paid_at'] ?? '—') ?></bdi></dd></div>
                            <div><dt><?= $lang['payment_type_label'] ?></dt><dd><?= $lang['payment_type_' . $payment['payment_type']] ?? '—' ?></dd></div>
                            <div><dt><?= $lang['payment_paid_amount'] ?></dt><dd><bdi><?= displayAmount($payment['amount']) ?></bdi> <?= $payment['currency'] === 'JOD' ? $lang['jod'] : escapeHtml($payment['currency']) ?></dd></div>
                            <div><dt><?= $lang['host_payment_method'] ?></dt><dd><?= $payment['payment_method'] === 'mock' ? $lang['payment_title'] : escapeHtml($payment['payment_method'] ?? '—') ?></dd></div>
                        </dl>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($page > 1 || $hasNext): ?>
            <nav class="host-pages" aria-label="<?= $lang['reservation_pages'] ?>">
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
