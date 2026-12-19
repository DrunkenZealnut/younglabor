<?php
// 전용 테스트 DB·로컬 HTTP 서버에서 공개 경로 → 수집 → 관리자 화면을 검증한다.
require __DIR__ . '/../support/renewal.php';
require __DIR__ . '/../../includes/DeployMigration.php';
require __DIR__ . '/../../includes/CardnewsStats.php';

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
    $db->exec('DROP TABLE cardnews_app_tickets');
    $db->exec('DROP TABLE cardnews_app_issue_window');
    check(deployMigrationStatus($db)['pending'], 'missing cardnews tables are pending even when the migration markers exist');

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
    $laterDay = new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Seoul'));
    $later = 'youth_labor_daily_' . $laterDay->format('Ymd');
    $laterDate = $laterDay->format('Y-m-d');
    $postSlug = 'youth-labor-daily-20261218';
    $endpoint = "$base/api/cardnews-event.php";
    $event = static fn(string $ticket, int $clicks, int $seconds): array => compact('ticket', 'clicks', 'seconds');
    $send = static fn(string $body, ?array $headers = null): int => cardnewsRequest($endpoint, [
        CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers ?? ['Content-Type: application/json', "Origin: $origin"],
    ])[0];
    $intro = static fn(string $app, string $medium, string $campaign): string =>
        "/services/$app?utm_source=cardnews&utm_medium=$medium&utm_campaign=$campaign";
    $articleBody = "[기초 노동상담](https://younglabor.kr" . $intro('laborconsult', 'article', $first)
        . ")\n[SafeCam](https://younglabor.kr" . $intro('safecam', 'article', $first)
        . ")\n[기본 안내](https://younglabor.kr" . $intro('safecam', 'article', $first) . '&view=mobile)';
    $post = $db->prepare("INSERT INTO content_posts (type,title,slug,content_date,status,body,author_id)
        VALUES ('activity','카드뉴스',?,?,'published',?,1)");
    $post->execute([$postSlug, '2026-12-18', $articleBody]);
    $post->execute(['youth-labor-daily-' . $laterDay->format('Ymd'), $laterDate, '미래 발행 자료']);
    $issueState = $db->prepare('UPDATE content_posts SET status = ? WHERE slug = ?');
    [$status, $body] = cardnewsRequest($base . $intro('laborconsult', 'qr', $first));
    check($status === 200 && !str_contains($body, 'data-ticket') && str_contains($body, 'https://apps.apple.com/'), 'QR works before ticket migration');
    check($send(json_encode($event(str_repeat('a', 64), 0, 0))) === 503, 'missing migration fails only collection');

    check(!deployMigrationApply($db)['pending'], 'migration restores both collection tables');
    check(str_contains($readStats(), '아직 집계된 카드뉴스 앱 방문이 없습니다'), 'empty state');
    [$status, $body] = cardnewsRequest("$base/board/$postSlug");
    check($status === 200 && !str_contains($body, '[SafeCam]('), 'actual board route renders the article links');
    check(str_contains($body, 'href="' . $base . '/services/safecam">기본 안내</a>'), 'article with extra fields keeps the base link');
    foreach (['laborconsult', 'safecam'] as $app) {
        check(str_contains($body, 'href="' . htmlspecialchars($base . $intro($app, 'article', $first), ENT_QUOTES) . '"'), 'article link includes the issue and channel');
    }

    $getTicket = static function (string $app, string $medium) use ($base, $first, $intro): string {
        [$status, $body] = cardnewsRequest($base . $intro($app, $medium, $first) . '&slug=laborgame');
        check($status === 200 && str_contains($body, 'data-cardnews-store') && str_contains($body, 'https://apps.apple.com/'), 'eligible QR/article page keeps its store link');
        check(preg_match('/data-ticket="([0-9a-f]{64})"/', $body, $match) === 1, 'server issues a ticket for eligible page load');
        return $match[1];
    };
    $firstQr = $getTicket('laborconsult', 'qr');
    $firstArticle = $getTicket('laborconsult', 'article');
    $safeQr = $getTicket('safecam', 'qr');
    $safeArticle = $getTicket('safecam', 'article');
    check(count(array_unique([$firstQr, $firstArticle, $safeQr, $safeArticle])) === 4, 'each page load has a separate ticket');

    foreach (['/services/safecam', '/services/safecam?utm_source=cardnews&utm_medium[]=qr&utm_campaign=' . $first, $intro('safecam', 'qr', $later)] as $path) {
        [$status, $body] = cardnewsRequest($base . $path);
        check($status === 200 && !str_contains($body, 'data-cardnews-store') && str_contains($body, 'https://apps.apple.com/'), 'direct and invalid links still render');
    }
    $issueState->execute(['draft', $postSlug]);
    [$status, $body] = cardnewsRequest($base . $intro('safecam', 'qr', $first));
    check($status === 200 && !str_contains($body, 'data-ticket'), 'draft issue does not receive tickets');
    check($send(json_encode($event($firstQr, 0, 0))) === 403, 'ticket stops being accepted after issue is unpublished');
    $issueState->execute(['published', $postSlug]);

    $sample = $event($firstQr, 1, 8);
    check(cardnewsRequest($endpoint)[0] === 405, 'event endpoint does not expose statistics');
    check($send('{}', ['Content-Type: text/plain', "Origin: $origin"]) === 415, 'wrong content type rejected');
    check($send(json_encode($sample), ['Content-Type: application/json', 'Origin: https://invalid.example']) === 403, 'off-site browser request rejected');
    check($send(str_repeat('x', 513)) === 413, 'oversized body rejected');
    check($send('{') === 400, 'invalid JSON rejected');
    check($send(json_encode(array_replace($sample, ['seconds' => -1]))) === 400, 'malformed event rejected');
    check($send(json_encode($event(str_repeat('a', 64), 0, 0))) === 403, 'only issued tickets are accepted');
    check($send(json_encode($sample + ['app' => 'safecam'])) === 400, 'only the server-bound app and channel can be used');
    check($send(json_encode($event($firstQr, 0, 1800))) === 400, 'cannot report more visible time than page age');
    $countVisits = static fn(): int => (int)$db->query('SELECT COUNT(*) FROM cardnews_app_visits')->fetchColumn();
    check($countVisits() === 0, 'invalid requests write no rows');

    $qrTwo = $getTicket('laborconsult', 'qr');
    $qrThree = $getTicket('laborconsult', 'qr');
    $db->exec('UPDATE cardnews_app_tickets SET issued_at = UTC_TIMESTAMP() - INTERVAL 30 SECOND');
    foreach ([
        $sample, $sample, $event($firstQr, 0, 0), $event($qrTwo, 0, 12), $event($qrThree, 0, 0),
        $event($firstArticle, 0, 0), $event($safeQr, 0, 3), $event($safeArticle, 2, 21),
    ] as $snapshot) {
        check($send(json_encode($snapshot)) === 204, 'valid display/click/dwell snapshot accepted');
    }
    $ticketFixture = $db->prepare('UPDATE cardnews_app_tickets SET issued_at = UTC_TIMESTAMP() - INTERVAL 36 MINUTE WHERE ticket_hash = UNHEX(?)');
    $ticketFixture->execute([hash('sha256', $safeQr)]);
    check($send(json_encode($event($safeQr, 1, 4))) === 403, 'expired ticket is rejected');
    $reportFixture = $db->prepare('UPDATE cardnews_app_tickets SET reports = ? WHERE ticket_hash = UNHEX(?)');
    $reportFixture->execute([CardnewsStats::REPORTS_PER_TICKET, hash('sha256', $safeArticle)]);
    check($send(json_encode($event($safeArticle, 3, 22))) === 429, 'spent report budget is rejected');
    $group = $db->prepare("INSERT INTO cardnews_app_tickets(ticket_hash,campaign_date,app,medium,issued_at)
        VALUES (UNHEX(?),'2026-12-18','laborconsult','qr',UTC_TIMESTAMP())");
    for ($i = 0; $i < CardnewsStats::TICKETS_PER_MINUTE; $i++) $group->execute([bin2hex(random_bytes(32))]);
    [$status, $body] = cardnewsRequest($base . $intro('safecam', 'qr', $first));
    check($status === 200 && !str_contains($body, 'data-ticket') && str_contains($body, 'https://apps.apple.com/'), 'issuance cap keeps QR and store link usable');
    check((int)$db->query('SELECT COUNT(*) FROM cardnews_app_tickets WHERE issued_at < UTC_TIMESTAMP() - INTERVAL 35 MINUTE')->fetchColumn() === 0, 'issuance cleans expired tickets');

    check(!deployMigrationApply($db)['pending'] && $countVisits() === 6, 'reapplying preserves the visit totals');
    $db->prepare("INSERT INTO cardnews_app_visits VALUES (?, 'safecam', 'article', UNHEX(REPEAT('11',16)), 4, 28)")->execute([$laterDate]);
    $html = $readStats('?cardnews_date=2026-12-18');
    preg_match_all('~<td>([^<]*)</td>~u', $html, $cells);
    $rows = array_chunk(array_slice($cells[1], 0, 24), 6);
    check(array_map(static fn($row) => array_slice($row, 1), $rows) === [
        ['카드뉴스 QR', '3', '1', '2', '10.0초'], ['홈페이지 본문', '1', '0', '0', '—'],
        ['카드뉴스 QR', '1', '0', '1', '3.0초'], ['홈페이지 본문', '1', '2', '1', '21.0초'],
    ] && $rows[0][0] === $rows[1][0] && $rows[2][0] === $rows[3][0] && $rows[0][0] !== $rows[2][0], 'table splits apps and media and averages measured opens only');
    check(str_contains($html, 'value="2026-12-18" selected') && !str_contains($html, '28.0초'), 'requested issue only');
    $html = $readStats('?cardnews_date[]=2026-12-18');
    check(str_contains($html, 'value="2026-12-18" selected') && !str_contains($html, $laterDate), 'future issue cannot become the default');
    check(!str_contains($html, $firstQr), 'admin shows aggregates only');
    $issueState->execute(['draft', $postSlug]);
    check(str_contains($readStats(), '아직 집계된 카드뉴스 앱 방문이 없습니다'), 'unpublished campaigns are hidden even with historical rows');
    $db->exec('SET timestamp = ' . $laterDay->setTime(12, 0)->getTimestamp());
    check(CardnewsStats::dates($db) === [$laterDate], 'later campaign becomes eligible after its real publication date');
    check((int)CardnewsStats::summary($db, $laterDate)[0]['store_clicks'] === 4, 'eligible later issue uses its own totals');
    $db->exec('SET timestamp = DEFAULT');

    cardnewsRequest($base . $intro('safecam', 'qr', $first) . '&sample=page', [
        CURLOPT_REFERER => $base . $intro('laborconsult', 'article', $first) . '&sample=referrer',
    ]);
    $row = $db->query("SELECT page_url, referrer FROM younglabor_visitor_log WHERE page_url LIKE '%sample=page%' ORDER BY id DESC LIMIT 1")->fetch();
    check(str_starts_with($row['page_url'], '/younglabor/services/safecam?sample=page [')
        && $row['referrer'] === "$base/services/laborconsult?sample=referrer", 'ordinary visitor log retains page and referrer without cardnews attribution');
    cardnewsRequest("$base/services/safecam?utm_source=ordinary&utm_campaign=ordinary");
    check((int)$db->query("SELECT COUNT(*) FROM younglabor_visitor_log WHERE page_url LIKE '%utm_campaign=ordinary%'")->fetchColumn() === 1, 'unrelated visitor attribution is preserved');

    $issueState->execute(['published', $postSlug]);
    $db->exec('UPDATE cardnews_app_tickets SET issued_at = UTC_TIMESTAMP() - INTERVAL 31 MINUTE');
    $long = $event($firstQr, 1, 1800);
    check($send(json_encode($long)) === 204 && $send(json_encode($long)) === 204, 'long visit checkpoint and its repeat fit within the ticket lifetime');
    $db->exec('UPDATE cardnews_app_tickets SET issued_at = UTC_TIMESTAMP() - INTERVAL 36 MINUTE');
    check($send(json_encode($long)) === 403, 'late final report does not replace the saved checkpoint');
    $summary = CardnewsStats::summary($db, '2026-12-18')[0];
    check((int)$summary['page_opens'] === 3 && (int)$summary['measured_opens'] === 2
        && (float)$summary['average_seconds'] === 906.0, 'dwell cap is retained once in the measured visit average');

    // 연결 원본과 분 경계는 이 PDO 세션의 고정 시각에서 검사한다.
    $minute = time() - time() % 60 + 10;
    $db->exec('SET timestamp = ' . $minute);
    $db->exec('DELETE FROM cardnews_app_issue_window');
    $sourceAttribution = ['campaign' => $first, 'app' => 'laborconsult', 'medium' => 'qr'];
    $issue = static fn(string $source): ?string => CardnewsStats::issue($db, $sourceAttribution, $source);
    check($issue('') === null && $issue('192.0.2.10') !== null, 'a valid connection address is required');
    $setUsed = $db->prepare('UPDATE cardnews_app_issue_window SET source_counts = ?');
    $fillBucket = static function (string $network) use ($db, $setUsed): void {
        $window = $db->query('SELECT salt, source_counts FROM cardnews_app_issue_window WHERE id = 1')->fetch();
        $counts = json_decode($window['source_counts'], true, 4, JSON_THROW_ON_ERROR);
        $counts[hash_hmac('sha256', $network, $window['salt'])] = CardnewsStats::TICKETS_PER_SOURCE_MINUTE;
        $setUsed->execute([json_encode($counts, JSON_THROW_ON_ERROR)]);
    };
    $fillBucket(inet_pton('192.0.2.10'));
    check($issue('192.0.2.10') === null && $issue('::ffff:192.0.2.10') === null && $issue('192.0.2.11') !== null,
        'one full IPv4 source does not prevent an unrelated source from issuing');
    check($issue('2001:db8:1::10') !== null, 'IPv6 can issue');
    $fillBucket(substr(inet_pton('2001:db8:1::10'), 0, 8));
    check($issue('2001:db8:1::11') === null && $issue('2001:db8:2::10') !== null, 'IPv6 addresses share only their /64 budget');
    $oldSalt = $db->query('SELECT salt FROM cardnews_app_issue_window WHERE id = 1')->fetchColumn();
    $db->exec('SET timestamp = ' . ($minute + 60));
    check($issue('192.0.2.10') !== null, 'a new minute restores the source budget');
    $newWindow = $db->query('SELECT salt, source_counts FROM cardnews_app_issue_window WHERE id = 1')->fetch();
    check($newWindow['salt'] !== $oldSalt && count(json_decode($newWindow['source_counts'], true)) === 1, 'a new minute replaces salt and counts');
    $db->exec('SET timestamp = DEFAULT');

    $path = '/services/safecam?utm_source=cardnews&utm_medium=qr&utm.campaign=' . $first . '&sample=alias';
    [$status, $html] = cardnewsRequest($base . $path, [CURLOPT_REFERER => $base . $path]);
    check($status === 200 && !str_contains($html, 'data-ticket'), 'ambiguous URL opens without collection');
    $logs = $db->query("SELECT page_url,referrer FROM younglabor_visitor_log WHERE page_url LIKE '%sample=alias%' ORDER BY id DESC LIMIT 1")->fetch();
    check(str_starts_with($logs['page_url'], '/younglabor/services/safecam?sample=alias [')
        && $logs['referrer'] === "$base/services/safecam?sample=alias", 'ambiguous attribution is removed from both logged URLs');
    echo "PASS cardnews links, ticket binding, both issuance limits, expiry checkpoint, published issues, visitor log and admin totals\n";
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    unlink($fixture);
    $sql->exec("DROP DATABASE $name");
}
