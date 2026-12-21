<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../includes/LaborMapGeocoding.php';

$areas = array_map('laborMapRegionBounds', laborMapRegions());
$region = $argv[1] ?? '';
$retry = $argv[2] ?? null;
$directory = laborMapGeocodingDirectory();
if (!isset($areas[$region]) || $directory === null) {
    fwrite(STDERR, "Set LABOR_MAP_GOOGLE_GEOCODING_DIR and give one public region code.\n");
    exit(2);
}

$reviewPath = $directory . '/review.json';
$lock = fopen($directory . '/review.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) exit(1);
try {
    $review = is_file($reviewPath) ? json_decode(file_get_contents($reviewPath), true, 512, JSON_THROW_ON_ERROR) : [];
    foreach (laborMapGeocodingCandidates(laborMapOrganizations()) as $id => $entry) {
        if ($entry['regions'][0] !== $region || ($retry !== null && $retry !== $id)) continue;
        $previous = $review[$id] ?? [];
        $addressHash = hash('sha256', $entry['address']);
        if (($previous['addressHash'] ?? null) === $addressHash && ($retry === null || $previous['status'] === 'matched')) {
            echo $id, ' ', $previous['status'], " (reviewed)\n";
            continue;
        }
        $result = laborMapGeocodingCheckAddress($directory, $entry, $areas[$region], $retry !== null);
        echo $id, ' ', $result['status'], isset($result['accuracy']) ? ' ' . $result['accuracy'] : '', "\n";
        if (in_array($result['status'], ['quota', 'throttled', 'auth', 'unavailable', 'disabled'], true)) exit(3);
        $review[$id] = $result + ['addressHash' => $addressHash, 'checked' => gmdate('Y-m-d')];
        $temporary = tempnam($directory, 'registry-');
        $json = json_encode($review, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        if (!$temporary || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $reviewPath)) exit(1);
    }
} finally {
    fclose($lock);
}
