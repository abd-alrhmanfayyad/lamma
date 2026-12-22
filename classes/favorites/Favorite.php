<?php

class Favorite
{
    public function __construct(private PDO $pdo)
    {
    }

    public function stateForProperties(int $userId, array $propertyIds): array
    {
        if (!$propertyIds) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($propertyIds), '?'));
        try {
            $stmt = $this->pdo->prepare(
                "SELECT property_id FROM favorites WHERE user_id = ? AND property_id IN ($placeholders)"
            );
            $stmt->execute([$userId, ...$propertyIds]);
        } catch (PDOException $error) {
            // Public listings remain available before the favorites migration.
            if ($error->getCode() === '42S02') {
                return [];
            }
            throw $error;
        }
        // Key by property ID so each card can check its own heart.
        return array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
    }

    public function visibleIds(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT f.property_id FROM favorites f JOIN properties p ON p.id = f.property_id
             WHERE f.user_id = ? AND p.approval_status = 'approved' AND p.is_active = 1
             ORDER BY f.created_at DESC, f.property_id DESC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function add(int $userId, int $propertyId): bool
    {
        // Lock the property row so publication and saving cannot race.
        $this->pdo->beginTransaction();
        try {
            $visible = $this->pdo->prepare(
                "SELECT id FROM properties WHERE id = ? AND approval_status = 'approved' AND is_active = 1 FOR UPDATE"
            );
            $visible->execute([$propertyId]);
            $saved = (bool) $visible->fetchColumn();
            if ($saved) {
                // Saving the same place twice should keep its original position.
                $stmt = $this->pdo->prepare(
                    'INSERT INTO favorites (user_id, property_id) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE created_at = created_at'
                );
                $stmt->execute([$userId, $propertyId]);
            }
            $this->pdo->commit();
            return $saved;
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    public function remove(int $userId, int $propertyId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM favorites WHERE user_id = ? AND property_id = ?'
        );
        $stmt->execute([$userId, $propertyId]);
    }
}
