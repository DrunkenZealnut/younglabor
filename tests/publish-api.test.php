<?php
// Value: protects=게시 API의 서명·시각·nonce·meta 해석 규칙과 갤러리 스테이징(복제 포함)이 바뀌지 않음
// fails_when=서명 대상에 카드 해시·순서가 빠지거나, 오래된 시각·짧은 nonce를 받거나, 필수 meta 없이 통과하거나,
//        표지 복제가 원본과 같은 저장 이름을 쓰는 경우
// no_claim=HTTP·DB 경로는 tests/integration/publish-endpoint.test.php가 맡는다
require __DIR__ . '/support/renewal.php';
require __DIR__ . '/../includes/PublishApi.php';
require __DIR__ . '/../includes/ContentStorage.php';

$canonical = publishCanonicalString('1765584000', str_repeat('a', 64), hash('sha256', '{}'), ['h1', 'h2']);
check($canonical === "YL-PUBLISH-V1\n1765584000\n" . str_repeat('a', 64) . "\n" . hash('sha256', '{}') . "\nh1\nh2", 'canonical string layout');
$secret = str_repeat('k', 32);
$signature = publishSignature($secret, $canonical);
check(publishSignatureValid($secret, $canonical, $signature), 'own signature verifies');
check(!publishSignatureValid($secret, publishCanonicalString('1765584000', str_repeat('a', 64), hash('sha256', '{}'), ['h2', 'h1']), $signature), 'card order is signed');
check(!publishSignatureValid('', $canonical, publishSignature('', $canonical)), 'empty secret never verifies');

$now = 1765584000;
check(publishTimestampFresh((string)$now, $now) && publishTimestampFresh((string)($now - 300), $now), 'fresh within 5 minutes');
check(!publishTimestampFresh((string)($now - 301), $now) && !publishTimestampFresh((string)($now + 301), $now), 'old or future timestamps rejected');
check(!publishTimestampFresh('1765584000.5', $now) && !publishTimestampFresh('', $now), 'non-integer timestamps rejected');
check(publishNonceValid(str_repeat('f', 32)) && !publishNonceValid(str_repeat('f', 31)) && !publishNonceValid(str_repeat('G', 32)) && !publishNonceValid(str_repeat('a', 64) . "\n"), 'nonce format');

$parsed = publishParseMeta(json_encode(['title' => ' 제목 ', 'summary' => '요약', 'body' => '본문', 'alts' => ['첫 장']]), 3, '2026-12-13');
check($parsed['input']['title'] === '제목' && $parsed['input']['content_date'] === '2026-12-13', 'defaults date to today');
check(preg_match('/^cardnews-20261213-[a-f0-9]{6}$/', $parsed['input']['slug']) === 1, 'generates slug when missing');
check($parsed['alts'] === ['첫 장', '제목 카드뉴스 2/3', '제목 카드뉴스 3/3'], 'fills missing alt texts in order');
check(publishParseMeta(json_encode(['title' => '제목', 'summary' => '요약']), 1, '2026-12-13') === null, 'body required');
check(publishParseMeta(json_encode(['title' => '제목', 'summary' => '요약', 'body' => ['x']]), 1, '2026-12-13') === null, 'non-string body rejected');
check(publishParseMeta(json_encode(['title' => '제목', 'summary' => '요약', 'body' => str_repeat('가', PUBLISH_MAX_BODY_CHARS + 1)]), 1, '2026-12-13') === null, 'body length capped');
check(publishParseMeta('not json', 1, '2026-12-13') === null, 'invalid JSON rejected');

$uploads = publishNormalizeUploads(['name' => ['a.png', 'b.png'], 'type' => ['', ''], 'tmp_name' => ['/t/a', '/t/b'], 'error' => [0, 0], 'size' => [1, 2]]);
check(count($uploads) === 2 && $uploads[1]['tmp_name'] === '/t/b' && $uploads[1]['size'] === 2, 'cards[] flattened in order');
check(publishNormalizeUploads(['name' => ['x' => 'a'], 'type' => ['x' => ''], 'tmp_name' => ['x' => '/t/a'], 'error' => ['x' => 0], 'size' => ['x' => 1]]) === [], 'named keys rejected');

