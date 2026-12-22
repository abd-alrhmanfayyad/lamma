<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/accounts/User.php';
require_once __DIR__ . '/../classes/accounts/Auth.php';

$auth = new Auth(new User($pdo));
$pdo->beginTransaction();
try {
    $addUser = static function (string $email) use ($pdo): int {
        $pdo->prepare("INSERT INTO users (name, email, password_hash) VALUES ('Test', ?, 'x')")->execute([$email]);
        return (int) $pdo->lastInsertId();
    };
    $row = static function (int $id) use ($pdo): array {
        $stmt = $pdo->prepare('SELECT name, phone, email, role, password_hash FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    };
    $id = $addUser('profile@example.test');
    $other = $addUser('other@example.test');
    $otherBefore = $row($other);
    $before = $row($id);

    check($auth->updateProfile($id, 'سارة', '+962 79 000 0000') === null
        && $row($id)['name'] === 'سارة' && $row($id)['phone'] === '+962 79 000 0000', 'profile name and phone saved');
    check($auth->updateProfile($id, 'Sara', '') === null && $row($id)['phone'] === null, 'empty phone stored as NULL');

    $saved = $row($id);
    check($auth->updateProfile($id, '', '0790000000') === 'bad_name'
        && $auth->updateProfile($id, str_repeat('a', 101), '0790000000') === 'bad_name'
        && $auth->updateProfile($id, "\xff", '0790000000') === 'bad_name'
        && $row($id) === $saved, 'empty, too long and invalid names refused');
    check($auth->updateProfile($id, 'New', '07900abc00') === 'bad_phone'
        && $auth->updateProfile($id, 'New', '079000') === 'bad_phone'
        && $row($id) === $saved, 'letters and too short phone refused');

    check($row($other) === $otherBefore, 'other users are unchanged');
    check(array_diff_key($row($id), ['name' => 1, 'phone' => 1])
        === array_diff_key($before, ['name' => 1, 'phone' => 1]), 'email, role and password are unchanged');
} finally {
    $pdo->rollBack();
}
