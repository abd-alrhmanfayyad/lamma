<?php

require_once __DIR__ . '/Property.php';
require_once __DIR__ . '/../notifications/NotificationWriter.php';

class ListingReview
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getPending(): array
    {
        $stmt = $this->pdo->query(
            "SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en,
                    c.name_ar AS category_ar, c.name_en AS category_en,
                    u.name AS owner_name, i.image_path
             FROM properties p
             JOIN categories c ON c.id = p.category_id
             LEFT JOIN users u ON u.id = p.owner_id
             LEFT JOIN property_images i ON i.property_id = p.id AND i.is_main = 1
             WHERE p.approval_status = 'pending'
             ORDER BY p.id ASC"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDetails(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.*, c.name_ar AS category_ar, c.name_en AS category_en, u.name AS owner_name
             FROM properties p
             JOIN categories c ON c.id = p.category_id
             LEFT JOIN users u ON u.id = p.owner_id
             WHERE p.id = ? AND p.approval_status = 'pending'"
        );
        $stmt->execute([$id]);
        $place = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$place) {
            return null;
        }

        $property = new Property($this->pdo);
        $options = $property->getOptions($id);
        $photos = $property->getPhotos($id);
        $amenities = $property->getAmenities($id);

        $details = ['place' => $place, 'options' => $options, 'photos' => $photos, 'amenities' => $amenities];
        // Check that the admin is deciding on the same details they saw.
        $details['version'] = hash('sha256', serialize($details));
        return $details;
    }

    public function decide(int $id, int $adminId, string $decision, string $reason, string $version): ?string
    {
        if ($decision !== 'approved' && $decision !== 'rejected') {
            return 'invalid_decision';
        }
        // The owner sees this reason alongside the rejected listing.
        if ($decision === 'rejected' && ($reason === '' || mb_strlen($reason, 'UTF-8') > 500)) {
            return 'invalid_reason';
        }

        $this->pdo->beginTransaction();
        try {
            // Use the same property lock as the host edit form.
            $stmt = $this->pdo->prepare(
                "SELECT id FROM properties WHERE id = ? AND approval_status = 'pending' FOR UPDATE"
            );
            $stmt->execute([$id]);
            $pending = $stmt->fetchColumn();
            // Check the role again in case access changed while the review was open.
            $role = $this->pdo->prepare('SELECT role FROM users WHERE id = ? LOCK IN SHARE MODE');
            $role->execute([$adminId]);
            if ($role->fetchColumn() !== 'admin') {
                $this->pdo->rollBack();
                return 'admin_only';
            }
            if (!$pending) {
                $this->pdo->rollBack();
                return 'review_closed';
            }

            $details = $this->getDetails($id);
            if (!$details || !hash_equals($details['version'], $version)) {
                $this->pdo->rollBack();
                return 'review_changed';
            }

            $stmt = $this->pdo->prepare(
                "UPDATE properties SET approval_status = ?, rejection_reason = ?
                 WHERE id = ? AND approval_status = 'pending'"
            );
            $stmt->execute([$decision, $decision === 'rejected' ? $reason : null, $id]);
            $place = $details['place'];
            (new NotificationWriter($this->pdo))->add(
                'listing_' . $decision, (string) $id, $id, null, (int) $place['owner_id']
            );
            $this->pdo->commit();
            return null;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
