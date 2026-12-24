<?php

require_once __DIR__ . '/../payments/Payment.php';
require_once __DIR__ . '/../PhoneNumber.php';

class HostCalendarActions
{
    public const PAYMENT_METHODS = Payment::HOST_METHODS;

    public function __construct(private PDO $pdo, private PropertyAvailability $availability)
    {
    }

    public function closures(int $ownerId, int $propertyId, string $start, string $end): array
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

    public function close(int $ownerId, int $propertyId, array $input): string
    {
        return $this->change($ownerId, $propertyId, fn (DateTimeImmutable $clock) =>
            $this->closeLocked($propertyId, $input, $clock));
    }

    private function closeLocked(int $propertyId, array $input, DateTimeImmutable $clock): string
    {
        $reason = $this->optional($input['reason'], 255);
        if ($reason === false) {
            return 'host_action_bad_text';
        }
        if (in_array($input['close_mode'], ['day', 'days'], true)) {
            $first = Property::bookingDate($input['first_day']);
            $last = $input['close_mode'] === 'day' ? $first : Property::bookingDate($input['last_day']);
            $start = $first?->format('Y-m-d H:i:s');
            $end = $last?->modify('+1 day')->format('Y-m-d H:i:s');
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
        $this->insertClosure($propertyId, $start, $end, $reason ?? '');
        return 'host_action_closed';
    }

    public function reopen(int $ownerId, int $propertyId, array $input): string
    {
        return $this->change($ownerId, $propertyId, fn (DateTimeImmutable $clock) =>
            $this->reopenLocked($propertyId, $input, $clock));
    }

    private function reopenLocked(int $propertyId, array $input, DateTimeImmutable $clock): string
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
        if ($input['reopen_confirm'] !== '1') {
            return 'host_action_reopen_confirm';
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
        return 'host_action_reopened';
    }

    public function saveCalendarChanges(int $ownerId, int $propertyId, array $changes): string
    {
        if (!$changes || !array_is_list($changes) || count($changes) > 100) {
            return 'host_monthly_invalid';
        }
        // Apply the whole batch under one lock so a conflict rolls it all back.
        return $this->change($ownerId, $propertyId, function (DateTimeImmutable $clock) use ($propertyId, $changes) {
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
                $result = $action === 'close'
                    ? $this->closeLocked($propertyId, $input, $clock)
                    : $this->reopenLocked($propertyId, $input + ['reopen_confirm' => '1'], $clock);
                if (!in_array($result, ['host_action_closed', 'host_action_reopened'], true)) {
                    return $result;
                }
            }
            return 'host_monthly_saved';
        });
    }

    private function insertClosure(int $propertyId, string $start, string $end, ?string $reason): void
    {
        $this->pdo->prepare(
            'INSERT INTO blocked_dates (property_id, start_datetime, end_datetime, reason) VALUES (?, ?, ?, ?)'
        )->execute([$propertyId, $start, $end, $reason]);
    }

    public function manualQuote(int $ownerId, int $propertyId, array $input): array|string
    {
        // Read the rate and deposit from one snapshot, as on the guest booking page.
        $this->pdo->beginTransaction();
        try {
            $place = $this->findPlace($ownerId, $propertyId);
            if (!$place) {
                return 'host_action_inactive';
            }
            $option = $this->availability->findActiveOption($propertyId, $input['type']);
            $quote = $this->quote($propertyId, $place, $option, $input, Property::bookingClock());
            $this->pdo->commit();
            return $quote;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    public function book(int $ownerId, int $propertyId, array $input, array $review): string
    {
        return $this->change($ownerId, $propertyId, function (DateTimeImmutable $clock, array $place) use ($ownerId, $propertyId, $input, $review) {
            $option = $this->availability->findActiveOption($propertyId, $input['type']);
            if (!$option || Property::bookingTermsFingerprint($place, $option) !== ($review['terms'] ?? null)) {
                return 'host_action_quote_changed';
            }
            $quote = $this->quote($propertyId, $place, $option, $input, $clock);
            if (is_string($quote)) {
                return $quote;
            }
            // Show the host a fresh quote if anything changed since review.
            if ($quote !== $review) {
                return 'host_action_quote_changed';
            }
            if ($quote['amount'] !== '0.000' && $input['payment_received'] !== '1') {
                return 'host_action_payment_confirm';
            }
            $stmt = $this->pdo->prepare(
                "INSERT INTO reservations
                 (user_id, booking_option_id, start_datetime, end_datetime, guests_count, total_price, deposit_amount,
                  payment_type, status, expires_at, booking_source, manual_guest_name, manual_guest_phone, manual_notes)
                 VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, 'confirmed', NULL, 'manual', ?, ?, ?)"
            );
            $stmt->execute([$quote['option_id'], $quote['start'], $quote['end'], $quote['guests'], $quote['total'],
                $quote['deposit'], $quote['payment'], $quote['name'], $quote['phone'], $quote['notes']]);
            if ($quote['amount'] !== '0.000') {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO payments (reservation_id, amount, currency, payment_method, transaction_id,
                     payment_status, paid_at, recorded_by_host_id, transfer_reference, host_payment_notes)
                     VALUES (?, ?, 'JOD', ?, ?, 'paid', ?, ?, ?, ?)"
                );
                $stmt->execute([$this->pdo->lastInsertId(), $quote['amount'], $quote['method'],
                    'manual-' . bin2hex(random_bytes(15)), $clock->format('Y-m-d H:i:s'), $ownerId,
                    $quote['reference'], $quote['payment_notes']]);
            }
            return 'host_action_booked';
        });
    }

