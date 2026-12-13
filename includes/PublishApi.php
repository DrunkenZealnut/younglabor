<?php
/**
 * 카드뉴스 게시 API(api/publish.php)의 서명·재전송 방지 규칙.
 * 서명 = HMAC-SHA256(PUBLISH_SECRET, publishCanonicalString(...)), 헤더 X-Publish-Signature: sha256=<hex>
 * 호출 예시: tools/publish-cardnews.py
 */

const PUBLISH_MAX_AGE = 300;                 // 요청 시각 허용 시차 (초)
const PUBLISH_MAX_REQUEST_BYTES = 40 * 1024 * 1024;
const PUBLISH_MAX_META_BYTES = 64 * 1024;
const PUBLISH_MAX_BODY_CHARS = 20000;
const PUBLISH_MIN_SECRET_LENGTH = 32;

/**
 * 서명 대상 문자열. meta(JSON 원문)와 카드 파일 내용의 SHA-256을 순서대로 묶는다.
 * 파일 순서가 바뀌거나 한 장이라도 바뀌면 서명이 달라진다.
 */
function publishCanonicalString(string $timestamp, string $nonce, string $metaSha256, array $cardSha256s): string
{
    return implode("\n", array_merge(['YL-PUBLISH-V1', $timestamp, $nonce, $metaSha256], $cardSha256s));
}

function publishSignature(string $secret, string $canonical): string
{
    return 'sha256=' . hash_hmac('sha256', $canonical, $secret);
}

function publishSignatureValid(string $secret, string $canonical, string $given): bool
{
    return $secret !== '' && hash_equals(publishSignature($secret, $canonical), $given);
}

function publishTimestampFresh(string $timestamp, int $now): bool
{
    return preg_match('/^\d{9,11}$/D', $timestamp) === 1 && abs($now - (int)$timestamp) <= PUBLISH_MAX_AGE;
}

function publishNonceValid(string $nonce): bool
{
    return preg_match('/^[a-f0-9]{32,64}$/D', $nonce) === 1;
}

/**
 * 같은 nonce를 두 번 쓰지 못하게 기록한다. 이미 쓴 nonce면 false.
 * 허용 시차보다 오래된 기록은 지운다(그보다 오래된 요청은 시각 검사에서 이미 막힌다).
 */
function publishRecordNonce(PDO $pdo, string $nonce): bool
{
    $pdo->prepare('DELETE FROM publish_nonces WHERE created_at < (NOW() - INTERVAL 1 DAY)')->execute();
    try {
        $pdo->prepare('INSERT INTO publish_nonces (nonce) VALUES (?)')->execute([$nonce]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            return false;
        }
        throw $error;
    }
    return true;
}

/**
 * meta JSON을 글 입력으로 바꾼다. 실패하면 null.
 * 필수: title, summary, body / 선택: content_date(YYYY-MM-DD), slug, alts(카드별 대체 텍스트 배열)
 */
function publishParseMeta(string $json, int $cardCount, string $today): ?array
{
    if ($json === '' || strlen($json) > PUBLISH_MAX_META_BYTES) return null;
    $meta = json_decode($json, true);
    if (!is_array($meta)) return null;
    foreach (['title', 'summary', 'body'] as $field) {
        if (!isset($meta[$field]) || !is_string($meta[$field])) return null;
    }
    if (mb_strlen($meta['body'], 'UTF-8') > PUBLISH_MAX_BODY_CHARS) return null;
    $date = $meta['content_date'] ?? $today;
    $slug = $meta['slug'] ?? '';
    $alts = $meta['alts'] ?? [];
    if (!is_string($date) || !is_string($slug) || !is_array($alts) || array_values($alts) !== $alts) return null;
    $title = trim($meta['title']);
    if ($slug === '') {
        $slug = 'cardnews-' . str_replace('-', '', $date) . '-' . bin2hex(random_bytes(3));
    }
    $cards = [];
    for ($i = 0; $i < $cardCount; $i++) {
        $alt = $alts[$i] ?? '';
        if (!is_string($alt)) return null;
        $alt = trim($alt);
        $cards[] = $alt !== '' ? $alt : mb_substr($title, 0, 230, 'UTF-8') . ' 카드뉴스 ' . ($i + 1) . '/' . $cardCount;
    }
    return [
        'input' => ['title' => $title, 'summary' => $meta['summary'], 'body' => $meta['body'], 'content_date' => $date, 'slug' => $slug],
        'alts' => $cards,
    ];
}

/** $_FILES['cards'] (cards[] 여러 장)를 한 장씩 배열로 펼친다 */
function publishNormalizeUploads($files): array
{
    if (!is_array($files) || !isset($files['tmp_name'])) return [];
    if (!is_array($files['tmp_name'])) {
        return [$files];
    }
    $list = [];
    foreach (array_keys($files['tmp_name']) as $key) {
        if (!is_int($key)) return [];
        $list[] = [
            'name' => $files['name'][$key] ?? '',
            'type' => $files['type'][$key] ?? '',
            'tmp_name' => $files['tmp_name'][$key] ?? '',
            'error' => $files['error'][$key] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$key] ?? 0,
        ];
    }
    return $list;
}
