<?php

require_once __DIR__ . '/LaborMap.php';

function laborMapBrowserGeocodingKey(): ?string
{
    $mapKey = laborMapGoogleKey();
    $key = getenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_KEY');
    return getenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_ENABLED') === '1' && $mapKey !== null
        && is_string($key) && $key !== $mapKey && preg_match('/\A[A-Za-z0-9_-]{10,128}\z/', $key) ? $key : null;
}

function laborMapGeocodingMode(): ?string
{
    if (laborMapGoogleKey() === null) return null;
    if (getenv('LABOR_MAP_GOOGLE_BROWSER_GEOCODING_ENABLED') === '1') {
        return laborMapBrowserGeocodingKey() === null ? null : 'browser';
    }
    return 'server';
}

function laborMapGeocodingDirectory(): ?string
{
    $path = getenv('LABOR_MAP_GOOGLE_GEOCODING_DIR');
    $directory = is_string($path) && $path !== '' ? realpath($path) : false;
    $root = dirname(__DIR__);
    if ($directory === false || !is_dir($directory) || $directory === $root
        || str_starts_with($directory, $root . DIRECTORY_SEPARATOR) || (fileperms($directory) & 0077) !== 0) {
        return null;
    }
    return $directory;
}

function laborMapGeocodingCandidates(array $catalog): array
{
    $candidates = [];
    foreach ($catalog as $entry) {
        if ($entry['visit'] === 'confirmed' && $entry['point'] === null && count($entry['regions']) === 1) {
            $candidates[$entry['id']] = $entry;
        }
    }
    return $candidates;
}

function laborMapGeocodingRoadAddress(array $entry): ?array
{
    $address = $entry['address'];
    // Translate the published administrative name for the query, keeping the official visit address intact.
    $address = str_replace('전남광주통합특별시 목포시', '전라남도 목포시', $address);
    $address = preg_replace('/([\p{Hangul}])\s+(\d+길)(?=\s|\d)/u', '$1$2', $address);
    if (!preg_match('/^(?<prefix>.*?)(?<road>[\p{Hangul}\d-]+(?:대로|로|길)(?:\s*\d+\s*(?:번길|길))?)\s*(?<number>\d+(?:-\d+)?)(?=\s|$|[\[(,]|번지(?:\s|$))/u', $address, $match)) {
        return null;
    }
    $road = preg_replace('/\s+/u', '', $match['road']);
    $parsed = ['query' => trim($match['prefix'] . $road . ' ' . $match['number']),
        'road' => $road, 'number' => $match['number'], 'district' => $entry['district'],
        'locality' => preg_replace('/^\S+(?:\s+|$)/u', '', trim($match['prefix']))];
    // MOEL documents this road address and the old parcel as the same agency building.
    if ($entry['id'] === 'YL-02BADD82FD9754' && str_contains($address, '고덕동 1907-5')) {
        $parsed['lot'] = '고덕동 1907-5';
        $parsed['alternate'] = '경기도 평택시 고덕동 1907-5';
    }
    // The center's own directions verify this exact complex address, including the restored Ojeong district.
    if ($entry['id'] === 'YL-58F94260B4E959' && $road === '삼작로' && $match['number'] === '22') {
        $parsed['optionalDistrict'] = '오정구';
        $parsed['alternate'] = '경기도 부천시 삼작로 22';
    }
    return $parsed;
}

