<?php

function googleAdsPublicAddress(string $address): bool
{
    [$path, $query] = array_pad(explode('?', $address, 2), 2, '');
    if (!preg_match('~\A/(?:index\.php|(?:about|club|join|privacy)(?:\.php)?|work(?:/(?:content|school|voice|programs/[a-z0-9-]+))?/?|(?:board|youth-labor|resources|services)(?:/[a-z0-9-]+)?/?|research/semiconductor-textbook(?:\.php)?)?\z~', $path)) {
        return false;
    }
    if ($query === '') {
        return true;
    }

    // 요청에 들어온 원래 쿼리만 검사한다. Apache가 내부 라우팅에 붙인 slug는 전송하지 않는다.
    $clickId = '(?=[A-Za-z0-9_-]*[A-Za-z])[A-Za-z0-9_-]{10,200}';
    $patterns = [
        'gclid' => $clickId,
        'gbraid' => $clickId,
        'wbraid' => $clickId,
        'gad_source' => '[0-9]{1,3}',
        'gad_campaignid' => '[0-9]{1,20}',
        'page' => '[0-9]{1,6}',
        'category' => '(?:notice|recruitment|activity|press|story|column|policy)?',
    ];
    $seen = [];
    foreach (explode('&', $query) as $pair) {
        [$name, $value] = array_pad(explode('=', $pair, 2), 2, null);
        if ($value === null || !isset($patterns[$name]) || isset($seen[$name])
            || !preg_match('~\A' . $patterns[$name] . '\z~', $value)) {
            return false;
        }
        $seen[$name] = true;
    }
    return true;
}

function googleAdsPageAddress(array $request, bool $production, int $status): ?string
{
    if (!$production || $status !== 200 || ($request['REQUEST_METHOD'] ?? '') !== 'GET'
        || strtolower($request['HTTP_HOST'] ?? '') !== 'younglabor.kr') {
        return null;
    }

    $address = $request['REQUEST_URI'] ?? '';
    if (!googleAdsPublicAddress($address)) {
        return null;
    }

    $referrer = $request['HTTP_REFERER'] ?? '';
    if ($referrer !== '') {
        $parts = parse_url($referrer);
        if (!$parts || !isset($parts['host']) || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }
        $referrerAddress = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        if (strtolower($parts['host']) === 'younglabor.kr'
            ? !googleAdsPublicAddress($referrerAddress)
            : $referrerAddress !== '/') {
            return null;
        }
    }
    return $address;
}
