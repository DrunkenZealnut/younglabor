const assert = require('node:assert/strict');
const { test } = require('node:test');
const { searchKey, matches, distanceKm, distanceOrder } = require('../assets/js/labor-map.js');
const catalog = require('../includes/labor-map/organizations.json');

test('실제 기관 이름, 시군구 및 지역·상황 조건을 함께 적용한다', () => {
    const suwon = catalog.find(entry => entry.id === 'YL-9838374E278557');
    const entry = { ...suwon, search: searchKey(suwon.name + ' ' + suwon.district) };
    assert(matches(entry, ['수원시', '노동권익센터'].map(searchKey), '41', 'wages'));
    assert(!matches(entry, [searchKey('수원시')], '30', 'wages'));
    assert(!matches(entry, [], '41', 'youth'));
    assert(!matches(entry, [searchKey('없는기관')], '', ''));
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
