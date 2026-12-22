<?php
require_once __DIR__ . '/../includes/DeploySafety.php';

$copyExcluded = ['.env*', '.git', '.github', '.gitignore', 'CLAUDE.md', '.claude', 'deploy.log', 'tests', 'scripts', 'tools'];
foreach (['tools/publish-cardnews.py', '.env', '.env.local', '.env.production', '.env.staging', '.env.staging/secret', '.env.production/private/nested', '.git/config', '.github/workflows/deploy.yml', 'CLAUDE.md', '.claude/settings.json', 'deploy.log', 'tests/content-storage.test.php', 'scripts/audit/collect-production-inventory.sh'] as $path) {
    if (!deploymentPathIsExcluded($path, $copyExcluded)) exit(1);
}
// 이관 요청(migrate)이 서버에서 읽는 SQL은 배포 대상
foreach (['tools.php', 'nested/.env.staging', 'git/config', 'github/workflows/deploy.yml', 'CLAUDE.md.bak', 'deploy.log.1', 'tests-archive/file.php', 'database/migrations/20260921_create_managed_content.sql'] as $path) {
    if (deploymentPathIsExcluded($path, $copyExcluded)) exit(1);
}

foreach (['backup/site.zip', 'dbeditor/index.php', 'data/file/avatar.png', 'uploads/photo.jpg', 'wp-content/uploads/legacy.jpg'] as $path) {
    if (!deploymentPathIsProtectedProductionData($path)) exit(1);
}
foreach (['backup-old/site.zip', 'data/files-notice.txt', 'wp-content/themes/theme.php'] as $path) {
    if (deploymentPathIsProtectedProductionData($path)) exit(1);
}

$deploySource = file_get_contents(__DIR__ . '/../api/deploy.php');
foreach (["'tests', 'scripts',\n", "'tools',\n", 'deploymentPathIsExcluded(', 'deploymentPathIsProtectedProductionData('] as $needle) {
    if (strpos($deploySource, $needle) === false) exit(1);
}

if (!deploymentResultIsSuccessful([], [])) exit(1);
if (deploymentResultIsSuccessful(['copy.php'], [])) exit(1);
if (deploymentResultIsSuccessful([], ['old.php'])) exit(1);
if (strpos($deploySource, '$success = deploymentResultIsSuccessful($errors, $pruneErrors);') === false) exit(1);
if (strpos($deploySource, 'respond($success, $msg, $success ? 200 : 500') === false) exit(1);

// http → https 규칙: 조건이 하나라도 빠지거나 바뀌면 무한 반복·차단 규칙 변화로 이어질 수 있어 글자 그대로 고정한다.
// 실제 Apache 동작은 tests/https-redirect.test.sh
$httpsRedirectRule = static fn (string $pattern): string => implode("\n", [
    '<IfModule mod_headers.c>',
    'RewriteCond %{ENV:REDIRECT_STATUS} ^$',
    'RewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$',
    'RewriteCond %{HTTP:CF-Visitor} ^\{\s*"scheme"\s*:\s*"http"\s*\}$',
    'RewriteCond %{HTTP_HOST}\ %{THE_REQUEST} ^((?:www\.)?younglabor\.kr)(?::80)?\ [A-Z]+\ (/[^?\s]*)(?:\?\S*)?\ HTTP/ [NC]',
    'RewriteRule ' . $pattern . ' https://%1%2 [R=301,L,NE,E=HTTPS_REDIRECT:1]',
    'Header always set Cache-Control "no-store" env=HTTPS_REDIRECT',
    '</IfModule>',
]);
foreach (['.htaccess' => '^(?!\.well-known(?:/|$))', 'admin/.htaccess' => '^'] as $file => $pattern) {
    $rules = preg_replace('/^[ \t]+/m', '', file_get_contents(__DIR__ . '/../' . $file));
    if (substr_count($rules, $httpsRedirectRule($pattern)) !== 1 || substr_count($rules, 'HTTPS_REDIRECT:1') !== 1) {
        fwrite(STDERR, "$file: http → https 규칙이 없거나 바뀌었습니다.\n");
        exit(1);
    }
}
