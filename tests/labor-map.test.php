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
$mapPins = laborMapGoogleCatalog($catalog);
$assert(count($mapPins) === $coordinates, '상담과 신고·방문 접수의 공개 검증 좌표를 모두 지도에 사용합니다.');
foreach ($catalog as $entry) {
    $pin = $mapPins[$entry['id']] ?? null;
    if ($entry['point'] === null) {
        $assert($pin === null, '건물 좌표 없는 기관은 핀을 만들지 않습니다.');
    } else {
        $assert($pin === ['name' => $entry['name'], 'region' => $entry['regions'][0],
            'lat' => $entry['point']['lat'], 'lng' => $entry['point']['lon']],
            '프레임에는 공개 이름, 지역 및 검증 좌표만 보냅니다.');
    }
}
foreach ($regions as $area) {
    $bounds = laborMapRegionBounds($area);
    $assert($bounds['south'] >= 33 && $bounds['north'] <= 39 && $bounds['west'] >= 124.4 && $bounds['east'] <= 132
        && $bounds['south'] < $bounds['north'] && $bounds['west'] < $bounds['east'], '좌표 없는 결과에도 실제 지역 경계를 사용합니다.');
}
$assert($coordinates >= 2, '거리순을 비교할 수 있는 실제 공개 건물 좌표가 필요합니다.');
$assert($reportOnly > 0, '연락만 확인된 신고 전용 창구를 보존해야 합니다.');
$assert(array_map('laborMapDensity', [0, 1, 9, 10, 19, 20]) === [0, 1, 1, 2, 2, 3],
    '첫 렌더의 지역 색 농도는 창구 수 범례와 같아야 합니다.');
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

$officeCandidate = array_replace($catalog[0], ['id' => 'HB-TEST', 'public' => true, 'channel' => 'office',
    'regions' => ['11'], 'topics' => [], 'visit' => 'check', 'address' => '', 'point' => null,
    'infoUrl' => 'https://example.org/office']);
$officeEntry = laborMapPublicOrganization($officeCandidate, $regions);
$assert($officeEntry !== null && $officeEntry['channel'] === 'office', '새 기관은 사무실 유형으로 읽습니다.');
$assert(laborMapPublicOrganization(array_replace($officeCandidate, ['topics' => ['wages']]), $regions) === null,
    '사무실 유형에는 상담 분야를 지정할 수 없습니다.');
$assert(laborMapPublicOrganization(array_replace($officeCandidate, ['visit' => 'confirmed', 'address' => '검증로 3']), $regions) === null,
    '사무실 유형에는 방문 확인을 지정할 수 없습니다.');
$officeData = ['region' => '11', 'address' => '서울특별시 종로구 검증로 3', 'source' => 'https://example.org/office',
    'visit' => 'consult', 'visitSource' => 'https://example.org/visit', 'placeId' => 'SyntheticPlace', 'accuracy' => 'building'];
$officeData = laborMapOffices([$officeEntry], [$officeEntry['id'] => $officeData]);
$assert(!isset($officeData[$officeEntry['id']]['visit']) && !isset($officeData[$officeEntry['id']]['placeId']),
    '사무실 유형은 방문 유형과 브라우저 조회용 장소 ID를 가져오지 않습니다.');
$entry = $officeEntry;
$initial = laborMapInitialFilters([], $regions);
$geocoding = [];
$offices = $officeData;
$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$embedded = true;
ob_start();
require __DIR__ . '/../includes/labor-map/result.php';
$result = ob_get_clean();
$assert(str_contains($result, '사무실 주소 · 방문 전 확인') && str_contains($result, '기관 공식 안내')
    && !str_contains($result, '상담') && !str_contains($result, 'data-map-visit-confirmed'),
    '사무실 카드에는 기관 공식 안내와 방문 전 확인을 표시합니다.');

