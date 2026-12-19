<?php
$hostDestination = 'host-properties';
require_once __DIR__ . '/host.php';
require_once __DIR__ . '/../classes/PropertyEditRequest.php';
require_once __DIR__ . '/edit-photo-storage.php';

$lang = array_merge($lang, require __DIR__ . "/../languages/property_requests_$locale.php");
$edits = new PropertyEditRequest($pdo);
$editReady = $edits->isReady();
if (!$editReady && empty($allowMissingEditTables)) {
    http_response_code(503);
    showPageError($lang['edit_unavailable']);
}