// 갤러리 스테이징: 1080x1350은 그대로, 첫 장 복제는 다른 저장 이름과 축소본을 갖는다
$root = sys_get_temp_dir() . '/younglabor-gallery-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
try {
    $source = "$root-card.png";
    $canvas = imagecreatetruecolor(1080, 1350);
    imagepng($canvas, $source);
    imagedestroy($canvas);
    $storage = new ContentStorage($root, static fn(string $from, string $to): bool => rename($from, $to));
    $card = $storage->stageGalleryImage(['error' => UPLOAD_ERR_OK, 'tmp_name' => $source, 'size' => filesize($source), 'name' => 'card.png'], '첫 장');
    check($card['purpose'] === 'gallery' && $card['width'] === 1080 && $card['height'] === 1350 && array_keys($card['variants']) === [480, 960], 'gallery staged as webp with variants');
    $cover = $storage->duplicateStaged($card, 'cover');
    check($cover['purpose'] === 'cover' && $cover['storage_name'] !== $card['storage_name'] && is_file($cover['staged_path']) && is_file($card['staged_path']), 'duplicate is independent');
    check($cover['variants'][480]['storage_name'] !== $card['variants'][480]['storage_name'] && is_file($cover['variants'][480]['staged_path']), 'variants duplicated');
    $stored = $storage->promote($cover);
    check(is_file($storage->pathFor($stored['storage_name'])) && is_file($storage->pathForVariant($stored['storage_name'], 480)), 'duplicate promotes with its variants');
    $storage->discard($card);
    check(!is_file($card['staged_path']), 'original discarded separately');
    // 갤러리 픽셀 상한(메모리 보호), 표지는 기존 한도 그대로
    $big = "$root-big.png";
    $canvas = imagecreatetruecolor(5000, 4100);
    imagepng($canvas, $big);
    imagedestroy($canvas);
    $rejected = false;
    try { $storage->stageGalleryImage(['error' => UPLOAD_ERR_OK, 'tmp_name' => $big, 'size' => filesize($big), 'name' => 'big.png'], '큰 카드'); } catch (ContentUploadException $e) { $rejected = true; }
    check($rejected && is_file($big), 'gallery image over 20MP rejected before decoding');
    @unlink($big);
    // 오래된 스테이징 파일 정리(잠금 파일·새 파일은 남김)
    $stale = $root . '/.staging/' . str_repeat('1', 64);
    $fresh = $root . '/.staging/' . str_repeat('2', 64);
    $lock = $root . '/.staging/old.lock';
    foreach ([$stale, $fresh, $lock] as $f) file_put_contents($f, 'x');
    touch($stale, time() - 7200);
    touch($lock, time() - 7200);
    check($storage->sweepStaging(3600) >= 1 && !is_file($stale) && is_file($fresh) && is_file($lock), 'sweep removes only old staged files');
} finally {
    exec('rm -rf ' . escapeshellarg($root) . ' ' . escapeshellarg("$root-card.png") . ' ' . escapeshellarg("$root-big.png"));
}
// 호출 스크립트: 따옴표는 양끝 한 쌍만 벗기고, 40 MiB를 넘는 요청은 보내기 전에 멈춘다
$py = <<<'PY'
import importlib.util, sys, tempfile, pathlib
sys.dont_write_bytecode = True
spec = importlib.util.spec_from_file_location('pc', sys.argv[1]); pc = importlib.util.module_from_spec(spec); spec.loader.exec_module(pc)
post = pc.parse_post("---\ntitle: 오늘의 키워드 '노동'\nsummary: \"따옴표 요약\"\nslug: a-b # 주석\nalts:\n  - '첫 장'\n  - 둘째 '장'\n---\n본문\n")
assert post['title'] == "오늘의 키워드 '노동'", post['title']
assert post['summary'] == '따옴표 요약' and post['slug'] == 'a-b', post
assert post['alts'] == ['첫 장', "둘째 '장'"], post['alts']
d = pathlib.Path(tempfile.mkdtemp()); big = d / 'big.png'; big.write_bytes(b'0' * (pc.MAX_REQUEST_BYTES + 1))
try:
    pc.build_request('http://127.0.0.1:9/x', 'k' * 32, '{}', [big]); sys.exit('size not checked')
except SystemExit as e:
    assert '40 MiB' in str(e), e
print('ok')
PY;
$pyFile = sys_get_temp_dir() . '/publish-client-' . getmypid() . '.py';
file_put_contents($pyFile, $py);
exec('python3 ' . escapeshellarg($pyFile) . ' ' . escapeshellarg(__DIR__ . '/../tools/publish-cardnews.py') . ' 2>&1', $pyOut, $pyStatus);
@unlink($pyFile);
check($pyStatus === 0 && end($pyOut) === 'ok', 'client quote handling and size limit: ' . implode(' | ', $pyOut));
echo "PASS publish API signing rules and gallery staging\n";
