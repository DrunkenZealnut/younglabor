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
