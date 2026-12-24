(() => {
    'use strict';

    function searchKey(value) {
        return value.normalize('NFKC').toLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
    }

    function matches(entry, tokens, region, topic) {
        return (!region || entry.regions.includes(region))
            && (!topic || entry.topics.includes(topic))
            && tokens.every(token => entry.search.includes(token));
    }

    // Unlisted addresses stay in the province total; they are never assigned to a district.
    function sigunguCounts(entries, region) {
        const counts = new Map();
        let unknown = 0;
        for (const entry of entries) {
            if (!entry.regions.includes(region)) continue;
            const [code, name] = entry.sigungu.split(':');
            if (code === region && name) counts.set(name, (counts.get(name) || 0) + 1);
            else unknown++;
        }
        return { counts, unknown };
    }

    function distanceKm(lat, lon, targetLat, targetLon) {
        const rad = Math.PI / 180;
        const a = Math.sin((targetLat - lat) * rad / 2) ** 2
            + Math.cos(lat * rad) * Math.cos(targetLat * rad) * Math.sin((targetLon - lon) * rad / 2) ** 2;
        return 6371 * 2 * Math.asin(Math.min(1, Math.sqrt(a)));
    }

    function distanceOrder(a, b, distances) {
        const aDistance = distances.get(a.id);
        const bDistance = distances.get(b.id);
        if (aDistance === undefined) return bDistance === undefined ? a.order - b.order : 1;
        if (bDistance === undefined) return -1;
        return aDistance - bDistance || a.order - b.order;
    }

    function density(count) {
        return count >= 20 ? 3 : count >= 10 ? 2 : count > 0 ? 1 : 0;
    }

    function resolveDisplayedEntries(filtered, nationalOfficeMatches, activeClusterIds, showing, distances = null) {
        if (!Array.isArray(activeClusterIds) || !activeClusterIds.length) {
            return {
                clusterActive: false,
                items: filtered,
                visibleItems: filtered.slice(0, showing),
                hasMore: showing < filtered.length,
            };
        }
        const available = new Map();
        for (const entry of filtered) available.set(entry.id, entry);
        for (const entry of nationalOfficeMatches) {
            if (!available.has(entry.id)) available.set(entry.id, entry);
        }
        const items = [];
        const seen = new Set();
        for (const id of activeClusterIds) {
            if (seen.has(id) || !available.has(id)) continue;
            seen.add(id);
            items.push(available.get(id));
        }
        if (!items.length) {
            return {
                clusterActive: false,
                items: filtered,
                visibleItems: filtered.slice(0, showing),
                hasMore: showing < filtered.length,
            };
        }
        if (distances) items.sort((a, b) => distanceOrder(a, b, distances));
        return {
            clusterActive: true,
            items,
            visibleItems: items,
            hasMore: false,
        };
    }

    function planPinchCamera(pinch, pair, maxZoom = 200) {
        const nextZoom = Math.max(1, Math.min(maxZoom, pinch.zoom * (pair.dist / pinch.dist)));
        const nextScale = pinch.scale * (nextZoom / pinch.zoom);
        return {
            zoom: nextZoom,
            center: [
                pinch.anchor[0] - (pair.midX - pinch.svgCenter[0]) / nextScale,
                pinch.anchor[1] - (pair.midY - pinch.svgCenter[1]) / nextScale,
            ],
        };
    }

    if (typeof module === 'object' && module.exports) {
        module.exports = { searchKey, matches, sigunguCounts, distanceKm, distanceOrder, density, resolveDisplayedEntries, planPinchCamera };
        return;
    }

    const explorer = document.querySelector('[data-map-explorer]');
    if (!explorer) return;
    const resultLabel = explorer.dataset.resultLabel;
    const find = selector => explorer.querySelector(selector);
    const all = selector => Array.from(explorer.querySelectorAll(selector));
    const search = find('#map-search');
    const regionSelect = find('[data-map-region]');
    const areaRegion = find('[data-map-area-region]');
    const areaSigungu = find('[data-map-area-sigungu]');
    const visitOnly = find('[data-map-visit-only]');
    const national = find('.map-national');
    const nationalCount = find('[data-map-national-count]');
    const nationalMoreWrap = find('[data-map-national-more-wrap]');
    const nationalMoreBtn = find('[data-map-national-more]');
    const results = find('.map-results');
    const list = find('[data-map-list]');
    const svg = find('[data-map-svg]');
    const topicButtons = all('[data-map-control] [data-topic]');
    const regionButtons = all('[data-map-region-button]');
    const svgRegions = Array.from(svg.querySelectorAll('[data-map-region-button]'));
    const boundaries = new Map(all('[data-map-boundary]').map(path => [path.dataset.mapBoundary, path]));
    const pins = new Map(all('[data-map-pin]').map(pin => [pin.dataset.mapPin, pin]));
    function readEntry(element, order) {
        const { entry: id, search: searchable, regions, sigungu = '', topics, lat, lon } = element.dataset;
        return { id, element, order, name: element.querySelector('.map-result-name').textContent,
            search: searchKey(searchable), regions: regions.split(' ').filter(Boolean), sigungu,
            orgType: element.dataset.org, orgLabel: element.dataset.orgLabel,
            topics: topics.split(' ').filter(Boolean), lat: Number(lat), lon: Number(lon),
            visitConfirmed: element.hasAttribute('data-map-visit-confirmed'),
            pinRegion: element.dataset.mapPinRegion || '',
            officeRegion: element.dataset.mapOffice,
            officeOnly: element.hasAttribute('data-map-office-only'),
            googlePin: element.hasAttribute('data-map-google-pin') };
    }
    const entries = Array.from(list.querySelectorAll('[data-entry]'), readEntry);
    const nationalEntries = Array.from(national?.querySelectorAll('[data-entry]') ?? [], readEntry);
    const nationalOffices = nationalEntries.filter(entry => Boolean(entry.officeRegion));
    const entriesById = new Map([...entries, ...nationalEntries].map(entry => [entry.id, entry]));
    const embedded = explorer.hasAttribute('data-embedded');
    const embedShell = explorer.closest('[data-map-embed-shell]');
    const fullMapLinks = embedShell?.querySelectorAll('[data-map-full-link]') ?? [];
    const locationStatus = find('[data-map-location-status]');
    const nearby = find('[data-map-nearby]');
    const consent = find('#map-location-consent');
    const locate = find('[data-map-locate]');
    const zoomIn = find('[data-map-zoom="in"]');
    const zoomOut = find('[data-map-zoom="out"]');
    const layout = find('.map-layout');
    const viewToggle = find('[data-map-view-toggle]');
    const mapTitle = find('[data-map-title]');
    const refit = find('[data-map-refit]');
    const googleLayer = find('[data-map-google-src]');
    const browserGeocoding = googleLayer?.hasAttribute('data-map-browser-geocoding');
    const provider = find('[data-map-provider]');
    const geocodingStatus = find('[data-map-geocoding-status]');
    const geocodingRetry = find('[data-map-geocoding-retry]');
    const nativeLayer = find('[data-map-native]');
    let pinTooltip = find('[data-map-tooltip]');
    if (!pinTooltip && nativeLayer) {
        pinTooltip = document.createElement('div');
        pinTooltip.className = 'map-pin-tooltip';
        pinTooltip.setAttribute('data-map-tooltip', '');
        pinTooltip.setAttribute('aria-hidden', 'true');
        pinTooltip.hidden = true;
        nativeLayer.append(pinTooltip);
    }
    const pinChoices = find('[data-map-pin-choices]');
    const selectedCard = find('[data-map-selected-card]');
    const selectedLocality = find('[data-map-selected-locality]');
    const selectedClose = find('[data-map-selected-close]');
    const selectedLogoWrap = find('[data-map-selected-logo-wrap]');
    const selectedLogo = find('[data-map-selected-logo]');
    const selectedBadges = find('[data-map-selected-badges]');
    const selectedName = find('[data-map-selected-name]');
    const selectedJurisdiction = find('[data-map-selected-jurisdiction]');
    const selectedPhones = find('[data-map-selected-phones]');
    const selectedTopic = find('[data-map-selected-topic]');
    const selectedFacts = find('[data-map-selected-facts]');
    const selectedInfo = find('[data-map-selected-info]');
    const selectedDetail = find('[data-map-selected-detail]');
    const clusterDock = find('[data-map-cluster-dock]');
    const clusterDockText = find('[data-map-cluster-dock-text]');
    const clusterJump = find('[data-map-cluster-jump]');
    const clusterBanner = find('[data-map-cluster-banner]');
    const clusterTitle = find('[data-map-cluster-title]');
    const clusterSubtitle = find('[data-map-cluster-subtitle]');
    const clusterFooter = find('[data-map-cluster-footer]');
    const clusterFooterButton = find('[data-map-cluster-footer-button]');
    const clusterClearButtons = all('[data-map-cluster-clear]');
    const emptyBox = find('[data-map-empty]');
    const emptyTitle = find('[data-map-empty-title]');
    const emptyBody = find('[data-map-empty-body]');
    const resultsTitle = find('#map-results-title');
    const officeLegend = find('[data-map-office-legend]');
    const pageSize = embedded ? 5 : 10;
    const embeddedNationalPreview = 1;
    let nationalExpanded = false;
    const MAX_NATIVE_ZOOM = 200;
    const REGION_FIT_MAX_ZOOM = 10;
    const SIGUNGU_FIT_MAX_ZOOM = 30;
    let region = explorer.dataset.region;
    let sigungu = explorer.dataset.sigungu || '';
    let topic = explorer.dataset.topic;
    let showing = pageSize;
    let filtered = [];
    let visiblePins = [];
    let googleEntries = [];
    let nationalOfficeMatches = [];
    let googleVisibleIds = [];
    let nativeView = '';
    const nativeGroups = new Map();
    const loadedLogos = new Set();
    const failedLogos = new Set();
    let activeClusterIds = null;
    let clusterActiveState = false;
    let selected = null;
    let distances = null;
    let zoom = 1;
    let center = [360, 322.5];
    let isDragging = false;
    let tooltipPinId = null;
    let escapedPinId = null;
    let suppressFocusTooltip = false;
    let lastMousePoint = null;
    let isPointerDown = false;
    let googleFrame;
    let googleState = '';
    let googleSignature;
    let googleCamera = null;
    let googleTimer;
    let useNative = false;
    const googleChannel = 'younglabor-regional-map';
    const googleAccuracy = new Map();
    const googleLookups = new Map();
    let googleCooldown;
    let googleRetryTimer;

    function updateFullMapLinks() {
        if (!fullMapLinks.length) return;
        const target = new URL(embedShell.dataset.mapTarget, window.location.href);
        const filters = new URLSearchParams();
        if (boundaries.has(region)) filters.set('region', region);
        if (sigungu) filters.set('sigungu', sigungu);
        if (topic && topicButtons.some(button => button.dataset.topic === topic)) filters.set('topic', topic);
        if (visitOnly?.checked) filters.set('visit', 'confirmed');
        filters.set('view', layout.hasAttribute('data-list-view') ? 'list' : 'map');
        target.search = filters.toString();
        target.hash = '';
        for (const link of fullMapLinks) link.href = target.href;
    }

    function render(camera = null, options = {}) {
        const tokens = search.value.trim().split(/\s+/).map(searchKey).filter(Boolean);
        const visits = visitOnly?.checked;
        const matchingTopics = entries.filter(entry => (!visits || entry.visitConfirmed) && matches(entry, tokens, '', topic));
        const regional = region ? matchingTopics.filter(entry => entry.regions.includes(region)) : matchingTopics;
        filtered = regional.filter(inSigungu);
        // Keep map grouping stable when the same results are sorted by local distance.
        const nationalMatches = nationalEntries.filter(entry => (!visits || entry.visitConfirmed) && matches(entry, tokens, '', topic));
        nationalOfficeMatches = visits ? [] : nationalMatches.filter(entry => Boolean(entry.officeRegion));
        const regionalNationalOffices = nationalOfficeMatches.filter(entry => entry.officeRegion === region && inSigungu(entry));
        const regionalEntries = [...filtered, ...regionalNationalOffices];
        visiblePins = regionalEntries.filter(entry => pins.has(entry.id) && pinInRegion(entry) && (!entry.officeRegion || canShowOfficePin(entry)));
        googleEntries = regionalEntries.filter(entry => canShowGooglePin(entry) && pinInRegion(entry));
        googleVisibleIds = [...visiblePins, ...googleEntries].map(entry => entry.id);
        if (distances) filtered.sort((a, b) => distanceOrder(a, b, distances));
        if (camera === 'pin') {
            if (activeClusterIds && selected && !activeClusterIds.includes(selected.id)) activeClusterIds = null;
            revealEntry(selected);
        }
        const displayed = resolveDisplayedEntries(filtered, regionalNationalOffices, activeClusterIds, showing, distances);
        if (!displayed.clusterActive && activeClusterIds) activeClusterIds = null;
        clusterActiveState = displayed.clusterActive;
        const visible = new Set(displayed.visibleItems.map(entry => entry.id));
        const displayedSet = new Set(displayed.items.map(entry => entry.id));
        const inClusterList = displayed.clusterActive ? displayedSet : new Set();
        if (national) {
            const visibleNationalMatches = nationalMatches.filter(entry => !inClusterList.has(entry.id));
            const collapseNational = embedded && !nationalExpanded && filtered.length > 0 && visibleNationalMatches.length > embeddedNationalPreview;
            const visibleNationalIds = new Set(
                (collapseNational ? visibleNationalMatches.slice(0, embeddedNationalPreview) : visibleNationalMatches).map(entry => entry.id)
            );
            for (const entry of nationalEntries) {
                if (inClusterList.has(entry.id)) continue;
                if (entry.element.parentElement !== national) {
                    if (nationalMoreWrap) national.insertBefore(entry.element, nationalMoreWrap);
                    else national.append(entry.element);
                }
                entry.element.hidden = displayed.clusterActive || !visibleNationalIds.has(entry.id);
                if (entry.element.hidden) entry.element.open = false;
            }
            if (nationalCount) nationalCount.textContent = visibleNationalMatches.length;
            if (nationalMoreWrap && nationalMoreBtn) {
                const hiddenNational = Math.max(0, visibleNationalMatches.length - embeddedNationalPreview);
                const showToggle = embedded && !displayed.clusterActive && filtered.length > 0 && hiddenNational > 0;
                nationalMoreWrap.hidden = !showToggle;
                if (showToggle) {
                    nationalMoreBtn.setAttribute('aria-expanded', String(nationalExpanded));
                    nationalMoreBtn.textContent = nationalExpanded
                        ? '전국 상담 창구 접기'
                        : '전국 상담 창구 ' + hiddenNational + '곳 더 보기';
                }
            }
            national.hidden = displayed.clusterActive || visibleNationalMatches.length === 0;
        }
        const counts = new Map();
        for (const entry of matchingTopics) {
            for (const code of entry.regions) counts.set(code, (counts.get(code) || 0) + 1);
        }
        const ordered = [...displayed.items, ...entries.filter(entry => !displayedSet.has(entry.id))];
        if (ordered.some((entry, index) => list.children[index] !== entry.element)) {
            list.append(...ordered.map(entry => entry.element));
        }
        if (selected && !visible.has(selected.id) && !( !displayed.clusterActive && nationalMatches.includes(selected))) selected = null;
        for (const entry of entries) {
            entry.element.hidden = !visible.has(entry.id);
            if (entry.element.hidden) entry.element.open = false;
            const badge = entry.element.querySelector('[data-map-distance]');
            const km = distances?.get(entry.id);
            badge.hidden = !distances;
            badge.textContent = km === undefined ? (distances ? '거리 미표시' : '')
                : '직선 약 ' + new Intl.NumberFormat('ko-KR', { maximumFractionDigits: 1 }).format(km) + ' km';
        }
        for (const entry of nationalEntries) {
            if (inClusterList.has(entry.id)) {
                entry.element.hidden = false;
                const badge = entry.element.querySelector('[data-map-distance]');
                if (badge) {
                    badge.hidden = !distances;
                    badge.textContent = distances ? '거리 미표시' : '';
                }
            }
        }
        for (const button of regionButtons) {
            const code = button.dataset.mapRegionButton;
            const count = counts.get(code) || 0;
            button.querySelector('[data-map-region-count]').textContent = ' ' + count;
            button.setAttribute('aria-label', button.dataset.label + ' ' + resultLabel + ' ' + count + '곳');
            button.setAttribute('aria-pressed', String(region === code));
        }
        for (const [code, boundary] of boundaries) {
            boundary.dataset.density = density(counts.get(code) || 0);
            boundary.classList.toggle('is-active', region === code);
        }
        for (const button of topicButtons) button.setAttribute('aria-pressed', String(button.dataset.topic === topic));
        regionSelect.value = region;
        const unknownCount = renderAreas(counts, regional);
        mapTitle.textContent = region
            ? svgRegions.find(button => button.dataset.mapRegionButton === region).dataset.label + (sigungu ? ' ' + sigungu : '') + ' 지도'
            : '전국 지도';
        layout.toggleAttribute('data-regional-view', Boolean(region));
        refit.hidden = !region;
        updatePinSummary();
        const displayedCount = displayed.clusterActive ? displayed.items.length : filtered.length;
        find('[data-map-count]').textContent = displayedCount;
        const visibleNationalCount = national ? national.querySelectorAll('[data-entry]:not([hidden])').length : 0;
        emptyBox.hidden = displayed.clusterActive || filtered.length > 0;
        if (!emptyBox.hidden && emptyTitle && emptyBody) {
            if (visibleNationalCount > 0) {
                emptyTitle.textContent = '조건에 맞는 지역 ' + resultLabel + '은 없지만 전국 상담 창구 ' + visibleNationalCount + '곳이 있어요.';
                emptyBody.textContent = '위 전국 상담 창구를 이용하거나 검색어·필터를 초기화해 보세요.';
            } else {
                emptyTitle.textContent = '조건에 맞는 지역 창구가 없어요.';
                emptyBody.textContent = '가까운 시·군·구 이름이나 기관 이름 일부로 찾아보세요.';
            }
        }
        if (clusterBanner) {
            clusterBanner.hidden = !displayed.clusterActive;
            if (displayed.clusterActive) {
                clusterTitle.textContent = '지도에서 고른 묶음 ' + displayed.items.length + '곳 우선 표시';
                clusterSubtitle.textContent = '전체 ' + filtered.length + '곳 중 선택한 위치의 ' + resultLabel + '만 먼저 보고 있어요.';
            }
        }
        if (clusterDock) {
            clusterDock.hidden = !displayed.clusterActive || Boolean(selected);
            if (displayed.clusterActive) {
                clusterDockText.textContent = '선택한 묶음 ' + displayed.items.length + '곳을 아래 목록에 우선 표시했어요.';
                if (clusterJump) {
                    clusterJump.replaceChildren(
                        document.createTextNode('목록 ' + displayed.items.length + '곳 보기 '),
                        Object.assign(document.createElement('span'), { textContent: '↓', ariaHidden: 'true' }),
                    );
                }
            }
        }
        updateSelectedCard();
        if (clusterFooter) {
            clusterFooter.hidden = !displayed.clusterActive;
            if (displayed.clusterActive && clusterFooterButton) {
                clusterFooterButton.textContent = '전체 목록 보기 (' + filtered.length + '곳)';
            }
        }
        find('[data-map-pagination]').hidden = !displayed.hasMore;
        const scope = [regionSelect.selectedOptions[0].textContent + (sigungu ? ' ' + sigungu : ''), topicButtons.find(button => button.dataset.topic === topic).textContent];
        if (visits) scope.push('방문 확인');
        if (distances) scope.push('방문 거리순');
        if (displayed.clusterActive) scope.push('지도 묶음 ' + displayed.items.length + '곳');
        find('[data-map-scope]').textContent = scope.join(' · ');
        const defaultAnnouncement = displayed.clusterActive
            ? scope.join(' · ') + ' 우선 표시'
            : scope.join(' · ') + ' 지역 ' + resultLabel + ' ' + filtered.length + '곳'
                + (filtered.length === 0 && visibleNationalCount > 0 ? ' · 전국 상담 창구 ' + visibleNationalCount + '곳' : '')
                + (sigungu && unknownCount ? ' · 시·군·구 미확인 ' + unknownCount + '곳은 시·도 전체에 있음' : '');
        find('[data-map-announcement]').textContent = options.announcement || defaultAnnouncement;
        if (distances) {
            reportLocation(filtered.some(entry => distances.has(entry.id))
                ? '방문이 확인된 건물까지의 직선거리로 정렬했어요. 사무실 주소에는 거리를 표시하지 않아요.'
                : '이 검색 결과에는 거리를 계산할 수 있는 방문 장소가 없어요. 다른 지역이나 상황을 선택해 보세요.');
        }
        updateFullMapLinks();
        const view = region ? [region, sigungu, ...visiblePins.map(entry => entry.id)].join('|') : '';
        const viewChanged = view !== nativeView;
        const anchor = camera === 'pin' && pins.has(selected?.id) ? pointOf(pins.get(selected.id)) : null;
        nativeView = view;
        if (camera && googleLayer) googleCamera = camera;
        if (viewChanged || camera === 'region') {
            fitNativeRegion(anchor);
        } else if (anchor) {
            setZoom(zoom, anchor);
        } else {
            drawNativePins();
        }
    }

    function inSigungu(entry) {
        return !sigungu || entry.sigungu === region + ':' + sigungu;
    }

    // Option counts use the active search, topic and visit filters, so each equals its list count.
    function renderAreas(regionCounts, regional) {
        for (const option of areaRegion.querySelectorAll('option')) {
            if (option.value) option.textContent = option.dataset.label + ' ' + (regionCounts.get(option.value) || 0) + '곳';
        }
        areaRegion.value = region;
        const available = Boolean(region) && sigunguCounts(entries, region).counts.size > 0;
        const { counts, unknown } = sigunguCounts(regional, region);
        if (sigungu && !counts.has(sigungu)) counts.set(sigungu, 0);
        const options = available
            ? [['', '전체 ' + regional.length + '곳'], ...[...counts].sort(([a], [b]) => a.localeCompare(b, 'ko'))
                .map(([name, count]) => [name, name + ' ' + count + '곳'])]
            : [['', region ? '구분 없음' : '시·도 먼저 선택']];
        areaSigungu.replaceChildren(...options.map(([value, textContent]) =>
            Object.assign(document.createElement('option'), { value, textContent })));
        areaSigungu.disabled = !available;
        areaSigungu.value = sigungu;
        const note = find('[data-map-sigungu-note]');
        note.hidden = !sigungu;
        note.textContent = sigungu
            ? (unknown ? '주소가 없거나 시·군·구를 확인하지 못한 기관 ' + unknown + '곳은 시·도 전체에서 볼 수 있어요. ' : '')
                + '시·군·구는 기관 소재지 기준이에요. 다른 시·군·구에 있는 기관이 이 지역까지 맡을 수도 있어요.'
            : '';
        return unknown;
    }

    function pinRegionOf(entry) {
        return entry.officeRegion || entry.pinRegion || (entry.regions.length === 1 ? entry.regions[0] : '');
    }

    function pinInRegion(entry) {
        return !region || pinRegionOf(entry) === region;
    }

    function canShowGooglePin(entry) {
        return entry.googlePin && (!entry.officeRegion || canShowOfficePin(entry));
    }

    function canShowOfficePin(entry) {
        return !distances && entry.officeRegion === region;
    }

    function updatePinSummary() {
        const summary = find('[data-map-pin-summary]');
        summary.hidden = !region;
        const googleActive = googleLayer?.classList.contains('is-active');
        const lookup = googleActive ? googleLookups.get(region) : null;
        const resolved = googleActive ? googleEntries.filter(entry => googleAccuracy.has(entry.id)) : [];
        const mapped = [...visiblePins, ...resolved];
        const officeCount = mapped.filter(entry => entry.officeRegion).length;
        const visitCount = mapped.length - officeCount;
        const missing = filtered.length - mapped.filter(entry => entry.regions.length).length;
        if (officeLegend) officeLegend.hidden = !officeCount && !(googleActive && googleEntries.some(entry => entry.officeRegion));
        summary.textContent = region ? '지도에 표시 · 방문 장소 ' + visitCount + '곳'
            + (officeCount ? ' · 사무실 주소 ' + officeCount + '곳' : '')
            + (missing ? ' · ' + missing + '곳은 목록에서 확인할 수 있어요.' : '')
            + (sigungu && !mapped.length ? ' 표시할 핀이 없어 시·도 지도를 보여 드려요.' : '') : '';
        for (const entry of [...filtered, ...nationalOffices]) {
            if (entry.officeRegion && pins.has(entry.id)) {
                entry.element.querySelector('[data-map-show-location]').hidden =
                    Boolean(distances) || (!entry.regions.length && !nationalOfficeMatches.includes(entry));
            }
            if (!entry.googlePin) continue;
            const eligible = googleActive && googleVisibleIds.includes(entry.id);
            const accuracy = eligible ? googleAccuracy.get(entry.id) : null;
            let label = '지도는 지역 단위';
            if (accuracy) label = accuracy === 'complex' ? 'Google 주소 · 단지 위치' : 'Google 주소 · 건물 위치';
            else if (eligible && lookup?.excluded.includes(entry.id)) label = 'Google 위치 미확인';
            else if (eligible && lookup?.status && lookup.status !== 'complete' && (lookup.remaining?.includes(entry.id) ?? true)) {
                label = 'Google 위치 조회 대기';
            }
            const badge = entry.element.querySelector('[data-map-google-accuracy]');
            badge.hidden = Boolean(entry.officeRegion) && !eligible;
            badge.textContent = label;
            entry.element.querySelector('[data-map-show-location]').hidden = !accuracy;
        }
    }

    function syncClusterDock() {
        if (clusterDock) {
            clusterDock.hidden = !clusterActiveState || Boolean(selected);
        }
    }

    function extractSpotlightData(entry) {
        const el = entry.element;
        const locality = el.dataset.locality
            || el.querySelector('.map-summary-meta')?.children?.[0]?.textContent?.trim()
            || '';
        const logo = el.dataset.logo || pins.get(entry.id)?.dataset.pinLogo || '';
        const visitTags = Array.from(el.querySelectorAll('.map-visit-tag')).map(tag => ({
            text: tag.textContent.trim(),
            confirmed: tag.classList.contains('map-visit-tag-confirmed'),
            office: tag.classList.contains('map-office-tag'),
        })).filter(tag => tag.text);
        const phoneLinks = Array.from(el.querySelectorAll('a')).filter(a => (a.getAttribute('href') || '').startsWith('tel:'));
        const phones = phoneLinks.map(a => ({
            href: a.getAttribute('href'),
            label: a.dataset.phoneLabel || '',
            number: a.dataset.phoneNumber || '',
            text: a.textContent.trim(),
            primary: a.classList.contains('map-action-primary'),
        }));
        const visitAddress = el.querySelector('[data-map-field="address"]')?.querySelector('[data-map-address-text]')?.textContent?.trim()
            || el.querySelector('[data-map-field="address"]')?.querySelector('dd')?.textContent?.trim()
            || '';
        const officeAddress = el.querySelector('[data-map-field="office-address"]')?.querySelector('[data-map-address-text]')?.textContent?.trim()
            || '';
        const jurisdiction = el.querySelector('[data-map-field="jurisdiction"]')?.querySelector('dd')?.textContent?.trim() || '';
        const topicText = el.querySelector('.map-result-topics')?.textContent?.trim() || '';
        const hours = el.querySelector('[data-map-field="hours"]')?.querySelector('dd')?.textContent?.trim() || '';
        const cost = el.querySelector('[data-map-field="cost"]')?.querySelector('dd')?.textContent?.trim() || '';
        const infoAnchor = el.querySelector('[data-map-info-link]');
        const infoHref = infoAnchor?.getAttribute('href') || '';
        const infoLabel = infoAnchor?.textContent?.replace(/\s*↗\s*$/, '').trim() || '';
        return {
            locality,
            logo,
            visitTags,
            phones,
            addressLabel: visitAddress ? '방문 주소' : (officeAddress ? '사무실 주소' : ''),
            address: visitAddress || officeAddress,
            jurisdiction,
            topicText,
            hours,
            cost,
            infoHref,
            infoLabel,
        };
    }

    function updateSelectedCard() {
        for (const entry of entries) entry.element.classList.toggle('is-selected', entry === selected);
        for (const entry of nationalEntries) entry.element.classList.toggle('is-selected', entry === selected);
        syncClusterDock();
        if (!selectedCard) return;
        if (!selected) {
            selectedCard.hidden = true;
            return;
        }
        const info = extractSpotlightData(selected);
        if (selectedLocality) {
            selectedLocality.textContent = info.locality ? '· ' + info.locality : '';
        }
        if (selectedLogoWrap && selectedLogo) {
            if (info.logo && !failedLogos.has(info.logo)) {
                if (selectedLogo.getAttribute('src') !== info.logo) selectedLogo.setAttribute('src', info.logo);
                selectedLogoWrap.hidden = false;
            } else {
                selectedLogoWrap.hidden = true;
                selectedLogo.removeAttribute('src');
            }
        }
        if (selectedBadges) {
            const badges = [];
            if (selected.orgType && selected.orgLabel) {
                const orgTag = document.createElement('span');
                orgTag.className = 'map-org-tag map-selected-org-tag';
                orgTag.setAttribute('data-org-type', selected.orgType);
                const swatch = document.createElement('i');
                swatch.className = 'map-org-swatch';
                swatch.setAttribute('aria-hidden', 'true');
                orgTag.append(swatch, document.createTextNode(selected.orgLabel));
                badges.push(orgTag);
            }
            if (info.visitTags.length) {
                for (const tag of info.visitTags) {
                    const chip = document.createElement('span');
                    chip.className = 'map-visit-tag'
                        + (tag.confirmed ? ' map-visit-tag-confirmed' : '')
                        + (tag.office ? ' map-office-tag' : '');
                    chip.textContent = tag.text;
                    badges.push(chip);
                }
            } else if (!selected.visitConfirmed && !selected.officeRegion) {
                const chip = document.createElement('span');
                chip.className = 'map-visit-tag';
                chip.textContent = '전화·온라인 상담';
                badges.push(chip);
            }
            selectedBadges.replaceChildren(...badges);
        }
        if (selectedName) selectedName.textContent = selected.name;
        if (selectedJurisdiction) {
            if (info.jurisdiction) {
                selectedJurisdiction.textContent = '관할 구역 · ' + info.jurisdiction;
                selectedJurisdiction.hidden = false;
            } else {
                selectedJurisdiction.textContent = '';
                selectedJurisdiction.hidden = true;
            }
        }
        if (selectedPhones) {
            if (info.phones.length) {
                const phoneNodes = info.phones.map((phone, index) => {
                    const link = document.createElement('a');
                    link.className = 'map-phone-btn' + (phone.primary || index === 0 ? ' map-phone-btn-primary' : '');
                    link.setAttribute('href', phone.href);
                    if (phone.label && phone.number) {
                        const labelEl = document.createElement('span');
                        labelEl.className = 'map-phone-label';
                        labelEl.textContent = phone.label;
                        const numEl = document.createElement('strong');
                        numEl.className = 'map-phone-number';
                        numEl.textContent = phone.number;
                        link.append(labelEl, numEl);
                    } else {
                        link.textContent = phone.text;
                    }
                    return link;
                });
                selectedPhones.replaceChildren(...phoneNodes);
                selectedPhones.hidden = false;
            } else {
                selectedPhones.replaceChildren();
                selectedPhones.hidden = true;
            }
        }
        if (selectedTopic) {
            const topicSummary = info.topicText
                || (selected.officeOnly ? '사무실 주소가 확인된 기관이에요. 찾아가기 전에 방문 가능 여부를 확인하세요.' : '');
            selectedTopic.textContent = topicSummary;
            selectedTopic.hidden = !topicSummary;
        }
        if (selectedFacts) {
            const rows = [];
            const addFact = (term, value, extraClass = '') => {
                if (!value) return;
                const row = document.createElement('div');
                row.className = 'map-selected-fact' + (extraClass ? ' ' + extraClass : '');
                const dt = document.createElement('dt');
                dt.textContent = term;
                const dd = document.createElement('dd');
                dd.textContent = value;
                row.append(dt, dd);
                rows.push(row);
            };
            if (info.address) {
                addFact(info.addressLabel, info.address, 'map-selected-fact-address');
            } else if (!selected.officeOnly) {
                addFact('이용 방법', '전화·온라인으로 먼저 문의해 주세요.');
            }
            if (!selected.officeOnly) {
                const summaryParts = [];
                if (info.hours) summaryParts.push(info.hours);
                if (info.cost) summaryParts.push('비용: ' + info.cost);
                if (summaryParts.length) {
                    addFact('운영·비용', summaryParts.join(' · '));
                }
            }
            selectedFacts.replaceChildren(...rows);
            selectedFacts.hidden = rows.length === 0;
        }
        if (selectedInfo) {
            if (info.infoHref) {
                selectedInfo.setAttribute('href', info.infoHref);
                selectedInfo.replaceChildren(
                    document.createTextNode((info.infoLabel || '기관 공식 안내') + ' 열기 '),
                    Object.assign(document.createElement('span'), { textContent: '↗', ariaHidden: 'true' }),
                );
                selectedInfo.hidden = false;
            } else {
                selectedInfo.removeAttribute('href');
                selectedInfo.hidden = true;
            }
        }
        if (selectedDetail) {
            selectedDetail.replaceChildren(
                document.createTextNode(selected.element.open ? '목록 상세 위치로 이동 ' : '상세 정보 펼치기 '),
                Object.assign(document.createElement('span'), { textContent: '↓', ariaHidden: 'true' }),
            );
        }
        selectedCard.hidden = false;
    }

    function clearSelection({ focusTarget = false, announce = true } = {}) {
        if (!selected) return;
        const previous = selected;
        selected = null;
        previous.element.open = false;
        updateSelectedCard();
        highlight();
        if (announce) {
            find('[data-map-announcement]').textContent = '선택된 기관 정보를 닫았어요.';
        }
        if (focusTarget) {
            const nativeActive = !googleLayer?.classList.contains('is-active') && !layout.hasAttribute('data-list-view');
            const prevPin = nativeActive ? pins.get(previous.id) : null;
            if (prevPin && !prevPin.hasAttribute('hidden')) {
                suppressFocusTooltip = true;
                try { prevPin.focus({ preventScroll: true }); }
                finally { suppressFocusTooltip = false; }
            } else {
                mapTitle?.focus({ preventScroll: true });
            }
        }
    }

    function highlight() {
        const clusterSet = activeClusterIds ? new Set(activeClusterIds) : null;
        let activePin = null;
        for (const [id, group] of nativeGroups) {
            const active = group.includes(selected?.id);
            const inCluster = Boolean(clusterSet && group.every(member => clusterSet.has(member)));
            const pin = pins.get(id);
            pin.classList.toggle('is-highlighted', active);
            pin.classList.toggle('is-selected', active);
            pin.classList.toggle('is-cluster-member', inCluster && !active);
            pin.setAttribute('aria-pressed', String(active));
            if (active) activePin = pin;
        }
        if (activePin && activePin.parentElement === svg
            && svg.children?.[svg.children.length - 1] !== activePin) {
            const hadFocus = document.activeElement === activePin;
            if (hadFocus) suppressFocusTooltip = true;
            try {
                svg.append(activePin);
                if (hadFocus) activePin.focus({ preventScroll: true });
            } finally {
                if (hadFocus) suppressFocusTooltip = false;
            }
        }
        for (const [code, path] of boundaries) path.classList.toggle('is-highlighted', Boolean(selected?.regions.includes(code)));
        syncGoogle();
    }

    function changeFilters(camera = region ? 'region' : null) {
        showing = pageSize;
        nationalExpanded = false;
        activeClusterIds = null;
        pinChoices.hidden = true;
        render(camera);
    }

    function setRegion(code, entry = null, district = '') {
        const repeated = Boolean(code) && region === code && sigungu === district;
        region = code;
        sigungu = district;
        const reveal = code && (layout.hasAttribute('data-list-view') || window.innerWidth < 800);
        if (!code) setZoom(1);
        if (code) setView(false);
        if (entry) selectEntry(entry);
        const camera = entry ? 'pin' : code ? 'region' : null;
        if (repeated) {
            if (!entry || (activeClusterIds && !activeClusterIds.includes(entry.id))) {
                activeClusterIds = null;
                showing = pageSize;
            }
            pinChoices.hidden = true;
            render(camera);
        } else {
            changeFilters(camera);
        }
        if (code && !entry) {
            if (browserGeocoding) {
                if (repeated) syncGoogle(true);
            } else loadGoogleCoordinates(true);
        }
        if (entry) {
            entry.element.open = true;
            focusMapTitle();
        } else if (reveal) {
            mapTitle.scrollIntoView({ block: 'start' });
        }
    }

    function focusMapTitle() {
        mapTitle.focus({ preventScroll: true });
        mapTitle.scrollIntoView({ block: 'start' });
    }

    function fitNativeRegion(anchor) {
        if (!region) {
            setZoom(1);
            return;
        }
        const points = visiblePins.map(entry => pointOf(pins.get(entry.id)));
        if (!points.length) {
            const area = boundaries.get(region).getBBox();
            points.push([area.x, area.y], [area.x + area.width, area.y + area.height]);
        }
        const xs = points.map(([x]) => x);
        const ys = points.map(([, y]) => y);
        const left = Math.min(...xs);
        const right = Math.max(...xs);
        const top = Math.min(...ys);
        const bottom = Math.max(...ys);
        if (sigungu && visiblePins.length) {
            const fit = Math.min(504 / Math.max(right - left, 1), 451 / Math.max(bottom - top, 1));
            setZoom(Math.min(SIGUNGU_FIT_MAX_ZOOM, fit), anchor ?? [(left + right) / 2, (top + bottom) / 2]);
            return;
        }
        setZoom(Math.min(REGION_FIT_MAX_ZOOM, 720 / (right - left + 60), 645 / (bottom - top + 64)),
            anchor ?? [(left + right) / 2, (top + bottom) / 2]);
    }

    function rememberMouse(event) {
        if (event?.pointerType !== 'mouse') return;
        if (event.type !== 'pointerdown' && (event.buttons ?? 0) === 0) isPointerDown = false;
        if (Number.isFinite(event.clientX) && Number.isFinite(event.clientY)) {
            lastMousePoint = { x: event.clientX, y: event.clientY };
        }
    }

    function clearMouse() {
        lastMousePoint = null;
        escapedPinId = null;
        isPointerDown = false;
        hidePinTooltip();
    }

    function hidePinTooltip() {
        tooltipPinId = null;
        if (!pinTooltip) return;
        pinTooltip.hidden = true;
        pinTooltip.removeAttribute('data-placement');
    }

    function pinIdAtPoint(point) {
        if (!point || typeof document.elementFromPoint !== 'function') return null;
        const hit = document.elementFromPoint(point.x, point.y)?.closest?.('.map-pin');
        if (!hit || hit.hasAttribute('hidden') || !svg.contains(hit)) return null;
        const id = hit.dataset.mapPin;
        return id && nativeGroups.has(id) ? id : null;
    }

    function syncPinTooltipAfterDraw() {
        if (!pinTooltip || isDragging || isPointerDown
            || nativeLayer?.classList.contains('is-covered') || layout.hasAttribute('data-list-view')) {
            hidePinTooltip();
            return;
        }
        const active = document.activeElement;
        const activeId = active?.classList?.contains('map-pin') ? active.dataset.mapPin : null;
        if (lastMousePoint && typeof document.elementFromPoint === 'function') {
            const hitId = pinIdAtPoint(lastMousePoint);
            if (hitId) {
                if (escapedPinId === hitId) hidePinTooltip();
                else showPinTooltip(hitId);
                return;
            }
            if (escapedPinId && escapedPinId !== activeId) escapedPinId = null;
        }
        if (!suppressFocusTooltip && activeId && active.matches?.(':focus-visible')
            && nativeGroups.has(activeId) && escapedPinId !== activeId) {
            showPinTooltip(activeId);
            return;
        }
        hidePinTooltip();
    }

    function showPinTooltip(id) {
        if (!pinTooltip || !nativeLayer || isDragging) return;
        if (nativeLayer.classList.contains('is-covered') || layout.hasAttribute('data-list-view')) return;
        const group = nativeGroups.get(id);
        const pin = pins.get(id);
        if (!group?.length || !pin || pin.hasAttribute('hidden')) {
            hidePinTooltip();
            return;
        }
        const names = group.map(member => entriesById.get(member)).filter(Boolean)
            .map(entry => window.mapPinOrgName(entry.name, entry.orgLabel));
        const rendered = window.fillMapPinTooltip(pinTooltip, names);
        if (!rendered.total) {
            hidePinTooltip();
            return;
        }
        tooltipPinId = id;
        pinTooltip.style.left = '0px';
        pinTooltip.style.top = '0px';
        pinTooltip.hidden = false;
        const hostRect = nativeLayer.getBoundingClientRect?.();
        const anchorEl = pin.querySelector?.('.map-pin-hit') || pin;
        const pinRect = anchorEl.getBoundingClientRect?.();
        if (hostRect && pinRect && hostRect.width > 0 && hostRect.height > 0) {
            const anchor = {
                x: (pinRect.left + pinRect.right) / 2 - hostRect.left,
                y: (pinRect.top + pinRect.bottom) / 2 - hostRect.top,
                offset: group.length > 1 ? 22 : (pin.hasAttribute('data-has-logo') ? 20 : 16),
            };
            const pos = window.positionMapPinTooltip(
                anchor,
                { width: pinTooltip.offsetWidth || 0, height: pinTooltip.offsetHeight || 0 },
                { width: hostRect.width, height: hostRect.height }
            );
            pinTooltip.style.left = pos.left + 'px';
            pinTooltip.style.top = pos.top + 'px';
            pinTooltip.dataset.placement = pos.placement;
        }
    }

    // 로고가 있는 개별 핀에만 로고 이미지를 붙이고, 로드 실패 시 기존 색·모양 핀으로 폴백합니다.
    function syncNativePinLogo(pin, isSingle, isOffice) {
        const logoUrl = pin.dataset.pinLogo;
        const symbol = pin.querySelector('[data-map-pin-visual]') || pin.querySelector('[data-map-pin-symbol]');
        let img = pin.querySelector('.map-pin-logo');
        if (!isSingle || !logoUrl || failedLogos.has(logoUrl)) {
            pin.removeAttribute('data-has-logo');
            if (img) img.setAttribute('display', 'none');
            return;
        }
        if (!img && symbol && typeof document.createElementNS === 'function') {
            img = document.createElementNS('http://www.w3.org/2000/svg', 'image');
            img.setAttribute('class', 'map-pin-logo');
            img.setAttribute('x', '-11');
            img.setAttribute('y', '-11');
            img.setAttribute('width', '22');
            img.setAttribute('height', '22');
            img.setAttribute('preserveAspectRatio', 'xMidYMid meet');
            img.setAttribute('aria-hidden', 'true');
            img.addEventListener('load', () => {
                if (failedLogos.has(logoUrl)) return;
                loadedLogos.add(logoUrl);
                if (!pin.hasAttribute('data-group') && pin.dataset.pinLogo === logoUrl) {
                    pin.setAttribute('data-has-logo', '');
                }
            });
            img.addEventListener('error', () => {
                failedLogos.add(logoUrl);
                loadedLogos.delete(logoUrl);
                pin.removeAttribute('data-has-logo');
                img.remove();
            });
            img.setAttribute('href', logoUrl);
            symbol.append(img);
        }
        if (img) {
            img.setAttribute('clip-path', isOffice ? 'url(#map-pin-clip-square)' : 'url(#map-pin-clip-circle)');
            img.removeAttribute('display');
        }
        pin.toggleAttribute('data-has-logo', loadedLogos.has(logoUrl));
    }

    // 한 성격이면 그 색으로 칠하고, 섞인 묶음은 흰 바탕에 성격별 비율 고리를 그립니다.
    function paintPinOrg(pin, types, round) {
        pin.dataset.orgType = window.mapPinOrgType(types);
        const mix = pin.querySelector('[data-map-pin-mix]');
        if (!mix) return;
        const ring = pin.dataset.orgType === 'mixed' ? window.planMapPinOrgRing(types) : [];
        const key = (round ? 'o' : 's') + ring.map(({ type, count }) => type + count).join();
        if (mix.dataset.ring === key) return;
        mix.dataset.ring = key;
        mix.replaceChildren(...ring.map(({ type, start, length }) => {
            const arc = document.createElementNS('http://www.w3.org/2000/svg', round ? 'circle' : 'rect');
            const shape = round ? { r: 12.75, transform: 'rotate(-90)' } : { x: -12.75, y: -12.75, width: 25.5, height: 25.5, rx: 2 };
            for (const [name, value] of Object.entries({ ...shape, 'data-org-type': type, pathLength: 100,
                'stroke-dasharray': (length - 2) + ' ' + (102 - length), 'stroke-dashoffset': -start })) arc.setAttribute(name, value);
            return arc;
        }));
    }

    function drawNativePins() {
        const rawScale = svg.getScreenCTM()?.a;
        const scale = Number.isFinite(rawScale) && rawScale > 0 ? rawScale : 1;
        const labelScale = zoom > 1 ? 1 / zoom : 1;
        for (const button of svgRegions) {
            button.querySelector('[data-map-region-symbol]')?.setAttribute('transform', 'scale(' + labelScale + ')');
        }
        const points = region || zoom > 1 ? visiblePins.map(entry => {
            const [x, y] = pointOf(pins.get(entry.id));
            return { id: entry.id, x: x * scale, y: y * scale };
        }) : [];
        nativeGroups.clear();
        for (const group of window.groupMapPins(points)) {
            const [{ id }] = group;
            const pin = pins.get(id);
            pin.querySelector('[data-map-pin-symbol]').setAttribute('transform', 'scale(' + 1 / scale + ')');
            pin.querySelector('.map-pin-count').textContent = group.length > 1 ? group.length : '';
            pin.toggleAttribute('data-group', group.length > 1);
            const zoomPlan = group.length > 1
                ? window.planNativeClusterZoom(group.map(({ id: member }) => {
                    const [x, y] = pointOf(pins.get(member));
                    return { x, y };
                }), zoom, { maxZoom: MAX_NATIVE_ZOOM })
                : null;
            const { kind, label } = window.describeMapPinGroup(group.map(({ id: member }) => ({
                name: entriesById.get(member).name, office: Boolean(entriesById.get(member).officeRegion),
                officeOnly: entriesById.get(member).officeOnly, orgLabel: entriesById.get(member).orgLabel,
                accuracy: pins.get(member).dataset.pinAccuracy,
            })), zoomPlan ? { canZoom: zoomPlan.action === 'zoom', sameLocation: !zoomPlan.distinct } : undefined);
            pin.dataset.pinKind = kind;
            paintPinOrg(pin, group.map(point => entriesById.get(point.id).orgType), kind === 'visit');
            syncNativePinLogo(pin, group.length === 1, kind !== 'visit');
            pin.setAttribute('aria-label', label);
            nativeGroups.set(id, group.map(point => point.id));
        }
        for (const [id, pin] of pins) pin.toggleAttribute('hidden', !nativeGroups.has(id));
        highlight();
        syncPinTooltipAfterDraw();
    }

    function setView(listOnly) {
        hidePinTooltip();
        layout.toggleAttribute('data-list-view', listOnly);
        viewToggle.textContent = listOnly ? '지도 펼치기' : '지도 접고 목록 보기';
        viewToggle.setAttribute('aria-expanded', String(!listOnly));
        find('[data-map-skip]').hidden = listOnly;
        updateFullMapLinks();
    }

    function revealEntry(entry) {
        if (!entry) return;
        const index = filtered.indexOf(entry);
        if (index < 0) return;
        showing = Math.max(showing, Math.ceil((index + 1) / pageSize) * pageSize);
    }

    function selectEntry(entry) {
        if (selected && selected !== entry) selected.element.open = false;
        selected = entry;
    }

    function showEntry(entry) {
        if (!entry) return;
        if (activeClusterIds && !activeClusterIds.includes(entry.id)) {
            activeClusterIds = null;
        }
        if (!entry.regions.length) nationalExpanded = true;
        revealEntry(entry);
        selectEntry(entry);
        entry.element.open = true;
        render();
        if (list && list.scrollHeight > list.clientHeight + 2 && entry.element.parentElement === list) {
            list.scrollTop = Math.max(0, (entry.element.offsetTop || 0) - (list.offsetTop || 0) - 8);
        }
        if (selectedCard && !selectedCard.hidden && !layout.hasAttribute('data-list-view')) {
            selectedName?.focus({ preventScroll: true });
            const rect = selectedCard.getBoundingClientRect?.();
            if (rect && Number.isFinite(rect.bottom) && rect.bottom > (window.innerHeight || 0) && rect.top > 80) {
                selectedCard.scrollIntoView?.({ block: 'nearest' });
            }
            return;
        }
        const summary = entry.element.querySelector('summary');
        summary.focus({ preventScroll: true });
        summary.scrollIntoView({ block: 'nearest' });
    }

    function selectCluster(ids, { zoomed = false, pinCount = null } = {}) {
        const unique = [...new Set(ids)].filter(id => entriesById.has(id));
        if (!unique.length) return;
        if (unique.length === 1) {
            showEntry(entriesById.get(unique[0]));
            return;
        }
        pinChoices.hidden = true;
        activeClusterIds = unique;
        if (selected && !unique.includes(selected.id)) {
            selected.element.open = false;
            selected = null;
        }
        const count = unique.length;
        const announcement = zoomed
            ? '선택한 묶음 위치로 확대하고 ' + resultLabel + ' ' + count + '곳을 목록에 우선 표시했어요.'
                + (pinCount ? ' 지도에는 핀 ' + pinCount + '개가 표시됩니다.' : '')
            : '선택한 위치의 ' + resultLabel + ' ' + count + '곳을 목록에 우선 표시했어요.';
        render(null, { announcement });
        list.scrollTop = 0;
    }

    function clearCluster(focusResults = false) {
        if (!activeClusterIds) return;
        activeClusterIds = null;
        pinChoices.hidden = true;
        render(null, { announcement: '묶음 선택을 해제하고 전체 목록 ' + filtered.length + '곳으로 돌아갔어요.' });
        list.scrollTop = 0;
        if (focusResults) resultsTitle?.focus({ preventScroll: true });
    }

    function pickPins(ids) {
        const valid = (ids ?? []).filter(id => entriesById.has(id));
        if (!valid.length) return;
        if (valid.length === 1) {
            pinChoices.hidden = true;
            showEntry(entriesById.get(valid[0]));
            return;
        }
        selectCluster(valid, { zoomed: false });
    }

    function activateNativePin(id) {
        hidePinTooltip();
        const ids = [...(nativeGroups.get(id) ?? [])];
        if (!ids.length) return;
        if (ids.length === 1) {
            pickPins(ids);
            return;
        }
        const plan = window.planNativeClusterZoom(ids.map(member => {
            const [x, y] = pointOf(pins.get(member));
            return { x, y };
        }), zoom, { maxZoom: MAX_NATIVE_ZOOM });
        const hadFocus = document.activeElement === pins.get(id);
        if (plan.action !== 'zoom') {
            selectCluster(ids, { zoomed: false });
            if (hadFocus) {
                suppressFocusTooltip = true;
                try { pins.get(id)?.focus({ preventScroll: true }); }
                finally { suppressFocusTooltip = false; }
            }
            return;
        }
        pinChoices.hidden = true;
        suppressFocusTooltip = hadFocus;
        try {
            setZoom(plan.zoom, plan.center);
            const visibleFromGroup = ids.filter(member => nativeGroups.has(member));
            selectCluster(ids, { zoomed: true, pinCount: visibleFromGroup.length });
            if (hadFocus) {
                const target = pins.get(id)?.hasAttribute('hidden') ? pins.get(visibleFromGroup[0]) : pins.get(id);
                target?.focus({ preventScroll: true });
            }
        } finally {
            suppressFocusTooltip = false;
        }
    }

    function setZoom(next, anchor = center) {
        zoom = Math.max(1, Math.min(MAX_NATIVE_ZOOM, next));
        const halfWidth = 360 / zoom;
        const halfHeight = 322.5 / zoom;
        center = [
            Math.max(halfWidth, Math.min(720 - halfWidth, anchor[0])),
            Math.max(halfHeight, Math.min(645 - halfHeight, anchor[1])),
        ];
        svg.setAttribute('viewBox', [center[0] - halfWidth, center[1] - halfHeight, halfWidth * 2, halfHeight * 2].join(' '));
        svg.toggleAttribute('data-zoomed', zoom > 1);
        svg.toggleAttribute('data-show-pins', Boolean(region) || zoom > 1);
        zoomIn.disabled = zoom >= MAX_NATIVE_ZOOM;
        zoomOut.disabled = zoom <= 1;
        drawNativePins();
    }

    function pointOf(element) {
        return [Number(element.dataset.x), Number(element.dataset.y)];
    }

    function mapButton(element, action) {
        element.setAttribute('role', 'button');
        element.setAttribute('tabindex', '0');
        element.addEventListener('click', () => { if (!isDragging) action(); });
        element.addEventListener('keydown', event => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            action();
        });
        element.addEventListener('focus', () => {
            if (!element.matches(':focus-visible')) return;
            const point = pointOf(element);
            if (Math.abs(center[0] - point[0]) > 300 / zoom || Math.abs(center[1] - point[1]) > 270 / zoom) setZoom(zoom, point);
        });
    }

    for (const button of svgRegions) mapButton(button, () => {
        const hadFocus = document.activeElement === button;
        setRegion(button.dataset.mapRegionButton);
        if (hadFocus) focusMapTitle();
    });
    for (const button of all('.map-region-chip')) button.addEventListener('click', () => setRegion(button.dataset.mapRegionButton));
    for (const [id, pin] of pins) {
        mapButton(pin, () => activateNativePin(id));
        pin.addEventListener('pointerenter', event => {
            rememberMouse(event);
            if (event.pointerType !== 'mouse' || (event.buttons ?? 0) !== 0 || isDragging || isPointerDown) return;
            if (escapedPinId && escapedPinId !== id) escapedPinId = null;
            if (escapedPinId === id) return;
            showPinTooltip(id);
        });
        pin.addEventListener('pointermove', event => {
            rememberMouse(event);
            if (event.pointerType !== 'mouse' || (event.buttons ?? 0) !== 0 || isDragging || isPointerDown) return;
            if (escapedPinId === id) return;
            if (tooltipPinId !== id) showPinTooltip(id);
        });
        pin.addEventListener('pointerleave', () => {
            if (escapedPinId === id) escapedPinId = null;
            if (tooltipPinId === id) hidePinTooltip();
        });
        pin.addEventListener('pointerdown', event => {
            if (event.pointerType === 'mouse') {
                rememberMouse(event);
                isPointerDown = true;
            } else {
                lastMousePoint = null;
            }
            hidePinTooltip();
        });
        pin.addEventListener('focus', () => {
            if (suppressFocusTooltip || !pin.matches(':focus-visible')) return;
            if (escapedPinId && escapedPinId !== id) escapedPinId = null;
            if (escapedPinId === id) return;
            showPinTooltip(id);
        });
        pin.addEventListener('blur', () => {
            if (escapedPinId === id) escapedPinId = null;
            if (tooltipPinId === id) hidePinTooltip();
        });
    }
    for (const [code, boundary] of boundaries) boundary.addEventListener('click', () => { if (!isDragging && code !== region) setRegion(code); });
    search.addEventListener('input', () => changeFilters());
    regionSelect.addEventListener('change', () => setRegion(regionSelect.value));
    areaRegion.addEventListener('change', () => setRegion(areaRegion.value));
    areaSigungu.addEventListener('change', () => setRegion(region, null, areaSigungu.value));
    visitOnly?.addEventListener('change', () => changeFilters());
    for (const button of topicButtons) button.addEventListener('click', () => { topic = button.dataset.topic; changeFilters(); });
    viewToggle.addEventListener('click', () => {
        pinChoices.hidden = true;
        const listOnly = !layout.hasAttribute('data-list-view');
        setView(listOnly);
        if (!listOnly) drawNativePins();
    });
    find('[data-map-reset]').addEventListener('click', () => setRegion(''));
    refit.addEventListener('click', () => setRegion(region, null, sigungu));
    find('[data-map-clear]').addEventListener('click', () => {
        topic = '';
        search.value = '';
        if (visitOnly) visitOnly.checked = false;
        setRegion('');
        search.focus();
    });
    find('[data-map-more]').addEventListener('click', () => {
        const firstNew = filtered[showing];
        showing += pageSize;
        render();
        firstNew?.element.querySelector('summary').focus();
    });
    nationalMoreBtn?.addEventListener('click', () => {
        nationalExpanded = !nationalExpanded;
        render();
    });
    for (const button of clusterClearButtons) button.addEventListener('click', () => clearCluster(true));
    clusterJump?.addEventListener('click', () => {
        resultsTitle?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        resultsTitle?.focus({ preventScroll: true });
    });
    selectedLogo?.addEventListener('error', () => {
        const src = selectedLogo.getAttribute('src') || selectedLogo.src;
        if (src) failedLogos.add(src);
        if (selectedLogoWrap) selectedLogoWrap.hidden = true;
    });
    explorer.addEventListener('error', event => {
        const img = event.target;
        if (!img?.classList?.contains?.('map-result-logo')) return;
        const src = img.getAttribute('src') || img.src;
        if (src) failedLogos.add(src);
        const wrap = img.closest?.('.map-result-logo-wrap');
        if (wrap) wrap.hidden = true;
        img.closest?.('[data-entry]')?.classList?.add('has-broken-logo');
    }, true);
    selectedClose?.addEventListener('click', () => clearSelection({ focusTarget: true }));
    selectedDetail?.addEventListener('click', () => {
        if (!selected) return;
        if (!selected.regions.length) nationalExpanded = true;
        revealEntry(selected);
        selected.element.open = true;
        render();
        if (list && list.scrollHeight > list.clientHeight + 2 && selected.element.parentElement === list) {
            list.scrollTop = Math.max(0, (selected.element.offsetTop || 0) - (list.offsetTop || 0) - 8);
        }
        const summary = selected.element.querySelector('summary');
        selected.element.scrollIntoView?.({ behavior: 'smooth', block: 'nearest' });
        summary?.focus({ preventScroll: true });
    });
    results.addEventListener('toggle', event => {
        if (!(event.target instanceof HTMLElement)) return;
        const entry = entriesById.get(event.target.dataset.entry);
        if (!entry) return;
        if (event.target.open) {
            selectEntry(entry);
            if (region && pins.has(entry.id)) {
                const point = pointOf(pins.get(entry.id));
                if (Math.abs(point[0] - center[0]) > 300 / zoom || Math.abs(point[1] - center[1]) > 270 / zoom) setZoom(zoom, point);
            }
        } else if (selected === entry) {
            selected = null;
        }
        updateSelectedCard();
        highlight();
    }, true);
    results.addEventListener('click', event => {
        const button = event.target.closest('[data-map-show-location]');
        if (!button) return;
        const entry = entriesById.get(button.closest('[data-entry]').dataset.entry);
        const code = pinRegionOf(entry) || entry.regions[0];
        setRegion(code, entry, code === region && inSigungu(entry) ? sigungu : '');
    });
    zoomIn.addEventListener('click', () => {
        pinChoices.hidden = true;
        const pin = selected ? pins.get(selected.id) : null;
        const area = svgRegions.find(button => button.dataset.mapRegionButton === region);
        const anchor = pin || area;
        setZoom(zoom * 1.45, zoom === 1 && anchor ? pointOf(anchor) : center);
    });
    zoomOut.addEventListener('click', () => {
        pinChoices.hidden = true;
        setZoom(zoom / 1.45 < 1.01 ? 1 : zoom / 1.45);
    });
    svg.setAttribute('tabindex', '0');
    svg.addEventListener('keydown', event => {
        if (event.target !== svg) return;
        const movement = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
        if (!movement || zoom === 1) return;
        event.preventDefault();
        setZoom(zoom, center.map((value, index) => value + movement[index] * 60 / zoom));
    });
    let drag = null;
    const touchPointers = new Map();
    let pinch = null;
    function touchPair() {
        const [a, b] = Array.from(touchPointers.values());
        return {
            midX: (a.x + b.x) / 2,
            midY: (a.y + b.y) / 2,
            dist: Math.max(1, Math.hypot(b.x - a.x, b.y - a.y)),
        };
    }
    function syncMultiTouch(event) {
        const multi = zoom > 1 && event.touches.length >= 2;
        svg.toggleAttribute('data-multi-touch', multi);
        if (multi && event.cancelable) event.preventDefault();
    }
    svg.addEventListener('touchstart', event => {
        lastMousePoint = null;
        hidePinTooltip();
        syncMultiTouch(event);
    }, { passive: false });
    svg.addEventListener('touchmove', syncMultiTouch, { passive: false });
    svg.addEventListener('touchend', syncMultiTouch);
    svg.addEventListener('touchcancel', syncMultiTouch);
    svg.addEventListener('pointerdown', event => {
        if (event.pointerType === 'mouse') {
            rememberMouse(event);
            isPointerDown = true;
        } else {
            lastMousePoint = null;
        }
        hidePinTooltip();
        if (zoom === 1 || event.button !== 0) return;
        if (event.pointerType === 'touch') {
            touchPointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            if (touchPointers.size === 2) {
                drag = null;
                const pair = touchPair();
                const ctm = svg.getScreenCTM();
                const scale = Number.isFinite(ctm?.a) && ctm.a > 0 ? ctm.a : 1;
                const svgCenter = ctm
                    ? [ctm.a * center[0] + ctm.e, ctm.d * center[1] + ctm.f]
                    : [pair.midX, pair.midY];
                const anchor = [
                    center[0] + (pair.midX - svgCenter[0]) / scale,
                    center[1] + (pair.midY - svgCenter[1]) / scale,
                ];
                pinch = { ...pair, zoom, scale, svgCenter, anchor };
                isDragging = true;
                svg.setAttribute('data-panning', '');
            } else if (touchPointers.size === 1) {
                drag = { id: event.pointerId, type: 'touch', x: event.clientX, y: event.clientY, center: [...center] };
                isDragging = false;
            }
            return;
        }
        if (!event.isPrimary) return;
        drag = { id: event.pointerId, type: event.pointerType, x: event.clientX, y: event.clientY, center: [...center] };
        isDragging = false;
    });
    svg.addEventListener('pointermove', event => {
        rememberMouse(event);
        if (event.pointerType === 'touch' && touchPointers.has(event.pointerId)) {
            touchPointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            if (touchPointers.size === 2 && pinch) {
                const next = planPinchCamera(pinch, touchPair(), MAX_NATIVE_ZOOM);
                setZoom(next.zoom, next.center);
                return;
            }
        }
        if (!drag || drag.id !== event.pointerId) return;
        const dx = event.clientX - drag.x;
        const dy = event.clientY - drag.y;
        if (drag.type === 'touch') {
            if (!isDragging && (Math.abs(dx) < 6 || Math.abs(dy) >= Math.abs(dx))) return;
            const scale = svg.getScreenCTM()?.a || 1;
            isDragging = true;
            svg.setAttribute('data-panning', '');
            setZoom(zoom, [drag.center[0] - dx / scale, drag.center[1]]);
            return;
        }
        if (!isDragging && Math.hypot(dx, dy) < 5) return;
        const scale = svg.getScreenCTM()?.a || 1;
        if (!isDragging) svg.setPointerCapture(event.pointerId);
        isDragging = true;
        svg.setAttribute('data-panning', '');
        setZoom(zoom, [drag.center[0] - dx / scale, drag.center[1] - dy / scale]);
    });
    const stopDrag = event => {
        const wasDragging = isDragging;
        if (event?.pointerType === 'touch') {
            touchPointers.delete(event.pointerId);
            if (touchPointers.size < 2) pinch = null;
        } else if (event?.pointerType === 'mouse') {
            isPointerDown = false;
            if (event.type === 'pointerup') rememberMouse(event);
        }
        drag = null;
        svg.removeAttribute('data-panning');
        setTimeout(() => {
            isDragging = false;
            if (wasDragging && lastMousePoint && !isPointerDown) syncPinTooltipAfterDraw();
        }, 0);
    };
    svg.addEventListener('pointerup', stopDrag);
    svg.addEventListener('pointerleave', event => {
        clearMouse();
        if (!svg.hasPointerCapture(event.pointerId)) stopDrag(event);
    });
    svg.addEventListener('pointercancel', stopDrag);
    window.addEventListener?.('pointerup', event => {
        if (event?.pointerType === 'mouse') isPointerDown = false;
    }, true);
    window.addEventListener?.('pointercancel', () => { isPointerDown = false; }, true);
    window.addEventListener?.('scroll', () => { lastMousePoint = null; }, { passive: true });
    document.addEventListener?.('keydown', event => {
        if (event.key !== 'Escape') return;
        const hadTooltip = Boolean(tooltipPinId);
        if (tooltipPinId) escapedPinId = tooltipPinId;
        hidePinTooltip();
        if (googleLayer?.classList.contains('is-active') && googleFrame && googleState === 'ready') {
            googleFrame.contentWindow.postMessage({ channel: googleChannel, type: 'hide-tooltip' }, '*');
        }
        if (!hadTooltip && selected && selectedCard && !selectedCard.hidden) {
            const focusInside = Boolean(selectedCard.contains?.(document.activeElement));
            clearSelection({ focusTarget: focusInside });
        }
    });
    window.addEventListener?.('blur', clearMouse);

    function reportLocation(message) {
        locationStatus.hidden = !message;
        locationStatus.textContent = message;
    }

    if (nearby) {
        const setNearbyLabel = active => {
            nearby.setAttribute('aria-pressed', String(active));
            if (active) {
                nearby.textContent = '기본 순서로';
            } else {
                nearby.replaceChildren(
                    Object.assign(document.createElement('span'), { textContent: '◎', ariaHidden: 'true' }),
                    document.createTextNode(' 가까운 순'),
                );
            }
        };
        const setConsent = open => {
            consent.hidden = !open;
            nearby.setAttribute('aria-expanded', String(open));
            (open ? locate : nearby).focus();
        };
        nearby.addEventListener('click', () => {
            if (distances) {
                distances = null;
                setNearbyLabel(false);
                reportLocation('');
                changeFilters();
            } else {
                setConsent(consent.hidden);
            }
        });
        find('[data-map-location-cancel]').addEventListener('click', () => setConsent(false));
        locate.addEventListener('click', () => {
            setConsent(false);
            if (!navigator.geolocation || !window.isSecureContext) {
                reportLocation('현재 위치를 사용할 수 없어요. 지역 선택이나 이름 검색으로 계속 찾아보세요.');
                return;
            }
            nearby.disabled = true;
            reportLocation('기기의 위치를 확인하고 있어요.');
            navigator.geolocation.getCurrentPosition(({ coords }) => {
                nearby.disabled = false;
                distances = new Map(entries.filter(entry => entry.visitConfirmed && Number.isFinite(entry.lat) && Number.isFinite(entry.lon))
                    .map(entry => [entry.id, distanceKm(coords.latitude, coords.longitude, entry.lat, entry.lon)]));
                setNearbyLabel(true);
                changeFilters();
            }, error => {
                nearby.disabled = false;
                const message = error.code === 1 ? '위치 접근이 허용되지 않았어요.' : '현재 위치를 확인할 수 없어요.';
                reportLocation(message + ' 지역 선택이나 이름 검색으로 계속 찾아보세요.');
            }, { timeout: 8000, maximumAge: 0, enableHighAccuracy: false });
        });
    }

    function syncGoogle(retry = false) {
        if (!googleLayer) return;
        const show = Boolean(region) && !layout.hasAttribute('data-list-view') && !useNative;
        if (provider) provider.hidden = !region || googleState !== 'ready';
        if (!show) googleCamera = null;
        const note = find('[data-map-google-status]');
        if (googleState === 'error') {
            note.hidden = !show;
            renderGeocodingStatus();
            return;
        }
        if (show && !googleFrame) {
            googleState = 'loading';
            googleFrame = document.createElement('iframe');
            googleFrame.title = 'Google 지도 · 지역별 노동인권 기관';
            googleFrame.setAttribute('sandbox', 'allow-scripts');
            googleFrame.setAttribute('allow', "geolocation 'none'");
            googleFrame.src = googleLayer.dataset.mapGoogleSrc;
            googleFrame.addEventListener('error', googleFailed, { once: true });
            googleLayer.append(googleFrame);
        }
        const active = show && googleState === 'ready';
        const wasActive = googleLayer.classList.contains('is-active');
        if (active) hidePinTooltip();
        if (active && nativeLayer.contains(document.activeElement)) focusMapTitle();
        googleLayer.classList.toggle('is-active', active);
        googleLayer.inert = !active;
        nativeLayer.classList.toggle('is-covered', active);
        if (active !== wasActive) updatePinSummary();
        renderGeocodingStatus();
        googleFrame?.setAttribute('tabindex', active ? '0' : '-1');
        note.hidden = !show || googleState === 'ready';
        note.textContent = note.hidden ? '' : 'Google 지도를 불러오는 동안 자체 지도를 표시해요.';
        if (note.hidden) {
            clearTimeout(googleTimer);
            googleTimer = undefined;
        } else if (googleTimer === undefined) {
            googleTimer = setTimeout(googleFailed, 10000);
        }
        if (!googleFrame || googleState === 'loading' || (region && !show && !browserGeocoding)) return;
        const ids = show ? googleVisibleIds : [];
        const message = { channel: googleChannel, type: 'update', region: show ? region : '', ids,
            selected: ids.includes(selected?.id) ? selected.id : null };
        if (browserGeocoding) message.geocode = active;
        const signature = JSON.stringify(message);
        if (signature !== googleSignature || googleCamera !== null || retry) {
            googleSignature = signature;
            // The opaque frame receives public IDs and the requested camera action.
            googleFrame.contentWindow.postMessage({ ...message, camera: googleCamera, retry }, '*');
            googleCamera = null;
        }
        if (active && !browserGeocoding) loadGoogleCoordinates();
    }

    function remainingGoogleCount(lookup) {
        return googleEntries.filter(entry => lookup?.remaining?.includes(entry.id) ?? true).length;
    }

    function canRetryGoogle(status) {
        return ['quota', 'throttled', 'unavailable'].includes(status);
    }

    function renderGeocodingStatus() {
        if (!geocodingStatus) return;
        clearTimeout(googleRetryTimer);
        const lookup = googleLookups.get(region);
        const block = googleCooldown?.retryAt > Date.now() ? googleCooldown : null;
        const status = block?.status ?? lookup?.status;
        const remaining = remainingGoogleCount(lookup);
        const excluded = googleEntries.filter(entry => lookup?.excluded.includes(entry.id)).length;
        let message = '';
        if (googleLayer.classList.contains('is-active')) {
            if (remaining && lookup?.loading) {
                message = '추가 위치를 확인하고 있어요.';
            } else if (remaining && status && status !== 'complete') {
                const detail = status === 'limit' ? '이 화면의 주소 조회 한도에 도달했어요.'
                    : block?.status === 'quota' ? '오늘 주소 조회 한도에 도달했어요.'
                    : block?.status === 'throttled' ? 'Google 주소 조회가 일시적으로 제한됐어요.'
                    : canRetryGoogle(status) ? '추가 위치를 다시 조회할 수 있어요.'
                    : 'Google 주소 조회를 사용할 수 없어요.';
                message = detail + ' 지도에 표시하지 못한 ' + remaining + '곳의 주소는 목록에서 볼 수 있어요.';
            }
            if (excluded) message += (message ? ' ' : '') + '위치를 확정하지 못한 ' + excluded + '곳은 목록에서 확인하세요.';
        }
        const text = find('[data-map-geocoding-message]');
        if (text.textContent !== message) text.textContent = message;
        geocodingStatus.hidden = !message;
        geocodingRetry.hidden = !message || !remaining || !canRetryGoogle(status);
        geocodingRetry.disabled = Boolean(block || lookup?.loading);
        if (message && block) {
            googleRetryTimer = setTimeout(renderGeocodingStatus, Math.min(2147483647, block.retryAt - Date.now() + 1));
        }
    }

    async function loadGoogleCoordinates(retry = false) {
        const endpoint = googleLayer?.dataset.mapGoogleLookup;
        const code = region;
        const previous = googleLookups.get(code);
        if (!endpoint || !googleLayer.classList.contains('is-active') || !remainingGoogleCount(previous)
            || previous?.loading || (previous && (!retry || !canRetryGoogle(previous.status)))) return;
        if (googleCooldown?.retryAt > Date.now()) {
            if (!previous) googleLookups.set(code, { status: googleCooldown.status, remaining: null, excluded: [] });
            updatePinSummary();
            renderGeocodingStatus();
            return;
        }
        const payload = previous?.remaining ? { region: code, ids: previous.remaining } : { region: code };
        const lookup = { status: previous?.status, remaining: previous?.remaining ?? null,
            excluded: previous?.excluded ?? [], loading: true };
        googleLookups.set(code, lookup);
        renderGeocodingStatus();
        try {
            // The request contains public region and record IDs. Only the Google frame keeps the coordinates.
            const response = await fetch(endpoint, { method: 'POST', cache: 'no-store',
                headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
            if (!response.ok) throw new Error('Geocoding response unavailable');
            const { status, points, remaining, excluded, retryAt } = await response.json();
            if (!['complete', 'quota', 'throttled', 'unavailable', 'auth', 'disabled'].includes(status)
                || !points || !Array.isArray(remaining) || !Array.isArray(excluded)) throw new Error('Invalid geocoding response');
            lookup.status = status;
            lookup.remaining = remaining;
            lookup.excluded = [...new Set([...lookup.excluded, ...excluded])];
            if (['quota', 'throttled'].includes(status) && Number.isInteger(retryAt)
                && retryAt * 1000 > (googleCooldown?.retryAt ?? 0)) {
                googleCooldown = { status, retryAt: retryAt * 1000 };
            }
            if (googleState !== 'ready') return;
            for (const [id, point] of Object.entries(points)) {
                const entry = entriesById.get(id);
                if (entry?.googlePin && entry.regions.includes(code)
                    && ['building', 'complex'].includes(point.accuracy)) googleAccuracy.set(id, point.accuracy);
            }
            googleFrame.contentWindow.postMessage({ channel: googleChannel, type: 'points', region: code, points }, '*');
            if (Object.keys(points).length) scheduleGoogleExpiry(code, Object.keys(points));
        } catch {
            lookup.status = 'unavailable';
        } finally {
            lookup.loading = false;
            updatePinSummary();
            renderGeocodingStatus();
        }
    }

    function scheduleGoogleExpiry(code, ids) {
        setTimeout(() => {
            for (const id of ids) googleAccuracy.delete(id);
            if (googleState === 'ready') googleFrame.contentWindow.postMessage({
                channel: googleChannel, type: 'points', region: code, points: {}, remove: ids,
            }, '*');
            updatePinSummary();
        }, 24 * 60 * 60 * 1000);
    }

    function googleFailed() {
        clearTimeout(googleTimer);
        googleState = 'error';
        if (provider) provider.hidden = true;
        googleFrame.remove();
        googleLayer.classList.remove('is-active');
        googleLayer.inert = true;
        nativeLayer.classList.remove('is-covered');
        updatePinSummary();
        renderGeocodingStatus();
        const note = find('[data-map-google-status]');
        note.textContent = 'Google 지도를 열 수 없어 자체 지도를 표시해요.';
        drawNativePins();
    }

    if (googleLayer) {
        let pointerOutsideGoogle = true;
        const notifyGoogleLeave = (force = false) => {
            if (!force && pointerOutsideGoogle) return;
            pointerOutsideGoogle = true;
            if (googleLayer.classList.contains('is-active') && googleFrame && googleState === 'ready') {
                googleFrame.contentWindow.postMessage({ channel: googleChannel, type: 'leave-map' }, '*');
            }
        };
        googleLayer.addEventListener('pointerenter', () => { pointerOutsideGoogle = false; });
        googleLayer.addEventListener('pointerleave', () => notifyGoogleLeave(true));
        document.addEventListener?.('pointerout', event => {
            if (!event.relatedTarget || googleLayer.contains(event.relatedTarget)) pointerOutsideGoogle = false;
        });
        document.addEventListener?.('pointerover', event => {
            if (googleLayer.contains(event.target)) pointerOutsideGoogle = false;
            else notifyGoogleLeave();
        });
        document.addEventListener?.('pointermove', event => {
            if (!pointerOutsideGoogle && !googleLayer.contains(event.target)) notifyGoogleLeave();
        });
        document.addEventListener?.('keydown', event => {
            if (event.key === 'Escape' && googleLayer.classList.contains('is-active')) pointerOutsideGoogle = false;
        });
        geocodingRetry?.addEventListener('click', () => {
            if (browserGeocoding) syncGoogle(true);
            else loadGoogleCoordinates(true);
        });
        provider?.addEventListener('click', () => {
            pinChoices.hidden = true;
            if (activeClusterIds) {
                activeClusterIds = null;
                render();
            }
            useNative = !useNative;
            provider.textContent = useNative ? 'Google 지도 보기' : '자체 지도 보기';
            syncGoogle();
        });
        const isValidGoogleIds = ids => Array.isArray(ids) && ids.length > 0 && ids.length <= googleVisibleIds.length
            && ids.every(id => googleVisibleIds.includes(id) && (pins.has(id) || googleAccuracy.has(id)));
        window.addEventListener('message', event => {
            if (!googleFrame || googleState === 'error'
                || event.source !== googleFrame.contentWindow || event.origin !== 'null') return;
            const data = event.data;
            if (data?.channel !== googleChannel) return;
            if (data.type === 'init' && googleState === 'loading') {
                googleState = 'waiting';
                syncGoogle();
            } else if (data.type === 'ready' && googleState === 'waiting') {
                clearTimeout(googleTimer);
                googleState = 'ready';
                syncGoogle();
            } else if (data.type === 'error') {
                googleFailed();
            } else if (browserGeocoding && googleState === 'ready' && data.type === 'accuracy') {
                if (!entriesById.get(data.id)?.googlePin) return;
                if (data.accuracy === null) googleAccuracy.delete(data.id);
                else if (['building', 'complex'].includes(data.accuracy)) googleAccuracy.set(data.id, data.accuracy);
                updatePinSummary();
            } else if (browserGeocoding && googleState === 'ready' && data.type === 'lookup') {
                applyBrowserLookup(data);
            } else if (data.type === 'escape' && googleState === 'ready' && googleLayer.classList.contains('is-active')) {
                if (selected) clearSelection({ focusTarget: false });
            } else if (data.type === 'zoom' && googleState === 'ready' && googleLayer.classList.contains('is-active')) {
                pinChoices.hidden = true;
                if (isValidGoogleIds(data.ids)) selectCluster([...new Set(data.ids)], { zoomed: true });
            } else if (data.type === 'pick' && googleState === 'ready' && googleLayer.classList.contains('is-active')
                && isValidGoogleIds(data.ids)) {
                const unique = [...new Set(data.ids)];
                if (unique.length === 1) pickPins(unique);
                else selectCluster(unique, { zoomed: false });
            }
        });
    }

    function applyBrowserLookup({ region: code, remaining, excluded, status, loading, retryAt }) {
        const isCandidate = id => {
            const entry = entriesById.get(id);
            return entry?.googlePin && (entry.officeRegion ? entry.officeRegion === code : entry.regions.includes(code));
        };
        if (!boundaries.has(code) || !Array.isArray(remaining) || !remaining.every(isCandidate)
            || !Array.isArray(excluded) || !excluded.every(isCandidate)
            || ![null, 'complete', 'throttled', 'unavailable', 'auth', 'limit'].includes(status)) return;
        googleLookups.set(code, { remaining, excluded, status, loading: loading === true });
        if (canRetryGoogle(status) && Number.isSafeInteger(retryAt) && retryAt > Date.now()) {
            googleCooldown = { status, retryAt };
        }
        updatePinSummary();
        renderGeocodingStatus();
    }

    setView(explorer.dataset.view === 'list');
    render();
    new ResizeObserver(drawNativePins).observe(svg);
    explorer.setAttribute('data-enhanced', '');
})();
