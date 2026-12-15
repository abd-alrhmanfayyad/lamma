<?php

class Database
{
    public function connect(): PDO
    {
        $dsn = 'mysql:host=127.0.0.1;dbname=reservation_system;charset=utf8mb4';

        return new PDO($dsn, 'root', '');
    }
}