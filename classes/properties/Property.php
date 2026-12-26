<?php

require_once __DIR__ . '/PropertyAvailability.php';

class Property
{
    public const DEFAULT_BOOKING_WINDOW = 10;
    public const MAX_BOOKING_WINDOW = 65535;
    // The only accepted sort values. They use the price and rating shown on the cards, and ties go to the newest place.
    // MariaDB treats NULL as the lowest value, so only the ascending price must move places without a price to the end.
    public const SORTS = [
        'newest' => 'p.id DESC',
        'price_low' => 'price IS NULL, price, p.id DESC',
        'price_high' => 'price DESC, p.id DESC',
        'rating' => '(SELECT ROUND(AVG(r.stars), 1) FROM property_reviews r WHERE r.property_id = p.id) DESC, p.id DESC',
    ];
    public const PAGE_SIZE = 12;
    // Two columns for the lists of places. The query must call the table properties "p".
    public const COVER_PHOTO_SQL = '(SELECT image_path FROM property_images WHERE property_id = p.id
        ORDER BY is_main DESC, id LIMIT 1)';
    public const LOWEST_PRICE_SQL = '(SELECT MIN(price) FROM booking_options WHERE property_id = p.id AND is_active = 1)';

    public function __construct(private PDO $pdo)
    {
    }

    public function getVisible(?int $categoryId = null, array $filters = [], ?int $favoriteUserId = null): array
    {
        $params = [];
        $favoritesJoin = '';
        $order = self::SORTS[$filters['sort'] ?? 'newest'] ?? self::SORTS['newest'];
        $optionJoin = '';
        // Without a selected type, the card shows the lowest active rate.
        $price = self::LOWEST_PRICE_SQL . ' AS price';
        $day = isset($filters['date']) ? self::bookingDate($filters['date']) : null;
        if (isset($filters['date']) && (!$day || !isset($filters['type']))) {
            return [];
        }
        if (isset($filters['type'])) {
            // Each property has at most one option per booking type.
            $optionJoin = 'JOIN booking_options o ON o.property_id = p.id AND o.is_active = 1 AND o.booking_type = ?';
            $params[] = $filters['type'];
            $price = $day ? 'o.price, o.booking_type, o.check_in, o.check_out' : 'o.price';
        }

        if ($favoriteUserId !== null) {
            $favoritesJoin = 'JOIN favorites f ON f.property_id = p.id AND f.user_id = ?';
            $order = 'f.created_at DESC, p.id DESC';
            $params[] = $favoriteUserId;
        }

        $photo = self::COVER_PHOTO_SQL;
        $sql = "SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.capacity, p.booking_window_days,
                       c.name_ar AS category_ar, c.name_en AS category_en, $photo AS image_path, $price
                FROM properties p
                JOIN categories c ON c.id = p.category_id
                $optionJoin
                $favoritesJoin
                WHERE p.approval_status = 'approved' AND p.is_active = 1";

        if ($categoryId !== null) {
            $sql .= " AND p.category_id = ?";
            $params[] = $categoryId;
        }

        if (isset($filters['city'])) {
            $sql .= ' AND ' . self::containsText('p.name_ar, p.name_en, p.city_ar, p.city_en');
            $params[] = self::searchText($filters['city']);
        }

        if (isset($filters['guests'])) {
            $sql .= " AND p.capacity >= ?";
            $params[] = $filters['guests'];
        }

        $clock = $day ? self::bookingClock() : null;
        if ($clock) {
            $today = $clock->setTime(0, 0);
            if ($day < $today) {
                return [];
            }
            $sql .= " AND p.booking_window_days >= ?";
            $params[] = $today->diff($day)->days;
        }

        $stmt = $this->pdo->prepare($sql . " ORDER BY $order");
        $stmt->execute($params);
        $places = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$clock || !$places) {
            return $places;
        }
        // Check exact times only for the listings that passed the search filters.
        return (new PropertyAvailability($this->pdo))->filterAvailable($places, $day, $clock);
    }

    // Split the list in PHP, not with LIMIT in the SQL. A date search removes booked places after the query,
    // so LIMIT would give short pages and a wrong page count.
    public static function pageOf(array $places, mixed $requested): array
    {
        $pageCount = max(1, (int) ceil(count($places) / self::PAGE_SIZE));
        // Anything that is not a positive number shows page 1.
        $page = is_string($requested) && ctype_digit($requested) ? max(1, (int) $requested) : 1;
        $page = min($page, $pageCount);
        $offset = ($page - 1) * self::PAGE_SIZE;
        // Keep null paths so a missing photo still has a place in the preview.
        return [
            'places' => array_slice($places, $offset, self::PAGE_SIZE),
            'page' => $page,
            'page_count' => $pageCount,
            'previous_photos' => $page > 1 ? array_column(array_slice($places, $offset - self::PAGE_SIZE, 2), 'image_path') : [],
            'next_photos' => array_column(array_slice($places, $offset + self::PAGE_SIZE, 2), 'image_path'),
        ];
    }

    // Builds the SQL for "one of these columns contains the text". Its one parameter comes from searchText().
    // The home page and the admin pages use it, so they all follow the same Arabic spelling rules.
    public static function containsText(string $columns): string
    {
        // The line breaks keep a match inside one column.
        return self::plainArabic("CONCAT_WS('\n', $columns)") . ' LIKE ' . self::plainArabic('?');
    }

    // Escapes the LIKE wildcards, so a typed % or _ only matches itself.
    public static function searchText(string $text): string
    {
        return '%' . addcslashes($text, '\\%_') . '%';
    }

    // Builds SQL that removes common spelling differences, so "اربد" finds "إربد" and "عمان" finds "عمّان".
    // LIKE compares letter by letter, so it needs this even for the marks that = ignores.
    private static function plainArabic(string $sql): string
    {
        $sql = "REGEXP_REPLACE($sql, '[أإآ]', 'ا')";
        $sql = "REPLACE(REPLACE($sql, 'ة', 'ه'), 'ى', 'ي')";
        // Tatweel, then tashkeel.
        return "REGEXP_REPLACE($sql, '[\u{0640}\u{064B}-\u{065F}\u{0670}]', '')";
    }

    // Featured = best rated first, then newest; properties without reviews have a NULL rating and MariaDB sorts them last.
    public function getFeatured(int $limit = 5): array
    {
        [$photo, $price] = [self::COVER_PHOTO_SQL, self::LOWEST_PRICE_SQL];
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en, $photo AS image_path, $price AS price,
                    (SELECT AVG(r.stars) FROM property_reviews r WHERE r.property_id = p.id) AS rating
             FROM properties p
             WHERE p.approval_status = 'approved' AND p.is_active = 1
                   AND EXISTS (SELECT 1 FROM property_images WHERE property_id = p.id)
             ORDER BY rating DESC, p.id DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function destinations(): array
    {
        $photo = self::COVER_PHOTO_SQL;
        $stmt = $this->pdo->query(
            "SELECT p.id, p.name_ar, p.name_en, p.city_ar, p.city_en, $photo AS image_path
             FROM properties p
             WHERE p.approval_status = 'approved' AND p.is_active = 1
             ORDER BY p.id DESC"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Anyone can open this page, and everyone sees the exact place on its map.
    public function findVisible(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.category_id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.address_ar, p.address_en,
                    p.description_ar, p.description_en, p.capacity, p.deposit_percentage, p.booking_window_days,
                    p.latitude, p.longitude,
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
                    ROUND(o.price * p.deposit_percentage * 0.01, 2) AS deposit_amount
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
        // PHP can roll February 30 into March, so compare with the input.
        return $parsed && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }

    public static function bookingWindowDays(string $input): ?int
    {
        return ctype_digit($input) && $input >= 1 && $input <= self::MAX_BOOKING_WINDOW ? (int) $input : null;
    }
}
