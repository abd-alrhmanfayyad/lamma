<?php

class AdminStats
{
    public function __construct(private PDO $pdo)
    {
    }

    public function totalReservations(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM reservations')->fetchColumn();
    }

    public function totalCustomers(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
    }

    public function revenue(): array
    {
        // The ledger view already stores refunds as negative amounts.
        $row = $this->pdo->query("SELECT COALESCE(SUM(amount), 0) AS total,
                COALESCE(SUM(CASE WHEN payment_method = 'mock' THEN amount ELSE 0 END), 0) AS simulated
            FROM payment_ledger
            WHERE currency = 'JOD'")->fetch(PDO::FETCH_ASSOC);
        return ['total' => (string) $row['total'], 'simulated' => (string) $row['simulated']];
    }

    // Revenue of the last six months, oldest first, like ['2026-12' => '80.500'].
    public function monthlyRevenue(DateTimeImmutable $today): array
    {
        $thisMonth = $today->modify('first day of this month');
        $statement = $this->pdo->prepare("SELECT DATE_FORMAT(paid_at, '%Y-%m') AS month, SUM(amount) AS total
            FROM payment_ledger
            WHERE currency = 'JOD' AND paid_at >= ? AND paid_at < ?
            GROUP BY month");
        $statement->execute([
            $thisMonth->modify('-5 months')->format('Y-m-d'),
            $thisMonth->modify('+1 month')->format('Y-m-d'),
        ]);
        $totals = $statement->fetchAll(PDO::FETCH_KEY_PAIR);
        $months = [];
        for ($ago = 5; $ago >= 0; $ago--) {
            $month = $thisMonth->modify("-$ago months")->format('Y-m');
            $months[$month] = $totals[$month] ?? '0.000';
        }
        return $months;
    }

    public function topProperties(int $limit = 5): array
    {
        $statement = $this->pdo->prepare("SELECT p.name_ar, p.name_en, COUNT(*) AS bookings
            FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id
            JOIN properties p ON p.id = o.property_id
            WHERE r.status IN ('confirmed', 'completed')
            GROUP BY p.id
            ORDER BY bookings DESC, p.id
            LIMIT ?");
        $statement->bindValue(1, $limit, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function occupancyRate(DateTimeImmutable $today): float
    {
        $properties = $this->activeProperties();
        if ($properties === 0) {
            return 0.0;
        }
        // Booked days / (bookable properties x days in the month) x 100.
        return round($this->bookedDays($today) / ($properties * (int) $today->format('t')) * 100, 1);
    }

    private function bookedDays(DateTimeImmutable $today): int
    {
        $statement = $this->pdo->prepare("SELECT COUNT(DISTINCT o.property_id, DATE(r.start_datetime))
            FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id
            JOIN properties p ON p.id = o.property_id
            WHERE r.status IN ('confirmed', 'completed')
                AND r.start_datetime >= ? AND r.start_datetime < ?
                AND p.approval_status = 'approved' AND p.is_active = 1");
        $statement->execute([
            $today->modify('first day of this month')->format('Y-m-d'),
            $today->modify('first day of next month')->format('Y-m-d'),
        ]);
        return (int) $statement->fetchColumn();
    }

    private function activeProperties(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM properties
            WHERE approval_status = 'approved' AND is_active = 1")->fetchColumn();
    }
}
