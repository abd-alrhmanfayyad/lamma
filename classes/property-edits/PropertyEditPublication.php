<?php

require_once __DIR__ . '/PropertyEditPhotos.php';
require_once __DIR__ . '/../reservations/ReservationProperty.php';
require_once __DIR__ . '/../favorites/FavoritePriceAlert.php';

// Writes the new details of a property. The caller has already locked the property and opened the transaction:
// PropertyEditRequest for an approved edit of a host, and AdminProperty when an admin edits directly.
class PropertyEditPublication
{
    private array $created = [];
    private array $removed = [];

    public function __construct(private PDO $pdo)
    {
    }

    public function apply(int $propertyId, int $requestId, int $adminId, array $before, array $next): ?string
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException('Property publication requires a locked review.');
        }
        $place = $next['place'];
        $conflict = $this->checkBookings($propertyId, $before['place'], $place);
        if ($conflict !== null) {
            return $conflict;
        }

        $paths = $this->copyUploads($requestId, $adminId, $next['photos']);
        if ($paths === null) {
            return 'photos_unavailable';
        }
        // Do not overwrite live availability, activation, ownership or initial review fields.
        $stmt = $this->pdo->prepare(
            'UPDATE properties SET category_id = ?, name_ar = ?, name_en = ?, description_ar = ?,
             description_en = ?, city_ar = ?, city_en = ?, address_ar = ?, address_en = ?,
             latitude = ?, longitude = ?, capacity = ?, deposit_percentage = ? WHERE id = ?'
        );
        $stmt->execute([
            $place['category_id'], $place['name_ar'], $place['name_en'], $place['description_ar'],
            $place['description_en'], $place['city_ar'], $place['city_en'], $place['address_ar'],
            $place['address_en'], $place['latitude'], $place['longitude'],
            $place['capacity'], $place['deposit_percentage'], $propertyId,
        ]);

        if ($next['options'] !== $before['options']) {
            $this->saveOptions($propertyId, $next['options']);
        }
        if ($next['amenities'] !== $before['amenities']) {
            $this->pdo->prepare('DELETE FROM property_amenities WHERE property_id = ?')->execute([$propertyId]);
            $add = $this->pdo->prepare('INSERT INTO property_amenities (property_id, amenity_id) VALUES (?, ?)');
            foreach ($next['amenities'] as $id) {
                $add->execute([$propertyId, $id]);
            }
        }
        if ($next['photos'] !== $before['photos'] || $next['cover'] !== $before['cover']) {
            $this->saveImages($propertyId, $next, $paths);
        }
        return null;
    }

    private function checkBookings(int $id, array $before, array $next): ?string
    {
        $scope = 'FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id WHERE o.property_id = ?';
        // A smaller capacity still has to fit every upcoming stay and live hold.
        if ($next['capacity'] < $before['capacity']) {
            $now = Property::bookingClock()->format('Y-m-d H:i:s');
            $stmt = $this->pdo->prepare(
                "SELECT 1 $scope AND r.guests_count > ? AND r.end_datetime > ?
                 AND (r.status = 'confirmed' OR (r.status = 'pending' AND LEAST(r.start_datetime, r.expires_at) > ?))
                 LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$id, $next['capacity'], $now, $now]);
            if ($stmt->fetchColumn()) {
                return 'capacity_conflict';
            }
        }
        // A missing or partial migration must not allow a rename to rewrite a reservation.
        foreach (['name_ar', 'name_en', 'city_ar', 'city_en', 'address_ar', 'address_en'] as $field) {
            if ($next[$field] !== $before[$field]) {
                return ReservationProperty::hasUnprotectedBookings($this->pdo, $id) ? 'history_not_ready' : null;
            }
        }
        return null;
    }

    private function saveOptions(int $propertyId, array $options): void
    {
        // Existing reservations keep the same option IDs, even if a type is discontinued.
        $stmt = $this->pdo->prepare('SELECT id, booking_type, price, is_active FROM booking_options WHERE property_id = ? FOR UPDATE');
        $stmt->execute([$propertyId]);
        $existing = $stmt->fetchAll(PDO::FETCH_ASSOC);
        (new FavoritePriceAlert($this->pdo))->recordChanges($propertyId, $existing, $options);
        $disable = $this->pdo->prepare('UPDATE booking_options SET is_active = 0 WHERE id = ?');
        $update = $this->pdo->prepare('UPDATE booking_options SET price = ?, check_in = ?, check_out = ?, is_active = 1 WHERE id = ?');
        foreach ($existing as $row) {
            $type = $row['booking_type'];
            if (!isset($options[$type])) {
                $disable->execute([$row['id']]);
                continue;
            }
            $rate = $options[$type];
            $update->execute([$rate['price'], $rate['in'], $rate['out'], $row['id']]);
            unset($options[$type]);
        }
        $insert = $this->pdo->prepare(
            'INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out, is_active)
             VALUES (?, ?, ?, ?, ?, 1)'
        );
        foreach ($options as $type => $rate) {
            $insert->execute([$propertyId, $type, $rate['price'], $rate['in'], $rate['out']]);
        }
    }

    private function copyUploads(int $requestId, int $adminId, array $photos): ?array
    {
        $paths = [];
        $store = null;
        foreach ($photos as $photo) {
            if ($photo['kind'] !== 'upload') {
                continue;
            }
            $store ??= PropertyEditPhotos::forProject($this->pdo);
            $id = $photo['id'];
            $stmt = $this->pdo->prepare(
                'SELECT id FROM property_edit_uploads WHERE id = ? AND request_id = ? AND expires_at IS NULL FOR UPDATE'
            );
            $stmt->execute([$id, $requestId]);
            $file = $stmt->fetchColumn() ? $store->findForUser($id, $adminId) : null;
            // Verify the private copy before making it public.
            if (!$file || filesize($file['path']) !== $file['size']
                || (@getimagesize($file['path'])['mime'] ?? null) !== $file['mime']) {
                return null;
            }
            $extension = match ($file['mime']) {
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            };
            $path = 'uploads/' . bin2hex(random_bytes(16)) . '.' . $extension;
            $target = @fopen(dirname(__DIR__, 2) . '/' . $path, 'xb');
            if (!$target) {
                throw new RuntimeException('Cannot publish the proposed photo.');
            }
            $this->created[] = $path;
            try {
                $source = @fopen($file['path'], 'rb');
                if (!$source) {
                    return null;
                }
                try {
                    if (stream_copy_to_stream($source, $target) !== $file['size'] || !fflush($target)) {
                        throw new RuntimeException('Incomplete photo transfer.');
                    }
                } finally {
                    fclose($source);
                }
            } finally {
                fclose($target);
            }
            $paths[$id] = $path;
        }
        return $paths;
    }

    private function saveImages(int $propertyId, array $next, array $paths): void
    {
        $existing = (new Property($this->pdo))->getPhotos($propertyId);
        $remove = $this->pdo->prepare('DELETE FROM property_images WHERE id = ? AND property_id = ?');
        foreach ($existing as $photo) {
            $ref = ['kind' => 'existing', 'id' => (int) $photo['id']];
            if (!in_array($ref, $next['photos'], true)) {
                $remove->execute([$photo['id'], $propertyId]);
                $this->removed[] = $photo['image_path'];
            }
        }
        $this->pdo->prepare('UPDATE property_images SET is_main = 0 WHERE property_id = ?')->execute([$propertyId]);
        $add = $this->pdo->prepare('INSERT INTO property_images (property_id, image_path, is_main) VALUES (?, ?, ?)');
        foreach ($paths as $id => $path) {
            $cover = $next['cover'] === ['kind' => 'upload', 'id' => $id];
            $add->execute([$propertyId, $path, (int) $cover]);
        }
        if (($next['cover']['kind'] ?? '') === 'existing') {
            $this->pdo->prepare('UPDATE property_images SET is_main = 1 WHERE property_id = ? AND id = ?')
                ->execute([$propertyId, $next['cover']['id']]);
        }
    }

    public function finish(bool $committed): void
    {
        // The database cannot roll back files. Never remove a shared image or a bundled asset.
        foreach ($committed ? $this->removed : $this->created as $path) {
            if (!preg_match('~^uploads/[a-f0-9]{32}\.(jpg|png|webp)$~D', $path)) {
                continue;
            }
            try {
                $stmt = $this->pdo->prepare('SELECT 1 FROM property_images WHERE image_path = ? LIMIT 1');
                $stmt->execute([$path]);
                $file = dirname(__DIR__, 2) . '/' . $path;
                if (!$stmt->fetchColumn() && is_file($file) && !@unlink($file)) {
                    error_log('Could not remove a property edit photo.');
                }
            } catch (Throwable $error) {
                error_log($error->getMessage());
            }
        }
    }
}