function laborMapBrowserGeocodingCandidates(array $catalog, array $offices = []): array
{
    $review = json_decode(file_get_contents(__DIR__ . '/labor-map/browser-geocoding.json'), true, 512, JSON_THROW_ON_ERROR);
    $regions = laborMapRegions();
    $candidates = [];
    foreach (laborMapGeocodingCandidates($catalog) as $id => $entry) {
        $row = $review[$id] ?? [];
        $address = laborMapGeocodingRoadAddress($entry);
        if ($address === null || !laborMapGeocodingReviewMatches($row, $entry)) continue;
        $region = $entry['regions'][0];
        $address['district'] = $address['locality'];
        unset($address['query'], $address['alternate'], $address['locality']);
        $candidates[$id] = ['name' => $entry['name'], 'region' => $region, 'placeId' => $row['placeId'],
            'accuracy' => $row['accuracy'], 'address' => $address,
            'provinces' => laborMapGeocodingProvinces($region, $regions[$region])];
    }
    foreach ($catalog as $entry) {
        $id = $entry['id'];
        $office = $offices[$id] ?? [];
        if ($entry['visit'] !== 'check' || !isset($office['placeId']) || isset($office['point'])) continue;
        $region = $office['region'];
        $officeAliases = match ($region) {
            '27' => ['대구시'], '29' => ['광주시', '전남광주통합특별시'], '30' => ['대전시'],
            '50' => ['세종시'], default => [],
        };
        $provinces = array_values(array_unique([
            ...laborMapGeocodingProvinces($region, $regions[$region]), $regions[$region]['label'], ...$officeAliases,
        ]));
        $address = laborMapOfficeGeocodingAddress($entry, $office['address'], $provinces, $region);
        if ($address === null) continue;
        $candidate = ['name' => $entry['name'], 'region' => $region, 'placeId' => $office['placeId'],
            'accuracy' => $office['accuracy'], 'office' => !isset($office['visit']) || $entry['regions'] !== [$region],
            'provinces' => $provinces, 'address' => $address];
        if ($entry['channel'] === 'office') $candidate['officeOnly'] = true;
        $candidates[$id] = $candidate;
    }
    return $candidates;
}

function laborMapOfficeGeocodingAddress(array $entry, string $publicAddress, array $provinces, string $region): ?array
{
    $road = laborMapGeocodingRoadAddress(array_replace($entry, ['address' => $publicAddress]));
    if ($road !== null && in_array(explode(' ', $road['query'], 2)[0], $provinces, true)
        && ($region === '50' || $road['locality'] !== '')) {
        return ['road' => $road['road'], 'number' => $road['number'], 'district' => $road['locality']];
    }
    if (!preg_match('/^(?<province>\S+)\s+(?<locality>(?:[\p{Hangul}]+[시군구읍면]\s+)+)(?<lot>[\p{Hangul}\d·]+(?:동|리)\s+\d+(?:-\d+)?)(?=\s|$|[\[(,]|번지(?:\s|$))/u',
        $publicAddress, $parcel) || !in_array($parcel['province'], $provinces, true)) {
        return null;
    }
    return ['lot' => $parcel['lot'], 'district' => trim($parcel['locality'])];
}

function laborMapGeocodingProvinces(string $region, array $area): array
{
    $aliases = match ($region) {
        '11' => ['서울', '서울시'], '26' => ['부산', '부산시'], '28' => ['인천', '인천시'],
        '31' => ['울산', '울산시'], '41' => ['경기'], '42' => ['강원', '강원도'],
        '43' => ['충북'], '44' => ['충남'], '45' => ['전북', '전라북도'],
        '46' => ['전남', '전남광주통합특별시'], '47' => ['경북'], '48' => ['경남'],
        '49' => ['제주', '제주도'], default => [],
    };
    return [$area['name'], ...$aliases];
}

