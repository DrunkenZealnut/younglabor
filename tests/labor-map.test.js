const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');
const { searchKey, parseSearchTokens, matches, buildEmptyRecoveryActions, sigunguCounts, distanceKm, distanceOrder, density, resolveDisplayedEntries, planPinchCamera } = require('../assets/js/labor-map.js');
const catalog = require('../includes/labor-map/organizations.json');
const offices = require('../includes/labor-map/offices.json');
const googleOnly = require('../includes/labor-map/browser-geocoding.json');
const { exceptionRecord } = require('./support/labor-map-diagnostics.cjs');

test('지도 예외 진단에는 프레임·분류·소스 위치만 남긴다', () => {
    const details = {
        url: 'https://maps.googleapis.com/maps-api-v3/api/js/latest/intl/ko_ALL/map.js?key=mock-value',
        exception: { className: 'DOMException', description: 'SecurityError: localStorage blocked for private@example.test' },
        lineNumber: 22,
        columnNumber: 3,
        stackTrace: { callFrames: [
            { url: 'http://127.0.0.1:18765/younglabor/assets/js/labor-map-google.js?location=hidden', lineNumber: 10 },
            { url: 'https://example.test/user/private', lineNumber: 2 },
        ] },
    };
    assert.deepEqual(exceptionRecord(details, 'http://127.0.0.1:18765/younglabor/map/google?search=hidden'), {
        frame: 'google-map-frame',
        name: 'SecurityError',
        reason: 'local-storage',
        stack: [
            { source: 'google-maps/map.js', line: 23, column: 4 },
            { source: 'labor-map-google.js', line: 11, column: null },
        ],
    });
});

test('가까운 픽셀에 있는 핀을 묶어도 모든 기관을 선택할 수 있다', () => {
    const { groupMapPins } = require('../assets/js/labor-map-pins.js');
    const points = [
        { id: 'a', x: 0, y: 0 }, { id: 'b', x: 18, y: 10 },
        { id: 'c', x: 80, y: 5 }, { id: 'd', x: 80, y: 5 },
    ];
    assert.deepEqual(groupMapPins(points).map(group => group.map(point => point.id)), [['a', 'b'], ['c', 'd']]);
    assert.deepEqual(groupMapPins(points.map(point => ({ ...point, x: point.x * 4, y: point.y * 4 })))
        .map(group => group.map(point => point.id)), [['a'], ['b'], ['c', 'd']]);
});

test('전국 지도 농도 범례의 경계값을 유지한다', () => {
    assert.deepEqual([0, 1, 9, 10, 19, 20, 40].map(density), [0, 1, 1, 2, 2, 3, 3]);
});

test('실제 기관 이름, 시군구 및 지역·상황 조건을 함께 적용한다', () => {
    const suwon = catalog.find(entry => entry.id === 'YL-9838374E278557');
    const entry = { ...suwon, search: searchKey(suwon.name + ' ' + suwon.district) };
    assert(matches(entry, ['수원시', '노동권익센터'].map(searchKey), '41', 'wages'));
    assert(!matches(entry, [searchKey('수원시')], '30', 'wages'));
    assert(!matches(entry, [], '41', 'youth'));
    assert(!matches(entry, [searchKey('없는기관')], '', ''));
});

test('17개 교육청의 현장실습 신고 창구가 안전과 청년 검색에 나타난다', () => {
    const offices = catalog.filter(entry => entry.channel === 'report' && entry.topicText.startsWith('현장실습 부당대우·안전 문제 신고'));
    assert.equal(offices.length, 17);
    assert.equal(new Set(offices.flatMap(entry => entry.regions)).size, 17);
    for (const office of offices) {
        const entry = { ...office, search: searchKey(office.name) };
        assert(matches(entry, [searchKey('교육청')], office.regions[0], 'injury'), office.name);
        assert(matches(entry, [searchKey('교육청')], office.regions[0], 'youth'), office.name);
    }
});

test('공개 좌표로만 직선거리를 계산하고 좌표 없는 항목은 뒤에 유지한다', () => {
    const suwon = catalog.find(entry => entry.id === 'YL-9838374E278557').point;
    const daejeon = catalog.find(entry => entry.id === 'YL-04746453460C5C').point;
    const near = { id: 'suwon', order: 2 };
    const far = { id: 'daejeon', order: 1 };
    const regional = { id: 'regional', order: 0 };
    assert.equal(distanceKm(suwon.lat, suwon.lon, suwon.lat, suwon.lon), 0);
    const km = distanceKm(suwon.lat, suwon.lon, daejeon.lat, daejeon.lon);
    assert(km > 100 && km < 110);
    const distances = new Map([[near.id, 0], [far.id, km]]);
    assert.deepEqual([regional, far, near].sort((a, b) => distanceOrder(a, b, distances)), [near, far, regional]);
});

test('공개 기관 388곳·공개 좌표 273곳·Google 전용 42곳(방문 36 + 사무실 6) 구성을 검증한다', () => {
    const { describeMapPinGroup } = require('../assets/js/labor-map-pins.js');
    assert.equal(catalog.length, 388);
    assert.equal(Object.keys(offices).length, 203);
    const publicPinIds = new Set();
    let visitPins = 0;
    let officePins = 0;
    for (const entry of catalog) {
        const office = offices[entry.id];
        const point = entry.point || office?.point || null;
        if (!point) continue;
        publicPinIds.add(entry.id);
        if (entry.point || office?.visit) visitPins++;
        else officePins++;
    }
    assert.equal(publicPinIds.size, 273);
    assert.equal(visitPins, 125);
    assert.equal(officePins, 148);
    assert.equal(Object.keys(googleOnly).length, 36);
    for (const id of Object.keys(googleOnly)) {
        assert(!publicPinIds.has(id), 'Google 전용 좌표 ID는 공개 핀에 포함되지 않는다: ' + id);
    }
    const googleOnlyOffices = {
        'YL-31D62E86F4A558': 'ChIJcWvZLtDlYjURT6331-22TkA',
        'YL-A3AC5A24B5D45D': 'ChIJi6uzMUSGZDURlaBFTh-U3HA',
        'YL-ABF5B432CB2854': 'ChIJuZlKNduefDUR6RSemqyknuo',
        'YL-C26209A3BE1D5C': 'ChIJPzBwV-TlYTURjTW5RFuI064',
        'YL-A1558B5A508C52': 'ChIJbclErYe-ZDURIpQ_FhWeJ2A',
        'HB-260000-98': 'ChIJOSAGiOaefDUR8f8Ba-S8-5I',
    };
    const actualGoogleOffices = Object.entries(offices).filter(([, row]) => Boolean(row.placeId));
    assert.equal(actualGoogleOffices.length, 6);
    for (const [id, expectedPlaceId] of Object.entries(googleOnlyOffices)) {
        const office = offices[id];
        assert(office, '신규 Google 전용 사무실이 offices.json에 있어야 한다: ' + id);
        assert.equal(office.placeId, expectedPlaceId);
        assert.equal(office.accuracy, 'building');
        assert.equal(office.addressHash, crypto.createHash('sha256').update(office.address, 'utf8').digest('hex'));
        assert(!office.point, 'Google 전용 사무실에는 공개 좌표를 저장하지 않는다: ' + id);
        assert(!office.visit, 'Google 전용 사무실 6곳은 방문 확인 대상이 아니다: ' + id);
        assert(!publicPinIds.has(id), 'Google 전용 사무실은 공개 핀에 포함되지 않는다: ' + id);
        assert(!googleOnly[id], 'Google 전용 사무실은 방문 전용 목록과 겹치지 않는다: ' + id);
    }
    const allGooglePlaceIds = new Set([
        ...Object.values(googleOnly).map(row => row.placeId),
        ...Object.values(googleOnlyOffices),
    ]);
    assert.equal(allGooglePlaceIds.size, 42);
    assert.equal(publicPinIds.size + allGooglePlaceIds.size, 315);
    for (const pendingId of ['YL-CFF1EE2C77D251', 'YL-DEFD80A634DE57', 'HB-260000-13']) {
        assert(!publicPinIds.has(pendingId));
        assert(!offices[pendingId]?.placeId);
    }
    const newFourteen = [
        'YL-55AD28167C355A', 'YL-656135F2991B5E', 'YL-6748344D04085F', 'YL-67B85820D46C55',
        'YL-6A1EECF2E97654', 'YL-8C13AF3869845B', 'YL-A93584842F3155', 'YL-AB7F3028A7B658',
        'YL-FEE3DAA3A04A53', 'YL-084A2425A27359', 'YL-3E2CE9129C2A53', 'YL-77267F04443553',
        'YL-44ECF1E232BD53', 'HB-260000-10',
    ];
    for (const id of newFourteen) {
        assert(publicPinIds.has(id), '신규 공개 좌표 14곳이 모두 포함되어야 한다: ' + id);
        assert(!googleOnly[id], '신규 공개 좌표는 Google 전용 목록과 겹치지 않는다: ' + id);
    }
    assert.equal(offices['YL-084A2425A27359'].point.accuracy, 'complex');
    assert.equal(offices['YL-44ECF1E232BD53'].visit, 'consult');
    assert(offices['YL-656135F2991B5E'].point.license.includes('Foursquare'));
    assert(!publicPinIds.has('YL-29F8F7A035E257'));
    assert(publicPinIds.has('HB-260000-29'));
    assert(!publicPinIds.has('YL-C26209A3BE1D5C'));
    assert(!offices['YL-F1871E1B8C125C']);
    const officeEntries = catalog.filter(entry => entry.channel === 'office');
    assert.equal(officeEntries.length, 22);
    const udong = catalog.find(entry => entry.id === 'HB-260000-60');
    const udongSearch = searchKey(udong.name + ' ' + offices[udong.id].address);
    for (const query of ['우리동네노동권찾기', '동대문']) {
        assert(matches({ ...udong, search: udongSearch }, [searchKey(query)], '11', ''));
    }
    const chungnamNlrc = catalog.find(entry => entry.id === 'LM-NLRC-44');
    assert.deepEqual(chungnamNlrc.regions, ['30', '50', '44']);
    assert.equal(chungnamNlrc.pinRegion, '30');
    for (const regionCode of ['30', '50', '44']) {
        assert(matches({ ...chungnamNlrc, search: searchKey(chungnamNlrc.name) }, [], regionCode, 'dismissal'),
            '충남지방노동위원회는 관할 시·도(대전·세종·충남) 모두에서 조회되어야 한다: ' + regionCode);
    }
    const klac = catalog.find(entry => entry.id === 'LM-KLAC-00');
    assert.equal(klac.phone, '132');
    assert.deepEqual(klac.regions, []);
    const jejuMigrant = catalog.find(entry => entry.id === 'YL-6748344D04085F');
    assert(jejuMigrant.topics.includes('migrant'), '제주이주민센터는 이주노동 필터에 포함되어야 한다');
    assert(publicPinIds.has('HB-260000-60') && !offices['HB-260000-60'].visit);
    const younglabor = catalog.find(entry => entry.id === 'HB-260000-64');
    const younglaborSearch = searchKey(younglabor.name + ' ' + offices[younglabor.id].address);
    for (const query of ['청년노동자인권센터', '종로']) {
        assert(matches({ ...younglabor, search: younglaborSearch }, [searchKey(query)], '11', ''));
    }
    assert(!offices['HB-260000-64'].visit);
    assert.deepEqual(offices['HB-260000-64'].point, offices['HB-260000-63'].point, '희망씨와 같은 건물 좌표를 쓴다');
    assert.equal(catalog.filter(entry => entry.name === '여주시노동권익센터').length, 1);
    const yeoju = catalog.find(entry => entry.id === 'HB-260000-17');
    assert(matches({ ...yeoju, search: searchKey(yeoju.name + ' ' + offices[yeoju.id].address) }, [searchKey('여주')], '41', ''));
    assert(!matches({ ...yeoju, search: searchKey(yeoju.name) }, [], '41', 'wages'));
    const eumseong = catalog.find(entry => entry.id === 'YL-A1558B5A508C52');
    assert(matches({ ...eumseong, search: searchKey(eumseong.name + ' ' + offices[eumseong.id].address) }, [searchKey('음성')], '43', ''));
    assert.deepEqual(describeMapPinGroup([{ name: '용산구 노동자종합지원센터', office: true, accuracy: 'building' }]), {
        kind: 'office',
        label: '용산구 노동자종합지원센터 사무실 주소 · 방문 전 전화 확인 · 건물 위치',
    });
    assert.deepEqual(describeMapPinGroup([{
        name: '음성노동인권센터', office: true, officeOnly: true, accuracy: 'building', google: true,
    }]), {
        kind: 'office',
        label: '음성노동인권센터 사무실 주소 · 방문 전 확인 · Google 주소 건물 위치',
    });
    assert.deepEqual(describeMapPinGroup([{
        name: '강릉시외국인근로자지원센터', office: true, accuracy: 'building', google: true,
    }]), {
        kind: 'office',
        label: '강릉시외국인근로자지원센터 사무실 주소 · 방문 전 전화 확인 · Google 주소 건물 위치',
    });
    assert.equal(describeMapPinGroup([
        { name: '방문처', office: false },
        { name: '사무실', office: true },
    ]).kind, 'mixed');
});

test('묶음 핀 확대 계획은 분리 가능 시 확대하고, 동일 좌표·최대 확대에서는 목록 선택으로 폴백한다', () => {
    const {
        groupMapPins,
        describeMapPinGroup,
        planNativeClusterZoom,
        planGoogleClusterZoom,
    } = require('../assets/js/labor-map-pins.js');

    // 1) 자체 SVG: 서로 다른 좌표면 여백을 두고 줌이 반드시 깊어지며, 재계산 시 개별 핀으로 분리된다.
    const seoulCluster = [
        { id: 'p1', x: 256.2, y: 151.1 },
        { id: 'p2', x: 258.6, y: 152.9 },
        { id: 'p3', x: 257.4, y: 154.3 },
    ];
    const nativePlan = planNativeClusterZoom(seoulCluster, 7.5, { maxZoom: 200 });
    assert.equal(nativePlan.action, 'zoom');
    assert.equal(nativePlan.distinct, true);
    assert(nativePlan.zoom > 7.5 * 1.5 && nativePlan.zoom <= 200);
    assert.deepEqual(nativePlan.center, [257.4, 152.7]);
    const scaleAfter = 600 / (720 / nativePlan.zoom);
    const separated = groupMapPins(seoulCluster.map(p => ({ id: p.id, x: p.x * scaleAfter, y: p.y * scaleAfter })));
    assert.deepEqual(separated.map(group => group.map(p => p.id)), [['p1'], ['p2'], ['p3']]);

    // 2) 자체 SVG: 동일 좌표(같은 건물)면 낮은 배율이어도 즉시 목록 선택으로 폴백한다.
    const sameSvg = [{ x: 250.123, y: 160.456 }, { x: 250.123, y: 160.456 }];
    const sameNativePlan = planNativeClusterZoom(sameSvg, 4.3, { maxZoom: 200 });
    assert.equal(sameNativePlan.action, 'choices');
    assert.equal(sameNativePlan.distinct, false);

    // 3) 자체 SVG: 최대 확대 배율에 도달하면 서로 다른 좌표여도 목록 선택으로 폴백한다.
    const maxNativePlan = planNativeClusterZoom(seoulCluster, 200, { maxZoom: 200 });
    assert.equal(maxNativePlan.action, 'choices');
    assert.equal(maxNativePlan.distinct, true);

    // 4) Google 지도: 서로 다른 좌표이고 maxZoom 미만이면 bounds와 최소 줌 증가를 반환한다.
    const googleCluster = [
        { lat: 37.5665, lng: 126.978 },
        { lat: 37.5712, lng: 126.985 },
    ];
    const googlePlan = planGoogleClusterZoom(googleCluster, 11, 17);
    assert.equal(googlePlan.action, 'zoom');
    assert.equal(googlePlan.distinct, true);
    assert.equal(googlePlan.minZoom, 12);
    assert.deepEqual(googlePlan.bounds, { south: 37.5665, north: 37.5712, west: 126.978, east: 126.985 });

    // 5) Google 지도: 같은 좌표이거나 maxZoom(17)에 도달하면 목록 선택으로 폴백한다.
    const sameGooglePlan = planGoogleClusterZoom([{ lat: 33.4996, lng: 126.5312 }, { lat: 33.4996, lng: 126.5312 }], 10, 17);
    assert.equal(sameGooglePlan.action, 'choices');
    assert.equal(sameGooglePlan.distinct, false);

    const maxGooglePlan = planGoogleClusterZoom(googleCluster, 17, 17);
    assert.equal(maxGooglePlan.action, 'choices');
    assert.equal(maxGooglePlan.distinct, true);

    // 6) 단일 핀은 pick 반환
    assert.equal(planNativeClusterZoom([{ x: 1, y: 2 }], 5).action, 'pick');
    assert.equal(planGoogleClusterZoom([{ lat: 37.5, lng: 127 }], 11).action, 'pick');

    // 7) 묶음 핀 aria-label이 확대 가능/같은 위치/최대 확대 선택 상태를 자연스럽게 드러낸다.
    const members = [{ name: 'A', office: false }, { name: 'B', office: true }];
    assert.equal(describeMapPinGroup(members, { canZoom: true, sameLocation: false }).label,
        '가까운 방문 장소 1곳 · 사무실 주소 1곳 · 확대해서 보기');
    assert.equal(describeMapPinGroup(members, { canZoom: false, sameLocation: true }).label,
        '같은 위치 방문 장소 1곳 · 사무실 주소 1곳 · 기관 선택');
    assert.equal(describeMapPinGroup(members, { canZoom: false, sameLocation: false }).label,
        '가까운 방문 장소 1곳 · 사무실 주소 1곳 · 기관 선택');
});

test('실제 서울·경기 밀집 지역 묶음 핀을 누르면 확대 후 개별 핀으로 분리된다', () => {
    const { groupMapPins, planNativeClusterZoom } = require('../assets/js/labor-map-pins.js');
    const project = (lat, lon) => [
        Math.round((38 + (lon - 124.4) * 86) * 1000) / 1000,
        Math.round((20 + (38.8 - lat) * 105) * 1000) / 1000,
    ];
    for (const regionCode of ['11', '41']) {
        const regionPins = [];
        for (const entry of catalog) {
            const office = offices[entry.id];
            const point = entry.point || office?.point || null;
            if (!point) continue;
            if ((office?.region || entry.regions[0]) !== regionCode) continue;
            const [x, y] = project(point.lat, point.lon);
            regionPins.push({ id: entry.id, x, y });
        }
        const xs = regionPins.map(p => p.x);
        const ys = regionPins.map(p => p.y);
        const fitZoom = Math.min(10, 720 / (Math.max(...xs) - Math.min(...xs) + 60),
            645 / (Math.max(...ys) - Math.min(...ys) + 64));
        const fitScale = 600 / (720 / fitZoom);
        const initialGroups = groupMapPins(regionPins.map(p => ({ id: p.id, x: p.x * fitScale, y: p.y * fitScale, rawX: p.x, rawY: p.y })));
        const cluster = initialGroups.find(group => group.length >= 4);
        assert(cluster, '밀집 지역에 4곳 이상 묶음 핀이 있어야 한다: ' + regionCode);
        const plan = planNativeClusterZoom(cluster.map(p => ({ x: p.rawX, y: p.rawY })), fitZoom, { maxZoom: 200 });
        assert.equal(plan.action, 'zoom');
        assert(plan.zoom > fitZoom);
        const zoomedScale = 600 / (720 / plan.zoom);
        const zoomedGroups = groupMapPins(cluster.map(p => ({ id: p.id, x: p.rawX * zoomedScale, y: p.rawY * zoomedScale })));
        assert(zoomedGroups.length > 1, '묶음 클릭 확대 후 핀이 여러 개로 분리되어야 한다: ' + regionCode);
    }
});

test('묶음 선택 시 목록 우선 표시·건수 일치·pageSize 초과 무잘림·전국 사무실 포함·해제 폴백이 정확하다', () => {
    const regional = Array.from({ length: 25 }, (_, i) => ({ id: 'org-' + i, order: i }));
    const nationalOffice = [{ id: 'YL-ABF5B432CB2854', order: 0 }];

    // 1) 묶음 미선택 시 일반 페이지네이션 유지
    const normal = resolveDisplayedEntries(regional, nationalOffice, null, 10);
    assert.equal(normal.clusterActive, false);
    assert.equal(normal.items.length, 25);
    assert.equal(normal.visibleItems.length, 10);
    assert.equal(normal.hasMore, true);

    // 2) 숫자 5 묶음 클릭 시 정확히 5곳만 표시되고 중복/없는 ID는 제거됨
    const five = resolveDisplayedEntries(regional, nationalOffice, ['org-4', 'org-1', 'org-4', 'org-9', 'org-12', 'org-15', 'missing'], 10);
    assert.equal(five.clusterActive, true);
    assert.deepEqual(five.items.map(e => e.id), ['org-4', 'org-1', 'org-9', 'org-12', 'org-15']);
    assert.equal(five.visibleItems.length, 5);
    assert.equal(five.hasMore, false);

    // 3) pageSize(5 또는 10)보다 큰 묶음(18곳)도 잘리지 않고 18곳 모두 표시
    const largeIds = regional.slice(0, 18).map(e => e.id);
    const large = resolveDisplayedEntries(regional, nationalOffice, largeIds, 5);
    assert.equal(large.clusterActive, true);
    assert.equal(large.items.length, 18);
    assert.equal(large.visibleItems.length, 18);
    assert.equal(large.hasMore, false);

    // 4) 서울 등 지역 묶음에 전국 상담처의 사무실 핀이 함께 묶인 경우에도 핀 숫자(4)와 목록 건수(4)가 일치
    const withNational = resolveDisplayedEntries(regional, nationalOffice, ['org-0', 'org-1', 'YL-ABF5B432CB2854', 'org-2'], 10);
    assert.equal(withNational.clusterActive, true);
    assert.equal(withNational.visibleItems.length, 4);
    assert(withNational.visibleItems.some(e => e.id === 'YL-ABF5B432CB2854'));

    // 5) 지역·필터 변경 등으로 묶음 ID가 모두 유효하지 않게 되면 안전하게 전체 목록으로 폴백
    const stale = resolveDisplayedEntries(regional.slice(10), [], ['org-0', 'org-1'], 10);
    assert.equal(stale.clusterActive, false);
    assert.equal(stale.items.length, 15);
    assert.equal(stale.visibleItems.length, 10);
    assert.equal(stale.hasMore, true);

    // 6) L1: 가까운 순(distances) 활성화 시 묶음 목록도 거리 오름차순으로 정렬
    const distances = new Map([['org-4', 2.0], ['org-1', 2.9], ['org-9', 1.8], ['org-12', 1.9]]);
    const sortedCluster = resolveDisplayedEntries(regional, [], ['org-4', 'org-1', 'org-9', 'org-12'], 10, distances);
    assert.deepEqual(sortedCluster.items.map(e => e.id), ['org-9', 'org-12', 'org-4', 'org-1']);
});

