<?php
/** @var string $locale */

// Stripe sends the guest here after paying and also after going back.
require_once __DIR__ . '/includes/setup/language.php';
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/payments/SandboxCheckout.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$reference = filter_input(INPUT_GET, 'ref');
if (!preg_match('/^[a-f0-9]{32}$/D', (string) $reference)) {
    http_response_code(400);
    exit;
}
$payment = new SandboxCheckout((new Database())->connect(), new StripeSandbox());
$checkout = $payment->findByReference($reference);
if (!$checkout) {
    http_response_code(404);
    exit;
}
try {
    $message = $payment->verify($checkout);
} catch (StripeException $error) {
    $message = $error->getMessage();
} catch (Throwable $error) {
    error_log('Payment check failed: ' . get_class($error));
    $message = 'payment_error';
}
$id = (int) $checkout['reservation_id'];
$_SESSION['payment_notice'] = ['reservation' => $id, 'message' => $message, 'type' => $checkout['payment_type']];
header('Location: payment.php?' . http_build_query(['reservation' => $id, 'lang' => $locale]), true, 303);
exit;
