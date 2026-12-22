const { test } = require('node:test');
const assert = require('node:assert/strict');
const { validateGeocoderResults, createBrowserMapGeocoder } = require('../assets/js/labor-map-geocoder.js');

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
    const parcelOffice = { ...candidate, office: true, address: { district: '평택시', lot: '고덕동 1907-5' } };
    assert.ok(validateGeocoderResults([{ ...parcel, formatted_address: parcel.formatted_address + '번지' }], parcelOffice, area));
    assert.equal(validateGeocoderResults([{ ...parcel, formatted_address: parcel.formatted_address + '-1' }], parcelOffice, area), null);
});

test('office precision cannot be weaker than the reviewed building and cannot promote a complex', () => {
    const office = { ...candidate, office: true };
    const center = { ...rooftop, types: ['premise'], geometry: { ...rooftop.geometry, location_type: 'GEOMETRIC_CENTER' } };
    assert.equal(validateGeocoderResults([center], office, area), null);
    assert.equal(validateGeocoderResults([rooftop], { ...office, accuracy: 'complex' }, area).accuracy, 'complex');
});

test('validates all six reviewed Google-only office Place IDs across Gangwon, Chungbuk and Seoul', () => {
    const cases = [
        {
            candidate: {
                placeId: 'ChIJcWvZLtDlYjURT6331-22TkA', accuracy: 'building', office: true,
                provinces: ['강원특별자치도', '강원', '강원도'],
                address: { road: '효자로', number: '116', district: '춘천시' },
            },
            area: { south: 37.0, north: 38.7, west: 127.0, east: 129.4 },
            formatted_address: '대한민국 강원특별자치도 춘천시 효자로 116',
            lat: 37.8732, lng: 127.7351,
        },
        {
            candidate: {
                placeId: 'ChIJi6uzMUSGZDURlaBFTh-U3HA', accuracy: 'building', office: true,
                provinces: ['충청북도', '충북'],
                address: { road: '삼원로', number: '90', district: '충주시' },
            },
            area: { south: 36.0, north: 37.3, west: 127.2, east: 128.7 },
            formatted_address: '대한민국 충청북도 충주시 삼원로 90',
            lat: 36.9765, lng: 127.9312,
        },
        {
            candidate: {
                placeId: 'ChIJuZlKNduefDUR6RSemqyknuo', accuracy: 'building', office: true,
                provinces: ['서울특별시', '서울', '서울시'],
                address: { road: '선유로54길', number: '17', district: '영등포구' },
            },
            area: { south: 37.4, north: 37.75, west: 126.75, east: 127.2 },
            formatted_address: '대한민국 서울특별시 영등포구 선유로54길 17',
            lat: 37.5378, lng: 126.8935,
        },
        {
            candidate: {
                placeId: 'ChIJPzBwV-TlYTURjTW5RFuI064', accuracy: 'building', office: true,
                provinces: ['강원특별자치도', '강원', '강원도'],
                address: { road: '옥가로19번길', number: '26', district: '강릉시' },
            },
            area: { south: 37.0, north: 38.7, west: 127.0, east: 129.4 },
            formatted_address: '대한민국 강원특별자치도 강릉시 옥가로19번길 26',
            lat: 37.7595, lng: 128.8969,
        },
        {
            candidate: {
                placeId: 'ChIJbclErYe-ZDURIpQ_FhWeJ2A', accuracy: 'building', office: true, officeOnly: true,
                provinces: ['충청북도', '충북'],
                address: { road: '무극로292번길', number: '22', district: '음성군 금왕읍' },
            },
            area: { south: 36.0, north: 37.3, west: 127.2, east: 128.7 },
            formatted_address: '대한민국 충청북도 음성군 금왕읍 무극로292번길 22',
            lat: 36.9935, lng: 127.5902,
        },
        {
            candidate: {
                placeId: 'ChIJOSAGiOaefDUR8f8Ba-S8-5I', accuracy: 'building', office: true, officeOnly: true,
                provinces: ['서울특별시', '서울', '서울시'],
                address: { road: '국회대로44길', number: '10', district: '영등포구' },
            },
            area: { south: 37.4, north: 37.75, west: 126.75, east: 127.2 },
            formatted_address: '대한민국 서울특별시 영등포구 국회대로44길 10',
            lat: 37.5261, lng: 126.9052,
        },
    ];
    for (const item of cases) {
        const result = {
            place_id: item.candidate.placeId,
            formatted_address: item.formatted_address,
            address_components: [{ short_name: 'KR', types: ['country'] }],
            geometry: { location_type: 'ROOFTOP', location: { lat: () => item.lat, lng: () => item.lng } },
            types: ['street_address'],
        };
        assert.deepEqual(validateGeocoderResults([result], item.candidate, item.area), {
            lat: item.lat, lng: item.lng, accuracy: 'building',
        });
        assert.equal(validateGeocoderResults([{ ...result, place_id: 'WrongPlaceId' }], item.candidate, item.area), null);
    }
});

