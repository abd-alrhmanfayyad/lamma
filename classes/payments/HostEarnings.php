<?php

require_once __DIR__ . '/PaymentLedger.php';
require_once __DIR__ . '/../reservations/ReservationProperty.php';

class HostEarnings
{
    public const PAGE_SIZE = 10;

    public function __construct(private PDO $pdo)
    {
    }

    public function totals(int $ownerId, ?int $propertyId = null, ?DateTimeImmutable $month = null): array
    {
        [$scope, $parameters] = $this->scope($ownerId, $propertyId, $month);
        $paid = PaymentLedger::paidSql('r.id');
        $simulated = PaymentLedger::originalsSql('r.id', true);
        $refunded = PaymentLedger::refundedSql('r.id');
        // Cancelled stays can still have cash to account for.
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(CASE WHEN bookings.status <> 'cancelled'
                        THEN bookings.total_price ELSE 0 END), 0) AS total,
                    COALESCE(SUM(bookings.paid - bookings.simulated), 0) AS received,
                    COALESCE(SUM(bookings.simulated), 0) AS simulated,
                    COALESCE(SUM(bookings.refunded), 0) AS refunded,
                    COALESCE(SUM(CASE WHEN bookings.status <> 'cancelled'
                        THEN GREATEST(bookings.total_price - bookings.paid, 0) ELSE 0 END), 0) AS remaining
            FROM (
                SELECT r.status, r.total_price, $paid AS paid, $simulated AS simulated, $refunded AS refunded
                $scope
            ) bookings");
        $stmt->execute($parameters);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function payments(int $ownerId, ?int $propertyId, ?DateTimeImmutable $month, int $page): array
    {
        [$identity, $snapshotJoin] = ReservationProperty::displaySql($this->pdo);
        [$scope, $parameters] = $this->scope($ownerId, $propertyId, $month,
            "$snapshotJoin
             JOIN payment_ledger pay ON pay.reservation_id = r.id
             LEFT JOIN users u ON u.id = r.user_id
             LEFT JOIN users recorder ON recorder.id = pay.recorded_by_host_id");
        $limit = self::PAGE_SIZE + 1;
        $offset = (min($page, intdiv(PHP_INT_MAX, self::PAGE_SIZE)) - 1) * self::PAGE_SIZE;
        $stmt = $this->pdo->prepare("SELECT r.id, r.status, r.payment_type, r.booking_source, $identity,
                   COALESCE(r.manual_guest_name, u.name) AS guest_name, pay.amount, pay.currency, pay.paid_at,
                   pay.payment_method, pay.transaction_id, pay.transfer_reference, pay.host_payment_notes,
                   pay.entry_type, pay.payment_id, pay.adjustment_id, pay.corrected_amount,
                   pay.recorded_by_host_id, recorder.name AS entry_recorder
            $scope ORDER BY pay.paid_at DESC, pay.adjustment_id DESC, pay.payment_id DESC LIMIT $limit OFFSET $offset");
        $stmt->execute($parameters);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function forReservation(int $ownerId, int $reservationId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pay.amount, pay.currency, pay.paid_at, pay.payment_method, pay.transaction_id,
                    pay.transfer_reference, pay.host_payment_notes, r.payment_type, pay.entry_type,
                    pay.payment_id, pay.adjustment_id, pay.corrected_amount, pay.recorded_by_host_id, recorder.name AS entry_recorder
             FROM payment_ledger pay
             JOIN reservations r ON r.id = pay.reservation_id
             JOIN booking_options o ON o.id = r.booking_option_id
             JOIN properties p ON p.id = o.property_id
             LEFT JOIN users recorder ON recorder.id = pay.recorded_by_host_id
             WHERE p.owner_id = ? AND r.id = ?
             ORDER BY pay.paid_at, pay.adjustment_id, pay.payment_id"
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
        // Group by arrival month, even if the payment came in earlier.
        if ($month !== null) {
            $sql .= ' AND r.start_datetime >= ? AND r.start_datetime < ?';
            $parameters[] = $month->format('Y-m-d H:i:s');
            $parameters[] = $month->modify('first day of next month')->format('Y-m-d H:i:s');
        }
        return [$sql, $parameters];
    }
}
