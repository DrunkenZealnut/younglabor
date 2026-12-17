<?php

final class CardnewsStats
{
    public const MEDIA = ['qr' => '카드뉴스 QR', 'article' => '홈페이지 본문'];
    private const APPS = ['laborconsult', 'safecam'];
    private const MAX_CLICKS = 100;
    private const MAX_SECONDS = 1800;

    public static function attribution(string $app, array $query): ?array
    {
        $medium = $query['utm_medium'] ?? null;
        $campaign = $query['utm_campaign'] ?? null;
        if (($query['utm_source'] ?? null) !== 'cardnews' || !self::validGroup($app, $medium, $campaign)) {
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

    public static function isValidEvent(mixed $event): bool
    {
        return is_array($event) && count($event) === 6
            && self::validGroup($event['app'] ?? null, $event['medium'] ?? null, $event['campaign'] ?? null)
            && is_string($event['visit'] ?? null) && preg_match('/\A[0-9a-f]{32}\z/', $event['visit']) === 1
            && is_int($event['clicks'] ?? null) && $event['clicks'] >= 0 && $event['clicks'] <= self::MAX_CLICKS
            && is_int($event['seconds'] ?? null) && $event['seconds'] >= 0 && $event['seconds'] <= self::MAX_SECONDS;
    }

    private static function validGroup(mixed $app, mixed $medium, mixed $campaign): bool
    {
        return in_array($app, self::APPS, true) && is_string($medium) && isset(self::MEDIA[$medium])
            && self::campaignDate($campaign) !== null;
    }

    public static function record(PDO $db, array $event): void
    {
        // 한 페이지 열기의 누적값만 보관한다. 전송 순서가 바뀌거나 재전송되어도 중복 집계하지 않는다.
        $stmt = $db->prepare('INSERT INTO cardnews_app_visits
            (campaign_date, app, medium, visit_token, store_clicks, visible_seconds) VALUES (?, ?, ?, UNHEX(?), ?, ?)
            ON DUPLICATE KEY UPDATE store_clicks = GREATEST(store_clicks, ?), visible_seconds = GREATEST(visible_seconds, ?)');
        $stmt->execute([
            self::campaignDate($event['campaign']), $event['app'], $event['medium'], $event['visit'],
            $event['clicks'], $event['seconds'], $event['clicks'], $event['seconds'],
        ]);
    }

    public static function dates(PDO $db): array
    {
        return $db->query('SELECT DISTINCT campaign_date FROM cardnews_app_visits ORDER BY campaign_date DESC')->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function summary(PDO $db, string $date): array
    {
        $stmt = $db->prepare('SELECT app, medium, COUNT(*) AS page_opens, SUM(store_clicks) AS store_clicks,
                COUNT(NULLIF(visible_seconds, 0)) AS measured_opens, AVG(NULLIF(visible_seconds, 0)) AS average_seconds
            FROM cardnews_app_visits WHERE campaign_date = ? GROUP BY app, medium ORDER BY app, medium');
        $stmt->execute([$date]);
        return $stmt->fetchAll();
    }
}
