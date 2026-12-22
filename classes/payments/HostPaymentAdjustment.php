<?php

require_once __DIR__ . '/../notifications/NotificationWriter.php';

require_once __DIR__ . '/../reservations/HostReservation.php';

class HostPaymentAdjustment
{
    public function __construct(private PDO $pdo, private HostReservation $reservations)
    {
    }

    public static function canRefund(array $reservation): bool
    {
        return $reservation['status'] === 'cancelled'
            && PaymentLedger::mills($reservation['paid_amount']) > Payment::mills($reservation['simulated_amount']);
    }

    public static function canCorrect(array $reservation, array $payment): bool
    {
        return in_array($reservation['status'], ['confirmed', 'ongoing', 'completed', 'cancelled'], true)
            && $payment['entry_type'] === 'payment' && $payment['currency'] === 'JOD'
            && $payment['payment_method'] !== 'mock' && $payment['recorded_by_host_id'] !== null;
    }

    public function sourceForOwner(int $ownerId, int $reservationId, int $paymentId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pay.id AS payment_id, 'payment' AS entry_type, pay.amount AS original_amount,
                    pay.currency, pay.recorded_by_host_id, pay.payment_method, pay.paid_at,
                    pay.amount + COALESCE((SELECT SUM(adj.amount) FROM payment_adjustments adj
                        WHERE adj.payment_id = pay.id AND adj.adjustment_type = 'correction'), 0) AS current_amount
             FROM payments pay JOIN reservations r ON r.id = pay.reservation_id
             JOIN booking_options o ON o.id = r.booking_option_id JOIN properties p ON p.id = o.property_id
             WHERE p.owner_id = ? AND r.id = ? AND pay.id = ? AND pay.payment_status = 'paid'
                 AND pay.currency = 'JOD' AND pay.payment_method <> 'mock' AND pay.recorded_by_host_id IS NOT NULL"
        );
        $stmt->execute([$ownerId, $reservationId, $paymentId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function context(array $reservation, string $type, ?array $source): ?array
    {
        if ($type === 'refund' ? !self::canRefund($reservation) : (!$source || !self::canCorrect($reservation, $source))) {
            return null;
        }
        $total = Payment::mills($reservation['total_price']);
        $net = PaymentLedger::mills($reservation['paid_amount']);
        $simulated = Payment::mills($reservation['simulated_amount']);
        $refunded = Payment::mills($reservation['refunded_amount']);
        // Sandbox receipts count toward the booking but cannot be refunded in cash.
        $real = $net - $simulated;
        $context = [
            'cancelled' => $reservation['status'] === 'cancelled',
            'version' => (string) $reservation['adjustment_version'],
            'total' => $total,
            'net' => $net,
            'real' => $real,
            'simulated' => $simulated,
            'refunded' => $refunded,
            'due' => Payment::mills($reservation['remaining_amount']),
        ];
        if ($source) {
            $current = PaymentLedger::mills($source['current_amount']);
            $context['current'] = $current;
            $context['minimum'] = max(0, $current - $real);
            $context['maximum'] = $current + max(0, $total - $net - $refunded);
        }
        return $context + ['fingerprint' => hash('sha256', json_encode($context, JSON_THROW_ON_ERROR))];
    }

    public function review(string $type, array $context, array $input): array|string
    {
        if (!hash_equals($context['fingerprint'], $input['expected'])) {
            return 'host_adjustment_changed';
        }
        $entered = Payment::mills(trim($input['amount']));
        if ($type === 'refund') {
            $amount = match ($input['mode']) {
                'full' => $context['real'],
                'partial' => $entered,
                default => null,
            };
            if ($amount === null || $amount <= 0 || $amount > $context['real']) {
                return 'host_refund_bad_amount';
            }
            $details = Payment::hostDetails($input['method'], $input['reference'], $input['reason']);
            if ($details === null) {
                return 'host_refund_bad_details';
            }
            return ['amount' => $amount, 'delta' => -$amount, 'method' => $details['method'],
                'reference' => $details['reference'], 'reason' => $details['payment_notes'], 'context' => $context];
        }

        // The form asks for the new amount. The ledger only needs the difference.
        if ($entered === null || $entered === $context['current']
            || $entered < $context['minimum'] || $entered > $context['maximum']) {
            return 'host_correction_bad_amount';
        }
        $reason = trim($input['reason']);
        if ($reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason, 'UTF-8') > 500) {
            return 'host_correction_bad_reason';
        }
        $delta = $entered - $context['current'];
        return ['amount' => $delta, 'delta' => $delta, 'corrected' => $entered, 'method' => null,
            'reference' => null, 'reason' => $reason, 'context' => $context];
    }

    public function record(int $ownerId, int $propertyId, int $id, string $type, ?int $paymentId, array $review): string
    {
        try {
            // Bookings, collections and all adjustments acquire these locks in the same order.
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('SELECT id FROM properties WHERE id = ? AND owner_id = ? FOR UPDATE');
            $stmt->execute([$propertyId, $ownerId]);
            if (!$stmt->fetchColumn()) {
                return 'host_adjustment_unavailable';
            }
            $stmt = $this->pdo->prepare(
                'SELECT r.id FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
                 WHERE r.id = ? AND o.property_id = ? FOR UPDATE'
            );
            $stmt->execute([$id, $propertyId]);
            if (!$stmt->fetchColumn()) {
                return 'host_adjustment_unavailable';
            }

            $stmt = $this->pdo->prepare('SELECT 1 FROM payment_adjustments
                WHERE attempt_id = ? AND reservation_id = ? AND recorded_by_host_id = ?');
            $stmt->execute([$review['token'], $id, $ownerId]);
            if ($stmt->fetchColumn()) {
                return 'host_adjustment_saved';
            }

            $clock = Property::bookingClock();
            $reservation = $this->reservations->findForOwner($ownerId, $id, $clock);
            $source = $paymentId !== null ? $this->sourceForOwner($ownerId, $id, $paymentId) : null;
            $context = $reservation ? $this->context($reservation, $type, $source) : null;
            // Recheck the figures the host actually reviewed.
            if (!$context || $context['fingerprint'] !== $review['context']['fingerprint']) {
                return 'host_adjustment_changed';
            }

            $stmt = $this->pdo->prepare(
                'INSERT INTO payment_adjustments
                    (reservation_id, payment_id, adjustment_type, amount, corrected_amount, payment_method, transfer_reference,
                     private_reason, recorded_at, recorded_by_host_id, attempt_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $corrected = isset($review['corrected']) ? Payment::money($review['corrected']) : null;
            $stmt->execute([$id, $paymentId, $type, PaymentLedger::money($review['amount']), $corrected, $review['method'],
                $review['reference'], $review['reason'], Property::bookingClock()->format('Y-m-d H:i:s'), $ownerId, $review['token']]);
            (new NotificationWriter($this->pdo))->bookingChanged(
                'payment_adjusted', $id, $propertyId, (int) $this->pdo->lastInsertId()
            );
            $this->pdo->commit();
            return 'host_adjustment_saved';
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'host_adjustment_failed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }
}