test('shares an exact Place ID, pauses across regions and resumes pending requests on demand', async t => {
    t.mock.timers.enable({ apis: ['setTimeout', 'Date'], now: 0 });
    const requests = [];
    let reply;
    globalThis.google = { maps: { importLibrary: async () => ({ Geocoder: class {
        geocode(payload, callback) {
            requests.push(payload);
            reply = callback;
        }
    } }) } };
    t.after(() => delete globalThis.google);
    const flush = () => new Promise(resolve => setImmediate(resolve));
    const tick = async ms => { t.mock.timers.tick(ms); await flush(); };
    const office = { ...candidate, office: true, region: '41' };
    const candidates = { first: office, same: office, other: { ...office, region: '11', placeId: 'OtherReviewedPlace' } };
    const reports = [];
    const points = [];
    const lookup = createBrowserMapGeocoder({ candidates, areas: { 41: area, 11: area },
        report: (_, fields) => reports.push(fields), onPoint: (id, point) => points.push([id, point]) });
    lookup('41', ['first', 'same', 'other']);
    await tick(180);
    assert.deepEqual(requests, [{ placeId: candidate.placeId }]);
    reply([rooftop], 'OK');
    await flush();
    assert.deepEqual(points.map(([id]) => id), ['first', 'same']);
    lookup('11', ['other']);
    await tick(180);
    reply(null, 'OVER_QUERY_LIMIT');
    await flush();
    assert.equal(reports.at(-1).status, 'throttled');
    lookup('11', ['other'], true);
    await tick(30000);
    assert.equal(requests.length, 2);
    lookup('', []);
    lookup('11', ['other'], true);
    await tick(180);
    assert.deepEqual(requests.at(-1), { placeId: 'OtherReviewedPlace' });
    reply([], 'ZERO_RESULTS');
    await flush();
    assert.deepEqual(reports.at(-1).excluded, ['other']);
    lookup('41', ['first', 'same'], true);
    await tick(180);
    assert.equal(requests.length, 3);
});

test('limits office requests per frame without consuming the visit budget', async t => {
    t.mock.timers.enable({ apis: ['setTimeout', 'Date'], now: 0 });
    const requests = [];
    globalThis.google = { maps: { importLibrary: async () => ({ Geocoder: class {
        geocode({ placeId }, reply) {
            requests.push(placeId);
            reply([], 'ZERO_RESULTS');
        }
    } }) } };
    t.after(() => delete globalThis.google);
    const offices = Array.from({ length: 31 }, (_, i) => ['office-' + i, { ...candidate, region: '41', office: true, placeId: 'Office-' + i }]);
    const visits = [['visit', { ...candidate, region: '41' }]];
    const reports = [];
    const lookup = createBrowserMapGeocoder({ candidates: Object.fromEntries([...offices, ...visits]), areas: { 41: area },
        report: (_, fields) => reports.push(fields), onPoint: () => assert.fail('No point expected.') });
    lookup('41', offices.map(([id]) => id));
    for (let i = 0; i < 31; i++) {
        t.mock.timers.tick(180);
        await new Promise(resolve => setImmediate(resolve));
    }
    assert.equal(requests.length, 30);
    assert.equal(reports.at(-1).status, 'limit');
    lookup('41', ['office-30', 'visit']);
    t.mock.timers.tick(180);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(requests.length, 31);
    assert.equal(requests.at(-1), candidate.placeId);
    assert.deepEqual(reports.at(-1).remaining, ['office-30']);
});