test('두 손가락 핀치 확대 시 지도 중심이 아닌 손가락 가운데 좌표를 고정한다', () => {
    const svgCenter = [200, 180];
    const scale0 = 10;
    const zoom0 = 5;
    const center0 = [250, 160];
    const midX0 = 300; // 뷰포트 중심에서 오른쪽으로 100px
    const midY0 = 120; // 뷰포트 중심에서 위로 60px
    const anchor = [center0[0] + (midX0 - svgCenter[0]) / scale0, center0[1] + (midY0 - svgCenter[1]) / scale0];
    const pinch = { midX: midX0, midY: midY0, dist: 100, zoom: zoom0, scale: scale0, svgCenter, anchor };

    // 1) 손가락 위치는 고정한 채 거리를 2배(2배 확대)로 벌리면 초기 손가락 아래 지도 좌표가 같은 화면 위치에 남는다.
    const zoomed = planPinchCamera(pinch, { midX: midX0, midY: midY0, dist: 200 }, 200);
    assert.equal(zoomed.zoom, 10);
    const scale1 = scale0 * (zoomed.zoom / zoom0);
    const screenXAfter = svgCenter[0] + (anchor[0] - zoomed.center[0]) * scale1;
    const screenYAfter = svgCenter[1] + (anchor[1] - zoomed.center[1]) * scale1;
    assert(Math.abs(screenXAfter - midX0) < 1e-9);
    assert(Math.abs(screenYAfter - midY0) < 1e-9);

    // 2) 확대와 동시에 손가락 가운데를 이동하면 초기 지도 좌표가 새 손가락 가운데로 따라온다.
    const moved = planPinchCamera(pinch, { midX: midX0 - 40, midY: midY0 + 30, dist: 150 }, 200);
    const scale2 = scale0 * (moved.zoom / zoom0);
    assert(Math.abs(svgCenter[0] + (anchor[0] - moved.center[0]) * scale2 - (midX0 - 40)) < 1e-9);
    assert(Math.abs(svgCenter[1] + (anchor[1] - moved.center[1]) * scale2 - (midY0 + 30)) < 1e-9);
});

test('실제 PHP가 렌더링한 data-search로 8개 시 별칭 검색 시 지역 선택 결과를 빠짐없이 포함한다', () => {
    const repoRoot = path.resolve(__dirname, '..');
    const html = execFileSync('php', ['-r',
        '$_GET = []; putenv("LABOR_MAP_GOOGLE_ENABLED=0"); ob_start(); require "map/index.php"; echo ob_get_clean();',
    ], { cwd: repoRoot, encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 });
    const rendered = [];
    const cardPattern = /<details class="map-result"[^>]*data-entry="([^"]+)"[^>]*data-search="([^"]+)"[^>]*data-regions="([^"]*)"/gs;
    for (const [, id, rawSearch, rawRegions] of html.matchAll(cardPattern)) {
        const regions = rawRegions.split(' ').filter(Boolean);
        if (!regions.length) continue;
        rendered.push({ id, search: searchKey(rawSearch), regions, topics: [] });
    }
    assert.equal(rendered.length, 375);
    for (const [code, query] of [
        ['11', '서울시'], ['26', '부산시'], ['27', '대구시'], ['28', '인천시'],
        ['29', '광주시'], ['30', '대전시'], ['31', '울산시'], ['50', '세종시'],
    ]) {
        const byRegion = rendered.filter(entry => matches(entry, [], code, ''));
        const bySearch = new Set(rendered.filter(entry => matches(entry, [searchKey(query)], '', '')).map(e => e.id));
        assert(byRegion.length > 0, '지역 기관이 있어야 한다: ' + query);
        for (const entry of byRegion) {
            assert(bySearch.has(entry.id), `실제 렌더된 ${query} 검색 결과에 누락: ${entry.id}`);
        }
    }
    const namdong = rendered.filter(entry => matches(entry, ['인천시', '남동구'].map(searchKey), '', ''));
    assert(namdong.length >= 4, '인천시 남동구 검색 결과가 4곳 이상이어야 한다');
});

test('17개 시·도의 시·군·구 건수 합과 미확인 수가 시·도 전체와 같다', () => {
    const html = execFileSync('php', ['-r',
        '$_GET = ["region" => "41", "sigungu" => "수원시"]; putenv("LABOR_MAP_GOOGLE_ENABLED=0"); require "map/index.php";',
    ], { cwd: path.resolve(__dirname, '..'), encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 });
    const cards = [...html.matchAll(/<details class="map-result"[^>]*>/g)].map(([tag]) => ({
        regions: (/data-regions="([^"]*)"/.exec(tag)[1]).split(' ').filter(Boolean),
        sigungu: /data-sigungu="([^"]*)"/.exec(tag)?.[1] ?? '',
        hidden: /\shidden>$/.test(tag),
    })).filter(entry => entry.regions.length);
    const codes = [...html.matchAll(/data-map-boundary="(\d+)"/g)].map(([, code]) => code);
    assert.equal(codes.length, 17);
    for (const code of codes) {
        const result = sigunguCounts(cards, code);
        const total = cards.filter(entry => entry.regions.includes(code)).length;
        assert.equal([...result.counts.values()].reduce((sum, count) => sum + count, 0) + result.unknown, total);
        for (const [name, count] of result.counts) {
            assert.match(name, Number(code) < 41 ? /[구군]$/ : /[시군]$/);
            assert.equal(cards.filter(entry => entry.sigungu === code + ':' + name).length, count);
        }
    }
    assert.equal(sigunguCounts(cards, '50').counts.size, 0, '세종은 하위 구분이 없다');
    assert(sigunguCounts(cards, '11').counts.has('중구') && sigunguCounts(cards, '27').counts.has('중구'));
    const shown = cards.filter(entry => !entry.hidden);
    assert.equal(shown.length, sigunguCounts(cards, '41').counts.get('수원시'), '첫 렌더도 같은 시·군·구만 보인다');
    assert(shown.every(entry => entry.sigungu === '41:수원시'));
});

test('실제 labor-map.js와 labor-map-google.js가 묶음 클릭·필터 해제·가장자리 클릭·Google zoom ids를 연동한다', async () => {
    const repoRoot = path.resolve(__dirname, '..');
    const pinsSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-pins.js'), 'utf8');
    const mapSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map.js'), 'utf8');
    const googleSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-google.js'), 'utf8');

    class MockElement {
        constructor(tag, attrs = {}, text = '') {
            this.tagName = tag.toUpperCase();
            this.attrs = new Map();
            this.dataset = {};
            this.children = [];
            this.parentElement = null;
            this.hidden = false;
            this.open = false;
            this.disabled = false;
            this.checked = false;
            this.value = '';
            this.scrollTop = 0;
            this.style = { setProperty(name, value) { this[name] = value; }, getPropertyValue(name) { return this[name] ?? ''; } };
            this._text = text;
            this._listeners = new Map();
            this._focusVisible = false;
            this.classList = {
                _set: new Set(),
                add: (...cls) => cls.forEach(c => this.classList._set.add(c)),
                remove: (...cls) => cls.forEach(c => this.classList._set.delete(c)),
                toggle: (c, force) => {
                    const on = force === undefined ? !this.classList._set.has(c) : Boolean(force);
                    if (on) this.classList._set.add(c); else this.classList._set.delete(c);
                    return on;
                },
                contains: c => this.classList._set.has(c),
            };
            for (const [k, v] of Object.entries(attrs)) {
                if (k === 'class') v.split(' ').filter(Boolean).forEach(c => this.classList._set.add(c));
                else this.setAttribute(k, v);
            }
        }
        get className() { return Array.from(this.classList._set).join(' '); }
        set className(val) {
            this.classList._set = new Set(String(val ?? '').split(/\s+/).filter(Boolean));
        }
        get textContent() {
            if (this.children.length) return this.children.map(c => c.textContent).join('');
            return this._text;
        }
        set textContent(val) {
            this.children = [];
            this._text = String(val ?? '');
        }
        setAttribute(name, val) {
            const str = String(val);
            this.attrs.set(name, str);
            if (name === 'id') this.id = str;
            if (name === 'hidden') this.hidden = true;
            if (name === 'value') this.value = str;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                this.dataset[key] = str;
            }
        }
        getAttribute(name) { return this.attrs.has(name) ? this.attrs.get(name) : null; }
        hasAttribute(name) { return name === 'hidden' ? (this.hidden || this.attrs.has('hidden')) : this.attrs.has(name); }
        removeAttribute(name) {
            this.attrs.delete(name);
            if (name === 'hidden') this.hidden = false;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                delete this.dataset[key];
            }
        }
        toggleAttribute(name, force) {
            const on = force === undefined ? !this.hasAttribute(name) : Boolean(force);
            if (on) this.setAttribute(name, '');
            else this.removeAttribute(name);
            return on;
        }
        append(...nodes) {
            for (const node of nodes) {
                if (node.parentElement) {
                    const idx = node.parentElement.children.indexOf(node);
                    if (idx >= 0) node.parentElement.children.splice(idx, 1);
                }
                node.parentElement = this;
                this.children.push(node);
            }
        }
        replaceChildren(...nodes) { this.children = []; this._text = ''; this.append(...nodes); }
        remove() {
            if (!this.parentElement) return;
            const idx = this.parentElement.children.indexOf(this);
            if (idx >= 0) this.parentElement.children.splice(idx, 1);
            this.parentElement = null;
        }
        addEventListener(type, fn) {
            if (!this._listeners.has(type)) this._listeners.set(type, []);
            this._listeners.get(type).push(fn);
        }
        dispatch(type, event = {}) {
            const ev = { type, target: this, preventDefault() {}, stopPropagation() {}, ...event };
            for (const fn of (this._listeners.get(type) ?? [])) fn(ev);
        }
        matches(sel) {
            if (sel === ':focus-visible') return this._focusVisible;
            return sel.split(',').some(part => {
                const s = part.trim();
                if (s.includes(':not([hidden])')) {
                    const base = s.replace(':not([hidden])', '');
                    return !this.hasAttribute('hidden') && this.matches(base);
                }
                if (s.startsWith('#')) return this.id === s.slice(1);
                if (s.startsWith('.')) return this.classList.contains(s.slice(1));
                const attrEq = s.match(/^\[([a-z0-9-]+)="([^"]*)"\]$/i);
                if (attrEq) return this.getAttribute(attrEq[1]) === attrEq[2];
                const attrOnly = s.match(/^\[([a-z0-9-]+)\]$/i);
                if (attrOnly) return this.hasAttribute(attrOnly[1]);
                return this.tagName.toLowerCase() === s.toLowerCase();
            });
        }
        querySelectorAll(sel) {
            const out = [];
            const parts = sel.trim().split(/\s+/);
            const visit = (node, depth) => {
                for (const child of node.children) {
                    if (child.matches && child.matches(parts[depth])) {
                        if (depth === parts.length - 1) out.push(child);
                        else visit(child, depth + 1);
                    }
                    visit(child, depth);
                }
            };
            visit(this, 0);
            return out;
        }
        querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
        closest(sel) {
            let cur = this;
            while (cur) {
                if (cur.matches?.(sel)) return cur;
                cur = cur.parentElement;
            }
            return null;
        }
        contains(other) {
            let cur = other;
            while (cur) {
                if (cur === this) return true;
                cur = cur.parentElement;
            }
            return false;
        }
        focus() {
            if (this._doc && this._doc.activeElement !== this) {
                this._doc.activeElement = this;
                this.dispatch('focus');
            }
        }
        scrollIntoView() {}
        getBBox() { return { x: 240, y: 145, width: 30, height: 25 }; }
        getScreenCTM() { return { a: 1, d: 1, e: 0, f: 0 }; }
    }

    // Build minimal DOM for labor-map.js with 3 clustered Seoul orgs + 1 separate edge pin
    const doc = { activeElement: null, createElement: tag => new MockElement(tag), createTextNode: text => ({ textContent: String(text), children: [] }) };
    const explorer = new MockElement('section', { 'data-map-explorer': '', 'data-result-label': '기관', 'data-region': '11', 'data-topic': '', 'data-view': 'map' });
    const search = new MockElement('input', { id: 'map-search' });
    const regionSelect = new MockElement('select', { 'data-map-region': '' });
    regionSelect.options = [new MockElement('option', { value: '' }, '전국'), new MockElement('option', { value: '11' }, '서울특별시')];
    Object.defineProperty(regionSelect, 'selectedOptions', { get: () => [regionSelect.options.find(o => o.value === regionSelect.value) || regionSelect.options[0]] });
    const areaRegion = new MockElement('select', { 'data-map-area-region': '' });
    areaRegion.append(new MockElement('option', { value: '' }, '전국'),
        new MockElement('option', { value: '11', 'data-label': '서울특별시' }, '서울특별시'));
    const areaSigungu = new MockElement('select', { 'data-map-area-sigungu': '' });
    const sigunguNote = new MockElement('p', { 'data-map-sigungu-note': '' });
    const visitOnly = new MockElement('input', { 'data-map-visit-only': '' });
    const controls = new MockElement('div', { 'data-map-control': '' });
    const topicAll = new MockElement('button', { 'data-topic': '' }, '모든 상황');
    const topicWages = new MockElement('button', { 'data-topic': 'wages' }, '임금체불');
    controls.append(topicAll, topicWages);
    const viewToggle = new MockElement('button', { 'data-map-view-toggle': '' });
    const skip = new MockElement('a', { 'data-map-skip': '' });
    const layout = new MockElement('div', { class: 'map-layout' });
    const mapTitle = new MockElement('h2', { 'data-map-title': '' });
    const refit = new MockElement('button', { 'data-map-refit': '' });
    const reset = new MockElement('button', { 'data-map-reset': '' });
    const pinSummary = new MockElement('p', { 'data-map-pin-summary': '' });
    const googleStatus = new MockElement('p', { 'data-map-google-status': '' });
    const nativeLayer = new MockElement('div', { 'data-map-native': '' });
    const svg = new MockElement('svg', { 'data-map-svg': '' });
    svg.getScreenCTM = () => {
        const vb = (svg.getAttribute('viewBox') || '0 0 720 645').split(' ').map(Number);
        const s = 600 / (vb[2] || 720);
        return { a: s, d: s, e: -vb[0] * s, f: -vb[1] * s };
    };
    const boundary11 = new MockElement('path', { 'data-map-boundary': '11' });
    const regBtn11 = new MockElement('g', { 'data-map-region-button': '11', 'data-x': '255', 'data-y': '155', 'data-label': '서울특별시' });
    const regSym11 = new MockElement('g', { 'data-map-region-symbol': '' });
    regSym11.append(new MockElement('span', { 'data-map-region-count': '' }));
    regBtn11.append(regSym11);
    svg.append(boundary11, regBtn11);

    const orgSpecs = [
        { id: 'c1', name: '기관1', x: '250.0', y: '150.0', lat: 37.56, lng: 126.97, topics: 'wages', sigungu: '11:중구' },
        { id: 'c2', name: '기관2', x: '250.8', y: '150.5', lat: 37.562, lng: 126.975, topics: 'wages', sigungu: '11:중구' },
        { id: 'c3', name: '기관3', x: '251.5', y: '150.9', lat: 37.564, lng: 126.98, topics: 'injury', sigungu: '11:종로구' },
        { id: 'edge1', name: '가장자리1', x: '281.0', y: '150.0', lat: 37.55, lng: 127.15, topics: 'wages', sigungu: '11:강동구' },
        { id: 'edge2', name: '가장자리2', x: '281.2', y: '150.1', lat: 37.551, lng: 127.152, topics: 'wages' },
    ];
    const orgTypes = { c1: 'union', c2: 'health', c3: 'union', edge1: 'civic', edge2: 'civic' };
    const orgLabels = { union: '노동조합', health: '노동건강', civic: '민간 노동단체' };
    const results = new MockElement('section', { class: 'map-results' });
    const resultsTitle = new MockElement('h2', { id: 'map-results-title' });
    const countEl = new MockElement('span', { 'data-map-count': '' });
    resultsTitle.append(countEl);
    const scopeEl = new MockElement('p', { 'data-map-scope': '' });
    const clusterBanner = new MockElement('div', { 'data-map-cluster-banner': '' });
    const clusterTitle = new MockElement('strong', { 'data-map-cluster-title': '' });
    const clusterSubtitle = new MockElement('span', { 'data-map-cluster-subtitle': '' });
    const clusterClear = new MockElement('button', { 'data-map-cluster-clear': '' });
    clusterBanner.append(clusterTitle, clusterSubtitle, clusterClear);
    const clusterDock = new MockElement('div', { 'data-map-cluster-dock': '' });
    const clusterDockText = new MockElement('p', { 'data-map-cluster-dock-text': '' });
    const clusterJump = new MockElement('button', { 'data-map-cluster-jump': '' });
    clusterDock.append(clusterDockText, clusterJump);
    const clusterFooter = new MockElement('div', { 'data-map-cluster-footer': '' });
    const clusterFooterBtn = new MockElement('button', { 'data-map-cluster-footer-button': '' });
    clusterFooter.append(clusterFooterBtn);
    const emptyBox = new MockElement('div', { 'data-map-empty': '' });
    const emptyTitle = new MockElement('h3', { 'data-map-empty-title': '' });
    const emptyBody = new MockElement('p', { 'data-map-empty-body': '' });
    const clearBtn = new MockElement('button', { 'data-map-clear': '' });
    emptyBox.append(emptyTitle, emptyBody, clearBtn);
    const list = new MockElement('div', { 'data-map-list': '' });
    const pagination = new MockElement('div', { 'data-map-pagination': '' });
    const moreBtn = new MockElement('button', { 'data-map-more': '' });
    pagination.append(moreBtn);
    const announcement = new MockElement('p', { 'data-map-announcement': '' });
    const pinChoices = new MockElement('div', { 'data-map-pin-choices': '' });
    const zoomIn = new MockElement('button', { 'data-map-zoom': 'in' });
    const zoomOut = new MockElement('button', { 'data-map-zoom': 'out' });
    const googleLayer = new MockElement('div', { 'data-map-google-src': '/younglabor/map/google' });

    const pinEls = new Map();
    for (const spec of orgSpecs) {
        const pin = new MockElement('g', { 'data-map-pin': spec.id, 'data-x': spec.x, 'data-y': spec.y });
        pin._doc = doc;
        const sym = new MockElement('g', { 'data-map-pin-symbol': '' });
        sym.append(new MockElement('text', { class: 'map-pin-count' }), new MockElement('g', { 'data-map-pin-mix': '' }));
        pin.append(sym);
        svg.append(pin);
        pinEls.set(spec.id, pin);

        const card = new MockElement('details', {
            'data-entry': spec.id, 'data-search': spec.name + ' 서울특별시 서울 서울시',
            'data-regions': '11', 'data-topics': spec.topics,
            'data-org': orgTypes[spec.id], 'data-org-label': orgLabels[orgTypes[spec.id]],
            ...(spec.sigungu ? { 'data-sigungu': spec.sigungu } : {}), 'data-map-visit-confirmed': '',
        });
        card._doc = doc;
        const summary = new MockElement('summary');
        summary.append(new MockElement('span', { class: 'map-result-name' }, spec.name), new MockElement('span', { 'data-map-distance': '' }));
        card.append(summary);
        list.append(card);
    }

    nativeLayer.append(svg, zoomIn, zoomOut);
    results.append(resultsTitle, scopeEl, clusterBanner, emptyBox, list, clusterFooter, pagination);
    layout.append(mapTitle, refit, reset, pinSummary, googleStatus, nativeLayer, googleLayer, clusterDock, pinChoices, results);
    explorer.append(search, regionSelect, areaRegion, areaSigungu, sigunguNote, visitOnly, controls, viewToggle, skip, layout, announcement);

    const parentMessageListeners = [];
    const frameMessageListeners = [];
    const parentWindow = {
        innerWidth: 1280,
        location: { href: 'http://127.0.0.1/younglabor/map', origin: 'http://127.0.0.1' },
        addEventListener: (type, fn) => { if (type === 'message') parentMessageListeners.push(fn); },
        postMessage(data) {
            for (const fn of parentMessageListeners) fn({ source: iframeWindow, origin: 'null', data });
        },
    };
    const iframeWindow = {
        location: { origin: 'http://127.0.0.1' },
        parent: parentWindow,
        addEventListener: (type, fn) => { if (type === 'message') frameMessageListeners.push(fn); },
        postMessage(data) {
            for (const fn of frameMessageListeners) fn({ source: parentWindow, origin: 'http://127.0.0.1', data });
        },
    };
    doc.querySelector = sel => sel === '[data-map-explorer]' ? explorer : explorer.querySelector(sel);
    doc.createElement = tag => {
        const el = new MockElement(tag);
        if (tag === 'iframe') el.contentWindow = iframeWindow;
        return el;
    };

    doc.createElementNS = (_, tag) => new MockElement(tag);

    const pendingTimers = [];
    const flushTimers = () => {
        while (pendingTimers.length) pendingTimers.shift()();
    };
    const scheduleTimer = (fn, ms = 0) => {
        if (ms === 0) pendingTimers.push(fn);
        return pendingTimers.length;
    };
    const noopTimer = () => 0;
    const parentCtx = {
        window: parentWindow, document: doc, HTMLElement: MockElement, URL, URLSearchParams, Intl,
        ResizeObserver: class { observe() {} }, setTimeout: scheduleTimer, clearTimeout: noopTimer,
    };
    parentCtx.window.ResizeObserver = parentCtx.ResizeObserver;
    vm.runInNewContext(pinsSrc, parentCtx);
    vm.runInNewContext(mapSrc, parentCtx);

    // 1) Native SVG cluster click -> list count matches exact cluster count (3)
    const clusterPin = pinEls.get('c1');
    assert.equal(clusterPin.querySelector('.map-pin-count').textContent, '3');
    assert.equal(clusterPin.dataset.orgType, 'mixed', '성격이 섞인 묶음은 중립색이다');
    const ringTypes = () => clusterPin.querySelector('[data-map-pin-mix]').children.map(arc => arc.tagName.toLowerCase() + ':' + arc.dataset.orgType);
    assert.deepEqual(ringTypes(), ['circle:union', 'circle:health'], '고리에 든 성격만 많은 순으로 그린다');
    assert.match(clusterPin.getAttribute('aria-label'), /\(노동조합 2곳, 노동건강 1곳\)/);
    assert.equal(pinEls.get('edge1').dataset.orgType, 'civic', '한 성격뿐인 묶음은 그 색을 쓴다');
    assert.match(pinEls.get('edge1').getAttribute('aria-label'), /\(모두 민간 노동단체\)/);
    clusterPin.dispatch('click');
    assert.equal(countEl.textContent, '3');
    assert.equal(list.children.filter(c => !c.hidden).length, 3);
    assert.equal(clusterBanner.hidden, false);

    // 2) Filter change (topic button) -> clears cluster & restores filtered list
    topicWages.dispatch('click');
    assert.equal(clusterPin.dataset.orgType, 'mixed');
    assert.deepEqual(ringTypes(), ['circle:union', 'circle:health'], '필터 뒤 남은 기관으로 고리를 다시 그린다');
    assert.equal(clusterBanner.hidden, true);
    assert.equal(countEl.textContent, '4');
    topicAll.dispatch('click');
    assert.equal(countEl.textContent, '5');

    // 3) M1: edge pin focus without :focus-visible does NOT pan map; with :focus-visible DOES pan
    zoomIn.dispatch('click');
    zoomIn.dispatch('click');
    zoomIn.dispatch('click');
    const edgePin = pinEls.get('edge1');
    const vbBeforeMouseFocus = svg.getAttribute('viewBox');
    edgePin._focusVisible = false;
    edgePin.dispatch('focus');
    assert.equal(svg.getAttribute('viewBox'), vbBeforeMouseFocus, '마우스 클릭 focus는 지도를 먼저 이동시키면 안 된다');
    edgePin._focusVisible = true;
    edgePin.dispatch('focus');
    assert.notEqual(svg.getAttribute('viewBox'), vbBeforeMouseFocus, '키보드 :focus-visible 이동은 가장자리 핀으로 지도를 옮겨야 한다');

    // 4) Google iframe activateGroup -> report('zoom', { ids }) -> parent updates list count!
    const googleContainer = new MockElement('main', { id: 'google-region', 'data-map-source': 'https://maps.googleapis.com/mock' });
    const googlePointsEl = new MockElement('script', { id: 'google-regional-points' }, JSON.stringify({
        areas: { 11: { south: 37.4, north: 37.7, west: 126.7, east: 127.2 } },
        pins: Object.fromEntries(orgSpecs.map(s => [s.id, { name: s.name, region: '11', lat: s.lat, lng: s.lng }])),
        candidates: {}, orgTypes, orgLabels,
    }));
    const googleHead = new MockElement('head');
    const googleDoc = {
        activeElement: null,
        body: new MockElement('body'),
        head: googleHead,
        getElementById: id => id === 'google-region' ? googleContainer : id === 'google-regional-points' ? googlePointsEl : null,
        createElement: tag => new MockElement(tag),
    };
    const mockGoogleApi = {
        maps: {
            LatLng: class { constructor(lat, lng) { this._lat = lat; this._lng = lng; } lat() { return this._lat; } lng() { return this._lng; } },
            LatLngBounds: class { extend() {} },
            event: {
                addListenerOnce: (m, name, fn) => { if (name === 'tilesloaded') fn(); return null; },
                addListener: () => null,
                removeListener: () => {},
            },
            importLibrary: async () => ({
                Map: class {
                    constructor() { this._zoom = 11; }
                    getZoom() { return this._zoom; }
                    setZoom(z) { this._zoom = z; }
                    setCenter() {}
                    panTo() {}
                    fitBounds() { this._zoom = 13; }
                },
                OverlayView: class {
                    static preventMapHitsFrom() {}
                    setMap(m) { this.map = m; if (m) this.onAdd(); }
                    getPanes() { return { overlayMouseTarget: googleContainer }; }
                    getProjection() {
                        return { fromLatLngToDivPixel: ll => ({ x: (ll.lng() - 126.97) * 500, y: (37.56 - ll.lat()) * 500 }) };
                    }
                },
            }),
        },
    };
    const googleCtx = { window: iframeWindow, document: googleDoc, google: mockGoogleApi, setTimeout: noopTimer, clearTimeout: noopTimer };
    vm.runInNewContext(pinsSrc, googleCtx);
    vm.runInNewContext(googleSrc, googleCtx);
    await iframeWindow.younglaborGoogleInit();

    const googleClusterBtn = googleContainer.querySelectorAll('button').find(btn => btn.hasAttribute('data-group') && btn.textContent === '3');
    assert(googleClusterBtn, 'Google 모의 오버레이에 3곳 묶음 핀 버튼이 생성되어야 한다');
    assert.equal(googleClusterBtn.dataset.orgType, clusterPin.dataset.orgType, '두 지도는 같은 규칙으로 색을 정한다');
    assert.match(googleClusterBtn.children[0].style.getPropertyValue('--org-mix'), /--org-union\).*--org-health\)/);
    assert.match(googleClusterBtn.getAttribute('aria-label'), /\(노동조합 2곳, 노동건강 1곳\)/);
    const googleEdgeBtn = googleContainer.querySelectorAll('button').find(btn => btn.textContent === '2');
    assert.equal(googleEdgeBtn.dataset.orgType, 'civic');
    googleClusterBtn.dispatch('click');
    assert.equal(countEl.textContent, '3', 'Google zoom 메시지의 ids로 지도 밖 목록 건수가 3곳으로 바뀌어야 한다');
    assert.equal(clusterBanner.hidden, false);

    // 5) Top district selector shares state with the list, pins, Google ids and the other region controls
    const options = () => areaSigungu.children.map(option => option.textContent);
    const choose = (select, value) => { select.value = value; select.dispatch('change'); };
    const frameMessages = [];
    frameMessageListeners.push(({ data }) => { if (data.type === 'update') frameMessages.push(data); });
    assert.deepEqual(options(), ['전체 5곳', '강동구 1곳', '종로구 1곳', '중구 2곳']);
    choose(areaSigungu, '중구');
    assert.equal(clusterBanner.hidden, true, '지역이 바뀌면 묶음 선택이 풀려야 한다');
    assert.equal(countEl.textContent, '2');
    assert.deepEqual([...frameMessages.at(-1).ids], ['c1', 'c2']);
    assert.equal(frameMessages.at(-1).camera, 'region');
    assert.equal(mapTitle.textContent, '서울특별시 중구 지도');
    assert.match(sigunguNote.textContent, /기관 1곳은 시·도 전체/);
    refit.dispatch('click');
    assert.equal(countEl.textContent, '2', '지역 맞추기는 시·군·구 선택을 유지한다');
    choose(areaSigungu, '종로구');
    topicWages.dispatch('click');
    assert.deepEqual(options(), ['전체 4곳', '강동구 1곳', '종로구 0곳', '중구 2곳']);
    assert.equal(countEl.textContent, '0');
    assert.deepEqual([...frameMessages.at(-1).ids], []);
    topicAll.dispatch('click');
    regBtn11.dispatch('click');
    assert.equal(areaSigungu.value, '', '시·도를 다시 누르면 시·도 전체로 돌아간다');
    assert.equal(countEl.textContent, '5');
    choose(areaSigungu, '중구');
    reset.dispatch('click');
    assert.deepEqual([areaRegion.value, regionSelect.value, areaSigungu.value, areaSigungu.disabled], ['', '', '', true]);
    assert.equal(sigunguNote.hidden, true);
    choose(areaRegion, '11');
    assert.equal(regionSelect.value, '11');
    assert.equal(areaSigungu.disabled, false);
});

