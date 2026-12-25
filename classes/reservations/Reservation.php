<?php

require_once __DIR__ . '/../accounts/User.php';
require_once __DIR__ . '/../properties/Property.php';

class Reservation
{
    // Longer than a Stripe payment page, which stays open for 31 minutes.
    public const HOLD_MINUTES = 35;
    private const COMPLETION_BATCH_SIZE = 100;
    // Upcoming stays only: confirmed, or pending while the payment hold is still open. Both ? are the current time.
    public const CANCELLABLE_SQL = "start_datetime > ? AND (status = 'confirmed' OR (status = 'pending' AND expires_at > ?))";

    public function __construct(private PDO $pdo)
    {
    }

    public static function quoteToken(array $place, array $option, string $key): string
    {
        $terms = Property::bookingTermsFingerprint($place, $option) . ':' . (int) $place['booking_window_days'];
        return hash_hmac('sha256', $terms, $key);
    }

    public function create(int $propertyId, int $userId, string $type, string $date, string $guestInput,
        string $quoteToken = '', string $quoteKey = ''): int|string
    {
        if (!in_array($type, ['day_use', 'overnight'], true)) {
            return 'booking_bad_type';
        }

        try {
            $this->pdo->beginTransaction();
            // Serialize holds across all booking options for the same property.
            $stmt = $this->pdo->prepare(
                "SELECT id, category_id, name_ar, name_en, city_ar, city_en, address_ar, address_en,
                        capacity, booking_window_days, deposit_percentage FROM properties
                 WHERE id = ? AND approval_status = 'approved' AND is_active = 1 FOR UPDATE"
            );
            $stmt->execute([$propertyId]);
            $place = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$place || User::isBlocked($this->pdo, $userId)) {
                return 'booking_unavailable';
            }
            $availability = new PropertyAvailability($this->pdo);
            $option = $availability->findActiveOption($propertyId, $type);
            // Compare the offer the guest saw while publication is excluded by the property lock.
            if (!$option || $quoteKey === '' || !hash_equals(self::quoteToken($place, $option, $quoteKey), $quoteToken)) {
                return 'booking_quote_changed';
            }
            $day = Property::bookingDate($date);
            if (!$day) {
                return 'booking_bad_date';
            }
            $guests = filter_var($guestInput, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => (int) $place['capacity']]]);
            if ($guests === false || !ctype_digit($guestInput)) {
                return 'booking_bad_guests';
            }
            $now = Property::bookingClock();
            $period = $availability->availablePeriod($propertyId, $day, $option, $now, $place['booking_window_days']);
            if (!$period) {
                return 'booking_unavailable';
            }
            [$start, $end] = $period;
            // A last-minute hold must end by check-in, even if 35 minutes have not passed.
            $expires = min($start, $now->modify('+' . self::HOLD_MINUTES . ' minutes')->format('Y-m-d H:i:s'));

            // The schema requires a payment type for a hold.
            $stmt = $this->pdo->prepare(
                "INSERT INTO reservations
                 (user_id, booking_option_id, start_datetime, end_datetime, guests_count, total_price,
                  deposit_amount, payment_type, status, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ROUND(CAST(? AS DECIMAL(10,3)) * CAST(? AS DECIMAL(5,2)) * 0.01, 2),
                         'deposit', 'pending', ?)"
            );
            $stmt->execute([$userId, $option['id'], $start, $end, $guests, $option['price'],
                $option['price'], $place['deposit_percentage'], $expires]);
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

    public static function secondsRemaining(array $reservation, ?DateTimeImmutable $clock = null): int
    {
        $clock ??= Property::bookingClock();
        $deadline = new DateTimeImmutable(min($reservation['expires_at'], $reservation['start_datetime']), $clock->getTimezone());
        return max(0, $deadline->getTimestamp() - $clock->getTimestamp());
    }

    // The page can show an ongoing or expired stay without a separate timer job.
    public static function displayStatusSql(): string
    {
        return "CASE
                    WHEN r.status = 'pending' AND
                         (r.expires_at <= clock.local_now OR r.start_datetime <= clock.local_now) THEN 'expired'
                    WHEN r.status = 'confirmed' AND r.end_datetime <= clock.local_now THEN 'completed'
                    WHEN r.status = 'confirmed' AND r.start_datetime <= clock.local_now THEN 'ongoing'
                    ELSE r.status
                END";
    }

    public static function completeDue(PDO $pdo, DateTimeImmutable $clock, int $userId,
        ?int $reservationId = null, bool $asHost = false): void
    {
        $cutoff = $clock->format('Y-m-d H:i:s');
        $limit = self::COMPLETION_BATCH_SIZE;
        // Only finish stays relevant to the account opening this page.
        $scope = $asHost
            ? 'JOIN booking_options o ON o.id = r.booking_option_id
               JOIN properties p ON p.id = o.property_id WHERE p.owner_id = ?'
            : 'WHERE r.user_id = ?';
        $params = [$userId];
        if ($reservationId !== null) {
            $scope .= ' AND r.id = ?';
            $params[] = $reservationId;
        }
        try {
            $due = $pdo->prepare("SELECT r.id FROM reservations r $scope
                AND r.status = 'confirmed' AND r.end_datetime <= ? ORDER BY r.end_datetime, r.id LIMIT $limit");
            do {
                $due->execute([...$params, $cutoff]);
                $ids = $due->fetchAll(PDO::FETCH_COLUMN);
                if (!$ids) {
                    return;
                }

                // Lock only selected reservation rows and repeat the guard in the same write as the timestamp.
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $stmt = $pdo->prepare("UPDATE reservations FORCE INDEX (PRIMARY)
                    SET status = 'completed', completed_at = end_datetime
                    WHERE id IN ($placeholders) AND status = 'confirmed' AND end_datetime <= ?");
                $stmt->execute([...$ids, $cutoff]);
            } while (count($ids) === $limit && $stmt->rowCount() > 0);
        } catch (PDOException $error) {
            // Readers can still derive the display status if a later request needs to retry the write.
            error_log($error->getMessage());
        }
    }
}
