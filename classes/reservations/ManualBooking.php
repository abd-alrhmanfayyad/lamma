<?php

require_once __DIR__ . '/HostPlace.php';
require_once __DIR__ . '/../payments/Payment.php';
require_once __DIR__ . '/../PhoneNumber.php';

// Saves a booking that the host took by phone or in person. The host first reviews a quote, then confirms it.
class ManualBooking
{
    private HostPlace $places;

    public function __construct(private PDO $pdo, private PropertyAvailability $availability)
    {
        $this->places = new HostPlace($pdo);
    }

    // Returns the quote, or the language key of the problem.
    public function quote(int $ownerId, int $propertyId, array $input): array|string
    {
        // Read the rate and deposit from one snapshot, as on the guest booking page.
        $this->pdo->beginTransaction();
        try {
            $place = $this->places->find($ownerId, $propertyId);
            if (!$place) {
                return 'host_action_inactive';
            }
            $option = $this->availability->findActiveOption($propertyId, $input['type']);
            $quote = $this->buildQuote($propertyId, $place, $option, $input, Property::bookingClock());
            $this->pdo->commit();
            return $quote;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    // $review is the quote that the host confirmed. Returns host_action_booked, or the language key of the problem.
    public function book(int $ownerId, int $propertyId, array $input, array $review): string
    {
        $save = function (DateTimeImmutable $clock, array $place) use ($ownerId, $propertyId, $input, $review): string {
            $option = $this->availability->findActiveOption($propertyId, $input['type']);
            if (!$option || Property::bookingTermsFingerprint($place, $option) !== ($review['terms'] ?? null)) {
                return 'host_action_quote_changed';
            }
            $quote = $this->buildQuote($propertyId, $place, $option, $input, $clock);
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
        };
        return $this->places->change($ownerId, $propertyId, 'host_action_booked', $save);
    }

    private function buildQuote(int $propertyId, array $place, ?array $option, array $input, DateTimeImmutable $clock): array|string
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

    // Returns null for an empty text and false for a text that is too long or broken.
    private function optional(string $value, int $max): string|false|null
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        return mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $max ? $value : false;
    }
}