test('기관 성격은 한 곳에 하나씩 자료에 적혀 있고 핀 색·글자를 정한다', () => {
    const { planMapPinOrgRing, mapPinOrgType, mapPinOrgName, describeMapPinGroup } = require('../assets/js/labor-map-pins.js');
    const counts = {};
    for (const { orgType } of catalog) counts[orgType] = (counts[orgType] ?? 0) + 1;
    assert.deepEqual(counts, { government: 97, union: 84, center: 63, health: 54, target: 68, civic: 22 });

    assert.equal(mapPinOrgType(['union']), 'union');
    assert.equal(mapPinOrgType(['union', 'union']), 'union');
    assert.equal(mapPinOrgType(['union', 'civic']), 'mixed');
    assert.equal(mapPinOrgType(['union', undefined]), '', '성격을 모르는 기관이 있으면 색을 추정하지 않는다');

    const ring = planMapPinOrgRing(['health', ...Array(39).fill('union')]);
    assert.deepEqual(ring.map(({ type, count }) => [type, count]), [['union', 39], ['health', 1]]);
    assert(ring[1].length > 5, '한 곳뿐인 성격도 고리에서 보인다');
    assert(Math.abs(ring.reduce((sum, { length }) => sum + length, 0) - 100) < 1e-9);
    assert.deepEqual(planMapPinOrgRing(['union', 'civic', 'union', 'civic']).map(({ start, length }) => [start, length]), [[0, 50], [50, 50]]);

    assert.equal(mapPinOrgName('전태일재단', '민간 노동단체'), '전태일재단 (민간 노동단체)');
    assert.equal(describeMapPinGroup([{ name: '전태일재단', office: true, officeOnly: true, orgLabel: '민간 노동단체' }]).label,
        '전태일재단 (민간 노동단체) 사무실 주소 · 방문 전 확인');
});

test('핀 툴팁 포맷과 4면 가장자리 위치 보정 규칙을 검증한다', () => {
    const { formatMapPinTooltip, positionMapPinTooltip } = require('../assets/js/labor-map-pins.js');

    // 1곳·5곳·6곳·12곳: 표시 이름 수 + 외 N곳 === 핀 숫자
    assert.deepEqual(formatMapPinTooltip(['수원시 노동권익센터']), {
        items: ['수원시 노동권익센터'],
        remaining: 0,
        moreText: '',
        total: 1,
    });
    const five = formatMapPinTooltip(['가', '나', '다', '라', '마']);
    assert.equal(five.items.length, 5);
    assert.equal(five.remaining, 0);
    assert.equal(five.moreText, '');
    assert.equal(five.items.length + five.remaining, 5);

    const six = formatMapPinTooltip(['가', '나', '다', '라', '마', '바']);
    assert.deepEqual(six.items, ['가', '나', '다', '라', '마']);
    assert.equal(six.remaining, 1);
    assert.equal(six.moreText, '외 1곳');
    assert.equal(six.items.length + six.remaining, 6);

    const twelve = formatMapPinTooltip(Array.from({ length: 12 }, (_, i) => '기관 ' + (i + 1)));
    assert.equal(twelve.items.length, 5);
    assert.equal(twelve.remaining, 7);
    assert.equal(twelve.moreText, '외 7곳');
    assert.equal(twelve.items.length + twelve.remaining, 12);

    // 위치 보정: 중앙·상·하·좌·우·네 모서리 모두 컨테이너 안(margin 8px)에 유지
    const container = { width: 600, height: 400 };
    const size = { width: 220, height: 110 };
    const centerPos = positionMapPinTooltip({ x: 300, y: 220, offset: 16 }, size, container);
    assert.equal(centerPos.placement, 'top');
    assert.equal(centerPos.left, 190);
    assert.equal(centerPos.top, 94);

    const topEdge = positionMapPinTooltip({ x: 300, y: 18, offset: 20 }, size, container);
    assert.equal(topEdge.placement, 'bottom');
    assert(topEdge.top >= 8 && topEdge.top + size.height <= container.height - 8);

    const bottomEdge = positionMapPinTooltip({ x: 300, y: 386, offset: 20 }, size, container);
    assert.equal(bottomEdge.placement, 'top');
    assert(bottomEdge.top >= 8 && bottomEdge.top + size.height <= container.height - 8);

    const leftEdge = positionMapPinTooltip({ x: 14, y: 200, offset: 16 }, size, container);
    assert.equal(leftEdge.left, 8);

    const rightEdge = positionMapPinTooltip({ x: 590, y: 200, offset: 16 }, size, container);
    assert.equal(rightEdge.left + size.width, container.width - 8);

    for (const [x, y] of [[10, 10], [590, 10], [10, 390], [590, 390]]) {
        const pos = positionMapPinTooltip({ x, y, offset: 20 }, size, container);
        assert(pos.left >= 8 && pos.left + size.width <= container.width - 8, `가로 잘림(${x},${y})`);
        assert(pos.top >= 8 && pos.top + size.height <= container.height - 8, `세로 잘림(${x},${y})`);
    }
});

