<?php
/**
 * @var array $lang
 * @var DateTimeImmutable $month
 * @var bool $activePlace
 * @var string $today
 * @var string $day
 * @var DateTimeImmutable $clock
 * @var int|null $propertyId
 * @var string $monthValue
 * @var string $actionUrl
 * @var array|null $calendar
 * @var array $calendarOptions
 * @var array $places
 * @var string $locale
 * @var array $months
 * @var Closure $calendarUrl
 * @var string $dir
 * @var DateTimeImmutable $selectionStart
 */

$statusKeys = ['available', 'confirmed', 'ongoing', 'held', 'blocked', 'outside', 'past'];
$statusLabels = [];
foreach ($statusKeys as $status) {
    $statusLabels[$status] = $lang['host_calendar_' . $status];
}
$weekdays = explode('|', $lang['host_weekdays']);
$nextMonth = $month->modify('+1 month');
$previousMonth = $month->modify('-1 month');
$canEdit = (bool) $activePlace;
$fromDay = max($today, $day);
// Suggest a start at least five minutes ahead, or midnight on a later day.
$customStart = max($clock->modify('+5 minutes')->format('Y-m-d\TH:i'), $fromDay . 'T00:00');
$temporaryLabels = [
    'blocked' => $statusLabels['blocked'], 'close' => $lang['host_monthly_close'], 'open' => $lang['host_monthly_open'],
    'draft' => $lang['host_monthly_draft'], 'invalid' => $lang['host_action_bad_range'],
    'conflict' => $lang['host_monthly_conflict'], 'changed' => $lang['host_monthly_refresh'], 'whole' => $lang['host_action_whole'],
    'partial' => $lang['host_action_partial'], 'from' => $lang['host_action_from'], 'until' => $lang['host_action_until'],
    'stage' => $lang['host_monthly_stage'], 'split' => $lang['host_monthly_open_details'],
    'failed' => $lang['host_action_failed'], 'confirmations' => $lang['host_monthly_review_draft'],
    'limit' => $lang['host_monthly_invalid'],
];
?>
<section class="host-monthly" data-host-monthly data-property="<?= (int) $propertyId ?>" data-day="<?= $day ?>"
    data-month="<?= $monthValue ?>" data-save-url="<?= escapeHtml($actionUrl) ?>" data-csrf="<?= escapeHtml($_SESSION['csrf']) ?>">
<?php /* Pass closures and busy periods to the calendar so it can flag conflicts. */ ?>
    <script type="application/json" data-monthly-data><?= json_encode(
        ['days' => $calendar['days'], 'blocks' => $calendar['blocks'], 'busy' => $calendar['busy'],
         'now' => $calendar['now'], 'today' => $today, 'labels' => $temporaryLabels + $statusLabels,
         'types' => array_intersect_key($lang, $calendarOptions)],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
    <header class="monthly-top">
        <div>
            <h2><?= $lang['host_monthly_title'] ?></h2>
            <p><?php icon('host'); ?> <bdi><?= escapeHtml($places[$propertyId]["name_$locale"]) ?></bdi></p>
        </div>
        <p><?php icon('date'); ?> <?= $lang['host_action_timezone'] ?></p>
    </header>
    <?php if (isset($flash['message'])): ?>
        <p class="host-action-message" data-monthly-result="<?= $flash['success'] ? 'saved' : 'error' ?>"
            tabindex="-1" role="<?= $flash['success'] ? 'status' : 'alert' ?>"><?= $lang[$flash['message']] ?></p>
    <?php endif; ?>
    <div class="monthly-layout d-grid align-items-start">
        <div class="monthly-main">
            <div class="monthly-nav">
                <h3><?= $months[(int) $month->format('n') - 1] ?> <bdi><?= $month->format('Y') ?></bdi></h3>
                <nav aria-label="<?= $lang['host_calendar'] ?>">
                    <?php if ($monthValue > '1000-01'): ?>
                        <a data-calendar-link href="<?= $calendarUrl(['month' => $previousMonth->format('Y-m'), 'day' => null]) ?>"
                            aria-label="<?= $lang['host_previous_month'] ?>"><?php icon($dir === 'rtl' ? 'right' : 'left'); ?></a>
                    <?php endif; ?>
                    <a data-calendar-link href="<?= $calendarUrl(['month' => substr($today, 0, 7), 'day' => $today]) ?>"><?= $lang['host_today'] ?></a>
                    <?php if ($monthValue < '9998-12'): ?>
                        <a data-calendar-link href="<?= $calendarUrl(['month' => $nextMonth->format('Y-m'), 'day' => null]) ?>"
                            aria-label="<?= $lang['host_next_month'] ?>"><?php icon($dir === 'rtl' ? 'left' : 'right'); ?></a>
                    <?php endif; ?>
                </nav>
            </div>
            <div class="monthly-days d-grid">
                <?php foreach ($weekdays as $weekday): ?><span class="monthly-weekday"><?= $weekday ?></span><?php endforeach; ?>
                <?php for ($gap = 1; $gap < (int) $month->format('N'); $gap++): ?><span aria-hidden="true"></span><?php endfor; ?>
                <?php foreach ($calendar['days'] as $date => $slots): ?>
                    <?php
                    $description = $date;
                    foreach ($slots as $key => $slot) {
                        $description .= ' · ' . $lang[$key] . ' ' . $statusLabels[$slot['status']];
                    }
                    ?>
                    <a data-calendar-link data-monthly-day="<?= $date ?>" class="monthly-date d-flex flex-column align-items-center justify-content-center"
                        href="<?= $calendarUrl(['day' => $date]) ?>" <?= $date === $day ? 'aria-current="date"' : '' ?>
                        <?= $date === $today ? 'data-today' : '' ?> <?= $date < $today ? 'data-past' : '' ?>
                        aria-label="<?= escapeHtml($description) ?>">
                        <bdi><?= (int) substr($date, -2) ?></bdi>
                        <span class="monthly-indicators" aria-hidden="true">
                            <?php foreach ($slots as $key => $slot): ?>
                                <i data-marker="<?= $key ?>" data-status="<?= $slot['status'] ?>"></i>
                            <?php endforeach; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
            <ul class="monthly-legend">
                <?php foreach ($statusLabels as $status => $label): ?>
                    <li><i data-status="<?= $status ?>"></i> <?= $label ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($calendarOptions) === 2): ?>
                <p class="monthly-guide"><?= $lang['host_monthly_markers'] ?></p>
            <?php endif; ?>
        </div>
        <aside class="monthly-panel" aria-labelledby="host-monthly-selected">
            <div class="monthly-panel-title">
                <h3 id="host-monthly-selected" tabindex="-1"><?= $weekdays[(int) $selectionStart->format('N') - 1] ?> ·
                    <bdi><?= $selectionStart->format('j') ?></bdi> <?= $months[(int) $selectionStart->format('n') - 1] ?></h3>
                <?php icon('date'); ?>
            </div>
            <?php foreach ($calendar['days'][$day] as $key => $slot): ?>
                <div class="monthly-slot">
                    <div>
                        <h4><?php icon($key === 'overnight' ? 'moon' : 'sun'); ?> <?= $lang[$key] ?></h4>
                        <p><bdi dir="ltr"><?= substr($slot['start'], 11, 5) ?> – <?= substr($slot['end'], 11, 5) ?></bdi>
                            <?= $key === 'overnight' ? $lang['host_monthly_next_day'] : '' ?></p>
                        <p class="monthly-state" data-slot-label="<?= $key ?>" data-status="<?= $slot['status'] ?>">
                            <i aria-hidden="true" data-status="<?= $slot['status'] ?>"></i><span><?= $statusLabels[$slot['status']] ?></span>
                        </p>
                    </div>
                    <?php if ($canEdit): ?>
                        <button type="button" data-slot-action="<?= $key ?>" hidden></button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if ($calendar['weeklyClosed']): ?><p class="muted"><?= $lang['host_action_weekly'] ?></p><?php endif; ?>
            <?php if (!$calendarOptions): ?><p class="muted"><?= $lang['host_no_booking_options'] ?></p><?php endif; ?>
