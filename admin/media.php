<?php
/** 관리자 미리보기: 초안 글의 표지·카드뉴스 이미지를 로그인한 관리자에게만 보낸다 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/ContentRepository.php';
require_once __DIR__ . '/../includes/ContentStorage.php';
require_once __DIR__ . '/../includes/FileResponder.php';

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    if ($id === false || $id === null) throw new RuntimeException('not found');
    $file = (new ContentRepository(Database::getInstance()->getConnection()))->findImageFileForAdmin((int)$id);
    if ($file === null) throw new RuntimeException('not found');
    $storage = new ContentStorage(contentStoragePath());
    $path = $storage->pathFor((string)$file['storage_name']);
    $isVariant = false;
    if ((int)($_GET['w'] ?? 0) === 480 && (int)$file['width'] > 480) {
        $variant = $storage->ensureVariant((string)$file['storage_name'], 480);
        if ($variant !== null && is_file($variant)) {
            $path = $variant;
            $isVariant = true;
        }
    }
    if ($path === null || !is_file($path)) throw new RuntimeException('not found');
    streamContentFile($file, $path, false, $isVariant, true);
} catch (Throwable $error) {
    http_response_code(404);
}
