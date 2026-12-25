<?php

require_once __DIR__ . '/Reservation.php';
require_once __DIR__ . '/ReservationProperty.php';
require_once __DIR__ . '/../payments/PaymentLedger.php';
require_once __DIR__ . '/../notifications/NotificationWriter.php';

class GuestReservation
{
    public const PAGE_SIZE = 10;

    public function __construct(private PDO $pdo)
    {
    }

    private function userRows(): string
    {
        $displayStatus = Reservation::displayStatusSql();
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
        $photo = Property::COVER_PHOTO_SQL;
        return "SELECT b.*, b.display_status AS status, $photo AS image_path,
                       pay.amount AS payment_amount, pay.payment_method, pay.transaction_id, pay.currency, pay.paid_at, pay.entry_type, pay.corrected_amount,
                       CASE WHEN b.display_status = 'cancelled' THEN 0
                            ELSE b.total_price - b.deposit_amount END AS deposit_remaining
                FROM ($sql) b JOIN properties p ON p.id = b.property_id
                LEFT JOIN payment_ledger pay ON pay.reservation_id = b.id";
    }

    private function readWithPayments(PDOStatement $stmt): array
    {
        $bookings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = $row['id'];
            // A booking appears once per ledger entry in the joined result.
            if (!isset($bookings[$id])) {
                $booking = $row;
                unset($booking['payment_amount'], $booking['payment_method'], $booking['transaction_id'], $booking['currency'], $booking['paid_at'],
                    $booking['entry_type'], $booking['corrected_amount']);
                $bookings[$id] = $booking + ['payments' => []];
            }
            if ($row['payment_amount'] !== null) {
                $bookings[$id]['payments'][] = [
                    'amount' => $row['payment_amount'], 'currency' => $row['currency'],
                    'method' => $row['payment_method'], 'transaction_id' => $row['transaction_id'], 'paid_at' => $row['paid_at'], 'entry_type' => $row['entry_type'],
                    'corrected_amount' => $row['corrected_amount'],
                ];
            }
        }
        return array_map($this->summarizePayments(...), array_values($bookings));
    }

    private function summarizePayments(array $booking): array
    {
        $paid = $simulated = $refunded = 0;
        foreach ($booking['payments'] as $payment) {
            if ($payment['currency'] !== 'JOD') {
                continue;
            }
            $amount = PaymentLedger::mills($payment['amount']);
            $paid += $amount;
            if ($payment['method'] === 'mock') {
                $simulated += $amount;
            }
            if ($payment['entry_type'] === 'refund') {
                $refunded -= $amount;
            }
        }
        $booking['payment_status'] = $booking['payments'] ? 'paid' : null;
        $booking['paid_amount'] = Payment::money($paid);
        $booking['simulated_amount'] = Payment::money($simulated);
        $booking['refunded_amount'] = Payment::money($refunded);
        return PaymentLedger::withBalance($booking);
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

    // Limit bookings before joining payments so one busy booking cannot fill a page.
    public function getByUser(int $userId, string $filter, DateTimeImmutable $clock, int $page): array
    {
        $limit = self::PAGE_SIZE;
        $offset = ($page - 1) * $limit;
        $order = "CASE b.display_status WHEN 'pending' THEN 0 WHEN 'ongoing' THEN 1 WHEN 'confirmed' THEN 2 ELSE 3 END,
                     CASE WHEN b.display_status = 'pending' THEN LEAST(b.start_datetime, b.expires_at) END,
                     CASE WHEN b.display_status = 'ongoing' THEN b.end_datetime END,
                     CASE WHEN b.display_status = 'confirmed' THEN b.start_datetime END,
                     CASE WHEN b.display_status NOT IN ('pending', 'ongoing', 'confirmed') THEN b.start_datetime END DESC,
                     b.id DESC";
        $sql = $this->withPaymentsAndPhoto("SELECT * FROM ({$this->userRows()}) b {$this->listCondition($filter)}
            ORDER BY $order LIMIT $limit OFFSET $offset");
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

    // The reservation page shows the map only while the booking is confirmed and not finished.
    public function confirmedLocation(int $id, int $userId, DateTimeImmutable $clock): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.latitude, p.longitude FROM reservations r
             JOIN booking_options o ON o.id = r.booking_option_id
             JOIN properties p ON p.id = o.property_id
             WHERE r.id = ? AND r.user_id = ? AND r.status = 'confirmed' AND r.end_datetime > ?
                   AND p.latitude IS NOT NULL"
        );
        $stmt->execute([$id, $userId, $clock->format('Y-m-d H:i:s')]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function cancel(int $id, int $userId, DateTimeImmutable $clock): bool
    {
        // Every rule sits in this one UPDATE, so nothing can change between checking and writing.
        // A second cancel changes no row because a cancelled status is no longer cancellable.
        // Despite its name, cancelled_by_host_id holds whoever cancelled, here the guest.
        $stmt = $this->pdo->prepare(
            "UPDATE reservations SET status = 'cancelled', cancelled_at = ?, cancelled_by_host_id = ?,
                                     cancellation_reason = 'guest_request'
             WHERE id = ? AND user_id = ? AND " . Reservation::CANCELLABLE_SQL
        );
        $now = $clock->format('Y-m-d H:i:s');
        // One transaction, so the host is never told about a cancellation that was not saved.
        $this->pdo->beginTransaction();
        try {
            $stmt->execute([$now, $userId, $id, $userId, $now, $now]);
            if ($stmt->rowCount() !== 1) {
                return false;
            }
            (new NotificationWriter($this->pdo))->guestChangedBooking('booking_guest_cancelled', $id, (string) $id);
            $this->pdo->commit();
            return true;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    // Returns null when the reservation was moved, otherwise a language key.
    public function changeDate(int $id, int $userId, string $date, DateTimeImmutable $clock): ?string
    {
        try {
            // Read this before the transaction: the first query inside it must be the lock,
            // otherwise MySQL could show us an older list of bookings.
            $booking = $this->bookedOption($id, $userId);
            if (!$booking) {
                return 'reservation_date_refused';
            }
            $day = Property::bookingDate($date);
            if (!$day) {
                return 'reservation_date_unavailable';
            }
            $this->pdo->beginTransaction();
            $error = $this->moveUnderLock($id, $userId, $booking, $day, $clock);
            if ($error === null) {
                $this->pdo->commit();
            }
            return $error;
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'reservation_date_failed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function bookedOption(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT o.property_id, o.booking_type FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id WHERE r.id = ? AND r.user_id = ?');
        $stmt->execute([$id, $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function moveUnderLock(int $id, int $userId, array $booking, DateTimeImmutable $day,
        DateTimeImmutable $clock): ?string
    {
        $propertyId = (int) $booking['property_id'];
        $place = $this->lockProperty($propertyId);
        $currentStart = $this->lockUpcomingStart($id, $userId, $clock);
        // One message for every case, so it does not reveal whether a booking exists.
        if (!$place || !$currentStart) {
            return 'reservation_date_refused';
        }
        if (substr($currentStart, 0, 10) === $day->format('Y-m-d')) {
            return 'reservation_date_same';
        }
        $availability = new PropertyAvailability($this->pdo);
        $option = $availability->findActiveOption($propertyId, $booking['booking_type']);
        $period = $option ? $availability->availablePeriod($propertyId, $day, $option, $clock,
            $place['booking_window_days'], $id) : null;
        if (!$period) {
            return 'reservation_date_unavailable';
        }
        $this->saveDates($id, $period);
        // A guest can move one booking many times, so the random part makes every move a new notification.
        (new NotificationWriter($this->pdo))->guestChangedBooking('booking_guest_moved', $id,
            $id . ':' . bin2hex(random_bytes(8)));
        return null;
    }

    // New bookings lock the same row first, so two people cannot take one date.
    private function lockProperty(int $propertyId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT booking_window_days FROM properties
            WHERE id = ? AND approval_status = 'approved' AND is_active = 1 FOR UPDATE");
        $stmt->execute([$propertyId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function lockUpcomingStart(int $id, int $userId, DateTimeImmutable $clock): ?string
    {
        $stmt = $this->pdo->prepare("SELECT start_datetime FROM reservations
            WHERE id = ? AND user_id = ? AND status = 'confirmed' AND start_datetime > ? FOR UPDATE");
        $stmt->execute([$id, $userId, $clock->format('Y-m-d H:i:s')]);
        return $stmt->fetchColumn() ?: null;
    }

    // Only the dates move. The price is not touched, even if the host changed the rate since.
    private function saveDates(int $id, array $period): void
    {
        $this->pdo->prepare('UPDATE reservations SET start_datetime = ?, end_datetime = ? WHERE id = ?')
            ->execute([...$period, $id]);
    }
}
