<?php

class Database
{
    public function connect(): PDO
    {
        $file = __DIR__ . '/../config/database.local.php';
        if (!is_file($file)) {
            throw new RuntimeException('Copy config/database.example.php to config/database.local.php and configure the database.');
        }

        // A second connect() still needs the settings array, so use require here.
        $config = require $file;
        $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']};charset=utf8mb4";

        $pdo = new PDO($dsn, $config['username'], $config['password']);
        // A server often runs on UTC. Amman is UTC+3 all year, so the dates MariaDB fills in match the rest of the site.
        $pdo->exec("SET time_zone = '+03:00'");
        return $pdo;
    }
}
