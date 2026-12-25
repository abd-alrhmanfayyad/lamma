<?php

require_once __DIR__ . '/../PhoneNumber.php';
require_once __DIR__ . '/../reservations/Reservation.php';

// The admin users page: the list with its search, and blocking an account.
class AdminUser
{
    public const PAGE_SIZE = 20;

    public function __construct(private PDO $pdo)
    {
    }

    public function count(string $search): int
    {
        [$where, $params] = $this->matching($search);
        return (int) $this->query("SELECT COUNT(*) FROM users $where", $params)->fetchColumn();
    }

    public function getPage(string $search, int $page, DateTimeImmutable $clock): array
    {
        [$where, $params] = $this->matching($search);
        $upcoming = Reservation::CANCELLABLE_SQL;
        $now = $clock->format('Y-m-d H:i:s');
        $limit = self::PAGE_SIZE;
        $offset = ($page - 1) * $limit;
        return $this->query(
            "SELECT id, name, email, phone, role, blocked_at, created_at,
                (SELECT COUNT(*) FROM reservations WHERE user_id = users.id) AS reservation_count,
                (SELECT COUNT(*) FROM reservations WHERE user_id = users.id AND $upcoming) AS upcoming_as_guest,
                (SELECT COUNT(*) FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
                 JOIN properties p ON p.id = o.property_id
                 WHERE p.owner_id = users.id AND $upcoming) AS upcoming_as_host
             FROM users $where ORDER BY id LIMIT $limit OFFSET $offset",
            [$now, $now, $now, $now, ...$params]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // The search is part of a name, an email or a phone number.
    private function matching(string $search): array
    {
        if ($search === '') {
            return ['', []];
        }
        $where = Property::containsText('name, email');
        $params = [Property::searchText($search)];
        $phone = $this->phoneDigits($search);
        if ($phone !== '') {
            $where .= " OR REGEXP_REPLACE(phone, '[^0-9]', '') LIKE ?";
            $params[] = "%$phone%";
        }
        return ["WHERE ($where)", $params];
    }

    // 079..., +96279... and 0096279... are the same number, so keep only the part they share.
    private function phoneDigits(string $search): string
    {
        $search = PhoneNumber::englishDigits($search);
        if (!preg_match('/\A[0-9+()\[\]\s-]+\z/u', $search)) {
            return '';
        }
        return preg_replace('/\A(?:00)?(?:962)?0?/', '', preg_replace('/[^0-9]/', '', $search));
    }

    // Returns null when the account is blocked, otherwise a language key.
    // Ask Stripe about the payments of the guest only after this: SandboxCheckout::settleBlocked().
    public function block(int $adminId, int $userId, DateTimeImmutable $clock): ?string
    {
        if ($userId === $adminId) {
            return 'user_block_self';
        }
        try {
            $this->pdo->beginTransaction();
            // Bookings and payments lock the listing before the account. The same order here avoids a deadlock.
            $this->query('SELECT id FROM properties WHERE owner_id = ? FOR UPDATE', [$userId]);
            // Read both roles again, because they can change while the page is open.
            $roles = $this->query('SELECT id, role FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE',
                [$adminId, $userId])->fetchAll(PDO::FETCH_KEY_PAIR);
            if (($roles[$adminId] ?? null) !== 'admin') {
                return 'admin_only';
            }
            if (!isset($roles[$userId])) {
                return 'user_missing';
            }
            if ($roles[$userId] === 'admin') {
                return 'user_block_admin';
            }
            // The new version ends every open session, also when the account is unblocked a minute later.
            $this->query('UPDATE users SET blocked_at = ?, session_version = session_version + 1
                WHERE id = ? AND blocked_at IS NULL', [$clock->format('Y-m-d H:i:s'), $userId]);
            $this->query('UPDATE properties SET is_active = 0 WHERE owner_id = ?', [$userId]);
            $this->pdo->commit();
            return null;
        } catch (PDOException $error) {
            error_log($error->getMessage());
            return 'user_not_saved';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    // The listings stay inactive. An admin turns them on again one by one.
    public function unblock(int $userId): ?string
    {
        $this->query('UPDATE users SET blocked_at = NULL WHERE id = ?', [$userId]);
        return $this->query('SELECT 1 FROM users WHERE id = ?', [$userId])->fetchColumn() ? null : 'user_missing';
    }

    private function query(string $sql, array $params): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
}
