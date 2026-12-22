<?php

require_once __DIR__ . '/Payment.php';
require_once __DIR__ . '/MyFatoorahSandbox.php';

final class SandboxCheckout
{
    public function __construct(private PDO $pdo, private MyFatoorahSandbox $gateway)
    {
    }

    private function row(string $sql, array $params): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function find(int $id): ?array
    {
        return $this->row('SELECT * FROM sandbox_checkouts WHERE reservation_id = ?', [$id]);
    }

    // Match booking creation's property-first lock order. Never wait on HTTP under a lock.
    private function lockHold(int $id, int $user): ?array
    {
        $property = $this->row('SELECT o.property_id FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id WHERE r.id = ? AND r.user_id = ?', [$id, $user]);
        if (!$property) {
            return null;
        }
        $this->pdo->beginTransaction();
        $this->row('SELECT id FROM properties WHERE id = ? FOR UPDATE', [$property['property_id']]);
        $hold = $this->row("SELECT r.*, o.property_id FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id
            WHERE r.id = ? AND r.user_id = ? AND o.property_id = ? AND r.status = 'pending' FOR UPDATE",
            [$id, $user, $property['property_id']]);
        if (!$hold || $this->row("SELECT id FROM payments WHERE reservation_id = ? AND payment_status = 'paid'", [$id])) {
            return null;
        }
        $hold['until'] = min($hold['expires_at'], $hold['start_datetime']);
        return $hold['until'] > Property::bookingClock()->format('Y-m-d H:i:s') ? $hold : null;
    }

    public function start(int $id, int $user, string $type, string $locale): string
    {
        if (!$this->gateway->configured()) {
            return 'payment_setup';
        }
        try {
            $hold = $this->lockHold($id, $user);
            if (!$hold) {
                return 'payment_unavailable';
            }
            if (!in_array($type, ['deposit', 'full'], true)
                || ($type === 'deposit' && !Payment::depositAvailable($hold))) {
                return 'payment_invalid';
            }
            // The invoice publisher can update this row without taking the property lock.
            $existing = $this->row('SELECT * FROM sandbox_checkouts WHERE reservation_id = ? FOR UPDATE', [$id]);
            if ($existing) {
                if ($existing['checkout_url']) {
                    if ($existing['payment_type'] !== $type) {
                        return 'payment_invalid';
                    }
                    $this->pdo->rollBack();
                    // A closed tab can lose the browser redirect after a successful payment.
                    $paidId = $this->gateway->successfulPayment($existing['invoice_id']);
                    if ($paidId !== null) {
                        return $this->verify($existing + ['user_id' => $user], $paidId);
                    }
                    return $existing['checkout_url'];
                }
                if ($this->row('SELECT 1 FROM sandbox_checkouts WHERE reservation_id = ?
                    AND created_at > CURRENT_TIMESTAMP - INTERVAL 1 MINUTE', [$id])) {
                    return 'payment_preparing';
                }
                // Recover a crashed worker that never published a checkout URL.
                $this->discard($existing['reference']);
            }
            $reference = bin2hex(random_bytes(16));
            $amount = $hold[$type === 'deposit' ? 'deposit_amount' : 'total_price'];
            $this->pdo->prepare('INSERT INTO sandbox_checkouts (reservation_id, reference, payment_type, amount)
                VALUES (?, ?, ?, ?)')->execute([$id, $reference, $type, $amount]);
            // Release the locks before waiting for the gateway.
            $this->pdo->commit();
            try {
                $invoice = $this->gateway->create($amount, $hold['until'], $reference, $locale);
                $stmt = $this->pdo->prepare('UPDATE sandbox_checkouts SET invoice_id = ?, checkout_url = ?
                    WHERE reference = ? AND invoice_id IS NULL');
                $stmt->execute([$invoice['InvoiceId'], $invoice['PaymentURL'], $reference]);
                return $stmt->rowCount() === 1 ? $invoice['PaymentURL'] : 'payment_unavailable';
            } catch (Throwable $e) {
                $this->discard($reference);
                throw $e;
            }
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function discard(string $reference): void
    {
        $this->pdo->prepare('DELETE FROM sandbox_checkouts WHERE reference = ? AND invoice_id IS NULL')
            ->execute([$reference]);
    }

    public function verify(array $checkout, string $paymentId): string
    {
        if (!preg_match('/^[0-9]{1,64}$/D', $paymentId) || !$checkout['invoice_id']) {
            return 'payment_invalid';
        }
        $data = $this->gateway->details($paymentId);
        $invoice = $data['Invoice'] ?? [];
        $transaction = $data['Transaction'] ?? [];
        $amount = $data['Amount'] ?? [];
        // Match the gateway response to the invoice we issued for this hold.
        if ((string) ($invoice['Id'] ?? '') !== $checkout['invoice_id']
            || ($transaction['PaymentId'] ?? null) !== $paymentId
            || ($amount['DisplayCurrency'] ?? '') !== 'JOD'
            || Payment::mills((string) ($amount['ValueInDisplayCurrency'] ?? '')) !== Payment::mills($checkout['amount'])) {
            return 'payment_invalid';
        }
        if (($invoice['Status'] ?? '') !== 'PAID' || ($transaction['Status'] ?? '') !== 'SUCCESS') {
            return ($transaction['Status'] ?? '') === 'FAILED' ? 'payment_declined' : 'payment_pending';
        }

        $id = (int) $checkout['reservation_id'];
        $user = (int) $checkout['user_id'];
        $type = $checkout['payment_type'];
        $key = 'mf-test-' . $paymentId;
        try {
            $hold = $this->lockHold($id, $user);
            if (!$hold) {
                if (!$this->pdo->inTransaction()) {
                    return 'payment_unavailable';
                }
                // A second callback for the same receipt is safe to acknowledge.
                if ($this->row("SELECT id FROM payments WHERE reservation_id = ? AND transaction_id = ?
                    AND payment_status = 'paid'", [$id, $key])) {
                    return 'payment_confirmed';
                }
                // A verified success cannot reclaim a closed slot or count as revenue.
                $stmt = $this->pdo->prepare("INSERT INTO sandbox_payment_reviews (payment_id, reservation_id)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE payment_id = VALUES(payment_id)");
                $stmt->execute([$paymentId, $id]);
                $this->pdo->commit();
                return 'payment_review';
            }
            if ($checkout['amount'] !== $hold[$type === 'deposit' ? 'deposit_amount' : 'total_price']
                || ($type === 'deposit' && !Payment::depositAvailable($hold))) {
                return 'payment_invalid';
            }
            // Keep sandbox receipts out of real host revenue and refunds.
            $this->pdo->prepare("INSERT INTO payments
                (reservation_id, amount, currency, payment_method, transaction_id, payment_status, paid_at)
                VALUES (?, ?, 'JOD', 'mock', ?, 'paid', ?)")
                ->execute([$id, $checkout['amount'], $key, Property::bookingClock()->format('Y-m-d H:i:s')]);
            $this->pdo->prepare("UPDATE reservations SET payment_type = ?, status = 'confirmed' WHERE id = ?")
                ->execute([$type, $id]);
            (new NotificationWriter($this->pdo))->bookingConfirmed($id, (int) $hold['property_id'], $user);
            $this->pdo->commit();
            return 'payment_confirmed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }
}
