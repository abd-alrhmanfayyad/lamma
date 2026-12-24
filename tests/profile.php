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
        && $row($id)['name'] === 'سارة' && $row($id)['phone'] === '+962790000000', 'profile name and phone saved');
    check($auth->updateProfile($id, 'سارة', '٠٧٩١٢٣٤٥٦٧') === null && $row($id)['phone'] === '+962791234567',
        'a phone in Arabic digits is saved in the same form');
    check($auth->updateProfile($id, 'Sara', '') === null && $row($id)['phone'] === null, 'empty phone stored as NULL');

    $saved = $row($id);
    check($auth->updateProfile($id, '', '0790000000') === 'bad_name'
        && $auth->updateProfile($id, str_repeat('a', 101), '0790000000') === 'bad_name'
        && $auth->updateProfile($id, "\xff", '0790000000') === 'bad_name'
        && $row($id) === $saved, 'empty, too long and invalid names refused');
    foreach (['07900abc00', '079000', '1111111', '0751234567', '---'] as $wrong) {
        check($auth->updateProfile($id, 'New', $wrong) === 'bad_phone' && $row($id) === $saved, "profile phone $wrong refused");
    }

    // Numbers saved before the shared rule stay as they are until the user types a new one.
    foreach (['1111111', '079 000 0000'] as $old) {
        $pdo->prepare('UPDATE users SET phone = ? WHERE id = ?')->execute([$old, $id]);
        check($auth->updateProfile($id, 'Renamed', $old) === null && $row($id)['name'] === 'Renamed'
            && $row($id)['phone'] === $old, "changing only the name keeps the old phone $old");
        check($auth->updateProfile($id, 'Sara', '2222222') === 'bad_phone' && $row($id)['phone'] === $old,
            'a new phone must follow the rule');
    }
    check($auth->updateProfile($id, 'Sara', '') === null && $row($id)['phone'] === null, 'an old phone can be removed');

    check($row($other) === $otherBefore, 'other users are unchanged');
    check(array_diff_key($row($id), ['name' => 1, 'phone' => 1])
        === array_diff_key($before, ['name' => 1, 'phone' => 1]), 'email, role and password are unchanged');
} finally {
    $pdo->rollBack();
}
