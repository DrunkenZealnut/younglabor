<?php
require __DIR__ . '/support/renewal.php';
require __DIR__ . '/../includes/CardnewsStats.php';
require __DIR__ . '/../includes/ContentPresenter.php';

$query = ['utm_source' => 'cardnews', 'utm_medium' => 'qr', 'utm_campaign' => 'youth_labor_daily_20261218'];
$attribution = ['app' => 'laborconsult', 'medium' => 'qr', 'campaign' => 'youth_labor_daily_20261218'];
check(CardnewsStats::attribution('laborconsult', http_build_query($query)) === $attribution, 'first QR campaign');
check(CardnewsStats::attribution('safecam', http_build_query(array_replace($query, [
    'utm_medium' => 'article', 'utm_campaign' => 'youth_labor_daily_20270228',
]))) !== null, 'later article campaign');
check(CardnewsStats::attribution('laborgame', http_build_query($query)) === null, 'other services are excluded');
check(CardnewsStats::attribution('safecam', '') === null, 'direct visits are excluded');
foreach ([
    ['utm_source' => 'other'], ['utm_medium' => 'social'], ['utm_medium' => ['qr']],
    ['utm_campaign' => 'youth_labor_daily_20270229'], ['utm_campaign' => ['youth_labor_daily_20261218']],
    ['utm_campaign' => "youth_labor_daily_20261218\n"],
] as $override) {
    check(CardnewsStats::attribution('laborconsult', http_build_query(array_replace($query, $override))) === null, 'invalid UTM is excluded');
}

$event = ['ticket' => str_repeat('abe3', 16), 'clicks' => 0, 'seconds' => 1800];
check(CardnewsStats::isValidEvent($event), 'valid event');
foreach ([
    ['app' => []], ['medium' => 'unknown'], ['campaign' => 'youth_labor_daily_20261217'], ['ticket' => 'short'],
    ['clicks' => -1], ['clicks' => '1'], ['clicks' => 101], ['seconds' => 1801], ['seconds' => 1.5],
    ['email' => 'visitor@example.com'],
] as $override) {
    check(!CardnewsStats::isValidEvent(array_replace($event, $override)), 'invalid event is excluded');
}
$slug = 'youth-labor-daily-20261218';
$article = 'https://younglabor.kr/services/safecam?utm_source=cardnews&utm_medium=article&utm_campaign=youth_labor_daily_20261218';
$body = "[안전 <카메라>]($article)\n[외부](https://example.org/services/safecam)\nhttps://younglabor.kr/join.";
$html = renderPlainText($body, CardnewsStats::campaignForPost($slug));
check(str_contains($html, '<a href="' . htmlspecialchars($article, ENT_QUOTES) . '">안전 &lt;카메라&gt;</a>'), 'article link preserves campaign and escapes label');
check(str_contains($html, '[외부](https://example.org/services/safecam)'), 'unrelated Markdown remains plain text');
check(str_contains($html, '<a href="https://younglabor.kr/join">https://younglabor.kr/join</a>.'), 'existing site URL behavior');
check(!str_contains(renderPlainText("[앱]($article)"), '>앱</a>'), 'ordinary posts retain the existing plain text policy');
$otherIssue = str_replace('20261218', '20261219', $article);
$baseApp = '<a href="https://younglabor.kr/services/safecam">앱</a>';
foreach ([$otherIssue, $article . '&view=mobile', $article . '&preview=큰+글씨', strtok($article, '?')] as $plainLink) {
    check(str_contains(renderPlainText("[앱]($plainLink)", CardnewsStats::campaignForPost($slug)), $baseApp), 'unattributed Markdown uses a clickable base address');
}
check(CardnewsStats::withoutCampaignQuery($article . '&show=app#install') === 'https://younglabor.kr/services/safecam?show=app#install', 'remove only campaign attribution from log URLs');
foreach (['utm_source=cardnews&utm_medium=article&utm.campaign=youth_labor_daily_20261218',
    'utm_source=cardnews&utm_medium=article&utm_campaign[]=youth_labor_daily_20261218',
    'utm_source=cardnews&utm_medium=article&utm_campaign=youth_labor_daily_20261218&utm_campaign=other'] as $ambiguousQuery) {
    check(CardnewsStats::attribution('safecam', $ambiguousQuery) === null, 'ambiguous campaign cannot issue tickets');
    check(CardnewsStats::withoutCampaignQuery('/services/safecam?' . $ambiguousQuery . '&show=app') === '/services/safecam?show=app', 'ambiguous campaign values are removed from logs');
}
check(CardnewsStats::attribution('laborconsult', http_build_query($query) . '&view=large') === $attribution, 'an ordinary page parameter is compatible with attribution');
check(CardnewsStats::withoutCampaignQuery('/join?utm_source=other&utm_campaign=general') === '/join?utm_source=other&utm_campaign=general', 'ordinary query preserved');
echo "PASS cardnews campaign and event input validation\n";
