<?php

const LABOR_MAP_SOURCE = 'https://www.geoboundaries.org/api/current/gbOpen/KOR/ADM1/';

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

function laborMapRegions(): array
{
    return json_decode(file_get_contents(__DIR__ . '/labor-map/regions.json'), true, 512, JSON_THROW_ON_ERROR);
}

function laborMapUrl($value): bool
{
    if (!is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $parts = parse_url($value);
    return $parts['scheme'] === 'https' && !isset($parts['user']) && !isset($parts['pass']);
}

function laborMapPublicOrganization(array $row, array $regions): ?array
{
    $textFields = ['id', 'name', 'district', 'category', 'channel', 'visit', 'address', 'phone',
        'audience', 'topicText', 'hours', 'cost', 'reservation', 'checked'];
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
        || !in_array($entry['channel'], ['consult', 'report'], true)
        || !in_array($entry['visit'], ['confirmed', 'check'], true)
        || ($entry['visit'] === 'confirmed') !== ($entry['address'] !== '')) {
        return null;
    }
    if ($entry['phone'] !== '' && !preg_match('/\A(?:1\d{3}|1\d{3}-\d{4}|0(?:2|[3-6]\d|70)-\d{3,4}-\d{4})\z/', $entry['phone'])) {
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
        if (!is_array($point) || $entry['visit'] !== 'confirmed' || count($entry['regions']) !== 1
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

function laborMapGoogleKey(): ?string
{
    // 웹 서버 프로세스의 값만 사용하고 공개 페이지에는 키를 포함하지 않습니다.
    $key = getenv('LABOR_MAP_GOOGLE_BROWSER_KEY');
    return getenv('LABOR_MAP_GOOGLE_ENABLED') === '1'
        && is_string($key) && preg_match('/\A[A-Za-z0-9_-]{10,128}\z/', $key) ? $key : null;
}

function laborMapProject(float $lat, float $lon): array
{
    return [round(38 + ($lon - 124.4) * 86, 1), round(20 + (38.8 - $lat) * 105, 1)];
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

function laborMapGoogleCatalog(array $catalog): array
{
    $pins = [];
    foreach ($catalog as $entry) {
        if ($entry['point'] === null) continue;
        $pins[$entry['id']] = [
            'name' => $entry['name'],
            'region' => $entry['regions'][0],
            'lat' => $entry['point']['lat'],
            'lng' => $entry['point']['lon'],
        ];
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
    return $filters;
}

function laborMapMatchesInitialFilters(array $entry, array $filters): bool
{
    return ($filters['region'] === '' || in_array($filters['region'], $entry['regions'], true))
        && ($filters['topic'] === '' || in_array($filters['topic'], $entry['topics'], true));
}

function laborMapDensity(int $count): int
{
    return $count >= 20 ? 3 : ($count >= 10 ? 2 : ($count > 0 ? 1 : 0));
}
