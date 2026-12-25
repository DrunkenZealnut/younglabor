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
        $assert($pin === ['name' => $entry['name'], 'region' => laborMapPinRegion($entry),
            'lat' => $entry['point']['lat'], 'lng' => $entry['point']['lon']],
            '프레임에는 공개 이름, 핀 소재 지역 및 검증 좌표만 보냅니다.');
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

$sigunguOf = static fn (string $region, string $address): string => laborMapSigungu(['regions' => [$region], 'address' => $address]);
foreach ([
    ['11', '서울 중구 정동길 1', '11:중구'], ['26', '부산시 중구 대청로 1', '26:중구'],
    ['41', '경기도 수원시 영통구 덕영대로 1', '41:수원시'], ['41', '경기 광주시 중앙로 1', '41:광주시'],
    ['29', '광주시 북구 첨단과기로 1', '29:북구'], ['29', '전남광주통합특별시 북구 첨단과기로 1', '29:북구'],
    ['46', '전남광주통합특별시 목포시 교육로 1', '46:목포시'], ['27', '대구광역시 달성군 논공읍 1', '27:달성군'],
    ['50', '세종특별자치시 한누리대로 1', ''], ['11', '서울 양천로 10길 38', ''],
    ['11', '경기도 광주시 중앙로 1', ''], ['41', '', ''],
] as [$region, $address, $expected]) {
    $assert($sigunguOf($region, $address) === $expected, '시·군·구 판정이 다릅니다: ' . $region . ' ' . $address);
}
$assert(laborMapSigungu(['regions' => [], 'address' => ''], ['region' => '11', 'address' => '서울 영등포구 선유로 1']) === '11:영등포구',
    '전국 기관의 사무실도 주소의 시·군·구를 사용합니다.');
$assert(laborMapInitialFilters(['region' => '41', 'sigungu' => '수원시'], $regions)['sigungu'] === '수원시', '등록된 시·군·구를 엽니다.');
foreach ([['region' => '11', 'sigungu' => '수원시'], ['sigungu' => '수원시'], ['region' => '41', 'sigungu' => ['수원시']],
    ['region' => '41', 'sigungu' => '<script>'], ['region' => '50', 'sigungu' => '새롬동']] as $query) {
    $assert(!isset(laborMapInitialFilters($query, $regions)['sigungu']), '시·도에 없는 시·군·구 값은 무시해야 합니다.');
}

$candidate = $catalog[0];
$candidate['public'] = true;
foreach (['internal_notes', 'private_address', 'personal_phone', 'raw'] as $field) {
    $candidate[$field] = '비공개 기록';
}
$clean = laborMapPublicOrganization($candidate, $regions);
$assert($clean !== null, '공개용 행을 변환할 수 있어야 합니다.');
$orgTypes = laborMapOrgTypes();
$assert(array_keys($orgTypes) === ['government', 'union', 'center', 'health', 'target', 'civic'], '기관 성격은 여섯 가지입니다.');
$assert($clean['orgType'] === $candidate['orgType'], '기관 성격은 자료에 적힌 값을 씁니다.');
foreach ([null, '', 'unknown', '노동조합', ['union']] as $invalid) {
    $assert(laborMapPublicOrganization(['orgType' => $invalid] + $candidate, $regions) === null, '허용하지 않은 기관 성격은 발행할 수 없습니다.');
}
$assert(laborMapPublicOrganization(array_diff_key($candidate, ['orgType' => 1]), $regions) === null, '기관 성격이 빠진 행은 발행할 수 없습니다.');
$byName = array_column($catalog, 'orgType', 'name');
foreach (['청년노동자인권센터' => 'civic', '사단법인 희망씨' => 'civic', '전태일재단' => 'civic', '우리동네노동권찾기' => 'civic',
    '반올림 · 서울 사무국' => 'civic', '울산 노동인권센터' => 'civic', '충북 호죽 노동인권센터' => 'civic', '평택안성비정규노동센터' => 'civic', '청년유니온 · 부설 유니온센터' => 'union', '경주지부 부설 경주이주노동자 센터' => 'union',
    '수원시여성노동자복지센터' => 'target', '서울시 직장맘지원센터 · 동부권' => 'target', '공감직업환경의학센터' => 'health',
    '직업트라우마센터 · 경북북부' => 'health', '서울노동권익센터 영등포 사무소' => 'center'] as $name => $expected) {
    $assert(($byName[$name] ?? null) === $expected, "$name 의 기관 성격이 분류 기준과 다릅니다.");
}
$luminance = static function (string $hex): float {
    $parts = array_map(static function ($part) {
        $value = hexdec($part) / 255;
        return $value <= .04045 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
    }, str_split(substr($hex, 1), 2));
    return $parts[0] * .2126 + $parts[1] * .7152 + $parts[2] * .0722;
};
foreach ($orgTypes as $key => $type) {
    $levels = [$luminance($type['color']), $luminance($type['ink'])];
    $assert((max($levels) + .05) / (min($levels) + .05) >= 4.5, "$key 핀 안의 숫자·점 대비는 4.5:1 이상이어야 합니다.");
}
$assert(!str_contains(json_encode($clean, JSON_UNESCAPED_UNICODE), '비공개 기록'), '허용 목록 외 필드는 제거해야 합니다.');
$candidate['public'] = false;
$assert(laborMapPublicOrganization($candidate, $regions) === null, '공개 승인 없는 행은 제외해야 합니다.');
$candidate['public'] = true;
$candidate['phone'] = '010-1234-5678';
$assert(laborMapPublicOrganization($candidate, $regions) === null, '개인 휴대전화가 든 행은 제외해야 합니다.');
foreach (['132', '1331', '0505-930-2710'] as $specialPhone) {
    $candidate['phone'] = $specialPhone;
    $assert(laborMapPublicOrganization($candidate, $regions)['phone'] === $specialPhone,
        "특수번호·안심번호는 허용해야 합니다: $specialPhone");
}
$candidate['phone'] = $clean['phone'];
$multiCandidate = array_replace($candidate, ['regions' => ['30', '50', '44'], 'pinRegion' => '30']);
$assert(laborMapPublicOrganization($multiCandidate, $regions)['pinRegion'] === '30',
    '복수 시·도 관할 기관은 관할 시·도 안에 핀 소재 시·도(pinRegion)를 가질 수 있습니다.');
$assert(laborMapPublicOrganization(array_replace($multiCandidate, ['pinRegion' => '11']), $regions) === null,
    '관할 시·도 밖의 pinRegion은 허용하지 않습니다.');
$assert(laborMapPublicOrganization(array_replace($multiCandidate, ['pinRegion' => '']), $regions) === null,
    '복수 시·도 관할 기관에 공개 좌표가 있을 때는 pinRegion이 필수입니다.');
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
$officeAddress = '서울특별시 종로구 검증로 3';
$officeData = ['region' => '11', 'address' => $officeAddress, 'source' => 'https://example.org/office',
    'visit' => 'consult', 'visitSource' => 'https://example.org/visit', 'placeId' => 'SyntheticPlace',
    'addressHash' => hash('sha256', $officeAddress), 'accuracy' => 'building'];