test('자체 지도와 Google 지도의 마우스·키보드·터치·Esc·재렌더 툴팁 동작과 메시지 검증을 확인한다', async () => {
    const repoRoot = path.resolve(__dirname, '..');
    const pinsSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-pins.js'), 'utf8');
    const mapSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map.js'), 'utf8');
    const googleSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-google.js'), 'utf8');

    class MockElement {
        constructor(tag, attrs = {}, text = '') {
            this.tagName = tag.toUpperCase();
            this.attrs = new Map();
            this.dataset = {};
            this.children = [];
            this.parentElement = null;
            this.hidden = false;
            this.open = false;
            this.disabled = false;
            this.checked = false;
            this.value = '';
            this.scrollTop = 0;
            this.style = {};
            this.offsetWidth = 180;
            this.offsetHeight = 64;
            this._rect = { left: 100, top: 100, right: 144, bottom: 144, width: 44, height: 44 };
            this._text = text;
            this._listeners = new Map();
            this._focusVisible = false;
            this.classList = {
                _set: new Set(),
                add: (...cls) => cls.forEach(c => this.classList._set.add(c)),
                remove: (...cls) => cls.forEach(c => this.classList._set.delete(c)),
                toggle: (c, force) => {
                    const on = force === undefined ? !this.classList._set.has(c) : Boolean(force);
                    if (on) this.classList._set.add(c); else this.classList._set.delete(c);
                    return on;
                },
                contains: c => this.classList._set.has(c),
            };
            for (const [k, v] of Object.entries(attrs)) {
                if (k === 'class') v.split(' ').filter(Boolean).forEach(c => this.classList._set.add(c));
                else this.setAttribute(k, v);
            }
        }
        get className() { return Array.from(this.classList._set).join(' '); }
        set className(val) {
            this.classList._set = new Set(String(val ?? '').split(/\s+/).filter(Boolean));
        }
        get textContent() {
            if (this.children.length) return this.children.map(c => c.textContent).join('');
            return this._text;
        }
        set textContent(val) {
            this.children = [];
            this._text = String(val ?? '');
        }
        setAttribute(name, val) {
            const str = String(val);
            this.attrs.set(name, str);
            if (name === 'id') this.id = str;
            if (name === 'hidden') this.hidden = true;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                this.dataset[key] = str;
            }
        }
        getAttribute(name) { return this.attrs.has(name) ? this.attrs.get(name) : null; }
        hasAttribute(name) { return name === 'hidden' ? (this.hidden || this.attrs.has('hidden')) : this.attrs.has(name); }
        removeAttribute(name) {
            this.attrs.delete(name);
            if (name === 'hidden') this.hidden = false;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                delete this.dataset[key];
            }
        }
        toggleAttribute(name, force) {
            const on = force === undefined ? !this.hasAttribute(name) : Boolean(force);
            if (on) this.setAttribute(name, '');
            else this.removeAttribute(name);
            return on;
        }
        append(...nodes) {
            for (const node of nodes) {
                if (node.parentElement) {
                    const idx = node.parentElement.children.indexOf(node);
                    if (idx >= 0) node.parentElement.children.splice(idx, 1);
                }
                node.parentElement = this;
                this.children.push(node);
            }
        }
        replaceChildren(...nodes) { this.children = []; this._text = ''; this.append(...nodes); }
        remove() {
            if (!this.parentElement) return;
            const idx = this.parentElement.children.indexOf(this);
            if (idx >= 0) this.parentElement.children.splice(idx, 1);
            this.parentElement = null;
        }
        addEventListener(type, fn) {
            if (!this._listeners.has(type)) this._listeners.set(type, []);
            this._listeners.get(type).push(fn);
        }
        dispatch(type, event = {}) {
            const ev = { type, target: this, preventDefault() {}, stopPropagation() {}, ...event };
            for (const fn of (this._listeners.get(type) ?? [])) fn(ev);
        }
        matches(sel) {
            if (sel === ':focus-visible') return this._focusVisible;
            return sel.split(',').some(part => {
                const s = part.trim();
                if (s.includes(':not([hidden])')) {
                    const base = s.replace(':not([hidden])', '');
                    return !this.hasAttribute('hidden') && this.matches(base);
                }
                if (s.startsWith('#')) return this.id === s.slice(1);
                if (s.startsWith('.')) return this.classList.contains(s.slice(1));
                const attrEq = s.match(/^\[([a-z0-9-]+)="([^"]*)"\]$/i);
                if (attrEq) return this.getAttribute(attrEq[1]) === attrEq[2];
                const attrOnly = s.match(/^\[([a-z0-9-]+)\]$/i);
                if (attrOnly) return this.hasAttribute(attrOnly[1]);
                return this.tagName.toLowerCase() === s.toLowerCase();
            });
        }
        querySelectorAll(sel) {
            const out = [];
            const parts = sel.trim().split(/\s+/);
            const visit = (node, depth) => {
                for (const child of node.children) {
                    if (child.matches && child.matches(parts[depth])) {
                        if (depth === parts.length - 1) out.push(child);
                        else visit(child, depth + 1);
                    }
                    visit(child, depth);
                }
            };
            visit(this, 0);
            return out;
        }
        querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
        closest(sel) {
            let cur = this;
            while (cur) {
                if (cur.matches?.(sel)) return cur;
                cur = cur.parentElement;
            }
            return null;
        }
        contains(other) {
            let cur = other;
            while (cur) {
                if (cur === this) return true;
                cur = cur.parentElement;
            }
            return false;
        }
        focus() {
            if (this._doc && this._doc.activeElement !== this) {
                this._doc.activeElement = this;
                this.dispatch('focus');
            }
        }
        scrollIntoView() {}
        getBoundingClientRect() { return this._rect; }
        getBBox() { return { x: 240, y: 145, width: 30, height: 25 }; }
        getScreenCTM() { return { a: 1, d: 1, e: 0, f: 0 }; }
    }

    const docListeners = new Map();
    const doc = {
        activeElement: null,
        createElement: tag => {
            const el = new MockElement(tag);
            el.ownerDocument = doc;
            return el;
        },
        createTextNode: text => ({ textContent: String(text), children: [] }),
        addEventListener: (type, fn) => {
            if (!docListeners.has(type)) docListeners.set(type, []);
            docListeners.get(type).push(fn);
        },
        dispatch: (type, ev = {}) => {
            for (const fn of (docListeners.get(type) ?? [])) fn(ev);
        },
    };
    const explorer = new MockElement('section', { 'data-map-explorer': '', 'data-result-label': '기관', 'data-region': '11', 'data-topic': '', 'data-view': 'map' });
    const search = new MockElement('input', { id: 'map-search' });
    const regionSelect = new MockElement('select', { 'data-map-region': '' });
    regionSelect.options = [new MockElement('option', { value: '' }, '전국'), new MockElement('option', { value: '11' }, '서울특별시')];
    Object.defineProperty(regionSelect, 'selectedOptions', { get: () => [regionSelect.options.find(o => o.value === regionSelect.value) || regionSelect.options[0]] });
    const areaRegion = new MockElement('select', { 'data-map-area-region': '' });
    areaRegion.append(new MockElement('option', { value: '' }, '전국'),
        new MockElement('option', { value: '11', 'data-label': '서울특별시' }, '서울특별시'));
    const areaSigungu = new MockElement('select', { 'data-map-area-sigungu': '' });
    const sigunguNote = new MockElement('p', { 'data-map-sigungu-note': '' });
    const visitOnly = new MockElement('input', { 'data-map-visit-only': '' });
    const controls = new MockElement('div', { 'data-map-control': '' });
    const topicAll = new MockElement('button', { 'data-topic': '' }, '모든 상황');
    const topicWages = new MockElement('button', { 'data-topic': 'wages' }, '임금체불');
    controls.append(topicAll, topicWages);
    const viewToggle = new MockElement('button', { 'data-map-view-toggle': '' });
    const skip = new MockElement('a', { 'data-map-skip': '' });
    const layout = new MockElement('div', { class: 'map-layout' });
    const mapTitle = new MockElement('h2', { 'data-map-title': '' });
    const refit = new MockElement('button', { 'data-map-refit': '' });
    const reset = new MockElement('button', { 'data-map-reset': '' });
    const pinSummary = new MockElement('p', { 'data-map-pin-summary': '' });
    const googleStatus = new MockElement('p', { 'data-map-google-status': '' });
    const nativeLayer = new MockElement('div', { 'data-map-native': '' });
    nativeLayer._rect = { left: 0, top: 0, right: 600, bottom: 450, width: 600, height: 450 };
    const nativeTooltip = new MockElement('div', { class: 'map-pin-tooltip', 'data-map-tooltip': '', 'aria-hidden': 'true' });
    nativeTooltip.ownerDocument = doc;
    nativeTooltip.hidden = true;
    const svg = new MockElement('svg', { 'data-map-svg': '' });
    svg.hasPointerCapture = () => false;
    svg.setPointerCapture = () => {};
    svg.getScreenCTM = () => {
        const vb = (svg.getAttribute('viewBox') || '0 0 720 645').split(' ').map(Number);
        const s = 600 / (vb[2] || 720);
        return { a: s, d: s, e: -vb[0] * s, f: -vb[1] * s };
    };
    const boundary11 = new MockElement('path', { 'data-map-boundary': '11' });
    const regBtn11 = new MockElement('g', { 'data-map-region-button': '11', 'data-x': '255', 'data-y': '155', 'data-label': '서울특별시' });
    const regSym11 = new MockElement('g', { 'data-map-region-symbol': '' });
    regSym11.append(new MockElement('span', { 'data-map-region-count': '' }));
    regBtn11.append(regSym11);
    svg.append(boundary11, regBtn11);

    // 7 clustered pins (중구) + 1 single pin (강남구) with HTML-like characters to verify textContent-only safety
    const orgSpecs = [
        { id: 'g1', name: '묶음기관 1', x: '250.0', y: '150.0', lat: 37.5600, lng: 126.9700, topics: 'wages', sigungu: '11:중구' },
        { id: 'g2', name: '묶음기관 2', x: '250.2', y: '150.1', lat: 37.5602, lng: 126.9702, topics: 'wages', sigungu: '11:중구' },
        { id: 'g3', name: '묶음기관 3', x: '250.4', y: '150.2', lat: 37.5604, lng: 126.9704, topics: 'wages', sigungu: '11:중구' },
        { id: 'g4', name: '묶음기관 4', x: '250.6', y: '150.3', lat: 37.5606, lng: 126.9706, topics: 'wages', sigungu: '11:중구' },
        { id: 'g5', name: '묶음기관 5', x: '250.8', y: '150.4', lat: 37.5608, lng: 126.9708, topics: 'wages', sigungu: '11:중구' },
        { id: 'g6', name: '묶음기관 6', x: '251.0', y: '150.5', lat: 37.5610, lng: 126.9710, topics: 'injury', sigungu: '11:중구' },
        { id: 'g7', name: '묶음기관 7', x: '251.2', y: '150.6', lat: 37.5612, lng: 126.9712, topics: 'injury', sigungu: '11:중구' },
        { id: 's1', name: '<b>단독기관</b> & 센터', x: '285.0', y: '155.0', lat: 37.5500, lng: 127.1800, topics: 'wages', sigungu: '11:강남구' },
    ];
    const results = new MockElement('section', { class: 'map-results' });
    const resultsTitle = new MockElement('h2', { id: 'map-results-title' });
    const countEl = new MockElement('span', { 'data-map-count': '' });
    resultsTitle.append(countEl);
    const scopeEl = new MockElement('p', { 'data-map-scope': '' });
    const clusterBanner = new MockElement('div', { 'data-map-cluster-banner': '' });
    const clusterTitle = new MockElement('strong', { 'data-map-cluster-title': '' });
    const clusterSubtitle = new MockElement('span', { 'data-map-cluster-subtitle': '' });
    const clusterClear = new MockElement('button', { 'data-map-cluster-clear': '' });
    clusterBanner.append(clusterTitle, clusterSubtitle, clusterClear);
    const clusterDock = new MockElement('div', { 'data-map-cluster-dock': '' });
    const clusterDockText = new MockElement('p', { 'data-map-cluster-dock-text': '' });
    const clusterJump = new MockElement('button', { 'data-map-cluster-jump': '' });
    clusterDock.append(clusterDockText, clusterJump);
    const clusterFooter = new MockElement('div', { 'data-map-cluster-footer': '' });
    const clusterFooterBtn = new MockElement('button', { 'data-map-cluster-footer-button': '' });
    clusterFooter.append(clusterFooterBtn);
    const emptyBox = new MockElement('div', { 'data-map-empty': '' });
    const emptyTitle = new MockElement('h3', { 'data-map-empty-title': '' });
    const emptyBody = new MockElement('p', { 'data-map-empty-body': '' });
    const clearBtn = new MockElement('button', { 'data-map-clear': '' });
    emptyBox.append(emptyTitle, emptyBody, clearBtn);
    const list = new MockElement('div', { 'data-map-list': '' });
    const pagination = new MockElement('div', { 'data-map-pagination': '' });
    const moreBtn = new MockElement('button', { 'data-map-more': '' });
    pagination.append(moreBtn);
    const announcement = new MockElement('p', { 'data-map-announcement': '' });
    const pinChoices = new MockElement('div', { 'data-map-pin-choices': '' });
    const zoomIn = new MockElement('button', { 'data-map-zoom': 'in' });
    const zoomOut = new MockElement('button', { 'data-map-zoom': 'out' });
    const googleLayer = new MockElement('div', { 'data-map-google-src': '/younglabor/map/google' });

    const pinEls = new Map();
    for (const spec of orgSpecs) {
        const pin = new MockElement('g', { class: 'map-pin', 'data-map-pin': spec.id, 'data-x': spec.x, 'data-y': spec.y });
        pin._doc = doc;
        const sym = new MockElement('g', { 'data-map-pin-symbol': '' });
        const hit = new MockElement('circle', { class: 'map-pin-hit' });
        hit._rect = spec.id === 's1'
            ? { left: 540, top: 10, right: 584, bottom: 54, width: 44, height: 44 }
            : { left: 200, top: 200, right: 244, bottom: 244, width: 44, height: 44 };
        sym.append(hit, new MockElement('text', { class: 'map-pin-count' }));
        pin.append(sym);
        svg.append(pin);
        pinEls.set(spec.id, pin);

        const card = new MockElement('details', {
            'data-entry': spec.id, 'data-search': spec.name + ' 서울특별시',
            'data-regions': '11', 'data-topics': spec.topics, 'data-sigungu': spec.sigungu, 'data-map-visit-confirmed': '',
        });
        card._doc = doc;
        const summary = new MockElement('summary');
        summary.append(new MockElement('span', { class: 'map-result-name' }, spec.name), new MockElement('span', { 'data-map-distance': '' }));
        card.append(summary);
        list.append(card);
    }

    nativeLayer.append(svg, zoomIn, zoomOut, nativeTooltip);
    results.append(resultsTitle, scopeEl, clusterBanner, emptyBox, list, clusterFooter, pagination);
    layout.append(mapTitle, refit, reset, pinSummary, googleStatus, nativeLayer, googleLayer, clusterDock, pinChoices, results);
    explorer.append(search, regionSelect, areaRegion, areaSigungu, sigunguNote, visitOnly, controls, viewToggle, skip, layout, announcement);

    const parentWindowListeners = new Map();
    const frameWindowListeners = new Map();
    const parentMessageListeners = [];
    const frameMessageListeners = [];
    const parentWindow = {
        innerWidth: 1280,
        location: { href: 'http://127.0.0.1/younglabor/map', origin: 'http://127.0.0.1' },
        addEventListener: (type, fn) => {
            if (type === 'message') parentMessageListeners.push(fn);
            if (!parentWindowListeners.has(type)) parentWindowListeners.set(type, []);
            parentWindowListeners.get(type).push(fn);
        },
        dispatch: (type, ev = {}) => {
            for (const fn of (parentWindowListeners.get(type) ?? [])) fn(ev);
        },
        postMessage(data) {
            for (const fn of parentMessageListeners) fn({ source: iframeWindow, origin: 'null', data });
        },
    };
    const iframeWindow = {
        location: { origin: 'http://127.0.0.1' },
        parent: parentWindow,
        addEventListener: (type, fn) => {
            if (type === 'message') frameMessageListeners.push(fn);
            if (!frameWindowListeners.has(type)) frameWindowListeners.set(type, []);
            frameWindowListeners.get(type).push(fn);
        },
        dispatch: (type, ev = {}) => {
            for (const fn of (frameWindowListeners.get(type) ?? [])) fn(ev);
        },
        postMessage(data) {
            for (const fn of frameMessageListeners) fn({ source: parentWindow, origin: 'http://127.0.0.1', data });
        },
    };
    let nativeHitTarget = null;
    doc.elementFromPoint = () => nativeHitTarget;
    doc.querySelector = sel => sel === '[data-map-explorer]' ? explorer : explorer.querySelector(sel);
    doc.createElement = tag => {
        const el = new MockElement(tag);
        el.ownerDocument = doc;
        if (tag === 'iframe') el.contentWindow = iframeWindow;
        return el;
    };

    const pendingTimers = [];
    const flushTimers = () => {
        while (pendingTimers.length) pendingTimers.shift()();
    };
    const scheduleTimer = (fn, ms = 0) => {
        if (ms === 0) pendingTimers.push(fn);
        return pendingTimers.length;
    };
    const noopTimer = () => 0;
    const parentCtx = {
        window: parentWindow, document: doc, HTMLElement: MockElement, URL, URLSearchParams, Intl,
        ResizeObserver: class { observe() {} }, setTimeout: scheduleTimer, clearTimeout: noopTimer,
    };
    parentCtx.window.ResizeObserver = parentCtx.ResizeObserver;
    vm.runInNewContext(pinsSrc, parentCtx);
    vm.runInNewContext(mapSrc, parentCtx);

    // 1) Native single pin hover (mouse): shows literal textContent, clamps top-right edge, no title attribute
    const singlePin = pinEls.get('s1');
    assert.equal(singlePin.getAttribute('title'), null);
    singlePin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 560, clientY: 32, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);
    assert.equal(nativeTooltip.getAttribute('aria-hidden'), 'true');
    assert.equal(nativeTooltip.children.length, 1);
    assert.equal(nativeTooltip.children[0].textContent, '<b>단독기관</b> & 센터');
    assert.equal(nativeTooltip.dataset.placement, 'bottom', '상단 가장자리 핀은 툴팁이 아래로 뒤집혀야 한다');
    assert(parseInt(nativeTooltip.style.left, 10) + nativeTooltip.offsetWidth <= 600 - 8, '우측 가장자리에서 잘리지 않아야 한다');

    // 2) pointerleave on pin and svg hides tooltip; off-map leave coords must NOT reopen tooltip on later redraw (Fix A)
    singlePin.dispatch('pointerleave');
    assert.equal(nativeTooltip.hidden, true);
    singlePin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 560, clientY: 32, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);
    svg.dispatch('pointerleave', { pointerType: 'mouse', pointerId: 1, clientX: 560, clientY: 5 });
    assert.equal(nativeTooltip.hidden, true, '자체 SVG 밖으로 나갈 때 툴팁이 사라져야 한다');
    nativeHitTarget = singlePin;
    zoomIn.dispatch('click');
    assert.equal(nativeTooltip.hidden, true, '지도 밖으로 나간 뒤 다시 그려도 옛 좌표로 툴팁이 뜨지 않아야 한다');
    zoomOut.dispatch('click');

    // 2b) Window scroll invalidates pre-scroll mouse coordinates so redraw does NOT open a phantom tooltip (Fix A)
    singlePin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 560, clientY: 32, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);
    parentWindow.dispatch('scroll');
    nativeHitTarget = singlePin;
    zoomIn.dispatch('click');
    assert.equal(nativeTooltip.hidden, true, '스크롤 뒤 다시 그릴 때 스크롤 전 좌표로 툴팁이 뜨지 않아야 한다');
    zoomOut.dispatch('click');
    nativeHitTarget = null;

    // 2c) Missed pointerup on native map recovers immediately when mouse moves/enters with buttons=0 (Fix B)
    singlePin.dispatch('pointerdown', { pointerType: 'mouse', clientX: 560, clientY: 32, buttons: 1 });
    assert.equal(nativeTooltip.hidden, true);
    singlePin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 560, clientY: 32, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false, '자체 지도에서 pointerup을 놓쳐도 buttons=0 진입에서 복구되어야 한다');
    singlePin.dispatch('pointerleave');

    // 3) Native touch pointerenter must NOT open tooltip
    singlePin.dispatch('pointerenter', { pointerType: 'touch' });
    assert.equal(nativeTooltip.hidden, true);

    // 4) Native cluster pin (7 orgs): shows 5 lines + '외 2곳' (5 + 2 === 7)
    const clusterPin = pinEls.get('g1');
    assert.equal(clusterPin.querySelector('.map-pin-count').textContent, '7');
    clusterPin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 220, clientY: 220, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);
    const nativeLines = nativeTooltip.children.filter(c => c.classList.contains('map-pin-tooltip-line'));
    const nativeMore = nativeTooltip.children.find(c => c.classList.contains('map-pin-tooltip-more'));
    assert.equal(nativeLines.length, 5);
    assert.equal(nativeMore.textContent, '외 2곳');
    assert.equal(nativeLines.length + 2, 7);

    // 5) Escape keeps tooltip closed while cursor moves inside the SAME pin, reopens after pointerleave -> pointerenter
    doc.dispatch('keydown', { key: 'Escape' });
    assert.equal(nativeTooltip.hidden, true);
    clusterPin.dispatch('pointermove', { pointerType: 'mouse', clientX: 225, clientY: 222, buttons: 0 });
    assert.equal(nativeTooltip.hidden, true, 'Esc로 닫은 뒤 같은 핀 안에서 움직여도 다시 뜨지 않아야 한다');
    clusterPin.dispatch('pointerleave');
    clusterPin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 225, clientY: 222, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false, 'Esc 뒤 핀을 벗어났다가 다시 올리면 툴팁이 열려야 한다');

    // 6) pointerdown hides tooltip; after pointerup, pointermove inside same pin with buttons=0 restores tooltip (Defect 1)
    clusterPin.dispatch('pointerdown', { pointerType: 'mouse', clientX: 225, clientY: 222, buttons: 1 });
    assert.equal(nativeTooltip.hidden, true);
    clusterPin.dispatch('pointermove', { pointerType: 'mouse', clientX: 228, clientY: 222, buttons: 1 });
    assert.equal(nativeTooltip.hidden, true, '마우스 단추를 누른 상태의 이동에서는 뜨지 않아야 한다');
    parentWindow.dispatch('pointerup', { pointerType: 'mouse' });
    clusterPin.dispatch('pointermove', { pointerType: 'mouse', clientX: 230, clientY: 222, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false, '단추를 놓은 뒤 같은 핀 안에서 움직이면 이름이 다시 보여야 한다');

    // 7) Redraw (zoom) updates tooltip to the new pin under cursor, or closes if no pin under cursor (Defect 1)
    nativeHitTarget = singlePin;
    zoomIn.dispatch('click');
    assert.equal(nativeTooltip.hidden, false, '다시 그린 뒤 커서 아래 핀이 있으면 새 핀 이름을 보여야 한다');
    assert.equal(nativeTooltip.children[0].textContent, '<b>단독기관</b> & 센터');
    nativeHitTarget = null;
    zoomOut.dispatch('click');
    assert.equal(nativeTooltip.hidden, true, '다시 그린 뒤 커서 아래 핀이 없으면 툴팁을 닫아야 한다');

    // 7b) Drag finish on zoomed native SVG re-shows tooltip under cursor via stopDrag sync (Re-review gap)
    zoomIn.dispatch('click');
    nativeHitTarget = singlePin;
    svg.dispatch('pointerdown', { pointerType: 'mouse', pointerId: 1, button: 0, isPrimary: true, clientX: 200, clientY: 200, buttons: 1 });
    svg.dispatch('pointermove', { pointerType: 'mouse', pointerId: 1, clientX: 215, clientY: 200, buttons: 1 });
    assert.equal(nativeTooltip.hidden, true, '자체 지도 드래그 중에는 툴팁이 숨겨져야 한다');
    svg.dispatch('pointerup', { pointerType: 'mouse', pointerId: 1, clientX: 215, clientY: 200, buttons: 0 });
    flushTimers();
    assert.equal(nativeTooltip.hidden, false, '드래그 종료 뒤 커서 아래 핀이 있으면 툴팁이 다시 표시되어야 한다');
    zoomOut.dispatch('click');
    svg.dispatch('pointerleave', { pointerType: 'mouse', pointerId: 1 });
    nativeHitTarget = null;

    // 8) Keyboard :focus-visible opens tooltip; preserved on redraw even when mouse is on empty space; Esc keeps it closed (Fix C)
    clusterPin._focusVisible = false;
    clusterPin.dispatch('focus');
    assert.equal(nativeTooltip.hidden, true);
    svg.dispatch('pointermove', { pointerType: 'mouse', clientX: 20, clientY: 20, buttons: 0 });
    nativeHitTarget = null;
    doc.activeElement = clusterPin;
    clusterPin._focusVisible = true;
    clusterPin.dispatch('focus');
    assert.equal(nativeTooltip.hidden, false);
    zoomIn.dispatch('click');
    assert.equal(nativeTooltip.hidden, false, '자체 지도 빈 곳에 마우스가 있어도 키보드 포커스 핀 툴팁이 유지되어야 한다');
    doc.dispatch('keydown', { key: 'Escape' });
    assert.equal(nativeTooltip.hidden, true);
    zoomOut.dispatch('click');
    assert.equal(nativeTooltip.hidden, true, '키보드 포커스 핀을 Esc로 닫은 뒤 다시 그려도 유지되지 않아야 한다');
    clusterPin.dispatch('blur');
    doc.activeElement = null;
    svg.dispatch('pointerleave', { pointerType: 'mouse', pointerId: 1 });

    // 9) PR #43 sigungu change clears old tooltip and preserves sigungu options/counts
    clusterPin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 220, clientY: 220, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);
    nativeHitTarget = null;
    areaSigungu.value = '강남구';
    areaSigungu.dispatch('change');
    assert.equal(nativeTooltip.hidden, true, '시·군·구 변경 시 옛 툴팁이 남지 않아야 한다');
    assert.equal(countEl.textContent, '1', 'PR #43 시·군·구 선택 건수가 그대로 유지되어야 한다');
    areaSigungu.value = '';
    areaSigungu.dispatch('change');
    assert.equal(countEl.textContent, '8');

    // 10) Filter change clears tooltip
    clusterPin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 220, clientY: 220, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);
    topicWages.dispatch('click');
    assert.equal(nativeTooltip.hidden, true, '필터 변경 시 툴팁이 남지 않아야 한다');
    topicAll.dispatch('click');

    // 11) List view toggle (setView) hides tooltip even if cursor coordinates remain over a pin (Gap 3)
    nativeHitTarget = singlePin;
    singlePin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 560, clientY: 32, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);
    viewToggle.dispatch('click');
    assert.equal(nativeTooltip.hidden, true, '목록으로 접을 때 툴팁이 사라져야 한다');
    viewToggle.dispatch('click');
    nativeHitTarget = null;

    // 12) Switching to Google map (syncGoogle active=true) hides native tooltip (Gap 4)
    nativeHitTarget = singlePin;
    singlePin.dispatch('pointerenter', { pointerType: 'mouse', clientX: 560, clientY: 32, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);

    // 13) Google iframe tooltip: single + cluster, idle persistence & draw cleanup, pointermove, focus guards, Esc & message validation
    const googleContainer = new MockElement('main', { id: 'google-region', 'data-map-source': 'https://maps.googleapis.com/mock' });
    googleContainer._rect = { left: 0, top: 0, right: 600, bottom: 450, width: 600, height: 450 };
    const googleTooltip = new MockElement('div', { id: 'google-pin-tooltip', class: 'map-pin-tooltip', 'aria-hidden': 'true' });
    googleTooltip.hidden = true;
    const googlePointsEl = new MockElement('script', { id: 'google-regional-points' }, JSON.stringify({
        areas: { 11: { south: 37.4, north: 37.7, west: 126.7, east: 127.2 } },
        pins: Object.fromEntries(orgSpecs.map(s => [s.id, { name: s.name, region: '11', lat: s.lat, lng: s.lng }])),
        candidates: {},
    }));
    let googleHitTarget = null;
    let googleKeyboardMode = false;
    const googleDocListeners = new Map();
    const googleDoc = {
        activeElement: null,
        body: new MockElement('body'),
        head: new MockElement('head'),
        elementFromPoint: () => googleHitTarget,
        getElementById: id => id === 'google-region' ? googleContainer : id === 'google-regional-points' ? googlePointsEl : id === 'google-pin-tooltip' ? googleTooltip : null,
        createElement: tag => {
            const el = new MockElement(tag);
            el.ownerDocument = googleDoc;
            el._doc = googleDoc;
            if (tag === 'button') el._focusVisible = googleKeyboardMode;
            return el;
        },
        addEventListener: (type, fn) => {
            if (!googleDocListeners.has(type)) googleDocListeners.set(type, []);
            googleDocListeners.get(type).push(fn);
        },
        dispatch: (type, ev = {}) => {
            for (const fn of (googleDocListeners.get(type) ?? [])) fn(ev);
        },
    };
    googleTooltip.ownerDocument = googleDoc;
    const mapEvents = new Map();
    let projectionScale = 500;
    const mockGoogleApi = {
        maps: {
            LatLng: class { constructor(lat, lng) { this._lat = lat; this._lng = lng; } lat() { return this._lat; } lng() { return this._lng; } },
            LatLngBounds: class { extend() {} },
            event: {
                addListenerOnce: (m, name, fn) => { if (name === 'tilesloaded') fn(); return null; },
                addListener: (m, name, fn) => {
                    if (!mapEvents.has(name)) mapEvents.set(name, []);
                    mapEvents.get(name).push(fn);
                    return null;
                },
                removeListener: () => {},
            },
            importLibrary: async () => ({
                Map: class {
                    constructor() { this._zoom = 11; }
                    getZoom() { return this._zoom; }
                    setZoom(z) { this._zoom = z; }
                    setCenter() {}
                    panTo() {}
                    fitBounds() { this._zoom = 13; }
                },
                OverlayView: class {
                    static preventMapHitsFrom() {}
                    setMap(m) { this.map = m; if (m) this.onAdd(); }
                    getPanes() { return { overlayMouseTarget: googleContainer }; }
                    getProjection() {
                        return { fromLatLngToDivPixel: ll => ({ x: (ll.lng() - 126.97) * projectionScale, y: (37.56 - ll.lat()) * projectionScale }) };
                    }
                },
            }),
        },
    };
    const googleCtx = { window: iframeWindow, document: googleDoc, google: mockGoogleApi, setTimeout: noopTimer, clearTimeout: noopTimer };
    vm.runInNewContext(pinsSrc, googleCtx);
    vm.runInNewContext(googleSrc, googleCtx);
    await iframeWindow.younglaborGoogleInit();

    assert.equal(nativeTooltip.hidden, true, 'Google 지도로 전환될 때 자체 지도 툴팁이 즉시 닫혀야 한다');
    nativeHitTarget = null;

    const googleClusterBtn = googleContainer.querySelectorAll('button').find(btn => btn.hasAttribute('data-group') && btn.textContent === '7');
    const googleSingleBtn = googleContainer.querySelectorAll('button').find(btn => !btn.hasAttribute('data-group'));
    assert(googleClusterBtn && googleSingleBtn, 'Google 모의 오버레이에 묶음(7) 핀과 단독 핀이 모두 생성되어야 한다');
    assert.equal(googleClusterBtn.getAttribute('title'), null);
    assert.equal(googleSingleBtn.getAttribute('title'), null);

    // Google single pin mouse hover
    googleHitTarget = googleSingleBtn;
    googleSingleBtn.dispatch('pointerenter', { pointerType: 'mouse', clientX: 105, clientY: 5, buttons: 0 });
    assert.equal(googleTooltip.hidden, false);
    assert.equal(googleTooltip.children.length, 1);
    assert.equal(googleTooltip.children[0].textContent, '<b>단독기관</b> & 센터');

    // Google idle keeps tooltip visible while cursor stays on pin (Defect 1)
    for (const fn of (mapEvents.get('idle') ?? [])) fn();
    assert.equal(googleTooltip.hidden, false, 'Google idle 뒤 커서가 핀 위에 남아 있으면 툴팁이 유지되어야 한다');

    // Google idle switches tooltip to new pin under cursor, or hides when no pin under cursor (Defect 1)
    googleHitTarget = googleClusterBtn;
    for (const fn of (mapEvents.get('idle') ?? [])) fn();
    assert.equal(googleTooltip.hidden, false);
    assert.equal(googleTooltip.children.filter(c => c.classList.contains('map-pin-tooltip-line')).length, 5);
    assert.equal(googleTooltip.children.find(c => c.classList.contains('map-pin-tooltip-more')).textContent, '외 2곳');

    googleHitTarget = null;
    for (const fn of (mapEvents.get('idle') ?? [])) fn();
    assert.equal(googleTooltip.hidden, true, 'Google idle 뒤 커서 아래 핀이 없으면 툴팁을 닫아야 한다');

    // Google touch ignored
    googleSingleBtn.dispatch('pointerenter', { pointerType: 'touch' });
    assert.equal(googleTooltip.hidden, true);

    // Google pointerdown -> pointerup -> pointermove inside pin restores tooltip (Defect 1)
    googleHitTarget = googleSingleBtn;
    googleSingleBtn.dispatch('pointerenter', { pointerType: 'mouse', clientX: 105, clientY: 5, buttons: 0 });
    googleSingleBtn.dispatch('pointerdown', { pointerType: 'mouse', clientX: 105, clientY: 5, buttons: 1 });
    assert.equal(googleTooltip.hidden, true);
    googleSingleBtn.dispatch('pointermove', { pointerType: 'mouse', clientX: 108, clientY: 5, buttons: 1 });
    assert.equal(googleTooltip.hidden, true);
    iframeWindow.dispatch('pointerup', { pointerType: 'mouse' });
    googleSingleBtn.dispatch('pointermove', { pointerType: 'mouse', clientX: 110, clientY: 5, buttons: 0 });
    assert.equal(googleTooltip.hidden, false, 'Google 핀에서 놓은 뒤 같은 핀 안에서 움직이면 툴팁이 다시 열려야 한다');

    // Google Escape keeps tooltip closed until leaving the pin and returning
    googleDoc.dispatch('keydown', { key: 'Escape' });
    assert.equal(googleTooltip.hidden, true);
    googleSingleBtn.dispatch('pointermove', { pointerType: 'mouse', clientX: 112, clientY: 5, buttons: 0 });
    assert.equal(googleTooltip.hidden, true, 'Esc 뒤 같은 Google 핀 안에서 움직여도 다시 뜨지 않아야 한다');
    for (const fn of (mapEvents.get('idle') ?? [])) fn();
    assert.equal(googleTooltip.hidden, true, 'Esc 뒤 idle이 와도 같은 Google 핀에서 다시 뜨지 않아야 한다');
    googleSingleBtn.dispatch('pointerleave');
    googleSingleBtn.dispatch('pointerenter', { pointerType: 'mouse', clientX: 112, clientY: 5, buttons: 0 });
    assert.equal(googleTooltip.hidden, false);

    // Google dragstart hides tooltip; idle ends drag state
    for (const fn of (mapEvents.get('dragstart') ?? [])) fn();
    assert.equal(googleTooltip.hidden, true);
    googleSingleBtn.dispatch('pointerleave');
    googleContainer.dispatch('pointerleave');
    googleHitTarget = null;
    for (const fn of (mapEvents.get('idle') ?? [])) fn();

    // Google missed pointerup (e.g. right-click/preventMapHitsFrom) recovers on buttons=0 enter/move (Fix B)
    googleSingleBtn.dispatch('pointerdown', { pointerType: 'mouse', clientX: 105, clientY: 5, buttons: 1 });
    assert.equal(googleTooltip.hidden, true);
    googleClusterBtn.dispatch('pointerenter', { pointerType: 'mouse', clientX: 0, clientY: 0, buttons: 0 });
    assert.equal(googleTooltip.hidden, false, 'Google에서 pointerup을 놓쳐도 buttons=0 진입 시 툴팁이 복구되어야 한다');
    googleClusterBtn.dispatch('pointerleave');

    // Google dragstart + leave-map resets stuck dragging/pointer state (Fix B)
    for (const fn of (mapEvents.get('dragstart') ?? [])) fn();
    googleLayer.dispatch('pointerleave');
    googleSingleBtn.dispatch('pointerenter', { pointerType: 'mouse', clientX: 105, clientY: 5, buttons: 0 });
    assert.equal(googleTooltip.hidden, false, '프레임 이탈 뒤 돌아오면 드래그/누름 상태가 풀려 툴팁이 열려야 한다');
    googleSingleBtn.dispatch('pointerleave');

    // Google keyboard focus stays visible across idle even when mouse sits on empty map space (Fix C)
    googleContainer.dispatch('pointermove', { pointerType: 'mouse', clientX: 50, clientY: 50, buttons: 0 });
    googleHitTarget = null;
    googleSingleBtn._focusVisible = false;
    googleSingleBtn.dispatch('focus');
    assert.equal(googleTooltip.hidden, true, 'Google 핀의 비키보드 포커스는 툴팁을 열지 않아야 한다');
    googleDoc.activeElement = googleSingleBtn;
    googleSingleBtn._focusVisible = true;
    googleSingleBtn.dispatch('focus');
    assert.equal(googleTooltip.hidden, false);
    for (const fn of (mapEvents.get('idle') ?? [])) fn();
    assert.equal(googleTooltip.hidden, false, '마우스가 Google 지도 빈 곳에 있어도 키보드 포커스 핀 툴팁이 idle 뒤 유지되어야 한다');
    googleDoc.dispatch('keydown', { key: 'Escape' });
    assert.equal(googleTooltip.hidden, true);
    for (const fn of (mapEvents.get('idle') ?? [])) fn();
    assert.equal(googleTooltip.hidden, true, 'Google 키보드 포커스 핀을 Esc로 닫은 뒤 idle이 와도 다시 뜨지 않아야 한다');
    googleSingleBtn.dispatch('blur');
    googleDoc.activeElement = null;
    googleContainer.dispatch('pointerleave');

    // Keyboard Enter/click zoom on Google cluster restores focus silently via suppressFocusTooltip (Gap 2)
    googleDoc.activeElement = googleClusterBtn;
    googleClusterBtn._focusVisible = true;
    googleKeyboardMode = true;
    projectionScale = 200000;
    googleClusterBtn.dispatch('click');
    googleKeyboardMode = false;
    const focusedAfterZoom = googleDoc.activeElement;
    assert(focusedAfterZoom && focusedAfterZoom !== googleClusterBtn, 'Google 묶음 확대 뒤 분할된 핀으로 포커스가 이동해야 한다');
    assert.equal(googleTooltip.hidden, true, 'Google 묶음 확대 직후 복원된 포커스는 툴팁을 자동으로 띄우지 않아야 한다');
    projectionScale = 500;
    // Redraw back to 7-cluster
    for (const fn of (mapEvents.get('idle') ?? [])) fn();
    const googleClusterBtn2 = googleContainer.querySelectorAll('button').find(btn => btn.hasAttribute('data-group') && btn.textContent === '7');

    // Google draw() removes stale tooltip when hovered pin disappears on filter change (Gap 1)
    googleClusterBtn2.dispatch('pointerenter', { pointerType: 'mouse', clientX: 0, clientY: 0, buttons: 0 });
    assert.equal(googleTooltip.hidden, false);
    googleDoc.elementFromPoint = undefined;
    topicWages.dispatch('click');
    assert.equal(googleTooltip.hidden, true, '필터 변경으로 기존 Google 핀이 사라지면 draw()가 옛 툴팁을 닫아야 한다');
    googleDoc.elementFromPoint = () => googleHitTarget;
    topicAll.dispatch('click');
    const googleClusterBtn3 = googleContainer.querySelectorAll('button').find(btn => btn.hasAttribute('data-group') && btn.textContent === '7');

    // Parent Escape closes active Google iframe tooltip via validated message; leaving googleLayer clears Esc state via leave-map
    googleHitTarget = googleClusterBtn3;
    googleClusterBtn3.dispatch('pointerenter', { pointerType: 'mouse', clientX: 0, clientY: 0, buttons: 0 });
    assert.equal(googleTooltip.hidden, false);
    doc.dispatch('keydown', { key: 'Escape' });
    assert.equal(googleTooltip.hidden, true);
    googleLayer.dispatch('pointerleave');
    googleClusterBtn3.dispatch('pointerenter', { pointerType: 'mouse', clientX: 0, clientY: 0, buttons: 0 });
    assert.equal(googleTooltip.hidden, false, '상위 googleLayer 이탈 뒤 다시 진입하면 Google 툴팁이 열려야 한다');
    googleLayer.dispatch('pointerleave');
    assert.equal(googleTooltip.hidden, true, '상위 googleLayer 이탈 시 Google 툴팁이 즉시 닫혀야 한다');

    // Invalid cross-origin hide-tooltip message is ignored
    googleClusterBtn3.dispatch('pointerenter', { pointerType: 'mouse', clientX: 0, clientY: 0, buttons: 0 });
    assert.equal(googleTooltip.hidden, false);
    for (const fn of frameMessageListeners) {
        fn({ source: parentWindow, origin: 'https://evil.example', data: { channel: 'younglabor-regional-map', type: 'hide-tooltip' } });
    }
    assert.equal(googleTooltip.hidden, false, '출처가 다른 메시지는 툴팁 상태를 바꾸지 않아야 한다');
});

