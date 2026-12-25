<?php

class NotificationInbox
{
    public const GROUPS = [
        'bookings' => ['booking_confirmed', 'booking_received', 'booking_cancelled',
            'booking_guest_cancelled', 'booking_guest_moved'],
        'payments' => ['payment_recorded', 'payment_adjusted'],
        'properties' => ['listing_submitted', 'listing_resubmitted', 'listing_approved', 'listing_rejected',
            'edit_submitted', 'edit_revised', 'edit_approved', 'edit_rejected'],
        'reviews' => ['review_received'],
        'prices' => ['price_drop'],
    ];

    private const ADMIN_TYPES = "'listing_submitted', 'listing_resubmitted', 'edit_submitted', 'edit_revised'";

    public function __construct(private PDO $pdo, private int $userId, private bool $admin)
    {
    }

    public function status(): array
    {
        $scope = $this->scope();
        $stmt = $this->query(
            "SELECT COUNT(*) AS unread, COALESCE(MAX(n.id), 0) AS snapshot
             FROM notifications n WHERE $scope AND n.read_at IS NULL",
            [$this->userId]
        );
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return ['unread' => (int) $row['unread'], 'snapshot' => (string) $row['snapshot']];
    }

    public function page(string $state, string $group, int $before, int $size, string $locale): array
    {
        $args = [$this->userId];
        $scope = $this->scope();
        if ($state === 'unread') {
            $scope .= ' AND n.read_at IS NULL';
        }
        if ($before > 0) {
            $scope .= ' AND n.id < ?';
            $args[] = $before;
        }
        if (isset(self::GROUPS[$group])) {
            $types = self::GROUPS[$group];
            $scope .= ' AND n.type IN (' . implode(', ', array_fill(0, count($types), '?')) . ')';
            array_push($args, ...$types);
        }
        $limit = $size + 1;
        $name = $locale === 'ar' ? 'p.name_ar' : 'p.name_en';
        $rows = $this->query(
            "SELECT n.id, n.type, n.created_at, n.read_at, $name AS property_name,
                    p.id AS current_property, p.owner_id, p.approval_status, p.is_active,
                    r.id AS booking_id, r.user_id AS guest_id, e.id AS edit_id, e.owner_id AS edit_owner,
                    e.status AS edit_status, v.id AS review_id, v.stars,
                    a.booking_type, a.old_price, a.new_price
             FROM notifications n " . $this->references() . "
             WHERE $scope ORDER BY n.id DESC LIMIT $limit",
            $args
        )->fetchAll(PDO::FETCH_ASSOC);
        $next = null;
        if (count($rows) > $size) {
            array_pop($rows);
            $next = (string) $rows[array_key_last($rows)]['id'];
        }
        $items = [];
        foreach ($rows as $row) {
            $available = $this->destination($row, $locale) !== null;
            $items[] = ['id' => (string) $row['id'], 'type' => $row['type'], 'read' => $row['read_at'] !== null,
                'created' => str_replace(' ', 'T', $row['created_at']) . 'Z',
                'property' => $available ? $row['property_name'] : null, 'available' => $available,
                'stars' => $available && $row['stars'] ? (int) $row['stars'] : null,
                'price' => $available && $row['new_price'] !== null
                    ? ['option' => $row['booking_type'], 'old' => $row['old_price'], 'new' => $row['new_price']] : null];
        }
        return ['items' => $items, 'next' => $next];
    }

    public function setRead(int $id, bool $read): void
    {
        $scope = $this->scope();
        $value = $read ? 'COALESCE(n.read_at, UTC_TIMESTAMP(6))' : 'NULL';
        $this->query("UPDATE notifications n SET read_at = $value WHERE $scope AND n.id = ?", [$this->userId, $id]);
    }

    // Leave anything that arrived after the user saw the count unread.
    public function markAll(int $snapshot): void
    {
        $scope = $this->scope();
        $this->query(
            "UPDATE notifications n SET read_at = UTC_TIMESTAMP(6)
             WHERE $scope AND n.read_at IS NULL AND n.id <= ?",
            [$this->userId, $snapshot]
        );
    }

