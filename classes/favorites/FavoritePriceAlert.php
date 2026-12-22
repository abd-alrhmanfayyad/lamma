<?php

require_once __DIR__ . '/../notifications/NotificationWriter.php';

class FavoritePriceAlert
{
    public function __construct(private PDO $pdo)
    {
    }

    // Called inside the publication transaction, before replacing the live rates.
    public function recordChanges(int $propertyId, array $existing, array $next): void
    {
        $clear = $this->pdo->prepare('DELETE FROM favorite_price_alerts WHERE property_id = ? AND booking_type = ?');
        $notify = $this->pdo->prepare(
            'INSERT INTO favorite_price_alerts (user_id, property_id, booking_type, old_price, new_price)
             SELECT user_id, property_id, ?, ?, ? FROM favorites WHERE property_id = ?'
        );
        foreach ($existing as $rate) {
            if (!$rate['is_active']) {
                continue;
            }
            $type = $rate['booking_type'];
            $old = $rate['price'];
            $price = $next[$type]['price'] ?? null;
            if ($price !== null && $price == $old) {
                continue;
            }
            // A higher price or a removed option also ends the previous offer.
            $clear->execute([$propertyId, $type]);
            if ($price !== null && $price < $old) {
                $notify->execute([$type, $old, $price, $propertyId]);
                (new NotificationWriter($this->pdo))->priceDrops($propertyId, $type);
            }
        }
    }

    public function forUser(int $userId): array
    {
        $sql = "SELECT a.property_id, a.id, a.booking_type, a.old_price, a.new_price
             FROM favorite_price_alerts a
             JOIN properties p ON p.id = a.property_id
             JOIN booking_options o ON o.property_id = a.property_id AND o.booking_type = a.booking_type
             WHERE a.user_id = ? AND p.approval_status = 'approved' AND p.is_active = 1
               AND o.is_active = 1 AND o.price = a.new_price AND a.old_price > a.new_price
             ORDER BY a.id DESC";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);
        } catch (PDOException $error) {
            // Keep navigation available before the alert migration.
            if ($error->getCode() === '42S02') {
                return [];
            }
            throw $error;
        }
    }

    public function dismiss(int $userId, int $alertId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM favorite_price_alerts WHERE user_id = ? AND id = ?');
        $stmt->execute([$userId, $alertId]);
    }
}
