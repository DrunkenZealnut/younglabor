<?php
// 서비스별 소개 (/services/{slug}) — 데이터: includes/Services.php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/PageTracker.php';
require_once __DIR__ . '/../includes/Services.php';

// slug는 주소 경로에서 읽는다. .htaccess의 QSA가 ?slug=를 뒤에 붙이면 $_GET['slug']가 덮어써지기 때문
$requestPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (preg_match('~/services/([a-z0-9-]+)/?$~', $requestPath, $match)) $slug = $match[1];
else $slug = isset($_GET['slug']) && is_string($_GET['slug']) ? $_GET['slug'] : '';
$service = siteService($slug);
$types = siteServiceTypes();
$currentPage = 'services';
$currentServiceSlug = $service['slug'] ?? '';

if (!$service) {
    http_response_code(404);
    $pageTitle = '서비스를 찾을 수 없습니다 - ' . $site['name'];
    $pageDescription = '청년노동자인권센터가 만든 서비스';
    $pageUrl = url('services');
    require_once __DIR__ . '/../includes/header.php';
    ?>
<section class="page-header">
    <div class="container">
        <p class="eyebrow">청쎈이 만든 서비스</p>
        <h1>찾는 서비스가 없습니다.</h1>
        <p>주소가 바뀌었거나 아직 소개하지 않은 서비스입니다.</p>
        <p class="service-back"><a class="btn-cta" href="<?php echo serviceEscape(url('services')); ?>">전체 서비스 보기</a></p>
    </div>
</section>
<?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

PageTracker::track('서비스: ' . $service['name']);
$typeMeta = $types[$service['type']];
$pageTitle = $service['name'] . ' - 청쎈이 만든 서비스 - ' . $site['name'];
$pageDescription = $service['tagline'];
$pageUrl = serviceUrl($service);
require_once __DIR__ . '/../includes/header.php';
$landscape = ($service['screenOrientation'] ?? 'portrait') === 'landscape';
?>
<section class="section app-section service-detail" aria-labelledby="service-title">
    <div class="container">
        <nav class="service-breadcrumb" aria-label="현재 위치">
            <a href="<?php echo serviceEscape(url('services')); ?>">서비스</a>
            <span aria-hidden="true">/</span>
            <a href="<?php echo serviceEscape(url('services') . '#type-' . $service['type']); ?>"><?php echo serviceEscape($typeMeta['title']); ?></a>
        </nav>
        <div class="app-intro">
            <div>
                <div class="app-title">
                    <?php renderServiceIcon($service, 88, $service['name'] . ' 아이콘'); ?>
                    <div>
                        <p class="eyebrow"><?php echo serviceEscape($typeMeta['label']); ?></p>
                        <h1 id="service-title"><?php echo serviceEscape($service['name']); ?></h1>
                    </div>
                </div>
                <p class="app-tagline"><?php echo serviceEscape($service['tagline']); ?></p>
                <p class="app-lead"><?php echo serviceEscape($service['intro']); ?></p>
                <a class="btn-cta" href="<?php echo serviceEscape($service['primary']['url']); ?>"><?php echo serviceEscape($service['primary']['label']); ?><?php echo serviceExternalMark(); ?></a>
            </div>
            <dl class="program-facts app-facts">
                <div><dt>누가 쓰나요</dt><dd><?php echo serviceEscape($service['audience']); ?></dd></div>
                <?php foreach ($service['facts'] as $label => $value): ?>
                <div><dt><?php echo serviceEscape($label); ?></dt><dd><?php echo serviceEscape($value); ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </div>

        <h2 class="app-subtitle">주요 기능</h2>
        <ol class="report-findings app-features">
            <?php foreach ($service['features'] as $featureIndex => $feature): ?>
            <li>
                <span class="report-number"><?php echo str_pad((string)($featureIndex + 1), 2, '0', STR_PAD_LEFT); ?></span>
                <h3><?php echo serviceEscape($feature['title']); ?></h3>
                <p><?php echo serviceEscape($feature['body']); ?></p>
            </li>
            <?php endforeach; ?>
        </ol>

        <h2 class="app-subtitle">화면</h2>
        <div class="app-screens<?php echo $landscape ? ' app-screens-wide' : ''; ?>">
            <?php foreach ($service['screens'] as $screen): ?>
            <figure>
                <img src="<?php echo serviceEscape(assetUrl($screen['src'])); ?>" width="<?php echo $landscape ? 1280 : 600; ?>" height="<?php echo $landscape ? 800 : 1300; ?>" loading="lazy" decoding="async" alt="<?php echo serviceEscape($service['name'] . ' 화면: ' . $screen['caption']); ?>">
                <figcaption><?php echo serviceEscape($screen['caption']); ?></figcaption>
            </figure>
            <?php endforeach; ?>
        </div>

        <div class="app-notes">
            <div class="notice-panel">
                <?php foreach ($service['notes'] as $noteIndex => $note): ?>
                <p><?php echo $noteIndex === 0 ? '<strong>' . serviceEscape($note) . '</strong>' : serviceEscape($note); ?></p>
                <?php endforeach; ?>
            </div>
            <ul class="app-links">
                <?php foreach ($service['links'] as $link): ?>
                <li><a href="<?php echo serviceEscape($link['url']); ?>"><?php echo serviceEscape($link['label']); ?><?php echo serviceExternalMark(); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</section>

<section class="section section-alt">
    <div class="container">
        <div class="section-heading">
            <h2>다른 서비스</h2>
            <a class="arrow-link" href="<?php echo serviceEscape(url('services')); ?>">전체 서비스 보기 <span aria-hidden="true">→</span></a>
        </div>
        <ul class="service-mini-list">
            <?php foreach (siteServices() as $other): if ($other['slug'] === $service['slug']) continue; ?>
            <li><a href="<?php echo serviceEscape(serviceUrl($other)); ?>"><?php renderServiceIcon($other, 40); ?><span><?php echo serviceEscape($other['name']); ?></span><span class="service-mini-type"><?php echo serviceEscape($types[$other['type']]['label']); ?></span></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
