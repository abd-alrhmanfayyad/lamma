<?php

require_once __DIR__ . '/Property.php';
require_once __DIR__ . '/../notifications/NotificationWriter.php';

class PropertyReview
{
    public const MAX_COMMENT_LENGTH = 1000;
    private const PAGE_SIZE = 3;
    private const UTC_FORMAT = 'Y-m-d H:i:s.u';
    private const BOOKING_SCOPE = 'FROM reservations r
        JOIN booking_options o ON o.id = r.booking_option_id
        JOIN properties p ON p.id = o.property_id';
    private const ELIGIBLE = "r.user_id = ? AND r.status = 'completed' AND r.end_datetime <= ? AND p.owner_id <> r.user_id";
    private const PUBLIC_SCOPE = "FROM property_reviews v JOIN properties p ON p.id = v.property_id
        WHERE p.approval_status = 'approved' AND p.is_active = 1";

    public function __construct(private PDO $pdo)
    {
    }

    public function forReservations(int $userId, array $reservationIds, DateTimeImmutable $clock): array
    {
        if (!$reservationIds) {
            return [];
        }
        $scope = self::BOOKING_SCOPE;
        $eligible = self::ELIGIBLE;
        $placeholders = implode(', ', array_fill(0, count($reservationIds), '?'));
        try {
            $stmt = $this->pdo->prepare("SELECT r.id, v.stars, v.comment, v.created_at, v.updated_at
                $scope
                LEFT JOIN property_reviews v ON v.reservation_id = r.id AND v.user_id = r.user_id AND v.property_id = p.id
                WHERE $eligible AND r.id IN ($placeholders)");
            $stmt->execute([$userId, $clock->format('Y-m-d H:i:s'), ...$reservationIds]);
        } catch (PDOException $error) {
            if ($error->getCode() === '42S02') {
                return [];
            }
            throw $error;
        }

        $entries = [];
        $editCutoff = self::editCutoff(self::utc($clock));
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = (int) $row['id'];
            unset($row['id']);
            if ($row['created_at'] === null) {
                $entries[$id] = ['review' => null, 'editable' => false];
            } else {
                $row['stars'] = (int) $row['stars'];
                $entries[$id] = ['review' => $row, 'editable' => $row['created_at'] > $editCutoff];
            }
        }
        return $entries;
    }

    public function save(int $userId, int $reservationId, string $action, string $stars, mixed $comment): string
    {
        if (!in_array($action, ['create', 'edit'], true)) {
            return 'review_unavailable';
        }
        if (!preg_match('/\A[1-5]\z/', $stars)) {
            return 'review_invalid_stars';
        }
        if (!is_string($comment) || strlen($comment) > self::MAX_COMMENT_LENGTH * 4
            || !mb_check_encoding($comment, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $comment)) {
            return 'review_invalid_comment';
        }
        $comment = str_replace(["\r\n", "\r"], "\n", $comment);
        $comment = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $comment);
        if (mb_strlen($comment, 'UTF-8') > self::MAX_COMMENT_LENGTH) {
            return 'review_invalid_comment';
        }
        $comment = $comment === '' ? null : $comment;