$officeData = laborMapOffices([$officeEntry], [$officeEntry['id'] => $officeData]);
$assert(!isset($officeData[$officeEntry['id']]['visit'])
    && ($officeData[$officeEntry['id']]['placeId'] ?? null) === 'SyntheticPlace'
    && ($officeData[$officeEntry['id']]['accuracy'] ?? null) === 'building',
    '사무실 유형은 방문 유형을 가져오지 않되 검수된 주소 체크섬이 일치하는 장소 ID는 허용합니다.');
$staleHashOffice = laborMapOffices([$officeEntry], [$officeEntry['id'] => [
    'region' => '11', 'address' => $officeAddress, 'source' => 'https://example.org/office',
    'placeId' => 'SyntheticPlace', 'addressHash' => hash('sha256', $officeAddress . ' 변경'), 'accuracy' => 'building',
]]);
$assert(!isset($staleHashOffice[$officeEntry['id']]['placeId']),
    '사무실 주소와 체크섬이 일치하지 않는 장소 ID는 무시해야 합니다.');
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

require_once __DIR__ . '/../config.php';
$renderEmbed = static function (array $query): string {
    $_GET = $query;
    ob_start();
    require __DIR__ . '/../map/embed.php';
    return (string) ob_get_clean();
};

$embedDefault = $renderEmbed([]);
$assert(str_contains($embedDefault, 'data-result-label="기관"'), '공개 임베드도 전체 공개 기관 388곳을 기관 단위로 표시합니다.');
$assert(str_contains($embedDefault, '<span data-map-count>375</span>'), '공개 임베드의 지역 기관 수는 375곳(전국 13곳 포함 총 388곳)이어야 합니다.');
$assert(str_contains($embedDefault, 'data-map-visit-only'), '공개 임베드에서도 방문 확인 필터를 제공해야 합니다.');
$assert(str_contains($embedDefault, 'data-map-office-legend') && str_contains($embedDefault, '방문이 확인된 장소'),
    '공개 임베드 범례는 방문 확인 장소와 사무실 주소를 구분해야 합니다.');
$assert(str_contains($embedDefault, 'Overture Maps Foundation Buildings') && str_contains($embedDefault, 'Qian Shi et al.')
    && str_contains($embedDefault, 'CC BY 4.0') && str_contains($embedDefault, 'ODbL 1.0')
    && str_contains($embedDefault, 'CDLA-Permissive-2.0') && str_contains($embedDefault, 'Foursquare-OS-Places-NOTICE.txt'),
    '공개 임베드 하단에도 건물 좌표 라이선스 출처와 Foursquare NOTICE를 표시해야 합니다.');

preg_match_all('~data-entry="([^"]+)"~', $embedDefault, $embedEntries);
$assert(count($embedEntries[1]) === 388 && count(array_unique($embedEntries[1])) === 388,
    '공개 임베드에 중복 없이 388개 기관이 렌더링되어야 합니다.');
preg_match_all('~data-map-office="([^"]+)"~', $embedDefault, $embedOffices);
$assert(count($embedOffices[1]) === 171, '공개 임베드에 사무실 주소 표시 대상 171곳이 포함되어야 합니다.');
preg_match_all('~data-map-visit-confirmed~', $embedDefault, $embedVisits);
$assert(count($embedVisits[0]) === 182, '공개 임베드에 방문 확인 182곳(기본 150 + 검수 32)이 반영되어야 합니다.');
preg_match_all('~data-map-pin="([^"]+)"~', $embedDefault, $embedPins);
$assert(count($embedPins[1]) === 273 && count(array_unique($embedPins[1])) === 273,
    '공개 임베드 SVG 핀은 공개 라이선스 좌표 273곳이어야 합니다.');
preg_match_all('~data-map-pin="[^"]+"[^>]*data-pin-kind="office"~s', $embedDefault, $embedOfficePins);
$assert(count($embedOfficePins[0]) === 148, '공개 임베드 사무실 핀은 148곳(방문 핀 125곳과 합쳐 273곳)이어야 합니다.');

$googleOnly = json_decode(file_get_contents(__DIR__ . '/../includes/labor-map/browser-geocoding.json'), true, 512, JSON_THROW_ON_ERROR);
$assert(count($googleOnly) === 36, 'Google 전용 좌표 대상은 36곳이어야 합니다.');
$assert(array_intersect(array_keys($googleOnly), $embedPins[1]) === [],
    'Google 전용 좌표 36곳은 공개 임베드 핀에 절대 포함되지 않아야 합니다.');

$renderFullMap = static function (array $query): string {
    global $site, $theme;
    $_GET = $query;
    putenv('LABOR_MAP_GOOGLE_ENABLED=0');
    $embedded = false;
    ob_start();
    require __DIR__ . '/../map/index.php';
    return (string) ob_get_clean();
};
$fullMapDefault = $renderFullMap([]);
putenv('LABOR_MAP_GOOGLE_ENABLED=1');
preg_match_all('~data-map-pin="([^"]+)"~', $fullMapDefault, $fullMapPins);
$assert(count($fullMapPins[1]) === 273 && count(array_unique($fullMapPins[1])) === 273,
    '전체 지도 SVG 핀도 공개 라이선스 좌표 273곳이어야 합니다.');
preg_match_all('~data-map-pin="[^"]+"[^>]*data-pin-kind="office"~s', $fullMapDefault, $fullMapOfficePins);
$assert(count($fullMapOfficePins[0]) === 148, '전체 지도 사무실 핀은 148곳(방문 핀 125곳과 합쳐 273곳)이어야 합니다.');

$newFourteen = [
    'YL-55AD28167C355A' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-656135F2991B5E' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-6748344D04085F' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-67B85820D46C55' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-6A1EECF2E97654' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-8C13AF3869845B' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-A93584842F3155' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-AB7F3028A7B658' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-FEE3DAA3A04A53' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-084A2425A27359' => ['kind' => 'office', 'accuracy' => 'complex'],
    'YL-3E2CE9129C2A53' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-77267F04443553' => ['kind' => 'office', 'accuracy' => 'building'],
    'YL-44ECF1E232BD53' => ['kind' => 'visit', 'accuracy' => 'building'],
    'HB-260000-10' => ['kind' => 'office', 'accuracy' => 'building'],
];
foreach (['전체 지도' => $fullMapDefault, '공개 임베드' => $embedDefault] as $surface => $html) {
    foreach ($newFourteen as $id => $expected) {
        $pinPattern = '~<g class="map-pin"[^>]*data-map-pin="' . preg_quote($id, '~') . '"[^>]*>~s';
        $assert(preg_match($pinPattern, $html, $pinMatch) === 1, "$surface 에 신규 공개 좌표 핀이 있어야 합니다: $id");
        $tag = $pinMatch[0];
        $assert(str_contains($tag, 'data-pin-accuracy="' . $expected['accuracy'] . '"'),
            "$surface 핀 정밀도가 일치해야 합니다: $id");
        if ($expected['kind'] === 'visit') {
            $assert(!str_contains($tag, 'data-pin-kind="office"'), "$surface 방문 승격 핀은 사무실 핀이 아니어야 합니다: $id");
        } else {
            $assert(str_contains($tag, 'data-pin-kind="office"'), "$surface 사무실 핀 표기가 있어야 합니다: $id");
        }
    }
}

