<?php

require_once __DIR__ . '/Property.php';
require_once __DIR__ . '/ListingReview.php';

class HostProperty
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getAmenities(): array
    {
        $stmt = $this->pdo->query('SELECT id, name_ar, name_en FROM amenities ORDER BY id');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function hasListings(int $ownerId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM properties WHERE owner_id = ? LIMIT 1');
        $stmt->execute([$ownerId]);
        return (bool) $stmt->fetchColumn();
    }

    public function countByOwner(int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total, COUNT(CASE WHEN approval_status = 'pending' THEN 1 END) AS pending
             FROM properties WHERE owner_id = ?"
        );
        $stmt->execute([$ownerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getByOwner(int $ownerId, ?int $limit = null, ?string $status = null): array
    {
        $limitSql = $limit === null ? '' : " LIMIT $limit";
        $statusSql = $status === null ? '' : ' AND p.approval_status = ?';
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.capacity,
                    p.approval_status, p.rejection_reason, p.is_active, p.booking_window_days,
                    (SELECT image_path FROM property_images WHERE property_id = p.id
                     ORDER BY is_main DESC, id LIMIT 1) AS image_path,
                    c.name_ar AS category_ar, c.name_en AS category_en,
                    (SELECT MIN(price) FROM booking_options
                     WHERE property_id = p.id AND is_active = 1) AS price
             FROM properties p
             JOIN categories c ON c.id = p.category_id
             WHERE p.owner_id = ?$statusSql ORDER BY p.id DESC$limitSql"
        );
        $stmt->execute($status === null ? [$ownerId] : [$ownerId, $status]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function manualBookingPlaces(int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.name_ar, p.name_en FROM properties p
             WHERE p.owner_id = ? AND p.approval_status = 'approved' AND p.is_active = 1
               AND EXISTS (SELECT 1 FROM booking_options o WHERE o.property_id = p.id AND o.is_active = 1)
             ORDER BY p.id DESC"
        );
        $stmt->execute([$ownerId]);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'id');
    }

    public function findPending(int $id, int $ownerId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM properties WHERE id = ? AND owner_id = ? AND approval_status = 'pending'"
        );
        $stmt->execute([$id, $ownerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function updateBookingWindow(int $id, int $ownerId, int $days): bool
    {
        $stmt = $this->pdo->prepare('UPDATE properties SET booking_window_days = ? WHERE id = ? AND owner_id = ?');
        $stmt->execute([$days, $id, $ownerId]);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        // MySQL also reports zero changed rows when the value was already correct.
        $stmt = $this->pdo->prepare('SELECT 1 FROM properties WHERE id = ? AND owner_id = ? AND booking_window_days = ?');
        $stmt->execute([$id, $ownerId, $days]);
        return (bool) $stmt->fetchColumn();
    }

    public function getSelectedAmenities(int $propertyId): array
    {
        $stmt = $this->pdo->prepare('SELECT amenity_id FROM property_amenities WHERE property_id = ?');
        $stmt->execute([$propertyId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function save(
        int $ownerId, array $data, array $options, array $amenities, array $photos,
        ?int $propertyId = null, array $removePhotoIds = []
    ): ?string
    {
        $savedFiles = [];
        $removedPaths = [];
        $this->pdo->beginTransaction();
        try {
            $values = [
                $data['category_id'], $data['name_ar'], $data['name_en'], $data['description_ar'],
                $data['description_en'], $data['city_ar'], $data['city_en'], $data['address_ar'],
                $data['address_en'], $data['latitude'], $data['longitude'],
                $data['capacity'], $data['deposit_percentage'], $data['booking_window_days']
            ];
            $firstPhotoId = null;
            $newListing = $propertyId === null;
            $previousVersion = null;
            $listingReview = new ListingReview($this->pdo);
            if ($newListing) {
                // A host can lose permission to add listings, or be blocked, while the form is open.
                $permission = $this->pdo->prepare('SELECT can_list_properties AND blocked_at IS NULL FROM users
                    WHERE id = ? LOCK IN SHARE MODE');
                $permission->execute([$ownerId]);
                if (!$permission->fetchColumn()) {
                    $this->pdo->rollBack();
                    return 'listing_disabled';
                }
                $stmt = $this->pdo->prepare(
                    'INSERT INTO properties (category_id, name_ar, name_en, description_ar, description_en,
                     city_ar, city_en, address_ar, address_en, latitude, longitude, capacity, deposit_percentage,
                     booking_window_days, owner_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([...$values, $ownerId]);
                $propertyId = (int) $this->pdo->lastInsertId();
            } else {
                // Check the owner and status again under a lock before saving.
                $stmt = $this->pdo->prepare(
                    "SELECT id FROM properties WHERE id = ? AND owner_id = ? AND approval_status = 'pending' FOR UPDATE"
                );
                $stmt->execute([$propertyId, $ownerId]);
                if (!$stmt->fetchColumn()) {
                    $this->pdo->rollBack();
                    return 'cannot_edit';
                }
                $previousVersion = $listingReview->getDetails($propertyId)['version'] ?? null;

                $property = new Property($this->pdo);
                $existingPhotos = $property->getPhotos($propertyId);
                $keptPhotos = [];
                foreach ($existingPhotos as $photo) {
                    if (in_array((int) $photo['id'], $removePhotoIds, true)) {
                        $removedPaths[] = $photo['image_path'];
                    } else {
                        $keptPhotos[] = $photo;
                    }
                }
                if (count($keptPhotos) + count($photos) > max(6, count($existingPhotos))) {
                    $this->pdo->rollBack();
                    return 'too_many_photos';
                }
                $firstPhotoId = $keptPhotos[0]['id'] ?? null;

                $stmt = $this->pdo->prepare(
                    'UPDATE properties SET category_id = ?, name_ar = ?, name_en = ?, description_ar = ?,
                     description_en = ?, city_ar = ?, city_en = ?, address_ar = ?, address_en = ?,
                     latitude = ?, longitude = ?, capacity = ?, deposit_percentage = ?, booking_window_days = ? WHERE id = ?'
                );
                $stmt->execute([...$values, $propertyId]);

                $stmt = $this->pdo->prepare('DELETE FROM property_amenities WHERE property_id = ?');
                $stmt->execute([$propertyId]);

                $stmt = $this->pdo->prepare('DELETE FROM property_images WHERE id = ? AND property_id = ?');
                foreach ($removePhotoIds as $id) {
                    $stmt->execute([$id, $propertyId]);
                }
                $stmt = $this->pdo->prepare('UPDATE property_images SET is_main = (id = ?) WHERE property_id = ?');
                $stmt->execute([$firstPhotoId ?? 0, $propertyId]);

                // Keep option IDs so any existing references remain valid.
                $stmt = $this->pdo->prepare('UPDATE booking_options SET is_active = 0 WHERE property_id = ?');
                $stmt->execute([$propertyId]);
            }

            $stmt = $this->pdo->prepare(
                "INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE price = VALUES(price), check_in = VALUES(check_in),
                 check_out = VALUES(check_out), is_active = 1"
            );
            foreach ($options as $type => $option) {
                $stmt->execute([$propertyId, $type, $option['price'], $option['in'], $option['out']]);
            }

            $stmt = $this->pdo->prepare(
                'INSERT INTO property_amenities (property_id, amenity_id) VALUES (?, ?)'
            );
            foreach ($amenities as $amenityId) {
                $stmt->execute([$propertyId, $amenityId]);
            }

            $stmt = $this->pdo->prepare(
                'INSERT INTO property_images (property_id, image_path, is_main) VALUES (?, ?, ?)'
            );
            foreach ($photos as $index => $photo) {
                $path = 'uploads/' . bin2hex(random_bytes(16)) . '.' . $photo['extension'];
                $file = dirname(__DIR__, 2) . '/' . $path;
                if (!move_uploaded_file($photo['tmp'], $file)) {
                    throw new RuntimeException('Could not save the photo.');
                }
                $savedFiles[] = $file;
                $stmt->execute([$propertyId, $path, (int) ($firstPhotoId === null && $index === 0)]);
            }

            $writer = new NotificationWriter($this->pdo);
            if ($newListing) {
                $writer->forAdmins('listing_submitted', (string) $propertyId, $propertyId);
            } else {
                $version = $listingReview->getDetails($propertyId)['version'] ?? null;
                // Saving an unchanged form should not send another review request.
                if ($version !== null && $version !== $previousVersion) {
                    $writer->forAdmins('listing_resubmitted', "$propertyId:$version", $propertyId);
                }
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            // A database rollback does not remove files from disk.
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($savedFiles as $file) {
                unlink($file);
            }
            throw $error;
        }

        // Remove old uploads only after their database changes have committed.
        foreach ($removedPaths as $path) {
            if (!preg_match('~^uploads/[a-f0-9]{32}\.(jpg|png|webp)$~D', $path)) {
                continue;
            }
            $file = dirname(__DIR__, 2) . '/' . $path;
            if (is_file($file) && !@unlink($file)) {
                error_log('Could not remove an old listing photo: ' . $path);
            }
        }
        return null;
    }
}
