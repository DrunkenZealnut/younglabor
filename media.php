<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/ContentRepository.php';
require_once __DIR__ . '/includes/ContentStorage.php';
require_once __DIR__ . '/includes/FileResponder.php';

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
try {
    if ($id === false || $id === null) throw new RuntimeException('not found');
    $repository = new ContentRepository(Database::getInstance()->getConnection());
    // 표지와 카드뉴스 갤러리 이미지 (공개된 글의 것만)
    $file = $repository->findPublishedFile((int)$id, 'cover') ?? $repository->findPublishedFile((int)$id, 'gallery');
    if ($file === null) throw new RuntimeException('not found');
    $storage = new ContentStorage(contentStoragePath());
    $path = $storage->pathFor((string)$file['storage_name']);
    $isVariant = false;
    $variantWidth = filter_var($_GET['w'] ?? null, FILTER_VALIDATE_INT);
    if (in_array($variantWidth, [480, 960], true) && (int)$file['width'] > $variantWidth) {
        $variantPath = $storage->ensureVariant((string)$file['storage_name'], (int)$variantWidth);
        if ($variantPath !== null && is_file($variantPath)) {
            $path = $variantPath;
            $isVariant = true;
        }
    }
    if ($path === null || !is_file($path)) throw new RuntimeException('not found');
    streamContentFile($file, $path, false, $isVariant);
} catch (Throwable $error) {
    http_response_code(404);
}
