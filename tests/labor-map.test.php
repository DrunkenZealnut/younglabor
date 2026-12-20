<?php

require __DIR__ . '/../includes/LaborMap.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$regions = laborMapRegions();
$assert(count($regions) === 17, '전국 시·도 경계 17개가 있어야 합니다.');
$catalog = laborMapOrganizations();
$coverage = [];
$coordinates = 0;
$reportOnly = 0;
foreach ($catalog as $entry) {
    $coverage = array_merge($coverage, $entry['regions']);
    $coordinates += (int) ($entry['point'] !== null);
    $reportOnly += (int) ($entry['channel'] === 'report' && $entry['visit'] === 'check');
}
$assert(!array_diff(array_keys($regions), $coverage), '모든 시·도에 확인된 상담 경로가 있어야 합니다.');
$assert($coordinates >= 2, '거리순을 비교할 수 있는 실제 공개 건물 좌표가 필요합니다.');
$assert($reportOnly > 0, '연락만 확인된 신고 전용 창구를 보존해야 합니다.');
$assert(laborMapInitialFilters(['region' => ['11'], 'topic' => 'free text', 'view' => 'list', 'key' => 'private'], $regions)
    === ['region' => '', 'topic' => '', 'view' => 'list'], '임베드는 지정된 초기 필터만 허용해야 합니다.');

$candidate = $catalog[0];
$candidate['public'] = true;
foreach (['internal_notes', 'private_address', 'personal_phone', 'raw'] as $field) {
    $candidate[$field] = '비공개 기록';
}
$clean = laborMapPublicOrganization($candidate, $regions);
$assert($clean !== null, '공개용 행을 변환할 수 있어야 합니다.');
$assert(!str_contains(json_encode($clean, JSON_UNESCAPED_UNICODE), '비공개 기록'), '허용 목록 외 필드는 제거해야 합니다.');
$candidate['public'] = false;
$assert(laborMapPublicOrganization($candidate, $regions) === null, '공개 승인 없는 행은 제외해야 합니다.');
$candidate['public'] = true;
$candidate['phone'] = '010-1234-5678';
$assert(laborMapPublicOrganization($candidate, $regions) === null, '개인 휴대전화가 든 행은 제외해야 합니다.');
$candidate['phone'] = $clean['phone'];
$candidate['point'] = ['lat' => 0, 'lon' => 0, 'source' => 'https://example.org/'];
$assert(laborMapPublicOrganization($candidate, $regions) === null, '범위 밖 좌표는 제외해야 합니다.');
$candidate['point'] = $clean['point'];
$candidate['visit'] = 'check';
$candidate['address'] = '비공개 기록';
$assert(laborMapPublicOrganization($candidate, $regions) === null, '방문 미확인 행의 주소는 발행할 수 없습니다.');

putenv('LABOR_MAP_GOOGLE_ENABLED=0');
putenv('LABOR_MAP_GOOGLE_BROWSER_KEY=mock-browser-key');
$assert(laborMapGoogleKey() === null, '활성화되지 않으면 브라우저용 키를 사용하지 않아야 합니다.');
putenv('LABOR_MAP_GOOGLE_ENABLED=1');
putenv('LABOR_MAP_GOOGLE_BROWSER_KEY=');
$assert(laborMapGoogleKey() === null, '키가 없으면 기본 지도가 유지되어야 합니다.');
putenv('LABOR_MAP_GOOGLE_BROWSER_KEY=mock-browser-key');
$assert(laborMapGoogleKey() === 'mock-browser-key', '명시적으로 활성화된 프로세스 키를 사용할 수 있어야 합니다.');
echo "노동인권 지도 공개 목록 검증 통과 (" . count($catalog) . "곳, 좌표 " . $coordinates . "곳)\n";
