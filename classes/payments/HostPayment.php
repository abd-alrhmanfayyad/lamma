<?php

require_once __DIR__ . '/../notifications/NotificationWriter.php';

require_once __DIR__ . '/PaymentLedger.php';

class HostPayment
{
    public const REFERENCE_PREFIX = 'balance-';

    public function __construct(private PDO $pdo, private string $sessionKey)
    {
    }

    public static function canRecord(array $reservation): bool
    {
        return in_array($reservation['status'], ['confirmed', 'ongoing', 'completed'], true)
            && Payment::mills($reservation['remaining_amount']) > 0;
    }

    public static function isBalancePayment(?string $reference): bool
    {
        return str_starts_with($reference ?? '', self::REFERENCE_PREFIX);
    }

    public function review(int $ownerId, array $reservation, array $input): array|string
    {
        $remaining = Payment::mills($reservation['remaining_amount']);
        if ($remaining !== Payment::mills($input['expected_balance'])
            || (string) $reservation['adjustment_version'] !== ($input['expected_adjustment_version'] ?? '')) {
            return 'host_collection_changed';
        }
        if (!self::canRecord($reservation)) {
            return 'host_collection_unavailable';
        }
        $amount = match ($input['mode']) {
            'full' => $remaining,
            'partial' => Payment::mills(trim($input['amount'])),
            default => null,
        };
        if ($amount === null || $amount <= 0 || $amount > $remaining) {
            return 'host_collection_bad_amount';
        }
        $details = Payment::hostDetails($input['method'], $input['reference'], $input['payment_notes']);
        if ($details === null) {
            return 'host_action_bad_method';
        }

        // Keep the same reference if the confirmation form is submitted twice.
        $quote = [
            'reference_id' => self::REFERENCE_PREFIX . bin2hex(random_bytes(15)),
            'expires' => time() + 900,
            'balance' => $remaining,
            'adjustment_version' => (string) $reservation['adjustment_version'],
            'amount' => $amount,
        ] + $details;
        $payload = base64_encode(json_encode($quote, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $quote + ['token' => $payload . '.' . $this->signature($payload, $ownerId, (int) $reservation['id'])];
    }

    public function record(int $ownerId, int $reservationId, string $token, string $received): string
    {
        $parts = explode('.', $token, 2);
        if (strlen($token) > 7000 || count($parts) !== 2
            || !hash_equals($this->signature($parts[0], $ownerId, $reservationId), $parts[1])) {
            return 'host_collection_review_expired';
        }
        $quote = json_decode(base64_decode($parts[0], true), true, 8, JSON_THROW_ON_ERROR);
        if ($quote['expires'] < time()) {
            return 'host_collection_review_expired';
        }
        if ($received !== '1') {
            return 'host_action_payment_confirm';
        }

        try {
            $stmt = $this->pdo->prepare(
                'SELECT p.id FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
                 JOIN properties p ON p.id = o.property_id WHERE r.id = ? AND p.owner_id = ?'
            );
            $stmt->execute([$reservationId, $ownerId]);
            $propertyId = $stmt->fetchColumn();
            if (!$propertyId) {
                return 'host_collection_unavailable';
            }

            // Keep the property-to-reservation lock order shared by all booking and payment writes.
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('SELECT id FROM properties WHERE id = ? AND owner_id = ? FOR UPDATE');
            $stmt->execute([$propertyId, $ownerId]);
            if (!$stmt->fetchColumn()) {
                return 'host_collection_unavailable';
            }
            $stmt = $this->pdo->prepare(
                'SELECT r.id, r.status, r.total_price FROM reservations r
                 JOIN booking_options o ON o.id = r.booking_option_id
                 WHERE r.id = ? AND o.property_id = ? FOR UPDATE'
            );
            $stmt->execute([$reservationId, $propertyId]);
            $reservation = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reservation || $reservation['status'] === 'cancelled') {
                return 'host_collection_unavailable';
            }

            // The first snapshot read happens after locking the booking, including on concurrent retries.
            $paid = PaymentLedger::paidSql('r.id');
            $version = PaymentLedger::versionSql('r.id');
            $stmt = $this->pdo->prepare(
                "SELECT GREATEST(r.total_price - $paid, 0) AS remaining, $version AS adjustment_version,
                        EXISTS(SELECT 1 FROM payments pay WHERE pay.reservation_id = r.id AND pay.transaction_id = ?
                            AND pay.payment_status = 'paid' AND pay.currency = 'JOD') AS duplicate_attempt
                 FROM reservations r WHERE r.id = ?"
            );
            $stmt->execute([$quote['reference_id'], $reservationId]);
            $balance = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($balance['duplicate_attempt']) {
                return 'host_collection_recorded';
            }
            if (!in_array($reservation['status'], ['confirmed', 'completed'], true)) {
                return 'host_collection_unavailable';
            }
            $remaining = Payment::mills($balance['remaining']);
            // A correction can change the ledger even if the balance ends up the same.
            if ($remaining !== $quote['balance']
                || (string) $balance['adjustment_version'] !== ($quote['adjustment_version'] ?? null)) {
                return 'host_collection_changed';
            }
            if ($quote['amount'] <= 0 || $quote['amount'] > $remaining) {
                return 'host_collection_bad_amount';
            }

            $stmt = $this->pdo->prepare(
                "INSERT INTO payments (reservation_id, amount, currency, payment_method, transaction_id, payment_status,
                                      paid_at, recorded_by_host_id, transfer_reference, host_payment_notes)
                 VALUES (?, ?, 'JOD', ?, ?, 'paid', ?, ?, ?, ?)"
            );
            $stmt->execute([$reservationId, Payment::money($quote['amount']), $quote['method'], $quote['reference_id'],
                Property::bookingClock()->format('Y-m-d H:i:s'), $ownerId, $quote['reference'], $quote['payment_notes']]);
            (new NotificationWriter($this->pdo))->bookingChanged(
                'payment_recorded', $reservationId, (int) $propertyId, (int) $this->pdo->lastInsertId()
            );
            $this->pdo->commit();
            return 'host_collection_recorded';
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'host_collection_failed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function signature(string $payload, int $ownerId, int $reservationId): string
    {
        return hash_hmac('sha256', "$ownerId:$reservationId:$payload", $this->sessionKey);
    }
}
