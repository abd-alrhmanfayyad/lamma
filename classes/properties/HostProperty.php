<?php

require_once __DIR__ . '/Property.php';
require_once __DIR__ . '/ListingReview.php';
require_once __DIR__ . '/UploadedPhoto.php';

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
        [$photo, $price] = [Property::COVER_PHOTO_SQL, Property::LOWEST_PRICE_SQL];
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.capacity,
                    p.approval_status, p.rejection_reason, p.is_active, p.booking_window_days,
                    c.name_ar AS category_ar, c.name_en AS category_en, $photo AS image_path, $price AS price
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

    // Adds a new listing, or changes one that still waits for review.
    // Returns null when it is saved, otherwise the language key of the problem.
    public function save(
        int $ownerId, array $data, array $options, array $amenities, array $photos,
        ?int $propertyId = null, array $removePhotoIds = []
    ): ?string
    {
        $newListing = $propertyId === null;
        $savedPaths = [];
        $removedPaths = [];
        $oldVersion = null;
        $this->pdo->beginTransaction();
        try {
            $problem = $newListing ? $this->checkPermission($ownerId)
                : $this->checkPending($propertyId, $ownerId, $removePhotoIds, count($photos));
            if ($problem !== null) {
                $this->pdo->rollBack();
                return $problem;
            }
            $values = [
                $data['category_id'], $data['name_ar'], $data['name_en'], $data['description_ar'],
                $data['description_en'], $data['city_ar'], $data['city_en'], $data['address_ar'],
                $data['address_en'], $data['latitude'], $data['longitude'],
                $data['capacity'], $data['deposit_percentage'], $data['booking_window_days']
            ];
            if ($newListing) {
                $propertyId = $this->insertPlace($ownerId, $values);
            } else {
                $oldVersion = $this->version($propertyId);
                $this->updatePlace($propertyId, $values);
                $removedPaths = $this->removePhotos($propertyId, $removePhotoIds);
            }
            $this->saveChoices($propertyId, $options, $amenities);
            $this->savePhotos($propertyId, $photos, $savedPaths);
            $this->notifyAdmins($propertyId, $newListing, $oldVersion);
            $this->pdo->commit();
        } catch (Throwable $error) {
            // A database rollback does not remove files from disk.
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($savedPaths as $path) {
                UploadedPhoto::remove($path);
            }
            throw $error;
        }

        // Remove old uploads only after their database changes have committed.
        foreach ($removedPaths as $path) {
            UploadedPhoto::remove($path);
        }
        return null;
    }

    // A host can lose permission to add listings, or be blocked, while the form is open.
    private function checkPermission(int $ownerId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT can_list_properties AND blocked_at IS NULL FROM users
            WHERE id = ? LOCK IN SHARE MODE');
        $stmt->execute([$ownerId]);
        return $stmt->fetchColumn() ? null : 'listing_disabled';
    }

    // Check the owner and status again under a lock before saving, and count the photos.
    private function checkPending(int $propertyId, int $ownerId, array $removePhotoIds, int $newPhotos): ?string
    {
        $stmt = $this->pdo->prepare(
            "SELECT id FROM properties WHERE id = ? AND owner_id = ? AND approval_status = 'pending' FOR UPDATE"
        );
        $stmt->execute([$propertyId, $ownerId]);
        if (!$stmt->fetchColumn()) {
            return 'cannot_edit';
        }
        $photoIds = array_column((new Property($this->pdo))->getPhotos($propertyId), 'id');
        $kept = array_diff($photoIds, $removePhotoIds);
        return count($kept) + $newPhotos > UploadedPhoto::limit(count($photoIds)) ? 'too_many_photos' : null;
    }

    private function insertPlace(int $ownerId, array $values): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO properties (category_id, name_ar, name_en, description_ar, description_en,
             city_ar, city_en, address_ar, address_en, latitude, longitude, capacity, deposit_percentage,
             booking_window_days, owner_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([...$values, $ownerId]);
        return (int) $this->pdo->lastInsertId();
    }

    // Also clears the old amenities and booking options. saveChoices() writes the new ones.
    private function updatePlace(int $propertyId, array $values): void
    {
        $this->pdo->prepare(
            'UPDATE properties SET category_id = ?, name_ar = ?, name_en = ?, description_ar = ?,
             description_en = ?, city_ar = ?, city_en = ?, address_ar = ?, address_en = ?,
             latitude = ?, longitude = ?, capacity = ?, deposit_percentage = ?, booking_window_days = ? WHERE id = ?'
        )->execute([...$values, $propertyId]);
        $this->pdo->prepare('DELETE FROM property_amenities WHERE property_id = ?')->execute([$propertyId]);
        // Keep option IDs so any existing references remain valid.
        $this->pdo->prepare('UPDATE booking_options SET is_active = 0 WHERE property_id = ?')->execute([$propertyId]);
    }

    // Returns the paths of the removed photos. The first photo that stays becomes the cover.
    private function removePhotos(int $propertyId, array $removePhotoIds): array
    {
        $property = new Property($this->pdo);
        $before = array_column($property->getPhotos($propertyId), 'image_path', 'id');
        $stmt = $this->pdo->prepare('DELETE FROM property_images WHERE id = ? AND property_id = ?');
        foreach ($removePhotoIds as $id) {
            $stmt->execute([$id, $propertyId]);
        }
        $kept = array_column($property->getPhotos($propertyId), 'image_path', 'id');
        $this->pdo->prepare('UPDATE property_images SET is_main = (id = ?) WHERE property_id = ?')
            ->execute([array_key_first($kept) ?? 0, $propertyId]);
        return array_diff_key($before, $kept);
    }

    private function saveChoices(int $propertyId, array $options, array $amenities): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE price = VALUES(price), check_in = VALUES(check_in),
             check_out = VALUES(check_out), is_active = 1"
        );
        foreach ($options as $type => $option) {
            $stmt->execute([$propertyId, $type, $option['price'], $option['in'], $option['out']]);
        }
        $stmt = $this->pdo->prepare('INSERT INTO property_amenities (property_id, amenity_id) VALUES (?, ?)');
        foreach ($amenities as $amenityId) {
            $stmt->execute([$propertyId, $amenityId]);
        }
    }

    // Adds each path to $savedPaths at once, so save() can remove the files if a later step fails.
    private function savePhotos(int $propertyId, array $photos, array &$savedPaths): void
    {
        $hasCover = (bool) (new Property($this->pdo))->getPhotos($propertyId);
        $stmt = $this->pdo->prepare('INSERT INTO property_images (property_id, image_path, is_main) VALUES (?, ?, ?)');
        foreach ($photos as $photo) {
            $path = 'uploads/' . UploadedPhoto::newName($photo['mime']);
            if (!move_uploaded_file($photo['tmp'], dirname(__DIR__, 2) . '/' . $path)) {
                throw new RuntimeException('Could not save the photo.');
            }
            $savedPaths[] = $path;
            $stmt->execute([$propertyId, $path, (int) !$hasCover]);
            $hasCover = true;
        }
    }

    private function notifyAdmins(int $propertyId, bool $newListing, ?string $oldVersion): void
    {
        $writer = new NotificationWriter($this->pdo);
        if ($newListing) {
            $writer->forAdmins('listing_submitted', (string) $propertyId, $propertyId);
            return;
        }
        $version = $this->version($propertyId);
        // Saving an unchanged form should not send another review request.
        if ($version !== null && $version !== $oldVersion) {
            $writer->forAdmins('listing_resubmitted', "$propertyId:$version", $propertyId);
        }
    }

    private function version(int $propertyId): ?string
    {
        return (new ListingReview($this->pdo))->getDetails($propertyId)['version'] ?? null;
    }
}
