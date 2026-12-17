<?php
// 전용 테스트 DB·로컬 HTTP 서버에서 공개 경로 → 수집 → 관리자 화면을 검증한다.
require __DIR__ . '/../support/renewal.php';
require __DIR__ . '/../../includes/DeployMigration.php';

$dbPort = (int)(getenv('TEST_DB_PORT') ?: 33317);
$name = 'younglabor_cardnews_' . getmypid() . '_test';
$sql = new PDO("mysql:host=127.0.0.1;port=$dbPort;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sql->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
putenv("TEST_DB_NAME=$name");
$fixture = tempnam(sys_get_temp_dir(), 'yl-cardnews-');
$process = null;

function cardnewsRequest(string $url, array $options = []): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_USERAGENT => 'Younglabor test']);
    $body = curl_exec($curl);
    check(is_string($body), 'HTTP response for ' . $url . ': ' . curl_error($curl));
    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body, curl_getinfo($curl, CURLINFO_REDIRECT_URL)];
}

try {
    $child = proc_open([PHP_BINARY, __DIR__ . '/../support/bootstrap-db.php'], [1 => ['file', '/dev/null', 'w']], $pipes);
    check(is_resource($child) && proc_close($child) === 0, 'test fixtures created');
    $db = renewalTestPdo();
    $db->exec('DROP TABLE cardnews_app_visits');
    check(deployMigrationStatus($db)['pending'], 'missing cardnews table is pending even when the migration marker exists');

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $host = stream_socket_get_name($socket, false);
    fclose($socket);
    $origin = 'http://' . $host;
    $base = $origin . '/younglabor';
    $env = [
        'APP_ENV' => 'local', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => $dbPort, 'DB_NAME' => $name, 'DB_USERNAME' => 'root',
        'DB_PASSWORD' => '', 'DB_SOCKET' => '', 'BASE_URL_LOCAL' => $base,
    ];
    file_put_contents($fixture, '<?php function loadEnv($path) { return false; } $_ENV = ' . var_export($env, true)
        . '; require ' . var_export(realpath(__DIR__ . '/../support/dev-router.php'), true) . ';');
    $process = proc_open([PHP_BINARY, '-S', $host, $fixture], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    check(is_resource($process), 'local PHP server started');
    [, $port] = explode(':', $host);
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $probe = @fsockopen('127.0.0.1', (int)$port);
        if ($probe !== false) {
            fclose($probe);
            break;
        }
        usleep(20000);
    }

    $statsUrl = "$base/admin/statistics.php";
    [$status, $html, $redirect] = cardnewsRequest($statsUrl);
    check($status === 302 && $redirect === "$base/admin/login.php" && $html === '', 'anonymous visitor cannot see statistics');
    $session = curl_init();
    curl_setopt_array($session, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    curl_setopt_array($session, [CURLOPT_URL => "$base/admin/login.php", CURLOPT_POSTFIELDS => 'username=renewal-test&password=local-test-password']);
    curl_exec($session);
    check(curl_getinfo($session, CURLINFO_RESPONSE_CODE) === 302, 'test admin login');
    $readStats = static function (string $query = '') use ($session, $statsUrl): string {
        curl_setopt_array($session, [CURLOPT_HTTPGET => true, CURLOPT_URL => $statsUrl . $query]);
        $html = curl_exec($session);
        check(is_string($html) && curl_getinfo($session, CURLINFO_RESPONSE_CODE) === 200, 'statistics render for administrator');
        return $html;
    };
    check(str_contains($readStats(), '통계 테이블이 준비되면'), 'existing statistics render before migration');

    $first = 'youth_labor_daily_20261218';
    $later = 'youth_labor_daily_20270103';
    $endpoint = "$base/api/cardnews-event.php";
    $event = static fn(string $app, string $medium, string $campaign, string $key, int $clicks, int $seconds): array => [
        'app' => $app, 'medium' => $medium, 'campaign' => $campaign, 'visit' => str_repeat($key, 32),
        'clicks' => $clicks, 'seconds' => $seconds,
    ];
    $send = static fn(string $body, ?array $headers = null): int => cardnewsRequest($endpoint, [
        CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers ?? ['Content-Type: application/json', "Origin: $origin"],
    ])[0];
    $sample = $event('laborconsult', 'qr', $first, 'a', 1, 8);
    check($send(json_encode($sample)) === 503, 'missing migration fails only collection');

    foreach (['laborconsult', 'safecam'] as $app) {
        foreach (['qr', 'article'] as $medium) {
            [$status, $body] = cardnewsRequest("$base/services/$app?utm_source=cardnews&utm_medium=$medium&utm_campaign=$first&slug=laborgame");
            check($status === 200 && str_contains($body, 'data-cardnews-store') && str_contains($body, "data-app=\"$app\"")
                && str_contains($body, "data-medium=\"$medium\"") && str_contains($body, 'https://apps.apple.com/'), 'campaign URL renders original store link and uses its app path');
        }
    }
    foreach (['', '?utm_source=cardnews&utm_medium[]=qr&utm_campaign=' . $first] as $query) {
        [$status, $body] = cardnewsRequest("$base/services/safecam$query");
        check($status === 200 && !str_contains($body, 'data-cardnews-store') && str_contains($body, 'https://apps.apple.com/'), 'direct and invalid links still render');
    }

    check(!deployMigrationApply($db)['pending'], 'migration restores collection table');
    check(str_contains($readStats(), '아직 집계된 카드뉴스 앱 방문이 없습니다'), 'empty state');
    check(cardnewsRequest($endpoint)[0] === 405, 'event endpoint does not expose statistics');
    check($send('{}', ['Content-Type: text/plain', "Origin: $origin"]) === 415, 'wrong content type rejected');
    check($send(json_encode($sample), ['Content-Type: application/json', 'Origin: https://invalid.example']) === 403, 'off-site browser request rejected');
    check($send(str_repeat('x', 513)) === 413, 'oversized body rejected');
    check($send('{') === 400, 'invalid JSON rejected');
    check($send(json_encode(array_replace($sample, ['seconds' => -1]))) === 400, 'malformed event rejected');
    $countVisits = static fn(): int => (int)$db->query('SELECT COUNT(*) FROM cardnews_app_visits')->fetchColumn();
    check($countVisits() === 0, 'invalid requests write no rows');

    foreach ([
        $sample, $sample, $event('laborconsult', 'qr', $first, 'a', 0, 0),
        $event('laborconsult', 'qr', $first, 'b', 0, 12), $event('laborconsult', 'qr', $first, 'c', 0, 0),
        $event('laborconsult', 'article', $first, 'd', 0, 0), $event('safecam', 'qr', $first, 'e', 0, 3),
        $event('safecam', 'article', $first, 'f', 2, 21), $event('safecam', 'article', $later, 'a', 4, 28),
    ] as $snapshot) {
        check($send(json_encode($snapshot)) === 204, 'valid display/click/dwell snapshot accepted');
    }
    check(!deployMigrationApply($db)['pending'] && $countVisits() === 7, 'reapplying preserves the visit totals');
    $html = $readStats('?cardnews_date=2026-12-18');
    preg_match_all('~<td>([^<]*)</td>~u', $html, $cells);
    $rows = array_chunk(array_slice($cells[1], 0, 24), 6);
    check(array_map(static fn($row) => array_slice($row, 1), $rows) === [
        ['카드뉴스 QR', '3', '1', '2', '10.0초'], ['홈페이지 본문', '1', '0', '0', '—'],
        ['카드뉴스 QR', '1', '0', '1', '3.0초'], ['홈페이지 본문', '1', '2', '1', '21.0초'],
    ] && $rows[0][0] === $rows[1][0] && $rows[2][0] === $rows[3][0] && $rows[0][0] !== $rows[2][0], 'table splits apps and media and averages measured opens only');
    check(str_contains($html, 'value="2026-12-18" selected') && !str_contains($html, '28.0초'), 'requested issue only');
    $html = $readStats('?cardnews_date[]=2026-12-18');
    check(str_contains($html, 'value="2027-01-03" selected') && str_contains($html, '28.0초'), 'latest issue selected when filter is invalid');
    check(!str_contains($html, $sample['visit']), 'admin shows aggregates only');
    echo "PASS cardnews routes, migration, event validation, admin authorization and campaign totals\n";
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    unlink($fixture);
    $sql->exec("DROP DATABASE $name");
}
