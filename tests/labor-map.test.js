const assert = require('node:assert/strict');
const { test } = require('node:test');
const { searchKey, matches, distanceKm, distanceOrder, density } = require('../assets/js/labor-map.js');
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

test('공개 기관 302곳·공개 좌표 214곳 구성과 Google 전용 36곳 미포함을 검증한다', () => {
    const { describeMapPinGroup } = require('../assets/js/labor-map-pins.js');
    assert.equal(catalog.length, 302);
    assert.equal(Object.keys(offices).length, 135);
    const publicPinIds = new Set();
    for (const entry of catalog) {
        const point = entry.point || offices[entry.id]?.point || null;
        if (point) publicPinIds.add(entry.id);
    }
    assert.equal(publicPinIds.size, 214);
    assert.equal(Object.keys(googleOnly).length, 36);
    for (const id of Object.keys(googleOnly)) {
        assert(!publicPinIds.has(id), 'Google 전용 좌표 ID는 공개 핀에 포함되지 않는다: ' + id);
    }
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
    assert.equal(describeMapPinGroup([
        { name: '방문처', office: false },
        { name: '사무실', office: true },
    ]).kind, 'mixed');
});
