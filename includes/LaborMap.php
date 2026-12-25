<?php

const LABOR_MAP_SOURCE = 'https://www.geoboundaries.org/api/current/gbOpen/KOR/ADM1/';
const LABOR_MAP_LOGO_DIR = __DIR__ . '/../assets/images/labor-map/logos';

// 공개 주소 첫머리에 쓰인 시·도 표기입니다. 시·도 코드와 맞지 않는 주소는 시·군·구를 정하지 않습니다.
const LABOR_MAP_PROVINCES = [
    '11' => ['서울특별시', '서울시', '서울'], '26' => ['부산광역시', '부산시', '부산'],
    '27' => ['대구광역시', '대구시', '대구'], '28' => ['인천광역시', '인천시', '인천'],
    '29' => ['광주광역시', '광주시', '광주', '전남광주통합특별시'], '30' => ['대전광역시', '대전시', '대전'],
    '31' => ['울산광역시', '울산시', '울산'], '41' => ['경기도', '경기'],
    '42' => ['강원특별자치도', '강원도', '강원'], '43' => ['충청북도', '충북'], '44' => ['충청남도', '충남'],
    '45' => ['전북특별자치도', '전라북도', '전북'], '46' => ['전라남도', '전남', '전남광주통합특별시'],
    '47' => ['경상북도', '경북'], '48' => ['경상남도', '경남'], '49' => ['제주특별자치도', '제주도', '제주'],
];

// 17개 시·도 검색 별칭입니다. 정식 명칭·약칭·일상 표기(○○시·○○도·과거 명칭)를 모두 색인해 누락을 막습니다.
const LABOR_MAP_REGION_SEARCH_ALIASES = [
    '11' => ['서울특별시', '서울시', '서울'],
    '26' => ['부산광역시', '부산시', '부산'],
    '27' => ['대구광역시', '대구시', '대구'],
    '28' => ['인천광역시', '인천시', '인천'],
    '29' => ['광주광역시', '광주시', '광주'],
    '30' => ['대전광역시', '대전시', '대전'],
    '31' => ['울산광역시', '울산시', '울산'],
    '41' => ['경기도', '경기'],
    '42' => ['강원특별자치도', '강원도', '강원'],
    '43' => ['충청북도', '충북'],
    '44' => ['충청남도', '충남'],
    '45' => ['전북특별자치도', '전라북도', '전북'],
    '46' => ['전라남도', '전남'],
    '47' => ['경상북도', '경북'],
    '48' => ['경상남도', '경남'],
    '49' => ['제주특별자치도', '제주도', '제주'],
    '50' => ['세종특별자치시', '세종시', '세종'],
];

function laborMapRegionSearchAliases(string $code): array
{
    return LABOR_MAP_REGION_SEARCH_ALIASES[$code] ?? [];
}

function laborMapSearchText(array $entry, array $regions, ?array $office = null): string
{
    $parts = [$entry['name'] ?? ''];
    $entryRegions = $entry['regions'] ?? [];
    if ($entryRegions === []) {
        $parts[] = '전국';
    } else {
        foreach ($entryRegions as $code) {
            if (isset($regions[$code])) {
                $parts[] = $regions[$code]['name'];
                $parts[] = $regions[$code]['label'];
            }
            foreach (laborMapRegionSearchAliases((string) $code) as $alias) {
                $parts[] = $alias;
            }
        }
    }
    if (($entry['district'] ?? '') !== '') {
        $parts[] = $entry['district'];
    }
    $sigungu = $entry['sigungu'] ?? '';
    if ($sigungu !== '' && str_contains($sigungu, ':')) {
        [, $sigunguName] = explode(':', $sigungu, 2);
        if ($sigunguName !== '') {
            $parts[] = $sigunguName;
        }
    }
    if (($entry['visit'] ?? '') === 'confirmed' && ($entry['address'] ?? '') !== '') {
        $parts[] = $entry['address'];
    }
    if (isset($office['address']) && is_string($office['address']) && $office['address'] !== '') {
        $parts[] = $office['address'];
    }
    $orgTypes = laborMapOrgTypes();
    $orgTypeKey = $entry['orgType'] ?? '';
    if (isset($orgTypes[$orgTypeKey])) {
        $parts[] = $orgTypes[$orgTypeKey]['label'];
    }
    if (($entry['channel'] ?? '') !== 'office') {
        $topics = laborMapTopics();
        foreach ($entry['topics'] ?? [] as $topicKey) {
            if (isset($topics[$topicKey])) {
                $parts[] = $topics[$topicKey];
            }
        }
        foreach (['category', 'topicText', 'audience'] as $field) {
            if (($entry[$field] ?? '') !== '') {
                $parts[] = $entry[$field];
            }
        }
    }
    $unique = [];
    foreach ($parts as $part) {
        $trimmed = trim((string) $part);
        if ($trimmed !== '' && !isset($unique[$trimmed])) {
            $unique[$trimmed] = true;
        }
    }
    return implode(' ', array_keys($unique));
}

