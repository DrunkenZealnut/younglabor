<?php

header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

if (($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/json') {
    http_response_code(415);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/CardnewsStats.php';

// 외부 페이지에서 보내는 브라우저 요청은 받지 않는다. 이 경로에는 통계 조회 기능이 없다.
preg_match('~\Ahttps?://[^/]+~', url(), $origin);
if (!isset($origin[0]) || ($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin[0]
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    http_response_code(403);
    exit;
}

$body = file_get_contents('php://input', false, null, 0, 513);
if ($body === false || strlen($body) > 512) {
    http_response_code(413);
    exit;
}

$event = json_decode($body, true, 4);
if (!CardnewsStats::isValidEvent($event)) {
    http_response_code(400);
    exit;
}

try {
    CardnewsStats::record(Database::getInstance()->getConnection(), $event);
    http_response_code(204);
} catch (PDOException $e) {
    if ($e->getCode() !== '42S02') {
        error_log('Cardnews event database error: ' . $e->getCode());
    }
    http_response_code(503);
}
