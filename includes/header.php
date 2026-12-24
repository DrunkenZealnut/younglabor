<?php
/** Shared public header. */
require_once __DIR__ . '/SiteContent.php';
require_once __DIR__ . '/WorkPresenter.php';
require_once __DIR__ . '/Services.php';
require_once __DIR__ . '/GoogleAds.php';
if (!isset($currentPage)) $currentPage = 'home';
if (!isset($pageTitle)) $pageTitle = $site['name'];
if (!isset($pageDescription)) $pageDescription = $site['slogan'];
if (!isset($pageUrl)) $pageUrl = url($currentPage === 'home' ? '' : $currentPage);
$adsPageAddress = googleAdsPageAddress($_SERVER, isProduction(), http_response_code() ?: 200);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <?php if ($adsPageAddress !== null): ?>
    <script src="<?php echo publicEscape(assetUrl('assets/js/google-ads.js')); ?>" data-ads-page="<?php echo publicEscape($adsPageAddress); ?>" defer></script>
    <?php endif; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if (!empty($pageRobots)): ?>
    <meta name="robots" content="<?php echo htmlspecialchars($pageRobots, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <meta name="description" content="<?php echo htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:title" content="<?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="canonical" href="<?php echo htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>
    <script>document.documentElement.classList.add('js')</script>
    <link rel="stylesheet" href="<?php echo assetUrl('assets/css/style.css'); ?>">
    <?php if (isset($pageStylesheet)): ?>
    <link rel="stylesheet" href="<?php echo publicEscape(assetUrl($pageStylesheet)); ?>">
    <?php endif; ?>
    <?php if ($adsPageAddress !== null): ?>
    <link rel="stylesheet" href="<?php echo publicEscape(assetUrl('assets/css/google-ads.css')); ?>">
    <?php endif; ?>
    <style>:root { <?php echo getThemeCSSVariables($theme); ?> }</style>
