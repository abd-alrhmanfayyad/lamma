<?php

require_once __DIR__ . '/../notifications/NotificationWriter.php';

require_once __DIR__ . '/HostReservation.php';

class HostCancellation
{
    public const REASONS = ['guest_request', 'property_unavailable', 'booking_error', 'other'];

    public function __construct(private PDO $pdo, private HostReservation $reservations)
    {
    }

    public static function canCancel(array $reservation, DateTimeImmutable $clock): bool
    {
        $now = $clock->format('Y-m-d H:i:s');
        return $reservation['start_datetime'] > $now && $reservation['end_datetime'] > $now
            && ($reservation['status'] === 'confirmed' || ($reservation['status'] === 'pending'
                && $reservation['expires_at'] !== null && $reservation['expires_at'] > $now));
    }

    public function review(array $reservation, DateTimeImmutable $clock, string $reason, string $note): array|string
    {
        if (!self::canCancel($reservation, $clock)) {
            return 'host_cancel_unavailable';
        }
        if (!in_array($reason, self::REASONS, true)) {
            return 'host_cancel_bad_reason';
        }
        $note = trim($note);
        if (strlen($note) > 2000 || !mb_check_encoding($note, 'UTF-8') || mb_strlen($note, 'UTF-8') > 500) {
            return 'host_cancel_bad_note';
        }
        return [
            'snapshot' => $this->snapshot($reservation),
            'reason' => $reason,
            'note' => $note === '' ? null : $note,
        ];
    }

    public function cancel(int $ownerId, int $propertyId, int $reservationId, array $review): string
    {
        try {
            // Share the property-to-reservation lock order used by bookings, closures and payments.
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('SELECT id FROM properties WHERE id = ? AND owner_id = ? FOR UPDATE');
            $stmt->execute([$propertyId, $ownerId]);
            if (!$stmt->fetchColumn()) {
                return 'host_cancel_unavailable';
            }
            $stmt = $this->pdo->prepare(
                'SELECT r.status FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
                 WHERE r.id = ? AND o.property_id = ? FOR UPDATE'
            );
            $stmt->execute([$reservationId, $propertyId]);
            $status = $stmt->fetchColumn();
            if ($status === 'cancelled') {
                return 'host_cancel_already_done';
            }
            if (!$status) {
                return 'host_cancel_unavailable';
            }

            // Take the first snapshot only after obtaining both locks, so it includes any earlier payment.
            $reservation = $this->reservations->findForOwner($ownerId, $reservationId, Property::bookingClock());
            $clock = Property::bookingClock();
            if (!$reservation || !self::canCancel($reservation, $clock)) {
                return 'host_cancel_unavailable';
            }
            // A payment may have arrived while the host was reviewing the cancellation.
            if ($review['snapshot'] !== $this->snapshot($reservation)) {
                return 'host_cancel_changed';
            }

            // Record the cancellation here. Any refund gets its own ledger entry.
            $stmt = $this->pdo->prepare(
                "UPDATE reservations SET status = 'cancelled', cancelled_by_host_id = ?, cancelled_at = ?,
                                         cancellation_reason = ?, cancellation_note = ? WHERE id = ?"
            );
            $stmt->execute([$ownerId, $clock->format('Y-m-d H:i:s'), $review['reason'], $review['note'], $reservationId]);
            (new NotificationWriter($this->pdo))->bookingChanged('booking_cancelled', $reservationId, $propertyId, $reservationId);
            $this->pdo->commit();
            return 'host_cancel_done';
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'host_cancel_failed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    public function detailsForOwner(int $ownerId, int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.cancelled_at, r.cancelled_by_host_id, r.cancellation_reason, r.cancellation_note, u.name
             FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
             JOIN properties p ON p.id = o.property_id LEFT JOIN users u ON u.id = r.cancelled_by_host_id
             WHERE p.owner_id = ? AND r.id = ? AND r.status = 'cancelled' AND r.cancelled_at IS NOT NULL"
        );
        $stmt->execute([$ownerId, $reservationId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function snapshot(array $reservation): array
    {
        return [
            'status' => $reservation['status'],
            'start_datetime' => $reservation['start_datetime'],
            'end_datetime' => $reservation['end_datetime'],
            'expires_at' => $reservation['expires_at'],
            'total_price' => Payment::mills($reservation['total_price']),
            'paid_amount' => Payment::mills($reservation['paid_amount']),
            'simulated_amount' => Payment::mills($reservation['simulated_amount']),
            'adjustment_version' => (string) $reservation['adjustment_version'],
        ];
    }
}