function laborMapGeocodingResult(array $answer, array $address, array $area): array
{
    if (($answer['partialMatch'] ?? false) === true) return ['status' => 'partial'];
    $components = [];
    foreach ($answer['addressComponents'] ?? [] as $component) {
        foreach ($component['types'] ?? [] as $type) {
            if (is_string($component['longText'] ?? null)) $components[$type][] = $component['longText'];
            if (is_string($component['shortText'] ?? null)) $components[$type][] = $component['shortText'];
        }
    }
    $country = $answer['postalAddress']['regionCode'] ?? '';
    if ($country !== 'KR' && !in_array('KR', $components['country'] ?? [], true)) {
        return ['status' => 'country'];
    }
    $formatted = $answer['formattedAddress'] ?? '';
    foreach (preg_split('/\s+/u', $address['district'], -1, PREG_SPLIT_NO_EMPTY) as $district) {
        if (preg_match('/(?:^|[\s,])' . preg_quote($district, '/') . '(?:$|[\s,])/u', $formatted)) continue;
        if (($address['optionalDistrict'] ?? null) === $district
            && !preg_match('/(?:^|\s)[\p{Hangul}]+구(?:\s|,|$)/u', $formatted)) continue;
        return ['status' => 'district'];
    }
    $road = implode('\s*', array_map(static fn ($letter) => preg_quote($letter, '/'),
        preg_split('//u', $address['road'], -1, PREG_SPLIT_NO_EMPTY)));
    $number = preg_quote($address['number'], '/');
    $routeMatches = in_array($address['road'], array_map(
        static fn ($route) => preg_replace('/\s+/u', '', $route), $components['route'] ?? []
    ), true);
    $numberMatches = in_array($address['number'], $components['street_number'] ?? [], true);
    $lotMatches = isset($address['lot']) && preg_match('/(?:^|[\s,(])' . str_replace(' ', '\s*',
        preg_quote($address['lot'], '/')) . '(?![\d-])/u', $formatted);
    $roadMatches = preg_match('/(?:^|[\s,(])' . $road . '\s*' . $number . '(?![\d-])/u', $formatted);
    if ((!$routeMatches || !$numberMatches) && !$roadMatches && !$lotMatches) {
        return ['status' => 'address'];
    }
    $types = $answer['types'] ?? [];
    $granularity = $answer['granularity'] ?? '';
    if ($granularity === 'ROOFTOP' && array_intersect(['street_address', 'premise', 'subpremise', 'establishment'], $types)) {
        $accuracy = 'building';
    } elseif ($granularity === 'GEOMETRIC_CENTER' && in_array('premise', $types, true)) {
        $accuracy = 'complex';
    } else {
        return ['status' => 'granularity'];
    }
    $position = $answer['location'] ?? [];
    $lat = $position['latitude'] ?? null;
    $lon = $position['longitude'] ?? null;
    if ((!is_float($lat) && !is_int($lat)) || (!is_float($lon) && !is_int($lon))
        || !is_finite($lat) || !is_finite($lon) || $lat < $area['south'] || $lat > $area['north']
        || $lon < $area['west'] || $lon > $area['east']) {
        return ['status' => 'bounds'];
    }
    $placeId = $answer['placeId'] ?? null;
    if (!is_string($placeId) || !preg_match('/\A[A-Za-z0-9_-]{5,300}\z/', $placeId)) return ['status' => 'place-id'];
    return ['status' => 'matched', 'placeId' => $placeId, 'accuracy' => $accuracy, 'lat' => $lat, 'lng' => $lon];
}

function laborMapGeocodingThrottle(string $directory, ?int $until = null): ?int
{
    $handle = fopen($directory . '/geocoding-throttle.until', 'c+');
    if (!$handle) return null;
    try {
        if (!flock($handle, $until === null ? LOCK_SH : LOCK_EX)) return null;
        $raw = stream_get_contents($handle);
        if ($raw === false || ($raw !== '' && !ctype_digit($raw))) return null;
        $previous = (int) $raw;
        if ($until === null || $previous >= $until) return $previous;
        rewind($handle);
        $value = (string) $until;
        return ftruncate($handle, 0) && fwrite($handle, $value) === strlen($value) && fflush($handle) ? $until : null;
    } finally {
        fclose($handle);
    }
}

