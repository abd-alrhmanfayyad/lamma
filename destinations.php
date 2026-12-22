<?php
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/properties/Property.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    // Suggestions come from the same public listings visitors can open.
    $property = new Property((new Database())->connect());
    echo json_encode($property->destinations(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (PDOException | JsonException $error) {
    error_log($error->getMessage());
    http_response_code(503);
    echo '[]';
}
