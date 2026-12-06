<?php
/** Shared public header. */
require_once __DIR__ . '/SiteContent.php';
require_once __DIR__ . '/WorkPresenter.php';
require_once __DIR__ . '/Services.php';
if (!isset($currentPage)) $currentPage = 'home';
if (!isset($pageTitle)) $pageTitle = $site['name'];
if (!isset($pageDescription)) $pageDescription = $site['slogan'];
if (!isset($pageUrl)) $pageUrl = url($currentPage === 'home' ? '' : $currentPage);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?php echo htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:title" content="<?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="canonical" href="<?php echo htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>
    <script>document.documentElement.classList.add('js')</script>
    <link rel="stylesheet" href="<?php echo assetUrl('assets/css/style.css'); ?>">
    <style>:root { <?php echo getThemeCSSVariables($theme); ?> }</style>
</head>
<body>
    <a class="skip-link" href="#main-content">본문으로 건너뛰기</a>
    <header class="header">
        <div class="header-inner">
            <a href="<?php echo url('/'); ?>" class="logo"><span class="logo-full">청년노동자<wbr>인권센터</span> <span class="logo-short">청쎈</span></a>
            <button class="mobile-menu-btn" type="button" onclick="toggleMenu()" aria-controls="nav" aria-expanded="false" aria-label="메뉴 열기">☰</button>
            <nav class="nav" id="nav" aria-label="주요 메뉴">
                <?php foreach (['about'=>'단체소개','work'=>'사업소개','youth-labor'=>'청년과노동','board'=>'게시판'] as $path=>$label): ?>
                <a href="<?php echo publicEscape(url($path)); ?>"<?php echo $currentPage===$path?' class="active" aria-current="page"':''; ?>><?php echo $label; ?></a>
                <?php endforeach; ?>
                <?php // '서비스' 묶음: 링크는 목록(/services), ▾ 단추는 앱·웹 하위 메뉴(includes/Services.php에서 자동). JS 없으면 단추는 숨고 링크만 남는다 ?>
                <div class="nav-group<?php echo $currentPage==='services'?' active':''; ?>">
                    <a class="nav-group-link<?php echo $currentPage==='services'?' active':''; ?>" href="<?php echo serviceEscape(url('services')); ?>"<?php echo $currentPage==='services'&&empty($currentServiceSlug)?' aria-current="page"':''; ?>>서비스</a>
                    <button class="nav-group-toggle" type="button" aria-expanded="false" aria-controls="nav-services"><span class="sr-only">서비스 하위 메뉴 펼치기</span><span class="nav-group-caret" aria-hidden="true"></span></button>
                    <div class="nav-submenu" id="nav-services">
                        <?php foreach (siteServicesByType() as $type => $group): ?>
                        <div class="nav-submenu-group">
                            <p class="nav-submenu-label" id="nav-services-<?php echo serviceEscape($type); ?>"><?php echo serviceEscape($group['meta']['title']); ?></p>
                            <ul aria-labelledby="nav-services-<?php echo serviceEscape($type); ?>">
                                <?php foreach ($group['services'] as $navService): ?>
                                <li><a href="<?php echo serviceEscape(serviceUrl($navService)); ?>"<?php echo ($currentServiceSlug ?? '')===$navService['slug']?' aria-current="page"':''; ?>><?php echo serviceEscape($navService['name']); ?><?php if (serviceIsUpcoming($navService)): ?> <span class="nav-submenu-status">준비 중</span><?php endif; ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endforeach; ?>
                        <a class="nav-submenu-all" href="<?php echo serviceEscape(url('services')); ?>">전체 서비스 보기 <span aria-hidden="true">→</span></a>
                    </div>
                </div>
            </nav>
        </div>
    </header>
    <main id="main-content">
