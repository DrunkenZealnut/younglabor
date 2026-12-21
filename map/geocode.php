<?php

require_once __DIR__ . '/../includes/LaborMapGeocoding.php';

header('Cache-Control: private, no-store');
header('Content-Type: application/json; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
if (laborMapGeocodingMode() !== 'server' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin'
    || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') !== 'empty'
    || ($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/json') {
    http_response_code(404);
    exit;
}
$directory = laborMapGeocodingDirectory();
if ($directory === null) {
    http_response_code(404);
    exit;
}
$body = file_get_contents('php://input', false, null, 0, 2049);
$query = is_string($body) && strlen($body) <= 2048 ? json_decode($body, true) : null;
$region = $query['region'] ?? null;
$ids = $query['ids'] ?? null;
$areas = array_map('laborMapRegionBounds', laborMapRegions());
if (!is_array($query) || array_diff(array_keys($query), ['region', 'ids']) || !is_string($region) || !isset($areas[$region])
    || (array_key_exists('ids', $query) && (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > 50))) {
    http_response_code(400);
    exit;
}
foreach ($ids ?? [] as $id) {
    if (!is_string($id) || !preg_match('/\A[A-Za-z0-9-]{2,64}\z/', $id)) {
        http_response_code(400);
        exit;
    }
}
$result = laborMapGeocodingLookupRegion($directory, $region, $areas, laborMapOrganizations(), $ids === null ? null : array_values(array_unique($ids)));
if ($result['status'] === 'invalid') http_response_code(400);
echo json_encode($result, JSON_THROW_ON_ERROR);
