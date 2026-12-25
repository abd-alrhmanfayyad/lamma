<?php

require_once __DIR__ . '/HostPlace.php';

// Closes days or hours of a place and opens them again.
class HostClosures
{
    public function __construct(private PDO $pdo, private PropertyAvailability $availability)
    {
    }

    public function between(int $ownerId, int $propertyId, string $start, string $end): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.id, b.start_datetime, b.end_datetime, b.reason
             FROM blocked_dates b JOIN properties p ON p.id = b.property_id
             WHERE p.id = ? AND p.owner_id = ? AND b.start_datetime < ? AND b.end_datetime > ?
             ORDER BY b.start_datetime, b.id'
        );
        $stmt->execute([$propertyId, $ownerId, $end, $start]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Returns host_monthly_saved, or the language key of the first problem.
    public function save(int $ownerId, int $propertyId, array $changes): string
    {
        if (!$changes || !array_is_list($changes) || count($changes) > 100) {
            return 'host_monthly_invalid';
        }
        // Apply the whole batch under one lock so a conflict rolls it all back.
        $saveAll = function (DateTimeImmutable $clock) use ($propertyId, $changes): string {
            foreach ($changes as $change) {
                if (!is_array($change)) {
                    return 'host_monthly_invalid';
                }
                $action = $change['action'] ?? '';
                $fields = match ($action) {
                    'close' => ['close_mode', 'first_day', 'last_day', 'range_start', 'range_end', 'type', 'reason'],
                    'reopen' => ['closure', 'original_start', 'original_end', 'reopen_mode', 'open_start', 'open_end'],
                    default => [],
                };
                if (!$fields) {
                    return 'host_monthly_invalid';
                }
                $input = [];
                foreach ($fields as $field) {
                    $input[$field] = $change[$field] ?? '';
                    if (!is_string($input[$field]) || strlen($input[$field]) > 1024) {
                        return 'host_monthly_invalid';
                    }
                }
                $error = $action === 'close'
                    ? $this->close($propertyId, $input, $clock)
                    : $this->reopen($propertyId, $input, $clock);
                if ($error !== null) {
                    return $error;
                }
            }
            return 'host_monthly_saved';
        };
        return (new HostPlace($this->pdo))->change($ownerId, $propertyId, 'host_monthly_saved', $saveAll);
    }

    // Returns null when the period was closed, otherwise a language key.
    private function close(int $propertyId, array $input, DateTimeImmutable $clock): ?string
    {
        $reason = trim($input['reason']);
        if (!mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason, 'UTF-8') > 255) {
            return 'host_action_bad_text';
        }
        if ($input['close_mode'] === 'days') {
            $start = Property::bookingDate($input['first_day'])?->format('Y-m-d H:i:s');
            $end = Property::bookingDate($input['last_day'])?->modify('+1 day')->format('Y-m-d H:i:s');
        } elseif ($input['close_mode'] === 'option') {
            $day = Property::bookingDate($input['first_day']);
            $option = $this->availability->findActiveOption($propertyId, $input['type']);
            if (!$day || !$option) {
                return 'host_action_bad_range';
            }
            [$start, $end] = $this->availability->bookingPeriod($day, $option);
            if (($input['range_start'] ?? '') !== ''
                && (self::localDateTime($input['range_start']) !== $start || self::localDateTime($input['range_end']) !== $end)) {
                return 'host_action_quote_changed';
            }
        } elseif ($input['close_mode'] === 'custom') {
            $start = self::localDateTime($input['range_start']);
            $end = self::localDateTime($input['range_end']);
        } else {
            return 'host_action_bad_range';
        }
        if (!$start || !$end || $start >= $end || $end > '9999-12-31 23:59:59'
            || $start < $clock->format('Y-m-d H:i:s')) {
            return 'host_action_bad_range';
        }
        $conflicts = $this->availability->availabilityConflicts($propertyId, $start, $end, $clock);
        if ($conflicts['ranges']) {
            return in_array('blocked', array_column($conflicts['ranges'], 'status'), true)
                ? 'host_action_closure_conflict' : 'host_action_booking_conflict';
        }
        $this->insertClosure($propertyId, $start, $end, $reason);
        return null;
    }

    // Returns null when the period was reopened, otherwise a language key.
    private function reopen(int $propertyId, array $input, DateTimeImmutable $clock): ?string
    {
        $closureId = filter_var($input['closure'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($closureId === false) {
            return 'host_action_closure_changed';
        }
        $stmt = $this->pdo->prepare(
            'SELECT start_datetime, end_datetime, reason FROM blocked_dates WHERE id = ? AND property_id = ? FOR UPDATE'
        );
        $stmt->execute([$closureId, $propertyId]);
        $block = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$block || $block['start_datetime'] !== $input['original_start']
            || $block['end_datetime'] !== $input['original_end'] || $block['end_datetime'] <= $clock->format('Y-m-d H:i:s')) {
            return 'host_action_closure_changed';
        }
        $first = $block['start_datetime'];
        $last = $block['end_datetime'];
        if ($input['reopen_mode'] === 'whole') {
            $start = $first;
            $end = $last;
        } elseif ($input['reopen_mode'] === 'partial') {
            $start = self::localDateTime($input['open_start']);
            $end = self::localDateTime($input['open_end']);
            if (!$start || !$end || $start < $first || $end > $last || $start >= $end
                || $start < $clock->format('Y-m-d H:i:s')) {
                return 'host_action_bad_range';
            }
            if ($start === $first && $end === $last) {
                return 'host_action_partial_required';
            }
        } else {
            return 'host_action_bad_range';
        }

        // Keep the closed intervals on either side of the reopened hours.
        $this->pdo->prepare('DELETE FROM blocked_dates WHERE id = ? AND property_id = ?')
            ->execute([$closureId, $propertyId]);
        if ($first < $start) {
            $this->insertClosure($propertyId, $first, $start, $block['reason']);
        }
        if ($end < $last) {
            $this->insertClosure($propertyId, $end, $last, $block['reason']);
        }
        return null;
    }

    private function insertClosure(int $propertyId, string $start, string $end, ?string $reason): void
    {
        $this->pdo->prepare(
            'INSERT INTO blocked_dates (property_id, start_datetime, end_datetime, reason) VALUES (?, ?, ?, ?)'
        )->execute([$propertyId, $start, $end, $reason]);
    }

    private static function localDateTime(string $input): ?string
    {
        if (!preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2})T((?:[01][0-9]|2[0-3]):[0-5][0-9])(?::([0-5][0-9]))?\z/', $input, $parts)
            || !Property::bookingDate($parts[1])) {
            return null;
        }
        return $parts[1] . ' ' . $parts[2] . ':' . ($parts[3] ?? '00');
    }
}
