<?php
// 예전 '온라인 도구'(/tools)는 '서비스'(/services)로 합쳤다: tools.php는 301만 하고 화면을 그리지 않는다
$source = file_get_contents(__DIR__ . '/../tools.php');
if (strpos($source, "header('Location: ' . url('services'), true, 301);") === false) { fwrite(STDERR, "tools.php는 /services로 301 해야 합니다.\n"); exit(1); }
if (strpos($source, '<section') !== false || strpos($source, 'header.php') !== false) { fwrite(STDERR, "tools.php가 아직 화면을 그립니다.\n"); exit(1); }
foreach (['includes/header.php', 'includes/footer.php', 'index.php', 'work/index.php'] as $file) {
    if (preg_match("~url\\('tools'\\)|'tools'=>~", file_get_contents(__DIR__ . '/../' . $file))) { fwrite(STDERR, "$file에 /tools 링크가 남아 있습니다.\n"); exit(1); }
}
echo "PASS /tools → /services\n";
