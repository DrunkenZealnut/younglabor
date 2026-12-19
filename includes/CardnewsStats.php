<?php

final class CardnewsStats
{
    public const MEDIA = ['qr' => '카드뉴스 QR', 'article' => '홈페이지 본문'];
    private const APPS = ['laborconsult', 'safecam'];
    private const CAMPAIGN_FIELDS = ['utm_source', 'utm_medium', 'utm_campaign'];
    private const MAX_CLICKS = 100;
    public const MAX_SECONDS = 1800;
    public const TICKETS_PER_MINUTE = 120;
    public const TICKETS_PER_SOURCE_MINUTE = 20;
    public const REPORTS_PER_TICKET = 32;
    public const TICKET_MINUTES = 35;
    private const SEOUL_TODAY = 'DATE(UTC_TIMESTAMP() + INTERVAL 9 HOUR)';
    private const PUBLIC_POST = "p.type = 'activity' AND p.status = 'published' AND p.content_date <= " . self::SEOUL_TODAY;
    private const PUBLIC_VISITS = " FROM cardnews_app_visits v JOIN content_posts p
        ON p.slug = CONCAT('youth-labor-daily-', DATE_FORMAT(v.campaign_date, '%Y%m%d')) AND " . self::PUBLIC_POST;

    public static function attribution(string $app, string $query, bool $allowOtherFields = true): ?array
    {
        [$values, $ordinary, , $ambiguous] = self::campaignQuery($query);
        $medium = $values['utm_medium'] ?? null;
        $campaign = $values['utm_campaign'] ?? null;
        if ($ambiguous || (!$allowOtherFields && $ordinary !== '') || ($values['utm_source'] ?? null) !== 'cardnews'
            || !self::validGroup($app, $medium, $campaign)) {
            return null;
        }
        return ['app' => $app, 'medium' => $medium, 'campaign' => $campaign];
    }

    public static function campaignDate(mixed $campaign): ?string
    {
        if (!is_string($campaign) || !preg_match('/\Ayouth_labor_daily_([0-9]{4})([0-9]{2})([0-9]{2})\z/', $campaign, $parts)) {
            return null;
        }
        [, $year, $month, $day] = $parts;
        $date = "$year-$month-$day";
        return $date >= '2026-12-18' && checkdate((int)$month, (int)$day, (int)$year) ? $date : null;
    }

    public static function campaignForPost(string $slug): ?string
    {
        $campaign = str_replace('-', '_', $slug);
        return str_starts_with($slug, 'youth-labor-daily-') && self::campaignDate($campaign) !== null ? $campaign : null;
    }

