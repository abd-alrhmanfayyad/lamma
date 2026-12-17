<?php

require_once __DIR__ . '/PaymentLedger.php';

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
                "SELECT capacity, booking_window_days, deposit_percentage FROM properties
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
                    ELSE r.status
                END";
    }

    private function userRows(): string
    {
        $displayStatus = self::displayStatusSql();
        return "SELECT r.id, r.start_datetime, r.end_datetime, r.guests_count, r.total_price,
                       r.deposit_amount, r.expires_at, r.payment_type, r.created_at,
                       p.id AS property_id, p.name_en, p.name_ar, p.city_en, p.city_ar,
                       p.approval_status = 'approved' AND p.is_active = 1 AS property_visible,
                       o.booking_type,
                       $displayStatus AS display_status
                FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
                JOIN properties p ON p.id = o.property_id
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
        return ['all', 'pending', 'confirmed', 'previous', 'cancelled'];
    }

    private function listCondition(string $filter): string
    {
        return match ($filter) {
            'pending' => "WHERE display_status = 'pending'",
            'confirmed' => "WHERE display_status = 'confirmed'",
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
        $order = "CASE b.display_status WHEN 'pending' THEN 0 WHEN 'confirmed' THEN 1 ELSE 2 END,
                     CASE WHEN b.display_status = 'pending' THEN LEAST(b.start_datetime, b.expires_at) END,
                     CASE WHEN b.display_status = 'confirmed' THEN b.start_datetime END,
                     CASE WHEN b.display_status NOT IN ('pending', 'confirmed') THEN b.start_datetime END DESC,
                     b.id DESC";
        $sql = $this->withPaymentsAndPhoto("SELECT * FROM ({$this->userRows()}) b {$this->listCondition($filter)}
            ORDER BY $order LIMIT 10 OFFSET $offset");
        $stmt = $this->pdo->prepare("$sql ORDER BY $order, pay.paid_at, pay.adjustment_id, pay.payment_id");
        $stmt->execute([$clock->format('Y-m-d H:i:s'), $userId]);
        return $this->readWithPayments($stmt);
    }

    public function findForUser(int $id, int $userId, ?int $propertyId = null): ?array
    {
        $sql = $this->userRows() . ' AND r.id = ?';
        $parameters = [Property::bookingClock()->format('Y-m-d H:i:s'), $userId, $id];
        if ($propertyId !== null) {
            $sql .= ' AND p.id = ?';
            $parameters[] = $propertyId;
        }
        $stmt = $this->pdo->prepare($this->withPaymentsAndPhoto($sql) . ' ORDER BY pay.paid_at, pay.adjustment_id, pay.payment_id');
        $stmt->execute($parameters);
        return $this->readWithPayments($stmt)[0] ?? null;
    }
}
