<?php
require_once __DIR__ . '/Privacy.php';
require_once __DIR__ . '/NewsletterService.php';
require_once __DIR__ . '/CardnewsStats.php';

/**
 * 페이지 방문 추적 클래스
 * younglabor_visitor_log 테이블에 기록
 */
class PageTracker {
    public static function isBrowserVisit(): bool {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        return !empty($ua) && !preg_match('/bot|crawl|spider|slurp|mediapartners|googlebot|bingbot|yandex/i', $ua);
    }

    public static function track(string $pageTitle = ''): void {
        if (!self::isBrowserVisit()) {
            return;
        }
        $ua = $_SERVER['HTTP_USER_AGENT'];

        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (strpos($uri, '/admin') !== false || strpos($uri, '/api/') !== false) {
            return;
        }

        // pageTitle이 있으면 URL에 추가 정보로 기록
        $pageUrl = CardnewsStats::withoutCampaignQuery($uri);
        if ($pageTitle !== '') {
            $pageUrl .= ' [' . $pageTitle . ']';
        }

        try {
            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                INSERT INTO younglabor_visitor_log (ip_address, user_agent, visit_date, page_url, referrer)
                VALUES (:ip, :ua, CURDATE(), :url, :ref)
            ");
            // IP 마스킹: IPv4 마지막 옥텟, IPv6 마지막 16비트를 제거한다.
            $ip = maskIpAddress($_SERVER['REMOTE_ADDR'] ?? '');

            $stmt->execute([
                ':ip' => $ip,
                ':ua' => substr($ua, 0, 500),
                ':url' => substr($pageUrl, 0, 500),
                ':ref' => substr(CardnewsStats::withoutCampaignQuery($_SERVER['HTTP_REFERER'] ?? ''), 0, 500),
            ]);
            // 확인하지 않은 소식 받기 기록은 새 신청이 없어도 3일이 지나면 지운다(별도 예약 작업이 없는 서버라 방문 때 함께 정리)
            NewsletterService::purgeExpired($db);
        } catch (\Throwable $e) {
            error_log('PageTracker error: ' . $e->getMessage());
        }
    }
}