$extractCard = static function (string $html, string $id): string {
    $pattern = '~<details class="map-result" data-entry="' . preg_quote($id, '~') . '".*?</details>~s';
    return preg_match($pattern, $html, $match) === 1 ? $match[0] : '';
};

foreach (['전체 지도' => $fullMapDefault, '공개 임베드' => $embedDefault] as $surface => $html) {
    $card = $extractCard($html, 'HB-260000-60');
    $assert(str_contains($card, '우리동네노동권찾기') && str_contains($card, 'href="tel:0260811700"')
        && str_contains($card, '서울특별시 동대문구 휘경로7길 3, 지하') && str_contains($card, '사무실 주소 · 방문 전 확인')
        && !str_contains($card, 'data-map-visit-confirmed'),
        "$surface 우리동네노동권찾기는 전화와 사무실 주소를 보여 주고 방문 확인에서 제외해야 합니다.");
    $assert(preg_match('~<g class="map-pin"[^>]*data-map-pin="HB-260000-60"[^>]*data-pin-kind="office"~s', $html) === 1,
        "$surface 우리동네노동권찾기 핀은 사무실 핀이어야 합니다.");
}

foreach (['전체 지도' => $fullMapDefault, '공개 임베드' => $embedDefault] as $surface => $html) {
    $card = $extractCard($html, 'HB-260000-64');
    $assert(str_contains($card, '청년노동자인권센터') && str_contains($card, '서울특별시 종로구 성균관로 12, 5층')
        && str_contains($card, 'href="https://younglabor.kr/"') && str_contains($card, '사무실 주소 · 방문 전 확인')
        && !str_contains($card, 'data-map-visit-confirmed'),
        "$surface 청년노동자인권센터는 사무실 주소와 공식 홈페이지를 보여 주고 방문 확인에서 제외해야 합니다.");
    $assert(!str_contains($card, 'href="tel:') && !str_contains($card, '전화'),
        "$surface 전화가 없는 청년노동자인권센터 카드에는 전화 안내가 없어야 합니다.");
    $assert(preg_match('~<g class="map-pin"[^>]*data-map-pin="HB-260000-64"[^>]*data-pin-kind="office"~s', $html) === 1,
        "$surface 청년노동자인권센터 핀은 사무실 핀이어야 합니다.");
}

$googleOnlyOffices = [
    'YL-31D62E86F4A558' => ['region' => '42', 'placeId' => 'ChIJcWvZLtDlYjURT6331-22TkA', 'officeOnly' => false],
    'YL-A3AC5A24B5D45D' => ['region' => '43', 'placeId' => 'ChIJi6uzMUSGZDURlaBFTh-U3HA', 'officeOnly' => false],
    'YL-ABF5B432CB2854' => ['region' => '11', 'placeId' => 'ChIJuZlKNduefDUR6RSemqyknuo', 'officeOnly' => false],
    'YL-C26209A3BE1D5C' => ['region' => '42', 'placeId' => 'ChIJPzBwV-TlYTURjTW5RFuI064', 'officeOnly' => false],
    'YL-A1558B5A508C52' => ['region' => '43', 'placeId' => 'ChIJbclErYe-ZDURIpQ_FhWeJ2A', 'officeOnly' => true],
    'HB-260000-98' => ['region' => '11', 'placeId' => 'ChIJOSAGiOaefDUR8f8Ba-S8-5I', 'officeOnly' => true],
];
$assert(array_intersect(array_keys($googleOnlyOffices), $embedPins[1]) === []
    && array_intersect(array_keys($googleOnlyOffices), $fullMapPins[1]) === [],
    '신규 Google 전용 사무실 6곳은 자체 SVG·공개 임베드 핀에 절대 포함되지 않아야 합니다.');

$renderFullMapWithGoogle = static function (array $query): string {
    global $site, $theme;
    $_GET = $query;
    putenv('LABOR_MAP_GOOGLE_ENABLED=1');
    putenv('LABOR_MAP_GOOGLE_BROWSER_KEY=mock-browser-key');
    putenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_ENABLED=1');
    putenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_KEY=mock-browser-geocode-key');
    $embedded = false;
    ob_start();
    require __DIR__ . '/../map/index.php';
    return (string) ob_get_clean();
};
$fullMapGoogle = $renderFullMapWithGoogle([]);
putenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_ENABLED=0');
putenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_KEY=');
preg_match_all('~data-map-google-pin~', $fullMapGoogle, $googlePinCards);
$assert(count($googlePinCards[0]) === 42, 'Google 브라우저 조회 활성화 시 총 42곳(방문 36 + 사무실 6)이 후보로 표시되어야 합니다.');
foreach ($googleOnlyOffices as $id => $meta) {
    $card = $extractCard($fullMapGoogle, $id);
    $assert($card !== '' && str_contains($card, 'data-map-google-pin')
        && str_contains($card, 'data-map-office="' . $meta['region'] . '"')
        && !str_contains($card, 'data-map-visit-confirmed'),
        "Google 지역 지도 활성화 시 신규 사무실 6곳은 Google 사무실 후보이며 방문 확인에서 제외되어야 합니다: $id");
    $expectedLabel = $meta['officeOnly'] ? '사무실 주소 · 방문 전 확인' : '사무실 주소 · 방문 전 전화 확인';
    $assert(str_contains($card, $expectedLabel), "사무실 표시 문구가 유형과 일치해야 합니다: $id");
    if ($meta['officeOnly']) {
        $assert(str_contains($card, 'data-map-office-only'), "한비넷 사무실은 officeOnly 속성이 있어야 합니다: $id");
    }
    $embedCard = $extractCard($embedDefault, $id);
    $assert($embedCard !== '' && !str_contains($embedCard, 'data-map-google-pin')
        && !str_contains($embedCard, 'data-map-show-location'),
        "공개 임베드에는 Google 전용 사무실 핀이나 위치 보기 버튼이 노출되지 않아야 합니다: $id");
}
$eumseongGoogleCard = $extractCard($fullMapGoogle, 'YL-A1558B5A508C52');
$assert(str_contains($eumseongGoogleCard, '무극로292번길 22, 1층') && !str_contains($eumseongGoogleCard, 'tel:')
    && !str_contains($eumseongGoogleCard, '길찾기') && !str_contains($eumseongGoogleCard, '기관 공식 안내')
    && !str_contains($eumseongGoogleCard, 'data-map-visit-confirmed')
    && preg_match('~data-map-show-location[^>]*hidden~', $eumseongGoogleCard) === 1,
    '음성은 Google 지도 활성화 시에도 전화·길찾기·방문 확인을 비노출로 보존하고 위치 보기 버튼은 조회 전 숨겨야 합니다.');
$yeongdeungpoGoogleCard = $extractCard($fullMapGoogle, 'HB-260000-98');
$assert(str_contains($yeongdeungpoGoogleCard, '국회대로44길 10, 서울시노동자복지관 4층')
    && str_contains($yeongdeungpoGoogleCard, 'tel:0269254349') && !str_contains($yeongdeungpoGoogleCard, '길찾기'),
    '서울노동권익센터 영등포 사무소(HB-260000-98)는 사무실 주소와 대표전화를 유지하고 방문 확인에서 제외되어야 합니다.');