    public static function withoutCampaignQuery(string $url): string
    {
        [$address, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        [$path, $query] = array_pad(explode('?', $address, 2), 2, null);
        if ($query === null) return $url;

        [, $clean, $hasCampaign] = self::campaignQuery($query);
        if (!$hasCampaign) return $url;
        return $path . ($clean === '' ? '' : '?' . $clean) . ($fragment === null ? '' : '#' . $fragment);
    }

    private static function campaignQuery(string $query): array
    {
        $values = [];
        $ordinary = '';
        $hasCampaign = false;
        $ambiguous = false;
        $fields = preg_split('/([&;])/', $query, -1, PREG_SPLIT_DELIM_CAPTURE);
        for ($index = 0; $index < count($fields); $index += 2) {
            $field = $fields[$index];
            [$key, $value] = array_map('urldecode', array_pad(explode('=', $field, 2), 2, ''));
            // PHP가 같은 쿼리 이름으로 해석할 수 있는 표기는 로그에서도 제거하되, 발급에는 쓰지 않는다.
            $name = strtr(explode('[', ltrim($key, ' '), 2)[0], ' .', '__');
            if (!in_array($name, self::CAMPAIGN_FIELDS, true)) {
                $ordinary .= ($fields[$index - 1] ?? '') . $field;
                continue;
            }
            $hasCampaign = $hasCampaign || ($name === 'utm_source' && $value === 'cardnews')
                || ($name === 'utm_campaign' && str_starts_with($value, 'youth_labor_daily_'));
            $ambiguous = $ambiguous || $name !== $key || isset($values[$name]);
            $values[$name] = $value;
        }
        return [$values, ltrim($ordinary, '&;'), $hasCampaign, $ambiguous];
    }

    public static function isValidEvent(mixed $event): bool
    {
        return is_array($event) && count($event) === 3
            && is_string($event['ticket'] ?? null) && preg_match('/\A[0-9a-f]{64}\z/', $event['ticket']) === 1
            && is_int($event['clicks'] ?? null) && $event['clicks'] >= 0 && $event['clicks'] <= self::MAX_CLICKS
            && is_int($event['seconds'] ?? null) && $event['seconds'] >= 0 && $event['seconds'] <= self::MAX_SECONDS;
    }

    private static function validGroup(mixed $app, mixed $medium, mixed $campaign): bool
    {
        return in_array($app, self::APPS, true) && is_string($medium) && isset(self::MEDIA[$medium])
            && self::campaignDate($campaign) !== null;
    }

    private static function isPublished(PDO $db, string $date): bool
    {
        $stmt = $db->prepare('SELECT 1 FROM content_posts p WHERE p.slug = ? AND ' . self::PUBLIC_POST
            . ' AND ? <= ' . self::SEOUL_TODAY);
        $stmt->execute(['youth-labor-daily-' . str_replace('-', '', $date), $date]);
        return (bool)$stmt->fetchColumn();
    }

    private static function sourceNetwork(string $remoteAddress): ?string
    {
        if (!filter_var($remoteAddress, FILTER_VALIDATE_IP)) return null;
        $packed = inet_pton($remoteAddress);
        if ($packed === false) return null;
        if (strlen($packed) === 4) return $packed;
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) return substr($packed, 12);
        return substr($packed, 0, 8);
    }

