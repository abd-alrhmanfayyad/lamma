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

        return new PDO($dsn, $config['username'], $config['password']);
    }
}