        try {
            $stmt = $this->pdo->prepare('SELECT o.property_id FROM reservations r
                JOIN booking_options o ON o.id = r.booking_option_id WHERE r.id = ? AND r.user_id = ?');
            $stmt->execute([$reservationId, $userId]);
            $propertyId = (int) $stmt->fetchColumn();
            if (!$propertyId) {
                return 'review_unavailable';
            }

            $this->pdo->beginTransaction();
            // Follow the same property-to-reservation lock order as other booking writes.
            $stmt = $this->pdo->prepare('SELECT id FROM properties WHERE id = ? FOR UPDATE');
            $stmt->execute([$propertyId]);
            if (!$stmt->fetchColumn()) {
                return 'review_unavailable';
            }

            $scope = self::BOOKING_SCOPE;
            $eligible = self::ELIGIBLE;
            $clock = Property::bookingClock();
            $stmt = $this->pdo->prepare("SELECT p.owner_id $scope WHERE $eligible AND p.id = ? AND r.id = ? FOR UPDATE");
            $stmt->execute([$userId, $clock->format('Y-m-d H:i:s'), $propertyId, $reservationId]);
            $ownerId = (int) $stmt->fetchColumn();
            if (!$ownerId) {
                return 'review_unavailable';
            }

            // The property and booking locks serialize review changes for this stay.
            $stmt = $this->pdo->prepare('SELECT created_at FROM property_reviews
                WHERE reservation_id = ? AND user_id = ? AND property_id = ?');
            $stmt->execute([$reservationId, $userId, $propertyId]);
            $createdAt = $stmt->fetchColumn();
            $now = self::utc(Property::bookingClock());
            $timestamp = $now->format(self::UTC_FORMAT);

            if ($action === 'create') {
                if ($createdAt !== false) {
                    return 'review_exists';
                }
                $stmt = $this->pdo->prepare('INSERT INTO property_reviews
                    (reservation_id, property_id, user_id, stars, comment, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$reservationId, $propertyId, $userId, (int) $stars, $comment, $timestamp, $timestamp]);
                $reviewId = (int) $this->pdo->lastInsertId();
                (new NotificationWriter($this->pdo))->add('review_received', (string) $reviewId, $propertyId, $reviewId, $ownerId);
                $result = 'review_created';
            } else {
                if ($createdAt === false) {
                    return 'review_unavailable';
                }
                // Editing a review never extends the original 24-hour window.
                if ($createdAt <= self::editCutoff($now)) {
                    return 'review_edit_closed';
                }
                $stmt = $this->pdo->prepare('UPDATE property_reviews SET stars = ?, comment = ?, updated_at = ?
                    WHERE reservation_id = ? AND user_id = ? AND property_id = ?');
                $stmt->execute([(int) $stars, $comment, $timestamp, $reservationId, $userId, $propertyId]);
                $result = 'review_updated';
            }
            $this->pdo->commit();
            return $result;
        } catch (PDOException $error) {
            if ($action === 'create' && (int) ($error->errorInfo[1] ?? 0) === 1062) {
                return 'review_exists';
            }
            error_log('Property review write failed: ' . $error->getCode());
            return 'review_failed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    public function ratingsForProperties(array $propertyIds): array
    {
        if (!$propertyIds) {
            return [];
        }
        $scope = self::PUBLIC_SCOPE;
        $placeholders = implode(', ', array_fill(0, count($propertyIds), '?'));
        try {
            $stmt = $this->pdo->prepare("SELECT v.property_id, AVG(v.stars) AS average, COUNT(*) AS count
                $scope AND v.property_id IN ($placeholders) GROUP BY v.property_id");
            $stmt->execute($propertyIds);
        } catch (PDOException $error) {
            if ($error->getCode() === '42S02') {
                return [];
            }
            throw $error;
        }

        $ratings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ratings[(int) $row['property_id']] = ['average' => (float) $row['average'], 'count' => (int) $row['count']];
        }
        return $ratings;
    }

    public function publicPage(int $propertyId, int $requestedPage, ?int $reviewId = null): array
    {
        $summary = ['average' => null, 'count' => 0, 'distribution' => array_fill(1, 5, 0)];
        $page = $pageCount = 1;
        $reviews = [];
        $scope = self::PUBLIC_SCOPE;
        try {
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare("SELECT v.stars, COUNT(*) AS count $scope AND v.property_id = ? GROUP BY v.stars");
            $stmt->execute([$propertyId]);
            $totalStars = 0;
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $summary['distribution'][(int) $row['stars']] = (int) $row['count'];
                $summary['count'] += (int) $row['count'];
                $totalStars += (int) $row['stars'] * (int) $row['count'];
            }
            if ($summary['count'] > 0) {
                $summary['average'] = (float) ($totalStars / $summary['count']);
                $limit = self::PAGE_SIZE;
                $pageCount = intdiv($summary['count'] + $limit - 1, $limit);
                if ($reviewId !== null) {
                    // Resolve the target page under the same snapshot as the public list.
                    $stmt = $this->pdo->prepare(
                        // Count newer reviews to find the target even after another guest posts.
                        'SELECT (SELECT COUNT(*) FROM property_reviews newer WHERE newer.property_id = target.property_id
                            AND (newer.created_at, newer.id) > (target.created_at, target.id))
                         FROM property_reviews target WHERE target.id = ? AND target.property_id = ?'
                    );
                    $stmt->execute([$reviewId, $propertyId]);
                    $position = $stmt->fetchColumn();
                    if ($position !== false) {
                        $requestedPage = intdiv((int) $position, $limit) + 1;
                    }
                }
                $page = min(max(1, $requestedPage), $pageCount);
                $offset = ($page - 1) * $limit;
                $stmt = $this->pdo->prepare("SELECT v.id, v.stars, v.comment, v.created_at $scope AND v.property_id = ?
                    ORDER BY v.created_at DESC, v.id DESC LIMIT $limit OFFSET $offset");
                $stmt->execute([$propertyId]);
                $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($reviews as &$review) {
                    $review['stars'] = (int) $review['stars'];
                }
                unset($review);
            }
            $this->pdo->commit();
        } catch (PDOException $error) {
            if ($error->getCode() !== '42S02') {
                throw $error;
            }
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
        return ['summary' => $summary, 'reviews' => $reviews, 'page' => $page, 'page_count' => $pageCount];
    }

    private static function utc(DateTimeImmutable $clock): DateTimeImmutable
    {
        return $clock->setTimezone(new DateTimeZone('UTC'));
    }

    private static function editCutoff(DateTimeImmutable $utc): string
    {
        return $utc->sub(new DateInterval('PT24H'))->format(self::UTC_FORMAT);
    }
}
