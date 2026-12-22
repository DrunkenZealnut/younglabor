<?php

// 붙이기 매뉴얼(/map/guide): 경로·본문·코드 예시, 지도 하단 링크, 외부 삽입판 제외, 배포 포함 확인
require_once __DIR__ . '/../includes/LaborMap.php';
require_once __DIR__ . '/../includes/DeploySafety.php';
putenv('LABOR_MAP_GOOGLE_ENABLED=0');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$root = dirname(__DIR__);
$render = static function (string $page) use ($root): string {
    global $site, $theme;
    $_GET = [];
    ob_start();
    require $root . '/map/' . $page . '.php';
    return (string) ob_get_clean();
};
$guide = $render('guide');
$map = $render('index');
$embed = $render('embed');
$guideUrl = htmlspecialchars(url('map/guide'), ENT_QUOTES, 'UTF-8');

$assert(str_contains($guide, '<link rel="canonical" href="' . $guideUrl . '">')
    && str_contains($guide, '<title>노동인권 지도 붙이기 매뉴얼 - ')
    && str_contains($guide, '<meta name="description" content="우리 홈페이지에 노동인권 지도를'), '매뉴얼의 제목·설명·canonical이 있어야 합니다.');
$assert(substr_count($guide, '<h1') === 1 && str_contains($guide, '지도로 돌아가기</a>'), '매뉴얼에 제목과 지도로 돌아가는 링크가 있어야 합니다.');

// 화면에 보이는 코드 글자. 속성 안의 &는 &amp;로 보여야 그대로 붙여 쓸 수 있다.
preg_match_all('~<pre>(.*?)</pre>~s', $guide, $codes);
$assert(array_map(static fn (string $code): string => html_entity_decode($code, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $codes[1]) === [
    '<iframe src="https://younglabor.kr/map/embed?region=11&amp;view=map" title="내 곁의 노동인권 지도" width="100%" height="720" loading="lazy" style="display:block;width:100%;border:0"></iframe>',
    '<a href="https://younglabor.kr/map?region=11&amp;topic=wages&amp;view=map" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:12px 16px;border:1px solid #111;background:#cee84f;color:#111;font-weight:700;text-decoration:none">내 곁의 노동인권 지도 · 청쎈 ↗</a>',
], '매뉴얼의 코드 예시가 원본과 달라졌습니다.');

$exclude = preg_match("~'exclude' => \[(.*?)\n    \],~s", file_get_contents($root . '/api/deploy.php'), $block) === 1
    && preg_match_all("~'([^']+)'~", preg_replace('~//.*~', '', $block[1]), $names) ? $names[1] : [];
$assert(in_array('tests', $exclude, true), '배포 제외 목록을 읽지 못했습니다.');
$files = ['map/guide.php', 'assets/css/labor-map-guide.css', 'assets/images/labor-map-guide/builder.webp', 'assets/images/labor-map-guide/embedded.webp'];
foreach ($files as $file) {
    $assert(is_file("$root/$file") && !deploymentPathIsExcluded($file, $exclude), "배포에 포함되어야 합니다: $file");
    $assert($file === 'map/guide.php' || str_contains($guide, "$file?v="), "매뉴얼이 파일을 불러와야 합니다: $file");
}
$assert(!str_contains($guide, 'data:image') && preg_match_all('~<img src="[^"]*labor-map-guide/[^"]*"[^>]* alt="[^"]+"~', $guide) === 2,
    '매뉴얼 이미지는 파일로 두고 대체 텍스트를 붙여야 합니다.');

$assert(preg_match('~^RewriteRule \^map/guide/\?\$ map/guide\.php \[L\]$~m', file_get_contents($root . '/.htaccess')) === 1,
    '/map/guide 경로가 .htaccess에 있어야 합니다.');

$builder = strstr($map, 'id="map-embed-builder"') ?: '';
$assert(preg_match('~data-embed-copy>.*?<a [^>]*href="' . preg_quote($guideUrl, '~') . '" target="_blank" rel="noopener">붙이는 방법 매뉴얼 보기~s', $builder) === 1,
    '지도 하단의 코드 복사 단추 뒤에 새 탭으로 여는 매뉴얼 링크가 있어야 합니다.');
$assert(!str_contains($embed, 'map/guide') && !str_contains($embed, '매뉴얼'), '외부 삽입판에는 매뉴얼 링크가 없어야 합니다.');
echo "노동인권 지도 붙이기 매뉴얼 검증 통과\n";
