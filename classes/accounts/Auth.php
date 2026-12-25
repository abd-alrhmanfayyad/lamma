<?php

require_once __DIR__ . '/../PhoneNumber.php';

class Auth
{
    // Visible ASCII only, shared by PHP and the HTML password fields.
    public const NEW_PASSWORD_PATTERN = '[!-~]{8,72}';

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
        $error = $this->newPasswordError($password, $confirm);
        if ($error !== null) {
            return $error;
        }

        $id = $this->users->create($name, $email, $password);
        if ($id === null) {
            return 'existing';
        }
        $this->startUserSession($id, User::INITIAL_SESSION_VERSION);
        return null;
    }

    public function login(string $email, string $password): ?string
    {
        $user = $this->users->findByEmail($email);
        // Show the same error for an unknown email and a wrong password.
        if ($user === null || !$this->passwordMatches($password, $user['password_hash'])) {
            return 'invalid';
        }
        // Only the owner of the password learns that the account is blocked.
        if ($user['blocked_at'] !== null) {
            return 'blocked';
        }

        $this->startUserSession((int) $user['id'], (int) $user['session_version']);
        return null;
    }

    public function updateProfile(int $id, string $name, string $phone): ?string
    {
        if (!mb_check_encoding($name, 'UTF-8') || $name === '' || mb_strlen($name, 'UTF-8') > 100) {
            return 'bad_name';
        }
        // The form always sends the phone. If the user did not change it, keep an older number exactly as it was saved.
        $savedPhone = $this->users->findById($id)['phone'] ?? null;
        if ($phone === '') {
            $phone = null;
        } elseif ($phone !== $savedPhone) {
            $phone = PhoneNumber::clean($phone);
            if ($phone === null) {
                return 'bad_phone';
            }
        }

        $this->users->updateProfile($id, $name, $phone);
        return null;
    }

    public function changePassword(string $currentPassword, string $password, string $confirm): ?string
    {
        $id = $_SESSION['user_id'] ?? null;
        $version = $_SESSION['session_version'] ?? null;
        $credentials = $id === null || $version === null ? null : $this->users->findCredentialsById($id);
        if ($credentials === null || (int) $credentials['session_version'] !== $version) {
            $this->logout();
            return 'password_session_expired';
        }

        if (!$this->passwordMatches($currentPassword, $credentials['password_hash'])) {
            return 'incorrect_current_password';
        }

        $error = $this->newPasswordError($password, $confirm);
        if ($error !== null) {
            return $error;
        }
        if ($this->passwordMatches($password, $credentials['password_hash'])) {
            return 'same_password';
        }

        // If the session ID can't be renewed, leave the password unchanged.
        $this->rotateSession();
        if (!$this->users->updatePassword($id, $version, $password)) {
            $this->logout();
            return 'password_session_expired';
        }
        // Only this session gets the new version saved by updatePassword().
        $_SESSION['session_version'] = $version + 1;
        return null;
    }

    private function newPasswordError(string $password, string $confirm): ?string
    {
        if (!preg_match('/\A' . self::NEW_PASSWORD_PATTERN . '\z/', $password)) {
            return 'bad_password';
        }
        return $password === $confirm ? null : 'mismatch';
    }

    private function passwordMatches(string $password, string $hash): bool
    {
        // Reject long inputs before verification to avoid matching only the first 72 bytes.
        return strlen($password) <= 72 && !str_contains($password, "\0") && password_verify($password, $hash);
    }

    private function startUserSession(int $id, int $version): void
    {
        $this->rotateSession();
        $_SESSION['user_id'] = $id;
        $_SESSION['session_version'] = $version;
    }

    private function rotateSession(): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Unable to rotate the session.');
        }
        // account.php generates a fresh token on the next request.
        unset($_SESSION['csrf']);
    }

    public function currentUser(): ?array
    {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }
        $version = $_SESSION['session_version'] ?? null;
        $user = $version === null ? null : $this->users->findById($_SESSION['user_id']);
        // A password change on another device makes this session stale. A block ends it too.
        if ($user === null || (int) $user['session_version'] !== $version || $user['blocked_at'] !== null) {
            $this->logout();
            return null;
        }
        unset($user['session_version'], $user['blocked_at']);
        return $user;
    }

    public function logout(): void
    {
        // Clear the account data but keep the language.
        $locale = $_SESSION['lang'] ?? 'ar';
        $_SESSION = ['lang' => $locale];
        session_regenerate_id(true);
    }
}
