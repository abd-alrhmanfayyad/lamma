<?php
/** @var array $lang */

if (!isset($ownerId)) {
    http_response_code(404);
    exit;
}
?>
<dialog class="host-payment-dialog" data-host-payment-dialog aria-labelledby="host-payment-dialog-title">
    <header class="host-payment-dialog-header d-flex align-items-center justify-content-between">
        <h2 id="host-payment-dialog-title" tabindex="-1" data-payment-entry-title="<?= escapeHtml($lang['host_collection_entry_step']) ?>">
            <?= $lang['host_collection_entry_step'] ?>
        </h2>
        <form method="dialog">
            <button class="host-payment-dialog-close" aria-label="<?= $lang['host_collection_close'] ?>">×</button>
        </form>
    </header>
<?php /* The script loads the selected reservation's payment form here. */ ?>
    <div class="host-payment-dialog-body" data-payment-dialog-body></div>
    <p class="host-payment-dialog-notice" data-payment-dialog-loading role="status" hidden><?= $lang['host_collection_loading'] ?></p>
    <p class="host-payment-dialog-notice" data-payment-dialog-error hidden role="alert">
        <?= $lang['host_collection_load_error'] ?>
        <a class="host-payment-link" data-payment-dialog-fallback><?= $lang['host_collection_open_page'] ?></a>
    </p>
    <footer class="host-payment-dialog-footer" data-payment-dialog-footer hidden>
        <form method="dialog"><button class="btn btn-primary"><?= $lang['host_booking_done'] ?></button></form>
    </footer>
</dialog>
