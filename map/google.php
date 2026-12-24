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
$baseline = laborMapOrganizations();
$reviewedOffices = laborMapOffices($baseline);
[$catalog, $offices] = laborMapWithReviewedVisits($baseline, $reviewedOffices);
$approved = $geocodingMode === 'server' ? laborMapGeocodingApproved(laborMapGeocodingDirectory(), $baseline) : [];
$pinData = ['areas' => array_map('laborMapRegionBounds', laborMapRegions()),
    'pins' => laborMapGoogleCatalog($catalog, $offices), 'candidates' => [],
    'orgLabels' => array_map(static fn ($type) => $type['label'], laborMapOrgTypes())];
foreach (laborMapGeocodingCandidates($baseline) as $id => $entry) {
    if (isset($approved[$id])) $pinData['candidates'][$id] = ['name' => $entry['name'], 'region' => $entry['regions'][0]];
}
if ($geocodingMode === 'browser') $pinData['candidates'] = laborMapBrowserGeocodingCandidates($baseline, $reviewedOffices);
$mappedPins = $pinData['pins'] + $pinData['candidates'];
$pinData['orgTypes'] = array_intersect_key(array_column($catalog, 'orgType', 'id'), $mappedPins);
$pinData['logos'] = [];
foreach ($catalog as $entry) {
    if ($entry['logo'] === '' || !isset($mappedPins[$entry['id']])) continue;
    $logoPath = laborMapLogoRelativePath($entry['logo']);
    if ($logoPath !== null) $pinData['logos'][$entry['id']] = assetUrl($logoPath);
}
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>지역별 노동인권 기관 Google 지도</title>
    <style>
        <?php echo laborMapOrgTypeCss(); ?>

        html, body { height: 100%; margin: 0; }
        body { position: relative; overflow: hidden; }
        main { height: 100%; }
        [hidden] { display: none !important; }
        .map-place-pin { position: absolute; transform: translate(-50%, -50%); min-width: 44px; height: 44px;
            padding: 0; border: 0; background: transparent; cursor: pointer; font: 700 14px system-ui, sans-serif; }
        .map-place-pin span { display: grid; place-items: center; box-sizing: border-box; min-width: 22px; width: max-content;
            height: 22px; margin: auto; padding: 0 4px; border: 2px solid white; border-radius: 50%;
            color: var(--org-ink); background: var(--org-color); box-shadow: 0 0 0 1px #111; pointer-events: none; }
        .office-pin span { border-radius: 3px; }
        .mixed-pin span { border-radius: 5px; border-color: #d5f4ec; }
        .map-place-pin[data-group] span { min-width: 30px; height: 30px; }
        .map-place-pin[data-org-type="mixed"] span { min-width: 34px; height: 34px; padding: 0 1px; border: 5px solid transparent;
            background: linear-gradient(#fff, #fff) padding-box, var(--org-mix) border-box; box-shadow: 0 0 0 2px #fff, 0 0 0 3px #111; }
        .map-place-pin:hover { z-index: 5; }
        .map-place-pin:hover span { transform: scale(1.1); box-shadow: 0 0 0 1px #111, 0 0 0 4px #cee84f, 0 0 0 5px #111; }
        .map-place-pin:is([aria-pressed="true"], .is-selected) { z-index: 10; }
        .map-place-pin:is([aria-pressed="true"], .is-selected) span {
            transform: scale(1.26);
            box-shadow: 0 0 0 2px #111, 0 0 0 5px #cee84f, 0 0 0 8px #430086, 0 0 0 9.5px #fff;
        }
        .map-place-pin.has-logo:not([data-group]) span { width: 30px; min-width: 30px; height: 30px; padding: 2px;
            border: 2.5px solid var(--org-color); background: #fff;
            box-shadow: 0 0 0 1px #111, 0 1px 3px rgba(0, 0, 0, .24); overflow: hidden; }
        .map-place-pin.office-pin.has-logo:not([data-group]) span { border-radius: 5px; }
        .map-place-pin.has-logo:not([data-group]) img { display: block; width: 100%; height: 100%; object-fit: contain; pointer-events: none; }
        .map-place-pin.has-logo:not([data-group]):hover span {
            transform: scale(1.1);
            box-shadow: 0 0 0 1px #111, 0 0 0 4px #cee84f, 0 0 0 5px #111;
        }
        .map-place-pin.has-logo:not([data-group]):is([aria-pressed="true"], .is-selected) span {
            transform: scale(1.26);
            box-shadow: 0 0 0 2px #111, 0 0 0 5px #cee84f, 0 0 0 8px #430086, 0 0 0 9.5px #fff;
        }
        .map-place-pin:focus-visible { outline: 2px solid #430086; outline-offset: -3px; border-radius: 50%; }
        .map-pin-tooltip {
            position: absolute;
            z-index: 20;
            box-sizing: border-box;
            width: max-content;
            max-width: min(16.5rem, calc(100% - 16px));
            padding: .42rem .62rem;
            border: 1px solid #111;
            border-inline-start: 3px solid #cee84f;
            outline: 1px solid rgba(255, 255, 255, .85);
            background: #111;
            color: #fff;
            font: 650 .8125rem/1.38 Pretendard, system-ui, -apple-system, 'Apple SD Gothic Neo', 'Noto Sans KR', sans-serif;
            letter-spacing: -.015em;
            pointer-events: none;
            user-select: none;
            overflow-wrap: anywhere;
            word-break: keep-all;
        }
        .map-pin-tooltip-line + .map-pin-tooltip-line { margin-top: .18rem; }
        .map-pin-tooltip-more {
            margin-top: .28rem;
            padding-top: .24rem;
            border-top: 1px solid rgba(255, 255, 255, .28);
            font-size: .75rem;
            font-weight: 750;
        }
    </style>
</head>
<body>
<main id="google-region" data-map-source="<?php echo publicEscape($apiSource); ?>" aria-label="지역별 노동인권 기관 Google 지도"></main>
<div class="map-pin-tooltip" id="google-pin-tooltip" aria-hidden="true" hidden></div>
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
