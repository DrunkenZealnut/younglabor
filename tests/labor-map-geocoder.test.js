const { test } = require('node:test');
const assert = require('node:assert/strict');
const { validateGeocoderResults } = require('../assets/js/labor-map-geocoder.js');

const candidate = { placeId: 'SyntheticReviewedPlace', accuracy: 'building', provinces: ['경기도', '경기'],
    address: { district: '부천시 오정구', optionalDistrict: '오정구', road: '삼작로', number: '22' } };
const area = { south: 37, north: 38, west: 126, east: 128 };
const rooftop = {
    place_id: candidate.placeId,
    formatted_address: '대한민국 경기도 부천시 오정구 삼작로 22',
    address_components: [{ short_name: 'KR', types: ['country'] }],
    geometry: { location_type: 'ROOFTOP', location: { lat: () => 37.5, lng: () => 127 } },
    types: ['street_address'],
};

test('confirms the exact place, public address and acceptable precision', () => {
    assert.deepEqual(validateGeocoderResults([rooftop], candidate, area), { lat: 37.5, lng: 127, accuracy: 'building' });
    assert.equal(validateGeocoderResults([rooftop], { ...candidate, accuracy: 'complex' }, area).accuracy, 'complex');
    const center = { ...rooftop, types: ['premise'], geometry: { ...rooftop.geometry, location_type: 'GEOMETRIC_CENTER' } };
    assert.equal(validateGeocoderResults([center], candidate, area).accuracy, 'complex');
    assert.equal(validateGeocoderResults([{ ...center, types: ['route'] }], candidate, area), null);
    for (const location_type of ['APPROXIMATE', 'RANGE_INTERPOLATED']) {
        assert.equal(validateGeocoderResults([{ ...rooftop, geometry: { ...rooftop.geometry, location_type } }], candidate, area), null);
    }
});

test('rejects mismatched, partial, out-of-bounds and ambiguous results', () => {
    const invalid = [
        { place_id: 'SyntheticOtherPlace' }, { partial_match: true }, { address_components: [] }, { address_components: {} },
        { geometry: { ...rooftop.geometry, location: { lat: () => NaN, lng: () => 127 } } },
        { geometry: { ...rooftop.geometry, location: { lat: () => 36.9, lng: () => 127 } } },
        ...['충청남도 부천시 오정구 삼작로 22', '경기도 부천시 소사구 삼작로 22', '경기도 부천시 오정구 삼작로 222',
            '경기도 부천시 오정구 삼작로 22-1', '경기도 부천시 오정구 큰삼작로 22', '경기도 안양시 오정구 삼작로 22',
            '경기도 부천시 오정구 소사구 삼작로 22']
            .map(address => ({ formatted_address: '대한민국 ' + address })),
    ];
    for (const changes of invalid) assert.equal(validateGeocoderResults([{ ...rooftop, ...changes }], candidate, area), null);
    assert.equal(validateGeocoderResults([rooftop, rooftop], candidate, area), null);
});

test('allows the documented district omission and parcel alias', () => {
    const omitted = { ...rooftop, formatted_address: '대한민국 경기 부천시 삼작로 22' };
    assert.ok(validateGeocoderResults([omitted], candidate, area));
    assert.equal(validateGeocoderResults([omitted], { ...candidate, address: { ...candidate.address, optionalDistrict: null } }, area), null);
    const parcel = { ...rooftop, formatted_address: '대한민국 경기도 평택시 고덕동 1907-5' };
    const pyeongtaek = { ...candidate, address: { district: '평택시', road: '고덕중앙5길', number: '72', lot: '고덕동 1907-5' } };
    assert.ok(validateGeocoderResults([parcel], pyeongtaek, area));
    assert.equal(validateGeocoderResults([{ ...parcel, formatted_address: parcel.formatted_address + '2' }], pyeongtaek, area), null);
});