test('자체 지도와 Google 지도가 로고 있는 개별 핀만 로고로 표시하고 묶음 숨김 및 이미지 로드 실패 폴백을 처리한다', async () => {
    const repoRoot = path.resolve(__dirname, '..');
    const pinsSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-pins.js'), 'utf8');
    const mapSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map.js'), 'utf8');
    const googleSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-google.js'), 'utf8');

    class MockElement {
        constructor(tag, attrs = {}, text = '') {
            this.tagName = tag.toUpperCase();
            this.attrs = new Map();
            this.dataset = {};
            this.children = [];
            this.parentElement = null;
            this.hidden = false;
            this.open = false;
            this.disabled = false;
            this.checked = false;
            this.value = '';
            this.scrollTop = 0;
            this.style = { setProperty(n, v) { this[n] = v; }, getPropertyValue(n) { return this[n] ?? ''; } };
            this._text = text;
            this._listeners = new Map();
            this.classList = {
                _set: new Set(),
                add: (...cls) => cls.forEach(c => this.classList._set.add(c)),
                remove: (...cls) => cls.forEach(c => this.classList._set.delete(c)),
                toggle: (c, force) => {
                    const on = force === undefined ? !this.classList._set.has(c) : Boolean(force);
                    if (on) this.classList._set.add(c); else this.classList._set.delete(c);
                    return on;
                },
                contains: c => this.classList._set.has(c),
            };
            for (const [k, v] of Object.entries(attrs)) {
                if (k === 'class') v.split(' ').filter(Boolean).forEach(c => this.classList._set.add(c));
                else this.setAttribute(k, v);
            }
        }
        get className() { return Array.from(this.classList._set).join(' '); }
        set className(val) { this.classList._set = new Set(String(val ?? '').split(/\s+/).filter(Boolean)); }
        get textContent() { return this.children.length ? this.children.map(c => c.textContent).join('') : this._text; }
        set textContent(val) { this.children = []; this._text = String(val ?? ''); }
        setAttribute(name, val) {
            const str = String(val);
            this.attrs.set(name, str);
            if (name === 'id') this.id = str;
            if (name === 'class') this.className = str;
            if (name === 'hidden') this.hidden = true;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                this.dataset[key] = str;
            }
        }
        getAttribute(name) { return this.attrs.has(name) ? this.attrs.get(name) : null; }
        hasAttribute(name) { return name === 'hidden' ? (this.hidden || this.attrs.has('hidden')) : this.attrs.has(name); }
        removeAttribute(name) {
            this.attrs.delete(name);
            if (name === 'hidden') this.hidden = false;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                delete this.dataset[key];
            }
        }
        toggleAttribute(name, force) {
            const on = force === undefined ? !this.hasAttribute(name) : Boolean(force);
            if (on) this.setAttribute(name, ''); else this.removeAttribute(name);
            return on;
        }
        append(...nodes) {
            for (const node of nodes) {
                if (node.parentElement) {
                    const idx = node.parentElement.children.indexOf(node);
                    if (idx >= 0) node.parentElement.children.splice(idx, 1);
                }
                node.parentElement = this;
                this.children.push(node);
            }
        }
        replaceChildren(...nodes) { this.children = []; this._text = ''; this.append(...nodes); }
        remove() {
            if (!this.parentElement) return;
            const idx = this.parentElement.children.indexOf(this);
            if (idx >= 0) this.parentElement.children.splice(idx, 1);
            this.parentElement = null;
        }
        addEventListener(type, fn) {
            if (!this._listeners.has(type)) this._listeners.set(type, []);
            this._listeners.get(type).push(fn);
        }
        dispatch(type, event = {}) {
            const ev = { type, target: this, preventDefault() {}, stopPropagation() {}, ...event };
            for (const fn of (this._listeners.get(type) ?? [])) fn(ev);
        }
        matches(sel) {
            return sel.split(',').some(part => {
                const s = part.trim();
                if (s.includes(':not([hidden])')) return !this.hasAttribute('hidden') && this.matches(s.replace(':not([hidden])', ''));
                if (s.startsWith('#')) return this.id === s.slice(1);
                if (s.startsWith('.')) return this.classList.contains(s.slice(1));
                const attrEq = s.match(/^\[([a-z0-9-]+)="([^"]*)"\]$/i);
                if (attrEq) return this.getAttribute(attrEq[1]) === attrEq[2];
                const attrOnly = s.match(/^\[([a-z0-9-]+)\]$/i);
                if (attrOnly) return this.hasAttribute(attrOnly[1]);
                return this.tagName.toLowerCase() === s.toLowerCase();
            });
        }
        querySelectorAll(sel) {
            const out = [];
            const parts = sel.trim().split(/\s+/);
            const visit = (node, depth) => {
                for (const child of node.children) {
                    if (child.matches && child.matches(parts[depth])) {
                        if (depth === parts.length - 1) out.push(child);
                        else visit(child, depth + 1);
                    }
                    visit(child, depth);
                }
            };
            visit(this, 0);
            return out;
        }
        querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
        closest(sel) { let c = this; while (c) { if (c.matches?.(sel)) return c; c = c.parentElement; } return null; }
        contains(other) { let c = other; while (c) { if (c === this) return true; c = c.parentElement; } return false; }
        focus() {}
        scrollIntoView() {}
        getBBox() { return { x: 240, y: 145, width: 30, height: 25 }; }
        getScreenCTM() { return { a: 1, d: 1, e: 0, f: 0 }; }
    }

    const doc = {
        activeElement: null,
        createElement: tag => new MockElement(tag),
        createElementNS: (_, tag) => new MockElement(tag),
        createTextNode: text => ({ textContent: String(text), children: [] }),
    };
    const explorer = new MockElement('section', { 'data-map-explorer': '', 'data-result-label': '기관', 'data-region': '11', 'data-topic': '', 'data-view': 'map' });
    const search = new MockElement('input', { id: 'map-search' });
    const regionSelect = new MockElement('select', { 'data-map-region': '' });
    regionSelect.options = [new MockElement('option', { value: '' }, '전국'), new MockElement('option', { value: '11' }, '서울특별시')];
    Object.defineProperty(regionSelect, 'selectedOptions', { get: () => [regionSelect.options.find(o => o.value === regionSelect.value) || regionSelect.options[0]] });
    const areaRegion = new MockElement('select', { 'data-map-area-region': '' });
    areaRegion.append(new MockElement('option', { value: '' }, '전국'), new MockElement('option', { value: '11', 'data-label': '서울특별시' }, '서울특별시'));
    const areaSigungu = new MockElement('select', { 'data-map-area-sigungu': '' });
    const sigunguNote = new MockElement('p', { 'data-map-sigungu-note': '' });
    const visitOnly = new MockElement('input', { 'data-map-visit-only': '' });
    const controls = new MockElement('div', { 'data-map-control': '' });
    controls.append(new MockElement('button', { 'data-topic': '' }, '모든 상황'));
    const viewToggle = new MockElement('button', { 'data-map-view-toggle': '' });
    const skip = new MockElement('a', { 'data-map-skip': '' });
    const layout = new MockElement('div', { class: 'map-layout' });
    const mapTitle = new MockElement('h2', { 'data-map-title': '' });
    const refit = new MockElement('button', { 'data-map-refit': '' });
    const reset = new MockElement('button', { 'data-map-reset': '' });
    const pinSummary = new MockElement('p', { 'data-map-pin-summary': '' });
    const nativeLayer = new MockElement('div', { 'data-map-native': '' });
    const svg = new MockElement('svg', { 'data-map-svg': '' });
    svg.getScreenCTM = () => {
        const vb = (svg.getAttribute('viewBox') || '0 0 720 645').split(' ').map(Number);
        const s = 600 / (vb[2] || 720);
        return { a: s, d: s, e: -vb[0] * s, f: -vb[1] * s };
    };
    const boundary11 = new MockElement('path', { 'data-map-boundary': '11' });
    const regBtn11 = new MockElement('g', { 'data-map-region-button': '11', 'data-x': '255', 'data-y': '155', 'data-label': '서울특별시' });
    const regSym11 = new MockElement('g', { 'data-map-region-symbol': '' });
    regSym11.append(new MockElement('span', { 'data-map-region-count': '' }));
    regBtn11.append(regSym11);
    svg.append(boundary11, regBtn11);

    const specs = [
        { id: 'vLogo', name: '방문로고기관', x: '220.0', y: '140.0', lat: 37.56, lng: 126.90, org: 'government', label: '정부·교육청', office: false, logo: '/assets/images/labor-map/logos/moel.webp' },
        { id: 'oLogo', name: '사무실로고기관', x: '260.0', y: '140.0', lat: 37.56, lng: 127.05, org: 'civic', label: '민간 노동단체', office: true, logo: '/assets/images/labor-map/logos/younglabor.webp' },
        { id: 'brokenLogo', name: '오류로고기관', x: '220.0', y: '175.0', lat: 37.49, lng: 126.90, org: 'center', label: '지역 노동센터', office: false, logo: '/assets/images/labor-map/logos/broken.webp' },
        { id: 'noLogo', name: '로고없는기관', x: '260.0', y: '175.0', lat: 37.49, lng: 127.05, org: 'target', label: '이주·여성·청소년', office: true, logo: '' },
        { id: 'grpA', name: '묶음로고A', x: '300.0', y: '160.0', lat: 37.53, lng: 127.18, org: 'union', label: '노동조합', office: false, logo: '/assets/images/labor-map/logos/kctu.webp' },
        { id: 'grpB', name: '묶음로고B', x: '300.1', y: '160.1', lat: 37.5301, lng: 127.1801, org: 'union', label: '노동조합', office: false, logo: '/assets/images/labor-map/logos/kctu.webp' },
    ];
    const results = new MockElement('section', { class: 'map-results' });
    const resultsTitle = new MockElement('h2', { id: 'map-results-title' });
    resultsTitle.append(new MockElement('span', { 'data-map-count': '' }));
    const scopeEl = new MockElement('p', { 'data-map-scope': '' });
    const emptyBox = new MockElement('div', { 'data-map-empty': '' });
    emptyBox.append(new MockElement('h3', { 'data-map-empty-title': '' }), new MockElement('p', { 'data-map-empty-body': '' }), new MockElement('button', { 'data-map-clear': '' }));
    const list = new MockElement('div', { 'data-map-list': '' });
    const pagination = new MockElement('div', { 'data-map-pagination': '' });
    pagination.append(new MockElement('button', { 'data-map-more': '' }));
    const announcement = new MockElement('p', { 'data-map-announcement': '' });
    const pinChoices = new MockElement('div', { 'data-map-pin-choices': '' });
    const zoomIn = new MockElement('button', { 'data-map-zoom': 'in' });
    const zoomOut = new MockElement('button', { 'data-map-zoom': 'out' });

    const pinEls = new Map();
    for (const s of specs) {
        const pin = new MockElement('g', {
            class: 'map-pin', 'data-map-pin': s.id, 'data-x': s.x, 'data-y': s.y, 'data-org-type': s.org,
            ...(s.office ? { 'data-pin-kind': 'office' } : {}),
            ...(s.logo ? { 'data-pin-logo': s.logo } : {}),
        });
        const sym = new MockElement('g', { 'data-map-pin-symbol': '' });
        sym.append(new MockElement('text', { class: 'map-pin-count' }), new MockElement('g', { 'data-map-pin-mix': '' }));
        pin.append(sym);
        svg.append(pin);
        pinEls.set(s.id, pin);

        const card = new MockElement('details', {
            'data-entry': s.id, 'data-search': s.name + ' 서울특별시', 'data-regions': '11', 'data-topics': '',
            'data-org': s.org, 'data-org-label': s.label,
            ...(s.office ? { 'data-map-office': '11' } : { 'data-map-visit-confirmed': '' }),
        });
        const summary = new MockElement('summary');
        summary.append(new MockElement('span', { class: 'map-result-name' }, s.name), new MockElement('span', { 'data-map-distance': '' }));
        card.append(summary, new MockElement('button', { 'data-map-show-location': '' }));
        list.append(card);
    }

    nativeLayer.append(svg, zoomIn, zoomOut);
    results.append(resultsTitle, scopeEl, emptyBox, list, pagination);
    layout.append(mapTitle, refit, reset, pinSummary, nativeLayer, pinChoices, results);
    explorer.append(search, regionSelect, areaRegion, areaSigungu, sigunguNote, visitOnly, controls, viewToggle, skip, layout, announcement);

    doc.querySelector = sel => sel === '[data-map-explorer]' ? explorer : explorer.querySelector(sel);
    const parentWindow = { innerWidth: 1280, location: { href: 'http://127.0.0.1/younglabor/map', origin: 'http://127.0.0.1' }, addEventListener() {} };
    const parentCtx = { window: parentWindow, document: doc, HTMLElement: MockElement, URL, URLSearchParams, Intl, ResizeObserver: class { observe() {} }, setTimeout: () => 0, clearTimeout: () => 0 };
    parentCtx.window.ResizeObserver = parentCtx.ResizeObserver;
    vm.runInNewContext(pinsSrc, parentCtx);
    vm.runInNewContext(mapSrc, parentCtx);

    // 1) Visit single pin with logo -> circle clipPath, data-has-logo after load
    const vImg = pinEls.get('vLogo').querySelector('.map-pin-logo');
    assert(vImg, '로고 있는 방문 개별 핀에 SVG image 요소가 생성되어야 한다');
    assert.equal(vImg.getAttribute('href'), '/assets/images/labor-map/logos/moel.webp');
    assert.equal(vImg.getAttribute('clip-path'), 'url(#map-pin-clip-circle)');
    assert.equal(pinEls.get('vLogo').hasAttribute('data-has-logo'), false, '로드 전에는 기본 핀을 유지한다');
    vImg.dispatch('load');
    assert.equal(pinEls.get('vLogo').hasAttribute('data-has-logo'), true, '로드 완료 후 로고 핀으로 전환된다');

    // 2) Office single pin with logo -> square clipPath
    const oImg = pinEls.get('oLogo').querySelector('.map-pin-logo');
    assert(oImg, '로고 있는 사무실 개별 핀에 SVG image 요소가 생성되어야 한다');
    assert.equal(oImg.getAttribute('clip-path'), 'url(#map-pin-clip-square)');
    oImg.dispatch('load');
    assert.equal(pinEls.get('oLogo').hasAttribute('data-has-logo'), true);

    // 3) Single pin without logo -> no image, no data-has-logo
    assert.equal(pinEls.get('noLogo').querySelector('.map-pin-logo'), null, '로고 없는 기관은 기존 핀을 그대로 유지한다');
    assert.equal(pinEls.get('noLogo').hasAttribute('data-has-logo'), false);

    // 4) Cluster pin containing logo orgs -> number badge stays, logo hidden
    assert.equal(pinEls.get('grpA').querySelector('.map-pin-count').textContent, '2');
    assert.equal(pinEls.get('grpA').hasAttribute('data-has-logo'), false, '묶음 숫자 핀에는 로고를 적용하지 않는다');

    // 5) Image load failure -> fallback to default orgType pin and stays fallen back on redraw
    const bImg = pinEls.get('brokenLogo').querySelector('.map-pin-logo');
    assert(bImg);
    bImg.dispatch('error');
    assert.equal(pinEls.get('brokenLogo').hasAttribute('data-has-logo'), false);
    assert.equal(pinEls.get('brokenLogo').querySelector('.map-pin-logo'), null, '로드 실패 시 깨진 image 요소를 제거한다');
    zoomIn.dispatch('click');
    assert.equal(pinEls.get('brokenLogo').hasAttribute('data-has-logo'), false, '다시 그려도 실패한 로고는 기본 핀 폴백을 유지한다');
    assert.equal(pinEls.get('brokenLogo').querySelector('.map-pin-logo'), null);

    // 6) Google iframe overlay: single logo loads, non-logo stays bullet, cluster stays number, error falls back to bullet
    const googleContainer = new MockElement('main', { id: 'google-region', 'data-map-source': 'https://maps.googleapis.com/mock' });
    const googlePointsEl = new MockElement('script', { id: 'google-regional-points' }, JSON.stringify({
        areas: { 11: { south: 37.4, north: 37.7, west: 126.7, east: 127.3 } },
        pins: Object.fromEntries(specs.map(s => [s.id, { name: s.name, region: '11', lat: s.lat, lng: s.lng, ...(s.office ? { office: true } : {}) }])),
        candidates: {},
        orgTypes: Object.fromEntries(specs.map(s => [s.id, s.org])),
        orgLabels: Object.fromEntries(specs.map(s => [s.org, s.label])),
        logos: Object.fromEntries(specs.filter(s => s.logo).map(s => [s.id, s.logo])),
    }));
    const createdImgs = [];
    const googleDoc = {
        activeElement: null,
        body: new MockElement('body'),
        head: new MockElement('head'),
        getElementById: id => id === 'google-region' ? googleContainer : id === 'google-regional-points' ? googlePointsEl : null,
        createElement: tag => {
            const el = new MockElement(tag);
            if (tag === 'img') createdImgs.push(el);
            return el;
        },
    };
    const frameListeners = [];
    const mockParent = { postMessage() {} };
    const iframeWindow = {
        location: { origin: 'http://127.0.0.1' },
        parent: mockParent,
        addEventListener: (type, fn) => { if (type === 'message') frameListeners.push(fn); },
    };
    const mockGoogleApi = {
        maps: {
            LatLng: class { constructor(lat, lng) { this._lat = lat; this._lng = lng; } lat() { return this._lat; } lng() { return this._lng; } },
            LatLngBounds: class { extend() {} },
            event: { addListenerOnce: (m, n, fn) => { if (n === 'tilesloaded') fn(); return null; }, addListener: () => null, removeListener: () => {} },
            importLibrary: async () => ({
                Map: class { getZoom() { return 12; } setZoom() {} setCenter() {} panTo() {} fitBounds() {} },
                OverlayView: class {
                    static preventMapHitsFrom() {}
                    setMap(m) { this.map = m; if (m) this.onAdd(); }
                    getPanes() { return { overlayMouseTarget: googleContainer }; }
                    getProjection() {
                        return { fromLatLngToDivPixel: ll => ({ x: (ll.lng() - 126.85) * 1000, y: (37.60 - ll.lat()) * 1000 }) };
                    }
                },
            }),
        },
    };
    const googleCtx = { window: iframeWindow, document: googleDoc, google: mockGoogleApi, setTimeout: () => 0, clearTimeout: () => 0 };
    vm.runInNewContext(pinsSrc, googleCtx);
    vm.runInNewContext(googleSrc, googleCtx);
    for (const fn of frameListeners) {
        fn({ source: mockParent, origin: 'http://127.0.0.1', data: { channel: 'younglabor-regional-map', type: 'update', region: '11', ids: specs.map(s => s.id), selected: null } });
    }
    await iframeWindow.younglaborGoogleInit();

    const gButtons = googleContainer.querySelectorAll('button');
    const byAria = needle => gButtons.find(b => b.getAttribute('aria-label').includes(needle));
    const gVisit = byAria('방문로고기관');
    const gOffice = byAria('사무실로고기관');
    const gBroken = byAria('오류로고기관');
    const gNoLogo = byAria('로고없는기관');
    const gCluster = gButtons.find(b => b.hasAttribute('data-group'));
    assert(gVisit && gOffice && gBroken && gNoLogo && gCluster);

    const imgBySrc = part => createdImgs.find(img => img.src && img.src.includes(part));
    imgBySrc('moel.webp').dispatch('load');
    imgBySrc('younglabor.webp').dispatch('load');
    imgBySrc('broken.webp').dispatch('error');

    assert.equal(gVisit.classList.contains('has-logo'), true);
    assert.equal(gVisit.children[0].children[0]?.tagName, 'IMG');
    assert.equal(gOffice.classList.contains('has-logo'), true);
    assert.equal(gOffice.classList.contains('office-pin'), true);
    assert.equal(gNoLogo.classList.contains('has-logo'), false);
    assert.equal(gNoLogo.textContent, '•');
    assert.equal(gCluster.classList.contains('has-logo'), false);
    assert.equal(gCluster.textContent, '2');
    assert.equal(gBroken.classList.contains('has-logo'), false, 'Google 핀도 로고 로드 실패 시 has-logo를 끄고 기본 핀으로 폴백한다');
    assert.equal(gBroken.textContent, '•');
});

