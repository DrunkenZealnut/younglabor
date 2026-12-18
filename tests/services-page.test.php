<?php
// 청쎈이 만든 서비스(앱·웹): 데이터 한 곳(includes/Services.php)에서 목록·소개·헤더 메뉴가 그려지고,
// 예전 /apps 주소가 /services로 이어지며, 스토어·처리방침 링크와 화면 이미지가 배포되는지 확인
$root = __DIR__ . '/..';
function fail(string $message): void { fwrite(STDERR, $message . "\n"); exit(1); }
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require $root . '/config.php';
require $root . '/includes/Services.php';

$services = siteServices();
$types = siteServiceTypes();
$slugs = [];
foreach ($services as $service) {
    $required = ['slug', 'type', 'name', 'tagline', 'intro', 'audience', 'facts'];
    if (serviceIsUpcoming($service)) {
        $required[] = 'notes';
    } elseif ($service['type'] === 'channel') {
        $required[] = 'primary';
    } else {
        $required = array_merge($required, ['primary', 'features', 'screens', 'notes', 'links']);
    }
    foreach ($required as $field) {
        if (empty($service[$field])) fail("{$service['slug']}: '$field'가 비어 있습니다.");
    }
    if (!preg_match('/^[a-z0-9-]+$/', $service['slug'])) fail("{$service['slug']}: 주소에 쓸 수 없는 slug입니다.");
    if (isset($slugs[$service['slug']])) fail("{$service['slug']}: slug가 겹칩니다.");
    $slugs[$service['slug']] = true;
    if (!isset($types[$service['type']])) fail("{$service['slug']}: 모르는 종류 '{$service['type']}'입니다.");
    if (!empty($service['primary']) && !str_starts_with($service['primary']['url'], 'https://')) fail("{$service['slug']}: 바로가기가 https가 아닙니다.");
    foreach ($service['links'] ?? [] as $link) if (!str_starts_with($link['url'], 'https://')) fail("{$service['slug']}: {$link['label']} 링크가 https가 아닙니다.");
    $images = array_column($service['screens'] ?? [], 'src');
    if (!empty($service['icon'])) $images[] = $service['icon'];
    if (!empty($service['profileImage'])) $images[] = $service['profileImage']['src'];
    foreach ($images as $path) {
        if (!is_file($root . '/' . $path) || filesize($root . '/' . $path) < 2000) fail("$path가 없거나 너무 작습니다.");
        exec('git -C ' . escapeshellarg($root) . ' check-ignore -q ' . escapeshellarg($path), $out, $ignored);
        if ($ignored === 0) fail("$path가 .gitignore에 걸려 배포되지 않습니다.");
    }
}
foreach (['safecam' => 'app', 'laborconsult' => 'app', 'laborgame' => 'web', 'safefactory' => 'web', 'youtube' => 'channel'] as $slug => $type) {
    $service = siteService($slug);
    if (!$service || $service['type'] !== $type) fail("$slug가 '$type' 서비스로 없습니다.");
}
if (siteService('nope') !== null) fail('없는 서비스는 null이어야 합니다.');
if (array_keys(siteServicesByType()) !== ['app', 'web', 'channel']) fail('서비스 목록은 앱, 웹서비스, 영상 채널 순으로 묶여야 합니다.');

// 공식 채널은 예고 상태와 예고용 자료 없이 확인된 주소로 연결한다
$channel = siteService('youtube');
$channelUrl = 'https://www.youtube.com/@younglabor-kr';
if (serviceIsUpcoming($channel) || isset($channel['facts']['개설 예정'])) fail('공식 채널에 개설 예고가 남아 있습니다.');
if (($channel['primary']['url'] ?? '') !== $channelUrl) fail('공식 유튜브 채널 주소가 다릅니다.');

$data = file_get_contents($root . '/includes/Services.php');
foreach ([
    'https://apps.apple.com/kr/app/safecam/id6834228414',
    'https://apps.apple.com/kr/app/%EA%B8%B0%EC%B4%88-%EB%85%B8%EB%8F%99%EC%83%81%EB%8B%B4/id6835334701',
    'https://safecam-privacy.vercel.app/terms',
    'https://laborconsult.vercel.app/privacy.html',
    'https://laborgame.vercel.app/',
    'https://safefactory.kr/',
    'AI 분석은 참고 정보이며 법적 효력이 없습니다.',
    '법률 자문이 아닙니다',
    '전문가의 감수를 아직 받지 않았습니다',
] as $needle) {
    if (strpos($data, $needle) === false) fail("서비스 데이터에 '$needle'이 없습니다.");
}
// Google Play에는 아직 공개되지 않았으므로 확인되지 않은 링크를 걸지 않는다
if (strpos($data, 'play.google.com') !== false) fail('공개되지 않은 Google Play 링크가 있습니다.');

