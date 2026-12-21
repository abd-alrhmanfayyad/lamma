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
            // MariaDB error 1062 means the email is already in use.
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
        $stmt = $this->pdo->prepare('SELECT id, password_hash, session_version FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, role, can_list_properties, session_version FROM users WHERE id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findCredentialsById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT password_hash, session_version FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function updatePassword(int $id, int $version, string $password): bool
    {
        // A concurrent password change makes this write stale.
        $stmt = $this->pdo->prepare(
            'UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ? AND session_version = ?'
        );
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id, $version]);
        return $stmt->rowCount() === 1;
    }
}
