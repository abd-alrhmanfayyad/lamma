<?php

require_once __DIR__ . '/../PhoneNumber.php';
require_once __DIR__ . '/../properties/Property.php';
require_once __DIR__ . '/../property-edits/PropertyEditPublication.php';

class AdminProperty
{
    // What the admin lists show about a place.
    private const LISTED =
        'SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.approval_status, p.is_active,
                u.name AS owner_name, c.name_ar AS category_ar, c.name_en AS category_en,
                (SELECT MIN(price) FROM booking_options
                 WHERE property_id = p.id AND is_active = 1) AS price,
                (SELECT image_path FROM property_images WHERE property_id = p.id
                 ORDER BY is_main DESC, id LIMIT 1) AS image_path
         FROM properties p
         JOIN categories c ON c.id = p.category_id
         LEFT JOIN users u ON u.id = p.owner_id';

    public function __construct(private PDO $pdo)
    {
    }

    // The search is part of a place name, a city or a host name, or the exact place number, such as 12 or #12.
    public function getAll(string $search = ''): array
    {
        $where = '';
        $params = [];
        if ($search !== '') {
            $where = ' WHERE (' . Property::containsText('p.name_ar, p.name_en, p.city_ar, p.city_en, u.name') . ' OR p.id = ?)';
            // No place has the number 0.
            $number = preg_match('/^#?([0-9]+)$/D', PhoneNumber::englishDigits($search), $match) ? (int) $match[1] : 0;
            $params = [Property::searchText($search), $number];
        }
        $stmt = $this->pdo->prepare(self::LISTED . "$where ORDER BY p.id DESC");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // One place with the same details as the list.
    public function findListed(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::LISTED . ' WHERE p.id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM properties WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getOwners(): array
    {
        $stmt = $this->pdo->query('SELECT id, name, email FROM users
            WHERE can_list_properties = 1 AND blocked_at IS NULL ORDER BY name, id');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Returns null when the wanted value is saved, otherwise a language key.
    public function setActive(int $id, bool $active): ?string
    {
        // A blocked host cannot sign in to look after bookings, so their places stay inactive.
        $stmt = $this->pdo->prepare('UPDATE properties SET is_active = ? WHERE id = ? AND (? = 0 OR NOT EXISTS
            (SELECT 1 FROM users WHERE users.id = properties.owner_id AND users.blocked_at IS NOT NULL))');
        $stmt->execute([(int) $active, $id, (int) $active]);
        // Saving the same value again changes no row and is still a success.
        $place = $this->find($id);
        if (!$place) {
            return 'admin_property_not_saved';
        }
        return (bool) $place['is_active'] === $active ? null : 'admin_property_owner_blocked';
    }

    public function update(int $id, int $adminId, array $data, array $options, array $amenities): ?string
    {
        try {
            $this->pdo->beginTransaction();
            $place = $this->lock($id);
            if (!$place) {
                return 'cannot_edit';
            }
            // Changing the listing under a waiting host request would leave that request impossible to approve or reject.
            if ($this->hasPendingRequest($id)) {
                return 'admin_property_request_pending';
            }
            $error = $this->publish($place, $adminId, $data, $options, $amenities);
            if ($error !== null) {
                return $error;
            }
            $this->saveBookingWindow($id, $data['booking_window_days']);
            $this->pdo->commit();
            return null;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    // The same first lock as bookings.
    private function lock(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM properties WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function hasPendingRequest(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM property_edit_requests WHERE pending_property_id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    // This is the same code that publishes an approved host edit, so it checks bookings and sends price alerts.
    private function publish(array $place, int $adminId, array $data, array $options, array $amenities): ?string
    {
        // null means "always save this part". Equal photos means the photos stay as they are.
        $before = ['place' => $place, 'options' => null, 'amenities' => null, 'photos' => [], 'cover' => null];
        $next = ['place' => $data, 'options' => $options, 'amenities' => $amenities, 'photos' => [], 'cover' => null];
        return (new PropertyEditPublication($this->pdo))->apply((int) $place['id'], 0, $adminId, $before, $next);
    }

    private function saveBookingWindow(int $id, int $days): void
    {
        $stmt = $this->pdo->prepare('UPDATE properties SET booking_window_days = ? WHERE id = ?');
        $stmt->execute([$days, $id]);
    }
}
