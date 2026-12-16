<?php

require_once __DIR__ . '/HostReservation.php';

class HostCalendar
{
    public function __construct(private Property $properties, private HostReservation $reservations)
    {
    }

    public function month(int $ownerId, array $place, DateTimeImmutable $month, array $option, DateTimeImmutable $clock): array
    {
        $id = (int) $place['id'];
        $statuses = $this->properties->monthlyAvailability($id, $month, $option, $clock, (int) $place['booking_window_days'], true);
        $end = $month->modify('first day of next month');
        // The final overnight slot may overlap a hold starting on the first day of the next month.
        $queryEnd = $option['booking_type'] === 'overnight' ? $end->modify('+1 day') : $end;
        $rows = $this->reservations->overlapping($ownerId, $id, $month, $queryEnd, $clock);
        $bookings = [];
        $refreshAt = $clock->modify('tomorrow')->getTimestamp();
        foreach ($rows as $row) {
            if ($row['status'] === 'pending' && $row['expires_at'] !== null) {
                $deadline = min($row['expires_at'], $row['start_datetime']);
                $refreshAt = min($refreshAt, (new DateTimeImmutable($deadline, $clock->getTimezone()))->getTimestamp());
            }
            $first = max($month, Property::bookingDate(substr($row['start_datetime'], 0, 10)));
            for ($day = $first; $day < $end && $day->format('Y-m-d H:i:s') < $row['end_datetime']; $day = $day->modify('+1 day')) {
                $bookings[$day->format('Y-m-d')][] = $row;
            }
        }
        $todayStart = new DateTimeImmutable($clock->format('Y-m-d') . ' ' . $option['check_in'], $clock->getTimezone());
        if ($todayStart > $clock && isset($statuses[$clock->format('Y-m-d')])) {
            $refreshAt = min($refreshAt, $todayStart->getTimestamp());
        }
        return ['days' => $statuses, 'bookings' => $bookings, 'refreshAfter' => max(1, $refreshAt - $clock->getTimestamp())];
    }
}
