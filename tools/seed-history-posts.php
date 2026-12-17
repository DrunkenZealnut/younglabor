<?php
/**
 * 2026년에 한 일을 소식·자료(활동 소식)에 넣는 글 3건. 원고는 tools/seed-posts/{slug}/post.md 한 곳.
 *
 * 운영 적용(운영 DB에는 이 PR에서 적용하지 않았다):
 *  1) 기초연구 보고서·「보이지 않는…」 2026 강좌 글: database/migrations/20261217_seed_history_posts.sql을 phpMyAdmin에서 실행(여러 번 실행해도 안전).
 *     공개·홈 노출 상태로 들어간다.
 *  2) 캠페인 글(사진 4장): 기존 카드뉴스 게시 도구로 초안을 만들고 관리 화면에서 공개한다.
 *       PUBLISH_SECRET=… python3 tools/publish-cardnews.py --cards tools/seed-posts/2026-campaign --post tools/seed-posts/2026-campaign/post.md
 *     관리 화면 › 콘텐츠에서 그 초안을 열어 상태 '공개', '홈에 노출'을 고르고 저장한다.
 *
 * 사용(이 파일, 배포 제외 폴더):
 *  php tools/seed-history-posts.php --sql                  SQL 파일 내용을 다시 만든다(원고를 고친 뒤 파일을 갱신할 때)
 *  php tools/seed-history-posts.php --apply <저장소 경로>   로컬·미리보기 DB(TEST_DB_NAME·TEST_DB_PORT)에 3건을 모두 넣는다(사진 포함, GD WebP 필요)
 */

const HISTORY_SQL_POSTS = ['textbook-research-report-2026', 'youth-labor-course-1-2026'];
const HISTORY_GALLERY_POST = '2026-campaign';
/** 글별로 연결할 프로그램(work_programs.slug) */
const HISTORY_POST_PROGRAM = ['youth-labor-course-1-2026' => '2026-youth-labor'];

function historySeedDir(): string
{
    return __DIR__ . '/seed-posts';
}

/** publish-cardnews.py와 같은 앞머리 형식(title·summary·date·slug·alts)을 읽는다 */
function parseSeedPost(string $file): array
{
    $text = str_replace("\r\n", "\n", (string)file_get_contents($file));
    if (!preg_match('/^---\n(.*?)\n---\n(.*)$/s', $text, $m)) throw new RuntimeException("앞머리가 없습니다: $file");
    $meta = ['alts' => []];
    $key = null;
    foreach (explode("\n", $m[1]) as $line) {
        if (preg_match('/^\s+-\s+(.*)$/', $line, $item) && $key === 'alts') { $meta['alts'][] = trim($item[1]); continue; }
        if (preg_match('/^([a-z]+):\s*(.*)$/', $line, $kv)) { $key = $kv[1]; if ($kv[1] !== 'alts') $meta[$kv[1]] = trim($kv[2]); }
    }
    foreach (['title', 'summary', 'date', 'slug'] as $required) if (($meta[$required] ?? '') === '') throw new RuntimeException("$required 값이 없습니다: $file");
    $meta['body'] = trim($m[2]);
    return $meta;
}

function historySeedPost(string $slug): array
{
    return parseSeedPost(historySeedDir() . "/$slug/post.md");
}

function historySqlString(string $value): string
{
    return "'" . str_replace(["\\", "'"], ["\\\\", "''"], $value) . "'";
}

