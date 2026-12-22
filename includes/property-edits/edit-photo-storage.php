<?php
require_once __DIR__ . '/../../classes/property-edits/PropertyEditPhotos.php';

function editPhotos(PDO $pdo): PropertyEditPhotos
{
    return PropertyEditPhotos::forProject($pdo);
}

function cleanEditPhotos(PDO $pdo): void
{
    // A failed cleanup must not change the result of a committed edit.
    try {
        // Skip storage setup when there are no expired uploads.
        if ($pdo->query('SELECT 1 FROM property_edit_uploads WHERE expires_at <= NOW() LIMIT 1')->fetchColumn()) {
            editPhotos($pdo)->cleanExpired();
        }
    } catch (Throwable $error) {
        error_log($error->getMessage());
    }
}
