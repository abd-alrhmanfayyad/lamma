<?php
/** @var array $lang */
if (!empty($reviewNotice) && isset($lang[$reviewNotice['key']])): ?>
    <p class="alert rv-notice" role="status" data-notice="<?= (int) $reviewNotice['reservation_id'] ?>"><?= escapeHtml($lang[$reviewNotice['key']]) ?></p>
<?php endif; ?>