function laborMapGeocodingReserve(string $directory): array
{
    $today = new DateTimeImmutable('now', new DateTimeZone('Asia/Seoul'));
    $handle = fopen($directory . '/geocoding-' . $today->format('Y-m-d') . '.count', 'c+');
    if (!$handle) return ['status' => 'unavailable'];
    try {
        if (!flock($handle, LOCK_EX)) return ['status' => 'unavailable'];
        $raw = stream_get_contents($handle);
        if ($raw === false || ($raw !== '' && !ctype_digit($raw))) return ['status' => 'unavailable'];
        $count = (int) $raw;
        if ($count >= 50) return ['status' => 'quota', 'retryAt' => $today->modify('tomorrow')->getTimestamp()];
        $throttle = laborMapGeocodingThrottle($directory);
        if ($throttle === null) return ['status' => 'unavailable'];
        if ($throttle > time()) return ['status' => 'throttled', 'retryAt' => $throttle];
        rewind($handle);
        $value = (string) ($count + 1);
        $saved = ftruncate($handle, 0) && fwrite($handle, $value) === strlen($value) && fflush($handle);
        return ['status' => $saved ? 'ok' : 'unavailable'];
    } finally {
        fclose($handle);
    }
}

function laborMapGeocodingRequest(string $directory, string $path, string $fields): array
{
    $keyFile = $directory . '/server-key';
    if (!is_file($keyFile) || (fileperms($keyFile) & 0077) !== 0) return ['status' => 'disabled'];
    $key = trim((string) file_get_contents($keyFile));
    if (!preg_match('/\A[A-Za-z0-9_-]{10,128}\z/', $key)) return ['status' => 'disabled'];
    $reservation = laborMapGeocodingReserve($directory);
    if ($reservation['status'] !== 'ok') return $reservation;
    $query = http_build_query(['languageCode' => 'ko', 'regionCode' => 'KR'], '', '&', PHP_QUERY_RFC3986);
    $connection = curl_init('https://geocode.googleapis.com/v4/geocode/' . $path . '?' . $query);
    $retryAfter = '';
    curl_setopt_array($connection, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: ' . $fields],
        CURLOPT_HEADERFUNCTION => static function ($connection, string $header) use (&$retryAfter): int {
            if (strncasecmp($header, 'Retry-After:', 12) === 0) $retryAfter = trim(substr($header, 12));
            return strlen($header);
        },
        CURLOPT_NOPROXY => '*',
    ]);
    $body = curl_exec($connection);
    $status = curl_getinfo($connection, CURLINFO_RESPONSE_CODE);
    if ($status === 429) {
        $now = time();
        $hint = ctype_digit($retryAfter) ? $now + (int) $retryAfter : strtotime($retryAfter);
        $retryAt = $hint > $now ? (int) $hint : $now + 30;
        return ['status' => 'throttled', 'retryAt' => laborMapGeocodingThrottle($directory, $retryAt) ?? $retryAt];
    }
    if ($status !== 200 || !is_string($body)) {
        return ['status' => match ($status) {
            401, 403 => 'auth', 404 => 'no-result', 400 => 'invalid', default => 'unavailable'
        }];
    }
    $data = json_decode($body, true);
    return is_array($data) ? ['status' => 'ok', 'data' => $data] : ['status' => 'unavailable'];
}

const LABOR_MAP_GEOCODING_FIELDS = 'placeId,location,granularity,formattedAddress,addressComponents,postalAddress,types';

function laborMapGeocodingAccuracy(array $entry, string $accuracy): string
{
    return preg_match('/[A-Z]\s*동|[동서남북]관|별관|테크동|나동|관리동|관리사무소/u', $entry['address']) ? 'complex' : $accuracy;
}

