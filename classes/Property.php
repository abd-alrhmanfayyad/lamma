<?php

class Property
{
    public const DEFAULT_BOOKING_WINDOW = 10;
    public const MAX_BOOKING_WINDOW = 65535;

    public function __construct(private PDO $pdo)
    {
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT name_ar, city_ar FROM properties WHERE id = ?'
        );

        $stmt->execute([$id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, name_ar, name_en, city_ar, city_en FROM properties'
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getVisible(?int $categoryId = null, array $filters = [], ?int $favoriteUserId = null): array
    {
        $params = [];
        $favoritesJoin = '';
        $order = 'p.id DESC';
        $priceFilter = '';
        if (isset($filters['type'])) {
            $priceFilter = ' AND o.booking_type = ?';
            $params[] = $filters['type'];
        }

        if ($favoriteUserId !== null) {
            $favoritesJoin = 'JOIN favorites f ON f.property_id = p.id AND f.user_id = ?';
            $order = 'f.created_at DESC, p.id DESC';
            $params[] = $favoriteUserId;
        }

        $sql = "SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.capacity, p.booking_window_days,
                       c.name_ar AS category_ar, c.name_en AS category_en,
                       (SELECT image_path FROM property_images WHERE property_id = p.id
                        ORDER BY is_main DESC, id LIMIT 1) AS image_path,
                       (SELECT MIN(o.price) FROM booking_options o
                        WHERE o.property_id = p.id AND o.is_active = 1 $priceFilter) AS price
                FROM properties p
                JOIN categories c ON c.id = p.category_id
                $favoritesJoin
                WHERE p.approval_status = 'approved' AND p.is_active = 1";

        if ($categoryId !== null) {
            $sql .= " AND p.category_id = ?";
            $params[] = $categoryId;
        }

        if (isset($filters['city'])) {
            $sql .= " AND (p.city_ar = ? OR p.city_en = ?)";
            $params[] = $filters['city'];
            $params[] = $filters['city'];
        }

        if (isset($filters['guests'])) {
            $sql .= " AND p.capacity >= ?";
            $params[] = $filters['guests'];
        }

        if (isset($filters['type'])) {
            $sql .= " AND EXISTS (SELECT 1 FROM booking_options
                    WHERE property_id = p.id AND is_active = 1 AND booking_type = ?)";
            $params[] = $filters['type'];
        }

        $stmt = $this->pdo->prepare($sql . " ORDER BY $order");
        $stmt->execute($params);
        $places = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!isset($filters['date'])) {
            return $places;
        }

        $available = [];
        foreach ($places as $place) {
            if ($this->isAvailable($place['id'], $filters['date'], $filters['type'], $place['booking_window_days'])) {
                $available[] = $place;
            }
        }
        return $available;
    }

