<?php

class PropertyEditHistory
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

    // Only show requests filed by the current owner.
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

    private function details(int $requestId, int $actorId, ?int $version, bool $admin): ?array
    {
        // Both views load the same revision, with different access checks.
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

    private function query(string $sql, array $parameters): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($parameters);
        return $stmt;
    }
}
