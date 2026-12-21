<?php
require_once __DIR__ . '/../includes/LaborMap.php';
require_once __DIR__ . '/../includes/LaborMapGeocoding.php';

$geocodingMode = laborMapGeocodingMode();
$key = $geocodingMode === 'browser' ? laborMapBrowserGeocodingKey() : laborMapGoogleKey();
header('Cache-Control: private, no-store');
header('Permissions-Policy: geolocation=()');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: frame-ancestors 'self'; sandbox allow-scripts; base-uri 'none'; object-src 'none'");
if ($key === null || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin'
    || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') !== 'iframe') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/WorkPresenter.php';
$apiSource = 'https://maps.googleapis.com/maps/api/js?' . http_build_query([
    'key' => $key, 'loading' => 'async', 'callback' => 'younglaborGoogleInit', 'v' => 'quarterly',
    'language' => 'ko', 'region' => 'KR', 'auth_referrer_policy' => 'origin',
], '', '&', PHP_QUERY_RFC3986);
$catalog = laborMapOrganizations();
$approved = $geocodingMode === 'server' ? laborMapGeocodingApproved(laborMapGeocodingDirectory(), $catalog) : [];
$pinData = ['areas' => array_map('laborMapRegionBounds', laborMapRegions()),
    'pins' => laborMapGoogleCatalog($catalog), 'candidates' => []];
foreach (laborMapGeocodingCandidates($catalog) as $id => $entry) {
    if (isset($approved[$id])) $pinData['candidates'][$id] = ['name' => $entry['name'], 'region' => $entry['regions'][0]];
}
if ($geocodingMode === 'browser') $pinData['candidates'] = laborMapBrowserGeocodingCandidates($catalog);
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>지역별 방문 장소 Google 지도</title>
    <style>
        html, body, main { height: 100%; margin: 0; }
        .visit-pin { position: absolute; transform: translate(-50%, -50%); min-width: 44px; height: 44px;
            padding: 0; border: 0; background: transparent; cursor: pointer; font: 700 14px system-ui, sans-serif; }
        .visit-pin span { display: grid; place-items: center; box-sizing: border-box; min-width: 22px; width: max-content;
            height: 22px; margin: auto; padding: 0 4px; border: 2px solid white; border-radius: 50%;
            color: white; background: #430086; box-shadow: 0 0 0 1px #430086; pointer-events: none; }
        .visit-pin[data-group] span { min-width: 30px; height: 30px; }
        .visit-pin[aria-pressed="true"] { z-index: 1; }
        .visit-pin[aria-pressed="true"] span, .visit-pin:hover span { color: #111; background: #cee84f; }
        .visit-pin:focus-visible { outline: 2px solid #430086; outline-offset: -3px; border-radius: 50%; }
    </style>
</head>
<body>
<main id="google-region" data-map-source="<?php echo publicEscape($apiSource); ?>" aria-label="지역별 방문 장소 Google 지도"></main>
<script type="application/json" id="google-regional-points"><?php
    echo json_encode($pinData, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
?></script>
<script src="<?php echo publicEscape(assetUrl('assets/js/labor-map-pins.js')); ?>" defer></script>
<?php if ($geocodingMode === 'browser'): ?>
<script src="<?php echo publicEscape(assetUrl('assets/js/labor-map-geocoder.js')); ?>" defer></script>
<?php endif; ?>
<script src="<?php echo publicEscape(assetUrl('assets/js/labor-map-google.js')); ?>" defer></script>
</body>
</html>
