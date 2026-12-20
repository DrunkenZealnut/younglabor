<?php
require_once __DIR__ . '/../includes/LaborMap.php';

$key = laborMapGoogleKey();
$point = null;
if ($key !== null && is_string($_GET['id'] ?? null)) {
    foreach (laborMapOrganizations() as $entry) {
        if ($entry['id'] === $_GET['id'] && $entry['channel'] === 'consult') {
            $point = $entry['point'];
            break;
        }
    }
}
header('Cache-Control: private, no-store');
header('Permissions-Policy: geolocation=()');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: frame-ancestors 'self'; sandbox allow-scripts; base-uri 'none'; object-src 'none'");
if ($point === null) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/WorkPresenter.php';
$apiSource = 'https://maps.googleapis.com/maps/api/js?' . http_build_query([
    'key' => $key, 'loading' => 'async', 'callback' => 'younglaborGoogleInit', 'v' => 'quarterly',
    'language' => 'ko', 'region' => 'KR', 'auth_referrer_policy' => 'origin',
], '', '&', PHP_QUERY_RFC3986);
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>방문 건물 주변 지도</title>
    <style>html, body, main { height: 100%; margin: 0; }</style>
</head>
<body>
<main id="google-building" data-map-source="<?php echo publicEscape($apiSource); ?>" data-lat="<?php echo $point['lat']; ?>" data-lon="<?php echo $point['lon']; ?>" aria-label="방문 건물 주변 Google 지도"></main>
<script src="<?php echo publicEscape(assetUrl('assets/js/labor-map-google.js')); ?>" defer></script>
</body>
</html>
