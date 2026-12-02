<?php
// 앱 소개 페이지(SafeCam·기초 노동상담): App Store·처리방침 링크와 화면 이미지가 있고, 온라인 도구·자료실·푸터에서 들어갈 수 있는지 확인
$root = __DIR__ . '/..';
$page = @file_get_contents($root . '/apps.php');
if ($page === false) { fwrite(STDERR, "apps.php가 없습니다.\n"); exit(1); }
foreach ([
    "url('apps')",
    'https://apps.apple.com/kr/app/safecam/id6834228414',
    'https://apps.apple.com/kr/app/%EA%B8%B0%EC%B4%88-%EB%85%B8%EB%8F%99%EC%83%81%EB%8B%B4/id6835334701',
    'https://safecam-privacy.vercel.app/',
    'https://safecam-privacy.vercel.app/terms',
    'https://safecam-privacy.vercel.app/support',
    'https://laborconsult.vercel.app/privacy.html',
    'AI 분석은 참고 정보이며 법적 효력이 없습니다.',
    '법률 자문이 아닙니다',
] as $needle) {
    if (strpos($page, $needle) === false) { fwrite(STDERR, "앱 소개 페이지에 '$needle'이 없습니다.\n"); exit(1); }
}
if (strpos($page, 'target="_blank"') !== false) { fwrite(STDERR, "새 창 링크를 쓰지 않습니다.\n"); exit(1); }
// Google Play에는 아직 공개되지 않았으므로 확인되지 않은 링크를 걸지 않는다
if (strpos($page, 'play.google.com') !== false) { fwrite(STDERR, "공개되지 않은 Google Play 링크가 있습니다.\n"); exit(1); }
foreach (['safecam-icon.png', 'safecam-home.jpg', 'safecam-result.jpg', 'laborconsult-icon.png', 'laborconsult-home.jpg', 'laborconsult-answer.jpg', 'laborconsult-calculators.jpg'] as $image) {
    $path = 'assets/images/apps/' . $image;
    if (!is_file($root . '/' . $path) || filesize($root . '/' . $path) < 2000) { fwrite(STDERR, "$path가 없거나 너무 작습니다.\n"); exit(1); }
    if (strpos($page, $path) === false) { fwrite(STDERR, "앱 소개 페이지가 $path를 쓰지 않습니다.\n"); exit(1); }
    exec('git -C ' . escapeshellarg($root) . ' check-ignore -q ' . escapeshellarg($path), $out, $ignored);
    if ($ignored === 0) { fwrite(STDERR, "$path가 .gitignore에 걸려 배포되지 않습니다.\n"); exit(1); }
}
foreach (['tools.php', 'resources/index.php'] as $entry) {
    if (strpos(file_get_contents($root . '/' . $entry), "url('apps')") === false) { fwrite(STDERR, "$entry에 앱 소개 링크가 없습니다.\n"); exit(1); }
}
if (strpos(file_get_contents($root . '/includes/footer.php'), "'apps'=>'앱'") === false) { fwrite(STDERR, "푸터 메뉴에 앱 소개가 없습니다.\n"); exit(1); }
echo "apps page ok\n";
