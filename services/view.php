<?php
// 서비스별 소개 (/services/{slug}) — 데이터: includes/Services.php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/PageTracker.php';
require_once __DIR__ . '/../includes/Services.php';
require_once __DIR__ . '/../includes/CardnewsStats.php';

// slug는 주소 경로에서 읽는다. .htaccess의 QSA가 ?slug=를 뒤에 붙이면 $_GET['slug']가 덮어써지기 때문
$requestPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$hasServicePath = preg_match('~/services/([a-z0-9-]+)/?$~', $requestPath, $match);
if ($hasServicePath) $slug = $match[1];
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
$requestQuery = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
$cardnews = $hasServicePath && PageTracker::isBrowserVisit() ? CardnewsStats::attribution($slug, $requestQuery) : null;
$cardnewsTicket = null;
if ($cardnews !== null && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    header('Cache-Control: private, no-store');
    try {
        $cardnewsTicket = CardnewsStats::issue(Database::getInstance()->getConnection(), $cardnews, $_SERVER['REMOTE_ADDR'] ?? '');
    } catch (Throwable $e) {
        if ($e->getCode() !== '42S02') error_log('Cardnews ticket issue failed');
    }
}
$typeMeta = $types[$service['type']];
$pageTitle = $service['name'] . ' - 청쎈이 만든 서비스 - ' . $site['name'];
$pageDescription = $service['tagline'];
$pageUrl = serviceUrl($service);
require_once __DIR__ . '/../includes/header.php';
$landscape = ($service['screenOrientation'] ?? 'portrait') === 'landscape';
[$screenWidth, $screenHeight] = $service['screenSize'] ?? ($landscape ? [1280, 800] : [600, 1300]);
$upcoming = serviceIsUpcoming($service);
$profileImage = $service['profileImage'] ?? null;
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
                    <?php if (!$profileImage) renderServiceIcon($service, 88, $service['name'] . ' 아이콘'); ?>
                    <div>
                        <p class="eyebrow"><?php echo serviceEscape($typeMeta['label']); ?><?php if ($upcoming): ?> <?php renderServiceStatus($service); ?><?php endif; ?></p>
                        <h1 id="service-title"><?php echo serviceEscape($service['name']); ?></h1>
                    </div>
                </div>
                <p class="app-tagline"><?php echo serviceEscape($service['tagline']); ?></p>
                <p class="app-lead"><?php echo serviceEscape($service['intro']); ?></p>
                <?php if (!empty($service['primary'])): ?>
                <a class="btn-cta" href="<?php echo serviceEscape($service['primary']['url']); ?>"<?php if ($cardnewsTicket !== null): ?> data-cardnews-store<?php endif; ?>><?php echo serviceEscape($service['primary']['label']); ?><?php echo serviceExternalMark(); ?></a>
                <?php endif; ?>
            </div>
            <div>
                <?php if ($profileImage): ?>
                <img class="service-profile-image" src="<?php echo serviceEscape(assetUrl($profileImage['src'])); ?>" width="768" height="768" alt="<?php echo serviceEscape($profileImage['alt']); ?>">
                <?php endif; ?>
                <dl class="program-facts app-facts">
                    <div><dt>누가 쓰나요</dt><dd><?php echo serviceEscape($service['audience']); ?></dd></div>
                    <?php foreach ($service['facts'] as $label => $value): ?>
                    <div><dt><?php echo serviceEscape($label); ?></dt><dd><?php echo serviceEscape($value); ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            </div>
        </div>

        <?php if ($upcoming): ?>
        <div class="service-upcoming">
            <p class="service-upcoming-label">개설 예정</p>
            <p class="service-upcoming-when"><?php echo serviceEscape($service['facts']['개설 예정'] ?? '공개 예정'); ?></p>
            <p class="service-upcoming-body"><?php echo serviceEscape($service['upcomingNote'] ?? '열면 이 페이지에서 먼저 알려 드립니다.'); ?> 궁금한 점이나 함께하고 싶은 이야기는 <a href="<?php echo serviceEscape(url('') . '#contact'); ?>">청쎈에 문의</a>해 주세요.</p>
        </div>
        <?php endif; ?>

        <?php if (!empty($service['features'])): ?>
        <h2 class="app-subtitle"><?php echo serviceEscape($service['featuresTitle'] ?? '주요 기능'); ?></h2>
        <ol class="report-findings app-features">
            <?php foreach ($service['features'] as $featureIndex => $feature): ?>
            <li>
                <span class="report-number"><?php echo str_pad((string)($featureIndex + 1), 2, '0', STR_PAD_LEFT); ?></span>
                <h3><?php echo serviceEscape($feature['title']); ?></h3>
                <p><?php echo serviceEscape($feature['body']); ?></p>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>

        <?php if (!empty($service['screens'])): ?>
        <h2 class="app-subtitle"><?php echo serviceEscape($service['screensTitle'] ?? '화면'); ?></h2>
        <?php if (!empty($service['screensNote'])): ?><p class="service-screens-note"><?php echo serviceEscape($service['screensNote']); ?></p><?php endif; ?>
        <div class="app-screens<?php echo $landscape ? ' app-screens-wide' : ''; ?><?php echo count($service['screens']) > 3 && !$landscape ? ' app-screens-many' : ''; ?>">
            <?php foreach ($service['screens'] as $screen): ?>
            <figure>
                <img src="<?php echo serviceEscape(assetUrl($screen['src'])); ?>" width="<?php echo (int)$screenWidth; ?>" height="<?php echo (int)$screenHeight; ?>" loading="lazy" decoding="async" alt="<?php echo serviceEscape($service['name'] . ' 화면: ' . $screen['caption'] . (!empty($service['screensAiGenerated']) ? ' (AI 생성 이미지)' : '')); ?>">
                <figcaption><?php echo serviceEscape($screen['caption']); ?><?php if (!empty($service['screensAiGenerated'])): ?> <span class="service-ai-mark">AI 생성 이미지</span><?php endif; ?></figcaption>
            </figure>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($service['notes']) || !empty($service['links'])): ?>
        <div class="app-notes">
            <?php if (!empty($service['notes'])): ?>
            <div class="notice-panel">
                <?php foreach ($service['notes'] as $noteIndex => $note): ?>
                <p><?php echo $noteIndex === 0 ? '<strong>' . serviceEscape($note) . '</strong>' : serviceEscape($note); ?></p>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($service['links'])): ?>
            <ul class="app-links">
                <?php foreach ($service['links'] as $link): ?>
                <li><a href="<?php echo serviceEscape($link['url']); ?>"><?php echo serviceEscape($link['label']); ?><?php echo serviceExternalMark(); ?></a></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
        <?php endif; ?>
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
            <li><a href="<?php echo serviceEscape(serviceUrl($other)); ?>"><?php renderServiceIcon($other, 40); ?><span><?php echo serviceEscape($other['name']); ?></span><span class="service-mini-type"><?php echo serviceEscape($types[$other['type']]['label'] . (serviceIsUpcoming($other) ? ' · ' . serviceOpensLabel($other) : '')); ?></span></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php if ($cardnewsTicket !== null): ?>
<script src="<?php echo serviceEscape(assetUrl('assets/js/cardnews-stats.js')); ?>" defer
    data-endpoint="<?php echo serviceEscape(url('api/cardnews-event.php')); ?>"
    data-max-seconds="<?php echo CardnewsStats::MAX_SECONDS; ?>" data-max-reports="<?php echo CardnewsStats::REPORTS_PER_TICKET; ?>"
    data-ticket-minutes="<?php echo CardnewsStats::TICKET_MINUTES; ?>"
    data-ticket="<?php echo serviceEscape($cardnewsTicket); ?>"></script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
