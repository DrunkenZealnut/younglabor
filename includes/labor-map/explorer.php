<?php
$regions = $regions ?? laborMapRegions();
$baseline = laborMapOrganizations();
$topics = laborMapTopics();
$orgTypes = laborMapOrgTypes();
$embedded = $embedded ?? false;
$externalTarget = $embedded ? ' target="_blank" rel="noopener noreferrer"' : ' rel="noreferrer"';
$reviewedOffices = laborMapOffices($baseline);
[$catalog, $offices] = laborMapWithReviewedVisits($baseline, $reviewedOffices);
$catalog = laborMapWithSigungu($catalog, $offices);
$catalog = array_filter($catalog, static fn ($entry) => $entry['channel'] !== 'office' || isset($offices[$entry['id']]));
$resultLabel = in_array('office', array_column($catalog, 'channel'), true) ? '기관' : '상담·신고처';
$googleAvailable = !$embedded && ($googleAvailable ?? false);
$geocodingMode = $googleAvailable ? ($geocodingMode ?? null) : null;
$geocoding = match ($geocodingMode) {
    'browser' => laborMapBrowserGeocodingCandidates($baseline, $reviewedOffices),
    'server' => laborMapGeocodingApproved(laborMapGeocodingDirectory(), $baseline),
    default => [],
};
$initial = $initial ?? laborMapInitialFilters($_GET, $regions);
$escape = 'publicEscape';
$counts = array_fill_keys(array_keys($regions), 0);
$topicCounts = ['' => 0] + array_fill_keys(array_keys($topics), 0);
$orgCounts = ['' => 0] + array_fill_keys(array_keys($orgTypes), 0);
$initialCount = 0;
$national = [];
$initialSigungu = $initial['sigungu'] ?? '';
$initialOrg = $initial['org'] ?? '';
$initialVisitOnly = ($initial['visit'] ?? '') === 'confirmed';
$initialScopeParts = [
    trim(($regions[$initial['region']]['name'] ?? '전국') . ' ' . $initialSigungu),
    $topics[$initial['topic']] ?? '모든 상황',
];
if ($initialOrg !== '' && isset($orgTypes[$initialOrg])) {
    $initialScopeParts[] = $orgTypes[$initialOrg]['label'];
}
if ($initialVisitOnly) {
    $initialScopeParts[] = '방문 확인';
}
$initialScope = implode(' · ', $initialScopeParts);
$hasOsmPoints = false;
$hasOverturePoints = false;
$hasOvertureBuildings = false;
$hasFoursquarePoints = false;
foreach ($catalog as $entry) {
    $license = $entry['point']['license'] ?? $offices[$entry['id']]['point']['license'] ?? '';
    $hasOsmPoints = $hasOsmPoints || str_starts_with($license, 'ODbL');
    $hasOverturePoints = $hasOverturePoints || str_contains($license, 'Overture Maps Foundation');
    $hasOvertureBuildings = $hasOvertureBuildings || str_contains($license, 'Overture Maps Foundation Buildings');
    $hasFoursquarePoints = $hasFoursquarePoints || str_contains($license, 'Foursquare');
    if ($entry['regions'] === []) {
        $national[] = $entry;
        continue;
    }
    if (laborMapMatchesInitialFilters($entry, $initial)) {
        $initialCount++;
    }
    $matchesRegionSigunguVisit = ($initial['region'] === '' || in_array($initial['region'], $entry['regions'], true))
        && ($initialSigungu === '' || ($entry['sigungu'] ?? '') === $initial['region'] . ':' . $initialSigungu)
        && (!$initialVisitOnly || $entry['visit'] === 'confirmed');
    if ($matchesRegionSigunguVisit && ($initialOrg === '' || $entry['orgType'] === $initialOrg)) {
        $topicCounts['']++;
        foreach ($entry['topics'] as $topicKey) {
            if (isset($topicCounts[$topicKey])) {
                $topicCounts[$topicKey]++;
            }
        }
    }
    if ($matchesRegionSigunguVisit && ($initial['topic'] === '' || in_array($initial['topic'], $entry['topics'], true))) {
        $orgCounts['']++;
        if (isset($orgCounts[$entry['orgType']])) {
            $orgCounts[$entry['orgType']]++;
        }
    }
    if ((!$initial['topic'] || in_array($initial['topic'], $entry['topics'], true))
        && ($initialOrg === '' || $entry['orgType'] === $initialOrg)
        && (!$initialVisitOnly || $entry['visit'] === 'confirmed')) {
        foreach ($entry['regions'] as $region) {
            $counts[$region]++;
        }
    }
}
$searchExamples = ['서울 산재', '퇴직금', '부당해고', '갑질', '알바', '외국인', '민주노총'];
?>
<style><?php echo laborMapOrgTypeCss(); ?></style>
<section class="container map-explorer" aria-label="노동인권 기관 찾기" data-map-explorer data-result-label="<?php echo $resultLabel; ?>"
    data-region="<?php echo $escape($initial['region']); ?>" data-sigungu="<?php echo $escape($initialSigungu); ?>" data-topic="<?php echo $escape($initial['topic']); ?>"
    data-org="<?php echo $escape($initialOrg); ?>"
    data-view="<?php echo $escape($initial['view']); ?>"<?php if ($embedded): ?> data-embedded<?php endif; ?>>
    <div class="map-filters" data-map-control>
        <div class="map-search-line">
            <div class="map-search-field">
                <label for="map-search">지역·상황·기관 검색</label>
                <div class="map-search-input">
                    <span class="map-search-icon" aria-hidden="true"></span>
                    <input type="search" id="map-search" placeholder="예: 서울 임금체불, 수원 외국인, 부당해고, 민주노총" maxlength="100" autocomplete="off">
                    <button type="button" class="map-search-clear" data-map-search-clear aria-label="검색어 지우기" hidden><span aria-hidden="true">×</span></button>
                </div>
                <?php if (!$embedded): ?>
                <div class="map-search-examples" aria-label="추천 검색어">
                    <span class="map-search-examples-label">예시</span>
                    <?php foreach ($searchExamples as $example): ?>
                    <button type="button" class="map-example-chip" data-map-search-example="<?php echo $escape($example); ?>"><?php echo $escape($example); ?></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="map-region-pair" role="group" aria-label="지역 선택">
                <div>
                    <label for="map-region">시·도</label>
                    <select id="map-region" data-map-region data-map-area-region>
                        <option value="" data-label="전국">전국</option>
                        <?php foreach ($regions as $code => $region): ?>
                        <option value="<?php echo $escape((string) $code); ?>" data-label="<?php echo $escape($region['name']); ?>"<?php if ((string) $code === $initial['region']): ?> selected<?php endif; ?>><?php echo $escape($region['name'] . ' ' . $counts[$code] . '곳'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="map-sigungu">시·군·구</label>
                    <select id="map-sigungu" data-map-sigungu data-map-area-sigungu disabled><option value="">시·도 먼저 선택</option></select>
                </div>
            </div>
        </div>
        <fieldset class="map-topic-picker">
            <legend>어떤 도움이 필요한가요?</legend>
            <div class="map-topic-buttons">
                <?php foreach (['' => '모든 상황'] + $topics as $key => $topic): ?>
                <button type="button" data-topic="<?php echo $escape($key); ?>" data-label="<?php echo $escape($topic); ?>" aria-pressed="<?php echo $key === $initial['topic'] ? 'true' : 'false'; ?>"<?php if (($topicCounts[$key] ?? 0) === 0 && $key !== $initial['topic']): ?> data-empty="true"<?php endif; ?>><span class="map-filter-label"><?php echo $escape($topic); ?></span><span class="map-filter-count" data-topic-count><?php echo (int) ($topicCounts[$key] ?? 0); ?></span></button>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php if ($embedded): ?>
        <div class="map-filter-footer map-filter-footer-embedded">
            <label class="map-visit-filter"><input type="checkbox" data-map-visit-only<?php if ($initialVisitOnly): ?> checked<?php endif; ?>> 방문이 확인된 곳만</label>
            <details class="map-extra-filters" data-map-extra-filters<?php if ($initialOrg !== ''): ?> open<?php endif; ?>>
                <summary>상세 필터 · 기관 성격<?php if ($initialOrg !== '' && isset($orgTypes[$initialOrg])): ?> <span class="map-extra-badge" data-map-extra-badge><?php echo $escape($orgTypes[$initialOrg]['label']); ?></span><?php else: ?><span class="map-extra-badge" data-map-extra-badge hidden></span><?php endif; ?></summary>
                <fieldset class="map-org-picker">
                    <legend class="sr-only">기관 성격으로 거르기</legend>
                    <div class="map-org-buttons">
                        <button type="button" data-org-filter="" data-label="전체 성격" aria-pressed="<?php echo $initialOrg === '' ? 'true' : 'false'; ?>"><span class="map-filter-label">전체 성격</span><span class="map-filter-count" data-org-count><?php echo (int) $orgCounts['']; ?></span></button>
                        <?php foreach ($orgTypes as $key => $type): ?>
                        <button type="button" data-org-filter="<?php echo $escape($key); ?>" data-org-type="<?php echo $escape($key); ?>" data-label="<?php echo $escape($type['label']); ?>" aria-pressed="<?php echo $key === $initialOrg ? 'true' : 'false'; ?>"<?php if (($orgCounts[$key] ?? 0) === 0 && $key !== $initialOrg): ?> data-empty="true"<?php endif; ?>><i class="map-org-swatch" aria-hidden="true"></i><span class="map-filter-label"><?php echo $escape($type['label']); ?></span><span class="map-filter-count" data-org-count><?php echo (int) ($orgCounts[$key] ?? 0); ?></span></button>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            </details>
        </div>
        <?php else: ?>
        <div class="map-org-row">
            <fieldset class="map-org-picker">
                <legend>기관 성격</legend>
                <div class="map-org-buttons">
                    <button type="button" data-org-filter="" data-label="전체 성격" aria-pressed="<?php echo $initialOrg === '' ? 'true' : 'false'; ?>"><span class="map-filter-label">전체 성격</span><span class="map-filter-count" data-org-count><?php echo (int) $orgCounts['']; ?></span></button>
                    <?php foreach ($orgTypes as $key => $type): ?>
                    <button type="button" data-org-filter="<?php echo $escape($key); ?>" data-org-type="<?php echo $escape($key); ?>" data-label="<?php echo $escape($type['label']); ?>" aria-pressed="<?php echo $key === $initialOrg ? 'true' : 'false'; ?>"<?php if (($orgCounts[$key] ?? 0) === 0 && $key !== $initialOrg): ?> data-empty="true"<?php endif; ?>><i class="map-org-swatch" aria-hidden="true"></i><span class="map-filter-label"><?php echo $escape($type['label']); ?></span><span class="map-filter-count" data-org-count><?php echo (int) ($orgCounts[$key] ?? 0); ?></span></button>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <label class="map-visit-filter"><input type="checkbox" data-map-visit-only<?php if ($initialVisitOnly): ?> checked<?php endif; ?>> 방문이 확인된 곳만</label>
        </div>
        <?php endif; ?>
        <div class="map-active-filters" data-map-active-filters role="region" aria-label="적용 중인 검색·필터 조건" hidden>
            <div class="map-active-head">
                <span class="map-active-summary" data-map-active-summary></span>
                <button type="button" class="map-action map-active-reset" data-map-reset-all>조건 모두 초기화</button>
            </div>
            <div class="map-active-chips" data-map-active-chips></div>
        </div>
    </div>
    <noscript><p class="map-noscript">아래 목록에서 <?php echo $resultLabel; ?> 정보를 펼칠 수 있습니다. 검색, 상황 필터와 지도 조작에는 자바스크립트가 필요합니다.</p></noscript>
    <div class="map-view-actions" data-map-control>
        <button type="button" class="map-text-button" data-map-view-toggle aria-controls="map-visual">지도 접고 목록 보기</button>
        <a href="#map-results" data-map-skip><?php echo $resultLabel; ?> 목록으로 <span aria-hidden="true">↓</span></a>
    </div>
    <div class="map-layout"<?php if ($initial['view'] === 'list'): ?> data-list-view<?php endif; ?>>
        <div class="map-visual" id="map-visual">
            <div class="map-panel-heading">
                <h2 data-map-title tabindex="-1"><?php echo $escape(isset($regions[$initial['region']]) ? trim($regions[$initial['region']]['label'] . ' ' . $initialSigungu) . ' 지도' : '전국 지도'); ?></h2>
                <div class="map-camera-actions" data-map-control>
                    <?php if ($geocoding): ?><button class="map-text-button" type="button" data-map-provider hidden>자체 지도 보기</button><?php endif; ?>
                    <button class="map-text-button" type="button" data-map-refit hidden>지역 맞추기</button>
                    <button class="map-text-button" type="button" data-map-reset>전국 보기</button>
                </div>
            </div>
            <p class="map-pin-summary" data-map-pin-summary hidden></p>
            <?php if ($googleAvailable): ?>
            <p class="map-selection-help map-google-disclosure" data-map-control>지역을 열면 Google 지도에 연결돼요.<?php if ($geocoding): ?> 확인된 기관의 공개 장소 ID로 건물이나 단지 위치를 조회해요.<?php endif; ?> <a href="<?php echo $escape(url('privacy') . '#labor-map-google'); ?>">청쎈 개인정보 안내</a> · <a href="https://www.google.com/intl/ko/policies/privacy/" rel="noreferrer">Google 개인정보처리방침</a> · <a href="https://www.google.com/intl/ko/help/terms_maps/" rel="noreferrer">지도 이용약관</a></p>
            <p class="map-selection-help map-google-status" role="status" data-map-google-status hidden></p>
            <?php if ($geocoding): ?>
            <div class="map-selection-help map-google-status" data-map-geocoding-status hidden>
                <p role="status" data-map-geocoding-message></p>
                <button class="map-text-button" type="button" data-map-geocoding-retry hidden>누락된 위치 다시 조회</button>
            </div>
            <?php endif; ?>
            <?php endif; ?>
            <div class="map-canvas">
                <div data-map-native>
                <p id="map-keyboard-help" class="sr-only">확대 후 화살표 키로 지도를 이동할 수 있습니다. Tab 키로 지역과 지도에 표시된 장소를 선택하세요.</p>
                <svg class="map-geography" viewBox="0 0 720 645" aria-label="대한민국 시·도와 표시된 장소" aria-describedby="map-keyboard-help" data-map-svg<?php if ($initial['region']): ?> data-show-pins<?php endif; ?>>
                    <defs>
                        <pattern id="map-grid" width="52" height="52" patternUnits="userSpaceOnUse"><path d="M52 0H0V52" fill="none" stroke="#d7d1e8" stroke-width="1"/></pattern>
                        <clipPath id="map-pin-clip-circle"><circle cx="0" cy="0" r="11"/></clipPath>
                        <clipPath id="map-pin-clip-square"><rect x="-11" y="-11" width="22" height="22" rx="3"/></clipPath>
                    </defs>
                    <rect width="720" height="645" fill="url(#map-grid)" aria-hidden="true"/>
                    <g class="map-water-labels" aria-hidden="true">
                        <text x="118" y="328">서해</text><text x="555" y="199">동해</text><text x="390" y="572">남해</text>
                    </g>
                    <?php foreach ($regions as $code => $region): ?>
                    <path class="map-boundary<?php echo (string) $code === $initial['region'] ? ' is-active' : ''; ?>" data-map-boundary="<?php echo $escape((string) $code); ?>" data-density="<?php echo laborMapDensity($counts[$code]); ?>" d="<?php echo $escape($region['path']); ?>" fill-rule="evenodd" aria-hidden="true"/>
                    <?php endforeach; ?>
                    <g class="map-region-labels">
                        <?php foreach ($regions as $region): if (!isset($region['anchorAt'])) continue; ?>
                        <line class="map-region-leader" x1="<?php echo $region['anchorAt'][0]; ?>" y1="<?php echo $region['anchorAt'][1]; ?>"
                            x2="<?php echo $region['labelAt'][0]; ?>" y2="<?php echo $region['labelAt'][1]; ?>" aria-hidden="true"/>
                        <?php endforeach; ?>
                        <?php foreach ($regions as $code => $region):
                            [$x, $y] = $region['labelAt'];
                            [$anchorX, $anchorY] = $region['anchorAt'] ?? $region['labelAt']; ?>
                        <g class="map-region-button" transform="translate(<?php echo $x . ' ' . $y; ?>)" data-map-region-button="<?php echo $escape((string) $code); ?>"
                            data-x="<?php echo $anchorX; ?>" data-y="<?php echo $anchorY; ?>" data-label="<?php echo $escape($region['name']); ?>" aria-label="<?php echo $escape($region['name'] . ' ' . $counts[$code] . '곳'); ?>">
                            <g data-map-region-symbol>
                                <rect x="-32" y="-14" width="64" height="28" rx="2"/>
                                <text y="0" dy=".35em" text-anchor="middle"><?php echo $escape($region['label']); ?><tspan data-map-region-count><?php echo ' ' . $counts[$code]; ?></tspan></text>
                            </g>
                        </g>
                        <?php endforeach; ?>
                    </g>
                    <?php foreach ($catalog as $entry):
                        $office = $offices[$entry['id']] ?? null;
                        $mapPoint = $entry['point'] ?? $office['point'] ?? null;
                        if ($mapPoint === null) continue;
                        [$x, $y] = laborMapProject($mapPoint['lat'], $mapPoint['lon']);
                        $pinRegion = laborMapPinRegion($entry, $office);
                        $locationEntry = $pinRegion !== '' ? array_replace($entry, ['regions' => [$pinRegion]]) : $entry;
                        $logoPath = $entry['logo'] !== '' ? laborMapLogoRelativePath($entry['logo']) : null;
                        $pinLabel = $entry['name'] . ' (' . laborMapOrgTypes()[$entry['orgType']]['label'] . ')' . ($office ? ' 사무실 주소 · 방문 전 확인' : ' 방문 지점'); ?>
                    <g class="map-pin" transform="translate(<?php echo $x . ' ' . $y; ?>)" data-map-pin="<?php echo $escape($entry['id']); ?>"
                        data-x="<?php echo $x; ?>" data-y="<?php echo $y; ?>" aria-label="<?php echo $escape($pinLabel); ?>" data-org-type="<?php echo $escape($entry['orgType']); ?>"
                        <?php if ($logoPath !== null): ?>data-pin-logo="<?php echo $escape(assetUrl($logoPath)); ?>"<?php endif; ?>
                        <?php if ($office): ?>data-pin-kind="office"<?php endif; ?>
                        <?php if (isset($mapPoint['accuracy'])): ?>data-pin-accuracy="<?php echo $escape($mapPoint['accuracy']); ?>"<?php endif; ?>
                        <?php if (!laborMapMatchesInitialFilters($locationEntry, $initial)): ?> hidden<?php endif; ?>>
                        <g data-map-pin-symbol>
                            <circle class="map-pin-hit" r="22"/>
                            <circle class="map-pin-focus-halo" r="16"/>
                            <circle class="map-pin-focus" r="16"/>
                            <g class="map-pin-visual" data-map-pin-visual>
                                <circle class="map-pin-select-outer map-pin-spot-select" r="17"/>
                                <circle class="map-pin-select-inner map-pin-spot-select" r="14.5"/>
                                <rect class="map-pin-select-outer map-pin-square-select" x="-17" y="-17" width="34" height="34" rx="5"/>
                                <rect class="map-pin-select-inner map-pin-square-select" x="-14.5" y="-14.5" width="29" height="29" rx="4"/>
                                <circle class="map-pin-edge map-pin-spot-edge" r="12"/>
                                <rect class="map-pin-edge map-pin-square-edge" x="-12" y="-12" width="24" height="24" rx="3"/>
                                <circle class="map-pin-spot" r="10"/>
                                <rect class="map-pin-square" x="-10" y="-10" width="20" height="20" rx="2"/>
                                <g class="map-pin-mix" data-map-pin-mix aria-hidden="true"></g>
                                <circle class="map-pin-center" r="2.5"/>
                                <text class="map-pin-count" text-anchor="middle" dy=".35em" aria-hidden="true"></text>
                            </g>
                        </g>
                    </g>
                    <?php endforeach; ?>
                </svg>
                <div class="map-zoom" data-map-control>
                    <button type="button" aria-label="지도 확대" data-map-zoom="in">+</button>
                    <button type="button" aria-label="지도 축소" data-map-zoom="out">−</button>
                </div>
                <div class="map-compass" aria-hidden="true"><span>↑</span> N</div>
                <div class="map-pin-tooltip" data-map-tooltip aria-hidden="true" hidden></div>
                </div>
                <?php if ($googleAvailable): ?>
                <div class="map-google-layer" data-map-google-src="<?php echo $escape(url('map/google')); ?>"<?php if ($geocoding && $geocodingMode === 'server'): ?> data-map-google-lookup="<?php echo $escape(url('map/geocode')); ?>"<?php elseif ($geocoding): ?> data-map-browser-geocoding<?php endif; ?> inert></div>
                <?php endif; ?>
            </div>
            <section class="map-selected-card" data-map-selected-card aria-labelledby="map-selected-name" hidden>
                <div class="map-selected-topbar">
                    <div class="map-selected-kicker">
                        <span class="map-selected-dot" aria-hidden="true"></span>
                        <span>선택된 기관</span>
                        <span class="map-selected-locality" data-map-selected-locality></span>
                    </div>
                    <button type="button" class="map-selected-close" data-map-selected-close aria-label="선택된 기관 닫기">
                        <span aria-hidden="true">×</span><span>닫기</span>
                    </button>
                </div>
                <div class="map-selected-main">
                    <div class="map-selected-head">
                        <span class="map-selected-logo-wrap" data-map-selected-logo-wrap hidden>
                            <img class="map-selected-logo" data-map-selected-logo alt="" width="48" height="48" decoding="async">
                        </span>
                        <div class="map-selected-title-block">
                            <div class="map-selected-badges" data-map-selected-badges></div>
                            <h3 class="map-selected-name" id="map-selected-name" data-map-selected-name tabindex="-1"></h3>
                            <p class="map-selected-jurisdiction" data-map-selected-jurisdiction hidden></p>
                        </div>
                    </div>
                    <div class="map-selected-phones" data-map-selected-phones hidden></div>
                    <p class="map-selected-topic" data-map-selected-topic hidden></p>
                    <dl class="map-selected-facts" data-map-selected-facts hidden></dl>
                    <div class="map-selected-actions">
                        <a class="map-action map-action-official" data-map-selected-info target="_blank" rel="noopener noreferrer" hidden>기관 공식 안내 열기 <span aria-hidden="true">↗</span></a>
                        <button type="button" class="map-action" data-map-selected-detail>상세 정보 펼치기 <span aria-hidden="true">↓</span></button>
                    </div>
                </div>
            </section>
            <div class="map-cluster-dock" data-map-cluster-dock hidden>
                <p class="map-cluster-dock-text" data-map-cluster-dock-text></p>
                <div class="map-cluster-dock-actions">
                    <button type="button" class="map-action map-action-primary" data-map-cluster-jump>목록 보기 <span aria-hidden="true">↓</span></button>
                    <button type="button" class="map-text-button" data-map-cluster-clear>전체 목록 보기</button>
                </div>
            </div>
            <div class="map-pin-choices" data-map-pin-choices hidden>
                <p>가까이 있는 장소 중 하나를 선택하세요.</p>
                <div data-map-pin-options></div>
            </div>
            <div class="map-legend">
                <ul class="map-org-legend" aria-label="핀 색 · 기관 성격">
                    <?php foreach (laborMapOrgTypes() as $key => $type): ?>
                    <li data-org-type="<?php echo $escape($key); ?>"><i class="map-org-swatch" aria-hidden="true"></i><?php echo $escape($type['label']); ?></li>
                    <?php endforeach; ?>
                    <li><i class="map-org-swatch map-org-swatch-mix" aria-hidden="true"></i>섞인 묶음(고리는 비율)</li>
                </ul>
                <div class="map-density-legend" aria-label="지역별 창구 수">
                    <span>창구 수</span>
                    <span><i data-density="0" aria-hidden="true"></i> 0</span>
                    <span><i data-density="1" aria-hidden="true"></i> 1~9</span>
                    <span><i data-density="2" aria-hidden="true"></i> 10~19</span>
                    <span><i data-density="3" aria-hidden="true"></i> 20곳 이상</span>
                </div>
                <span><i class="map-legend-point" aria-hidden="true"></i> 방문이 확인된 장소</span>
                <?php if ($offices): ?>
                <span data-map-office-legend hidden><i class="map-legend-office" aria-hidden="true"></i> 사무실 주소 · 방문 전 확인</span>
                <?php endif; ?>
            </div>
            <p class="map-selection-help" data-map-control>지역을 누르면 확대되어 확인된 건물을 볼 수 있어요. 숫자가 표시된 핀을 누르면 해당 위치의 <?php echo $resultLabel; ?> 목록이 먼저 열리고 지도가 확대돼요.</p>
            <div class="map-region-grid" role="group" aria-label="시·도별 창구 수" data-map-control>
                <?php foreach ($regions as $code => $region): ?>
                <button class="map-region-chip" type="button" data-map-region-button="<?php echo $escape((string) $code); ?>"
                    data-label="<?php echo $escape($region['name']); ?>" aria-pressed="<?php echo (string) $code === $initial['region'] ? 'true' : 'false'; ?>">
                    <?php echo $escape($region['label']); ?><span data-map-region-count><?php echo $counts[$code]; ?></span>
                </button>
                <?php endforeach; ?>
            </div>
            <p class="map-attribution">시·도 경계 <a href="<?php echo $escape(LABOR_MAP_SOURCE); ?>"<?php echo $externalTarget; ?>>geoBoundaries / Natural Earth</a> · <a href="https://www.naturalearthdata.com/about/terms-of-use/"<?php echo $externalTarget; ?>>공개 도메인</a>
            <?php if ($hasOsmPoints || $hasOverturePoints): ?><br>일부 건물 좌표
                <?php if ($hasOsmPoints): ?><a href="https://www.openstreetmap.org/copyright"<?php echo $externalTarget; ?>>© OpenStreetMap contributors</a> (<a href="https://opendatacommons.org/licenses/odbl/1-0/"<?php echo $externalTarget; ?>>ODbL 1.0</a>)<?php endif; ?>
                <?php if ($hasOverturePoints): ?><?php if ($hasOsmPoints): ?> · <?php endif; ?><a href="https://docs.overturemaps.org/attribution/"<?php echo $externalTarget; ?>>Overture Maps Foundation</a> (<a href="<?php echo $escape(url('assets/licenses/CDLA-Permissive-2.0.txt')); ?>"<?php echo $externalTarget; ?>>CDLA-Permissive-2.0</a>)<?php endif; ?>
                <?php if ($hasFoursquarePoints): ?> · <a href="https://opensource.foursquare.com/places-notice-txt/"<?php echo $externalTarget; ?>>Foursquare Labs, Inc.</a> (<a href="<?php echo $escape(url('assets/licenses/Apache-2.0.txt')); ?>"<?php echo $externalTarget; ?>>Apache-2.0</a> · <a href="<?php echo $escape(url('assets/licenses/Foursquare-OS-Places-NOTICE.txt')); ?>"<?php echo $externalTarget; ?>>NOTICE</a>)<?php endif; ?>
                <?php if ($hasOvertureBuildings): ?>
                <br><a href="https://docs.overturemaps.org/attribution/#buildings"<?php echo $externalTarget; ?>>Overture Maps Foundation Buildings</a>
                · <a href="https://opendatacommons.org/licenses/odbl/1-0/"<?php echo $externalTarget; ?>>ODbL 1.0</a>
                · <a href="https://doi.org/10.5281/zenodo.8174931"<?php echo $externalTarget; ?>>Qian Shi et al.</a>
                · <a href="https://creativecommons.org/licenses/by/4.0/"<?php echo $externalTarget; ?>>CC BY 4.0</a>
                <?php endif; ?>
            <?php endif; ?>
            </p>
        </div>
        <section class="map-results" id="map-results" aria-labelledby="map-results-title">
            <div class="map-results-top">
                <div class="map-panel-heading">
                    <h2 id="map-results-title" tabindex="-1">지역 <?php echo $resultLabel; ?> <span data-map-count><?php echo $initialCount; ?></span>곳</h2>
                    <?php if (!$embedded): ?>
                    <button class="map-text-button map-nearby" type="button" data-map-nearby data-map-control aria-expanded="false" aria-controls="map-location-consent"><span aria-hidden="true">◎</span> 가까운 순</button>
                    <?php else: ?>
                    <a class="map-text-button" href="<?php echo $escape($fullMapUrl); ?>" data-map-full-link target="_blank" rel="noopener noreferrer">위치로 찾기 ↗</a>
                    <?php endif; ?>
                </div>
                <p class="map-results-scope" data-map-scope><?php echo $escape($initialScope); ?></p>
                <p class="map-sigungu-note" data-map-sigungu-note hidden></p>
                <div class="map-cluster-banner" data-map-cluster-banner hidden>
                    <div class="map-cluster-banner-copy">
                        <strong data-map-cluster-title></strong>
                        <span data-map-cluster-subtitle></span>
                    </div>
                    <button type="button" class="map-action" data-map-cluster-clear>전체 목록 보기</button>
                </div>
                <?php if (!$embedded): ?>
                <div class="map-location-consent" id="map-location-consent" hidden>
                    <p>현재 위치로 방문이 확인된 건물까지의 직선거리를 계산합니다. 위치는 기기에서만 사용하며 이 화면을 닫으면 사라집니다.</p>
                    <button class="map-action map-action-primary" type="button" data-map-locate>동의하고 거리 계산</button>
                    <button class="map-text-button" type="button" data-map-location-cancel>취소</button>
                </div>
                <?php endif; ?>
                <p class="map-location-status" data-map-location-status role="status" hidden></p>
            </div>
            <?php if ($national): ?>
            <section class="map-national" aria-labelledby="map-national-title">
                <h3 id="map-national-title">전국 상담 창구 <span data-map-national-count><?php echo count($national); ?></span>곳</h3>
                <?php foreach ($national as $entry): require __DIR__ . '/result.php'; endforeach; ?>
                <?php if ($embedded && count($national) > 1): ?>
                <div class="map-national-more" data-map-national-more-wrap data-map-control hidden>
                    <button type="button" class="map-text-button" data-map-national-more aria-expanded="false"></button>
                </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>
            <div class="map-empty" data-map-empty hidden>
                <h3 data-map-empty-title>조건에 맞는 지역 창구가 없어요.</h3>
                <p data-map-empty-body>가까운 시·군·구 이름이나 기관 이름 일부로 찾아보세요.</p>
                <div class="map-empty-actions" data-map-empty-actions></div>
                <button class="map-action" type="button" data-map-clear>조건 모두 초기화</button>
            </div>
            <div class="map-result-list" data-map-list>
                <?php foreach ($catalog as $entry): if ($entry['regions']) require __DIR__ . '/result.php'; endforeach; ?>
            </div>
            <div class="map-pagination" data-map-cluster-footer hidden>
                <button type="button" class="map-action" data-map-cluster-clear data-map-cluster-footer-button>전체 목록 보기</button>
            </div>
            <div class="map-pagination" data-map-pagination hidden>
                <button type="button" class="map-action" data-map-more><?php echo $resultLabel; ?> 더 보기</button>
            </div>
        </section>
    </div>
    <p class="sr-only" data-map-announcement role="status"></p>
</section>
<script src="<?php echo $escape(assetUrl('assets/js/labor-map-pins.js')); ?>" defer></script>
<script src="<?php echo $escape(assetUrl('assets/js/labor-map.js')); ?>" defer></script>
