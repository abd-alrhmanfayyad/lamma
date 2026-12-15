<?php

require_once __DIR__ . '/Property.php';

class Reservation
{
    private const HOLD_MINUTES = 15;

    public function __construct(private PDO $pdo, private Property $property)
    {
    }

    public function create(int $propertyId, int $userId, string $type, string $date, string $guestInput): int|string
    {
        $day = Property::bookingDate($date);
        $guests = filter_var($guestInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$day) {
            return 'booking_bad_date';
        }
        if ($guests === false || !ctype_digit($guestInput)) {
            return 'booking_bad_guests';
        }
        if (!in_array($type, ['day_use', 'overnight'], true)) {
            return 'booking_bad_type';
        }

        try {
            $this->pdo->beginTransaction();
            // Serialize holds across all booking options for the same property.
            $stmt = $this->pdo->prepare(
                "SELECT capacity, booking_window_days FROM properties
                 WHERE id = ? AND approval_status = 'approved' AND is_active = 1 FOR UPDATE"
            );
            $stmt->execute([$propertyId]);
            $place = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$place) {
                return 'booking_unavailable';
            }
            if ($guests > $place['capacity']) {
                return 'booking_bad_guests';
            }

            $option = $this->property->findActiveOption($propertyId, $type);
            if (!$option) {
                return 'booking_bad_type';
            }
            $now = Property::bookingClock();
            $period = $this->property->availablePeriod($propertyId, $day, $option, $now, $place['booking_window_days']);
            if (!$period) {
                return 'booking_unavailable';
            }
            [$start, $end] = $period;
            $expires = $now->modify('+' . self::HOLD_MINUTES . ' minutes')->format('Y-m-d H:i:s');

            // The schema requires a payment type for a hold.
            $stmt = $this->pdo->prepare(
                "INSERT INTO reservations
                 (user_id, booking_option_id, start_datetime, end_datetime, guests_count, total_price, payment_type, status, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'deposit', 'pending', ?)"
            );
            $stmt->execute([$userId, $option['id'], $start, $end, $guests, $option['price'], $expires]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
            return $id;
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'booking_failed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    public function findForUser(int $id, int $userId, int $propertyId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.id, o.booking_type, r.start_datetime, r.end_datetime, r.guests_count, r.total_price,
                    ROUND(r.total_price * p.deposit_percentage * 0.01, 3) AS deposit_amount, r.expires_at,
                    CASE WHEN r.status = 'pending' AND r.expires_at <= ? THEN 'expired' ELSE r.status END AS status
             FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
             JOIN properties p ON p.id = o.property_id
             WHERE r.id = ? AND r.user_id = ? AND p.id = ?"
        );
        $stmt->execute([Property::bookingClock()->format('Y-m-d H:i:s'), $id, $userId, $propertyId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
