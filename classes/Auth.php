<?php

class Auth
{
    public function __construct(private User $users)
    {
    }

    // Registration and login return an error key or null on success.
    public function register(string $name, string $email, string $password, string $confirm): ?string
    {
        if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
            return 'bad_name';
        }
        if (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'bad_email';
        }
        if (mb_strlen($password, 'UTF-8') < 8) {
            return 'bad_password';
        }
        if (strlen($password) > 72) {
            return 'password_too_long';
        }
        if (str_contains($password, "\0")) {
            return 'invalid_password_character';
        }
        if ($password !== $confirm) {
            return 'mismatch';
        }

        $id = $this->users->create($name, $email, $password);
        if ($id === null) {
            return 'existing';
        }
        $this->startUserSession($id);
        return null;
    }

    public function login(string $email, string $password): ?string
    {
        $user = $this->users->findByEmail($email);
        if ($user === null) {
            return 'invalid';
        }

        if (strlen($password) > 72 || str_contains($password, "\0")) {
            return 'invalid';
        }

        if (!password_verify($password, $user['password_hash'])) {
            return 'invalid';
        }

        $this->startUserSession((int) $user['id']);
        return null;
    }

    private function startUserSession(int $id): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $id;
        unset($_SESSION['csrf']);
    }

    public function currentUser(): ?array
    {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }
        return $this->users->findById($_SESSION['user_id']);
    }

    public function logout(): void
    {
        // Clear the account data but keep the language.
        $locale = $_SESSION['lang'] ?? 'ar';
        $_SESSION = ['lang' => $locale];
        session_regenerate_id(true);
    }
}