$byId = array_column($catalog, null, 'id');
$offices = laborMapOffices($catalog);
$entry = $byId['YL-730E4743CEAE5C'];
ob_start();
require __DIR__ . '/../includes/labor-map/result.php';
$result = ob_get_clean();
$assert(str_contains($result, '심리상담 02-2199-7226') && str_contains($result, '대표전화 02-2199-7220')
    && str_contains($result, '노동법률상담 02-2199-7227')
    && str_contains($result, '원효로97길 30, 2층') && !str_contains($result, 'data-map-visit-confirmed'),
    '용산구의 사무실 주소와 전화 용도를 각각 표시합니다.');
$entry = $byId['YL-A1558B5A508C52'];
ob_start();
require __DIR__ . '/../includes/labor-map/result.php';
$result = ob_get_clean();
$assert(str_contains($result, '무극로292번길 22, 1층') && !str_contains($result, 'tel:')
    && !str_contains($result, '길찾기') && !str_contains($result, 'data-map-visit-confirmed')
    && !str_contains($result, 'data-map-show-location'),
    '음성은 기존 조사 ID로 공개 사무실 주소만 표시합니다.');
$entry = $byId['YL-905CCBB0722454'];
ob_start();
require __DIR__ . '/../includes/labor-map/result.php';
$result = ob_get_clean();
$assert(str_contains($result, 'tel:0522837971') && !str_contains($result, '삼산중로 144')
    && !str_contains($result, '길찾기') && !str_contains($result, 'data-map-visit-confirmed')
    && !str_contains($result, 'data-map-show-location') && !isset($offices[$entry['id']]),
    '울산 남구의 기존 상담 연락처를 유지하고 사용허가 갱신을 확인하지 못한 사무실을 표시하지 않습니다.');

putenv('LABOR_MAP_GOOGLE_ENABLED=0');
putenv('LABOR_MAP_GOOGLE_BROWSER_KEY=mock-browser-key');
$assert(laborMapGoogleKey() === null, '활성화되지 않으면 브라우저용 키를 사용하지 않아야 합니다.');
putenv('LABOR_MAP_GOOGLE_ENABLED=1');
putenv('LABOR_MAP_GOOGLE_BROWSER_KEY=');
$assert(laborMapGoogleKey() === null, '키가 없으면 기본 지도가 유지되어야 합니다.');
putenv('LABOR_MAP_GOOGLE_BROWSER_KEY=mock-browser-key');
$assert(laborMapGoogleKey() === 'mock-browser-key', '명시적으로 활성화된 프로세스 키를 사용할 수 있어야 합니다.');

$_GET = ['region' => '41', 'topic' => 'wages', 'view' => 'list', 'key' => 'unpublished-key',
    'search' => 'unpublished-search', 'location' => 'unpublished-location'];
ob_start();
require __DIR__ . '/../map/embed.php';
$embed = ob_get_clean();
preg_match_all('~href="([^"]+)" data-map-full-link~', $embed, $links);
$assert(count($links[1]) === 2, '임베드에 전체 지도 열기와 위치로 찾기 링크가 있어야 합니다.');
foreach ($links[1] as $link) {
    parse_str(parse_url(html_entity_decode($link), PHP_URL_QUERY), $query);
    $assert($query === ['region' => '41', 'topic' => 'wages', 'view' => 'list'], '첫 렌더에서 공개 필터만 전달해야 합니다.');
}
$assert(!str_contains($embed, 'unpublished-'), '키와 사용자 검색·위치는 임베드에 포함하지 않습니다.');
$assert(!str_contains($embed, 'map/google') && !str_contains($embed, 'mock-browser-key')
    && !str_contains($embed, 'data-map-google'), '키가 있는 서버에서도 공개 임베드는 Google 프레임을 만들 수 없습니다.');
$assert(!str_contains($embed, 'data-map-office='), '공개 임베드는 기존 상담·신고 목록을 사용합니다.');
$assert(preg_match('~<section class="map-national"[^>]*>.*data-entry="YL-ABF5B432CB2854"(?:(?!>).)*>~s', $embed) === 1,
    '전국 상담 창구는 지역 필터가 있는 첫 응답에도 별도 표시해야 합니다.');
echo "노동인권 지도 공개 목록 검증 통과 (" . count($catalog) . "곳, 좌표 " . $coordinates . "곳)\n";
