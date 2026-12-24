<?php

require __DIR__ . '/../includes/LaborMapGeocoding.php';

function assertGeocode(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$catalog = laborMapOrganizations();
$candidates = laborMapGeocodingCandidates($catalog);
assertGeocode(count($candidates) === 36, '36 confirmed visits require Google coordinates.');
$busan = $candidates['YL-9AC8D10F5BC052'];
$ulsan = $candidates['YL-307B138D1BD75C'];
$area = laborMapRegionBounds(laborMapRegions()['26']);
$address = laborMapGeocodingRoadAddress($busan);
$browser = laborMapBrowserGeocodingCandidates($catalog);
assertGeocode(array_keys($browser) === array_keys($candidates), 'Review every confirmed visit without a public coordinate.');
$accuracyCounts = array_count_values(array_column($browser, 'accuracy'));
assertGeocode(($accuracyCounts['complex'] ?? 0) === 12 && ($accuracyCounts['building'] ?? 0) === 24, 'Retain the reviewed accuracy split.');
assertGeocode(count(array_unique(array_column($browser, 'placeId'))) === 36, 'Use distinct reviewed Place IDs.');
assertGeocode(array_keys($browser[$busan['id']]) === ['name', 'region', 'placeId', 'accuracy', 'address', 'provinces'],
    'The browser sends only reviewed Place IDs and keeps address checks in the frame.');
assertGeocode($browser['YL-2F6186301D3951']['address']['district'] === '청주시 청원구 오창읍',
    'Validate administrative levels present in the exact public address.');
$changed = $busan;
$changed['address'] .= ' (변경)';
assertGeocode(laborMapBrowserGeocodingCandidates([$changed]) === [], 'An address change requires a new review.');

$officeEntry = [...$busan, 'id' => 'office-test', 'visit' => 'check', 'address' => '', 'district' => '부산 전역'];
$officeAddress = '부산광역시 부산진구 예시로 42 (3층)';
$officeRow = ['region' => '26', 'address' => $officeAddress, 'source' => 'https://example.org/office',
    'placeId' => 'SyntheticOfficePlace', 'addressHash' => hash('sha256', $officeAddress), 'accuracy' => 'building', 'lat' => 35.17, 'lng' => 129.06];
$officeRows = laborMapOffices([$busan, $officeEntry], [$busan['id'] => $officeRow, $officeEntry['id'] => $officeRow]);
assertGeocode(array_keys($officeRows) === [$officeEntry['id']] && !isset($officeRows[$officeEntry['id']]['lat']),
    'Accept separate office records for public contact entries without public coordinates.');
assertGeocode(laborMapOffices([$officeEntry], [$officeEntry['id'] => [...$officeRow, 'address' => '자택']]) === [],
    'Do not display a private office address.');
$mismatchedHash = laborMapOffices([$officeEntry], [$officeEntry['id'] => [...$officeRow, 'addressHash' => hash('sha256', '다른 주소')]]);
assertGeocode(!isset($mismatchedHash[$officeEntry['id']]['placeId']),
    'Reject an office Place ID when its public address checksum does not match.');
$officeBrowser = laborMapBrowserGeocodingCandidates([$busan, $officeEntry], $officeRows);
assertGeocode($officeBrowser[$officeEntry['id']]['office'] === true
    && $officeBrowser[$officeEntry['id']]['address'] === ['road' => '예시로', 'number' => '42', 'district' => '부산진구'],
    'Validate the published office district independently of the consultation service area.');
assertGeocode(array_keys(laborMapGeocodingCandidates([$busan, $officeEntry])) === [$busan['id']]
    && laborMapGoogleCatalog([$officeEntry]) === [], 'Office records cannot extend the server geocoding or reusable points.');
$wrongProvinceAddress = '울산광역시 동구 예시로 42';
$wrongProvince = laborMapOffices([$officeEntry], [$officeEntry['id'] => [
    ...$officeRow, 'address' => $wrongProvinceAddress, 'addressHash' => hash('sha256', $wrongProvinceAddress),
]]);
assertGeocode(laborMapBrowserGeocodingCandidates([$officeEntry], $wrongProvince) === [], 'Reject an office outside the recorded province.');
$addressOnly = laborMapOffices([$officeEntry], [$officeEntry['id'] => [...$officeRow, 'placeId' => '']]);
assertGeocode(isset($addressOnly[$officeEntry['id']]) && laborMapBrowserGeocodingCandidates([$officeEntry], $addressOnly) === [],
    'Verified address without a reviewed Place ID remains available only in the list.');
$nationalOffice = [...$officeEntry, 'regions' => []];
$parcelAddress = '부산광역시 부산진구 양정동 12-3번지 (3층)';
$parcelOffice = laborMapOffices([$nationalOffice], [$officeEntry['id'] => [
    ...$officeRow, 'address' => $parcelAddress, 'addressHash' => hash('sha256', $parcelAddress),
]]);
$parcelCandidate = laborMapBrowserGeocodingCandidates([$nationalOffice], $parcelOffice)[$officeEntry['id']];
assertGeocode($parcelCandidate['region'] === '26' && $parcelCandidate['address'] === ['lot' => '양정동 12-3', 'district' => '부산진구'],
    'Use a national contact’s verified office region and exact published parcel.');
$publicPoint = ['lat' => 35.17, 'lon' => 129.06, 'source' => 'https://www.data.go.kr/data/15083033/fileData.do',
    'license' => '이용허락범위 제한 없음', 'accuracy' => 'complex'];
$publicOffice = laborMapOffices([$nationalOffice], [$officeEntry['id'] => [...$officeRow, 'point' => $publicPoint]]);
assertGeocode(laborMapBrowserGeocodingCandidates([$nationalOffice], $publicOffice) === []
    && laborMapGoogleCatalog([$nationalOffice], $publicOffice)[$officeEntry['id']]['accuracy'] === 'complex',
    'Reuse the separately licensed point without a Google lookup.');
$publishedOffices = laborMapOffices($catalog);
ksort($publishedOffices);
assertGeocode($publishedOffices === json_decode(file_get_contents(__DIR__ . '/../includes/labor-map/offices.json'), true, 512, JSON_THROW_ON_ERROR),
    'All exported office addresses and public coordinates pass validation.');
$browserWithOffices = laborMapBrowserGeocodingCandidates($catalog, $publishedOffices);
$allPins = laborMapGoogleCatalog($catalog, $publishedOffices);
assertGeocode(count($allPins) === 273 && count($browserWithOffices) === 42
    && count(array_unique(array_column($browserWithOffices, 'placeId'))) === 42
    && array_intersect_key($allPins, $browserWithOffices) === [],
    'Expose 273 public pins and 42 distinct Google-only candidates (36 visits + 6 offices, 315 total) without overlap.');
foreach (['YL-82418DA1B9A95C', 'YL-9AC8D10F5BC052', 'YL-307B138D1BD75C'] as $id) {
    assertGeocode(isset($browser[$id]) && $browserWithOffices[$id] === $browser[$id]
        && !isset($publishedOffices[$id]) && !isset($allPins[$id]), 'Keep the existing Google-only verified visit.');
}
assertGeocode(($allPins['YL-730E4743CEAE5C']['office'] ?? false) === true
    && !isset($browserWithOffices['YL-730E4743CEAE5C']), 'Use the verified Yongsan office pin without Google lookup.');
$expectedOfficePlaces = [
    'YL-31D62E86F4A558' => ['region' => '42', 'placeId' => 'ChIJcWvZLtDlYjURT6331-22TkA', 'road' => '효자로', 'number' => '116', 'district' => '춘천시', 'officeOnly' => false],
    'YL-A3AC5A24B5D45D' => ['region' => '43', 'placeId' => 'ChIJi6uzMUSGZDURlaBFTh-U3HA', 'road' => '삼원로', 'number' => '90', 'district' => '충주시', 'officeOnly' => false],
    'YL-ABF5B432CB2854' => ['region' => '11', 'placeId' => 'ChIJuZlKNduefDUR6RSemqyknuo', 'road' => '선유로54길', 'number' => '17', 'district' => '영등포구', 'officeOnly' => false],
    'YL-C26209A3BE1D5C' => ['region' => '42', 'placeId' => 'ChIJPzBwV-TlYTURjTW5RFuI064', 'road' => '옥가로19번길', 'number' => '26', 'district' => '강릉시', 'officeOnly' => false],
    'YL-A1558B5A508C52' => ['region' => '43', 'placeId' => 'ChIJbclErYe-ZDURIpQ_FhWeJ2A', 'road' => '무극로292번길', 'number' => '22', 'district' => '음성군 금왕읍', 'officeOnly' => true],
    'HB-260000-98' => ['region' => '11', 'placeId' => 'ChIJOSAGiOaefDUR8f8Ba-S8-5I', 'road' => '국회대로44길', 'number' => '10', 'district' => '영등포구', 'officeOnly' => true],
];
foreach ($expectedOfficePlaces as $id => $expected) {
    $candidate = $browserWithOffices[$id] ?? null;
    assertGeocode($candidate !== null && !isset($allPins[$id]) && !isset($candidates[$id])
        && $candidate['region'] === $expected['region'] && $candidate['placeId'] === $expected['placeId']
        && $candidate['accuracy'] === 'building' && $candidate['office'] === true
        && (($candidate['officeOnly'] ?? false) === $expected['officeOnly'])
        && $candidate['address'] === ['road' => $expected['road'], 'number' => $expected['number'], 'district' => $expected['district']],
        "Expose verified Google-only office candidate with exact address validation: $id");
}
foreach (['YL-CFF1EE2C77D251', 'YL-DEFD80A634DE57', 'HB-260000-13'] as $pendingId) {
    assertGeocode(!isset($allPins[$pendingId]) && !isset($browserWithOffices[$pendingId]),
        "Keep pending office out of public pins and Google candidates: $pendingId");
}
$gangneungOffice = $publishedOffices['YL-C26209A3BE1D5C'];
assertGeocode($gangneungOffice['address'] === '강원특별자치도 강릉시 옥가로19번길 26'
    && !isset($gangneungOffice['point']) && $gangneungOffice['placeId'] === 'ChIJPzBwV-TlYTURjTW5RFuI064',
    'The Gangneung office keeps the erroneous public pin excluded and uses only its verified Place ID.');
$seosanOffice = $publishedOffices['YL-11E746D7E4565F'] ?? null;
assertGeocode($seosanOffice === null || (!isset($seosanOffice['visit']) && !isset($seosanOffice['visitSource'])
    && $seosanOffice['address'] === '충청남도 서산시 호수공원1로 22 서산고용복지+센터 6층'),
    'Do not display a completed Seosan event as an available visit or publish the event room as the office.');
$ulsanOffice = $publishedOffices['YL-3F17884F9EDF57'];
assertGeocode(!isset($ulsanOffice['visit']) && !isset($ulsanOffice['visitSource'])
    && isset($ulsanOffice['point']) && $ulsanOffice['source'] === 'https://www.ucwc.or.kr/',
    'Keep the published Ulsan office while removing visits tied to closed reservations.');
assertGeocode(str_contains($publishedOffices['YL-80F6C2E4A02B52']['point']['license'] ?? '', 'Qian Shi et al. · CC BY 4.0'),
    'Keep the attribution and license of the original building data.');
[$withVisits, $officeOnly] = laborMapWithReviewedVisits($catalog, $publishedOffices);
$baseById = array_column($catalog, null, 'id');
$addedVisits = array_filter($withVisits, static fn ($entry) => $entry['visit'] === 'confirmed' && $baseById[$entry['id']]['visit'] === 'check');
assertGeocode(count($withVisits) === count($catalog) && count($officeOnly) + count($addedVisits) === count($publishedOffices),
    'Keep the organization count and retain distinct office and visit displays.');
foreach ($addedVisits as $entry) {
    $record = $publishedOffices[$entry['id']];
    assertGeocode($entry['address'] === $record['address'] && $entry['visitSource'] === $record['visitSource']
        && $entry['channel'] === ($record['visit'] === 'report' ? 'report' : 'consult'), 'Use the exact verified public visit evidence.');
}

$settings = ['LABOR_MAP_GOOGLE_ENABLED', 'LABOR_MAP_GOOGLE_BROWSER_KEY',
    'LABOR_MAP_GOOGLE_BROWSER_GEOCODING_ENABLED', 'LABOR_MAP_GOOGLE_BROWSER_GEOCODING_KEY'];
$previousSettings = array_map('getenv', $settings);
try {
    putenv($settings[0] . '=1');
    putenv($settings[1] . '=SyntheticMapKey');
    putenv($settings[2] . '=0');
    putenv($settings[3] . '=SyntheticGeocodingKey');
    assertGeocode(laborMapGeocodingMode() === 'server', 'A dedicated key alone does not enable browser geocoding.');
    putenv($settings[2] . '=1');
    assertGeocode(laborMapGeocodingMode() === 'browser', 'The feature flag and a separate browser key select browser mode.');
    putenv($settings[3] . '=SyntheticMapKey');
    assertGeocode(laborMapGeocodingMode() === null, 'Reject the existing key without falling back to the server.');
    putenv($settings[3] . '=SyntheticGeocodingKey');
    putenv($settings[0] . '=0');
    assertGeocode(laborMapGeocodingMode() === null, 'Geocoding requires the Google map to be enabled.');
} finally {
    foreach ($settings as $index => $setting) {
        putenv($previousSettings[$index] === false ? $setting : $setting . '=' . $previousSettings[$index]);
    }
}
assertGeocode($address['query'] === '부산광역시 부산진구 중앙대로 899', 'Send the street address without floor information.');
assertGeocode(laborMapGeocodingRoadAddress($ulsan)['query'] === '울산광역시 동구 명덕로 19', 'Send the confirmed visit address.');
$answer = [
    'placeId' => 'SyntheticPlaceIdOnly',
    'location' => ['latitude' => 35.17, 'longitude' => 129.06],
    'formattedAddress' => '대한민국 부산광역시 부산진구 중앙대로 899',
    'postalAddress' => ['regionCode' => 'KR'],
    'granularity' => 'ROOFTOP',
    'types' => ['street_address'],
];
assertGeocode(laborMapGeocodingResult($answer, $address, $area)['status'] === 'matched', 'Exact building match.');
foreach (['중앙대로 8990', '신중앙대로 899'] as $incorrect) {
    $wrong = array_replace($answer, ['formattedAddress' => '대한민국 부산광역시 부산진구 ' . $incorrect]);
    assertGeocode(laborMapGeocodingResult($wrong, $address, $area)['status'] === 'address', 'Reject close but different addresses.');
}
assertGeocode(laborMapGeocodingResult(array_replace($answer, ['granularity' => 'APPROXIMATE']), $address, $area)['status'] === 'granularity',
    'Reject approximate points.');
assertGeocode(laborMapGeocodingResult(array_replace($answer, ['partialMatch' => true]), $address, $area)['status'] === 'partial',
    'Reject explicit partial matches.');
$pyeongtaek = $candidates['YL-02BADD82FD9754'];
$gyeonggi = laborMapRegionBounds(laborMapRegions()['41']);
$parcel = array_replace($answer, ['location' => ['latitude' => 37.06, 'longitude' => 127.05],
    'formattedAddress' => '대한민국 경기도 평택시 고덕동 1907-5']);
assertGeocode(laborMapGeocodingResult($parcel, laborMapGeocodingRoadAddress($pyeongtaek), $gyeonggi)['status'] === 'matched',
    'The office documents the same building with its parcel address.');
$bucheon = $candidates['YL-58F94260B4E959'];
$legacy = array_replace($answer, ['location' => ['latitude' => 37.5, 'longitude' => 126.77],
    'formattedAddress' => '대한민국 경기도 부천시 삼작로 22']);
assertGeocode(laborMapGeocodingResult($legacy, laborMapGeocodingRoadAddress($bucheon), $gyeonggi)['status'] === 'matched'
    && laborMapGeocodingAccuracy($bucheon, 'building') === 'complex', 'Show the verified street address at complex accuracy.');
$wrongDistrict = array_replace($legacy, ['formattedAddress' => '대한민국 경기도 부천시 소사구 삼작로 22']);
assertGeocode(laborMapGeocodingResult($wrongDistrict, laborMapGeocodingRoadAddress($bucheon), $gyeonggi)['status'] === 'district',
    'A different district is not an omitted district.');

$directory = sys_get_temp_dir() . '/labor-map-geocode-test-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$old = getenv('LABOR_MAP_GOOGLE_GEOCODING_DIR');
putenv('LABOR_MAP_GOOGLE_GEOCODING_DIR=' . $directory);
try {
    assertGeocode(laborMapGeocodingDirectory() !== null, 'Use a protected configuration outside the web root.');
    file_put_contents($directory . '/review.json', json_encode([$busan['id'] => [
        'status' => 'matched', 'addressHash' => hash('sha256', $busan['address']),
        'placeId' => 'SyntheticPlaceIdOnly', 'accuracy' => 'building',
    ]], JSON_THROW_ON_ERROR));
    assertGeocode(array_keys(laborMapGeocodingApproved($directory, $catalog)) === [$busan['id']], 'Use only approved matching public visits.');
    $day = (new DateTimeImmutable('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d');
    $counter = $directory . '/geocoding-' . $day . '.count';
    file_put_contents($counter, '49');
    $throttleUntil = time() + 60;
    assertGeocode(laborMapGeocodingThrottle($directory, $throttleUntil) === $throttleUntil, 'Record the upstream cooldown.');
    assertGeocode(laborMapGeocodingReserve($directory) === ['status' => 'throttled', 'retryAt' => $throttleUntil]
        && file_get_contents($counter) === '49', 'A cooldown neither reserves nor consumes a request.');
    file_put_contents($directory . '/geocoding-throttle.until', (string) (time() - 1));
    assertGeocode(laborMapGeocodingReserve($directory)['status'] === 'ok', 'Allow a request after the cooldown.');
    $limited = laborMapGeocodingReserve($directory);
    assertGeocode($limited['status'] === 'quota' && $limited['retryAt'] > time()
        && file_get_contents($counter) === '50', 'The local daily cap includes a reset time.');
    $pending = laborMapGeocodingLookupRegion($directory, '26', ['26' => $area], $catalog);
    assertGeocode($pending['status'] === 'disabled' && $pending['remaining'] === [$busan['id']]
        && $pending['excluded'] === [] && (array) $pending['points'] === [], 'A blocked request leaves the public office pending.');
    assertGeocode(laborMapGeocodingLookupRegion($directory, '31', ['31' => $area], $catalog, [$busan['id']]) === ['status' => 'invalid'],
        'A retry can only name approved offices in the selected region.');
} finally {
    if (isset($counter) && is_file($counter)) unlink($counter);
    if (is_file($directory . '/review.json')) unlink($directory . '/review.json');
    if (is_file($directory . '/geocoding-throttle.until')) unlink($directory . '/geocoding-throttle.until');
    rmdir($directory);
    putenv($old === false ? 'LABOR_MAP_GOOGLE_GEOCODING_DIR' : 'LABOR_MAP_GOOGLE_GEOCODING_DIR=' . $old);
}
echo "Geocoding address, accuracy, separation and quota checks passed\n";
