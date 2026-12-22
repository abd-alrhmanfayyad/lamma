<?php
/**
 * @var string $locale
 * @var PDO $pdo
 */

$hostDestination = 'host-properties';
require_once __DIR__ . '/../setup/host.php';
require_once __DIR__ . '/../../classes/property-edits/PropertyEditRequest.php';
require_once __DIR__ . '/edit-photo-storage.php';

$lang = array_merge($lang, require __DIR__ . "/../../languages/property_requests_$locale.php");
$edits = new PropertyEditRequest($pdo);
$editHistory = new PropertyEditHistory($pdo);
$editReady = $editHistory->isReady();
// Some host pages can still work without the edit history tables.
if (!$editReady && empty($allowMissingEditTables)) {
    http_response_code(503);
    showPageError($lang['edit_unavailable']);
}
