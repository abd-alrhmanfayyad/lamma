<?php
/**
 * @var array $manualPlaces
 * @var int|null $addBookingPropertyId
 * @var string $locale
 * @var array $lang
 */
?>
<div class="host-add-booking d-flex flex-wrap align-items-center">
    <?php if ($manualPlaces): ?>
        <?php
        // Keep the selected place and calendar filters when opening the manual booking form.
        $addBookingQuery = ['property' => $addBookingPropertyId, 'lang' => $locale, 'open' => 'manual']
            + ($addBookingFilters ?? []);
        ?>
        <a class="host-add-booking-button btn btn-primary" data-manual-dialog-trigger aria-haspopup="dialog"
           <?= !empty($openManualBooking) ? 'data-manual-dialog-auto' : '' ?>
           href="calendar.php?<?= escapeHtml(http_build_query($addBookingQuery)) ?>#host-manual-booking">
            <?php icon('plus'); ?> <?= $lang['host_add_booking'] ?>
        </a>
    <?php else: ?>
        <button class="host-add-booking-button btn btn-primary" type="button" disabled aria-describedby="host-add-booking-place">
            <?php icon('plus'); ?> <?= $lang['host_add_booking'] ?>
        </button>
        <span class="host-add-booking-destination" id="host-add-booking-place"><?= $lang['host_no_bookable_place'] ?></span>
    <?php endif; ?>
</div>
<?php if ($manualPlaces): ?>
    <dialog class="host-booking-dialog" data-manual-dialog aria-labelledby="host-booking-dialog-title">
        <header class="host-booking-dialog-header d-flex align-items-center justify-content-between">
            <h2 id="host-booking-dialog-title"><?= $lang['host_add_booking'] ?></h2>
            <button type="button" class="host-booking-dialog-close" data-manual-dialog-close aria-label="<?= $lang['host_booking_close'] ?>">×</button>
        </header>
        <div class="host-booking-dialog-body" data-manual-dialog-body></div>
        <p class="host-booking-dialog-loading" data-manual-dialog-loading role="status" hidden><?= $lang['host_booking_loading'] ?></p>
        <div class="host-booking-dialog-error" data-manual-dialog-error hidden>
            <p role="alert"><?= $lang['host_booking_load_error'] ?></p>
            <button type="button" class="host-manual-edit" data-manual-dialog-retry><?= $lang['host_booking_retry'] ?></button>
        </div>
        <footer class="host-booking-dialog-footer" data-manual-dialog-footer hidden>
            <button type="button" class="btn btn-primary" data-manual-dialog-close><?= $lang['host_booking_done'] ?></button>
        </footer>
    </dialog>
<?php endif; ?>
