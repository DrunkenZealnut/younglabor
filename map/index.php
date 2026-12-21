<?php
require_once __DIR__ . '/../includes/LaborMap.php';
require_once __DIR__ . '/../includes/LaborMapGeocoding.php';
$googleAvailable = laborMapGoogleKey() !== null;
$geocodingDirectory = $googleAvailable ? laborMapGeocodingDirectory() : null;
$regions = laborMapRegions();
$initial = laborMapInitialFilters($_GET, $regions);
if ($initial['region'] !== '') $initial['view'] = 'map';
require_once __DIR__ . '/../config.php';

$currentPage = 'map';
$pageTitle = '내 곁의 노동인권 지도 - ' . $site['name'];
$pageDescription = '임금체불, 산재, 해고, 괴롭힘, 아르바이트 문제를 상담할 수 있는 전국 노동상담처를 찾으세요.';
$pageStylesheet = 'assets/css/labor-map.css';
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: frame-ancestors 'self'");
require __DIR__ . '/../includes/header.php';
?>
<div class="labor-map">
    <section class="map-intro" aria-labelledby="map-title">
        <div class="container map-intro-inner">
            <h1 id="map-title">내 곁의<br>노동인권 지도</h1>
            <div class="map-intro-aside">
                <p>임금이 밀렸거나 일터에서 다쳤을 때,<br class="map-desktop-break"> 내 지역에서 도움받을 곳을 찾아보세요.</p>
                <a href="#map-embed-builder">다른 홈페이지에 지도 넣기 <span aria-hidden="true">↗</span></a>
            </div>
        </div>
    </section>
    <?php require __DIR__ . '/../includes/labor-map/explorer.php'; ?>
    <?php require __DIR__ . '/../includes/labor-map/embed-builder.php'; ?>
    <section class="container map-suggest" aria-labelledby="map-suggest-title">
        <h2 id="map-suggest-title">상담처를 추가하거나 고치고 싶나요?</h2>
        <div>
            <p>기관 이름과 공식 안내 링크를 청쎈에 알려 주세요. 개인의 상담 내용이나 연락처는 적지 않아도 됩니다.</p>
            <a class="map-action map-action-primary" href="<?php echo publicEscape(url() . '#contact'); ?>">등록·정정 요청 <span aria-hidden="true">↗</span></a>
        </div>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
