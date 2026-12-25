<?php

require_once __DIR__ . '/../reservations/Reservation.php';
require_once __DIR__ . '/../reservations/ReservationProperty.php';
require_once __DIR__ . '/../payments/PaymentLedger.php';
require_once __DIR__ . '/../notifications/NotificationWriter.php';

class AdminReservation
{
    public const PAGE_SIZE = 20;
    public const FILTERS = ['all', 'pending', 'confirmed', 'ongoing', 'completed', 'cancelled', 'expired'];

    public function __construct(private PDO $pdo)
    {
    }

    // The optional $guestId keeps the bookings of one user, and $hostId the bookings on their places.
    public function count(string $filter, DateTimeImmutable $clock, ?int $guestId = null, ?int $hostId = null): int
    {
        [$sql, $parameters] = $this->filtered($filter, $clock, $guestId, $hostId);
        $stmt = $this->pdo->prepare("SELECT COUNT(*) $sql");
        $stmt->execute($parameters);
        return (int) $stmt->fetchColumn();
    }

    public function getPage(string $filter, DateTimeImmutable $clock, int $page,
        ?int $guestId = null, ?int $hostId = null): array
    {
        [$sql, $parameters] = $this->filtered($filter, $clock, $guestId, $hostId);
        $limit = self::PAGE_SIZE;
        $offset = ($page - 1) * $limit;
        $stmt = $this->pdo->prepare("SELECT b.* $sql ORDER BY b.id DESC LIMIT $limit OFFSET $offset");
        $stmt->execute($parameters);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function cancel(int $id, int $adminId, DateTimeImmutable $clock): bool
    {
        // Despite its name, cancelled_by_host_id holds whoever cancelled, here the admin.
        $stmt = $this->pdo->prepare(
            "UPDATE reservations SET status = 'cancelled', cancelled_at = ?, cancelled_by_host_id = ?,
                                     cancellation_reason = 'other'
             WHERE id = ? AND " . Reservation::CANCELLABLE_SQL
        );
        $now = $clock->format('Y-m-d H:i:s');
        $stmt->execute([$now, $adminId, $id, $now, $now]);
        if ($stmt->rowCount() !== 1) {
            return false;
        }
        (new NotificationWriter($this->pdo))->bookingChanged('booking_cancelled', $id, $this->propertyId($id), $id);
        return true;
    }

    // The FROM part and its parameters, shared by the count and the page.
    private function filtered(string $filter, DateTimeImmutable $clock, ?int $guestId, ?int $hostId): array
    {
        $rows = $this->rows();
        $parameters = [$clock->format('Y-m-d H:i:s')];
        if ($guestId !== null) {
            $rows .= ' WHERE r.user_id = ?';
            $parameters[] = $guestId;
        } elseif ($hostId !== null) {
            $rows .= ' WHERE p.owner_id = ?';
            $parameters[] = $hostId;
        }
        $sql = "FROM ($rows) b";
        if ($filter !== 'all') {
            $sql .= ' WHERE b.status = ?';
            $parameters[] = $filter;
        }
        return [$sql, $parameters];
    }

    private function rows(): string
    {
        $status = Reservation::displayStatusSql();
        [$identity, $snapshotJoin] = ReservationProperty::displaySql($this->pdo);
        $paid = PaymentLedger::paidSql('r.id');
        return "SELECT r.id, r.start_datetime, r.end_datetime, r.total_price, o.booking_type, $identity,
                       COALESCE(r.manual_guest_name, u.name) AS guest_name,
                       $status AS status, $paid AS paid_amount
                FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
                JOIN properties p ON p.id = o.property_id
                $snapshotJoin
                LEFT JOIN users u ON u.id = r.user_id
                CROSS JOIN (SELECT ? AS local_now) clock";
    }

    private function propertyId(int $reservationId): int
    {
        $stmt = $this->pdo->prepare('SELECT o.property_id FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id WHERE r.id = ?');
        $stmt->execute([$reservationId]);
        return (int) $stmt->fetchColumn();
    }
}
