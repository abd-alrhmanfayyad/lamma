<?php

require_once __DIR__ . '/Reservation.php';
require_once __DIR__ . '/HostEarnings.php';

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
            WHERE p.owner_id = ? AND r.status = 'confirmed' AND r.start_datetime >= ?");
        $stmt->execute([$ownerId, $clock->format('Y-m-d H:i:s')]);
        $upcoming = (int) $stmt->fetchColumn();

        $totals = (new HostEarnings($this->pdo))->totals($ownerId);
        return ['upcoming' => $upcoming, 'received' => $totals['received']];
    }

    public function upcoming(int $ownerId, DateTimeImmutable $clock): array
    {
        $now = $clock->format('Y-m-d H:i:s');
        $sql = $this->rows() . " AND r.status = 'confirmed' AND r.start_datetime >= ?
            ORDER BY r.start_datetime, r.id LIMIT 5";
        $stmt = $this->pdo->prepare($this->withAmounts($sql) . ' ORDER BY b.start_datetime, b.id');
        $stmt->execute([$now, $ownerId, $now]);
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
        $status = $filter === 'previous' ? 'completed' : $filter;
        $condition = '';
        if (in_array($status, ['pending', 'confirmed', 'completed', 'cancelled', 'expired'], true)) {
            $condition = ' WHERE status = ?';
            $parameters[] = $status;
        }
        $offset = (min($page, intdiv(PHP_INT_MAX, 20)) - 1) * 20;
        $sql = "SELECT * FROM ($sql) b$condition ORDER BY b.start_datetime DESC, b.id DESC
            LIMIT 21 OFFSET $offset";
        $stmt = $this->pdo->prepare($this->withAmounts($sql) . ' ORDER BY b.start_datetime DESC, b.id DESC');
        $stmt->execute($parameters);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function rows(): string
    {
        $ownerBookings = self::OWNER_BOOKINGS;
        $status = Reservation::displayStatusSql();
        return "SELECT r.id, r.start_datetime, r.end_datetime, r.guests_count, r.total_price, r.expires_at,
                       p.name_ar, p.name_en, u.name AS guest_name, o.booking_type, $status AS status
                $ownerBookings
                JOIN users u ON u.id = r.user_id
                CROSS JOIN (SELECT ? AS local_now) clock
                WHERE p.owner_id = ?";
    }

    private function withAmounts(string $sql): string
    {
        return "SELECT b.*, b.total_price - LEAST(b.total_price, b.paid_amount) AS remaining_amount
                FROM (SELECT bookings.*, COALESCE(
                    (SELECT SUM(amount) FROM payments WHERE reservation_id = bookings.id AND payment_status = 'paid'), 0
                ) AS paid_amount FROM ($sql) AS bookings) b";
    }
}