function laborMapTopics(): array
{
    return [
        'wages' => '임금체불',
        'injury' => '산재·안전',
        'dismissal' => '해고',
        'harassment' => '괴롭힘',
        'youth' => '알바·청년',
        'equality' => '성희롱·차별',
        'migrant' => '이주노동',
    ];
}

// 기관 성격(organizations.json의 orgType)입니다. 핀·범례·목록이 같은 이름과 색을 씁니다.
// 색은 적·녹색각 이상에서도 모든 쌍이 구분되게 골랐고, ink는 색 위에 놓는 숫자·점의 색입니다. 바꾸면 runbook의 검증을 다시 합니다.
function laborMapOrgTypes(): array
{
    return [
        'government' => ['label' => '정부·교육청', 'color' => '#5bb8f5', 'ink' => '#111111'],
        'union' => ['label' => '노동조합', 'color' => '#7d1628', 'ink' => '#ffffff'],
        'center' => ['label' => '지역 노동센터', 'color' => '#0b7f3a', 'ink' => '#ffffff'],
        'health' => ['label' => '노동건강', 'color' => '#f59a2c', 'ink' => '#111111'],
        'target' => ['label' => '이주·여성·청소년', 'color' => '#c94fa6', 'ink' => '#111111'],
        'civic' => ['label' => '민간 노동단체', 'color' => '#430086', 'ink' => '#ffffff'],
    ];
}

// 자체 지도와 Google 지도 프레임이 함께 쓰는 색 규칙입니다. 섞인 묶음은 흰 바탕에 검은 숫자를 씁니다.
function laborMapOrgTypeCss(): string
{
    $variables = '';
    $rules = '';
    foreach (laborMapOrgTypes() as $key => $type) {
        $variables .= "--org-{$key}:{$type['color']};";
        $rules .= "[data-org-type=\"{$key}\"]{--org-color:var(--org-{$key});--org-ink:{$type['ink']}}";
    }
    return ":root{{$variables}}[data-org-type=\"mixed\"]{--org-color:#fff;--org-ink:#111111}{$rules}";
}

function laborMapRegions(): array
{
    static $regions = null;
    if ($regions === null) {
        $regions = json_decode(file_get_contents(__DIR__ . '/labor-map/regions.json'), true, 512, JSON_THROW_ON_ERROR);
    }
    return $regions;
}

function laborMapLogoRelativePath(string $logo): ?string
{
    if (!preg_match('/\A[a-z0-9-]{2,64}\.(?:webp|png|svg)\z/', $logo) || !is_file(LABOR_MAP_LOGO_DIR . '/' . $logo)) {
        return null;
    }
    return 'assets/images/labor-map/logos/' . $logo;
}