</head>
<body>
    <a class="skip-link" href="#main-content">본문으로 건너뛰기</a>
    <header class="header">
        <div class="header-inner">
            <a href="<?php echo publicEscape(url('/')); ?>" class="logo">
                <img src="<?php echo publicEscape(assetUrl('assets/images/younglabor-logo-header.webp')); ?>" width="255" height="345" alt="청년노동자인권센터 청쎈">
            </a>
            <button class="mobile-menu-btn" type="button" onclick="toggleMenu()" aria-controls="nav" aria-expanded="false" aria-label="메뉴 열기">☰</button>
            <nav class="nav" id="nav" aria-label="주요 메뉴">
                <?php // 메뉴: 청쎈 소개 · 하는 일 · 서비스 · 소식·자료 · [함께하기]
                foreach (['about'=>'청쎈 소개','work'=>'하는 일'] as $path=>$label): ?>
                <a href="<?php echo publicEscape(url($path)); ?>"<?php echo $currentPage===$path?' class="active" aria-current="page"':''; ?>><?php echo $label; ?></a>
                <?php endforeach; ?>
                <?php // '서비스' 묶음: 링크는 목록(/services), ▾ 단추는 앱·웹 하위 메뉴(includes/Services.php에서 자동). JS 없으면 단추는 숨고 링크만 남는다 ?>
                <?php $servicesActive = in_array($currentPage, ['services', 'map'], true); ?>
                <div class="nav-group<?php echo $servicesActive?' active':''; ?>" data-menu-name="서비스">
                    <a class="nav-group-link<?php echo $servicesActive?' active':''; ?>" href="<?php echo serviceEscape(url('services')); ?>"<?php echo $currentPage==='services'&&empty($currentServiceSlug)?' aria-current="page"':''; ?>>서비스</a>
                    <button class="nav-group-toggle" type="button" aria-expanded="false" aria-controls="nav-services"><span class="sr-only">서비스 하위 메뉴 펼치기</span><span class="nav-group-caret" aria-hidden="true"></span></button>
                    <div class="nav-submenu" id="nav-services">
                        <?php foreach (siteServicesByType() as $type => $group): ?>
                        <div class="nav-submenu-group">
                            <p class="nav-submenu-label" id="nav-services-<?php echo serviceEscape($type); ?>"><?php echo serviceEscape($group['meta']['title']); ?></p>
                            <ul aria-labelledby="nav-services-<?php echo serviceEscape($type); ?>">
                                <?php foreach ($group['services'] as $navService): ?>
                                <li><a href="<?php echo serviceEscape(serviceUrl($navService)); ?>"<?php echo ($currentServiceSlug ?? '')===$navService['slug']?' aria-current="page"':''; ?>><?php echo serviceEscape($navService['name']); ?><?php if (serviceIsUpcoming($navService)): ?> <span class="nav-submenu-status"><?php echo serviceEscape(serviceOpensLabel($navService)); ?></span><?php endif; ?></a></li>
                                <?php endforeach; ?>
                                <?php if ($type === 'web'): ?>
                                <li><a href="<?php echo publicEscape(url('map')); ?>"<?php echo $currentPage==='map'?' aria-current="page"':''; ?>>내 곁의 노동인권 지도</a></li>
                                <?php endif; ?>
                            </ul>
                        </div>
                        <?php endforeach; ?>
                        <a class="nav-submenu-all" href="<?php echo serviceEscape(url('services')); ?>">전체 서비스 보기 <span aria-hidden="true">→</span></a>
                    </div>
                </div>
                <?php // '소식·자료' 묶음: 링크는 소식(/board), ▾ 단추는 소식·청년과노동·연구·자료
                $newsMenu=['board'=>'소식','youth-labor'=>'청년과노동','resources'=>'연구·자료'];$newsActive=isset($newsMenu[$currentPage]); ?>
                <div class="nav-group nav-group-news<?php echo $newsActive?' active':''; ?>" data-menu-name="소식·자료">
                    <a class="nav-group-link<?php echo $newsActive?' active':''; ?>" href="<?php echo publicEscape(url('board')); ?>"<?php echo $currentPage==='board'?' aria-current="page"':''; ?>>소식·자료</a>
                    <button class="nav-group-toggle" type="button" aria-expanded="false" aria-controls="nav-news"><span class="sr-only">소식·자료 하위 메뉴 펼치기</span><span class="nav-group-caret" aria-hidden="true"></span></button>
                    <div class="nav-submenu" id="nav-news">
                        <ul>
                            <?php foreach ($newsMenu as $path=>$label): ?>
                            <li><a href="<?php echo publicEscape(url($path)); ?>"<?php echo $currentPage===$path?' aria-current="page"':''; ?>><?php echo $label; ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <a class="nav-cta<?php echo $currentPage==='join'?' active':''; ?>" href="<?php echo publicEscape(url('join')); ?>"<?php echo $currentPage==='join'?' aria-current="page"':''; ?>>함께하기</a>
            </nav>
        </div>
    </header>
    <?php if ($adsPageAddress !== null): ?>
    <aside class="ads-consent" id="ads-measurement" aria-label="광고 측정 설정" data-ads-consent hidden>
        <details class="container">
            <summary>광고 측정 설정</summary>
            <p>Google Ads가 광고 성과를 측정하도록 허용할 수 있습니다. 허용 여부는 언제든 바꿀 수 있습니다. <a href="<?php echo publicEscape(url('privacy') . '#ad-measurement'); ?>">개인정보 안내</a></p>
            <div class="ads-consent-actions">
                <button class="btn-cta btn-secondary" type="button" data-ads-choice="denied" aria-pressed="false">허용 안 함</button>
                <button class="btn-cta btn-secondary" type="button" data-ads-choice="granted" aria-pressed="false">허용</button>
            </div>
            <p role="status"></p>
        </details>
    </aside>
    <?php endif; ?>
    <main id="main-content">
