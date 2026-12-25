<?php

// Finds and locks a place of the host. HostClosures and ManualBooking both save under this lock.
class HostPlace
{
    public function __construct(private PDO $pdo)
    {
    }

    // Returns null when the place belongs to someone else or is not open for bookings.
    public function find(int $ownerId, int $propertyId, bool $lock = false): ?array
    {
        $sql = "SELECT id, category_id, name_ar, name_en, city_ar, city_en, address_ar, address_en, capacity, deposit_percentage
                FROM properties
                WHERE id = ? AND owner_id = ? AND approval_status = 'approved' AND is_active = 1";
        $stmt = $this->pdo->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$propertyId, $ownerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Runs $write and returns its answer. Every change is saved when the answer is $success, otherwise none.
    public function change(int $ownerId, int $propertyId, string $success, callable $write): string
    {
        try {
            $this->pdo->beginTransaction();
            // All writes affecting availability acquire the property lock first.
            $place = $this->find($ownerId, $propertyId, true);
            if (!$place) {
                return 'host_action_inactive';
            }
            $result = $write(Property::bookingClock(), $place);
            if ($result === $success) {
                $this->pdo->commit();
            }
            return $result;
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'host_action_failed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }
}