function laborMapUrl($value): bool
{
    if (!is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $parts = parse_url($value);
    return $parts['scheme'] === 'https' && !isset($parts['user']) && !isset($parts['pass']);
}

function laborMapPinRegion(array $entry, ?array $office = null): string
{
    if (isset($office['region']) && is_string($office['region']) && $office['region'] !== '') {
        return $office['region'];
    }
    if (($entry['pinRegion'] ?? '') !== '') {
        return $entry['pinRegion'];
    }
    return count($entry['regions'] ?? []) === 1 ? $entry['regions'][0] : '';
}

function laborMapPublicOrganization(array $row, array $regions): ?array
{
    $textFields = ['id', 'name', 'pinRegion', 'district', 'category', 'orgType', 'channel', 'visit', 'address', 'phone',
        'phoneLabel', 'representativePhone', 'laborConsultPhone', 'audience', 'topicText', 'hours', 'cost', 'reservation', 'checked'];
    if (($row['public'] ?? false) !== true) {
        return null;
    }
    $entry = [];
    foreach ($textFields as $field) {
        $value = $row[$field] ?? '';
        if (!is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            return null;
        }
        $entry[$field] = trim($value);
    }
    if (!preg_match('/\A[A-Za-z0-9-]{2,64}\z/', $entry['id']) || $entry['name'] === ''
        || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $entry['checked'])
        || !isset(laborMapOrgTypes()[$entry['orgType']])
        || !in_array($entry['channel'], ['consult', 'report', 'office'], true)
        || !in_array($entry['visit'], ['confirmed', 'check'], true)
        || ($entry['channel'] === 'office' && $entry['visit'] !== 'check')
        || ($entry['visit'] === 'confirmed') !== ($entry['address'] !== '')) {
        return null;
    }
    foreach (['phone', 'representativePhone', 'laborConsultPhone'] as $field) {
        if ($entry[$field] !== '' && !preg_match('/\A(?:132|1\d{3}|1\d{3}-\d{4}|0(?:2|[3-6]\d|70|50\d)-\d{3,4}-\d{4})\z/', $entry[$field])) {
            return null;
        }
    }
    if (!in_array($entry['phoneLabel'], ['', '심리상담'], true) || ($entry['phoneLabel'] !== '' && $entry['phone'] === '')) {
        return null;
    }
    foreach (['regions' => array_map('strval', array_keys($regions)), 'topics' => array_keys(laborMapTopics())] as $field => $options) {
        $values = $row[$field] ?? null;
        if (!is_array($values) || !array_is_list($values)) {
            return null;
        }
        foreach ($values as $value) {
            if (!in_array($value, $options, true)) {
                return null;
            }
        }
        $entry[$field] = array_values(array_unique($values));
    }
    if ($entry['pinRegion'] !== '' && !in_array($entry['pinRegion'], $entry['regions'], true)) {
        return null;
    }
    if ($entry['channel'] === 'office' && (count($entry['regions']) !== 1 || $entry['topics'] !== [])) {
        return null;
    }
    $logo = $row['logo'] ?? '';
    if (!is_string($logo) || ($logo !== '' && laborMapLogoRelativePath($logo) === null)) {
        return null;
    }
    $entry['logo'] = $logo;
    foreach (['infoUrl', 'visitUrl'] as $field) {
        $value = $row[$field] ?? '';
        if ($value !== '' && !laborMapUrl($value)) {
            return null;
        }
        $entry[$field] = $value;
    }
    $sources = $row['sources'] ?? [];
    if (!is_array($sources) || !$sources || !array_is_list($sources)) {
        return null;
    }
    foreach ($sources as $source) {
        if (!laborMapUrl($source)) {
            return null;
        }
    }
    $entry['sources'] = array_values(array_unique($sources));
    $entry['point'] = null;
    if (isset($row['point'])) {
        $point = $row['point'];
        if (!is_array($point) || $entry['visit'] !== 'confirmed' || laborMapPinRegion($entry) === ''
            || !laborMapUrl($point['source'] ?? null) || !is_string($point['license'] ?? null)
            || $point['license'] === '' || !is_string($point['checked'] ?? null)
            || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $point['checked'])) {
            return null;
        }
        $lat = $point['lat'] ?? null;
        $lon = $point['lon'] ?? null;
        if ((!is_float($lat) && !is_int($lat)) || (!is_float($lon) && !is_int($lon))
            || !is_finite($lat) || !is_finite($lon)
            || $lat < 33 || $lat > 39 || $lon < 124.4 || $lon > 132) {
            return null;
        }
        $entry['point'] = ['lat' => $lat, 'lon' => $lon, 'source' => $point['source'],
            'license' => $point['license'], 'checked' => $point['checked']];
    }
    return $entry;
}

function laborMapOrganizations(): array
{
    $rows = json_decode(file_get_contents(__DIR__ . '/labor-map/organizations.json'), true, 512, JSON_THROW_ON_ERROR);
    $regions = laborMapRegions();
    $catalog = [];
    foreach ($rows as $row) {
        $entry = laborMapPublicOrganization($row, $regions);
        if ($entry === null || isset($catalog[$entry['id']])) {
            throw new UnexpectedValueException('노동인권 지도 공개 목록의 형식 또는 ID가 잘못되었습니다.');
        }
        $catalog[$entry['id']] = $entry;
    }
    return array_values($catalog);
}

