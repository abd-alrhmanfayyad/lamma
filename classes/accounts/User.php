<?php

class User
{
    public const INITIAL_SESSION_VERSION = 1;

    public function __construct(private PDO $pdo)
    {
    }

    public function create(string $name, string $email, string $password): ?int
    {
        // Store the password hash and use the default user role.
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, session_version) VALUES (?, ?, ?, ?)'
        );

        try {
            $stmt->execute([$name, $email, $hash, self::INITIAL_SESSION_VERSION]);
        } catch (PDOException $e) {
            // A duplicate email raises 1062 even if both sign-ups arrive together.
            $errorNumber = $e->errorInfo[1] ?? null;
            if ($errorNumber === 1062) {
                return null;
            }
            throw $e;
        }

        return (int) $this->pdo->lastInsertId();
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, password_hash, session_version, blocked_at FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findById(int $id): ?array
    {
        // Reload permissions on each request so changes take effect during an active session.
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, phone, role, can_list_properties, session_version, blocked_at FROM users WHERE id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // The pages check the account when a request starts. Check it again before writing something new,
    // because an admin can block it in between. The share lock makes a block wait for that write.
    public static function isBlocked(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT blocked_at FROM users WHERE id = ? LOCK IN SHARE MODE');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    // The role is read again on every request (findById), so a change applies without a new login.
    public function changeRole(int $adminId, int $userId, string $role): ?string
    {
        if (!in_array($role, ['admin', 'user'], true)) {
            return 'user_bad_role';
        }
        // Refusing your own account also means at least one admin always remains.
        if ($userId === $adminId) {
            return 'user_own_role';
        }
        if (!$this->findById($userId)) {
            return 'user_missing';
        }
        $stmt = $this->pdo->prepare("UPDATE users SET role = ? WHERE id = ? AND (? = 'user' OR blocked_at IS NULL)");
        $stmt->execute([$role, $userId, $role]);
        return $this->findById($userId)['role'] === $role ? null : 'user_blocked_role';
    }

    public function updateProfile(int $id, string $name, ?string $phone): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?');
        $stmt->execute([$name, $phone, $id]);
    }

    // Only the password form needs the hash for an already signed-in user.
    public function findCredentialsById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT password_hash, session_version FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function updatePassword(int $id, int $version, string $password): bool
    {
        // Only update the version we checked. Incrementing it invalidates older sessions.
        $stmt = $this->pdo->prepare(
            'UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ? AND session_version = ?'
        );
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id, $version]);
        return $stmt->rowCount() === 1;
    }
}