foreach (['YL-CFF1EE2C77D251', 'YL-DEFD80A634DE57', 'HB-260000-13'] as $pendingId) {
    $pendingCard = $extractCard($fullMapGoogle, $pendingId);
    $assert($pendingCard !== '' && !str_contains($pendingCard, 'data-map-google-pin')
        && !in_array($pendingId, $fullMapPins[1], true),
        "보류 3곳은 공개 핀과 Google 전용 후보 모두에서 제외되어야 합니다: $pendingId");
}

$dongbusanCard = $extractCard($embedDefault, 'YL-44ECF1E232BD53');
$assert($dongbusanCard !== '' && str_contains($dongbusanCard, 'data-map-visit-confirmed')
    && !str_contains($dongbusanCard, 'data-map-office=') && str_contains($dongbusanCard, 'data-lat=')
    && str_contains($dongbusanCard, 'Qian Shi et al.') && str_contains($dongbusanCard, 'CC BY 4.0'),
    '부산 동부산노동상담소(YL-44ECF1E232BD53)는 방문 상담 확인 핀과 Overture Buildings 출처로 표시되어야 합니다.');

$najuCard = $extractCard($embedDefault, 'YL-656135F2991B5E');
$assert($najuCard !== '' && str_contains($najuCard, 'Apache-2.0.txt')
    && str_contains($najuCard, 'Foursquare-OS-Places-NOTICE.txt') && str_contains($najuCard, 'CDLA-Permissive-2.0.txt'),
    '나주시지부(YL-656135F2991B5E)에는 Foursquare Apache-2.0, NOTICE 및 Overture CDLA 원문 링크가 표시되어야 합니다.');

$assert(in_array('YL-03FE3B2A3DD85F', $embedPins[1], true) && in_array('YL-50823FC66C1853', $embedPins[1], true)
    && in_array('HB-260000-29', $embedPins[1], true) && !in_array('YL-29F8F7A035E257', $embedPins[1], true)
    && !in_array('YL-C26209A3BE1D5C', $embedPins[1], true) && !in_array('YL-F1871E1B8C125C', $embedPins[1], true),
    '양산·구로·정읍 기존 핀을 유지하고 정읍 중복·강릉 오류·세종 제외 상태를 보존해야 합니다.');

$yongsanCard = $extractCard($embedDefault, 'YL-730E4743CEAE5C');
$assert($yongsanCard !== '' && str_contains($yongsanCard, '원효로97길 30, 2층')
    && str_contains($yongsanCard, '대표전화 02-2199-7220') && str_contains($yongsanCard, '노동법률상담 02-2199-7227')
    && str_contains($yongsanCard, '심리상담 02-2199-7226') && str_contains($yongsanCard, 'data-map-office="11"')
    && !str_contains($yongsanCard, 'data-map-visit-confirmed') && in_array('YL-730E4743CEAE5C', $embedPins[1], true),
    '공개 임베드에서 용산구 사무실 주소·핀과 3개 전화 용도를 구분 표시해야 합니다.');

$eumseongCard = $extractCard($embedDefault, 'YL-A1558B5A508C52');
$assert($eumseongCard !== '' && str_contains($eumseongCard, '무극로292번길 22, 1층')
    && str_contains($eumseongCard, 'data-map-office="43"') && !str_contains($eumseongCard, 'tel:')
    && !str_contains($eumseongCard, '길찾기') && !str_contains($eumseongCard, 'data-map-visit-confirmed')
    && !str_contains($eumseongCard, 'data-map-show-location') && !in_array('YL-A1558B5A508C52', $embedPins[1], true),
    '공개 임베드에서 음성은 새 사무실 주소만 노출하고 전화·핀·길찾기·방문 확인을 제외해야 합니다.');

$ulsanCard = $extractCard($embedDefault, 'YL-905CCBB0722454');
$assert($ulsanCard !== '' && str_contains($ulsanCard, 'tel:0522837971')
    && !str_contains($ulsanCard, '삼산중로 144') && !str_contains($ulsanCard, 'data-map-office=')
    && !str_contains($ulsanCard, '길찾기') && !str_contains($ulsanCard, 'data-map-visit-confirmed')
    && !str_contains($ulsanCard, 'data-map-show-location') && !in_array('YL-905CCBB0722454', $embedPins[1], true),
    '공개 임베드에서 울산 남구는 상담 전화·안내만 유지하고 만료된 주소·핀·방문 확인을 제외해야 합니다.');

$yeojuCard = $extractCard($embedDefault, 'HB-260000-17');
$assert($yeojuCard !== '' && str_contains($yeojuCard, '여주시노동권익센터')
    && substr_count($embedDefault, '<span class="map-result-name">여주시노동권익센터</span>') === 1
    && !str_contains($embedDefault, 'HB-240306-44'),
    '공개 임베드에서 여주시노동권익센터는 2026년 ID 1건만 노출되어야 합니다.');
$assert(!str_contains($embedDefault, 'HB-260000-18') && !str_contains($embedDefault, '삼산중로 144')
    && preg_match('/(?<!\d)01[016789][\s.-]*\d{3,4}[\s.-]*\d{4}(?!\d)/', $embedDefault) === 0
    && preg_match('/비공개|자택|개인\s*주소/u', $embedDefault) === 0,
    '공개 임베드에는 프로그램 접수처 18행·이전 주소·개인정보가 노출되지 않아야 합니다.');

$embed = $renderEmbed(['region' => '41', 'topic' => 'wages', 'view' => 'list', 'key' => 'unpublished-key',
    'search' => 'unpublished-search', 'location' => 'unpublished-location']);
preg_match_all('~href="([^"]+)" data-map-full-link~', $embed, $links);
$assert(count($links[1]) === 2, '임베드에 전체 지도 열기와 위치로 찾기 링크가 있어야 합니다.');
foreach ($links[1] as $link) {
    parse_str(parse_url(html_entity_decode($link), PHP_URL_QUERY), $query);
    $assert($query === ['region' => '41', 'topic' => 'wages', 'view' => 'list'], '첫 렌더에서 공개 필터만 전달해야 합니다.');
}
$assert(!str_contains($embed, 'unpublished-'), '키와 사용자 검색·위치는 임베드에 포함하지 않습니다.');
$assert(!str_contains($embed, 'map/google') && !str_contains($embed, 'mock-browser-key')
    && !str_contains($embed, 'data-map-google'), '키가 있는 서버에서도 공개 임베드는 Google 프레임을 만들 수 없습니다.');
