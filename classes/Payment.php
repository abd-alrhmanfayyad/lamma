<?php

require_once __DIR__ . '/NotificationWriter.php';

require_once __DIR__ . '/Property.php';

class Payment
{
    public const HOST_METHODS = ['cash', 'cliq', 'bank_transfer', 'e_wallet', 'other'];

    public function __construct(private PDO $pdo, private string $sessionKey)
    {
    }

    public function issueAttempt(int $reservationId, int $userId): string
    {
        $reference = 'mock-' . bin2hex(random_bytes(16));
        return $reference . '.' . $this->signature($reference, $reservationId, $userId);
    }

    private function signature(string $reference, int $reservationId, int $userId): string
    {
        return hash_hmac('sha256', "$reference:$reservationId:$userId", $this->sessionKey);
    }

    public static function depositAvailable(array $reservation): bool
    {
        return $reservation['deposit_amount'] > 0 && $reservation['deposit_amount'] < $reservation['total_price'];
    }

    public static function mills(string $value): ?int
    {
        $value = strtr($value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']);
        if (!preg_match('/\A([0-9]{1,7})(?:\.([0-9]{1,3}))?\z/', $value, $parts)) {
            return null;
        }
        return (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
    }

    public static function money(int $mills): string
    {
        return sprintf('%d.%03d', intdiv($mills, 1000), $mills % 1000);
    }

    public static function hostDetails(string $method, string $reference, string $notes): ?array
    {
        $reference = $method === 'cash' ? '' : trim($reference);
        $notes = trim($notes);
        if (!in_array($method, self::HOST_METHODS, true)
            || !mb_check_encoding($reference, 'UTF-8') || mb_strlen($reference, 'UTF-8') > 120
            || !mb_check_encoding($notes, 'UTF-8') || mb_strlen($notes, 'UTF-8') > 500) {
            return null;
        }
        return ['method' => $method, 'reference' => $reference === '' ? null : $reference,
            'payment_notes' => $notes === '' ? null : $notes];
    }

    public function simulate(int $reservationId, int $userId, string $attempt, string $type, string $outcome): string
    {
        if (!in_array($type, ['deposit', 'full'], true) || !in_array($outcome, ['success', 'failure'], true)
            || !preg_match('/\A(mock-[a-f0-9]{32})\.([a-f0-9]{64})\z/', $attempt, $parts)
            || !hash_equals($this->signature($parts[1], $reservationId, $userId), $parts[2])) {
            return 'payment_invalid';
        }
        $reference = $parts[1];

        try {
            // Resolve the immutable booking association before opening the transaction.
            $stmt = $this->pdo->prepare(
                'SELECT o.property_id FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
                 WHERE r.id = ? AND r.user_id = ?'
            );
            $stmt->execute([$reservationId, $userId]);
            $propertyId = $stmt->fetchColumn();
            if (!$propertyId) {
                return 'payment_unavailable';
            }

            // Keep the same lock order as booking creation, including across booking options.
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('SELECT id FROM properties WHERE id = ? FOR UPDATE');
            $stmt->execute([$propertyId]);
            if (!$stmt->fetchColumn()) {
                return 'payment_unavailable';
            }
            $stmt = $this->pdo->prepare(
                'SELECT booking_option_id, status, total_price, deposit_amount, expires_at, start_datetime
                 FROM reservations WHERE id = ? AND user_id = ? FOR UPDATE'
            );
            $stmt->execute([$reservationId, $userId]);
            $reservation = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reservation || $reservation['status'] === 'cancelled') {
                return 'payment_unavailable';
            }

            $stmt = $this->pdo->prepare('SELECT property_id FROM booking_options WHERE id = ?');
            $stmt->execute([$reservation['booking_option_id']]);
            if ((int) $stmt->fetchColumn() !== (int) $propertyId) {
                return 'payment_unavailable';
            }

            $stmt = $this->pdo->prepare(
                'SELECT transaction_id, payment_status FROM payments
                 WHERE reservation_id = ? AND (transaction_id = ? OR payment_status = \'paid\')'
            );
            $stmt->execute([$reservationId, $reference]);
            $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (in_array('paid', array_column($payments, 'payment_status'), true)) {
                return in_array($reservation['status'], ['confirmed', 'completed'], true) ? 'payment_confirmed' : 'payment_unavailable';
            }
            foreach ($payments as $payment) {
                if ($payment['transaction_id'] === $reference && $payment['payment_status'] === 'failed') {
                    return 'payment_declined';
                }
            }

            $now = Property::bookingClock()->format('Y-m-d H:i:s');
            if ($reservation['status'] !== 'pending' || $reservation['expires_at'] <= $now
                || $reservation['start_datetime'] <= $now) {
                return 'payment_unavailable';
            }
            if ($type === 'deposit' && !self::depositAvailable($reservation)) {
                return 'payment_invalid';
            }

            $paid = $outcome === 'success';
            $amount = $reservation[$type === 'full' ? 'total_price' : 'deposit_amount'];
            $stmt = $this->pdo->prepare(
                "INSERT INTO payments (reservation_id, amount, currency, payment_method, transaction_id, payment_status, paid_at)
                 VALUES (?, ?, 'JOD', 'mock', ?, ?, ?)"
            );
            $stmt->execute([$reservationId, $amount, $reference, $paid ? 'paid' : 'failed', $paid ? $now : null]);
            if ($paid) {
                $stmt = $this->pdo->prepare("UPDATE reservations SET payment_type = ?, status = 'confirmed' WHERE id = ?");
                $stmt->execute([$type, $reservationId]);
                (new NotificationWriter($this->pdo))->bookingConfirmed($reservationId, (int) $propertyId, $userId);
            }
            $this->pdo->commit();
            return $paid ? 'payment_confirmed' : 'payment_declined';
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'payment_error';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }
}
