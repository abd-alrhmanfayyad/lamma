<?php
/**
 * @var string $locale
 * @var array $lang
 */

// Stripe sends the guest here after paying and also after going back.
require_once __DIR__ . '/includes/setup/language.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/payments/SandboxCheckout.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$reference = filter_input(INPUT_GET, 'ref');
if (!preg_match('/^[a-f0-9]{32}$/D', (string) $reference)) {
    http_response_code(400);
    exit;
}
$lang = array_merge($lang, require __DIR__ . "/languages/booking_$locale.php");
$pdo = (new Database())->connect();
$payment = new SandboxCheckout($pdo, new StripeSandbox());
$checkout = $payment->findByReference($reference);
if (!$checkout) {
    // Stripe closed this page without a payment, so its row is gone.
    http_response_code(404);
    showPageError($lang['payment_unavailable']);
}
try {
    $message = $payment->verify($checkout);
} catch (StripeException $error) {
    $message = $error->getMessage();
} catch (Throwable $error) {
    error_log('Payment check failed: ' . get_class($error));
    $message = 'payment_error';
}
if (User::isBlocked($pdo, (int) $checkout['user_id'])) {
    // A blocked guest cannot sign in to the payment page, so the result is shown here.
    showPageError(match ($message) {
        'payment_confirmed' => $lang['payment_success'] . '. ' . $lang['payment_success_text'],
        'payment_pending' => $lang['payment_unavailable'],
        default => $lang[$message],
    });
}
$id = (int) $checkout['reservation_id'];
$_SESSION['payment_notice'] = ['reservation' => $id, 'message' => $message, 'type' => $checkout['payment_type']];
header('Location: payment.php?' . http_build_query(['reservation' => $id, 'lang' => $locale]), true, 303);
exit;