    private function quote(int $propertyId, array $place, ?array $option, array $input, DateTimeImmutable $clock): array|string
    {
        $day = Property::bookingDate($input['booking_day']);
        $guests = filter_var($input['guests'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => (int) $place['capacity']]]);
        $name = $this->optional($input['guest_name'], 120);
        $phone = PhoneNumber::clean($input['phone']);
        $notes = $this->optional($input['notes'], 500);
        if (!$name || $notes === false) {
            return 'host_action_bad_guest';
        }
        if ($phone === null) {
            return 'bad_phone';
        }
        if ($guests === false) {
            return 'booking_bad_guests';
        }
        if (!$day || !$option || $day->format('Y-m-d') >= '9999-12-31') {
            return 'host_action_bad_range';
        }
        // Manual bookings can go beyond the guest window. Conflicts still apply.
        $period = $this->availability->availablePeriod($propertyId, $day, $option, $clock, null);
        if (!$period) {
            return 'booking_unavailable';
        }
        $total = (string) $option['price'];
        $deposit = $this->depositAmount($total, $place['deposit_percentage']);
        $payment = $this->paymentQuote($total, $deposit, $input);
        if (is_string($payment)) {
            return $payment;
        }
        return ['option_id' => (int) $option['id'], 'type' => $option['booking_type'], 'start' => $period[0], 'end' => $period[1],
            'guests' => $guests, 'name' => $name, 'phone' => $phone, 'notes' => $notes,
            'total' => $total, 'deposit' => $deposit,
            'terms' => Property::bookingTermsFingerprint($place, $option), 'capacity' => (int) $place['capacity'],
            'place_name_ar' => $place['name_ar'], 'place_name_en' => $place['name_en'],
            'city_ar' => $place['city_ar'], 'city_en' => $place['city_en'],
            'deposit_percentage' => (string) $place['deposit_percentage'],
        ] + $payment;
    }

    private function depositAmount(string $total, string $percentage): string
    {
        // Two decimals like guest bookings. The cast keeps the three digits other amounts have.
        $stmt = $this->pdo->prepare('SELECT CAST(
            ROUND(CAST(? AS DECIMAL(10,3)) * CAST(? AS DECIMAL(5,2)) * 0.01, 2) AS DECIMAL(10,3))');
        $stmt->execute([$total, $percentage]);
        return (string) $stmt->fetchColumn();
    }

    private function paymentQuote(string $total, string $deposit, array $input): array|string
    {
        $payment = $input['payment'];
        $amount = match ($payment) {
            'none' => 0,
            'full' => Payment::mills($total),
            'deposit' => Payment::mills($deposit),
            'custom' => Payment::mills($input['amount']),
            default => null,
        };
        if ($amount === null || ($payment !== 'none' && ($amount <= 0 || $amount > Payment::mills($total)))) {
            return 'host_action_bad_amount';
        }
        $details = $amount > 0 ? Payment::hostDetails($input['method'], $input['reference'], $input['payment_notes'])
            : ['method' => null, 'reference' => null, 'payment_notes' => null];
        if ($details === null) {
            return 'host_action_bad_method';
        }
        return [
            'payment' => $payment,
            'amount' => Payment::money($amount), 'remaining' => Payment::money(Payment::mills($total) - $amount),
        ] + $details;
    }

    private function findPlace(int $ownerId, int $propertyId, bool $lock = false): ?array
    {
        $sql = "SELECT id, category_id, name_ar, name_en, city_ar, city_en, address_ar, address_en, capacity, deposit_percentage
                FROM properties
                WHERE id = ? AND owner_id = ? AND approval_status = 'approved' AND is_active = 1";
        $stmt = $this->pdo->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$propertyId, $ownerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function change(int $ownerId, int $propertyId, callable $write): string
    {
        try {
            $this->pdo->beginTransaction();
            // All writes affecting availability acquire the property lock first.
            $place = $this->findPlace($ownerId, $propertyId, true);
            if (!$place) {
                return 'host_action_inactive';
            }
            $result = $write(Property::bookingClock(), $place);
            if (in_array($result, ['host_action_closed', 'host_action_reopened', 'host_action_booked', 'host_monthly_saved'], true)) {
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

    private function optional(string $value, int $max): string|false|null
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        return mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $max ? $value : false;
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