function laborMapOffices(array $catalog, ?array $review = null): array
{
    $review ??= json_decode(file_get_contents(__DIR__ . '/labor-map/offices.json'), true, 512, JSON_THROW_ON_ERROR);
    $regions = laborMapRegions();
    $offices = [];
    foreach ($catalog as $entry) {
        $id = $entry['id'];
        $row = $review[$id] ?? null;
        $region = $row['region'] ?? null;
        if (!is_array($row) || $entry['visit'] !== 'check' || $entry['point'] !== null
            || !is_string($region) || !isset($regions[$region]) || ($entry['regions'] && !in_array($region, $entry['regions'], true))
            || !is_string($row['address'] ?? null) || trim($row['address']) === ''
            || preg_match('/[\x00-\x1f\x7f]|비공개|자택|개인\s*주소|(?<!\d)01[016789][\s.-]*\d{3,4}[\s.-]*\d{4}(?!\d)|[\w.+-]+@[\w.-]+\.[a-z]{2,}/iu', $row['address'])
            || !laborMapUrl($row['source'] ?? null)) {
            continue;
        }
        $office = ['region' => $region, 'address' => $row['address'], 'source' => $row['source']];
        if (is_string($row['placeId'] ?? null)
            && preg_match('/\A[A-Za-z0-9_-]{5,300}\z/', $row['placeId'])
            && ($row['addressHash'] ?? null) === hash('sha256', $row['address'])
            && in_array($row['accuracy'] ?? null, ['building', 'complex'], true)) {
            $office['placeId'] = $row['placeId'];
            $office['addressHash'] = $row['addressHash'];
            $office['accuracy'] = $row['accuracy'];
        }
        if ($entry['channel'] !== 'office' && in_array($row['visit'] ?? null, ['consult', 'appointment', 'report'], true)
            && laborMapUrl($row['visitSource'] ?? null)) {
            $office['visit'] = $row['visit'];
            $office['visitSource'] = $row['visitSource'];
        }
        $point = laborMapOfficePoint($row['point'] ?? null);
        if ($point !== null) $office['point'] = $point;
        $offices[$id] = $office;
    }
    return $offices;
}

function laborMapOfficePoint($point): ?array
{
    if (!is_array($point) || !laborMapUrl($point['source'] ?? null) || !is_string($point['license'] ?? null)
        || $point['license'] === '' || !in_array($point['accuracy'] ?? null, ['building', 'complex'], true)) return null;
    $lat = $point['lat'] ?? null;
    $lon = $point['lon'] ?? null;
    if ((!is_float($lat) && !is_int($lat)) || (!is_float($lon) && !is_int($lon))
        || !is_finite($lat) || !is_finite($lon) || $lat < 33 || $lat > 39 || $lon < 124.4 || $lon > 132) return null;
    return ['lat' => $lat, 'lon' => $lon, 'source' => $point['source'],
        'license' => $point['license'], 'accuracy' => $point['accuracy']];
}

function laborMapWithReviewedVisits(array $catalog, array $offices): array
{
    foreach ($catalog as $index => $entry) {
        $id = $entry['id'];
        $office = $offices[$id] ?? [];
        if (!isset($office['visit']) || laborMapPinRegion($entry) !== $office['region']) continue;
        $entry['visit'] = 'confirmed';
        $entry['address'] = $office['address'];
        $entry['channel'] = $office['visit'] === 'report' ? 'report' : 'consult';
        $entry['point'] = $office['point'] ?? null;
        $entry['visitSource'] = $office['visitSource'];
        if ($office['visit'] === 'appointment') $entry['reservation'] = '사전 신청 후 대면 상담을 받을 수 있어요.';
        $catalog[$index] = $entry;
        unset($offices[$id]);
    }
    return [$catalog, $offices];
}

// '11:중구'처럼 시·도 코드를 붙여 같은 이름의 시·군·구를 구분합니다. 주소로 정할 수 없으면 빈 문자열입니다.
function laborMapSigungu(array $entry, ?array $office = null): string
{
    $region = laborMapPinRegion($entry, $office);
    $parts = preg_split('/\s+/u', trim($entry['address'] ?: ($office['address'] ?? '')));
    if (!in_array($parts[0], LABOR_MAP_PROVINCES[$region] ?? [], true)) return '';
    $unit = (int) $region < 41 ? '구군' : '시군';
    return preg_match('/\A\p{Hangul}+[' . $unit . ']\z/u', $parts[1] ?? '') ? $region . ':' . $parts[1] : '';
}

function laborMapWithSigungu(array $catalog, array $offices): array
{
    return array_map(static fn ($entry) => $entry + ['sigungu' => laborMapSigungu($entry, $offices[$entry['id']] ?? null)], $catalog);
}

