<?php
// 단체 등록 정보: 바닥글(모든 공개 페이지)과 청쎈 소개에 단체명·영문명·고유번호·주소·공식 도메인이 한글과 영문으로 나온다
//   fails_when=siteOrganization() 값이 고유번호증·영문 증명서와 달라지거나, footer.php·about.php에서 등록 정보 블록이 빠짐;
$root = dirname(__DIR__);
function failOrg(string $m): void { fwrite(STDERR, $m . "\n"); exit(1); }
$_SERVER['HTTP_HOST'] = 'localhost:8080';
require $root . '/config.php';
require_once $root . '/includes/PublicContent.php';
require_once $root . '/includes/SiteContent.php';

$org = siteOrganization();
$expected = [
    'name' => '청년노동자인권센터',
    'short_name' => '청쎈',
    'name_en' => "Youth Workers' Human Rights Center",
    'representative_en' => 'Changsu Kim',
    'registration_number' => '133-82-74695',
    'postal_code' => '03074',
    'address' => '서울특별시 종로구 성균관로 12, 5층',
    'address_en' => '5F, 12 Seonggyungwan-ro, Jongno-gu, Seoul 03074, Republic of Korea',
    'domain' => 'younglabor.kr',
];
foreach ($expected as $key => $value) if (($org[$key] ?? null) !== $value) failOrg("단체 정보 '$key'가 다릅니다.");
if ($org['representative'] !== $site['representative']) failOrg('대표 이름이 사이트 설정과 다릅니다.');
if (!filter_var($org['email'], FILTER_VALIDATE_EMAIL) || !str_ends_with($org['email'], '@' . $org['domain'])) failOrg('이메일이 공식 도메인 주소가 아닙니다.');
if (!preg_match('/^\d{3}-\d{2}-\d{5}$/', $org['registration_number'])) failOrg('고유번호 형식이 다릅니다.');

// 바닥글을 실제로 그려 본다(모든 공개 페이지가 같은 footer.php를 쓴다)
ob_start(); require $root . '/includes/footer.php'; $footer = html_entity_decode(ob_get_clean(), ENT_QUOTES, 'UTF-8');
if (!preg_match('~<div class="footer-org">(.*?)</div>~s', $footer, $block)) failOrg('바닥글에 단체 정보 블록이 없습니다.');
foreach (['청년노동자인권센터(약칭 청쎈)', '고유번호 133-82-74695', '(03074) 서울특별시 종로구 성균관로 12, 5층', 'younglabor.kr은 청년노동자인권센터가 직접 운영하는 공식 웹사이트입니다.', "Youth Workers' Human Rights Center", 'Representative: Changsu Kim', '5F, 12 Seonggyungwan-ro, Jongno-gu, Seoul 03074, Republic of Korea', "younglabor.kr is the official website and domain of Youth Workers' Human Rights Center."] as $needle) {
    if (!str_contains($block[1], $needle)) failOrg("바닥글 단체 정보에 '$needle'이 없습니다.");
}
if (substr_count($block[1], 'lang="en"') !== 2) failOrg('바닥글 영문 줄에 lang="en"이 없습니다.');

// 청쎈 소개: 단체 정보 구역이 siteOrganization()을 읽어 표로 보여 준다
$about = file_get_contents($root . '/about.php');
if (!str_contains($about, 'id="organization"') || !str_contains($about, 'siteOrganization()') || !str_contains($about, 'class="org-facts"')) failOrg('청쎈 소개에 단체 정보 구역이 없습니다.');
foreach (['name', 'name_en', 'representative', 'registration_number', 'postal_code', 'address', 'address_en', 'domain', 'email'] as $key) {
    if (!str_contains($about, "\$org['$key']")) failOrg("청쎈 소개 단체 정보에 '$key'가 빠졌습니다.");
}
$css = file_get_contents($root . '/assets/css/style.css');
foreach (['.footer-org', '.org-facts', '.org-statement'] as $selector) if (!str_contains($css, $selector)) failOrg("스타일에 $selector 가 없습니다.");
echo "PASS organization info\n";