test('선택된 기관 스포트라이트 카드·최상단 핀·묶음 도크 전환·Esc·로고 폴백·Google 연동을 검증한다', async () => {
    const repoRoot = path.resolve(__dirname, '..');
    const pinsSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-pins.js'), 'utf8');
    const mapSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map.js'), 'utf8');
    const googleSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-google.js'), 'utf8');

    class MockElement {
        constructor(tag, attrs = {}, text = '') {
            this.tagName = tag.toUpperCase();
            this.attrs = new Map();
            this.dataset = {};
            this.children = [];
            this.parentElement = null;
            this.hidden = false;
            this.open = false;
            this.disabled = false;
            this.checked = false;
            this.value = '';
            this.scrollTop = 0;
            this.scrollHeight = 0;
            this.clientHeight = 0;
            this.offsetTop = 0;
            this.style = { setProperty(n, v) { this[n] = v; }, getPropertyValue(n) { return this[n] ?? ''; } };
            this._text = text;
            this._listeners = new Map();
            this._focusVisible = false;
            this.classList = {
                _set: new Set(),
                add: (...cls) => cls.forEach(c => this.classList._set.add(c)),
                remove: (...cls) => cls.forEach(c => this.classList._set.delete(c)),
                toggle: (c, force) => {
                    const on = force === undefined ? !this.classList._set.has(c) : Boolean(force);
                    if (on) this.classList._set.add(c); else this.classList._set.delete(c);
                    return on;
                },
                contains: c => this.classList._set.has(c),
            };
            for (const [k, v] of Object.entries(attrs)) {
                if (k === 'class') v.split(' ').filter(Boolean).forEach(c => this.classList._set.add(c));
                else this.setAttribute(k, v);
            }
        }
        get className() { return Array.from(this.classList._set).join(' '); }
        set className(val) { this.classList._set = new Set(String(val ?? '').split(/\s+/).filter(Boolean)); }
        get textContent() { return this.children.length ? this.children.map(c => c.textContent).join('') : this._text; }
        set textContent(val) { this.children = []; this._text = String(val ?? ''); }
        setAttribute(name, val) {
            const str = String(val);
            this.attrs.set(name, str);
            if (name === 'id') this.id = str;
            if (name === 'class') this.className = str;
            if (name === 'hidden') this.hidden = true;
            if (name === 'src') this.src = str;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                this.dataset[key] = str;
            }
        }
        getAttribute(name) { return this.attrs.has(name) ? this.attrs.get(name) : null; }
        hasAttribute(name) { return name === 'hidden' ? (this.hidden || this.attrs.has('hidden')) : this.attrs.has(name); }
        removeAttribute(name) {
            this.attrs.delete(name);
            if (name === 'hidden') this.hidden = false;
            if (name === 'src') this.src = '';
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                delete this.dataset[key];
            }
        }
        toggleAttribute(name, force) {
            const on = force === undefined ? !this.hasAttribute(name) : Boolean(force);
            if (on) this.setAttribute(name, ''); else this.removeAttribute(name);
            return on;
        }
        append(...nodes) {
            for (const node of nodes) {
                if (node.parentElement) {
                    const idx = node.parentElement.children.indexOf(node);
                    if (idx >= 0) node.parentElement.children.splice(idx, 1);
                }
                node.parentElement = this;
                this.children.push(node);
            }
        }
        replaceChildren(...nodes) { this.children = []; this._text = ''; this.append(...nodes); }
        remove() {
            if (!this.parentElement) return;
            const idx = this.parentElement.children.indexOf(this);
            if (idx >= 0) this.parentElement.children.splice(idx, 1);
            this.parentElement = null;
        }
        addEventListener(type, fn) {
            if (!this._listeners.has(type)) this._listeners.set(type, []);
            this._listeners.get(type).push(fn);
        }
        dispatch(type, event = {}) {
            const ev = { type, target: this, preventDefault() {}, stopPropagation() {}, ...event };
            for (const fn of (this._listeners.get(type) ?? [])) fn(ev);
        }
        matches(sel) {
            if (sel === ':focus-visible') return this._focusVisible;
            return sel.split(',').some(part => {
                const s = part.trim();
                if (s.includes(':not([hidden])')) return !this.hasAttribute('hidden') && this.matches(s.replace(':not([hidden])', ''));
                if (s.startsWith('#')) return this.id === s.slice(1);
                if (s.startsWith('.')) return this.classList.contains(s.slice(1));
                const attrEq = s.match(/^\[([a-z0-9-]+)="([^"]*)"\]$/i);
                if (attrEq) return this.getAttribute(attrEq[1]) === attrEq[2];
                const attrOnly = s.match(/^\[([a-z0-9-]+)\]$/i);
                if (attrOnly) return this.hasAttribute(attrOnly[1]);
                return this.tagName.toLowerCase() === s.toLowerCase();
            });
        }
        querySelectorAll(sel) {
            const out = [];
            const parts = sel.trim().split(/\s+/);
            const visit = (node, depth) => {
                for (const child of node.children) {
                    if (child.matches && child.matches(parts[depth])) {
                        if (depth === parts.length - 1) out.push(child);
                        else visit(child, depth + 1);
                    }
                    visit(child, depth);
                }
            };
            visit(this, 0);
            return out;
        }
        querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
        closest(sel) { let c = this; while (c) { if (c.matches?.(sel)) return c; c = c.parentElement; } return null; }
        contains(other) { let c = other; while (c) { if (c === this) return true; c = c.parentElement; } return false; }
        focus() {
            if (this._doc && this._doc.activeElement !== this) {
                this._doc.activeElement = this;
                this.dispatch('focus');
            }
        }
        scrollIntoView() {}
        getBoundingClientRect() { return { top: 100, bottom: 320, left: 0, right: 500, width: 500, height: 220 }; }
        getBBox() { return { x: 240, y: 145, width: 30, height: 25 }; }
        getScreenCTM() { return { a: 1, d: 1, e: 0, f: 0 }; }
    }

    const docListeners = new Map();
    const doc = {
        activeElement: null,
        createElement: tag => {
            const el = new MockElement(tag);
            el._doc = doc;
            el.ownerDocument = doc;
            if (tag === 'iframe') el.contentWindow = iframeWindow;
            return el;
        },
        createElementNS: (_, tag) => new MockElement(tag),
        createTextNode: text => ({ textContent: String(text), children: [] }),
        addEventListener: (type, fn) => {
            if (!docListeners.has(type)) docListeners.set(type, []);
            docListeners.get(type).push(fn);
        },
        dispatch: (type, ev = {}) => {
            for (const fn of (docListeners.get(type) ?? [])) fn(ev);
        },
    };
    const explorer = new MockElement('section', { 'data-map-explorer': '', 'data-result-label': '기관', 'data-region': '11', 'data-topic': '', 'data-view': 'map' });
    const search = new MockElement('input', { id: 'map-search' });
    const regionSelect = new MockElement('select', { 'data-map-region': '' });
    regionSelect.options = [new MockElement('option', { value: '' }, '전국'), new MockElement('option', { value: '11' }, '서울특별시')];
    Object.defineProperty(regionSelect, 'selectedOptions', { get: () => [regionSelect.options.find(o => o.value === regionSelect.value) || regionSelect.options[0]] });
    const areaRegion = new MockElement('select', { 'data-map-area-region': '' });
    areaRegion.append(new MockElement('option', { value: '' }, '전국'), new MockElement('option', { value: '11', 'data-label': '서울특별시' }, '서울특별시'));
    const areaSigungu = new MockElement('select', { 'data-map-area-sigungu': '' });
    const sigunguNote = new MockElement('p', { 'data-map-sigungu-note': '' });
    const visitOnly = new MockElement('input', { 'data-map-visit-only': '' });
    const controls = new MockElement('div', { 'data-map-control': '' });
    controls.append(new MockElement('button', { 'data-topic': '' }, '모든 상황'));
    const viewToggle = new MockElement('button', { 'data-map-view-toggle': '' });
    const skip = new MockElement('a', { 'data-map-skip': '' });
    const layout = new MockElement('div', { class: 'map-layout' });
    const mapTitle = new MockElement('h2', { 'data-map-title': '' });
    mapTitle._doc = doc;
    const refit = new MockElement('button', { 'data-map-refit': '' });
    const reset = new MockElement('button', { 'data-map-reset': '' });
    const pinSummary = new MockElement('p', { 'data-map-pin-summary': '' });
    const googleStatus = new MockElement('p', { 'data-map-google-status': '' });
    const nativeLayer = new MockElement('div', { 'data-map-native': '' });
    const nativeTooltip = new MockElement('div', { class: 'map-pin-tooltip', 'data-map-tooltip': '', 'aria-hidden': 'true' });
    nativeTooltip.hidden = true;
    nativeTooltip.ownerDocument = doc;
    const svg = new MockElement('svg', { 'data-map-svg': '' });
    svg.getScreenCTM = () => {
        const vb = (svg.getAttribute('viewBox') || '0 0 720 645').split(' ').map(Number);
        const s = 600 / (vb[2] || 720);
        return { a: s, d: s, e: -vb[0] * s, f: -vb[1] * s };
    };
    const boundary11 = new MockElement('path', { 'data-map-boundary': '11' });
    const regBtn11 = new MockElement('g', { 'data-map-region-button': '11', 'data-x': '255', 'data-y': '155', 'data-label': '서울특별시' });
    const regSym11 = new MockElement('g', { 'data-map-region-symbol': '' });
    regSym11.append(new MockElement('span', { 'data-map-region-count': '' }));
    regBtn11.append(regSym11);
    svg.append(boundary11, regBtn11);

    // Build spotlight card
    const selectedCard = new MockElement('section', { 'data-map-selected-card': '', hidden: '' });
    const selectedLocality = new MockElement('span', { 'data-map-selected-locality': '' });
    const selectedClose = new MockElement('button', { 'data-map-selected-close': '' });
    selectedClose._doc = doc;
    const selectedLogoWrap = new MockElement('span', { 'data-map-selected-logo-wrap': '', hidden: '' });
    const selectedLogo = new MockElement('img', { 'data-map-selected-logo': '' });
    selectedLogoWrap.append(selectedLogo);
    const selectedBadges = new MockElement('div', { 'data-map-selected-badges': '' });
    const selectedName = new MockElement('h3', { 'data-map-selected-name': '' });
    selectedName._doc = doc;
    const selectedJurisdiction = new MockElement('p', { 'data-map-selected-jurisdiction': '', hidden: '' });
    const selectedPhones = new MockElement('div', { 'data-map-selected-phones': '', hidden: '' });
    const selectedTopic = new MockElement('p', { 'data-map-selected-topic': '', hidden: '' });
    const selectedFacts = new MockElement('dl', { 'data-map-selected-facts': '', hidden: '' });
    const selectedInfo = new MockElement('a', { 'data-map-selected-info': '', hidden: '' });
    const selectedDetail = new MockElement('button', { 'data-map-selected-detail': '' });
    selectedCard.append(selectedLocality, selectedClose, selectedLogoWrap, selectedBadges, selectedName, selectedJurisdiction, selectedPhones, selectedTopic, selectedFacts, selectedInfo, selectedDetail);

    const clusterDock = new MockElement('div', { 'data-map-cluster-dock': '', hidden: '' });
    const clusterDockText = new MockElement('p', { 'data-map-cluster-dock-text': '' });
    const clusterJump = new MockElement('button', { 'data-map-cluster-jump': '' });
    clusterDock.append(clusterDockText, clusterJump);
    const pinChoices = new MockElement('div', { 'data-map-pin-choices': '', hidden: '' });
    const googleLayer = new MockElement('div', { 'data-map-google-src': '/younglabor/map/google' });
    const zoomIn = new MockElement('button', { 'data-map-zoom': 'in' });
    const zoomOut = new MockElement('button', { 'data-map-zoom': 'out' });

    const specs = [
        {
            id: 'orgA', name: '서울노동권익센터', locality: '서울 종로구', x: '220.0', y: '140.0', lat: 37.56, lng: 126.90,
            org: 'center', label: '지역 노동센터', visit: true, logo: '/assets/images/labor-map/logos/seoul.webp',
            phones: [{ label: '노동법률상담', number: '02-376-0001', primary: true }, { label: '대표전화', number: '02-376-0000', primary: false }],
            address: '서울특별시 종로구 테스트로 1', topicText: '임금체불·부당해고 상담', hours: '평일 09:00~18:00', cost: '무료',
            infoUrl: 'https://labors.or.kr/',
        },
        {
            id: 'orgB', name: '전화없는사무실기관', locality: '서울 마포구', x: '260.0', y: '140.0', lat: 37.55, lng: 127.05,
            org: 'civic', label: '민간 노동단체', visit: false, officeOnly: true, logo: '',
            phones: [], address: '서울특별시 마포구 사무실로 2', topicText: '', hours: '', cost: '', infoUrl: '',
        },
        {
            id: 'grp1', name: '묶음1기관', locality: '서울 중구', x: '290.0', y: '165.0', lat: 37.53, lng: 127.18,
            org: 'union', label: '노동조합', visit: true, logo: '/assets/images/labor-map/logos/broken-spot.webp',
            phones: [{ label: '전화', number: '02-111-2222', primary: true }], address: '서울 중구 묶음로 1', topicText: '노조 상담', hours: '평일 10:00~17:00', cost: '무료', infoUrl: 'https://example.org/g1',
        },
        {
            id: 'grp2', name: '묶음2기관', locality: '서울 중구', x: '290.1', y: '165.1', lat: 37.5301, lng: 127.1801,
            org: 'union', label: '노동조합', visit: true, logo: '',
            phones: [], address: '서울 중구 묶음로 2', topicText: '현장 상담', hours: '평일 10:00~17:00', cost: '무료', infoUrl: '',
        },
    ];

    const results = new MockElement('section', { class: 'map-results' });
    const resultsTitle = new MockElement('h2', { id: 'map-results-title' });
    resultsTitle.append(new MockElement('span', { 'data-map-count': '' }));
    const scopeEl = new MockElement('p', { 'data-map-scope': '' });
    const emptyBox = new MockElement('div', { 'data-map-empty': '' });
    emptyBox.append(new MockElement('h3', { 'data-map-empty-title': '' }), new MockElement('p', { 'data-map-empty-body': '' }), new MockElement('button', { 'data-map-clear': '' }));
    const list = new MockElement('div', { 'data-map-list': '' });
    const pagination = new MockElement('div', { 'data-map-pagination': '' });
    pagination.append(new MockElement('button', { 'data-map-more': '' }));
    const announcement = new MockElement('p', { 'data-map-announcement': '' });

    const pinEls = new Map();
    const cardEls = new Map();
    for (const s of specs) {
        const pin = new MockElement('g', {
            class: 'map-pin', 'data-map-pin': s.id, 'data-x': s.x, 'data-y': s.y, 'data-org-type': s.org,
            ...(s.logo ? { 'data-pin-logo': s.logo } : {}),
            ...(s.visit ? {} : { 'data-pin-kind': 'office' }),
        });
        pin._doc = doc;
        const sym = new MockElement('g', { 'data-map-pin-symbol': '' });
        const vis = new MockElement('g', { 'data-map-pin-visual': '' });
        vis.append(new MockElement('text', { class: 'map-pin-count' }), new MockElement('g', { 'data-map-pin-mix': '' }));
        sym.append(new MockElement('circle', { class: 'map-pin-hit' }), vis);
        pin.append(sym);
        svg.append(pin);
        pinEls.set(s.id, pin);

        const card = new MockElement('details', {
            class: 'map-result', 'data-entry': s.id, 'data-search': s.name + ' 서울특별시', 'data-regions': '11',
            'data-topics': '', 'data-org': s.org, 'data-org-label': s.label, 'data-locality': s.locality,
            ...(s.logo ? { 'data-logo': s.logo } : {}),
            ...(s.visit ? { 'data-map-visit-confirmed': '' } : { 'data-map-office': '11' }),
            ...(s.officeOnly ? { 'data-map-office-only': '' } : {}),
        });
        card._doc = doc;
        const summary = new MockElement('summary');
        summary._doc = doc;
        if (s.logo) {
            const logoWrap = new MockElement('span', { class: 'map-result-logo-wrap' });
            logoWrap.append(new MockElement('img', { class: 'map-result-logo', src: s.logo }));
            summary.append(logoWrap);
        }
        summary.append(new MockElement('span', { class: 'map-result-name' }, s.name), new MockElement('span', { 'data-map-distance': '' }));
        const visitTag = new MockElement('span', { class: 'map-visit-tag' + (s.visit ? ' map-visit-tag-confirmed' : ' map-office-tag') },
            s.visit ? '방문 상담 확인' : '사무실 주소 · 방문 전 확인');
        summary.append(visitTag);

        const body = new MockElement('div', { class: 'map-result-body' });
        if (s.topicText) body.append(new MockElement('p', { class: 'map-result-topics' }, s.topicText));
        const dl = new MockElement('dl');
        const addrRow = new MockElement('div', { 'data-map-field': s.visit ? 'address' : 'office-address' });
        const addrDd = new MockElement('dd');
        addrDd.append(new MockElement('span', { 'data-map-address-text': '' }, s.address));
        addrRow.append(new MockElement('dt', {}, s.visit ? '방문 주소' : '사무실 주소'), addrDd);
        dl.append(addrRow);
        if (s.hours) {
            const hr = new MockElement('div', { 'data-map-field': 'hours' });
            hr.append(new MockElement('dt', {}, '상담 시간'), new MockElement('dd', {}, s.hours));
            dl.append(hr);
        }
        if (s.cost) {
            const cr = new MockElement('div', { 'data-map-field': 'cost' });
            cr.append(new MockElement('dt', {}, '비용'), new MockElement('dd', {}, s.cost));
            dl.append(cr);
        }
        body.append(dl);
        const actions = new MockElement('div', { class: 'map-result-actions' });
        for (const p of s.phones) {
            actions.append(new MockElement('a', {
                class: 'map-action map-action-phone' + (p.primary ? ' map-action-primary' : ''),
                'data-phone-label': p.label, 'data-phone-number': p.number,
                href: 'tel:' + p.number.replace(/-/g, ''),
            }, p.label + ' ' + p.number));
        }
        if (s.infoUrl) {
            actions.append(new MockElement('a', { class: 'map-action map-action-official', 'data-map-info-link': '', href: s.infoUrl }, '공식 상담 안내 ↗'));
        }
        actions.append(new MockElement('button', { 'data-map-show-location': '' }));
        body.append(actions);
        card.append(summary, body);
        list.append(card);
        cardEls.set(s.id, card);
    }

    nativeLayer.append(svg, zoomIn, zoomOut, nativeTooltip);
    results.append(resultsTitle, scopeEl, emptyBox, list, pagination);
    layout.append(mapTitle, refit, reset, pinSummary, googleStatus, nativeLayer, googleLayer, selectedCard, clusterDock, pinChoices, results);
    explorer.append(search, regionSelect, areaRegion, areaSigungu, sigunguNote, visitOnly, controls, viewToggle, skip, layout, announcement);

    const parentMessageListeners = [];
    const frameMessageListeners = [];
    const parentWindow = {
        innerWidth: 1200,
        innerHeight: 900,
        location: { href: 'http://127.0.0.1/younglabor/map', origin: 'http://127.0.0.1' },
        addEventListener: (type, fn) => { if (type === 'message') parentMessageListeners.push(fn); },
        postMessage(data) {
            for (const fn of parentMessageListeners) fn({ source: iframeWindow, origin: 'null', data });
        },
    };
    const iframeWindow = {
        location: { origin: 'http://127.0.0.1' },
        parent: parentWindow,
        addEventListener: (type, fn) => { if (type === 'message') frameMessageListeners.push(fn); },
        postMessage(data) {
            for (const fn of frameMessageListeners) fn({ source: parentWindow, origin: 'http://127.0.0.1', data });
        },
    };
    doc.querySelector = sel => sel === '[data-map-explorer]' ? explorer : explorer.querySelector(sel);
    const parentCtx = { window: parentWindow, document: doc, HTMLElement: MockElement, URL, URLSearchParams, Intl, ResizeObserver: class { observe() {} }, setTimeout: () => 0, clearTimeout: () => 0 };
    parentCtx.window.ResizeObserver = parentCtx.ResizeObserver;
    vm.runInNewContext(pinsSrc, parentCtx);
    vm.runInNewContext(mapSrc, parentCtx);

    // 1) Initial state: spotlight hidden (preserves 2400px initial height)
    assert.equal(selectedCard.hidden, true, '초기 로드 시 스포트라이트 카드는 hidden이어야 한다');

    // 2) Single pin click: spotlight opens with logo, multi-phones, address, topic, hours/cost, official URL; SVG pin moves to last child
    const pinA = pinEls.get('orgA');
    assert.notEqual(svg.children[svg.children.length - 1], pinA, '클릭 전 orgA 핀은 최상단이 아니다');
    pinA.dispatch('click');
    assert.equal(selectedCard.hidden, false, '핀 클릭 시 스포트라이트 카드가 열려야 한다');
    assert.equal(selectedName.textContent, '서울노동권익센터');
    assert.equal(selectedLogoWrap.hidden, false, '로고 있는 기관은 로고 배지가 보여야 한다');
    assert.equal(selectedLogo.getAttribute('src'), '/assets/images/labor-map/logos/seoul.webp');
    assert.equal(selectedPhones.hidden, false);
    assert.equal(selectedPhones.children.length, 2, '복수 전화번호를 모두 표시해야 한다');
    assert.equal(selectedPhones.children[0].getAttribute('href'), 'tel:023760001');
    assert.equal(selectedTopic.textContent, '임금체불·부당해고 상담');
    assert.match(selectedFacts.textContent, /서울특별시 종로구 테스트로 1/);
    assert.match(selectedFacts.textContent, /평일 09:00~18:00/);
    assert.equal(selectedInfo.hidden, false);
    assert.equal(selectedInfo.getAttribute('href'), 'https://labors.or.kr/');
    assert.equal(pinA.classList.contains('is-selected'), true);
    assert.equal(pinA.getAttribute('aria-pressed'), 'true');
    assert.equal(svg.children[svg.children.length - 1], pinA, '선택된 SVG 핀은 최상단(마지막 자식)으로 이동해야 한다');
    assert.equal(cardEls.get('orgA').open, true);
    assert.equal(cardEls.get('orgA').classList.contains('is-selected'), true);

    // 3) Close button dismisses spotlight & unselects pin/card
    selectedClose.dispatch('click');
    assert.equal(selectedCard.hidden, true);
    assert.equal(cardEls.get('orgA').open, false);
    assert.equal(cardEls.get('orgA').classList.contains('is-selected'), false);
    assert.equal(pinA.classList.contains('is-selected'), false);

    // 4) Org without phone / logo / infoUrl -> clean fallbacks
    pinEls.get('orgB').dispatch('click');
    assert.equal(selectedCard.hidden, false);
    assert.equal(selectedName.textContent, '전화없는사무실기관');
    assert.equal(selectedLogoWrap.hidden, true, '로고 없는 기관은 로고 영역을 숨겨야 한다');
    assert.equal(selectedPhones.hidden, true, '전화 없는 기관은 전화 버튼 영역을 숨겨야 한다');
    assert.equal(selectedInfo.hidden, true, '공식 URL 없는 기관은 공식 안내 버튼을 숨겨야 한다');
    assert.match(selectedFacts.textContent, /서울특별시 마포구 사무실로 2/);

    // 5) Escape closes spotlight when no tooltip is open; if tooltip IS open, Escape closes tooltip first then spotlight
    pinA.dispatch('pointerenter', { pointerType: 'mouse', clientX: 20, clientY: 20, buttons: 0 });
    assert.equal(nativeTooltip.hidden, false);
    doc.dispatch('keydown', { key: 'Escape' });
    assert.equal(nativeTooltip.hidden, true, '첫 Esc는 열린 핀 툴팁을 먼저 닫아야 한다');
    assert.equal(selectedCard.hidden, false, '툴팁만 닫고 선택된 기관 카드는 유지되어야 한다');
    doc.dispatch('keydown', { key: 'Escape' });
    assert.equal(selectedCard.hidden, true, '툴팁이 없을 때 Esc를 누르면 선택된 기관 카드가 닫혀야 한다');

    // 6) Cluster pin -> clusterDock visible -> selecting an org hides clusterDock and opens spotlight -> closing restores clusterDock
    pinEls.get('grp1').dispatch('click');
    assert.equal(clusterDock.hidden, false, '묶음 클릭 시 clusterDock이 보여야 한다');
    assert.equal(selectedCard.hidden, true);
    const grp1Card = cardEls.get('grp1');
    grp1Card.open = true;
    results.dispatch('toggle', { target: grp1Card });
    assert.equal(selectedCard.hidden, false, '묶음 목록에서 기관을 열면 스포트라이트 카드가 표시되어야 한다');
    assert.equal(clusterDock.hidden, true, '스포트라이트 카드가 열리면 clusterDock과 충돌하지 않도록 전환되어야 한다');
    // Broken logo fallback on spotlight & list item
    selectedLogo.dispatch('error');
    assert.equal(selectedLogoWrap.hidden, true, '스포트라이트 로고 로드 실패 시 로고 래퍼를 숨겨야 한다');
    const listLogoImg = grp1Card.querySelector('.map-result-logo');
    explorer.dispatch('error', { target: listLogoImg });
    assert.equal(grp1Card.classList.contains('has-broken-logo'), true);
    selectedClose.dispatch('click');
    assert.equal(selectedCard.hidden, true);
    assert.equal(clusterDock.hidden, false, '스포트라이트를 닫으면 활성 묶음의 clusterDock이 다시 보여야 한다');

    // 7) Google iframe pin selection -> parent spotlight opens + Google pin promoted to top + Esc from iframe clears both
    const googleContainer = new MockElement('main', { id: 'google-region', 'data-map-source': 'https://maps.googleapis.com/mock' });
    const googlePointsEl = new MockElement('script', { id: 'google-regional-points' }, JSON.stringify({
        areas: { 11: { south: 37.4, north: 37.7, west: 126.7, east: 127.3 } },
        pins: Object.fromEntries(specs.map(s => [s.id, { name: s.name, region: '11', lat: s.lat, lng: s.lng, ...(s.visit ? {} : { office: true }) }])),
        candidates: {},
        orgTypes: Object.fromEntries(specs.map(s => [s.id, s.org])),
        orgLabels: Object.fromEntries(specs.map(s => [s.org, s.label])),
        logos: Object.fromEntries(specs.filter(s => s.logo).map(s => [s.id, s.logo])),
    }));
    const googleDocListeners = new Map();
    const googleDoc = {
        activeElement: null,
        body: new MockElement('body'),
        head: new MockElement('head'),
        getElementById: id => id === 'google-region' ? googleContainer : id === 'google-regional-points' ? googlePointsEl : null,
        createElement: tag => new MockElement(tag),
        addEventListener: (type, fn) => {
            if (!googleDocListeners.has(type)) googleDocListeners.set(type, []);
            googleDocListeners.get(type).push(fn);
        },
        dispatch: (type, ev = {}) => {
            for (const fn of (googleDocListeners.get(type) ?? [])) fn(ev);
        },
    };
    const mockGoogleApi = {
        maps: {
            LatLng: class { constructor(lat, lng) { this._lat = lat; this._lng = lng; } lat() { return this._lat; } lng() { return this._lng; } },
            LatLngBounds: class { extend() {} },
            event: { addListenerOnce: (m, n, fn) => { if (n === 'tilesloaded') fn(); return null; }, addListener: () => null, removeListener: () => {} },
            importLibrary: async () => ({
                Map: class { getZoom() { return 12; } setZoom() {} setCenter() {} panTo() {} fitBounds() {} },
                OverlayView: class {
                    static preventMapHitsFrom() {}
                    setMap(m) { this.map = m; if (m) this.onAdd(); }
                    getPanes() { return { overlayMouseTarget: googleContainer }; }
                    getProjection() {
                        return { fromLatLngToDivPixel: ll => ({ x: (ll.lng() - 126.85) * 1000, y: (37.60 - ll.lat()) * 1000 }) };
                    }
                },
            }),
        },
    };
    const googleCtx = { window: iframeWindow, document: googleDoc, google: mockGoogleApi, setTimeout: () => 0, clearTimeout: () => 0 };
    vm.runInNewContext(pinsSrc, googleCtx);
    vm.runInNewContext(googleSrc, googleCtx);
    await iframeWindow.younglaborGoogleInit();

    const gButtons = googleContainer.querySelectorAll('button');
    const gOrgA = gButtons.find(b => b.getAttribute('aria-label').includes('서울노동권익센터'));
    assert(gOrgA, 'Google 오버레이에 서울노동권익센터 핀이 있어야 한다');
    gOrgA.dispatch('click');
    assert.equal(selectedCard.hidden, false, 'Google 핀 클릭 시 상위 스포트라이트 카드가 열려야 한다');
    assert.equal(selectedName.textContent, '서울노동권익센터');
    assert.equal(gOrgA.classList.contains('is-selected'), true);
    assert.equal(gOrgA.getAttribute('aria-pressed'), 'true');
    assert.equal(gOrgA.parentElement.children[gOrgA.parentElement.children.length - 1], gOrgA, '선택된 Google 핀은 오버레이 최상단으로 이동해야 한다');
    googleDoc.dispatch('keydown', { key: 'Escape' });
    assert.equal(selectedCard.hidden, true, 'Google 프레임에서 Esc를 누르면 상위 스포트라이트 카드도 닫혀야 한다');
    assert.equal(gOrgA.classList.contains('is-selected'), false);
});