    public static function issue(PDO $db, array $attribution, string $remoteAddress): ?string
    {
        $date = self::campaignDate($attribution['campaign']);
        $source = self::sourceNetwork($remoteAddress);
        if ($date === null || $source === null || !self::isPublished($db, $date)) return null;

        // 발급 한도를 확인하고 자리를 잡는 동안만 사이트 공통 잠금을 사용한다.
        if ((int)$db->query("SELECT GET_LOCK('younglabor_cardnews_ticket', 1)")->fetchColumn() !== 1) return null;
        try {
            $db->exec('DELETE FROM cardnews_app_tickets WHERE issued_at < UTC_TIMESTAMP() - INTERVAL ' . self::TICKET_MINUTES . ' MINUTE');
            $recent = $db->query('SELECT COUNT(*) FROM cardnews_app_tickets WHERE issued_at >= UTC_TIMESTAMP() - INTERVAL 1 MINUTE')->fetchColumn();
            if ((int)$recent >= self::TICKETS_PER_MINUTE) return null;

            // 한 UTC 분의 집계만 보관한다. 발급 기록에는 요청원 키를 넣지 않는다.
            $minute = $db->query("SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:%i:00')")->fetchColumn();
            $stmt = $db->prepare('SELECT salt, source_counts FROM cardnews_app_issue_window WHERE id = 1 AND minute_start = ?');
            $stmt->execute([$minute]);
            $window = $stmt->fetch();
            $salt = $window ? $window['salt'] : random_bytes(32);
            $counts = $window ? json_decode($window['source_counts'], true, 4, JSON_THROW_ON_ERROR) : [];
            $sourceKey = hash_hmac('sha256', $source, $salt);
            $used = $counts[$sourceKey] ?? 0;
            if ($used >= self::TICKETS_PER_SOURCE_MINUTE) return null;

            $counts[$sourceKey] = $used + 1;
            $encoded = json_encode($counts, JSON_THROW_ON_ERROR);
            $ticket = bin2hex(random_bytes(32));
            $db->beginTransaction();
            $stmt = $db->prepare('INSERT INTO cardnews_app_issue_window (id, minute_start, salt, source_counts) VALUES (1, ?, UNHEX(?), ?)
                ON DUPLICATE KEY UPDATE minute_start = ?, salt = UNHEX(?), source_counts = ?');
            $saltHex = bin2hex($salt);
            $stmt->execute([$minute, $saltHex, $encoded, $minute, $saltHex, $encoded]);
            $stmt = $db->prepare('INSERT INTO cardnews_app_tickets (ticket_hash, campaign_date, app, medium, issued_at)
                VALUES (UNHEX(?), ?, ?, ?, UTC_TIMESTAMP())');
            $stmt->execute([hash('sha256', $ticket), $date, $attribution['app'], $attribution['medium']]);
            $db->commit();
            return $ticket;
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            $db->query("SELECT RELEASE_LOCK('younglabor_cardnews_ticket')")->fetchColumn();
        }
    }

    public static function record(PDO $db, array $event): int
    {
        $hash = hash('sha256', $event['ticket']);
        $db->beginTransaction();
        try {
            // 티켓에 기록된 페이지의 회차·앱·유입만 쓴다. 같은 티켓의 동시 요청은 행 잠금으로 순서대로 처리한다.
            $stmt = $db->prepare('SELECT campaign_date, app, medium, reports, TIMESTAMPDIFF(SECOND, issued_at, UTC_TIMESTAMP()) AS age
                FROM cardnews_app_tickets WHERE ticket_hash = UNHEX(?) AND issued_at >= UTC_TIMESTAMP() - INTERVAL '
                . self::TICKET_MINUTES . ' MINUTE FOR UPDATE');
            $stmt->execute([$hash]);
            $visit = $stmt->fetch();
            if (!$visit || !self::isPublished($db, $visit['campaign_date'])) return 403;
            if ((int)$visit['reports'] >= self::REPORTS_PER_TICKET) return 429;
            if ($event['seconds'] > (int)$visit['age']) return 400;

            $db->prepare('UPDATE cardnews_app_tickets SET reports = reports + 1 WHERE ticket_hash = UNHEX(?)')->execute([$hash]);
            $stmt = $db->prepare('INSERT INTO cardnews_app_visits
                (campaign_date, app, medium, visit_token, store_clicks, visible_seconds) VALUES (?, ?, ?, UNHEX(?), ?, ?)
                ON DUPLICATE KEY UPDATE store_clicks = GREATEST(store_clicks, ?), visible_seconds = GREATEST(visible_seconds, ?)');
            $stmt->execute([
                $visit['campaign_date'], $visit['app'], $visit['medium'], substr($hash, 0, 32),
                $event['clicks'], $event['seconds'], $event['clicks'], $event['seconds'],
            ]);
            $db->commit();
            return 204;
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }

    public static function dates(PDO $db): array
    {
        return $db->query('SELECT DISTINCT v.campaign_date' . self::PUBLIC_VISITS
            . ' WHERE v.campaign_date <= ' . self::SEOUL_TODAY . ' ORDER BY v.campaign_date DESC')->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function summary(PDO $db, string $date): array
    {
        $stmt = $db->prepare('SELECT app, medium, COUNT(*) AS page_opens, SUM(store_clicks) AS store_clicks,
                COUNT(NULLIF(visible_seconds, 0)) AS measured_opens, AVG(NULLIF(visible_seconds, 0)) AS average_seconds
            ' . self::PUBLIC_VISITS . ' WHERE v.campaign_date = ? AND v.campaign_date <= ' . self::SEOUL_TODAY
            . ' GROUP BY app, medium ORDER BY app, medium');
        $stmt->execute([$date]);
        return $stmt->fetchAll();
    }
}
