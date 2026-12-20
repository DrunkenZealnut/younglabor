<?php
$regions = laborMapRegions();
$catalog = laborMapOrganizations();
$topics = laborMapTopics();
$embedded = $embedded ?? false;
$initial = laborMapInitialFilters($_GET, $regions);
$escape = 'publicEscape';
$counts = array_fill_keys(array_keys($regions), 0);
$initialCount = 0;
$initialScope = ($regions[$initial['region']]['name'] ?? '전국') . ' · ' . ($topics[$initial['topic']] ?? '모든 상황');
$hasOsmPoints = false;
$hasOverturePoints = false;
foreach ($catalog as $entry) {
    $hasOsmPoints = $hasOsmPoints || str_starts_with($entry['point']['license'] ?? '', 'ODbL');
    $hasOverturePoints = $hasOverturePoints || str_contains($entry['point']['license'] ?? '', 'Overture Maps Foundation');
    if (!laborMapMatchesInitialFilters($entry, $initial)) {
        continue;
    }
    $initialCount++;
    foreach ($entry['regions'] as $region) {
        $counts[$region]++;
    }
}
?>
<section class="container map-explorer" aria-label="노동상담처 찾기" data-map-explorer
    data-region="<?php echo $escape($initial['region']); ?>" data-topic="<?php echo $escape($initial['topic']); ?>"
    data-view="<?php echo $escape($initial['view']); ?>"<?php if ($embedded): ?> data-embedded<?php endif; ?>>
    <div class="map-filters" data-map-control>
        <div class="map-search-line">
            <div class="map-search-field">
                <label for="map-search">지역이나 기관 이름</label>
                <div class="map-search-input">
                    <span class="map-search-icon" aria-hidden="true"></span>
                    <input type="search" id="map-search" placeholder="예: 수원, 권익센터" maxlength="100" autocomplete="off">
                </div>
            </div>
            <div>
                <label for="map-region">지역</label>
                <select id="map-region" data-map-region>
                    <option value="">전국</option>
                    <?php foreach ($regions as $code => $region): ?>
                    <option value="<?php echo $escape((string) $code); ?>"<?php if ((string) $code === $initial['region']): ?> selected<?php endif; ?>><?php echo $escape($region['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <fieldset class="map-topic-picker">
            <legend>어떤 도움이 필요한가요?</legend>
            <div class="map-topic-buttons">
                <?php foreach (['' => '모든 상황'] + $topics as $key => $topic): ?>
                <button type="button" data-topic="<?php echo $escape($key); ?>" aria-pressed="<?php echo $key === $initial['topic'] ? 'true' : 'false'; ?>"><?php echo $escape($topic); ?></button>
                <?php endforeach; ?>
            </div>
        </fieldset>
    </div>
    <noscript><p class="map-noscript">아래 목록에서 상담처 정보를 펼칠 수 있습니다. 검색, 상황 필터와 지도 조작에는 자바스크립트가 필요합니다.</p></noscript>
    <div class="map-view-actions" data-map-control>
        <button type="button" class="map-text-button" data-map-view-toggle aria-controls="map-visual">지도 접고 목록 보기</button>
        <a href="#map-results" data-map-skip>상담처 목록으로 <span aria-hidden="true">↓</span></a>
    </div>
    <div class="map-layout"<?php if ($initial['view'] === 'list'): ?> data-list-view<?php endif; ?>>
        <div class="map-visual" id="map-visual">
            <div class="map-panel-heading">
                <h2>전국 지도</h2>
                <button class="map-text-button" type="button" data-map-reset data-map-control>전국 보기</button>
            </div>
            <div class="map-canvas">
                <p id="map-keyboard-help" class="sr-only">확대 후 화살표 키로 지도를 이동할 수 있습니다. Tab 키로 지역과 방문 지점을 선택하세요.</p>
                <svg class="map-geography" viewBox="0 0 720 645" aria-label="대한민국 시·도와 방문 지점" aria-describedby="map-keyboard-help" data-map-svg>
                    <defs><pattern id="map-grid" width="52" height="52" patternUnits="userSpaceOnUse"><path d="M52 0H0V52" fill="none" stroke="#d7d1e8" stroke-width="1"/></pattern></defs>
                    <rect width="720" height="645" fill="url(#map-grid)" aria-hidden="true"/>
                    <g class="map-water-labels" aria-hidden="true">
                        <text x="118" y="328">서해</text><text x="555" y="199">동해</text><text x="390" y="572">남해</text>
                    </g>
                    <?php foreach ($regions as $code => $region): ?>
                    <path class="map-boundary<?php echo $counts[$code] ? ' has-results' : ''; ?>" data-map-boundary="<?php echo $escape((string) $code); ?>" d="<?php echo $escape($region['path']); ?>" fill-rule="evenodd" aria-hidden="true"/>
                    <?php endforeach; ?>
                    <?php foreach ($regions as $code => $region): [$x, $y] = $region['labelAt']; ?>
                    <g class="map-region-button" transform="translate(<?php echo $x . ' ' . $y; ?>)" data-map-region-button="<?php echo $escape((string) $code); ?>"
                        data-x="<?php echo $x; ?>" data-y="<?php echo $y; ?>" data-label="<?php echo $escape($region['name']); ?>" aria-label="<?php echo $escape($region['name'] . ' ' . $counts[$code] . '곳'); ?>">
                        <rect x="-29" y="-13" width="58" height="26" rx="2"/>
                        <text y="0" dy=".35em" text-anchor="middle"><?php echo $escape($region['label']); ?><tspan class="map-region-count" data-map-region-count><?php echo $counts[$code]; ?></tspan></text>
                    </g>
                    <?php endforeach; ?>
                    <?php foreach ($catalog as $entry): if ($entry['point'] === null) continue;
                        [$x, $y] = laborMapProject($entry['point']['lat'], $entry['point']['lon']); ?>
                    <g class="map-pin" transform="translate(<?php echo $x . ' ' . $y; ?>)" data-map-pin="<?php echo $escape($entry['id']); ?>"
                        data-x="<?php echo $x; ?>" data-y="<?php echo $y; ?>" aria-label="<?php echo $escape($entry['name'] . ' 방문 지점'); ?>"<?php if (!laborMapMatchesInitialFilters($entry, $initial)): ?> hidden<?php endif; ?>>
                        <circle class="map-pin-hit" r="18"/><circle class="map-pin-spot" r="8"/><circle class="map-pin-center" r="2.5"/>
                    </g>
                    <?php endforeach; ?>
                </svg>
                <div class="map-zoom" data-map-control>
                    <button type="button" aria-label="지도 확대" data-map-zoom="in">+</button>
                    <button type="button" aria-label="지도 축소" data-map-zoom="out">−</button>
                </div>
                <div class="map-compass" aria-hidden="true"><span>↑</span> N</div>
            </div>
            <div class="map-legend">
                <span><i class="map-legend-point" aria-hidden="true"></i> 건물 위치 확인</span>
                <span><i class="map-legend-region" aria-hidden="true"></i> 지역별 창구 수</span>
            </div>
            <p class="map-attribution">시·도 경계 <a href="<?php echo $escape(LABOR_MAP_SOURCE); ?>">geoBoundaries / Natural Earth</a> · <a href="https://www.naturalearthdata.com/about/terms-of-use/">공개 도메인</a>
            <?php if ($hasOsmPoints || $hasOverturePoints): ?><br>일부 건물 좌표
                <?php if ($hasOsmPoints): ?><a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors</a><?php endif; ?>
                <?php if ($hasOverturePoints): ?><a href="https://docs.overturemaps.org/attribution/">Overture Maps Foundation</a><?php endif; ?>
            <?php endif; ?>
            <br>공개 건물 좌표가 있는 곳을 점으로 표시합니다.</p>
        </div>
        <section class="map-results" id="map-results" aria-labelledby="map-results-title">
            <div class="map-results-top">
                <div class="map-panel-heading">
                    <h2 id="map-results-title" tabindex="-1">상담·신고처 <span data-map-count><?php echo $initialCount; ?></span>곳</h2>
                    <?php if (!$embedded): ?>
                    <button class="map-text-button map-nearby" type="button" data-map-nearby data-map-control aria-expanded="false" aria-controls="map-location-consent"><span aria-hidden="true">◎</span> 가까운 순</button>
                    <?php else: ?>
                    <a class="map-text-button" href="<?php echo $escape(url('map')); ?>" target="_blank" rel="noopener noreferrer">위치로 찾기 ↗</a>
                    <?php endif; ?>
                </div>
                <p class="map-results-scope" data-map-scope><?php echo $escape($initialScope); ?></p>
                <?php if (!$embedded): ?>
                <div class="map-location-consent" id="map-location-consent" hidden>
                    <p>현재 위치로 방문 지점까지의 직선거리를 계산합니다. 위치는 기기에서만 사용하며 이 화면을 닫으면 사라집니다.</p>
                    <button class="map-action map-action-primary" type="button" data-map-locate>동의하고 거리 계산</button>
                    <button class="map-text-button" type="button" data-map-location-cancel>취소</button>
                </div>
                <?php endif; ?>
                <p class="map-location-status" data-map-location-status role="status" hidden></p>
            </div>
            <div class="map-empty" data-map-empty hidden>
                <h3>조건에 맞는 상담처가 없어요.</h3>
                <p>가까운 시·군·구 이름이나 기관 이름 일부로 찾아보세요.</p>
                <button class="map-action" type="button" data-map-clear>검색·필터 초기화</button>
            </div>
            <div class="map-result-list" data-map-list>
                <?php foreach ($catalog as $entry): require __DIR__ . '/result.php'; endforeach; ?>
            </div>
            <div class="map-pagination" data-map-pagination hidden>
                <button type="button" class="map-action" data-map-more>상담처 더 보기</button>
            </div>
        </section>
    </div>
    <p class="sr-only" data-map-announcement role="status"></p>
</section>
<script src="<?php echo $escape(assetUrl('assets/js/labor-map.js')); ?>" defer></script>
