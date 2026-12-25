<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/check.php';

// The sign-in tests need a session, but no cookie.
session_start(['use_cookies' => false, 'cache_limiter' => '']);

// Never accept a database name or reuse an existing database.
$server = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', getenv('LAMMA_TEST_USER') ?: 'root',
    getenv('LAMMA_TEST_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'lamma_test_' . bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE $database CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $server->exec("USE $database");
    check($server->query('SELECT DATABASE()')->fetchColumn() === $database, 'isolated database selected');
    $server->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    check((int) $server->query("SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'")->fetchColumn() === 23, 'application tables');
    check((int) $server->query('SELECT COUNT(*) FROM information_schema.triggers
        WHERE trigger_schema = DATABASE()')->fetchColumn() === 7, 'database triggers');
    check((int) $server->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0, 'no preinstalled accounts');
    check($server->query('SELECT name_ar FROM categories WHERE id = 1')->fetchColumn() === 'شاليهات'
        && (int) $server->query('SELECT COUNT(*) FROM categories')->fetchColumn() === 4
        && (int) $server->query('SELECT COUNT(*) FROM amenities')->fetchColumn() === 8, 'bilingual reference data');

    if (($argv[1] ?? '') === '--benchmark') {
        (static function (PDO $pdo): void {
            require __DIR__ . '/benchmark.php';
        })($server);
        return;
    }

    require __DIR__ . '/site.php';
    require __DIR__ . '/photos.php';
    require __DIR__ . '/phone.php';
    require __DIR__ . '/amounts.php';
    // Keep fixture variables local. Run checkout last because it shadows tables.
    (static function (PDO $pdo): void {
        require __DIR__ . '/admin.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/profile.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/featured.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/search.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/pagination.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/lists.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/reservations.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/admin-properties.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/guest-cancel.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/change-date.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/map.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/cities.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/language.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/admin-calendar.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/block-users.php';
    })($server);
    (static function (PDO $pdo): void {
        require __DIR__ . '/save-listing.php';
    })($server);
    (static function (PDO $testConnection): void {
        require __DIR__ . '/sandbox-checkout.php';
    })($server);
} finally {
    // Always drop the temporary database, even when a check fails.
    $server->exec("DROP DATABASE $database");
    session_destroy();
    echo "Removed $database\n";
}
