<?php

require_once __DIR__ . '/../includes/LaborMapGeocoding.php';

header('Cache-Control: private, no-store');
header('Content-Type: application/json; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
$directory = laborMapGeocodingDirectory();
if ($directory === null || laborMapGoogleKey() === null || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin'
    || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') !== 'empty'
    || ($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/json') {
    http_response_code(404);
    exit;
}
$query = json_decode(file_get_contents('php://input', false, null, 0, 80), true);
$region = $query['region'] ?? null;
$areas = array_map('laborMapRegionBounds', laborMapRegions());
if (!is_array($query) || array_keys($query) !== ['region'] || !is_string($region) || !isset($areas[$region])) {
    http_response_code(400);
    exit;
}
echo json_encode((object) laborMapGeocodingLookupRegion($directory, $region, $areas, laborMapOrganizations()), JSON_THROW_ON_ERROR);
