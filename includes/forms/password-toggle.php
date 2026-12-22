<?php
/**
 * The eye button of one password field. The field sits before it, and its label has the id "{$field}_label".
 *
 * @var string $field
 * @var array $lang
 */
if (!isset($field)) {
    http_response_code(404);
    exit;
}
?>
<button type="button" hidden data-password-toggle
        aria-controls="<?= $field ?>" aria-labelledby="<?= $field ?>_visibility <?= $field ?>_label"
        data-show="<?= escapeHtml($lang['show_password']) ?>" data-hide="<?= escapeHtml($lang['hide_password']) ?>">
    <span hidden id="<?= $field ?>_visibility"><?= escapeHtml($lang['show_password']) ?></span>
    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M2 12Q6 5 12 5T22 12Q18 19 12 19T2 12Z"/>
        <circle cx="12" cy="12" r="3"/>
        <path class="eye-slash" d="M3 3L21 21"/>
    </svg>
</button>
