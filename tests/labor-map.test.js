const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const { test } = require('node:test');
const { searchKey, matches, distanceKm, distanceOrder, density, resolveDisplayedEntries } = require('../assets/js/labor-map.js');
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

test('공개 기관 302곳·공개 좌표 228곳·Google 전용 42곳(방문 36 + 사무실 6) 구성을 검증한다', () => {
    const { describeMapPinGroup } = require('../assets/js/labor-map-pins.js');
    assert.equal(catalog.length, 302);
    assert.equal(Object.keys(offices).length, 147);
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
    assert.equal(publicPinIds.size, 228);
    assert.equal(visitPins, 100);
    assert.equal(officePins, 128);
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
    assert.equal(publicPinIds.size + allGooglePlaceIds.size, 270);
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
    assert.equal(officeEntries.length, 20);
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
});

test('8개 특별시·광역시·특별자치시 이름(○○시) 검색 결과가 해당 지역 선택 결과를 모두 포함한다', () => {
    const regions = require('../includes/labor-map/regions.json');
    const aliases = {
        '11': '서울시', '26': '부산시', '27': '대구시', '28': '인천시',
        '29': '광주시', '30': '대전시', '31': '울산시',
        '42': '강원도', '45': '전라북도', '49': '제주도', '50': '세종시',
    };
    const searchable = catalog
        .filter(entry => entry.regions.length > 0 && (entry.channel !== 'office' || offices[entry.id]))
        .map(entry => {
            const areaText = entry.regions.map(code => regions[code].name + ' ' + regions[code].label).join(' ');
            const aliasText = entry.regions.map(code => aliases[code] || '').filter(Boolean).join(' ');
            const officeAddress = offices[entry.id]?.address || '';
            return {
                ...entry,
                search: searchKey([entry.name, areaText, entry.district, aliasText, officeAddress].join(' ')),
            };
        });
    for (const [code, query] of [
        ['11', '서울시'], ['26', '부산시'], ['27', '대구시'], ['28', '인천시'],
        ['29', '광주시'], ['30', '대전시'], ['31', '울산시'], ['50', '세종시'],
    ]) {
        const byRegion = searchable.filter(entry => matches(entry, [], code, ''));
        const bySearch = new Set(searchable.filter(entry => matches(entry, [searchKey(query)], '', '')).map(e => e.id));
        assert(byRegion.length > 0, '지역 기관이 있어야 한다: ' + query);
        for (const entry of byRegion) {
            assert(bySearch.has(entry.id), `${query} 검색 결과에 지역 기관이 누락되었다: ${entry.name} (${entry.id})`);
        }
    }
});