// 초기 주소에서 허용할 시·군·구입니다. 지역 목록에 기관이 있는 곳만 담습니다.
function laborMapSigunguKeys(): array
{
    $baseline = laborMapOrganizations();
    [$catalog, $offices] = laborMapWithReviewedVisits($baseline, laborMapOffices($baseline));
    $listed = array_filter(laborMapWithSigungu($catalog, $offices), static fn ($entry) => $entry['regions'] !== []
        && ($entry['channel'] !== 'office' || isset($offices[$entry['id']])));
    return array_values(array_unique(array_filter(array_column($listed, 'sigungu'))));
}

function laborMapGoogleKey(): ?string
{
    // 웹 서버 프로세스의 값만 사용하고 공개 페이지에는 키를 포함하지 않습니다.
    $key = getenv('LABOR_MAP_GOOGLE_BROWSER_KEY');
    return getenv('LABOR_MAP_GOOGLE_ENABLED') === '1'
        && is_string($key) && preg_match('/\A[A-Za-z0-9_-]{10,128}\z/', $key) ? $key : null;
}

function laborMapProject(float $lat, float $lon): array
{
    return [round(38 + ($lon - 124.4) * 86, 3), round(20 + (38.8 - $lat) * 105, 3)];
}

function laborMapRegionBounds(array $region): array
{
    preg_match_all('/([\d.]+),([\d.]+)/', $region['path'], $vertices);
    return [
        'west' => 124.4 + (min($vertices[1]) - 38) / 86,
        'east' => 124.4 + (max($vertices[1]) - 38) / 86,
        'north' => 38.8 - (min($vertices[2]) - 20) / 105,
        'south' => 38.8 - (max($vertices[2]) - 20) / 105,
    ];
}

function laborMapGoogleCatalog(array $catalog, array $offices = []): array
{
    $pins = [];
    foreach ($catalog as $entry) {
        $office = $offices[$entry['id']] ?? [];
        $point = $entry['point'] ?? $office['point'] ?? null;
        if ($point === null) continue;
        $pins[$entry['id']] = [
            'name' => $entry['name'],
            'region' => laborMapPinRegion($entry, $office),
            'lat' => $point['lat'],
            'lng' => $point['lon'],
        ];
        if (isset($office['point'])) {
            $pins[$entry['id']]['office'] = true;
            if ($entry['channel'] === 'office') $pins[$entry['id']]['officeOnly'] = true;
        }
        if (isset($point['accuracy'])) $pins[$entry['id']]['accuracy'] = $point['accuracy'];
    }
    return $pins;
}

function laborMapInitialFilters(array $query, array $regions): array
{
    $filters = ['region' => '', 'topic' => '', 'view' => 'map'];
    foreach (['region' => array_map('strval', array_keys($regions)), 'topic' => array_keys(laborMapTopics()),
        'view' => ['map', 'list']] as $field => $options) {
        if (in_array($query[$field] ?? null, $options, true)) {
            $filters[$field] = $query[$field];
        }
    }
    $sigungu = $query['sigungu'] ?? null;
    if ($filters['region'] !== '' && is_string($sigungu)
        && in_array($filters['region'] . ':' . $sigungu, laborMapSigunguKeys(), true)) {
        $filters['sigungu'] = $sigungu;
    }
    if (in_array($query['org'] ?? null, array_keys(laborMapOrgTypes()), true)) {
        $filters['org'] = $query['org'];
    }
    if (($query['visit'] ?? null) === 'confirmed') {
        $filters['visit'] = 'confirmed';
    }
    return $filters;
}

function laborMapMatchesInitialFilters(array $entry, array $filters): bool
{
    return ($filters['region'] === '' || in_array($filters['region'], $entry['regions'], true))
        && (($filters['sigungu'] ?? '') === '' || ($entry['sigungu'] ?? '') === $filters['region'] . ':' . $filters['sigungu'])
        && ($filters['topic'] === '' || in_array($filters['topic'], $entry['topics'], true))
        && (($filters['org'] ?? '') === '' || ($entry['orgType'] ?? '') === $filters['org'])
        && (($filters['visit'] ?? '') !== 'confirmed' || ($entry['visit'] ?? '') === 'confirmed');
}

function laborMapDensity(int $count): int
{
    return $count >= 20 ? 3 : ($count >= 10 ? 2 : ($count > 0 ? 1 : 0));
}
