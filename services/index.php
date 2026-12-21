<?php
// 청쎈이 만든 서비스 목록 (/services) — 앱·웹서비스를 종류별로 묶어 보여 준다. 데이터: includes/Services.php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/PageTracker.php';
require_once __DIR__ . '/../includes/Services.php';
PageTracker::track('서비스');

$groups = siteServicesByType();
$currentPage = 'services';
$pageTitle = '청쎈이 만든 서비스 - ' . $site['name'];
$pageDescription = '작업장의 위험을 기록하는 앱, 노동법 질문에 답하는 앱, 교실에서 함께 푸는 노동인권 게임, 청년노동자인권센터 공식 유튜브 채널을 소개합니다.';
$pageUrl = url('services');
require_once __DIR__ . '/../includes/header.php';
?>
<section class="page-header service-page-header">
    <div class="container">
        <p class="eyebrow">청쎈이 만든 서비스</p>
        <h1>일터의 질문을,<br>직접 써 보는 도구로.</h1>
        <p class="report-lead">위험을 기록하고, 권리를 확인하고, 교실에서 함께 배울 수 있도록 청년노동자인권센터가 만든 무료 앱과 웹서비스입니다. 공식 유튜브 채널에서는 노동권과 일터의 안전을 이야기합니다.</p>
        <nav class="service-type-jump" aria-label="서비스 종류">
            <?php foreach ($groups as $type => $group): ?>
            <a href="#type-<?php echo serviceEscape($type); ?>"><?php echo serviceEscape($group['meta']['title']); ?> <span class="service-count"><?php echo count($group['services']) + (int) ($type === 'web'); ?></span><span aria-hidden="true">↓</span></a>
            <?php endforeach; ?>
        </nav>
    </div>
</section>

<?php foreach ($groups as $type => $group): ?>
<section class="section service-group" id="type-<?php echo serviceEscape($type); ?>" aria-labelledby="type-<?php echo serviceEscape($type); ?>-title">
    <div class="container">
        <div class="section-heading">
            <h2 id="type-<?php echo serviceEscape($type); ?>-title"><?php echo serviceEscape($group['meta']['title']); ?></h2>
            <p><?php echo serviceEscape($group['meta']['description']); ?></p>
        </div>
        <ul class="service-grid">
            <?php if ($type === 'web'): ?>
            <li class="service-card">
                <div class="service-card-top"><?php renderServiceIcon(['name' => '지도'], 56); ?></div>
                <h3><a href="<?php echo serviceEscape(url('map')); ?>">내 곁의 노동인권 지도</a></h3>
                <p class="service-card-tagline">일하다 어려움이 생겼을 때, 지역과 상황에 맞는 전국 노동상담처를 찾으세요.</p>
                <div class="service-card-actions"><a class="arrow-link" href="<?php echo serviceEscape(url('map')); ?>">지도에서 상담처 찾기 <span aria-hidden="true">→</span></a></div>
            </li>
            <?php endif; ?>
            <?php foreach ($group['services'] as $service): ?>
            <li class="service-card" id="<?php echo serviceEscape($service['slug']); ?>">
                <div class="service-card-top">
                    <?php renderServiceIcon($service, 56); ?>
                    <?php renderServiceStatus($service); ?>
                </div>
                <h3><a href="<?php echo serviceEscape(serviceUrl($service)); ?>"><?php echo serviceEscape($service['name']); ?></a></h3>
                <p class="service-card-tagline"><?php echo serviceEscape($service['tagline']); ?></p>
                <p class="service-card-audience"><span>누가 쓰나요</span><?php echo serviceEscape($service['audience']); ?></p>
                <div class="service-card-actions">
                    <a class="arrow-link" href="<?php echo serviceEscape(serviceUrl($service)); ?>">자세히 보기<span class="sr-only">: <?php echo serviceEscape($service['name']); ?></span> <span aria-hidden="true">→</span></a>
                    <?php if (!empty($service['primary'])): ?>
                    <a class="arrow-link" href="<?php echo serviceEscape($service['primary']['url']); ?>"><?php echo serviceEscape($service['primary']['label']); ?><?php echo serviceExternalMark(); ?></a>
                    <?php endif; ?>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php endforeach; ?>

<section class="section report-download">
    <div class="container report-download-layout">
        <div>
            <p class="eyebrow">함께 써 주세요</p>
            <h2>써 보고 불편한 점을<br class="desktop-break"> 알려 주세요.</h2>
            <p class="report-contact">서비스를 쓰다 불편한 점이나 제안은 <a href="mailto:admin@younglabor.kr">admin@younglabor.kr</a>로 보내 주세요. 산업안전 학습 도구는 <a href="<?php echo serviceEscape(url('tools')); ?>">온라인 도구</a>에서 볼 수 있습니다.</p>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
