<?php
/**
 * Sends one photo of an edit request that is not published yet.
 *
 * @var PDO $pdo
 * @var array $user
 */

require_once __DIR__ . '/../includes/property-edits/edit-setup.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
session_write_close();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    // Resolve the photo through the signed-in account before reading any bytes.
    $file = $id ? editPhotos($pdo)->findForUser($id, (int) $user['id']) : null;
    $stream = $file ? @fopen($file['path'], 'rb') : false;
} catch (Throwable $error) {
    error_log($error->getMessage());
    $stream = false;
}
if (!$stream || !isset($file)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $file['mime']);
header('Content-Length: ' . $file['size']);
fpassthru($stream);
fclose($stream);