$assert(preg_match('~<section class="map-national"[^>]*>.*?</section>~s', $embed, $nationalMatch) === 1
    && str_contains($nationalMatch[0], 'data-entry="YL-ABF5B432CB2854"')
    && str_contains($nationalMatch[0], 'data-entry="LM-KLAC-00"')
    && str_contains($nationalMatch[0], 'data-entry="LM-COMWEL-00"')
    && str_contains($nationalMatch[0], 'data-entry="LM-KOSHA-00"')
    && str_contains($nationalMatch[0], 'data-entry="LM-CIV-GABJIL119"')
    && str_contains($nationalMatch[0], 'data-entry="LM-CIV-HANBIT"')
    && str_contains($nationalMatch[0], 'data-entry="LM-TGT-KAWF"')
    && str_contains($nationalMatch[0], 'data-entry="LM-CIV-GONGJE"')
    && str_contains($nationalMatch[0], 'data-entry="LM-TGT-KOHWA"')
    && str_contains($nationalMatch[0], 'data-entry="LM-CIV-UNIONCRAFT"')
    && str_contains($nationalMatch[0], 'data-entry="LM-CIV-LABORRIGHT"'),
    '전국 상담 창구 11곳은 지역 필터가 있는 첫 응답에도 별도 표시해야 합니다.');
$assert(str_contains($embedDefault, 'data-map-refit') && str_contains($embedDefault, '지역 맞추기'),
    '공개 임베드에도 지역 맞추기 복귀 버튼이 있어야 합니다.');
$mapCss = file_get_contents(__DIR__ . '/../assets/css/labor-map.css');
$assert(!preg_match('/\[data-map-refit\]\s*\{[^}]*display\s*:\s*none/', $mapCss),
    '좁은 화면이나 모바일에서도 지역 맞추기 버튼을 CSS로 숨기지 않아야 합니다.');
$assert(laborMapProject(36.35225, 127.38651) !== laborMapProject(36.35232, 127.38589),
    '가까운 서로 다른 건물은 SVG 투영 좌표에서 구분되어야 합니다.');
$assert(laborMapProject(33.4996, 126.5312) === laborMapProject(33.4996, 126.5312),
    '같은 좌표는 동일한 SVG 투영 좌표를 유지해야 합니다.');

// H1: 8개 시 별칭(○○시)이 모든 해당 지역 기관의 data-search에 포함되어 지역 선택 결과를 빠짐없이 포함한다.
$cityAliases = [
    '11' => '서울시', '26' => '부산시', '27' => '대구시', '28' => '인천시',
    '29' => '광주시', '30' => '대전시', '31' => '울산시', '50' => '세종시',
];
preg_match_all('~<details class="map-result"[^>]*data-entry="([^"]+)"[^>]*data-search="([^"]+)"[^>]*data-regions="([^"]*)"~s', $fullMapDefault, $cardRows, PREG_SET_ORDER);
foreach ($cityAliases as $code => $alias) {
    $matchedRegion = 0;
    foreach ($cardRows as $row) {
        $entryRegions = array_filter(explode(' ', $row[3]));
        if (!in_array((string) $code, $entryRegions, true)) continue;
        $matchedRegion++;
        $assert(str_contains($row[2], $alias), "{$alias} 별칭이 기관 data-search에 포함되어야 합니다: {$row[1]}");
    }
    $assert($matchedRegion > 0, "{$alias}({$code}) 지역 기관이 렌더링되어야 합니다.");
}

// M1: 지역 이름표가 핀보다 먼저 그려지고 스케일 래퍼를 가져 확대 시 핀 클릭을 가로채지 않아야 한다.
$labelsPos = strpos($fullMapDefault, '<g class="map-region-labels">');
$firstPinPos = strpos($fullMapDefault, '<g class="map-pin"');
$assert($labelsPos !== false && $firstPinPos !== false && $labelsPos < $firstPinPos,
    '지역 이름표는 핀보다 먼저 그려져 핀이 항상 위에 표시되어야 합니다.');
$assert(str_contains($fullMapDefault, 'data-map-region-symbol'),
    '지역 이름표는 확대 역보정용 래퍼(data-map-region-symbol)를 가져야 합니다.');

// H2/M2: SVG 핀 포커스 시 확대되는 기본 outline을 끄고 역보정되는 핀 기호 안의 별도 포커스 고리를 그려야 한다.
$assert(!str_contains($mapCss, ', g[tabindex]'),
    '확대 배율을 따라 커지는 g[tabindex]:focus-visible outline 규칙을 SVG 핀에 적용하지 않아야 합니다.');
$assert(str_contains($mapCss, '.labor-map :is(.map-region-button, .map-pin)[tabindex]:is(:focus, :focus-visible) { outline: none; }')
    && str_contains($mapCss, '.map-pin:focus-visible .map-pin-focus')
    && str_contains($fullMapDefault, 'class="map-pin-focus"'),
    'SVG 핀의 기본 outline은 끄고 역보정되는 기호 안의 별도 포커스 고리(map-pin-focus)를 제공해야 합니다.');
$assert(str_contains($mapCss, '.map-geography[data-zoomed][data-multi-touch] { touch-action: none; }'),
    '두 손가락 터치 중에는 브라우저 세로 스크롤이 지도 이동을 가로채지 않아야 합니다.');

// L6: /map?region=11은 지도를 펼치고, /map?region=11&view=list는 목록 보기를 존중해야 한다.
$fullMapRegionDefault = $renderFullMap(['region' => '11']);
$fullMapRegionList = $renderFullMap(['region' => '11', 'view' => 'list']);
putenv('LABOR_MAP_GOOGLE_ENABLED=1');
$assert(!str_contains($fullMapRegionDefault, 'data-list-view'), '/map?region=11은 기본값으로 지도를 펼쳐야 합니다.');
$assert(str_contains($fullMapRegionList, 'data-list-view'), '/map?region=11&view=list는 명시된 목록 보기를 유지해야 합니다.');

// 묶음 우선 표시 UI가 전체 지도와 임베드 모두에 렌더링되고 임베드의 Google 비노출 제약을 유지한다.
foreach (['전체 지도' => $fullMapDefault, '공개 임베드' => $embedDefault] as $surface => $html) {
    $assert(str_contains($html, 'data-map-cluster-banner') && str_contains($html, 'data-map-cluster-dock')
        && str_contains($html, 'data-map-cluster-clear'),
        "$surface 에 묶음 우선 표시 배너·모바일 안내 바·복귀 버튼이 있어야 합니다.");
    $assert(str_contains($html, 'class="map-pin-tooltip" data-map-tooltip aria-hidden="true" hidden'),
        "$surface 에 화면용 핀 툴팁 요소가 있어야 합니다.");
    $assert(preg_match('~<g class="map-pin"[^>]*\btitle=~', $html) === 0,
        "$surface SVG 핀에 브라우저 기본 title 속성이 없어야 합니다.");
    $assert(str_contains($html, laborMapOrgTypeCss()), "$surface 는 공통 성격 색을 써야 합니다.");
    foreach ($orgTypes as $key => $type) {
        $assert(str_contains($html, '<li data-org-type="' . $key . '"><i class="map-org-swatch" aria-hidden="true"></i>' . $type['label'] . '</li>'),
            "$surface 범례에 {$type['label']} 색과 이름이 있어야 합니다.");
    }
    preg_match_all('~<details class="map-result" data-entry="([^"]+)".*?</details>~s', $html, $cards, PREG_SET_ORDER);
    $assert(count($cards) === count($catalog), "$surface 목록에 모든 기관이 있어야 합니다.");
    $typeOf = array_column($catalog, 'orgType', 'id');
    foreach ($cards as [$card, $id]) {
        $key = $typeOf[$id];
        $assert(str_contains($card, 'data-org="' . $key . '" data-org-label="' . $orgTypes[$key]['label'] . '"')
            && str_contains($card, 'data-org-type="' . $key . '"><i class="map-org-swatch" aria-hidden="true"></i>' . $orgTypes[$key]['label']),
            "$surface 목록의 성격 표시가 자료와 다릅니다: $id");
    }
    preg_match_all('~data-map-pin="([^"]+)"[^>]*? data-org-type="([^"]+)"~s', $html, $typedPins, PREG_SET_ORDER);
    $assert(count($typedPins) === count($embedPins[1]), "$surface 핀마다 성격이 있어야 합니다.");
    foreach ($typedPins as [, $id, $key]) $assert($key === $typeOf[$id], "$surface 핀 색이 자료와 다릅니다: $id");
}
$assert(str_contains($mapCss, '.map-pin-tooltip') && str_contains($mapCss, 'pointer-events: none')
    && str_contains($mapCss, 'overflow-wrap: anywhere'),
    '지도 툴팁 CSS는 클릭/드래그 방해 금지(pointer-events: none)와 긴 이름 줄바꿈을 지켜야 합니다.');