<?php /* Keep past days visible for reference and hide their editing controls. */ ?>
            <?php if ($canEdit && $day >= $today): ?>
                <div class="monthly-choices d-grid">
                    <?php if ($day > $today): ?>
                        <details>
                            <summary><?php icon('date'); ?> <?= $lang['host_monthly_days'] ?></summary>
                            <form data-stage-closure="days">
                                <label><?= $lang['host_action_first_day'] ?><input type="date" name="first_day" min="<?= $today ?>" value="<?= $fromDay ?>" required></label>
                                <label><?= $lang['host_action_last_day'] ?><input type="date" name="last_day" min="<?= $today ?>" value="<?= $fromDay ?>" required></label>
                                <label class="monthly-wide"><?= $lang['host_action_reason'] ?><input name="reason" maxlength="255"></label>
                                <button type="submit"><?= $lang['host_monthly_stage'] ?></button>
                            </form>
                        </details>
                    <?php endif; ?>
                    <details>
                        <summary><?php icon('date'); ?> <?= $lang['host_monthly_custom'] ?></summary>
                        <form data-stage-closure="custom">
                            <label><?= $lang['host_action_from'] ?><input type="datetime-local" name="range_start" value="<?= $customStart ?>" required></label>
                            <label><?= $lang['host_action_until'] ?><input type="datetime-local" name="range_end" required></label>
                            <label class="monthly-wide"><?= $lang['host_action_reason'] ?><input name="reason" maxlength="255"></label>
                            <button type="submit"><?= $lang['host_monthly_stage'] ?></button>
                        </form>
                    </details>
                </div>
            <?php endif; ?>
            <div data-monthly-closures data-can-edit="<?= $canEdit ? '1' : '0' ?>"></div>
            <p class="monthly-error" data-monthly-error role="alert"></p>
            <?php if ($canEdit): ?>
<?php /* The host can undo draft changes before saving them. */ ?>
                <footer>
                    <p data-monthly-draft role="status" hidden></p>
                    <div class="monthly-buttons">
                        <button type="button" class="monthly-primary" data-monthly-save disabled><?= $lang['host_monthly_save'] ?></button>
                        <button type="button" data-monthly-undo hidden><?= $lang['host_monthly_undo'] ?></button>
                    </div>
                </footer>
            <?php else: ?>
                <p class="muted"><?= $lang['host_action_inactive'] ?></p>
            <?php endif; ?>
        </aside>
    </div>
    <section class="dashboard-section" aria-labelledby="host-calendar-details">
        <h2 id="host-calendar-details"><?= $lang['host_calendar_bookings'] ?> <bdi><?= $day ?></bdi></h2>
        <?php if ($reservations = $calendar['bookings']): ?>
            <?php $showHoldExpiry = true; require __DIR__ . '/host-reservation-cards.php'; ?>
        <?php else: ?>
            <p class="host-empty muted card"><?= $lang['host_no_day_bookings'] ?></p>
        <?php endif; ?>
    </section>
</section>
