<?php

require_once __DIR__ . '/Reservation.php';
require_once __DIR__ . '/ReservationProperty.php';
require_once __DIR__ . '/HostEarnings.php';
require_once __DIR__ . '/PaymentLedger.php';

class HostReservation
{
    private const OWNER_BOOKINGS = 'FROM reservations r
        JOIN booking_options o ON o.id = r.booking_option_id
        JOIN properties p ON p.id = o.property_id';

    public function __construct(private PDO $pdo)
    {
    }

    public function summary(int $ownerId, DateTimeImmutable $clock): array
    {
        $ownerBookings = self::OWNER_BOOKINGS;
        $stmt = $this->pdo->prepare("SELECT COUNT(*) $ownerBookings
            WHERE p.owner_id = ? AND r.status = 'confirmed' AND r.start_datetime > ? AND r.end_datetime > ?");
        $now = $clock->format('Y-m-d H:i:s');
        $stmt->execute([$ownerId, $now, $now]);
        $upcoming = (int) $stmt->fetchColumn();

        $totals = (new HostEarnings($this->pdo))->totals($ownerId);
        return ['upcoming' => $upcoming, 'received' => $totals['received']];
    }

    public function upcoming(int $ownerId, DateTimeImmutable $clock): array
    {
        return $this->dashboardRows($ownerId, $clock, 'confirmed');
    }

    public function ongoing(int $ownerId, DateTimeImmutable $clock): array
    {
        return $this->dashboardRows($ownerId, $clock, 'ongoing');
    }

    private function dashboardRows(int $ownerId, DateTimeImmutable $clock, string $status): array
    {
        $sql = "SELECT * FROM ({$this->rows()}) booking WHERE status = ? ORDER BY start_datetime, id LIMIT 5";
        $stmt = $this->pdo->prepare($this->withAmounts($sql) . ' ORDER BY b.start_datetime, b.id');
        $stmt->execute([$clock->format('Y-m-d H:i:s'), $ownerId, $status]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function overlapping(int $ownerId, int $propertyId, DateTimeImmutable $first, DateTimeImmutable $end, DateTimeImmutable $clock): array
    {
        $sql = $this->rows() . ' AND p.id = ? AND r.start_datetime < ? AND r.end_datetime > ?';
        $stmt = $this->pdo->prepare($this->withAmounts($sql) . ' ORDER BY b.start_datetime, b.id');
        $stmt->execute([$clock->format('Y-m-d H:i:s'), $ownerId, $propertyId,
            $end->format('Y-m-d H:i:s'), $first->format('Y-m-d H:i:s')]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getByOwner(int $ownerId, ?int $propertyId, string $filter, DateTimeImmutable $clock, int $page): array
    {
        $sql = $this->rows();
        $parameters = [$clock->format('Y-m-d H:i:s'), $ownerId];
        if ($propertyId !== null) {
            $sql .= ' AND p.id = ?';
            $parameters[] = $propertyId;
        }
        $status = match ($filter) {
            'upcoming' => 'confirmed',
            'previous' => 'completed',
            default => $filter,
        };
        $condition = '';
        $direction = $filter === 'upcoming' ? 'ASC' : 'DESC';
        if (in_array($status, ['pending', 'confirmed', 'ongoing', 'completed', 'cancelled', 'expired'], true)) {
            $condition = ' WHERE status = ?';
            $parameters[] = $status;
        }
        $offset = (min($page, intdiv(PHP_INT_MAX, 20)) - 1) * 20;
        $sql = "SELECT * FROM ($sql) b$condition ORDER BY b.start_datetime $direction, b.id $direction
            LIMIT 21 OFFSET $offset";
        $stmt = $this->pdo->prepare($this->withAmounts($sql) . " ORDER BY b.start_datetime $direction, b.id $direction");
        $stmt->execute($parameters);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findForOwner(int $ownerId, int $reservationId, DateTimeImmutable $clock): ?array
    {
        $stmt = $this->pdo->prepare($this->withAmounts($this->rows() . ' AND r.id = ?'));
        $stmt->execute([$clock->format('Y-m-d H:i:s'), $ownerId, $reservationId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function rows(): string
    {
        $ownerBookings = self::OWNER_BOOKINGS;
        $status = Reservation::displayStatusSql();
        [$identity, $snapshotJoin] = ReservationProperty::displaySql($this->pdo);
        return "SELECT r.id, p.id AS property_id, r.start_datetime, r.end_datetime, r.guests_count, r.total_price, r.expires_at,
                       $identity, COALESCE(r.manual_guest_name, u.name) AS guest_name,
                       r.booking_source, r.manual_guest_phone, r.manual_notes, r.payment_type, o.booking_type, $status AS status
                $ownerBookings
                $snapshotJoin
                LEFT JOIN users u ON u.id = r.user_id
                CROSS JOIN (SELECT ? AS local_now) clock
                WHERE p.owner_id = ?";
    }

    private function withAmounts(string $sql): string
    {
        $paid = PaymentLedger::paidSql('bookings.id');
        $simulated = PaymentLedger::originalsSql('bookings.id', true);
        $refunded = PaymentLedger::refundedSql('bookings.id');
        $version = PaymentLedger::versionSql('bookings.id');
        return "SELECT b.*, CASE WHEN b.status = 'cancelled' THEN 0
                                 ELSE GREATEST(b.total_price - b.paid_amount, 0) END AS remaining_amount
                FROM (SELECT bookings.*, $paid AS paid_amount, $simulated AS simulated_amount,
                    $refunded AS refunded_amount, $version AS adjustment_version FROM ($sql) AS bookings) b";
    }
}