// 기관 로고 검증: 허용된 로컬 파일만 발행하고 경로 이탈·URL·없는 파일은 차단한다.
$logoCandidate = $catalog[0] + ['public' => true];
$assert(laborMapPublicOrganization(['logo' => 'younglabor.webp'] + $logoCandidate, $regions)['logo'] === 'younglabor.webp',
    '유효한 로컬 기관 로고 파일명은 그대로 발행해야 합니다.');
$assert(laborMapPublicOrganization(array_diff_key($logoCandidate, ['logo' => 1]), $regions)['logo'] === '',
    '로고가 없는 기관도 정상 발행해야 합니다.');
foreach (['../secret.webp', 'https://example.org/logo.webp', 'missing-org.webp', 'bad.gif', 'UPPER.webp', ['younglabor.webp']] as $invalidLogo) {
    $assert(laborMapPublicOrganization(['logo' => $invalidLogo] + $logoCandidate, $regions) === null,
        '허용되지 않거나 없는 기관 로고는 발행할 수 없습니다.');
}
$logoById = array_column($catalog, 'logo', 'id');
$logoOrgs = array_filter($logoById, static fn (string $logo): bool => $logo !== '');
$assert(count($logoOrgs) === 326, '공식 로고가 연결된 공개 기관은 326곳이어야 합니다.');
$diskLogos = array_map('basename', glob(LABOR_MAP_LOGO_DIR . '/*.webp') ?: []);
sort($diskLogos);
$usedLogos = array_values(array_unique(array_values($logoOrgs)));
sort($usedLogos);
$assert($diskLogos === $usedLogos && count($diskLogos) === 99,
    '저장된 로고 파일(99개)과 organizations.json에서 참조하는 로고가 정확히 일치해야 합니다.');
$assert(($logoById['HB-260000-64'] ?? '') === 'younglabor.webp', '청년노동자인권센터 로고가 연결되어야 합니다.');
$assert(($logoById['HB-260000-60'] ?? '') === '', '공식 로고가 확인되지 않은 기관은 로고 없이 기존 핀을 유지해야 합니다.');
foreach (['YL-8623E4EA1D9054' => 'edu-sen.webp', 'YL-0F413AB26AB652' => 'edu-gen.webp',
    'YL-7B81D36568195B' => 'edu-jbe.webp', 'YL-2B37860DD8AF58' => 'edu-jne.webp',
    'YL-F9821344D29050' => 'gjlabor.webp', 'YL-09B0C9E1BB8C5F' => 'jblabors.webp',
    'YL-04746453460C5C' => 'djiw.webp', 'YL-7570A9A20C4E5E' => 'kosha.webp',
    'LM-KLAC-00' => 'klac.webp', 'LM-NHRC-11' => 'nhrc.webp',
    'LM-COMWEL-00' => 'comwel.webp', 'LM-KOSHA-00' => 'kosha.webp',
    'YL-910E0DBE0D5258' => 'jejulabors.webp', 'LM-CTR-GUMI' => 'gumi.webp',
    'HB-260000-20' => 'icheon.webp', 'LM-CTR-CHEONAN' => 'cheonan.webp',
    'LM-CIV-GABJIL119' => 'gabjil119.webp', 'LM-CIV-HANBIT' => 'hanbit.webp',
    'LM-TGT-KAWF' => 'kawf.webp', 'LM-CIV-GONGJE' => 'nodonggongje.webp',
    'LM-TGT-KOHWA' => 'kohwa.webp', 'LM-CIV-UNIONCRAFT' => 'unioncraft.webp',
    'LM-HLT-KILSH' => 'kilsh.webp', 'YL-8A5E8106B5B354' => 'laborhealth.webp',
    'LM-HLT-SAFEDU' => 'safedu.webp', 'LM-CIV-KPIL' => 'kpil.webp',
    'LM-CIV-LABORRIGHT' => 'laborright.webp', 'HB-260000-46' => 'cheongju-labor.webp',
    'LM-TGT-ULSAN-FR' => 'usfr.webp', 'LM-TGT-CJFSC' => 'cjfsc.webp',
    'YL-7DB6749D4E985B' => 'cbyoutheum.webp', 'YL-B3A16AA178145F' => 'escf.webp',
    'LM-TGT-DIC' => 'dic.webp', 'YL-9DA35BD6617D5E' => 'ansan.webp',
    'YL-9D358E9EE7B755' => 'suwon.webp', 'YL-A420B809A0CF5B' => 'shmwc.webp',
    'HB-260000-2' => 'goyang.webp', 'HB-260000-3' => 'goyang.webp',
    'HB-260000-10' => 'suwon.webp', 'HB-260000-13' => 'siheung.webp',
    'HB-260000-15' => 'ansan.webp', 'HB-260000-22' => 'paju.webp',
    'LM-NOSA-11' => 'nosa.webp', 'LM-NOSA-48' => 'nosa.webp',
    'LM-FKTU-00' => 'fktu.webp', 'YL-422015B2055453' => 'fktu.webp',
    'YL-DD16390BC89F5F' => 'yjmc.webp', 'YL-48ED7F9B1BF05B' => 'seoul.webp',
    'LM-TGT-GIMHAE-MOM' => 'gimhae-mom.webp', 'LM-UNI-CARENOJO' => 'carenojo.webp',
    'HB-260000-36' => 'miryang.webp', 'HB-260000-58' => 'workingvoice.webp',
    'HB-260000-54' => 'labornet.webp', 'YL-530F72CDBF1E5A' => 'anyang-labor.webp',
    'YL-3C1BCD504FA35F' => 'hwaseong.webp', 'YL-504600BE00905A' => 'gimpofc.webp',
    'LM-TGT-GJWOMAN' => 'gwangju.webp', 'YL-B8C5AC353CDC5F' => 'kctu.webp'] as $id => $expectedLogo) {
    $assert(($logoById[$id] ?? '') === $expectedLogo, "1~3단계 로고 매핑이 일치해야 합니다: $id");
}

