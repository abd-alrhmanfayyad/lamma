<?php

require_once __DIR__ . '/../../classes/properties/MapLocation.php';
require_once __DIR__ . '/../../classes/properties/PropertyAvailability.php';
require_once __DIR__ . '/../../classes/payments/PaymentLedger.php';
require_once __DIR__ . '/../../classes/reservations/Reservation.php';

final class SeedFixtures
{
    public readonly array $users;
    public readonly array $properties;
    public readonly array $bookings;
    public readonly array $reviews;
    public readonly array $favorites;
    public readonly array $media;

    public function __construct(PDO $pdo, string $directory, DateTimeImmutable $now)
    {
        $this->users = require $directory . '/users.php';
        $this->reviews = require $directory . '/reviews.php';
        $this->favorites = require $directory . '/favorites.php';
        $properties = require $directory . '/properties.php';
        $reservations = require $directory . '/reservations.php';
        // Look up IDs by name because each installation can assign different IDs.
        $categories = $pdo->query('SELECT name_en, id FROM categories')->fetchAll(PDO::FETCH_KEY_PAIR);
        $amenities = $pdo->query('SELECT name_en, id FROM amenities')->fetchAll(PDO::FETCH_KEY_PAIR);
        $media = [];
        $userKinds = array_count_values(array_column($this->users, 'kind'));
        if (($userKinds['host'] ?? 0) !== 5 || ($userKinds['guest'] ?? 0) !== 20 || count($this->users) !== 25
            || count($properties) !== 24 || count($reservations) !== 54 || count($this->reviews) !== 35
            || count($this->favorites) !== 35) {
            throw new RuntimeException('The demo fixtures have unexpected inventory counts.');
        }
        $dataRoot = realpath($directory);
        foreach ($properties as $key => &$place) {
            $photoCount = count($place['photos']);
            if (!preg_match('/\A[a-z0-9-]+\z/', $key) || ($this->users[$place['host']]['kind'] ?? '') !== 'host'
                || !isset($categories[$place['category']]) || $photoCount < 3 || $photoCount > 5 || !$place['options']) {
                throw new RuntimeException("Invalid listing, taxonomy reference, or photo count in $key.");
            }
            if (MapLocation::read($place['latitude'], $place['longitude']) === null) {
                throw new RuntimeException("Invalid coordinates for $key.");
            }
            $place['category_id'] = (int) $categories[$place['category']];
            $place['amenity_ids'] = [];
            foreach ($place['amenities'] as $name) {
                if (!isset($amenities[$name])) {
                    throw new RuntimeException("Missing amenity '$name' for $key.");
                }
                $place['amenity_ids'][] = (int) $amenities[$name];
            }
            foreach ($place['options'] as $type => &$option) {
                if (!in_array($type, ['day_use', 'overnight'], true) || !is_numeric($option['price'])
                    || PaymentLedger::mills($option['price']) <= 0) {
                    throw new RuntimeException("Invalid booking option for $key.");
                }
                $option['booking_type'] = $type;
                foreach (['check_in', 'check_out'] as $field) {
                    if (!preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/', $option[$field])) {
                        throw new RuntimeException("Invalid booking option time for $key.");
                    }
                    if (strlen($option[$field]) === 5) {
                        $option[$field] .= ':00';
                    }
                }
            }
            unset($option);
            // Check each photo and keep its hash for later cleanup.
            foreach ($place['photos'] as $index => $relative) {
                $source = realpath($directory . '/' . $relative);
                $name = sprintf('%s-%02d.webp', $key, $index + 1);
                if (!$source || !str_starts_with($source, $dataRoot . DIRECTORY_SEPARATOR)
                    || (@getimagesize($source)['mime'] ?? null) !== 'image/webp') {
                    throw new RuntimeException("Missing or invalid WebP {$relative}.");
                }
                $media[$name] = ['source' => $source, 'hash' => hash_file('sha256', $source)];
                $place['photos'][$index] = $name;
            }
        }
        unset($place);
        $this->properties = $properties;
        $this->media = $media;

        $statuses = array_count_values(array_column($reservations, 'status'));
        foreach (['completed' => 41, 'confirmed' => 4, 'ongoing' => 2, 'pending' => 2, 'cancelled' => 3, 'expired' => 2] as $status => $count) {
            if (($statuses[$status] ?? 0) !== $count) {
                throw new RuntimeException("Unexpected $status booking count.");
            }
        }
        $availability = new PropertyAvailability($pdo);
        $day = $now->setTime(0, 0);
        $nowText = $now->format('Y-m-d H:i:s');
        $slots = [];
        foreach ($reservations as $key => &$booking) {
            $property = $properties[$booking['property']] ?? null;
            $option = $property['options'][$booking['type']] ?? null;
            $guest = $booking['guest'];
            if (!$option || ($guest !== null && ($this->users[$guest]['kind'] ?? '') !== 'guest')
                || ($guest === null && empty($booking['manual_name'])) || $booking['guests'] < 1
                || $booking['guests'] > $property['capacity'] || !in_array($booking['payment'], ['full', 'deposit', 'none'], true)) {
                throw new RuntimeException("Invalid booking fixture $key.");
            }
            $status = $booking['status'];
            // Count days from today in Amman so the demo stays current.
            $offset = $booking['day'] ?? match ($status) { 'pending' => 1, 'expired' => -2, default => 0 };
            $bookingDay = $day->modify(sprintf('%+d days', $offset));
            if ($status === 'ongoing') {
                $start = $now->modify('-2 hours')->format('Y-m-d H:i:s');
                $end = $now->modify('+2 hours')->format('Y-m-d H:i:s');
            } else {
                [$start, $end] = $availability->bookingPeriod($bookingDay, $option);
            }
            if ($end <= $start || ($status === 'completed' && $end > $nowText)
                || (in_array($status, ['confirmed', 'pending'], true) && $start <= $nowText)) {
                throw new RuntimeException("Booking fixture $key falls outside its intended status dates.");
            }
            // Cancelled and expired bookings leave the slot free.
            if (in_array($status, ['confirmed', 'ongoing', 'pending', 'completed'], true)) {
                foreach ($slots[$booking['property']] ?? [] as [$otherStart, $otherEnd]) {
                    if ($start < $otherEnd && $end > $otherStart) {
                        throw new RuntimeException("Booking fixture $key overlaps another stay at the same listing.");
                    }
                }
                $slots[$booking['property']][] = [$start, $end];
            }
            $booking['start'] = $start;
            $booking['end'] = $end;
            $startDate = new DateTimeImmutable($start, $now->getTimezone());
            $booking['created'] = $status === 'pending' ? $now : min($startDate->modify('-2 days'), $now->modify('-2 days'));
            $booking['expires'] = match ($status) {
                'pending' => $now->modify('+' . Reservation::HOLD_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
                'expired' => $booking['created']->modify('+' . Reservation::HOLD_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
                default => null,
            };
        }
        unset($booking);
        $this->bookings = $reservations;
        // Reviews need a completed stay tied to a guest account.
        foreach ($this->reviews as $key => $review) {
            if (($reservations[$key]['status'] ?? '') !== 'completed' || $reservations[$key]['guest'] === null
                || !is_int($review['stars']) || $review['stars'] < 1 || $review['stars'] > 5
                || ($review['comment'] !== null && (!mb_check_encoding($review['comment'], 'UTF-8')
                    || mb_strlen($review['comment'], 'UTF-8') > 1000))) {
                throw new RuntimeException("Invalid review fixture $key.");
            }
        }
        foreach ($this->favorites as $favorite) {
            if (($this->users[$favorite['guest']]['kind'] ?? '') !== 'guest' || !isset($properties[$favorite['property']])) {
                throw new RuntimeException('A favorite refers to an unknown guest or listing.');
            }
        }
    }

    public static function email(string $key): string
    {
        if (!preg_match('/\A(?:host|guest)[0-9]{2}\z/', $key)) {
            throw new RuntimeException('A demo account key has an unexpected format.');
        }
        return $key . '.demo@lamma.example.invalid';
    }
}
