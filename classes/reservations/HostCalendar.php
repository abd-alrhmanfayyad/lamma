<?php

require_once __DIR__ . '/HostReservation.php';
require_once __DIR__ . '/HostClosures.php';

class HostCalendar
{
    public function __construct(private PropertyAvailability $availability, private HostReservation $reservations, private HostClosures $closures)
    {
    }

    public function month(int $ownerId, array $place, DateTimeImmutable $month, array $options,
        DateTimeImmutable $selected, DateTimeImmutable $clock): array
    {
        $id = (int) $place['id'];
        $monthEnd = $month->modify('first day of next month');
        // The last night of this month can end in the next one.
        $end = $monthEnd->modify('+1 day')->format('Y-m-d H:i:s');
        $start = $month->format('Y-m-d H:i:s');
        $conflicts = $this->availability->availabilityConflicts($id, $start, $end, $clock);
        // The preview can remove a manual block, but it cannot remove a booking.
        $withoutBlocks = $conflicts;
        $withoutBlocks['ranges'] = array_values(array_filter($conflicts['ranges'], static fn ($row) => $row['status'] !== 'blocked'));
        $blocks = $this->closures->between($ownerId, $id, $start, $end);
        $days = [];
        $window = (int) $place['booking_window_days'];
        $now = $clock->format('Y-m-d H:i:s');
        for ($day = $month; $day < $monthEnd; $day = $day->modify('+1 day')) {
            $slots = [];
            foreach ($options as $key => $option) {
                [$from, $until] = $this->availability->bookingPeriod($day, $option);
                $fixed = $this->availability->periodStatus($day, $from, $until, $clock, $window, $withoutBlocks, true);
                $status = $this->availability->periodStatus($day, $from, $until, $clock, $window, $conflicts, true);
                $slots[$key] = ['start' => $from, 'end' => $until, 'fixed' => $fixed, 'status' => $status];
            }
            $days[$day->format('Y-m-d')] = $slots;
        }
        $selectedEnd = $selected->modify('+1 day');
        if (isset($options['overnight'])) {
            [, $checkout] = $this->availability->bookingPeriod($selected, $options['overnight']);
            $selectedEnd = new DateTimeImmutable($checkout, $clock->getTimezone());
        }
        return ['days' => $days, 'blocks' => $blocks, 'busy' => $withoutBlocks['ranges'],
            'bookings' => $this->reservations->overlapping($ownerId, $id, $selected, $selectedEnd, $clock),
            'weeklyClosed' => in_array((int) $selected->format('N') - 1, $conflicts['closures'], true),
            'now' => $now];
    }
}