// 2·3단계 공백 해소 검증: 17개 시·도 모두에 government·union·target 및 dismissal·equality·harassment·migrant 창구가 존재해야 한다.
foreach (array_keys($regions) as $regionCode) {
    $hasGov = false;
    $hasUnion = false;
    $hasTarget = false;
    $hasMigrant = false;
    $hasDismissal = false;
    $hasEquality = false;
    $hasHarassment = false;
    foreach ($catalog as $item) {
        if (!in_array((string) $regionCode, $item['regions'], true)) continue;
        if ($item['orgType'] === 'government') $hasGov = true;
        if ($item['orgType'] === 'union') $hasUnion = true;
        if ($item['orgType'] === 'target') $hasTarget = true;
        if (in_array('migrant', $item['topics'], true)) $hasMigrant = true;
        if (in_array('dismissal', $item['topics'], true)) $hasDismissal = true;
        if (in_array('equality', $item['topics'], true)) $hasEquality = true;
        if (in_array('harassment', $item['topics'], true)) $hasHarassment = true;
    }
    $assert($hasGov && $hasUnion && $hasTarget, "시·도({$regionCode})에 government·union·target 창구가 모두 있어야 합니다.");
    $assert($hasMigrant && $hasDismissal && $hasEquality && $hasHarassment,
        "시·도({$regionCode})에 migrant·dismissal·equality·harassment 창구가 모두 있어야 합니다.");
}

// 복수 시·도 관할 기관: 실제 소재지 시·도 핀 1개 + 관할 시·도 목록·검색 노출 + 관할 구역 안내 확인
$embedChungnam = $renderEmbed(['region' => '44']);
$embedDaejeon = $renderEmbed(['region' => '30']);
$chungnamCard = $extractCard($embedChungnam, 'LM-NLRC-44');
$assert($chungnamCard !== '' && !str_contains(substr($chungnamCard, 0, strpos($chungnamCard, '>')), ' hidden')
    && str_contains($chungnamCard, '대전 서구 · 대전·세종·충남 관할') && str_contains($chungnamCard, '<dt>관할 구역</dt>'),
    '충남 선택 시 대전 소재 충남지방노동위원회가 관할 구역 안내와 함께 목록에 보여야 합니다.');
$assert(preg_match('~<g class="map-pin"[^>]*data-map-pin="LM-NLRC-44"[^>]*\bhidden\b~s', $embedChungnam) === 1
    && preg_match('~<g class="map-pin"[^>]*data-map-pin="LM-NLRC-44"[^>]*>~s', $embedDaejeon, $djPin) === 1
    && !str_contains($djPin[0], ' hidden'),
    '충남지방노동위원회 핀은 소재지(대전)에만 표시되고 관할 타 시·도(충남)에서는 숨겨야 합니다.');
$assert(in_array('migrant', $byId['YL-6748344D04085F']['topics'], true),
    '제주이주민센터는 migrant 상담 주제에 매칭되어야 합니다.');
$assert(in_array('harassment', $byId['YL-B8F3E71326E750']['topics'], true)
    && str_contains($byId['YL-B8F3E71326E750']['topicText'], '1588-6497'),
    '직업트라우마센터 병설 근로자건강센터에는 harassment 주제와 1588-6497 안내가 반영되어야 합니다.');

foreach (['전체 지도' => $fullMapDefault, '공개 임베드' => $embedDefault] as $surface => $html) {
    $assert(str_contains($html, 'id="map-pin-clip-circle"') && str_contains($html, 'id="map-pin-clip-square"'),
        "$surface SVG에 방문 원형·사무실 사각형 로고 클립 경로가 있어야 합니다.");
    preg_match_all('~data-map-pin="([^"]+)"[^>]*?data-pin-logo="([^"]+)"~s', $html, $logoPins, PREG_SET_ORDER);
    $expectedPinLogos = array_intersect_key($logoOrgs, array_flip($embedPins[1]));
    $assert(count($logoPins) === count($expectedPinLogos) && count($logoPins) === 230,
        "$surface 공개 핀 273곳 중 로고가 있는 230곳에만 data-pin-logo가 있어야 합니다.");
    foreach ($logoPins as [, $id, $logoUrl]) {
        $assert(isset($expectedPinLogos[$id]) && str_contains($logoUrl, 'assets/images/labor-map/logos/' . $expectedPinLogos[$id]),
            "$surface 핀 로고 경로가 자료와 일치해야 합니다: $id");
    }
}
$assert(str_contains($mapCss, '.map-pin[data-has-logo]:not([data-group])')
    && str_contains($mapCss, '.map-pin[data-group] .map-pin-logo { display: none; }'),
    '로고 핀 스타일은 개별 핀에만 적용되고 묶음 핀에서는 로고를 숨겨야 합니다.');

// Google 지역 지도 프레임에도 매핑된 로고 URL만 내려간다.
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
$_SERVER['HTTP_SEC_FETCH_DEST'] = 'iframe';
putenv('LABOR_MAP_GOOGLE_ENABLED=1');
putenv('LABOR_MAP_GOOGLE_BROWSER_KEY=mock-browser-key');
putenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_ENABLED=1');
putenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_KEY=mock-browser-geocode-key');
ob_start();
require __DIR__ . '/../map/google.php';
$googleFrameHtml = (string) ob_get_clean();
putenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_ENABLED=0');
putenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_KEY=');
$assert(preg_match('~<script type="application/json" id="google-regional-points">(.*?)</script>~s', $googleFrameHtml, $googleJsonMatch) === 1,
    'Google 프레임에 핀 JSON이 포함되어야 합니다.');
$googlePayload = json_decode($googleJsonMatch[1], true, 512, JSON_THROW_ON_ERROR);
$assert(count($googlePayload['logos']) === 269 && isset($googlePayload['logos']['HB-260000-64'])
    && !isset($googlePayload['logos']['HB-260000-60']),
    'Google 지역 지도 프레임에는 로고가 있는 핀 269곳만 전달되고 로고 없는 기관은 제외되어야 합니다.');
$assert($googlePayload['pins']['LM-NLRC-44']['region'] === '30'
    && $googlePayload['pins']['LM-NOSA-11']['region'] === '11',
    'Google 프레임에서도 복수 관할 기관 핀은 실제 소재지에만 배치되어야 합니다.');

