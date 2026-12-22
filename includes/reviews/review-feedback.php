<?php
/** @var array $lang */
// Attach the reservation ID so the page can match the notice to its booking.
if (!empty($reviewNotice) && isset($lang[$reviewNotice['key']])): ?>
    <p class="alert rv-notice" role="status" data-notice="<?= (int) $reviewNotice['reservation_id'] ?>"><?= escapeHtml($lang[$reviewNotice['key']]) ?></p>
<?php endif; ?>
