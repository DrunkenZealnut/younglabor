<?php
$locality = implode('·', array_map(static fn ($region) => $regions[$region]['label'], $entry['regions'])) ?: '전국';
$areaText = implode(' ', array_map(static fn ($region) => $regions[$region]['name'] . ' ' . $regions[$region]['label'], $entry['regions'])) ?: '전국';
$regionAliases = ['42' => '강원도', '45' => '전라북도', '49' => '제주도'];
$aliases = array_intersect_key($regionAliases, array_flip($entry['regions']));
$dataSearch = implode(' ', [$entry['name'], $areaText, $entry['district'], implode(' ', $aliases)]);
$canVisit = $entry['visit'] === 'confirmed';
$isReport = $entry['channel'] === 'report';
$point = $entry['point'];
$directions = $entry['visitUrl'] ?: ($canVisit ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($entry['address']) : '');
$externalTarget = $embedded ? ' target="_blank" rel="noopener noreferrer"' : ' rel="noreferrer"';
?>
<details class="map-result" data-entry="<?php echo $escape($entry['id']); ?>" data-search="<?php echo $escape($dataSearch); ?>"
    data-regions="<?php echo $escape(implode(' ', $entry['regions'])); ?>" data-topics="<?php echo $escape(implode(' ', $entry['topics'])); ?>"
    <?php if ($point !== null): ?>data-lat="<?php echo $point['lat']; ?>" data-lon="<?php echo $point['lon']; ?>"<?php endif; ?>
    <?php if ($entry['regions'] && !laborMapMatchesInitialFilters($entry, $initial)): ?>hidden<?php endif; ?>>
    <summary>
        <span class="map-summary-meta"><span><?php echo $escape(trim($locality . ' ' . $entry['district'])); ?></span><span class="map-distance" data-map-distance hidden></span></span>
        <span class="map-result-name"><?php echo $escape($entry['name']); ?></span>
        <span class="map-result-meta">
            <span class="map-visit-tag<?php echo $canVisit ? ' map-visit-tag-confirmed' : ''; ?>"><?php
                echo $isReport ? ($canVisit ? '신고 · 방문 접수 확인' : '신고 전용') : ($canVisit ? '방문 상담 확인' : '상담·연락 확인');
            ?></span>
            <?php if ($point !== null): ?><span>건물 위치 확인</span><?php elseif ($entry['regions']): ?><span>지도는 지역 단위</span><?php endif; ?>
        </span>
    </summary>
    <div class="map-result-body">
        <?php if ($entry['topicText']): ?><p class="map-result-topics"><?php echo $escape($entry['topicText']); ?></p><?php endif; ?>
        <dl>
            <div><dt><?php echo $isReport ? '신고 대상' : '상담 대상'; ?></dt><dd><?php echo $escape($entry['audience'] ?: '창구에 확인'); ?></dd></div>
            <div><dt><?php echo $isReport ? '문의 시간' : '상담 시간'; ?></dt><dd><?php echo $escape($entry['hours'] ?: '문의 후 확인'); ?></dd></div>
            <div><dt>비용</dt><dd><?php echo $escape($entry['cost'] ?: '문의 후 확인'); ?></dd></div>
            <div><dt><?php echo $isReport ? '방문 접수' : '방문 상담'; ?></dt><dd><?php
                if ($canVisit) echo $escape($entry['reservation'] ?: '방문 전 운영시간을 확인하세요.');
                elseif ($isReport) echo '안내된 전화 또는 공식 신고 창구를 이용하세요.';
                else echo '방문 가능 여부는 상담처에 확인하세요.';
            ?></dd></div>
            <?php if ($canVisit): ?><div><dt>방문 주소</dt><dd><?php echo $escape($entry['address']); ?></dd></div><?php endif; ?>
        </dl>
        <div class="map-result-actions">
            <?php if ($entry['phone']): ?><a class="map-action map-action-primary" href="tel:<?php echo $escape(str_replace('-', '', $entry['phone'])); ?>"><?php echo $entry['phone'] === '1350' ? '고용노동부 제도 문의' : ($isReport ? '신고 문의' : '전화'); ?> <?php echo $escape($entry['phone']); ?></a><?php endif; ?>
            <?php if ($entry['infoUrl']): ?><a class="map-action" href="<?php echo $escape($entry['infoUrl']); ?>"<?php echo $externalTarget; ?>><?php echo $isReport ? '공식 신고 안내' : '공식 상담 안내'; ?> ↗</a><?php endif; ?>
            <?php if ($directions): ?><a class="map-action" href="<?php echo $escape($directions); ?>"<?php echo $externalTarget; ?>>길찾기 ↗</a><?php endif; ?>
        </div>
        <?php if (!$embedded && !$isReport && $point !== null && $googleAvailable): ?>
        <div class="map-google">
            <button class="map-text-button" type="button" data-map-google="<?php echo $escape(url('map/google') . '?id=' . rawurlencode($entry['id'])); ?>" aria-expanded="false">Google 지도에서 주변 보기</button>
            <p>지도를 열면 Google 서비스에 연결됩니다. <a href="https://www.google.com/intl/ko/policies/privacy/" rel="noreferrer">Google 개인정보처리방침</a> · <a href="https://www.google.com/intl/ko/help/terms_maps/" rel="noreferrer">지도 이용약관</a></p>
            <div data-map-google-frame hidden></div>
            <p role="status" data-map-google-status hidden></p>
        </div>
        <?php endif; ?>
        <p class="map-entry-sources">
            확인 <?php echo $escape($entry['checked']); ?> ·
            <?php foreach ($entry['sources'] as $index => $source): ?>
            <a href="<?php echo $escape($source); ?>"<?php echo $externalTarget; ?>>출처 <?php echo $index + 1; ?><span class="sr-only"> <?php echo $escape(parse_url($source, PHP_URL_HOST)); ?></span></a>
            <?php endforeach; ?>
            <?php if ($point !== null): ?>
            <br><a href="<?php echo $escape($point['source']); ?>"<?php echo $externalTarget; ?>>건물 좌표 출처</a>
            · <?php if (str_starts_with($point['license'], 'ODbL')): ?>
            <a href="https://www.openstreetmap.org/copyright"<?php echo $externalTarget; ?>><?php echo $escape($point['license']); ?></a>
            <?php elseif (str_contains($point['license'], 'Overture Maps Foundation')): ?>
            <?php echo $escape($point['license']); ?> · <a href="<?php echo $escape(url('assets/licenses/CDLA-Permissive-2.0.txt')); ?>"<?php echo $externalTarget; ?>>CDLA 원문</a>
            <?php if (str_starts_with($point['license'], 'Apache-2.0')): ?> · <a href="<?php echo $escape(url('assets/licenses/Apache-2.0.txt')); ?>"<?php echo $externalTarget; ?>>Apache 2.0 원문</a><?php endif; ?>
            <?php else: ?><?php echo $escape($point['license']); ?><?php endif; ?>
            · 확인 <?php echo $escape($point['checked']); ?>
            <?php endif; ?>
        </p>
        <?php if (!$embedded): ?><a class="map-report-link" href="<?php echo $escape(url() . '#contact'); ?>">이 상담처 정보 정정 요청 ↗</a><?php endif; ?>
    </div>
</details>