test('17개 시·도 별칭·복수 어절 AND·띄어쓰기 무시·일상 유의어·기관 성격 검색을 정확히 처리한다', () => {
    const repoRoot = path.resolve(__dirname, '..');
    const html = execFileSync('php', ['-r',
        '$_GET = []; putenv("LABOR_MAP_GOOGLE_ENABLED=0"); ob_start(); require "map/index.php"; echo ob_get_clean();',
    ], { cwd: repoRoot, encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 });
    const rendered = [];
    const cardPattern = /<details class="map-result"[^>]*data-entry="([^"]+)"[^>]*data-search="([^"]+)"[^>]*data-regions="([^"]*)"[^>]*data-topics="([^"]*)"[^>]*data-org="([^"]*)"/gs;
    for (const [, id, rawSearch, rawRegions, rawTopics, orgType] of html.matchAll(cardPattern)) {
        rendered.push({
            id,
            search: searchKey(rawSearch),
            regions: rawRegions.split(' ').filter(Boolean),
            topics: rawTopics.split(' ').filter(Boolean),
            orgType,
        });
    }
    const regional = rendered.filter(entry => entry.regions.length > 0);
    assert.equal(rendered.length, 388);
    assert.equal(regional.length, 375);

    // 1) 17개 시·도 별칭 전체 누락 0건 확인
    const regionAliasChecks = [
        ['11', ['서울', '서울시', '서울특별시']],
        ['26', ['부산', '부산시', '부산광역시']],
        ['27', ['대구', '대구시', '대구광역시']],
        ['28', ['인천', '인천시', '인천광역시']],
        ['29', ['광주', '광주시', '광주광역시']],
        ['30', ['대전', '대전시', '대전광역시']],
        ['31', ['울산', '울산시', '울산광역시']],
        ['41', ['경기', '경기도']],
        ['42', ['강원', '강원도', '강원특별자치도']],
        ['43', ['충북', '충청북도']],
        ['44', ['충남', '충청남도']],
        ['45', ['전북', '전라북도', '전북특별자치도']],
        ['46', ['전남', '전라남도']],
        ['47', ['경북', '경상북도']],
        ['48', ['경남', '경상남도']],
        ['49', ['제주', '제주도', '제주특별자치도']],
        ['50', ['세종', '세종시', '세종특별자치시']],
    ];
    for (const [code, aliases] of regionAliasChecks) {
        const byRegion = regional.filter(entry => entry.regions.includes(code));
        assert(byRegion.length > 0, `시·도(${code}) 기관이 있어야 한다`);
        for (const alias of aliases) {
            const bySearch = new Set(regional.filter(entry => matches(entry, parseSearchTokens(alias), '', '', '')).map(e => e.id));
            for (const entry of byRegion) {
                assert(bySearch.has(entry.id), `'${alias}' 검색에 시·도(${code}) 기관 누락: ${entry.id}`);
            }
        }
    }

    // 2) 띄어쓰기 무시 동등성 확인
    const idsFor = q => rendered.filter(e => matches(e, parseSearchTokens(q), '', '', '')).map(e => e.id);
    assert.deepEqual(idsFor('민주 노총'), idsFor('민주노총'));
    assert(idsFor('민주노총').length >= 40);
    assert.deepEqual(idsFor('근로 복지 공단'), idsFor('근로복지공단'));
    assert(idsFor('근로복지공단').includes('LM-COMWEL-00'));
    assert.deepEqual(idsFor('직장 내 괴롭힘'), idsFor('직장내괴롭힘'));
    assert(idsFor('직장내괴롭힘').length >= 50);

    // 3) 복수 어절 AND 검색 확인
    const seoulInjury = regional.filter(e => matches(e, parseSearchTokens('서울 산재'), '', '', ''));
    assert(seoulInjury.length >= 10);
    assert(seoulInjury.every(e => e.regions.includes('11') || e.search.includes('서울')));
    assert(seoulInjury.every(e => e.topics.includes('injury') || e.search.includes('산재')));

    const suwonMigrant = regional.filter(e => matches(e, parseSearchTokens('수원 외국인'), '', '', ''));
    assert(suwonMigrant.length >= 1);
    assert(suwonMigrant.every(e => e.search.includes('수원') && (e.topics.includes('migrant') || e.search.includes('외국인'))));

    const busanUnion = regional.filter(e => matches(e, parseSearchTokens('부산 노조'), '', '', ''));
    assert(busanUnion.length >= 2);
    assert(busanUnion.every(e => (e.regions.includes('26') || e.search.includes('부산')) && (e.orgType === 'union' || e.search.includes('노조'))));

    const daejeonDismissal = regional.filter(e => matches(e, parseSearchTokens('대전 해고'), '', '', ''));
    assert(daejeonDismissal.length >= 2);
    assert(daejeonDismissal.some(e => e.id === 'LM-NLRC-44'));

    // 4) 일상 유의어 & 기관 키워드 검색 확인
    for (const [query, expectedTopic] of [
        ['퇴직금', 'wages'], ['월급', 'wages'], ['주휴수당', 'wages'], ['최저임금', 'wages'], ['대지급금', 'wages'],
        ['다쳤어요', 'injury'], ['직업병', 'injury'], ['트라우마', 'injury'], ['과로', 'injury'],
        ['부당해고', 'dismissal'], ['권고사직', 'dismissal'], ['복직', 'dismissal'],
        ['갑질', 'harassment'], ['폭언', 'harassment'], ['따돌림', 'harassment'],
        ['알바', 'youth'], ['아르바이트', 'youth'], ['현장실습', 'youth'], ['특성화고', 'youth'],
        ['성희롱', 'equality'], ['육아휴직', 'equality'], ['직장맘', 'equality'], ['비정규직차별', 'equality'],
        ['외국인', 'migrant'], ['이주민', 'migrant'], ['다문화', 'migrant'], ['고용허가', 'migrant'], ['비자', 'migrant'],
    ]) {
        const hits = rendered.filter(e => matches(e, parseSearchTokens(query), '', '', ''));
        assert(hits.length > 0, `일상어 '${query}' 검색 결과가 있어야 한다`);
        const topicMatches = rendered.filter(e => e.topics.includes(expectedTopic));
        for (const tm of topicMatches) {
            assert(hits.some(h => h.id === tm.id), `'${query}' 검색에 ${expectedTopic} 기관이 포함되어야 한다: ${tm.id}`);
        }
    }
    assert(idsFor('지노위').includes('LM-NLRC-44'));
    assert(idsFor('노동청').length >= 40);
    assert(idsFor('법률구조').includes('LM-KLAC-00'));
    assert(idsFor('인권위').length >= 5);
    assert(idsFor('근로자건강센터').length >= 45);
    assert(idsFor('없는기관명XYZ123').length === 0);

    // 말하듯 쓴 검색어: 조사·어미·빈말을 걷어 내고, 붙여 쓴 '지역+상황'을 나눈다
    for (const [spoken, plain] of [
        ['월급을 못 받았어요', '월급'], ['월급 못 받음', '월급'], ['퇴직금 안줌', '퇴직금'],
        ['해고당했어요', '해고'], ['산재신청', '산재'], ['서울에서 산재', '서울 산재'],
        ['서울산재', '서울 산재'], ['서울, 산재', '서울 산재'], ['부산노동청', '부산 노동청'],
    ]) {
        assert.deepEqual(parseSearchTokens(spoken), parseSearchTokens(plain), `'${spoken}'는 '${plain}'로 찾아야 한다`);
        assert(idsFor(spoken).length > 0, `'${spoken}' 검색 결과가 있어야 한다`);
    }
    // 기관 이름은 상황 단어로 시작해도 바꾸지 않는다
    for (const name of ['청년유니온', '안전보건공단', '서울노동권익센터', '주안', '못']) {
        assert.deepEqual(parseSearchTokens(name), [name]);
    }
    assert(idsFor('근로자건강센터').every(id => rendered.find(e => e.id === id).search.includes('근로자건강센터')));

    // 지역 이름이 다른 지역 기관의 주소·상급청 이름에 우연히 들어 있어도 섞이지 않는다
    for (const [alias, code] of [['부산', '26'], ['대구', '27'], ['광주', '29'], ['대전', '30'], ['전남', '46']]) {
        const strays = regional.filter(e => !e.regions.includes(code) && matches(e, parseSearchTokens(alias), '', '', ''));
        assert.deepEqual(strays.map(e => e.id), [], `'${alias}' 검색에 다른 지역 기관이 섞이면 안 된다`);
    }

    // 5) orgType 필터 및 0건 복구 후보 계산 검증
    const unionOnly = regional.filter(e => matches(e, [], '11', '', 'union'));
    assert(unionOnly.length > 0 && unionOnly.every(e => e.orgType === 'union' && e.regions.includes('11')));
    const sampleEntries = [
        { id: 'a', regions: ['11'], sigungu: '11:종로구', topics: ['wages'], orgType: 'center', visitConfirmed: false, search: searchKey('서울 종로구 노동센터') },
        { id: 'b', regions: ['41'], sigungu: '41:수원시', topics: ['injury'], orgType: 'union', visitConfirmed: true, search: searchKey('경기도 수원시 노조') },
    ];
    const recovery = buildEmptyRecoveryActions(sampleEntries, {
        tokens: [], region: '11', sigungu: '종로구', topic: 'wages', org: 'center', visitOnly: true, hasSearch: false,
    }, { regionName: '서울특별시' });
    assert.equal(recovery[0].key, 'visit', '단일 조건 해제로 결과를 복구하는 행동이 우선 정렬되어야 한다');
    assert.equal(recovery[0].count, 1);
});

