<?php
/**
 * 카드뉴스 초안 게시 API (활동 소식, 항상 draft로 저장 — 공개는 관리자 화면에서 사람이 한다)
 *
 * POST multipart/form-data
 *   meta     JSON 문자열 {title, summary, body, content_date?, slug?, alts?: [카드별 대체 텍스트]}
 *   cards[]  카드 이미지 (PNG·JPEG·WebP, 장당 5 MiB·2천만 화소, 최대 10장, 보낸 순서 = 표시 순서)
 * 헤더
 *   X-Publish-Timestamp  유닉스 초 (서버 시각과 5분 이내)
 *   X-Publish-Nonce      요청마다 새 16진수 32~64자 (재사용 거부)
 *   X-Publish-Signature  sha256=HMAC-SHA256(PUBLISH_SECRET, publishCanonicalString(...))
 * 서명 규칙은 includes/PublishApi.php, 호출 예시는 tools/publish-cardnews.py.
 * 실패 응답에는 내부 정보(경로·예외 메시지·DB 오류)를 담지 않는다.
 */

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function publishRespond(bool $success, string $message, int $code, array $data = []): void
{
    http_response_code($code);
    $body = ['success' => $success, 'message' => $message];
    if ($data !== []) $body['data'] = $data;
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    publishRespond(false, 'POST 요청만 허용됩니다.', 405);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/PublishApi.php';
require_once __DIR__ . '/../includes/ContentRepository.php';
require_once __DIR__ . '/../includes/ContentValidation.php';
require_once __DIR__ . '/../includes/ContentStorage.php';
require_once __DIR__ . '/../includes/ContentManager.php';

$secret = (string)env('PUBLISH_SECRET', '');
if (strlen($secret) < PUBLISH_MIN_SECRET_LENGTH) {
    // 비밀이 없거나 짧으면 API 자체를 끈다
    publishRespond(false, '게시 API를 사용할 수 없습니다.', 503);
}

$length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($length > PUBLISH_MAX_REQUEST_BYTES) {
    publishRespond(false, '요청이 너무 큽니다.', 413);
}
if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') !== 0) {
    publishRespond(false, '요청 형식을 확인해 주세요.', 415);
}
// post_max_size를 넘으면 PHP가 본문을 통째로 버린다
if ($length > 0 && $_POST === [] && $_FILES === []) {
    publishRespond(false, '요청이 너무 크거나 비어 있습니다.', 413);
}

$timestamp = (string)($_SERVER['HTTP_X_PUBLISH_TIMESTAMP'] ?? '');
$nonce = (string)($_SERVER['HTTP_X_PUBLISH_NONCE'] ?? '');
$signature = (string)($_SERVER['HTTP_X_PUBLISH_SIGNATURE'] ?? '');
$meta = $_POST['meta'] ?? null;
$uploads = publishNormalizeUploads($_FILES['cards'] ?? null);
$unauthorized = '요청을 인증하지 못했습니다.';

if (!is_string($meta) || !publishNonceValid($nonce) || !publishTimestampFresh($timestamp, time())) {
    publishRespond(false, $unauthorized, 401);
}
if ($uploads === [] || count($uploads) > ContentRepository::GALLERY_MAX || count($_FILES) !== 1) {
    publishRespond(false, '카드 이미지는 1장 이상 ' . ContentRepository::GALLERY_MAX . '장 이하로 보내 주세요.', 400);
}

$cardHashes = [];
foreach ($uploads as $upload) {
    $tmp = (string)$upload['tmp_name'];
    if ((int)$upload['error'] !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
        publishRespond(false, '카드 이미지를 받지 못했습니다. 크기와 장수를 확인해 주세요.', 400);
    }
    $cardHashes[] = hash_file('sha256', $tmp);
}

if (!publishSignatureValid($secret, publishCanonicalString($timestamp, $nonce, hash('sha256', $meta), $cardHashes), $signature)) {
    publishRespond(false, $unauthorized, 401);
}

try {
    $pdo = Database::getInstance()->getConnection();
    if (!publishRecordNonce($pdo, $nonce)) {
        publishRespond(false, $unauthorized, 401);
    }
} catch (Throwable $error) {
    error_log('Publish API: nonce storage failed (' . get_class($error) . ')');
    publishRespond(false, '지금은 처리할 수 없습니다. 잠시 후 다시 시도해 주세요.', 503);
}

$parsed = publishParseMeta($meta, count($uploads), date('Y-m-d'));
if ($parsed === null) {
    publishRespond(false, '글 정보(meta)를 확인해 주세요. 제목·요약·본문이 필요합니다.', 400);
}

$cards = [];
foreach ($uploads as $index => $upload) {
    $cards[] = ['upload' => $upload, 'alt' => $parsed['alts'][$index]];
}

try {
    $repository = new ContentRepository($pdo);
    $configuredAuthor = filter_var(env('PUBLISH_AUTHOR_ID', ''), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $authorId = $configuredAuthor ?: (int)$pdo->query('SELECT MIN(id) FROM admin_user')->fetchColumn();
    $storage = new ContentStorage(contentStoragePath());
    $storage->sweepStaging(3600);
    $manager = new ContentManager($pdo, $repository, $storage);
    $id = $manager->createGalleryDraft($parsed['input'] + ['author_id' => $authorId], $cards);
} catch (ContentValidationException $error) {
    publishRespond(false, '글 정보를 확인해 주세요.', 422, ['fields' => array_values(array_unique(array_values($error->errors())))]);
} catch (ContentSlugConflictException $error) {
    publishRespond(false, '같은 주소 이름(slug)의 글이 이미 있습니다.', 409);
} catch (ContentUploadException $error) {
    publishRespond(false, '카드 이미지를 확인해 주세요. PNG·JPEG·WebP, 장당 5 MiB, 가로·세로 6000px·2천만 화소 이하만 받습니다.', 400);
} catch (Throwable $error) {
    error_log('Publish API: draft save failed (' . get_class($error) . ')');
    publishRespond(false, '지금은 처리할 수 없습니다. 잠시 후 다시 시도해 주세요.', 500);
}

$post = $repository->findAdminById($id);
publishRespond(true, '초안을 만들었습니다. 관리자 화면에서 확인한 뒤 공개해 주세요.', 201, [
    'id' => $id,
    'status' => 'draft',
    'slug' => (string)($post['slug'] ?? ''),
    'cards' => count($cards),
    'edit_url' => url('admin/content-edit.php?id=' . $id),
]);