// 선택된 기관 스포트라이트 카드·목록 로고·최상단 핀 강조 마크업 및 스타일 회귀 검증
foreach (['전체 지도' => $fullMapDefault, '공개 임베드' => $embedDefault] as $surface => $html) {
    $assert(preg_match('~<section class="map-selected-card"[^>]*data-map-selected-card[^>]*\bhidden\b~s', $html) === 1,
        "$surface 초기 화면의 선택된 기관 스포트라이트 카드는 hidden 상태여야 합니다(2400px 초기 높이 보존).");
    $assert(str_contains($html, 'data-map-selected-close')
        && str_contains($html, 'data-map-selected-phones')
        && str_contains($html, 'data-map-selected-info')
        && str_contains($html, 'data-map-selected-detail')
        && str_contains($html, 'data-map-selected-logo-wrap'),
        "$surface 스포트라이트 카드에 닫기·전화·공식 안내·상세 이동·로고 영역이 모두 있어야 합니다.");
    $assert(str_contains($html, 'data-map-pin-visual')
        && str_contains($html, 'map-pin-select-outer')
        && str_contains($html, 'map-pin-select-inner'),
        "$surface SVG 핀에 선택 확대 래퍼와 이중 강조 링이 있어야 합니다.");
    $ylCard = $extractCard($html, 'HB-260000-64');
    $assert(str_contains($ylCard, 'data-logo="') && str_contains($ylCard, 'class="map-result-logo"')
        && str_contains($ylCard, 'loading="lazy"') && str_contains($ylCard, 'decoding="async"'),
        "$surface 로고가 있는 기관 목록 카드에는 lazy/async 로고 배지가 있어야 합니다.");
    $noLogoCard = $extractCard($html, 'HB-260000-60');
    $assert(!str_contains($noLogoCard, 'class="map-result-logo"'),
        "$surface 로고가 없는 기관 목록 카드에는 로고 이미지를 출력하지 않아야 합니다.");
}
$assert(str_contains($mapCss, '.map-selected-card')
    && str_contains($mapCss, '.map-result:is([open], .is-selected)')
    && str_contains($mapCss, '.map-pin:is(.is-selected, [aria-pressed="true"]) .map-pin-visual')
    && str_contains($mapCss, '.map-embedded .map-result:not([open]):not(.is-selected) .map-result-logo-wrap { display: none; }'),
    'labor-map.css에 스포트라이트·선택 행·핀 최상단 강조 및 좁은 임베드 초기 높이 보호 규칙이 있어야 합니다.');
$assert(str_contains($googleFrameHtml, '.map-place-pin:is([aria-pressed="true"], .is-selected) { z-index: 10; }')
    && str_contains($googleFrameHtml, 'transform: scale(1.26)'),
    'Google 지역 지도 프레임에도 선택 핀 최상단 z-index와 확대·이중 링 강조가 적용되어야 합니다.');

// 검색·필터 사용성 보완 회귀 검증: 17개 시·도 별칭 색인, org 초기 필터, 통합 시·도/시·군·구, 활성 필터 바, 0건 복구, 임베드 접이식 상세 필터
foreach (LABOR_MAP_REGION_SEARCH_ALIASES as $code => $aliases) {
    $matched = 0;
    foreach ($cardRows as $row) {
        $entryRegions = array_filter(explode(' ', $row[3]));
        if (!in_array((string) $code, $entryRegions, true)) continue;
        $matched++;
        foreach ($aliases as $alias) {
            $assert(str_contains($row[2], $alias), "시·도({$code}) 별칭 '{$alias}'이 data-search에 포함되어야 합니다: {$row[1]}");
        }
    }
    $assert($matched > 0, "시·도({$code}) 기관이 렌더링되어야 합니다.");
}
$suwonCard = $extractCard($fullMapDefault, 'YL-9838374E278557');
$assert(str_contains($suwonCard, '덕영대로 924 수원역 2층') && preg_match('~data-search="[^"]*덕영대로 924~u', $suwonCard) === 1,
    '방문 확인 기관의 공개 주소도 data-search 색인에 포함되어야 합니다.');

foreach (array_keys($orgTypes) as $orgKey) {
    $assert(laborMapInitialFilters(['org' => $orgKey], $regions) === ['region' => '', 'topic' => '', 'view' => 'map', 'org' => $orgKey],
        "허용된 기관 성격 초기 필터({$orgKey})를 받아야 합니다.");
}
foreach ([['org' => 'unknown'], ['org' => ''], ['org' => ['union']], ['org' => '<script>']] as $badOrgQuery) {
    $assert(!isset(laborMapInitialFilters($badOrgQuery, $regions)['org']),
        '허용되지 않은 org 쿼리 값은 무시해야 합니다.');
}

$embedUnion = $renderEmbed(['org' => 'union']);
$fullMapUnion = $renderFullMap(['region' => '11', 'org' => 'center']);
putenv('LABOR_MAP_GOOGLE_ENABLED=1');
$expectedUnionRegional = count(array_filter($catalog, static fn ($e) => $e['regions'] !== [] && $e['orgType'] === 'union'));
$assert(str_contains($embedUnion, '<span data-map-count>' . $expectedUnionRegional . '</span>')
    && str_contains($embedUnion, 'data-org="union"')
    && preg_match('~data-org-filter="union"[^>]*aria-pressed="true"~', $embedUnion) === 1
    && preg_match('~<details class="map-extra-filters"[^>]*\bopen\b~', $embedUnion) === 1,
    '/map/embed?org=union은 노동조합 건수·선택 상태와 상세 필터 펼침을 초기 렌더에 반영해야 합니다.');
preg_match_all('~href="([^"]+)" data-map-full-link~', $embedUnion, $unionLinks);
$assert(count($unionLinks[1]) === 2, 'org 필터 임베드에도 전체 지도 링크 2개가 있어야 합니다.');
foreach ($unionLinks[1] as $link) {
    parse_str(parse_url(html_entity_decode($link), PHP_URL_QUERY), $q);
    $assert(($q['org'] ?? null) === 'union', '임베드 전체 지도 링크가 org 초기 필터를 전달해야 합니다.');
}
$expectedSeoulCenter = count(array_filter($catalog, static fn ($e) => in_array('11', $e['regions'], true) && $e['orgType'] === 'center'));
$assert(str_contains($fullMapUnion, '<span data-map-count>' . $expectedSeoulCenter . '</span>')
    && str_contains($fullMapUnion, '서울특별시 · 모든 상황 · 지역 노동센터'),
    '/map?region=11&org=center는 지역+기관 성격 조합 건수와 범위 안내를 정확히 렌더링해야 합니다.');

foreach (['전체 지도' => $fullMapDefault, '공개 임베드' => $embedDefault] as $surface => $html) {
    $assert(str_contains($html, 'data-map-region data-map-area-region')
        && str_contains($html, 'data-map-sigungu data-map-area-sigungu')
        && str_contains($html, 'data-map-search-clear')
        && str_contains($html, 'data-map-active-filters')
        && str_contains($html, 'data-map-reset-all')
        && str_contains($html, 'data-map-empty-actions')
        && str_contains($html, 'data-org-filter=""')
        && str_contains($html, 'data-topic-count')
        && str_contains($html, 'data-org-count'),
        "$surface 에 통합 지역/시군구·검색 지우기·기관 성격 필터·건수 배지·활성 필터 바·0건 복구 영역이 있어야 합니다.");
}
$assert(str_contains($fullMapDefault, 'data-map-search-example=')
    && !str_contains($embedDefault, 'data-map-search-example='),
    '추천 검색어 버튼은 전체 지도(/map)에 표시하고 외부 삽입판(/map/embed) 초기 높이에는 넣지 않아야 합니다.');
$assert(preg_match('~<details class="map-extra-filters" data-map-extra-filters>~', $embedDefault) === 1,
    '외부 삽입판(/map/embed) 기본 로드에서 기관 성격 상세 필터는 접힌 상태여야 합니다.');

echo "노동인권 지도 공개 목록 검증 통과 (" . count($catalog) . "곳, 공개 좌표 " . count($embedPins[1]) . "곳, 로고 " . count($logoOrgs) . "곳)\n";