test('실제 labor-map.js의 검색 지우기·Esc·예시 검색·기관 성격 필터·활성 필터 칩 해제·0건 복구 버튼이 연동된다', () => {
    const repoRoot = path.resolve(__dirname, '..');
    const pinsSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map-pins.js'), 'utf8');
    const mapSrc = fs.readFileSync(path.join(repoRoot, 'assets/js/labor-map.js'), 'utf8');

    class MockElement {
        constructor(tag, attrs = {}, text = '') {
            this.tagName = tag.toUpperCase();
            this.attrs = new Map();
            this.dataset = {};
            this.children = [];
            this.parentElement = null;
            this.hidden = false;
            this.open = false;
            this.disabled = false;
            this.checked = false;
            this.value = '';
            this.scrollTop = 0;
            this.style = { setProperty(n, v) { this[n] = v; }, getPropertyValue(n) { return this[n] ?? ''; } };
            this._text = text;
            this._listeners = new Map();
            this.classList = {
                _set: new Set(),
                add: (...cls) => cls.forEach(c => this.classList._set.add(c)),
                remove: (...cls) => cls.forEach(c => this.classList._set.delete(c)),
                toggle: (c, force) => {
                    const on = force === undefined ? !this.classList._set.has(c) : Boolean(force);
                    if (on) this.classList._set.add(c); else this.classList._set.delete(c);
                    return on;
                },
                contains: c => this.classList._set.has(c),
            };
            for (const [k, v] of Object.entries(attrs)) {
                if (k === 'class') v.split(' ').filter(Boolean).forEach(c => this.classList._set.add(c));
                else this.setAttribute(k, v);
            }
        }
        get className() { return Array.from(this.classList._set).join(' '); }
        set className(val) { this.classList._set = new Set(String(val ?? '').split(/\s+/).filter(Boolean)); }
        get textContent() { return this.children.length ? this.children.map(c => c.textContent).join('') : this._text; }
        set textContent(val) { this.children = []; this._text = String(val ?? ''); }
        setAttribute(name, val) {
            const str = String(val);
            this.attrs.set(name, str);
            if (name === 'id') this.id = str;
            if (name === 'class') this.className = str;
            if (name === 'hidden') this.hidden = true;
            if (name === 'value') this.value = str;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                this.dataset[key] = str;
            }
        }
        getAttribute(name) { return this.attrs.has(name) ? this.attrs.get(name) : null; }
        hasAttribute(name) { return name === 'hidden' ? (this.hidden || this.attrs.has('hidden')) : this.attrs.has(name); }
        removeAttribute(name) {
            this.attrs.delete(name);
            if (name === 'hidden') this.hidden = false;
            if (name.startsWith('data-')) {
                const key = name.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                delete this.dataset[key];
            }
        }
        toggleAttribute(name, force) {
            const on = force === undefined ? !this.hasAttribute(name) : Boolean(force);
            if (on) this.setAttribute(name, ''); else this.removeAttribute(name);
            return on;
        }
        append(...nodes) {
            for (const node of nodes) {
                if (node.parentElement) {
                    const idx = node.parentElement.children.indexOf(node);
                    if (idx >= 0) node.parentElement.children.splice(idx, 1);
                }
                node.parentElement = this;
                this.children.push(node);
            }
        }
        replaceChildren(...nodes) { this.children = []; this._text = ''; this.append(...nodes); }
        remove() {
            if (!this.parentElement) return;
            const idx = this.parentElement.children.indexOf(this);
            if (idx >= 0) this.parentElement.children.splice(idx, 1);
            this.parentElement = null;
        }
        addEventListener(type, fn) {
            if (!this._listeners.has(type)) this._listeners.set(type, []);
            this._listeners.get(type).push(fn);
        }
        dispatch(type, event = {}) {
            const ev = { type, target: this, preventDefault() {}, stopPropagation() {}, ...event };
            for (const fn of (this._listeners.get(type) ?? [])) fn(ev);
        }
        matches(sel) {
            return sel.split(',').some(part => {
                const s = part.trim();
                if (s.includes(':not([hidden])')) return !this.hasAttribute('hidden') && this.matches(s.replace(':not([hidden])', ''));
                if (s.startsWith('#')) return this.id === s.slice(1);
                if (s.startsWith('.')) return this.classList.contains(s.slice(1));
                const attrEq = s.match(/^\[([a-z0-9-]+)="([^"]*)"\]$/i);
                if (attrEq) return this.getAttribute(attrEq[1]) === attrEq[2];
                const attrOnly = s.match(/^\[([a-z0-9-]+)\]$/i);
                if (attrOnly) return this.hasAttribute(attrOnly[1]);
                return this.tagName.toLowerCase() === s.toLowerCase();
            });
        }
        querySelectorAll(sel) {
            const out = [];
            const parts = sel.trim().split(/\s+/);
            const visit = (node, depth) => {
                for (const child of node.children) {
                    if (child.matches && child.matches(parts[depth])) {
                        if (depth === parts.length - 1) out.push(child);
                        else visit(child, depth + 1);
                    }
                    visit(child, depth);
                }
            };
            visit(this, 0);
            return out;
        }
        querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
        closest(sel) { let c = this; while (c) { if (c.matches?.(sel)) return c; c = c.parentElement; } return null; }
        contains(other) { let c = other; while (c) { if (c === this) return true; c = c.parentElement; } return false; }
        focus() { if (this._doc) this._doc.activeElement = this; }
        scrollIntoView() {}
        getBBox() { return { x: 240, y: 145, width: 30, height: 25 }; }
        getScreenCTM() { return { a: 1, d: 1, e: 0, f: 0 }; }
    }

    const doc = {
        activeElement: null,
        createElement: tag => { const el = new MockElement(tag); el._doc = doc; return el; },
        createElementNS: (_, tag) => new MockElement(tag),
        createTextNode: text => ({ textContent: String(text), children: [] }),
    };
    const explorer = new MockElement('section', { 'data-map-explorer': '', 'data-result-label': '기관', 'data-region': '', 'data-sigungu': '', 'data-topic': '', 'data-org': '', 'data-view': 'map' });
    const filters = new MockElement('div', { 'data-map-control': '' });
    const search = new MockElement('input', { id: 'map-search' });
    search._doc = doc;
    const searchClear = new MockElement('button', { 'data-map-search-clear': '', hidden: '' });
    const exampleBtn = new MockElement('button', { 'data-map-search-example': '서울 산재' }, '서울 산재');
    const regionSelect = new MockElement('select', { 'data-map-region': '', 'data-map-area-region': '' });
    const optAll = new MockElement('option', { value: '', 'data-label': '전국' }, '전국');
    const opt11 = new MockElement('option', { value: '11', 'data-label': '서울특별시' }, '서울특별시');
    const opt41 = new MockElement('option', { value: '41', 'data-label': '경기도' }, '경기도');
    regionSelect.append(optAll, opt11, opt41);
    Object.defineProperty(regionSelect, 'selectedOptions', { get: () => [regionSelect.children.find(o => o.value === regionSelect.value) || optAll] });
    const sigunguSelect = new MockElement('select', { 'data-map-sigungu': '', 'data-map-area-sigungu': '' });
    const sigunguNote = new MockElement('p', { 'data-map-sigungu-note': '' });
    const visitOnly = new MockElement('input', { 'data-map-visit-only': '' });

    const makeFilterBtn = (attr, value, label, countAttr) => {
        const btn = new MockElement('button', { [attr]: value, 'data-label': label });
        btn.append(new MockElement('span', {}, label), new MockElement('span', { [countAttr]: '' }, '0'));
        return btn;
    };
    const topicAll = makeFilterBtn('data-topic', '', '모든 상황', 'data-topic-count');
    const topicWages = makeFilterBtn('data-topic', 'wages', '임금체불', 'data-topic-count');
    const topicInjury = makeFilterBtn('data-topic', 'injury', '산재·안전', 'data-topic-count');
    const orgAll = makeFilterBtn('data-org-filter', '', '전체 성격', 'data-org-count');
    const orgUnion = makeFilterBtn('data-org-filter', 'union', '노동조합', 'data-org-count');
    const orgCenter = makeFilterBtn('data-org-filter', 'center', '지역 노동센터', 'data-org-count');

    const activeFiltersBar = new MockElement('div', { 'data-map-active-filters': '', hidden: '' });
    const activeSummary = new MockElement('span', { 'data-map-active-summary': '' });
    const activeChips = new MockElement('div', { 'data-map-active-chips': '' });
    const resetAllBtn = new MockElement('button', { 'data-map-reset-all': '' }, '조건 모두 초기화');
    activeFiltersBar.append(activeSummary, resetAllBtn, activeChips);

    filters.append(search, searchClear, exampleBtn, regionSelect, sigunguSelect, visitOnly,
        topicAll, topicWages, topicInjury, orgAll, orgUnion, orgCenter, activeFiltersBar);

    const viewToggle = new MockElement('button', { 'data-map-view-toggle': '' });
    const skip = new MockElement('a', { 'data-map-skip': '' });
    const layout = new MockElement('div', { class: 'map-layout' });
    const mapTitle = new MockElement('h2', { 'data-map-title': '' });
    const refit = new MockElement('button', { 'data-map-refit': '' });
    const reset = new MockElement('button', { 'data-map-reset': '' });
    const pinSummary = new MockElement('p', { 'data-map-pin-summary': '' });
    const nativeLayer = new MockElement('div', { 'data-map-native': '' });
    const svg = new MockElement('svg', { 'data-map-svg': '' });
    const zoomIn = new MockElement('button', { 'data-map-zoom': 'in' });
    const zoomOut = new MockElement('button', { 'data-map-zoom': 'out' });
    for (const [code, label] of [['11', '서울특별시'], ['41', '경기도']]) {
        svg.append(new MockElement('path', { 'data-map-boundary': code }));
        const rb = new MockElement('g', { 'data-map-region-button': code, 'data-x': '250', 'data-y': '150', 'data-label': label });
        const sym = new MockElement('g', { 'data-map-region-symbol': '' });
        sym.append(new MockElement('span', { 'data-map-region-count': '' }));
        rb.append(sym);
        svg.append(rb);
    }
    const legend = new MockElement('ul', { class: 'map-org-legend' });
    const legendUnion = new MockElement('li', { 'data-org-type': 'union' }, '노동조합');
    const legendCenter = new MockElement('li', { 'data-org-type': 'center' }, '지역 노동센터');
    legend.append(legendUnion, legendCenter);

    const results = new MockElement('section', { class: 'map-results' });
    const resultsTitle = new MockElement('h2', { id: 'map-results-title' });
    const countEl = new MockElement('span', { 'data-map-count': '' });
    resultsTitle.append(countEl);
    const scopeEl = new MockElement('p', { 'data-map-scope': '' });
    const emptyBox = new MockElement('div', { 'data-map-empty': '' });
    const emptyTitle = new MockElement('h3', { 'data-map-empty-title': '' });
    const emptyBody = new MockElement('p', { 'data-map-empty-body': '' });
    const emptyActions = new MockElement('div', { 'data-map-empty-actions': '' });
    const clearBtn = new MockElement('button', { 'data-map-clear': '' });
    emptyBox.append(emptyTitle, emptyBody, emptyActions, clearBtn);
    const list = new MockElement('div', { 'data-map-list': '' });
    const pagination = new MockElement('div', { 'data-map-pagination': '' });
    pagination.append(new MockElement('button', { 'data-map-more': '' }));
    const pinChoices = new MockElement('div', { 'data-map-pin-choices': '' });
    const announcement = new MockElement('p', { 'data-map-announcement': '' });

    const orgData = [
        { id: 's1', name: '서울권익센터', regions: '11', sigungu: '11:종로구', topics: 'wages injury', org: 'center', label: '지역 노동센터', visit: true, search: '서울권익센터 서울특별시 서울시 서울 종로구 임금체불 산재' },
        { id: 's2', name: '서울민주노총', regions: '11', sigungu: '11:마포구', topics: 'wages', org: 'union', label: '노동조합', visit: false, search: '서울민주노총 서울특별시 서울시 서울 마포구 노동조합 임금체불' },
        { id: 'g1', name: '수원권익센터', regions: '41', sigungu: '41:수원시', topics: 'wages', org: 'center', label: '지역 노동센터', visit: true, search: '수원권익센터 경기도 경기 수원시 임금체불' },
    ];
    for (const d of orgData) {
        const card = new MockElement('details', {
            'data-entry': d.id, 'data-search': d.search, 'data-regions': d.regions, 'data-sigungu': d.sigungu,
            'data-topics': d.topics, 'data-org': d.org, 'data-org-label': d.label,
            ...(d.visit ? { 'data-map-visit-confirmed': '' } : {}),
        });
        const summary = new MockElement('summary');
        summary.append(new MockElement('span', { class: 'map-result-name' }, d.name), new MockElement('span', { 'data-map-distance': '' }));
        card.append(summary);
        list.append(card);
    }

    nativeLayer.append(svg, zoomIn, zoomOut);
    results.append(resultsTitle, scopeEl, sigunguNote, emptyBox, list, pagination);
    layout.append(mapTitle, refit, reset, pinSummary, nativeLayer, legend, pinChoices, results);
    explorer.append(filters, viewToggle, skip, layout, announcement);

    doc.querySelector = sel => sel === '[data-map-explorer]' ? explorer : explorer.querySelector(sel);
    const parentWindow = { innerWidth: 1200, location: { href: 'http://127.0.0.1/younglabor/map', origin: 'http://127.0.0.1' }, addEventListener() {} };
    const parentCtx = { window: parentWindow, document: doc, HTMLElement: MockElement, URL, URLSearchParams, Intl, ResizeObserver: class { observe() {} }, setTimeout: () => 0, clearTimeout: () => 0 };
    parentCtx.window.ResizeObserver = parentCtx.ResizeObserver;
    vm.runInNewContext(pinsSrc, parentCtx);
    vm.runInNewContext(mapSrc, parentCtx);

    // 1) 초기 상태: 활성 필터 바 숨김, 검색 지우기 버튼 숨김, 실시간 건수 배지 정확
    assert.equal(activeFiltersBar.hidden, true);
    assert.equal(searchClear.hidden, true);
    assert.equal(countEl.textContent, '3');
    assert.equal(topicAll.querySelector('[data-topic-count]').textContent, '3');
    assert.equal(topicInjury.querySelector('[data-topic-count]').textContent, '1');
    assert.equal(orgUnion.querySelector('[data-org-count]').textContent, '1');
    assert.equal(orgCenter.querySelector('[data-org-count]').textContent, '2');

    // 2) 예시 검색어 클릭 -> 복수 어절 AND 검색 적용 + 검색 지우기 표시 + 활성 필터 칩 생성
    exampleBtn.dispatch('click');
    assert.equal(search.value, '서울 산재');
    assert.equal(searchClear.hidden, false);
    assert.equal(countEl.textContent, '1');
    assert.equal(activeFiltersBar.hidden, false);
    assert.equal(activeChips.children.length, 1);
    assert.equal(activeChips.children[0].dataset.removeFilter, 'search');

    // 3) 검색 지우기 버튼 클릭 -> 검색어 초기화 + 포커스 유지 + 활성 필터 바 숨김
    searchClear.dispatch('click');
    assert.equal(search.value, '');
    assert.equal(doc.activeElement, search);
    assert.equal(searchClear.hidden, true);
    assert.equal(activeFiltersBar.hidden, true);
    assert.equal(countEl.textContent, '3');

    // 4) 검색창 Esc 키 -> 검색어 지우고 포커스 유지
    search.value = '퇴직금';
    search.dispatch('input');
    assert.equal(countEl.textContent, '3');
    search.dispatch('keydown', { key: 'Escape' });
    assert.equal(search.value, '');
    assert.equal(doc.activeElement, search);

    // 5) 지역 + 기관 성격 + 방문 확인만 조합 -> 0건 발생 + 복구 버튼 생성 + 원클릭 복구!
    regionSelect.value = '11';
    regionSelect.dispatch('change');
    assert.equal(sigunguSelect.disabled, false, '시·도를 고르면 상단 시·군·구 선택이 즉시 열려야 한다');
    orgUnion.dispatch('click');
    assert.equal(orgUnion.getAttribute('aria-pressed'), 'true');
    assert.equal(legendUnion.classList.contains('is-active'), true);
    assert.equal(legendCenter.classList.contains('is-dimmed'), true);
    assert.equal(countEl.textContent, '1');
    visitOnly.checked = true;
    visitOnly.dispatch('change');
    assert.equal(countEl.textContent, '0');
    assert.equal(emptyBox.hidden, false);
    assert(emptyActions.children.length >= 2, '0건 화면에 조건 완화 버튼이 생성되어야 한다');
    const visitRelaxBtn = emptyActions.children.find(b => b.dataset.mapRelax === 'visit');
    assert(visitRelaxBtn, '방문 확인만 보기 해제 복구 버튼이 있어야 한다');
    assert.match(visitRelaxBtn.textContent, /\(1곳\)/);

    // 원클릭 복구 실행
    emptyActions.dispatch('click', { target: visitRelaxBtn });
    assert.equal(visitOnly.checked, false);
    assert.equal(emptyBox.hidden, true);
    assert.equal(countEl.textContent, '1');

    // 6) 활성 필터 칩 개별 해제 & 전체 초기화
    assert.equal(activeChips.children.length, 2, '지역·기관 성격 칩 2개가 표시되어야 한다');
    const orgChip = activeChips.children.find(c => c.dataset.removeFilter === 'org');
    activeChips.dispatch('click', { target: orgChip });
    assert.equal(orgUnion.getAttribute('aria-pressed'), 'false');
    assert.equal(countEl.textContent, '2');

    resetAllBtn.dispatch('click');
    assert.equal(regionSelect.value, '');
    assert.equal(activeFiltersBar.hidden, true);
    assert.equal(countEl.textContent, '3');
});
