<?php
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
$pdo = (new Database())->connect();
$stmt = $pdo->prepare('SELECT c.*, r.user_id FROM sandbox_checkouts c
    JOIN reservations r ON r.id = c.reservation_id WHERE c.reference = ?');
$stmt->execute([$reference]);
$checkout = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$checkout) {
    http_response_code(404);
    exit;
}
$id = (int) $checkout['reservation_id'];
$paymentId = filter_input(INPUT_GET, 'paymentId');
try {
    // The redirect gives us a payment ID. The gateway confirms the outcome.
    $message = $paymentId
        ? (new SandboxCheckout($pdo, new MyFatoorahSandbox()))->verify($checkout, $paymentId)
        : 'payment_pending';
} catch (Throwable $error) {
    error_log('Sandbox verification failed: ' . get_class($error));
    $message = 'payment_error';
}
$_SESSION['payment_notice'] = ['reservation' => $id, 'message' => $message, 'type' => $checkout['payment_type']];
header('Location: payment.php?' . http_build_query(['reservation' => $id, 'lang' => $locale]), true, 303);
exit;