    public function destinations(): array
    {
        $stmt = $this->pdo->query(
            "SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en,
                    (SELECT image_path FROM property_images WHERE property_id = p.id
                     ORDER BY is_main DESC, id LIMIT 1) AS image_path
             FROM properties p
             WHERE p.approval_status = 'approved' AND p.is_active = 1
             ORDER BY p.id DESC"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findVisible(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.category_id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.address_ar, p.address_en,
                    p.description_ar, p.description_en, p.capacity, p.deposit_percentage, p.booking_window_days,
                    c.name_ar AS category_ar, c.name_en AS category_en
             FROM properties p JOIN categories c ON c.id = p.category_id
             WHERE p.id = ? AND p.approval_status = 'approved' AND p.is_active = 1"
        );
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Render the property, gallery and rates from one consistent version during publication.
    public function bookingPage(int $id): ?array
    {
        $this->pdo->beginTransaction();
        try {
            $place = $this->findVisible($id);
            $details = $place ? [
                'place' => $place,
                'photos' => $this->getPhotos($id),
                'amenities' => $this->getAmenities($id),
                'options' => $this->getOptions($id),
            ] : null;
            $this->pdo->commit();
            return $details;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    public function getOptions(int $propertyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT o.id, o.booking_type, o.price, o.check_in, o.check_out,
                    ROUND(o.price * p.deposit_percentage * 0.01, 3) AS deposit_amount
             FROM booking_options o JOIN properties p ON p.id = o.property_id
             WHERE o.property_id = ? AND o.is_active = 1 ORDER BY o.booking_type'
        );
        $stmt->execute([$propertyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPhotos(int $propertyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, image_path FROM property_images WHERE property_id = ? ORDER BY is_main DESC, id'
        );
        $stmt->execute([$propertyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAmenities(int $propertyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.name_ar, a.name_en FROM amenities a
             JOIN property_amenities pa ON pa.amenity_id = a.id
             WHERE pa.property_id = ? ORDER BY a.id'
        );
        $stmt->execute([$propertyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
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

    public static function bookingTermsFingerprint(array $place, array $option): string
    {
        return hash('sha256', serialize([
            (int) $place['id'], (int) $place['category_id'],
            $place['name_ar'], $place['name_en'], $place['city_ar'], $place['city_en'],
            $place['address_ar'], $place['address_en'], (int) $place['capacity'], (string) $place['deposit_percentage'],
            (int) $option['id'], $option['booking_type'], (string) $option['price'], $option['check_in'], $option['check_out'],
        ]));
    }

    public static function bookingClock(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Amman'));
    }

    public static function bookingDate(string $date): ?DateTimeImmutable
    {
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date) || $date < '1000-01-01') {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Amman'));
        return $parsed && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }

    public static function bookingWindowDays(string $input): ?int
    {
        return ctype_digit($input) && $input >= 1 && $input <= self::MAX_BOOKING_WINDOW ? (int) $input : null;
    }

    public static function lastBookingDay(DateTimeImmutable $clock, int $windowDays): DateTimeImmutable
    {
        return $clock->setTime(0, 0)->modify("+$windowDays days");
    }

    private function isAvailable(int $id, string $date, string $type, int $windowDays): bool
    {
        $day = self::bookingDate($date);
        $clock = self::bookingClock();
        if (!$day || !$this->inBookingWindow($day, $clock, $windowDays)) {
            return false;
        }
        $option = $this->findActiveOption($id, $type);
        return $option && $this->availablePeriod($id, $day, $option, $clock, $windowDays) !== null;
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

    public function availablePeriod(int $id, DateTimeImmutable $day, array $option, DateTimeImmutable $clock, ?int $windowDays): ?array
    {
        if ($windowDays !== null && !$this->inBookingWindow($day, $clock, $windowDays)) {
            return null;
        }
        [$start, $end] = $this->bookingPeriod($day, $option);
        $conflicts = $this->availabilityConflicts($id, $start, $end, $clock);
        return $this->periodStatus($day, $start, $end, $clock, $windowDays, $conflicts) === 'available'
            ? [$start, $end] : null;
    }

    public function monthlyAvailability(int $id, DateTimeImmutable $month, array $option, DateTimeImmutable $clock, int $windowDays, bool $hostView = false): array
    {
        $last = $month->modify('last day of this month');
        $firstInWindow = max($month, $clock->setTime(0, 0));
        $lastInWindow = $hostView ? $last : min($last, self::lastBookingDay($clock, $windowDays));
        $conflicts = [];
        if ($firstInWindow <= $lastInWindow) {
            [$start] = $this->bookingPeriod($firstInWindow, $option);
            [, $end] = $this->bookingPeriod($lastInWindow, $option);
            $conflicts = $this->availabilityConflicts($id, $start, $end, $clock);
        }
        $days = [];
        for ($day = $month; $day <= $last; $day = $day->modify('+1 day')) {
            [$start, $end] = $this->bookingPeriod($day, $option);
            $days[$day->format('Y-m-d')] = $this->periodStatus($day, $start, $end, $clock, $windowDays, $conflicts, $hostView);
        }
        return $days;
    }

    public function weeklyClosureDays(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT day_of_week FROM property_weekly_closures WHERE property_id = ?'
        );
        $stmt->execute([$id]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function availabilityConflicts(int $id, string $start, string $end, DateTimeImmutable $clock): array
    {
        $closures = $this->weeklyClosureDays($id);
        $stmt = $this->pdo->prepare(
            "SELECT start_datetime, end_datetime, 'blocked' AS status FROM blocked_dates
             WHERE property_id = ? AND start_datetime < ? AND end_datetime > ?
             UNION ALL
             SELECT r.start_datetime, r.end_datetime,
                 CASE WHEN r.status = 'pending' THEN 'held'
                      WHEN r.start_datetime <= clock.local_now THEN 'ongoing'
                      ELSE 'confirmed' END AS status
             FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
             CROSS JOIN (SELECT ? AS local_now) clock
             WHERE o.property_id = ? AND r.start_datetime < ? AND r.end_datetime > ?
             AND r.end_datetime > clock.local_now
             AND (r.status = 'confirmed' OR (r.status = 'pending' AND LEAST(r.expires_at, r.start_datetime) > clock.local_now))"
        );
        $stmt->execute([$id, $end, $start, $clock->format('Y-m-d H:i:s'), $id, $end, $start]);
        return ['closures' => $closures, 'ranges' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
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


