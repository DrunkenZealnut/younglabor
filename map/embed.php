<?php
require_once __DIR__ . '/../includes/LaborMap.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/WorkPresenter.php';

$embedded = true;
$regions = laborMapRegions();
$initial = laborMapInitialFilters($_GET, $regions);
$mapTarget = url('map');
$fullMapUrl = $mapTarget . '?' . http_build_query(array_filter($initial), '', '&', PHP_QUERY_RFC3986);
header_remove('X-Frame-Options');
header("Content-Security-Policy: frame-ancestors https: http:; base-uri 'self'; object-src 'none'");
header('Permissions-Policy: geolocation=()');
header('Referrer-Policy: strict-origin-when-cross-origin');
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>내 곁의 노동인권 지도 · 청쎈</title>
    <link rel="stylesheet" href="<?php echo publicEscape(assetUrl('assets/css/style.css')); ?>">
    <link rel="stylesheet" href="<?php echo publicEscape(assetUrl('assets/css/labor-map.css')); ?>">
</head>
<body class="map-embedded-body">
<main class="labor-map map-embedded" data-map-embed-shell data-map-target="<?php echo publicEscape($mapTarget); ?>">
    <div class="map-embed-heading">
        <h1>내 곁의 노동인권 지도</h1>
        <a href="<?php echo publicEscape($fullMapUrl); ?>" data-map-full-link target="_blank" rel="noopener noreferrer">청쎈 · 전체 지도 열기 ↗</a>
    </div>
    <?php require __DIR__ . '/../includes/labor-map/explorer.php'; ?>
</main>
<script src="<?php echo publicEscape(assetUrl('assets/js/labor-map-embed.js')); ?>" defer></script>
</body>
</html>
