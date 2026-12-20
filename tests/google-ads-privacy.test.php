<?php
require_once __DIR__ . '/../config.php';
$site['environment'] = 'production';

function checkAdsHeader(string $uri, bool $expected, array $request = [], int $status = 200): void
{
    $_SERVER = $request + ['REQUEST_URI' => $uri, 'HTTP_HOST' => 'younglabor.kr', 'REQUEST_METHOD' => 'GET'];
    http_response_code($status);
    global $site, $theme;
    ob_start();
    require __DIR__ . '/../includes/header.php';
    $html = ob_get_clean();
    $count = $expected ? 1 : 0;
    if (substr_count($html, 'assets/js/google-ads.js') !== $count
        || substr_count($html, 'data-ads-consent') !== $count
        || str_contains($html, 'googletagmanager.com')) {
        throw new RuntimeException('광고 측정 요소의 노출이 예상과 다릅니다. ' . $uri);
    }
}

foreach (['/', '/join', '/about.php', '/services/youtube', '/work/programs/2026-youth-labor',
    '/board/?page=2', '/?gclid=AbCdEf0123456789&gad_source=1'] as $uri) {
    checkAdsHeader($uri, true);
}
foreach (['/subscribe-confirm', '/subscribe-confirm.php?token=placeholder', '/subscribe-confirm/',
    '/%73ubscribe-confirm', '/admin/login.php', '/api/subscribe.php', '/?token=placeholder',
    '/?email=person%40example.invalid', '/?%65mail=placeholder', '/?gclid=AbCdEf012345%40example.invalid',
    '/?gclid=010-1234-5678',
    '/?gclid=AbCdEf012345&gclid=another-value', '/?page=2;token=placeholder',
    '/?campaign=unknown', '/board/person%40example.invalid'] as $uri) {
    checkAdsHeader($uri, false);
}
checkAdsHeader('/', false, ['HTTP_HOST' => 'preview.younglabor.kr']);
checkAdsHeader('/', false, ['HTTP_HOST' => 'www.younglabor.kr']);
checkAdsHeader('/', false, ['REQUEST_METHOD' => 'POST']);
checkAdsHeader('/board/missing', false, [], 404);
checkAdsHeader('/join', false, ['HTTP_REFERER' => 'https://younglabor.kr/subscribe-confirm?token=placeholder']);
checkAdsHeader('/join', true, ['HTTP_REFERER' => 'https://younglabor.kr/about']);
checkAdsHeader('/join', true, ['HTTP_REFERER' => 'https://younglabor.kr/?gclid=AbCdEf012345']);
$site['environment'] = 'local';
checkAdsHeader('/', false);