    public function open(int $id, string $locale): ?string
    {
        $scope = $this->scope();
        $row = $this->query(
            'SELECT n.type, p.id AS current_property, p.owner_id, p.approval_status, p.is_active,
                    r.id AS booking_id, r.user_id AS guest_id, e.id AS edit_id, e.owner_id AS edit_owner,
                    e.status AS edit_status, v.id AS review_id
             FROM notifications n ' . $this->references() . " WHERE $scope AND n.id = ?",
            [$this->userId, $id]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $this->setRead($id, true);
        return $this->destination($row, $locale);
    }

    private function scope(): string
    {
        // A price alert is only useful while that rate is still live.
        $scope = "n.user_id = ? AND (n.type <> 'price_drop' OR EXISTS (
            SELECT 1 FROM favorite_price_alerts a
            JOIN properties p ON p.id = a.property_id AND p.approval_status = 'approved' AND p.is_active = 1
            JOIN booking_options o ON o.property_id = a.property_id AND o.booking_type = a.booking_type
                AND o.is_active = 1 AND o.price = a.new_price
            WHERE a.id = n.favorite_alert_id AND a.user_id = n.user_id AND a.old_price > a.new_price
        ))";
        if (!$this->admin) {
            $scope .= ' AND n.type NOT IN (' . self::ADMIN_TYPES . ')';
        }
        return $scope;
    }

    private function references(): string
    {
        return "LEFT JOIN properties p ON p.id = n.property_id
                LEFT JOIN booking_options bo ON bo.property_id = p.id AND n.type IN (
                    'booking_confirmed', 'booking_received', 'booking_cancelled', 'booking_guest_cancelled',
                    'booking_guest_moved', 'payment_recorded', 'payment_adjusted')
                    AND bo.id = (SELECT src.booking_option_id FROM reservations src WHERE src.id = n.subject_id)
                LEFT JOIN reservations r ON r.id = n.subject_id AND r.booking_option_id = bo.id
                LEFT JOIN property_edit_requests e ON e.id = n.subject_id AND e.property_id = p.id
                    AND n.type IN ('edit_submitted', 'edit_revised', 'edit_approved', 'edit_rejected')
                LEFT JOIN property_reviews v ON v.id = n.subject_id AND v.property_id = p.id
                    AND n.type = 'review_received'
                LEFT JOIN favorite_price_alerts a ON a.id = n.favorite_alert_id AND a.user_id = n.user_id";
    }

    // Ownership and visibility can change between sending and opening a notification.
    private function destination(array $row, string $locale): ?string
    {
        $propertyId = (int) $row['current_property'];
        if (!$propertyId) {
            return null;
        }
        $owned = (int) $row['owner_id'] === $this->userId;
        $guest = (int) $row['guest_id'] === $this->userId;
        $bookingId = (int) $row['booking_id'];
        $editId = (int) $row['edit_id'];
        $reviewId = (int) $row['review_id'];
        $public = $row['approval_status'] === 'approved' && (bool) $row['is_active'];
        return match ($row['type']) {
            'booking_confirmed', 'booking_cancelled', 'payment_recorded', 'payment_adjusted' => $guest
                ? "payment.php?reservation=$bookingId&lang=$locale" : null,
            'booking_received', 'booking_guest_cancelled', 'booking_guest_moved' => $owned && $bookingId
                ? "host/reservations.php?reservation=$bookingId&lang=$locale" : null,
            'listing_submitted', 'listing_resubmitted' => $this->admin && $row['approval_status'] === 'pending'
                ? "admin/review-property.php?id=$propertyId&lang=$locale" : null,
            'listing_approved', 'listing_rejected' => $owned ? "host/my-properties.php?lang=$locale#property-$propertyId" : null,
            'edit_submitted', 'edit_revised' => $this->admin && $editId && (int) $row['edit_owner'] === (int) $row['owner_id']
                && $row['approval_status'] === 'approved' && $row['edit_status'] === 'pending'
                    ? "admin/review-edit.php?id=$editId&lang=$locale" : null,
            'edit_approved', 'edit_rejected' => $owned && (int) $row['edit_owner'] === $this->userId
                && $row['approval_status'] === 'approved'
                    ? "host/property-history.php?id=$propertyId&request=$editId&lang=$locale#changes" : null,
            'review_received' => $owned && $public && $reviewId
                ? "property.php?id=$propertyId&review=$reviewId&lang=$locale#review-$reviewId" : null,
            'price_drop' => $public ? "my-favorites.php?lang=$locale#stay-$propertyId" : null,
            default => null,
        };
    }

    private function query(string $sql, array $args): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }
}
