<?php
$locality = implode('·', array_map(static fn ($region) => $regions[$region]['label'], $entry['regions'])) ?: '전국';
$areaText = implode(' ', array_map(static fn ($region) => $regions[$region]['name'] . ' ' . $regions[$region]['label'], $entry['regions'])) ?: '전국';
$regionAliases = [
    '11' => '서울시',
    '26' => '부산시',
    '27' => '대구시',
    '28' => '인천시',
    '29' => '광주시',
    '30' => '대전시',
    '31' => '울산시',
    '42' => '강원도',
    '45' => '전라북도',
    '49' => '제주도',
    '50' => '세종시',
];
$aliases = array_intersect_key($regionAliases, array_flip($entry['regions']));
$canVisit = $entry['visit'] === 'confirmed';
$office = $offices[$entry['id']] ?? null;
$pinRegion = laborMapPinRegion($entry, $office);
$isMultiRegion = count($entry['regions']) > 1 && $pinRegion !== '';
$pinLabel = $isMultiRegion ? $regions[$pinRegion]['label'] : '';
$summaryLocality = $isMultiRegion
    ? trim($pinLabel . ' ' . $entry['district']) . ' · ' . $locality . ' 관할'
    : trim($locality . ' ' . $entry['district']);
$officeOnly = $entry['channel'] === 'office';
$officeLabel = $officeOnly ? '사무실 주소 · 방문 전 확인' : '사무실 주소 · 방문 전 전화 확인';
$reviewedAddress = isset($entry['visitSource']) ? $entry['address'] : ($office['address'] ?? '');
$dataSearch = implode(' ', [$entry['name'], $areaText, $entry['district'], implode(' ', $aliases), $reviewedAddress]);
$orgType = laborMapOrgTypes()[$entry['orgType']];
$isReport = $entry['channel'] === 'report';
$phoneLabel = $entry['phoneLabel'] ?: ($entry['phone'] === '1350' ? '고용노동부 제도 문의' : ($isReport ? '신고 문의' : '전화'));
$point = $entry['point'];
$officePoint = $office['point'] ?? null;
$attribution = $point ?? $officePoint;
$googlePin = isset($geocoding[$entry['id']]);
$directions = $entry['visitUrl'] ?: ($canVisit ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($entry['address']) : '');
$logoPath = $entry['logo'] !== '' ? laborMapLogoRelativePath($entry['logo']) : null;
$logoUrl = $logoPath !== null ? (function_exists('assetUrl') ? assetUrl($logoPath) : $logoPath) : '';
$externalTarget = $embedded ? ' target="_blank" rel="noopener noreferrer"' : ' rel="noreferrer"';
?>
<details class="map-result" data-entry="<?php echo $escape($entry['id']); ?>" data-search="<?php echo $escape($dataSearch); ?>"
    data-regions="<?php echo $escape(implode(' ', $entry['regions'])); ?>" data-topics="<?php echo $escape(implode(' ', $entry['topics'])); ?>"
    data-org="<?php echo $escape($entry['orgType']); ?>" data-org-label="<?php echo $escape($orgType['label']); ?>"
    data-locality="<?php echo $escape($summaryLocality); ?>"
    <?php if ($logoUrl !== ''): ?>data-logo="<?php echo $escape($logoUrl); ?>"<?php endif; ?>
    <?php if ($entry['sigungu'] ?? ''): ?>data-sigungu="<?php echo $escape($entry['sigungu']); ?>"<?php endif; ?>
    <?php if ($pinRegion !== ''): ?>data-map-pin-region="<?php echo $escape($pinRegion); ?>"<?php endif; ?>
    <?php if ($googlePin): ?>data-map-google-pin<?php endif; ?>
    <?php if ($canVisit): ?>data-map-visit-confirmed<?php endif; ?>
    <?php if ($office): ?>data-map-office="<?php echo $escape($office['region']); ?>"<?php endif; ?>
    <?php if ($officeOnly): ?>data-map-office-only<?php endif; ?>
    <?php if ($point !== null): ?>data-lat="<?php echo $point['lat']; ?>" data-lon="<?php echo $point['lon']; ?>"<?php endif; ?>
    <?php if ($entry['regions'] && !laborMapMatchesInitialFilters($entry, $initial)): ?>hidden<?php endif; ?>>
    <summary>
        <?php if ($logoUrl !== ''): ?><span class="map-result-logo-wrap" aria-hidden="true"><img class="map-result-logo" src="<?php echo $escape($logoUrl); ?>" alt="" width="36" height="36" loading="lazy" decoding="async"></span><?php endif; ?>
        <span class="map-summary-meta"><span><?php echo $escape($summaryLocality); ?></span><span class="map-org-tag" data-org-type="<?php echo $escape($entry['orgType']); ?>"><i class="map-org-swatch" aria-hidden="true"></i><?php echo $escape($orgType['label']); ?></span><span class="map-selected-badge" aria-hidden="true">선택됨</span><span class="map-distance" data-map-distance hidden></span></span>
        <span class="map-result-name"><?php echo $escape($entry['name']); ?></span>
        <span class="map-result-meta">
            <?php if (!$officeOnly): ?><span class="map-visit-tag<?php echo $canVisit ? ' map-visit-tag-confirmed' : ''; ?>"><?php
                echo $isReport ? ($canVisit ? '신고 · 방문 접수 확인' : '신고 전용') : ($canVisit ? '방문 상담 확인' : '상담·연락 확인');
            ?></span><?php endif; ?>
            <?php if ($office): ?><span class="map-visit-tag map-office-tag"><?php echo $officeLabel; ?></span><?php endif; ?>
            <?php if ($point !== null): ?><span><?php echo ($point['accuracy'] ?? '') === 'complex' ? '단지 위치 확인' : '건물 위치 확인'; ?></span>
            <?php elseif ($officePoint !== null): ?><span><?php echo $officePoint['accuracy'] === 'complex' ? '단지 위치' : '건물 위치'; ?></span>
            <?php elseif ($googlePin || ($entry['regions'] && !$office)): ?><span<?php if ($googlePin): ?> data-map-google-accuracy<?php endif; ?><?php if ($office): ?> hidden<?php endif; ?>>지도는 지역 단위</span><?php endif; ?>
        </span>
    </summary>
    <div class="map-result-body">
        <?php if (!$officeOnly && $entry['topicText']): ?><p class="map-result-topics"><?php echo $escape($entry['topicText']); ?></p><?php endif; ?>
        <dl>
            <?php if ($isMultiRegion): ?><div data-map-field="jurisdiction"><dt>관할 구역</dt><dd><?php echo $escape($locality); ?> (소재지: <?php echo $escape(trim($pinLabel . ' ' . $entry['district'])); ?>)</dd></div><?php endif; ?>
            <?php if (!$officeOnly): ?>
            <div data-map-field="audience"><dt><?php echo $isReport ? '신고 대상' : '상담 대상'; ?></dt><dd><?php echo $escape($entry['audience'] ?: '창구에 확인'); ?></dd></div>
            <div data-map-field="hours"><dt><?php echo $isReport ? '문의 시간' : '상담 시간'; ?></dt><dd><?php echo $escape($entry['hours'] ?: '문의 후 확인'); ?></dd></div>
            <div data-map-field="cost"><dt>비용</dt><dd><?php echo $escape($entry['cost'] ?: '문의 후 확인'); ?></dd></div>
            <div data-map-field="visit"><dt><?php echo $isReport ? '방문 접수' : '방문 상담'; ?></dt><dd><?php
                if ($canVisit) echo $escape($entry['reservation'] ?: '방문 전 운영시간을 확인하세요.');
                elseif ($isReport) echo '안내된 전화 또는 공식 신고 창구를 이용하세요.';
                else echo '방문 가능 여부는 상담처에 확인하세요.';
            ?></dd></div>
            <?php if ($canVisit): ?><div data-map-field="address"><dt>방문 주소</dt><dd><span class="map-address-value" data-map-address-text><?php echo $escape($entry['address']); ?></span></dd></div><?php endif; ?>
            <?php endif; ?>
            <?php if ($office): ?><div data-map-field="office-address"><dt>사무실 주소</dt><dd><span class="map-address-value" data-map-address-text><?php echo $escape($office['address']); ?></span>
                <br><?php echo $officeOnly ? '찾아가기 전에 기관에 방문 가능 여부를 확인하세요.' : '찾아가기 전에 전화로 방문 가능 여부를 확인하세요.'; ?>
                <a href="<?php echo $escape($office['source']); ?>"<?php echo $externalTarget; ?>>사무실 주소 출처 ↗</a>
            </dd></div><?php endif; ?>
        </dl>
        <div class="map-result-actions">
            <?php if ($entry['laborConsultPhone']): ?><a class="map-action map-action-phone map-action-primary" data-phone-label="노동법률상담" data-phone-number="<?php echo $escape($entry['laborConsultPhone']); ?>" href="tel:<?php echo $escape(str_replace('-', '', $entry['laborConsultPhone'])); ?>">노동법률상담 <?php echo $escape($entry['laborConsultPhone']); ?></a><?php endif; ?>
            <?php if ($entry['representativePhone']): ?><a class="map-action map-action-phone" data-phone-label="대표전화" data-phone-number="<?php echo $escape($entry['representativePhone']); ?>" href="tel:<?php echo $escape(str_replace('-', '', $entry['representativePhone'])); ?>">대표전화 <?php echo $escape($entry['representativePhone']); ?></a><?php endif; ?>
            <?php if ($entry['phone']): ?><a class="map-action map-action-phone<?php echo $entry['laborConsultPhone'] ? '' : ' map-action-primary'; ?>" data-phone-label="<?php echo $escape($phoneLabel); ?>" data-phone-number="<?php echo $escape($entry['phone']); ?>" href="tel:<?php echo $escape(str_replace('-', '', $entry['phone'])); ?>"><?php echo $phoneLabel; ?> <?php echo $escape($entry['phone']); ?></a><?php endif; ?>
            <?php if ($entry['infoUrl']): ?><a class="map-action map-action-official" data-map-info-link href="<?php echo $escape($entry['infoUrl']); ?>"<?php echo $externalTarget; ?>><?php echo $officeOnly ? '기관 공식 안내' : ($isReport ? '공식 신고 안내' : '공식 상담 안내'); ?> ↗</a><?php endif; ?>
            <?php if ($directions): ?><a class="map-action" data-map-directions-link href="<?php echo $escape($directions); ?>"<?php echo $externalTarget; ?>>길찾기 ↗</a><?php endif; ?>
            <?php if ($attribution !== null || $googlePin): ?><button class="map-action" type="button" data-map-show-location data-map-control<?php if ($googlePin): ?> hidden<?php endif; ?>>지도에서 보기</button><?php endif; ?>
        </div>
        <p class="map-entry-sources">
            확인 <?php echo $escape($entry['checked']); ?> ·
            <?php foreach ($entry['sources'] as $index => $source): ?>
            <a href="<?php echo $escape($source); ?>"<?php echo $externalTarget; ?>>출처 <?php echo $index + 1; ?><span class="sr-only"> <?php echo $escape(parse_url($source, PHP_URL_HOST)); ?></span></a>
            <?php endforeach; ?>
            <?php if (isset($entry['visitSource'])): ?>
            <br><a href="<?php echo $escape($entry['visitSource']); ?>"<?php echo $externalTarget; ?>><?php echo $isReport ? '방문 신고 근거' : '방문 상담 근거'; ?> ↗</a>
            <?php endif; ?>
            <?php if ($attribution !== null): ?>
            <br><a href="<?php echo $escape($attribution['source']); ?>"<?php echo $externalTarget; ?>><?php echo $officePoint ? '사무실 좌표 출처' : '건물 좌표 출처'; ?></a>
            · <?php if (str_contains($attribution['license'], 'Overture Maps Foundation Buildings')): ?>
            <a href="https://docs.overturemaps.org/attribution/#buildings"<?php echo $externalTarget; ?>>Overture Maps Foundation Buildings</a>
            · <a href="https://opendatacommons.org/licenses/odbl/1-0/"<?php echo $externalTarget; ?>>ODbL 1.0</a>
            · <a href="https://doi.org/10.5281/zenodo.8174931"<?php echo $externalTarget; ?>>Qian Shi et al.</a>
            · <a href="https://creativecommons.org/licenses/by/4.0/"<?php echo $externalTarget; ?>>CC BY 4.0</a> · 건물 윤곽에서 대표점 추출
            <?php elseif (str_starts_with($attribution['license'], 'ODbL')): ?>
            <a href="https://www.openstreetmap.org/copyright"<?php echo $externalTarget; ?>><?php echo $escape($attribution['license']); ?></a>
            <?php elseif (str_contains($attribution['license'], 'Overture Maps Foundation')): ?>
            <?php echo $escape($attribution['license']); ?> · <a href="<?php echo $escape(url('assets/licenses/CDLA-Permissive-2.0.txt')); ?>"<?php echo $externalTarget; ?>>CDLA 원문</a>
            <?php if (str_starts_with($attribution['license'], 'Apache-2.0')): ?> · <a href="<?php echo $escape(url('assets/licenses/Apache-2.0.txt')); ?>"<?php echo $externalTarget; ?>>Apache 2.0 원문</a> · <a href="<?php echo $escape(url('assets/licenses/Foursquare-OS-Places-NOTICE.txt')); ?>"<?php echo $externalTarget; ?>>Foursquare NOTICE</a><?php endif; ?>
            <?php else: ?><?php echo $escape($attribution['license']); ?><?php endif; ?>
            <?php if (isset($attribution['checked'])): ?> · 확인 <?php echo $escape($attribution['checked']); ?><?php endif; ?>
            <?php endif; ?>
        </p>
        <?php if (!$embedded): ?><a class="map-report-link" href="<?php echo $escape(url() . '#contact'); ?>">이 <?php echo $officeOnly ? '기관' : '상담처'; ?> 정보 정정 요청 ↗</a><?php endif; ?>
    </div>
</details>