/** 기초연구·강좌 글을 넣는 SQL(같은 주소의 활동 소식이 이미 있으면 건너뛴다) */
function historyPostsSql(): string
{
    $out = "-- 소식·자료에 2026년에 한 일 넣기(2026-12-17). 원고: tools/seed-posts/*/post.md, 생성: php tools/seed-history-posts.php --sql\n"
        . "-- 활동 소식으로 공개하고 첫 화면 '새 소식'에 보이게 한다. 작성자는 가장 작은 admin_user.id. 같은 주소(slug)의 글이 있으면 건너뛴다(여러 번 실행해도 안전).\n"
        . "-- 캠페인 글(사진 4장)은 이 파일이 아니라 tools/publish-cardnews.py로 넣는다(tools/seed-history-posts.php 머리말 참고).\n";
    foreach (HISTORY_SQL_POSTS as $slug) {
        $p = historySeedPost($slug);
        $program = isset(HISTORY_POST_PROGRAM[$slug]) ? '(SELECT id FROM work_programs WHERE slug = ' . historySqlString(HISTORY_POST_PROGRAM[$slug]) . ')' : 'NULL';
        $out .= "\nINSERT INTO content_posts (type, title, slug, summary, body, content_date, status, author_id, program_id, home_featured, published_at)\n"
            . "SELECT 'activity', " . historySqlString($p['title']) . ', ' . historySqlString($p['slug']) . ', ' . historySqlString($p['summary']) . ",\n"
            . '  ' . historySqlString($p['body']) . ",\n"
            . '  ' . historySqlString($p['date']) . ", 'published', MIN(a.id), $program, 1, NOW()\n"
            . "FROM admin_user a\n"
            . "WHERE NOT EXISTS (SELECT 1 FROM content_posts c WHERE c.type = 'activity' AND c.slug = " . historySqlString($p['slug']) . ")\n"
            . "HAVING MIN(a.id) IS NOT NULL;\n";
    }
    return $out;
}

/** 로컬·미리보기 DB에 3건을 넣는다. 캠페인 글은 게시 API와 같은 경로(createGalleryDraft)로 만든 뒤 공개·홈 노출로 바꾼다 */
function applyHistoryPosts(PDO $pdo, string $storagePath): array
{
    require_once __DIR__ . '/../includes/ContentRepository.php';
    require_once __DIR__ . '/../includes/ContentStorage.php';
    require_once __DIR__ . '/../includes/ContentValidation.php';
    require_once __DIR__ . '/../includes/ContentManager.php';
    $pdo->exec(historyPostsSql());
    $p = historySeedPost(HISTORY_GALLERY_POST);
    $q = $pdo->prepare("SELECT id FROM content_posts WHERE type = 'activity' AND slug = ?");
    $q->execute([$p['slug']]);
    if (!$q->fetchColumn()) {
        $storage = new ContentStorage($storagePath, static fn(string $from, string $to): bool => copy($from, $to));
        $manager = new ContentManager($pdo, new ContentRepository($pdo), $storage);
        $images = glob(historySeedDir() . '/' . HISTORY_GALLERY_POST . '/*.jpg');
        natsort($images);
        $cards = [];
        foreach (array_values($images) as $i => $file) {
            $cards[] = ['upload' => ['name' => basename($file), 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)], 'alt' => $p['alts'][$i] ?? ''];
        }
        $authorId = (int)$pdo->query('SELECT MIN(id) FROM admin_user')->fetchColumn();
        $id = $manager->createGalleryDraft(['title' => $p['title'], 'slug' => $p['slug'], 'summary' => $p['summary'], 'body' => $p['body'], 'content_date' => $p['date'], 'author_id' => $authorId], $cards);
        $pdo->prepare("UPDATE content_posts SET status = 'published', published_at = NOW(), home_featured = 1 WHERE id = ?")->execute([$id]);
    }
    $slugs = array_map(static fn(string $dir): string => historySeedPost($dir)['slug'], array_merge(HISTORY_SQL_POSTS, [HISTORY_GALLERY_POST]));
    $q = $pdo->prepare("SELECT slug FROM content_posts WHERE type = 'activity' AND status = 'published' AND home_featured = 1 AND slug IN (?, ?, ?)");
    $q->execute($slugs);
    return $q->fetchAll(PDO::FETCH_COLUMN);
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $mode = $argv[1] ?? '';
    if ($mode === '--sql') { echo historyPostsSql(); exit(0); }
    if ($mode === '--apply' && isset($argv[2])) {
        $name = (string)getenv('TEST_DB_NAME');
        if ($name === '' || $name === 'younglabor_renewal_test') { fwrite(STDERR, "TEST_DB_NAME에 로컬 시험 DB 이름을 주세요(미리보기 공용 DB younglabor_renewal_test는 쓰지 않음).\n"); exit(2); }
        $pdo = new PDO('mysql:host=127.0.0.1;port=' . (getenv('TEST_DB_PORT') ?: '33317') . ';dbname=' . $name . ';charset=utf8mb4', getenv('TEST_DB_USER') ?: 'root', getenv('TEST_DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        echo implode("\n", applyHistoryPosts($pdo, $argv[2])), "\n";
        exit(0);
    }
    fwrite(STDERR, "사용: php tools/seed-history-posts.php --sql | --apply <저장소 경로>\n");
    exit(2);
}
