<?php

require_once __DIR__ . '/PaymentLedger.php';
require_once __DIR__ . '/ReservationProperty.php';

class Reservation
{
    private const HOLD_MINUTES = 15;
    private const COMPLETION_BATCH_SIZE = 100;

    public function __construct(private PDO $pdo, private Property $property)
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
            if (!$place) {
                return 'booking_unavailable';
            }
            $option = $this->property->findActiveOption($propertyId, $type);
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
            $period = $this->property->availablePeriod($propertyId, $day, $option, $now, $place['booking_window_days']);
            if (!$period) {
                return 'booking_unavailable';
            }
            [$start, $end] = $period;
            $expires = min($start, $now->modify('+' . self::HOLD_MINUTES . ' minutes')->format('Y-m-d H:i:s'));

            // The schema requires a payment type for a hold.
            $stmt = $this->pdo->prepare(
                "INSERT INTO reservations
                 (user_id, booking_option_id, start_datetime, end_datetime, guests_count, total_price,
                  deposit_amount, payment_type, status, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ROUND(CAST(? AS DECIMAL(10,3)) * CAST(? AS DECIMAL(5,2)) * 0.01, 3),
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

    public static function completeDue(PDO $pdo, DateTimeImmutable $clock): void
    {
        $cutoff = $clock->format('Y-m-d H:i:s');
        $limit = self::COMPLETION_BATCH_SIZE;
        try {
            $due = $pdo->prepare("SELECT id FROM reservations
                WHERE status = 'confirmed' AND end_datetime <= ? ORDER BY end_datetime, id LIMIT $limit");
            do {
                $due->execute([$cutoff]);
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

    private function userRows(): string
    {
        $displayStatus = self::displayStatusSql();
        [$identity, $snapshotJoin] = ReservationProperty::displaySql($this->pdo);
        return "SELECT r.id, r.start_datetime, r.end_datetime, r.guests_count, r.total_price,
                       r.deposit_amount, r.expires_at, r.payment_type, r.created_at,
                       p.id AS property_id, $identity,
                       p.approval_status = 'approved' AND p.is_active = 1 AS property_visible,
                       o.booking_type,
                       $displayStatus AS display_status
                FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
                JOIN properties p ON p.id = o.property_id
                $snapshotJoin
                CROSS JOIN (SELECT ? AS local_now) clock
                WHERE r.user_id = ?";
    }

    private function withPaymentsAndPhoto(string $sql): string
    {
        return "SELECT b.*, b.display_status AS status,
                       (SELECT image_path FROM property_images WHERE property_id = b.property_id
                        ORDER BY is_main DESC, id LIMIT 1) AS image_path,
                       pay.amount AS payment_amount, pay.payment_method, pay.currency, pay.paid_at, pay.entry_type, pay.corrected_amount,
                       CASE WHEN b.display_status = 'cancelled' THEN 0
                            ELSE b.total_price - b.deposit_amount END AS deposit_remaining
                FROM ($sql) b
                LEFT JOIN payment_ledger pay ON pay.reservation_id = b.id";
    }

    private function readWithPayments(PDOStatement $stmt): array
    {
        $bookings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = $row['id'];
            if (!isset($bookings[$id])) {
                $booking = $row;
                unset($booking['payment_amount'], $booking['payment_method'], $booking['currency'], $booking['paid_at'],
                    $booking['entry_type'], $booking['corrected_amount']);
                $bookings[$id] = $booking + ['payments' => [], 'paid_mills' => 0, 'simulated_mills' => 0, 'refunded_mills' => 0];
            }
            if ($row['payment_amount'] !== null) {
                $bookings[$id]['payments'][] = [
                    'amount' => $row['payment_amount'], 'currency' => $row['currency'],
                    'method' => $row['payment_method'], 'paid_at' => $row['paid_at'], 'entry_type' => $row['entry_type'],
                    'corrected_amount' => $row['corrected_amount'],
                ];
                if ($row['currency'] === 'JOD') {
                    $amount = PaymentLedger::mills($row['payment_amount']);
                    $bookings[$id]['paid_mills'] += $amount;
                    if ($row['payment_method'] === 'mock') {
                        $bookings[$id]['simulated_mills'] += $amount;
                    }
                    if ($row['entry_type'] === 'refund') {
                        $bookings[$id]['refunded_mills'] -= $amount;
                    }
                }
            }
        }
        foreach ($bookings as &$booking) {
            $booking['payment_status'] = $booking['payments'] ? 'paid' : null;
            $booking['paid_amount'] = Payment::money($booking['paid_mills']);
            $booking['simulated_amount'] = Payment::money($booking['simulated_mills']);
            $booking['refunded_amount'] = Payment::money($booking['refunded_mills']);
            $remaining = $booking['status'] === 'cancelled' ? 0 : max(0, Payment::mills($booking['total_price']) - $booking['paid_mills']);
            $booking['remaining_amount'] = Payment::money($remaining);
            unset($booking['paid_mills'], $booking['simulated_mills'], $booking['refunded_mills']);
        }
        unset($booking);
        return array_values($bookings);
    }

    public static function listFilters(): array
    {
        return ['all', 'pending', 'confirmed', 'ongoing', 'previous', 'cancelled'];
    }

    private function listCondition(string $filter): string
    {
        return match ($filter) {
            'pending' => "WHERE display_status = 'pending'",
            'confirmed' => "WHERE display_status = 'confirmed'",
            'ongoing' => "WHERE display_status = 'ongoing'",
            'previous' => "WHERE display_status = 'completed'",
            'cancelled' => "WHERE display_status IN ('cancelled', 'expired')",
            default => '',
        };
    }

    public function countByUser(int $userId, string $filter, DateTimeImmutable $clock): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM ({$this->userRows()}) bookings {$this->listCondition($filter)}");
        $stmt->execute([$clock->format('Y-m-d H:i:s'), $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function getByUser(int $userId, string $filter, DateTimeImmutable $clock, int $page): array
    {
        $offset = ($page - 1) * 10;
        $order = "CASE b.display_status WHEN 'pending' THEN 0 WHEN 'ongoing' THEN 1 WHEN 'confirmed' THEN 2 ELSE 3 END,
                     CASE WHEN b.display_status = 'pending' THEN LEAST(b.start_datetime, b.expires_at) END,
                     CASE WHEN b.display_status = 'ongoing' THEN b.end_datetime END,
                     CASE WHEN b.display_status = 'confirmed' THEN b.start_datetime END,
                     CASE WHEN b.display_status NOT IN ('pending', 'ongoing', 'confirmed') THEN b.start_datetime END DESC,
                     b.id DESC";
        $sql = $this->withPaymentsAndPhoto("SELECT * FROM ({$this->userRows()}) b {$this->listCondition($filter)}
            ORDER BY $order LIMIT 10 OFFSET $offset");
        $stmt = $this->pdo->prepare("$sql ORDER BY $order, pay.paid_at, pay.adjustment_id, pay.payment_id");
        $stmt->execute([$clock->format('Y-m-d H:i:s'), $userId]);
        return $this->readWithPayments($stmt);
    }

    public function findForUser(int $id, int $userId, ?int $propertyId = null, ?DateTimeImmutable $clock = null): ?array
    {
        $sql = $this->userRows() . ' AND r.id = ?';
        $clock ??= Property::bookingClock();
        $parameters = [$clock->format('Y-m-d H:i:s'), $userId, $id];
        if ($propertyId !== null) {
            $sql .= ' AND p.id = ?';
            $parameters[] = $propertyId;
        }
        $stmt = $this->pdo->prepare($this->withPaymentsAndPhoto($sql) . ' ORDER BY pay.paid_at, pay.adjustment_id, pay.payment_id');
        $stmt->execute($parameters);
        return $this->readWithPayments($stmt)[0] ?? null;
    }
}
