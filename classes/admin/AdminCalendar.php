<?php

require_once __DIR__ . '/../properties/Property.php';

class AdminCalendar
{
    public function __construct(private PDO $pdo, private PropertyAvailability $availability)
    {
    }

    // Includes the closures made by the host.
    public function closures(int $propertyId, DateTimeImmutable $clock): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, start_datetime, end_datetime, reason FROM blocked_dates
             WHERE property_id = ? AND end_datetime > ?
             ORDER BY start_datetime, id'
        );
        $stmt->execute([$propertyId, $clock->format('Y-m-d H:i:s')]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Counts the same closures for many properties with one query. A property without closures is left out.
    public function closureCounts(array $propertyIds, DateTimeImmutable $clock): array
    {
        if (!$propertyIds) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($propertyIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT property_id, COUNT(*) FROM blocked_dates
             WHERE property_id IN ($marks) AND end_datetime > ?
             GROUP BY property_id"
        );
        $stmt->execute([...$propertyIds, $clock->format('Y-m-d H:i:s')]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function close(int $propertyId, string $firstDay, string $lastDay, DateTimeImmutable $clock): ?string
    {
        $first = Property::bookingDate($firstDay);
        $last = Property::bookingDate($lastDay);
        // The last accepted day is one before the database limit, because the closure ends a day later.
        if (!$first || !$last || $first < $clock->setTime(0, 0) || $last < $first || $lastDay >= '9999-12-31') {
            return 'admin_calendar_bad_range';
        }
        // Same as the host calendar: the closure ends at midnight after the last day.
        $start = $first->format('Y-m-d H:i:s');
        $end = $last->modify('+1 day')->format('Y-m-d H:i:s');

        try {
            $this->pdo->beginTransaction();
            // Bookings lock the same row first, so no booking can slip in between the check and the insert.
            if (!$this->lockProperty($propertyId)) {
                return 'admin_calendar_missing';
            }
            $error = $this->conflictError($propertyId, $start, $end, $clock);
            if ($error) {
                return $error;
            }
            $this->insertClosure($propertyId, $start, $end);
            $this->pdo->commit();
            return null;
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'admin_calendar_failed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    // False when the closure is already gone or belongs to another property.
    public function reopen(int $propertyId, int $closureId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM blocked_dates WHERE id = ? AND property_id = ?');
        $stmt->execute([$closureId, $propertyId]);
        return $stmt->rowCount() === 1;
    }

    private function lockProperty(int $propertyId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM properties WHERE id = ? FOR UPDATE');
        $stmt->execute([$propertyId]);
        return $stmt->fetchColumn() !== false;
    }

    private function conflictError(int $propertyId, string $start, string $end, DateTimeImmutable $clock): ?string
    {
        $ranges = $this->availability->availabilityConflicts($propertyId, $start, $end, $clock)['ranges'];
        // Every status except 'blocked' comes from a reservation, including open payment holds.
        foreach ($ranges as $range) {
            if ($range['status'] !== 'blocked') {
                return 'admin_calendar_has_booking';
            }
        }
        return $ranges ? 'admin_calendar_already_closed' : null;
    }

    private function insertClosure(int $propertyId, string $start, string $end): void
    {
        $this->pdo->prepare('INSERT INTO blocked_dates (property_id, start_datetime, end_datetime) VALUES (?, ?, ?)')
            ->execute([$propertyId, $start, $end]);
    }
}
