<?php
$header = file_get_contents(__DIR__ . '/../includes/header.php');
$footer = file_get_contents(__DIR__ . '/../includes/footer.php');
foreach (['청쎈 소개','하는 일','서비스','소식·자료','함께하기'] as $label) {
    if (strpos($header, $label) === false) exit(1);
}
if (substr_count($header, '<main') !== 1) exit(1);
if (strpos($header, '</main>') !== false) exit(1);
if (strpos($footer, '</main>') === false) exit(1);
if (strpos($footer, 'siteSupportPartners()') === false) exit(1);
if (strpos($header, 'aria-expanded="false"') === false) exit(1);
if (strpos($header, "document.documentElement.classList.add('js')") === false) exit(1);
if (strpos($footer, "setAttribute('aria-expanded'") === false) exit(1);
if (strpos($header, 'https://cdn.jsdelivr.net/gh/orioncactus/pretendard') !== false) exit(1);

// 헤더의 공식 로고 이미지는 홈 링크와 정식·약칭을 담은 대체 텍스트를 제공한다.
require_once __DIR__ . '/../config.php';
$currentPage = 'about';
ob_start();
require __DIR__ . '/../includes/header.php';
$renderedHeader = ob_get_clean();
if (!preg_match('/<a\b[^>]*\bclass="logo"[^>]*>(.*?)<\/a>/s', $renderedHeader, $logo)) { fwrite(STDERR, "헤더에 로고 링크가 없습니다.\n"); exit(1); }
if (!preg_match('/\bhref="([^"]*)"/', $logo[0], $logoHref) || html_entity_decode($logoHref[1], ENT_QUOTES, 'UTF-8') !== url('/')) { fwrite(STDERR, "로고 링크가 홈으로 가지 않습니다.\n"); exit(1); }
$logoPath = 'assets/images/younglabor-logo-header.webp';
$logoSrc = htmlspecialchars(assetUrl($logoPath), ENT_QUOTES, 'UTF-8');
if (!is_file(__DIR__ . '/../' . $logoPath) || !preg_match('/^\s*<img\b[^>]*>\s*$/s', $logo[1]) || !str_contains($logo[1], 'src="' . $logoSrc . '"')) {
    fwrite(STDERR, "홈 링크에 공식 로고 이미지가 없습니다.\n");
    exit(1);
}
if (!str_contains($logo[1], 'alt="청년노동자인권센터 청쎈"') || str_contains($logo[0], 'aria-hidden="true"')) {
    fwrite(STDERR, "로고 링크의 접근 가능한 이름이 없습니다.\n");
    exit(1);
}

// Value: protects=홈 히어로의 '청쎈이 하는 일 →' 링크가 빠진 뒤 홈 첫 화면에서 단체소개로 가는 주 경로인 헤더 메뉴 링크(푸터에도 같은 링크가 있음)(url('about'), '단체소개'); fails_when=메뉴 배열 키/경로가 바뀌어 단체소개 링크가 다른 곳을 가리키거나 사라짐; why_new=위 라벨 검사는 문자열 존재만 보고 렌더링된 href를 확인하지 않음; seam=none; no_claim=모바일 메뉴 열기(JS) 동작
if (!preg_match('/<a\b[^>]*\bhref="' . preg_quote(htmlspecialchars(url('about'), ENT_QUOTES, 'UTF-8'), '/') . '"[^>]*>\s*청쎈 소개\s*<\/a>/u', $renderedHeader)) { fwrite(STDERR, "헤더 메뉴에 청쎈 소개 링크가 없습니다.\n"); exit(1); }
