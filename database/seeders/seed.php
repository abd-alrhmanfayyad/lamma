<?php

// Keep demo operations out of web requests.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/DemoSeeder.php';

try {
    $options = getopt('', ['preview', 'apply', 'status', 'remove', 'database:', 'state-dir:', 'host:', 'port:', 'user:', 'help'], $position);
    $modes = array_keys(array_intersect_key($options, array_flip(['preview', 'apply', 'status', 'remove'])));
    if (isset($options['help'])) {
        echo 'Usage: php seed.php --preview|--apply|--status|--remove --database NAME --state-dir PRIVATE_PATH [--host HOST] [--port PORT] [--user USER]', PHP_EOL;
        exit;
    }
    if ($position !== count($argv) || count($modes) !== 1 || count(array_filter($options, 'is_array'))) {
        throw new RuntimeException('Provide exactly one demo action and valid options. See --help.');
    }
    $action = $modes[0];
    $database = $options['database'] ?? '';
    $host = $options['host'] ?? '127.0.0.1';
    $port = filter_var($options['port'] ?? 3306, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $user = $options['user'] ?? 'root';
    $stateDirectory = $options['state-dir'] ?? '';
    if (!preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $database) || !preg_match('/\A[A-Za-z0-9.:-]+\z/', $host)
        || !$port || $user === '' || $stateDirectory === '') {
        throw new RuntimeException('A database name and absolute private state directory are required. See --help.');
    }
    $root = dirname(__DIR__, 2);
    $state = new SeedState($stateDirectory, $root, $action === 'apply');
    $write = in_array($action, ['apply', 'remove'], true);
    $stateLock = $state->lock($write);
    // Read the password from the environment so it stays out of the command line.
    $password = getenv('LAMMA_SEED_DB_PASSWORD');
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4", $user, $password === false ? '' : $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
    $pdo->exec("SET time_zone = '+00:00'");
    // Different state directories can still point to the same database.
    $lockName = hash('sha256', 'lamma:demo:' . $database);
    if ($write) {
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Another demo operation holds the database lock. Try again later.');
        }
    }
    try {
        $target = ['database' => $database, 'host' => $host, 'port' => $port, 'checkout' => $root];
        (new DemoSeeder($pdo, $state, $root, $target))->$action();
    } finally {
        if ($write) {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
        if (is_resource($stateLock)) {
            fclose($stateLock);
        }
    }
} catch (PDOException $error) {
    fwrite(STDERR, 'Database operation failed (SQLSTATE ' . $error->getCode() . '). Verify the schema and demo state before retrying.' . PHP_EOL);
    exit(1);
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
