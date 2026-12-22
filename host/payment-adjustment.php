<?php
/**
 * @var PDO $pdo
 * @var string $locale
 */

$hostDestination = 'host-payment-adjustment';
$hostSection = 'payment-adjustment.php';
require_once __DIR__ . '/../includes/setup/host.php';
require_once __DIR__ . '/../includes/reservations/host-reservations.php';

$id = filter_input(INPUT_GET, 'reservation', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$type = $_GET['type'] ?? '';
$paymentId = filter_input(INPUT_GET, 'payment', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$refund = $type === 'refund';
$reservation = $id ? $hostReservations->findForOwner($ownerId, $id, $clock) : null;
if (!$reservation || !in_array($type, ['refund', 'correction'], true) || ($refund ? $paymentId !== null : !$paymentId)) {
    http_response_code(404);
    showPageError($lang['host_adjustment_unavailable']);
}

$adjustments = new HostPaymentAdjustment($pdo, $hostReservations);
// Only a correction needs the original receipt.
$source = $paymentId ? $adjustments->sourceForOwner($ownerId, $id, $paymentId) : null;
if (!$refund && !$source) {
    http_response_code(404);
    showPageError($lang['host_adjustment_unavailable']);
}

$filters = ['reservation' => $id, 'type' => $type, 'payment' => $paymentId];
$url = 'payment-adjustment.php?' . http_build_query($filters + ['lang' => $locale]);
$history = 'payment.php?' . http_build_query(['reservation' => $id, 'mode' => 'history', 'lang' => $locale]);
$scope = [$ownerId, $id, $type, $paymentId];
$stored = $_SESSION['host_adjustment_review'] ?? null;
if ($stored && $stored['expires'] < time()) {
    unset($_SESSION['host_adjustment_review']);
    $stored = null;
}
$context = $adjustments->context($reservation, $type, $source);
$review = null;
$notice = null;
$input = ['mode' => 'full', 'amount' => $source['current_amount'] ?? '', 'method' => 'cash', 'reference' => '', 'reason' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = formField('action');
    if ($action === 'review') {
        if (($stored['scope'] ?? null) === $scope) {
            unset($_SESSION['host_adjustment_review']);
        }
        foreach (array_keys($input) as $field) {
            $input[$field] = substr(formField($field), 0, 2501);
        }
        $result = $context ? $adjustments->review($type, $context, $input + ['expected' => formField('expected')])
            : 'host_adjustment_unavailable';
        if (is_array($result)) {
            $review = $result + ['scope' => $scope, 'expires' => time() + 900, 'token' => bin2hex(random_bytes(16)), 'input' => $input];
            $_SESSION['host_adjustment_review'] = $review;
        } else {
            $notice = $result;
        }
    } elseif (in_array($action, ['record', 'edit'], true)) {
        if (!$stored || $stored['scope'] !== $scope || !hash_equals($stored['token'], formField('review_token'))) {
            $notice = 'host_adjustment_review_expired';
        } elseif ($action === 'edit') {
            $input = $stored['input'];
            unset($_SESSION['host_adjustment_review']);
        } elseif (formField('confirm') !== '1') {
            $notice = 'host_adjustment_confirm_required';
            if ($context && $context['fingerprint'] === $stored['context']['fingerprint']) {
                $review = $stored;
            }
        } else {
            // Record the adjustment that was reviewed, including its attempt ID.
            $result = $adjustments->record($ownerId, (int) $reservation['property_id'], $id, $type, $paymentId, $stored);
            if ($result === 'host_adjustment_saved') {
                $_SESSION['host_adjustment_notice'] = ['reservation' => $id, 'message' => $refund ? 'host_refund_saved' : 'host_correction_saved'];
                header('Location: ' . $history, true, 303);
                exit;
            }
            unset($_SESSION['host_adjustment_review']);
            $_SESSION['host_adjustment_error'] = ['scope' => $scope, 'message' => $result, 'input' => $stored['input']];
            header('Location: ' . $url, true, 303);
            exit;
        }
    }
} elseif (($_SESSION['host_adjustment_error']['scope'] ?? null) === $scope) {
    $notice = $_SESSION['host_adjustment_error']['message'];
    $input = $_SESSION['host_adjustment_error']['input'];
    unset($_SESSION['host_adjustment_error']);
}

$amountError = $context && !$review && (
    ($notice === 'host_refund_bad_amount' && $input['mode'] === 'partial')
    || $notice === 'host_correction_bad_amount'
);
$pageTitle = $lang[$refund ? ($review ? 'host_refund_review' : 'host_refund_title')
    : ($review ? 'host_correction_review' : 'host_correction_title')];
$amount = static fn (int $mills): string => displayAmount(PaymentLedger::money($mills));
require __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/host-sidebar.php';
?>
<main class="host-page dashboard-page host-adjustment">
    <div class="page-title host-booking-heading d-flex align-items-center flex-wrap justify-content-between">
        <h1><?= $pageTitle ?></h1>
        <a class="host-payment-link" href="<?= escapeHtml($history) ?>"><?= $lang['host_collection_history'] ?></a>
    </div>
    <div class="host-payment-page">
        <section class="host-payment-panel d-grid">
            <p class="host-payment-context d-flex flex-wrap">
                <bdi class="host-payment-guest"><?= escapeHtml($reservation['guest_name'] ?? '—') ?></bdi>
                <span><bdi><?= escapeHtml($reservation["name_$locale"]) ?></bdi> · <bdi>#<?= $id ?></bdi>
                    · <?= $lang['booking_status_' . $reservation['status']] ?></span>
            </p>
            <?php if (!$amountError && ($notice || !$context)): ?>
                <p role="alert" tabindex="-1" data-error-field="<?= $notice === 'host_correction_bad_reason' ? 'reason' : '' ?>"><?= $lang[$notice ?? 'host_adjustment_unavailable'] ?></p>
            <?php endif; ?>
            <?php if ($context): ?>
                <dl class="host-payment-review">
                    <div><dt><?= $lang['host_adjustment_real_net'] ?></dt><dd><bdi><?= $amount($context['real']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                    <?php if ($context['refunded'] > 0): ?>
                        <div><dt><?= $lang['payment_amount_returned'] ?></dt><dd><bdi><?= $amount($context['refunded']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                    <?php endif; ?>
                    <?php if ($context['simulated'] > 0): ?>
                        <div><dt><?= $lang['host_earnings_simulated'] ?></dt><dd><bdi><?= $amount($context['simulated']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                    <?php endif; ?>
                    <?php if ($source): ?>
                        <div><dt><?= $lang['host_adjustment_source'] ?></dt><dd><bdi>#<?= (int) $source['payment_id'] ?></bdi> ·
                            <bdi><?= escapeHtml($source['paid_at'] ?? '—') ?></bdi></dd></div>
                        <div><dt><?= $lang['host_correction_original'] ?></dt><dd><bdi><?= displayAmount($source['original_amount']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                        <div><dt><?= $lang['host_correction_current'] ?></dt><dd><bdi><?= $amount($context['current']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                    <?php endif; ?>
                    <?php if ($review): ?>
                        <div><dt><?= $lang[$refund ? 'host_refund_amount' : 'host_correction_amount'] ?></dt>
                            <dd><bdi><?= $amount($refund ? $review['amount'] : $review['corrected']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                        <div><dt><?= $lang['host_adjustment_net_after'] ?></dt><dd><bdi><?= $amount($context['real'] + $review['delta']) ?></bdi> <?= $lang['jod'] ?></dd></div>
                        <div><dt><?= $lang['host_collection_after'] ?></dt><dd><bdi><?= $amount($context['cancelled'] ? 0 :
                            max(0, $context['total'] - $context['net'] - $review['delta'])) ?></bdi> <?= $lang['jod'] ?></dd></div>
                        <?php if ($refund): ?>
                            <div><dt><?= $lang['host_payment_method'] ?></dt><dd><?= $lang['host_method_' . $review['method']] ?></dd></div>
                            <?php if ($review['reference'] !== null): ?>
                                <div><dt><?= $lang['host_collection_reference'] ?></dt><dd><bdi><?= escapeHtml($review['reference']) ?></bdi></dd></div>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($review['reason'] !== null): ?>
                            <div><dt><?= $lang[$refund ? 'host_action_private_notes' : 'host_correction_reason'] ?></dt>
                                <dd class="host-payment-notes" dir="auto"><?= escapeHtml($review['reason']) ?></dd></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </dl>
                <?php if ($review): ?>
                    <form class="host-payment-review-form d-grid" method="post" action="<?= escapeHtml($url) ?>">
                        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                        <input type="hidden" name="review_token" value="<?= escapeHtml($review['token']) ?>">
                        <label class="host-payment-confirmation d-flex align-items-start gap-2">
                            <input type="checkbox" name="confirm" value="1" required>
                            <?= $lang[$refund ? 'host_refund_confirm_check' : 'host_correction_confirm_check'] ?>
                        </label>
                        <div class="host-payment-buttons d-grid">
                            <button class="btn btn-primary" type="submit" name="action" value="record"><?= $lang['host_adjustment_confirm'] ?></button>
                            <button class="host-payment-secondary" type="submit" name="action" value="edit" formnovalidate><?= $lang['host_collection_edit'] ?></button>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="host-payment-help"><?= $lang[$refund ? 'host_refund_help' : 'host_correction_help'] ?></p>
                    <form class="host-payment-entry d-grid"<?= $refund ? ' data-host-payment-entry' : '' ?> method="post" action="<?= escapeHtml($url) ?>">
                        <input type="hidden" name="csrf" value="<?= escapeHtml($_SESSION['csrf']) ?>">
                        <input type="hidden" name="expected" value="<?= escapeHtml($context['fingerprint']) ?>">
                        <?php if ($refund): ?>
                            <label><?= $lang['host_refund_scope'] ?>
                                <select class="form-select" name="mode">
                                    <option value="full"><?= $lang['host_refund_full'] ?></option>
                                    <option value="partial" <?= $input['mode'] === 'partial' ? 'selected' : '' ?>><?= $lang['host_refund_partial'] ?></option>
                                </select>
                            </label>
                        <?php endif; ?>
                        <label<?= $refund ? ' data-partial-payment' : '' ?>><?= $lang[$refund ? 'host_refund_partial_amount' : 'host_correction_amount'] ?>
                            <input class="form-control" name="amount" type="text" inputmode="decimal" maxlength="11" dir="ltr"
                                <?php if ($amountError): ?>aria-invalid="true" aria-describedby="amount-error" autofocus<?php endif; ?>
                                value="<?= escapeHtml($input['amount']) ?>" <?= $refund ? '' : 'required' ?>>
                            <?php if ($amountError): ?>
                                <span id="amount-error" role="alert">
                                    <?= $refund ? sprintf($lang['host_refund_amount_limit'], $amount($context['real']), $lang['jod'])
                                                : $lang['host_correction_bad_amount'] ?>
                                </span>
                            <?php endif; ?>
                        </label>
                        <?php if (!$refund): ?>
                            <p class="muted"><?= $lang['host_correction_allowed'] ?>
                                <bdi><?= $amount($context['minimum']) ?>–<?= $amount($context['maximum']) ?></bdi> <?= $lang['jod'] ?></p>
                        <?php else: ?>
                            <label><?= $lang['host_payment_method'] ?>
                                <select class="form-select" name="method">
                                    <?php foreach (Payment::HOST_METHODS as $method): ?>
                                        <option value="<?= $method ?>" <?= $input['method'] === $method ? 'selected' : '' ?>><?= $lang['host_method_' . $method] ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label data-payment-reference><?= $lang['host_collection_optional_reference'] ?>
                                <input class="form-control" name="reference" maxlength="120" dir="auto" value="<?= escapeHtml($input['reference']) ?>">
                            </label>
                        <?php endif; ?>
                        <label><?= $lang[$refund ? 'host_cancel_optional_note' : 'host_correction_reason'] ?>
                            <textarea class="form-control" name="reason" maxlength="500" rows="2" dir="auto" <?= $refund ? '' : 'required' ?>>
<?= escapeHtml($input['reason']) ?></textarea>
                        </label>
                        <button class="btn btn-primary" type="submit" name="action" value="review"><?= $lang[$refund ? 'host_refund_review' : 'host_correction_review'] ?></button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</main>
</div>
</body>
</html>
