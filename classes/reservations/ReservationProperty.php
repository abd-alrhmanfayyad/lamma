<?php

class ReservationProperty
{
    // During deployment existing pages can still read bookings before the migration runs.
    private static function installed(PDO $pdo): bool
    {
        return (bool) $pdo->query(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = 'reservation_property_snapshots'"
        )->fetchColumn();
    }

    // A booking shows the name and city that were saved when it was made, even if the host changed them later.
    public static function displaySql(PDO $pdo): array
    {
        if (!self::installed($pdo)) {
            return ['p.name_ar, p.name_en, p.city_ar, p.city_en', ''];
        }
        // Fall back per booking while older rows are being backfilled.
        return [
            'COALESCE(s.name_ar, p.name_ar) AS name_ar, COALESCE(s.name_en, p.name_en) AS name_en,
             COALESCE(s.city_ar, p.city_ar) AS city_ar, COALESCE(s.city_en, p.city_en) AS city_en',
            'LEFT JOIN reservation_property_snapshots s ON s.reservation_id = r.id',
        ];
    }

    // Called under the property lock. Include discontinued options and all reservation states.
    public static function hasUnprotectedBookings(PDO $pdo, int $propertyId): bool
    {
        $scope = 'FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id';
        $where = 'WHERE o.property_id = ?';
        if (self::installed($pdo)) {
            $scope .= ' LEFT JOIN reservation_property_snapshots s ON s.reservation_id = r.id';
            $where .= ' AND s.reservation_id IS NULL';
        }
        $stmt = $pdo->prepare("SELECT 1 $scope $where LIMIT 1 FOR UPDATE");
        $stmt->execute([$propertyId]);
        return (bool) $stmt->fetchColumn();
    }
}
