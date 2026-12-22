<?php

class PropertyAvailability
{
    private const SEARCH_BATCH_SIZE = 500;

    public function __construct(private PDO $pdo)
    {
    }

    public function findActiveOption(int $id, string $type): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, booking_type, price, check_in, check_out FROM booking_options
             WHERE property_id = ? AND booking_type = ? AND is_active = 1"
        );
        $stmt->execute([$id, $type]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function lastBookingDay(DateTimeImmutable $clock, int $windowDays): DateTimeImmutable
    {
        return $clock->setTime(0, 0)->modify("+$windowDays days");
    }

    public function filterAvailable(array $places, DateTimeImmutable $day, DateTimeImmutable $clock): array
    {
        $available = [];
        // Include the checkout day for overnight stays. Test each exact slot below.
        $start = $day->format('Y-m-d H:i:s');
        $end = $day->modify('+2 days')->format('Y-m-d H:i:s');
        // Fetch conflicts per batch instead of querying each search result.
        foreach (array_chunk($places, self::SEARCH_BATCH_SIZE) as $batch) {
            $conflicts = $this->conflictsByProperty(array_column($batch, 'id'), $start, $end, $clock);
            foreach ($batch as $place) {
                [$from, $until] = $this->bookingPeriod($day, $place);
                $status = $this->periodStatus($day, $from, $until, $clock,
                    $place['booking_window_days'], $conflicts[$place['id']]);
                if ($status === 'available') {
                    unset($place['booking_type'], $place['check_in'], $place['check_out']);
                    $available[] = $place;
                }
            }
        }
        return $available;
    }

    private function inBookingWindow(DateTimeImmutable $day, DateTimeImmutable $clock, int $windowDays): bool
    {
        return $day >= $clock->setTime(0, 0) && $day <= self::lastBookingDay($clock, $windowDays);
    }

    public function bookingPeriod(DateTimeImmutable $day, array $option): array
    {
        $date = $day->format('Y-m-d');
        $endDate = $option['booking_type'] === 'overnight' ? $day->modify('+1 day')->format('Y-m-d') : $date;
        return [$date . ' ' . $option['check_in'], $endDate . ' ' . $option['check_out']];
    }

    public function availablePeriod(int $id, DateTimeImmutable $day, array $option, DateTimeImmutable $clock, ?int $windowDays,
        int $ignoreReservationId = 0): ?array
    {
        if ($windowDays !== null && !$this->inBookingWindow($day, $clock, $windowDays)) {
            return null;
        }
        [$start, $end] = $this->bookingPeriod($day, $option);
        $conflicts = $this->availabilityConflicts($id, $start, $end, $clock, $ignoreReservationId);
        return $this->periodStatus($day, $start, $end, $clock, $windowDays, $conflicts) === 'available'
            ? [$start, $end] : null;
    }

    public function monthlyAvailability(int $id, DateTimeImmutable $month, array $option, DateTimeImmutable $clock, int $windowDays): array
    {
        $last = $month->modify('last day of this month');
        $firstInWindow = max($month, $clock->setTime(0, 0));
        $lastInWindow = min($last, self::lastBookingDay($clock, $windowDays));
        // Skip the database when the whole month is outside the booking window.
        $conflicts = [];
        if ($firstInWindow <= $lastInWindow) {
            [$start] = $this->bookingPeriod($firstInWindow, $option);
            [, $end] = $this->bookingPeriod($lastInWindow, $option);
            $conflicts = $this->availabilityConflicts($id, $start, $end, $clock);
        }
        $days = [];
        for ($day = $month; $day <= $last; $day = $day->modify('+1 day')) {
            [$start, $end] = $this->bookingPeriod($day, $option);
            $days[$day->format('Y-m-d')] = $this->periodStatus($day, $start, $end, $clock, $windowDays, $conflicts);
        }
        return $days;
    }

    // A reservation that is being moved must not conflict with itself.
    public function availabilityConflicts(int $id, string $start, string $end, DateTimeImmutable $clock,
        int $ignoreReservationId = 0): array
    {
        return $this->conflictsByProperty([$id], $start, $end, $clock, $ignoreReservationId)[$id];
    }

    private function conflictsByProperty(array $ids, string $start, string $end, DateTimeImmutable $clock,
        int $ignoreReservationId = 0): array
    {
        $conflicts = array_fill_keys($ids, ['closures' => [], 'ranges' => []]);
        $markers = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT property_id, day_of_week FROM property_weekly_closures
            WHERE property_id IN ($markers)");
        $stmt->execute($ids);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $conflicts[$row['property_id']]['closures'][] = (int) $row['day_of_week'];
        }

        $stmt = $this->pdo->prepare(
            "SELECT property_id, start_datetime, end_datetime, 'blocked' AS status FROM blocked_dates
             WHERE property_id IN ($markers) AND start_datetime < ? AND end_datetime > ?
             UNION ALL
             SELECT o.property_id, r.start_datetime, r.end_datetime,
                 CASE WHEN r.status = 'pending' THEN 'held'
                      WHEN r.start_datetime <= clock.local_now THEN 'ongoing'
                      ELSE 'confirmed' END AS status
             FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
             CROSS JOIN (SELECT ? AS local_now) clock
             WHERE o.property_id IN ($markers) AND r.start_datetime < ? AND r.end_datetime > ?
             AND r.end_datetime > clock.local_now
             AND (r.status = 'confirmed' OR (r.status = 'pending' AND LEAST(r.expires_at, r.start_datetime) > clock.local_now))
             AND r.id <> ?"
        );
        $stmt->execute([...$ids, $end, $start, $clock->format('Y-m-d H:i:s'), ...$ids, $end, $start, $ignoreReservationId]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = $row['property_id'];
            unset($row['property_id']);
            $conflicts[$id]['ranges'][] = $row;
        }
        return $conflicts;
    }

    public function periodStatus(DateTimeImmutable $day, string $start, string $end, DateTimeImmutable $clock, ?int $windowDays, array $conflicts, bool $hostView = false): string
    {
        $now = $clock->format('Y-m-d H:i:s');
        $started = $start <= $now;
        if ($hostView && $end <= $now) {
            return 'past';
        }
        $inWindow = $windowDays === null || $this->inBookingWindow($day, $clock, $windowDays);
        if (!$hostView && !$inWindow) {
            return 'outside';
        }
        $closed = $started || $end <= $start
            || in_array((int) $day->format('N') - 1, $conflicts['closures'], true);
        $held = false;
        $confirmed = false;
        foreach ($conflicts['ranges'] as $range) {
            // Back-to-back stays are fine if one starts exactly when the other ends.
            if ($range['start_datetime'] < $end && $range['end_datetime'] > $start) {
                if ($range['status'] === 'ongoing') {
                    return $hostView ? 'ongoing' : 'blocked';
                }
                $confirmed = $confirmed || $range['status'] === 'confirmed';
                $closed = $closed || $range['status'] === 'blocked';
                $held = $held || $range['status'] === 'held';
            }
        }
        if ($hostView && $started) {
            return 'past';
        }
        if ($confirmed) {
            return $hostView ? 'confirmed' : 'blocked';
        }
        if ($hostView && $held) {
            return 'held';
        }
        if ($hostView && $closed) {
            return 'blocked';
        }
        if (!$inWindow) {
            return 'outside';
        }
        return $closed ? 'blocked' : ($held ? 'held' : 'available');
    }

}
