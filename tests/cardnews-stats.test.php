<?php
require __DIR__ . '/support/renewal.php';
require __DIR__ . '/../includes/CardnewsStats.php';

$query = ['utm_source' => 'cardnews', 'utm_medium' => 'qr', 'utm_campaign' => 'youth_labor_daily_20261218'];
$attribution = ['app' => 'laborconsult', 'medium' => 'qr', 'campaign' => 'youth_labor_daily_20261218'];
check(CardnewsStats::attribution('laborconsult', $query) === $attribution, 'first QR campaign');
check(CardnewsStats::attribution('safecam', array_replace($query, [
    'utm_medium' => 'article', 'utm_campaign' => 'youth_labor_daily_20270228',
])) !== null, 'later article campaign');
check(CardnewsStats::attribution('laborgame', $query) === null, 'other services are excluded');
check(CardnewsStats::attribution('safecam', []) === null, 'direct visits are excluded');
foreach ([
    ['utm_source' => 'other'], ['utm_medium' => 'social'], ['utm_medium' => ['qr']],
    ['utm_campaign' => 'youth_labor_daily_20270229'], ['utm_campaign' => ['youth_labor_daily_20261218']],
    ['utm_campaign' => "youth_labor_daily_20261218\n"],
] as $override) {
    check(CardnewsStats::attribution('laborconsult', array_replace($query, $override)) === null, 'invalid UTM is excluded');
}

$event = $attribution + ['visit' => str_repeat('abe3', 8), 'clicks' => 0, 'seconds' => 1800];
check(CardnewsStats::isValidEvent($event), 'valid event');
foreach ([
    ['app' => []], ['medium' => 'unknown'], ['campaign' => 'youth_labor_daily_20261217'], ['visit' => 'short'],
    ['clicks' => -1], ['clicks' => '1'], ['clicks' => 101], ['seconds' => 1801], ['seconds' => 1.5],
    ['email' => 'visitor@example.com'],
] as $override) {
    check(!CardnewsStats::isValidEvent(array_replace($event, $override)), 'invalid event is excluded');
}
echo "PASS cardnews campaign and event input validation\n";