function laborMapGeocodingCheckAddress(string $directory, array $entry, array $area, bool $useAlternate = false): array
{
    $address = laborMapGeocodingRoadAddress($entry);
    $query = $address[$useAlternate ? 'alternate' : 'query'] ?? null;
    if (!$query) return ['status' => 'address'];
    $mask = implode(',', array_map(static fn ($field) => 'results.' . $field, explode(',', LABOR_MAP_GEOCODING_FIELDS)));
    $response = laborMapGeocodingRequest($directory, 'address/' . rawurlencode($query), $mask);
    if ($response['status'] !== 'ok') return $response;
    $hits = [];
    $reason = 'no-result';
    foreach ($response['data']['results'] ?? [] as $index => $answer) {
        $result = laborMapGeocodingResult($answer, $address, $area);
        if ($index === 0) $reason = $result['status'];
        if ($result['status'] === 'matched') $hits[$result['placeId']] = $result['accuracy'];
    }
    if (count($hits) > 1) return ['status' => 'ambiguous'];
    if (!$hits) return ['status' => $reason];
    $placeId = array_key_first($hits);
    // The audit retains a place ID and a checksum of our address, never Google's coordinate or formatted address.
    return ['status' => 'matched', 'placeId' => $placeId, 'accuracy' => laborMapGeocodingAccuracy($entry, $hits[$placeId]),
        'addressHash' => hash('sha256', $entry['address']), 'checked' => gmdate('Y-m-d')];
}

function laborMapGeocodingApproved(?string $directory, array $catalog): array
{
    if ($directory === null || !is_file($directory . '/review.json')) return [];
    $review = json_decode(file_get_contents($directory . '/review.json'), true);
    if (!is_array($review)) return [];
    $approved = [];
    foreach (laborMapGeocodingCandidates($catalog) as $id => $entry) {
        $row = $review[$id] ?? [];
        if (($row['status'] ?? null) === 'matched' && laborMapGeocodingReviewMatches($row, $entry)) {
            $approved[$id] = $row;
        }
    }
    return $approved;
}

function laborMapGeocodingReviewMatches(array $row, array $entry): bool
{
    return ($row['addressHash'] ?? null) === hash('sha256', $entry['address'])
        && is_string($row['placeId'] ?? null) && preg_match('/\A[A-Za-z0-9_-]{5,300}\z/', $row['placeId'])
        && in_array($row['accuracy'] ?? null, ['building', 'complex'], true);
}

function laborMapGeocodingLookupRegion(string $directory, string $region, array $areas, array $catalog, ?array $ids = null): array
{
    $approved = laborMapGeocodingApproved($directory, $catalog);
    $targets = array_filter(laborMapGeocodingCandidates($catalog),
        static fn ($entry, $id) => $entry['regions'][0] === $region && isset($approved[$id]), ARRAY_FILTER_USE_BOTH);
    if ($ids !== null && array_diff($ids, array_keys($targets))) return ['status' => 'invalid'];
    $ids = $ids ?? array_keys($targets);
    $points = [];
    $excluded = [];
    $interruption = ['status' => 'complete'];
    $remaining = [];
    foreach ($ids as $index => $id) {
        $entry = $targets[$id];
        $lookup = laborMapGeocodingRequest($directory, 'places/' . rawurlencode($approved[$id]['placeId']), LABOR_MAP_GEOCODING_FIELDS);
        if (in_array($lookup['status'], ['quota', 'throttled', 'auth', 'unavailable', 'disabled'], true)) {
            $interruption = $lookup;
            $remaining = array_slice($ids, $index);
            break;
        }
        $address = laborMapGeocodingRoadAddress($entry);
        $result = $lookup['status'] === 'ok' && $address
            ? laborMapGeocodingResult($lookup['data'], $address, $areas[$region]) : ['status' => 'unmatched'];
        if ($result['status'] !== 'matched' || $result['placeId'] !== $approved[$id]['placeId']) {
            $excluded[] = $id;
            continue;
        }
        $points[$id] = ['lat' => $result['lat'], 'lng' => $result['lng'],
            'accuracy' => $approved[$id]['accuracy'] === 'complex' ? 'complex' : laborMapGeocodingAccuracy($entry, $result['accuracy'])];
    }
    return $interruption + ['points' => (object) $points, 'remaining' => $remaining, 'excluded' => $excluded];
}
