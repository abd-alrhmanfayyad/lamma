<?php

class HostEarnings
{
    public const PAGE_SIZE = 10;

    public function __construct(private PDO $pdo)
    {
    }

    public function totals(int $ownerId, ?int $propertyId = null, ?DateTimeImmutable $month = null): array
    {
        [$scope, $parameters] = $this->scope($ownerId, $propertyId, $month);
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(CASE WHEN bookings.status <> 'cancelled'
                        THEN bookings.total_price ELSE 0 END), 0) AS total,
                    COALESCE(SUM(bookings.paid - bookings.simulated), 0) AS received,
                    COALESCE(SUM(bookings.simulated), 0) AS simulated,
                    COALESCE(SUM(CASE WHEN bookings.status <> 'cancelled'
                        THEN GREATEST(bookings.total_price - bookings.paid, 0) ELSE 0 END), 0) AS remaining
            FROM (
                SELECT r.status, r.total_price, COALESCE((SELECT SUM(pay.amount) FROM payments pay
                    WHERE pay.reservation_id = r.id AND pay.payment_status = 'paid' AND pay.currency = 'JOD'), 0) AS paid,
                    COALESCE((SELECT SUM(pay.amount) FROM payments pay
                    WHERE pay.reservation_id = r.id AND pay.payment_status = 'paid' AND pay.currency = 'JOD'
                          AND pay.payment_method = 'mock'), 0) AS simulated
                $scope
            ) bookings");
        $stmt->execute($parameters);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function payments(int $ownerId, ?int $propertyId, ?DateTimeImmutable $month, int $page): array
    {
        [$scope, $parameters] = $this->scope($ownerId, $propertyId, $month,
            "JOIN payments pay ON pay.reservation_id = r.id AND pay.payment_status = 'paid'
             LEFT JOIN users u ON u.id = r.user_id");
        $limit = self::PAGE_SIZE + 1;
        $offset = (min($page, intdiv(PHP_INT_MAX, self::PAGE_SIZE)) - 1) * self::PAGE_SIZE;
        $stmt = $this->pdo->prepare("SELECT r.id, r.status, r.payment_type, r.booking_source, p.name_ar, p.name_en,
                   COALESCE(r.manual_guest_name, u.name) AS guest_name, pay.amount, pay.currency, pay.paid_at,
                   pay.payment_method, pay.transaction_id, pay.transfer_reference, pay.host_payment_notes
            $scope ORDER BY pay.paid_at DESC, pay.id DESC LIMIT $limit OFFSET $offset");
        $stmt->execute($parameters);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function forReservation(int $ownerId, int $reservationId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pay.amount, pay.currency, pay.paid_at, pay.payment_method, pay.transaction_id,
                    pay.transfer_reference, pay.host_payment_notes, r.payment_type
             FROM payments pay
             JOIN reservations r ON r.id = pay.reservation_id
             JOIN booking_options o ON o.id = r.booking_option_id
             JOIN properties p ON p.id = o.property_id
             WHERE p.owner_id = ? AND r.id = ? AND pay.payment_status = 'paid'
             ORDER BY pay.paid_at, pay.id"
        );
        $stmt->execute([$ownerId, $reservationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function scope(int $ownerId, ?int $propertyId, ?DateTimeImmutable $month, string $joins = ''): array
    {
        $sql = "FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id
            JOIN properties p ON p.id = o.property_id
            $joins
            WHERE p.owner_id = ? AND r.status IN ('confirmed', 'completed', 'cancelled')";
        $parameters = [$ownerId];
        if ($propertyId !== null) {
            $sql .= ' AND p.id = ?';
            $parameters[] = $propertyId;
        }
        if ($month !== null) {
            $sql .= ' AND r.start_datetime >= ? AND r.start_datetime < ?';
            $parameters[] = $month->format('Y-m-d H:i:s');
            $parameters[] = $month->modify('first day of next month')->format('Y-m-d H:i:s');
        }
        return [$sql, $parameters];
    }
}
