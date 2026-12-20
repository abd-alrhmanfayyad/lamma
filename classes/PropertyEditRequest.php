<?php

require_once __DIR__ . '/Property.php';
require_once __DIR__ . '/PropertyEditSnapshot.php';
require_once __DIR__ . '/PropertyEditPublication.php';
require_once __DIR__ . '/NotificationWriter.php';

class PropertyEditRequest
{
    public function __construct(private PDO $pdo)
    {
    }

    // Keep existing owner pages usable until the edit migration has been installed.
    public function isReady(): bool
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME IN ('property_edit_requests', 'property_edit_revisions',
                                'property_edit_decisions', 'property_edit_uploads')"
        )->fetchColumn() === 4;
    }

    public function latestForOwner(int $ownerId): array
    {
        $rows = $this->query(
            'SELECT r.property_id, r.id, r.status, r.current_version, d.reason
             FROM property_edit_requests r
             JOIN properties p ON p.id = r.property_id AND p.owner_id = r.owner_id
             LEFT JOIN property_edit_decisions d ON d.request_id = r.id
             WHERE r.owner_id = ? AND r.id = (
                SELECT MAX(t.id) FROM property_edit_requests t
                WHERE t.property_id = r.property_id AND t.owner_id = r.owner_id
             )',
            [$ownerId]
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, null, 'property_id');
    }

    public function getPublishedForOwner(int $propertyId, int $ownerId): ?array
    {
        return $this->transaction(function () use ($propertyId, $ownerId) {
            $place = $this->lockProperty($propertyId);
            return $this->isOwned($place, $ownerId) ? $this->publishedSnapshot($place) : null;
        });
    }

    public function getHistoryForOwner(int $propertyId, int $ownerId): array
    {
        return $this->query(
            'SELECT r.id, r.property_id, r.status, r.current_version, r.created_at, r.updated_at,
                    d.version AS decision_version, d.decision, d.reason, d.created_at AS decided_at
             FROM property_edit_requests r
             JOIN properties p ON p.id = r.property_id AND p.owner_id = r.owner_id
             LEFT JOIN property_edit_decisions d ON d.request_id = r.id
             WHERE r.property_id = ? AND r.owner_id = ? ORDER BY r.id DESC',
            [$propertyId, $ownerId]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPendingForAdmin(int $adminId): array
    {
        return $this->query(
            "SELECT r.id, r.property_id, r.owner_id, r.current_version, r.created_at, r.updated_at,
                    p.name_ar, p.name_en, owner.name AS owner_name,
                    (SELECT image_path FROM property_images WHERE property_id = p.id
                     ORDER BY is_main DESC, id LIMIT 1) AS image_path
             FROM property_edit_requests r
             JOIN properties p ON p.id = r.property_id AND p.owner_id = r.owner_id
             JOIN users owner ON owner.id = r.owner_id
             JOIN users reviewer ON reviewer.id = ? AND reviewer.role = 'admin'
             WHERE r.status = 'pending' ORDER BY r.id",
            [$adminId]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getForOwner(int $requestId, int $ownerId, ?int $version = null): ?array
    {
        return $this->details($requestId, $ownerId, $version, false);
    }

    public function getForAdmin(int $requestId, int $adminId, ?int $version = null): ?array
    {
        return $this->details($requestId, $adminId, $version, true);
    }

    public function submit(int $propertyId, int $ownerId, array $proposal, ?string $expectedBase = null): array|string
    {
        return $this->transaction(function () use ($propertyId, $ownerId, $proposal, $expectedBase) {
            $place = $this->lockProperty($propertyId);
            if (!$this->isOwned($place, $ownerId)) {
                return 'cannot_edit';
            }
            $pending = $this->query(
                'SELECT id FROM property_edit_requests WHERE pending_property_id = ? FOR UPDATE',
                [$propertyId]
            )->fetchColumn();
            if ($pending !== false) {
                return 'already_pending';
            }

            $published = $this->publishedSnapshot($place);
            if ($expectedBase !== null && !hash_equals(PropertyEditSnapshot::fingerprint($published), $expectedBase)) {
                return 'review_changed';
            }
            $snapshot = $this->validate($proposal, $published, $propertyId, $ownerId, null);
            if (is_string($snapshot)) {
                return $snapshot;
            }
            if (PropertyEditSnapshot::matches($snapshot, $published)) {
                return 'no_changes';
            }
            $this->query(
                'INSERT INTO property_edit_requests (property_id, owner_id, base_snapshot) VALUES (?, ?, ?)',
                [$propertyId, $ownerId, $this->encode($published)]
            );
            $requestId = (int) $this->pdo->lastInsertId();
            $this->insertRevision($requestId, 1, $snapshot);
            $this->applyUploads($requestId, $this->uploadIds($snapshot));
            (new NotificationWriter($this->pdo))->forAdmins('edit_submitted', (string) $requestId, $propertyId, $requestId);
            return ['request_id' => $requestId, 'version' => 1];
        });
    }

    public function saveRevision(
        int $propertyId, int $requestId, int $ownerId, int $expectedVersion, array $proposal, ?string $expectedBase = null
    ): array|string {
        return $this->transaction(function () use ($propertyId, $requestId, $ownerId, $expectedVersion, $proposal, $expectedBase) {
            $place = $this->lockProperty($propertyId);
            if (!$this->isOwned($place, $ownerId)) {
                return 'cannot_edit';
            }
            $request = $this->lockRequest($propertyId, $requestId, $ownerId, $expectedVersion);
            if (is_string($request)) {
                return $request;
            }
            $published = $this->publishedSnapshot($place);
            if ($expectedBase !== null && !hash_equals(PropertyEditSnapshot::fingerprint($published), $expectedBase)) {
                return 'review_changed';
            }
            $snapshot = $this->validate($proposal, $published, $propertyId, $ownerId, $requestId);
            if (is_string($snapshot)) {
                return $snapshot;
            }
            $previous = $this->query(
                'SELECT snapshot FROM property_edit_revisions WHERE request_id = ? AND version = ?',
                [$requestId, $expectedVersion]
            )->fetchColumn();
            if ($previous === false) {
                throw new LogicException('The current property edit revision is missing.');
            }
            if (PropertyEditSnapshot::matches($snapshot, $published)
                || PropertyEditSnapshot::matches($snapshot, json_decode($previous, true, 512, JSON_THROW_ON_ERROR))) {
                return 'no_changes';
            }

            $version = $expectedVersion + 1;
            $this->insertRevision($requestId, $version, $snapshot);
            $this->applyUploads($requestId, $this->uploadIds($snapshot));
            $this->query(
                'UPDATE property_edit_requests SET current_version = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [$version, $requestId]
            );
            (new NotificationWriter($this->pdo))->forAdmins('edit_revised', "$requestId:$version", $propertyId, $requestId);
            return ['request_id' => $requestId, 'version' => $version];
        });
    }

    public function withdraw(int $propertyId, int $requestId, int $ownerId, int $expectedVersion): ?string
    {
        return $this->transaction(function () use ($propertyId, $requestId, $ownerId, $expectedVersion) {
            if (!$this->isOwned($this->lockProperty($propertyId), $ownerId)) {
                return 'cannot_edit';
            }
            $request = $this->lockRequest($propertyId, $requestId, $ownerId, $expectedVersion);
            if (is_string($request)) {
                return $request;
            }
            $this->closeRequest($requestId, $expectedVersion, 'withdrawn', $ownerId, null);
            return null;
        });
    }

    public function reject(int $propertyId, int $requestId, int $adminId, int $expectedVersion, string $reason): ?string
    {
        $reason = trim($reason);
        if (!mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason, 'UTF-8') > 500
            || !preg_match('/[^\s\p{Z}]/u', $reason)) {
            return 'invalid_reason';
        }

        return $this->decide($propertyId, $requestId, $adminId, $expectedVersion, $reason);
    }

    public function approve(int $propertyId, int $requestId, int $adminId, int $expectedVersion): ?string
    {
        return $this->decide($propertyId, $requestId, $adminId, $expectedVersion, null);
    }

    private function decide(int $propertyId, int $requestId, int $adminId, int $expectedVersion, ?string $reason): ?string
    {
        $publication = $reason === null ? new PropertyEditPublication($this->pdo) : null;
        $decide = function () use ($propertyId, $requestId, $adminId, $expectedVersion, $reason, $publication) {
            $place = $this->lockProperty($propertyId);
            $role = $this->query('SELECT role FROM users WHERE id = ? LOCK IN SHARE MODE', [$adminId])->fetchColumn();
            if ($role !== 'admin') {
                return 'admin_only';
            }
            if ($place === null || $place['approval_status'] !== 'approved' || $place['owner_id'] === null) {
                return 'review_closed';
            }
            $request = $this->lockRequest($propertyId, $requestId, (int) $place['owner_id'], $expectedVersion);
            if (is_string($request)) {
                return $request;
            }
            $details = $this->getForAdmin($requestId, $adminId, $expectedVersion);
            $published = $this->publishedSnapshot($place);
            if (!$details || !PropertyEditSnapshot::matches($details['base_snapshot'], $published)) {
                return 'review_changed';
            }
            if ($publication) {
                $next = $this->validate($details['snapshot'], $published, $propertyId, (int) $place['owner_id'], $requestId);
                if (is_string($next)) {
                    return $next === 'invalid_photos' ? 'photos_unavailable' : 'invalid_proposal';
                }
                $error = $publication->apply($propertyId, $requestId, $adminId, $published, $next);
                if ($error !== null) {
                    return $error;
                }
            }
            $decision = $publication ? 'approved' : 'rejected';
            $this->closeRequest($requestId, $expectedVersion, $decision, $adminId, $reason);
            (new NotificationWriter($this->pdo))->add(
                'edit_' . $decision, (string) $requestId, $propertyId, $requestId, (int) $place['owner_id']
            );
            return null;
        };

        $committed = false;
        try {
            $error = $this->transaction($decide);
            $committed = $error === null;
            return $error;
        } finally {
            $publication?->finish($committed);
        }
    }

    private function details(int $requestId, int $actorId, ?int $version, bool $admin): ?array
    {
        $access = $admin ? "AND actor.role = 'admin'" : 'AND r.owner_id = actor.id';
        $details = $this->query(
            "SELECT r.id, r.property_id, r.owner_id, r.status, r.current_version, r.created_at, r.updated_at,
                    owner.name AS owner_name, r.base_snapshot, v.version, v.snapshot, v.created_at AS revised_at,
                    d.decision, d.version AS decision_version, d.reason, d.actor_id AS decided_by,
                    d.created_at AS decided_at
             FROM property_edit_requests r
             JOIN properties p ON p.id = r.property_id AND p.owner_id = r.owner_id
             JOIN property_edit_revisions v ON v.request_id = r.id AND v.version = COALESCE(?, r.current_version)
             JOIN users owner ON owner.id = r.owner_id
             JOIN users actor ON actor.id = ? $access
             LEFT JOIN property_edit_decisions d ON d.request_id = r.id
             WHERE r.id = ?",
            [$version, $actorId, $requestId]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$details) {
            return null;
        }
        foreach (['base_snapshot', 'snapshot'] as $key) {
            $details[$key] = json_decode($details[$key], true, 512, JSON_THROW_ON_ERROR);
        }
        return $details;
    }

    private function lockProperty(int $propertyId): ?array
    {
        // Use the same first lock as bookings and the calendar actions.
        return $this->query(
            'SELECT id, owner_id, approval_status, category_id, name_ar, name_en, description_ar,
                    description_en, city_ar, city_en, address_ar, address_en, capacity, deposit_percentage
             FROM properties WHERE id = ? FOR UPDATE',
            [$propertyId]
        )->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function isOwned(?array $place, int $ownerId): bool
    {
        return $place !== null && $ownerId > 0 && (int) $place['owner_id'] === $ownerId
            && $place['approval_status'] === 'approved';
    }

    private function lockRequest(int $propertyId, int $requestId, int $ownerId, int $expectedVersion): ?string
    {
        $request = $this->query(
            'SELECT status, current_version FROM property_edit_requests
             WHERE id = ? AND property_id = ? AND owner_id = ? FOR UPDATE',
            [$requestId, $propertyId, $ownerId]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$request || $request['status'] !== 'pending') {
            return 'review_closed';
        }
        return (int) $request['current_version'] === $expectedVersion ? null : 'review_changed';
    }

    private function publishedSnapshot(array $place): array
    {
        $propertyId = (int) $place['id'];
        unset($place['id'], $place['owner_id'], $place['approval_status']);
        $place['category_id'] = (int) $place['category_id'];
        $place['capacity'] = (int) $place['capacity'];
        $place['deposit_percentage'] = (string) $place['deposit_percentage'];

        $property = new Property($this->pdo);
        $options = [];
        foreach ($property->getOptions($propertyId) as $option) {
            $options[$option['booking_type']] = [
                'price' => (string) $option['price'], 'in' => $option['check_in'], 'out' => $option['check_out'],
            ];
        }
        $photos = [];
        foreach ($property->getPhotos($propertyId) as $photo) {
            $photos[] = ['kind' => 'existing', 'id' => (int) $photo['id']];
        }

        return [
            'place' => $place,
            'options' => $options,
            'amenities' => array_map('intval', array_column($property->getAmenities($propertyId), 'id')),
            'photos' => $photos,
            'cover' => $photos[0] ?? null,
        ];
    }

    private function validate(array $proposal, array $published, int $propertyId, int $ownerId, ?int $requestId): array|string
    {
        $snapshot = PropertyEditSnapshot::normalize($proposal);
        if (is_string($snapshot)) {
            return $snapshot;
        }
        if (!$this->query('SELECT id FROM categories WHERE id = ?', [$snapshot['place']['category_id']])->fetchColumn()) {
            return 'invalid_category';
        }
        $amenities = $snapshot['amenities'];
        if ($amenities) {
            $markers = $this->markers($amenities);
            $count = $this->query("SELECT COUNT(*) FROM amenities WHERE id IN ($markers)", $amenities)->fetchColumn();
            if ((int) $count !== count($amenities)) {
                return 'invalid_amenities';
            }
        }

        if (count($snapshot['photos']) > max(6, count($published['photos']))) {
            return 'invalid_photos';
        }
        foreach ($snapshot['photos'] as $photo) {
            if ($photo['kind'] === 'existing' && !in_array($photo, $published['photos'], true)) {
                return 'invalid_photos';
            }
        }
        $uploads = $this->uploadIds($snapshot);
        if ($uploads) {
            $markers = $this->markers($uploads);
            $available = $this->query(
                "SELECT id FROM property_edit_uploads WHERE property_id = ? AND owner_id = ? AND id IN ($markers)
                 AND ((request_id IS NULL AND expires_at > CURRENT_TIMESTAMP)
                   OR (request_id = ? AND expires_at IS NULL)) ORDER BY id FOR UPDATE",
                [$propertyId, $ownerId, ...$uploads, $requestId]
            )->fetchAll(PDO::FETCH_COLUMN);
            if (count($available) !== count($uploads)) {
                return 'invalid_photos';
            }
        }
        return $snapshot;
    }

    private function uploadIds(array $snapshot): array
    {
        $uploads = [];
        foreach ($snapshot['photos'] as $photo) {
            if ($photo['kind'] === 'upload') {
                $uploads[] = $photo['id'];
            }
        }
        return $uploads;
    }

    private function applyUploads(int $requestId, array $uploads): void
    {
        if (!$uploads) {
            $this->query(
                'UPDATE property_edit_uploads SET expires_at = CURRENT_TIMESTAMP
                 WHERE request_id = ? AND expires_at IS NULL',
                [$requestId]
            );
            return;
        }
        $markers = $this->markers($uploads);
        $this->query(
            "UPDATE property_edit_uploads SET expires_at = CURRENT_TIMESTAMP
             WHERE request_id = ? AND expires_at IS NULL AND id NOT IN ($markers)",
            [$requestId, ...$uploads]
        );
        // The selected upload rows remain locked from validation until the request is saved.
        $this->query(
            "UPDATE property_edit_uploads SET request_id = ?, expires_at = NULL WHERE id IN ($markers)",
            [$requestId, ...$uploads]
        );
    }

    private function insertRevision(int $requestId, int $version, array $snapshot): void
    {
        $this->query(
            'INSERT INTO property_edit_revisions (request_id, version, snapshot) VALUES (?, ?, ?)',
            [$requestId, $version, $this->encode($snapshot)]
        );
    }

    private function closeRequest(int $requestId, int $version, string $decision, int $actorId, ?string $reason): void
    {
        // Record the exact revision and retire the private copies in the same transaction.
        $this->query(
            'INSERT INTO property_edit_decisions (request_id, version, decision, actor_id, reason) VALUES (?, ?, ?, ?, ?)',
            [$requestId, $version, $decision, $actorId, $reason]
        );
        $this->query(
            'UPDATE property_edit_requests SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$decision, $requestId]
        );
        $this->applyUploads($requestId, []);
    }

    private function transaction(callable $action): array|string|null
    {
        $this->pdo->beginTransaction();
        try {
            $result = $action();
            if (!is_string($result)) {
                $this->pdo->commit();
            }
            return $result;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function query(string $sql, array $parameters): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($parameters);
        return $stmt;
    }

    private function markers(array $ids): string
    {
        return implode(', ', array_fill(0, count($ids), '?'));
    }

    private function encode(array $snapshot): string
    {
        return json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