$pages = ['services/index.php', 'services/view.php', 'includes/header.php'];
foreach ($pages as $page) {
    if (strpos(file_get_contents($root . '/' . $page), 'target="_blank"') !== false) fail("$page: 새 창 링크를 쓰지 않습니다.");
}
// 주소: /services, /services/{slug}, 예전 /apps는 301
$htaccess = file_get_contents($root . '/.htaccess');
foreach (['RewriteRule ^services/?$ services/index.php', 'RewriteRule ^services/([a-z0-9-]+)/?$ services/view.php?slug=$1'] as $rule) {
    if (strpos($htaccess, $rule) === false) fail(".htaccess에 '$rule'이 없습니다.");
}
$apps = file_get_contents($root . '/apps.php');
if (strpos($apps, "header('Location: ' . url('services'), true, 301)") === false) fail('apps.php가 /services로 301 리다이렉트하지 않습니다.');
if (strpos(file_get_contents($root . '/services/view.php'), 'http_response_code(404)') === false) fail('없는 서비스 주소는 404여야 합니다.');
// /services/laborgame?slug=safecam: QSA가 붙인 쿼리가 경로의 slug를 덮지 않아야 한다
$_SERVER['REQUEST_URI'] = '/younglabor/services/laborgame?slug=safecam';
$_GET = ['slug' => 'safecam'];
ob_start();
try { (function () use ($root) { global $site, $theme; include $root . '/services/view.php'; })(); } finally { $html = ob_get_clean(); }
if (strpos($html, '<h1 id="service-title">노동인권게임</h1>') === false) fail('경로 slug 대신 쿼리 slug로 서비스를 골랐습니다.');
if (strpos($html, 'href="' . url('services/laborgame') . '" aria-current="page"') === false) fail('헤더 하위 메뉴가 현재 서비스를 aria-current로 표시하지 않습니다.');
if (preg_match('~nav-group-link[^>]*aria-current~', $html)) fail('상세 페이지에서 서비스 목록 링크에 aria-current가 붙었습니다.');

// 상세 페이지에서 공식 채널과 주제를 소개하고 기존 바로가기 단추를 쓴다
$_SERVER['REQUEST_URI'] = '/younglabor/services/youtube';
$_GET = ['slug' => 'youtube'];
ob_start();
try { (function () use ($root) { global $site, $theme; include $root . '/services/view.php'; })(); } finally { $channelHtml = ob_get_clean(); }
$channelLogoPath = 'assets/images/younglabor-youtube-profile.webp';
foreach ([
    'class="btn-cta" href="' . $channelUrl . '"',
    '청년노동자인권센터 공식 유튜브 채널',
    '청소년과 청년의 노동권',
    '일터의 안전',
    '반도체를 비롯한 산업 현장',
    '<img class="service-profile-image" src="' . serviceEscape(assetUrl($channelLogoPath)) . '"',
    'alt="청년노동자인권센터 청쎈 공식 로고"',
] as $needle) {
    if (!str_contains($channelHtml, $needle)) fail("공식 채널 소개에 '$needle'이 없습니다.");
}
$channelLogoSize = getimagesize($root . '/' . $channelLogoPath);
if (!$channelLogoSize || $channelLogoSize[0] !== $channelLogoSize[1]) fail('공식 채널 로고는 정사각형이어야 합니다.');
foreach (['class="service-status"', 'service-upcoming', 'youtube-ep0', 'class="app-notes"', '<iframe'] as $needle) {
    if (str_contains($channelHtml, $needle)) fail("공식 채널 소개에 '$needle'이 있습니다.");
}
// 목록 카드에는 상세 페이지와 공식 채널 바로가기가 있다
ob_start();
try { (function () use ($root) { global $site, $theme; include $root . '/services/index.php'; })(); } finally { $listHtml = ob_get_clean(); }
if (!preg_match('~id="youtube">(.*?)</li>~s', $listHtml, $match)) fail('목록에 유튜브 채널 카드가 없습니다.');
if (str_contains($match[1], 'service-status') || !str_contains($match[1], 'href="' . $channelUrl . '"') || !str_contains($match[1], 'href="' . url('services/youtube') . '"')) fail('목록의 유튜브 채널 카드 상태 또는 링크가 잘못됐습니다.');

// 헤더 '서비스' 메뉴는 데이터에서 그리고, 펼침 단추에 aria-expanded·aria-controls가 있다
$header = file_get_contents($root . '/includes/header.php');
foreach (['siteServicesByType()', 'aria-controls="nav-services"', 'aria-expanded="false"', 'id="nav-services"', "url('services')"] as $needle) {
    if (strpos($header, $needle) === false) fail("헤더 서비스 메뉴에 '$needle'이 없습니다.");
}
$footer = file_get_contents($root . '/includes/footer.php');
if (strpos($footer, "'services'=>'서비스'") === false) fail('푸터 메뉴에 서비스가 없습니다.');
if (strpos($footer, "event.key === 'Escape' && group.classList.contains('open')") === false) fail('서비스 하위 메뉴를 Escape로 닫지 못합니다.');
foreach (['tools.php', 'resources/index.php'] as $entry) {
    if (strpos(file_get_contents($root . '/' . $entry), "url('services')") === false) fail("$entry에 서비스 소개 링크가 없습니다.");
}
echo "services page ok\n";
