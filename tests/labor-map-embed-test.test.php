<?php

// 노동인권 지도 외부 붙이기 테스트(/map/embed-test): noindex·라우팅·배포 포함·기본 위젯·visit=confirmed 초기 필터 검증
require_once __DIR__ . '/../includes/LaborMap.php';
require_once __DIR__ . '/../includes/DeploySafety.php';
putenv('LABOR_MAP_GOOGLE_ENABLED=0');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$root = dirname(__DIR__);
$render = static function (string $file, array $query = []) use ($root): string {
    global $site, $theme;
    $_GET = $query;
    ob_start();
    require $root . '/map/' . $file . '.php';
    return (string) ob_get_clean();
};

$sandbox = $render('embed-sandbox');
$map = $render('index');
$embedDefault = $render('embed');
$embedVisit = $render('embed', ['visit' => 'confirmed']);
$testUrl = htmlspecialchars(url('map/embed-test'), ENT_QUOTES, 'UTF-8');

$assert(str_contains($sandbox, '<meta name="robots" content="noindex, nofollow">'),
    '테스트 페이지에 noindex, nofollow 메타 태그가 있어야 합니다.');
$assert(str_contains($sandbox, '<link rel="canonical" href="' . $testUrl . '">'),
    '테스트 페이지 canonical 주소가 /map/embed-test여야 합니다.');
$assert(substr_count($sandbox, '<h1') === 1 && substr_count($sandbox, '<main') === 1,
    '테스트 페이지에 h1과 main이 각각 하나씩 있어야 합니다.');
$assert(!str_contains($sandbox, 'assets/js/google-ads.js'),
    '테스트 페이지에는 광고 스크립트가 포함되지 않아야 합니다.');

// 기본 화면: 외부 사이트 본문 맥락 안에 iframe + labor-map-widget.js가 이어서 탑재되어야 한다.
$assert(preg_match('~<div class="mock-embed-mount" data-embed-mount>\s*<iframe\b[^>]*src="[^"]*/map/embed\?view=map"[^>]*></iframe><script\b[^>]*src="[^"]*/assets/js/labor-map-widget\.js\?v=\d+"[^>]*async></script>\s*</div>~s', $sandbox) === 1,
    '기본 화면의 외부 본문 안에 iframe과 labor-map-widget.js 위젯 스크립트가 이어서 들어가야 합니다.');

// 필수 컨트롤: 프리셋, 삽입 방식, 원본 주소, 폭 전환(360·390·768·960·100%), 붙여넣기 영역, 높이 상태 표시
foreach ([
    'data-test-preset="default"', 'data-test-preset="seoul"', 'data-test-preset="gyeonggi"',
    'data-test-preset="wages"', 'data-test-preset="visit"',
    'data-test-format="widget"', 'data-test-format="iframe"',
    'data-test-origin="local"', 'data-test-origin="prod"',
    'data-test-width="360px"', 'data-test-width="390px"', 'data-test-width="768px"',
    'data-test-width="960px"', 'data-test-width="100%"',
    'data-test-region', 'data-test-topic', 'data-test-org', 'data-test-view', 'data-test-visit',
    'data-telemetry-height', 'data-telemetry-url',
    'data-snippet-input', 'data-snippet-apply',
] as $needle) {
    $assert(str_contains($sandbox, $needle), "테스트 페이지에 필요한 컨트롤이 없습니다: $needle");
}

// 지도 하단 코드 생성기에는 테스트 페이지 링크가 연결되고, 공개 임베드에는 노출되지 않아야 한다.
$builder = strstr($map, 'id="map-embed-builder"') ?: '';
$assert(str_contains($builder, 'href="' . $testUrl . '"'),
    '지도 하단 붙이기 구역에 외부 페이지 붙이기 테스트 링크가 있어야 합니다.');
$assert(!str_contains($embedDefault, 'embed-test'),
    '외부 삽입판(/map/embed)에는 테스트 페이지 링크가 없어야 합니다.');

// visit=confirmed 초기 필터 검증
$regions = laborMapRegions();
$assert(laborMapInitialFilters(['visit' => 'confirmed'], $regions) === ['region' => '', 'topic' => '', 'view' => 'map', 'visit' => 'confirmed'],
    'visit=confirmed 초기 필터를 허용해야 합니다.');
foreach ([['visit' => '1'], ['visit' => 'all'], ['visit' => ['confirmed']]] as $badQuery) {
    $assert(!isset(laborMapInitialFilters($badQuery, $regions)['visit']),
        '허용되지 않은 visit 값은 무시해야 합니다.');
}
$assert(str_contains($embedVisit, 'data-map-visit-only checked')
    && str_contains($embedVisit, '전국 · 모든 상황 · 방문 확인'),
    '/map/embed?visit=confirmed는 방문 확인만 보기 체크박스와 범위 안내를 반영해야 합니다.');
$assert(!str_contains($embedDefault, 'data-map-visit-only checked'),
    '기본 /map/embed는 방문 확인만 보기 체크박스가 꺼져 있어야 합니다.');

// 라우터·.htaccess·배포 포함·.gitignore 충돌 없음 확인
$assert(preg_match('~^RewriteRule \^map/embed-test/\?\$ map/embed-sandbox\.php \[L\]$~m', file_get_contents($root . '/.htaccess')) === 1,
    '/map/embed-test 경로가 .htaccess에 있어야 합니다.');
$assert(str_contains(file_get_contents($root . '/tests/support/dev-router.php'), "'~^/map/embed-test/?$~' => 'map/embed-sandbox.php'"),
    '로컬 개발 라우터에 /map/embed-test 규칙이 있어야 합니다.');

$exclude = preg_match("~'exclude' => \[(.*?)\n    \],~s", file_get_contents($root . '/api/deploy.php'), $block) === 1
    && preg_match_all("~'([^']+)'~", preg_replace('~//.*~', '', $block[1]), $names) ? $names[1] : [];
$assert(in_array('tests', $exclude, true), '배포 제외 목록을 읽지 못했습니다.');

$gitignoreLines = array_values(array_filter(array_map('trim', file($root . '/.gitignore', FILE_IGNORE_NEW_LINES)), static fn (string $line): bool => $line !== '' && $line[0] !== '#' && $line[0] !== '!'));
$files = ['map/embed-sandbox.php', 'assets/css/labor-map-embed-test.css', 'assets/js/labor-map-embed-test.js'];
foreach ($files as $file) {
    $assert(is_file("$root/$file") && !deploymentPathIsExcluded($file, $exclude), "배포에 포함되어야 합니다: $file");
    foreach ($gitignoreLines as $pattern) {
        $clean = rtrim($pattern, '/');
        $assert(!fnmatch($clean, basename($file)) && !fnmatch($clean, $file), ".gitignore 패턴($pattern)과 충돌하지 않아야 합니다: $file");
    }
    $assert($file === 'map/embed-sandbox.php' || str_contains($sandbox, "$file?v="),
        "테스트 페이지가 캐시 버전이 붙은 정적 파일을 불러와야 합니다: $file");
}

echo "노동인권 지도 외부 붙이기 테스트 페이지 검증 통과\n";
