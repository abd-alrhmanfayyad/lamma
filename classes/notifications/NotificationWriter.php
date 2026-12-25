<?php

class NotificationWriter
{
    public function __construct(private PDO $pdo)
    {
    }

    public function bookingConfirmed(int $reservationId, int $propertyId, int $guestId): void
    {
        $this->add('booking_confirmed', (string) $reservationId, $propertyId, $reservationId, $guestId);
        $owner = $this->pdo->prepare('SELECT owner_id FROM properties WHERE id = ?');
        $owner->execute([$propertyId]);
        $ownerId = (int) $owner->fetchColumn();
        if ($ownerId !== $guestId) {
            $this->add('booking_received', (string) $reservationId, $propertyId, $reservationId, $ownerId);
        }
    }

    public function bookingChanged(string $type, int $reservationId, int $propertyId, int $eventId): void
    {
        $guest = $this->pdo->prepare('SELECT user_id FROM reservations WHERE id = ?');
        $guest->execute([$reservationId]);
        $this->add($type, (string) $eventId, $propertyId, $reservationId, (int) $guest->fetchColumn());
    }

    // Tells the host. $eventId must be new for every change, because the inbox keeps each event only once.
    public function guestChangedBooking(string $type, int $reservationId, string $eventId): void
    {
        $stmt = $this->pdo->prepare('SELECT r.user_id, p.id AS property_id, p.owner_id FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id
            JOIN properties p ON p.id = o.property_id WHERE r.id = ?');
        $stmt->execute([$reservationId]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($booking['owner_id'] !== $booking['user_id']) {
            $this->add($type, $eventId, (int) $booking['property_id'], $reservationId, (int) $booking['owner_id']);
        }
    }

    public function forAdmins(string $type, string $event, int $propertyId, ?int $requestId = null): void
    {
        $this->write(
            "INSERT INTO notifications (user_id, type, event_key, property_id, subject_id, created_at)
             SELECT id, ?, ?, ?, ?, UTC_TIMESTAMP(6) FROM users WHERE role = 'admin' ORDER BY id
             ON DUPLICATE KEY UPDATE read_at = notifications.read_at",
            [$type, "$type:$event", $propertyId, $requestId]
        );
    }

    public function priceDrops(int $propertyId, string $bookingType): void
    {
        $this->write(
            "INSERT INTO notifications (user_id, type, event_key, property_id, favorite_alert_id, created_at)
             SELECT a.user_id, 'price_drop', CONCAT('price_drop:', a.id), a.property_id, a.id, UTC_TIMESTAMP(6)
             FROM favorite_price_alerts a
             JOIN properties p ON p.id = a.property_id AND p.approval_status = 'approved' AND p.is_active = 1
             WHERE a.property_id = ? AND a.booking_type = ? AND a.old_price > a.new_price
             ORDER BY a.user_id
             ON DUPLICATE KEY UPDATE read_at = notifications.read_at",
            [$propertyId, $bookingType]
        );
    }

    public function add(string $type, string $event, int $propertyId, ?int $subjectId, int $userId): void
    {
        // Manual bookings have no guest account to notify.
        if ($userId <= 0) {
            return;
        }
        $this->write(
            'INSERT INTO notifications (user_id, type, event_key, property_id, subject_id, created_at)
             VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(6))
             ON DUPLICATE KEY UPDATE read_at = notifications.read_at',
            [$userId, $type, "$type:$event", $propertyId, $subjectId]
        );
    }

    private function write(string $sql, array $args): void
    {
        try {
            $this->pdo->prepare($sql)->execute($args);
        } catch (PDOException $error) {
            // During deployment only a missing inbox table can be skipped.
            if ($error->getCode() !== '42S02' || !str_contains($error->errorInfo[2] ?? '', ".notifications'")) {
                throw $error;
            }
        }
    }
}
