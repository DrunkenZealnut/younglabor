(() => {
    'use strict';

    const requestTimeout = 8000;
    const retryDelay = 30000;
    const coordinateLifetime = 24 * 60 * 60 * 1000;
    const escapePattern = value => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const separator = '[\\s,()\\[\\]]';

    function validateGeocoderResults(results, candidate, area) {
        if (!Array.isArray(results)) return null;
        const address = candidate.address;
        const street = address.road ? [...address.road].map(escapePattern).join('\\s*') + '\\s*' + escapePattern(address.number) : '';
        const lot = address.lot ? escapePattern(address.lot).replace(' ', '\\s*') : '';
        if (!street && !lot) return null;
        const locationNames = [street, lot].filter(Boolean).join('|');
        const locationPattern = new RegExp('(?:^|' + separator + ')(?:' + locationNames + ')(?:번지)?(?=$|' + separator + ')', 'u');
        const provinces = candidate.provinces.map(escapePattern).join('|');
        const provincePattern = new RegExp('^(?:대한민국[\\s,]+)?(?:\\d{5}\\s+)?(?:' + provinces + ')(?=$|' + separator + ')', 'u');
        const points = [];

        for (const result of results) {
            const components = result?.address_components;
            if (result?.place_id !== candidate.placeId || result.partial_match
                || typeof result.formatted_address !== 'string' || !Array.isArray(components)
                || !components.some(component => component?.short_name === 'KR' && Array.isArray(component.types)
                    && component.types.includes('country'))) continue;
            const formatted = result.formatted_address.normalize('NFC').trim();
            const districtEnd = locationPattern.exec(formatted)?.index;
            if (districtEnd === undefined) continue;
            const prefix = formatted.slice(0, districtEnd);
            const province = provincePattern.exec(prefix);
            if (!province) continue;
            const districts = prefix.slice(province[0].length).split(/[\s,]+/u).filter(Boolean);
            const districtMatches = address.district.split(/\s+/u).filter(Boolean).every(district => {
                if (districts[0] === district) {
                    districts.shift();
                    return true;
                }
                return district === address.optionalDistrict && !districts.some(name => /^\p{Script=Hangul}+구$/u.test(name));
            });
            const extraDistrict = candidate.office ? /^\p{Script=Hangul}+[시군구]$/u : /^\p{Script=Hangul}+구$/u;
            if (!districtMatches || districts.some(name => extraDistrict.test(name))) continue;

            const { location_type: precision, location } = result.geometry ?? {};
            const types = Array.isArray(result.types) ? result.types : [];
            const building = precision === 'ROOFTOP' && ['street_address', 'premise', 'subpremise', 'establishment']
                .some(type => types.includes(type));
            const complex = precision === 'GEOMETRIC_CENTER' && types.includes('premise');
            if ((!building && !complex) || (candidate.office && candidate.accuracy === 'building' && !building)
                || typeof location?.lat !== 'function' || typeof location.lng !== 'function') continue;
            const lat = location.lat();
            const lng = location.lng();
            if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < area.south || lat > area.north
                || lng < area.west || lng > area.east) continue;
            points.push({ lat, lng, accuracy: complex || candidate.accuracy === 'complex' ? 'complex' : 'building' });
        }
        return points.length === 1 ? points[0] : null;
    }

    function createBrowserMapGeocoder({ candidates, areas, report, onPoint }) {
        const settled = new Map();
        const byPlace = new Map();
        const limits = { visit: 0, office: 0 };
        const attempts = { visit: 0, office: 0 };
        const kind = id => candidates[id].office ? 'office' : 'visit';
        for (const [id, { placeId }] of Object.entries(candidates)) {
            if (!byPlace.has(placeId)) byPlace.set(placeId, []);
            byPlace.get(placeId).push(id);
            limits[kind(id)] += 2;
        }
        limits.office = Math.min(limits.office, 30);
        const canRequest = id => attempts[kind(id)] < limits[kind(id)];
        let scope = { region: '', ids: [] };
        let timer;
        let running = false;
        let geocoder;
        let block;

        function publish() {
            if (!scope.region) return;
            const remaining = scope.ids.filter(id => !settled.has(id));
            const loading = remaining.length > 0 && !block && (running || remaining.some(canRequest));
            report('lookup', { region: scope.region, remaining,
                excluded: scope.ids.filter(id => settled.get(id) === false),
                status: remaining.length ? block?.status ?? (loading ? null : 'limit') : 'complete',
                loading, retryAt: block?.retryAt ?? null });
        }

        function request(id) {
            return new Promise(resolve => {
                let done = false;
                const timeout = setTimeout(() => finish('TIMEOUT'), requestTimeout);
                function finish(status, results) {
                    if (done) return;
                    done = true;
                    clearTimeout(timeout);
                    resolve({ status, results });
                }
                async function send() {
                    if (!geocoder) {
                        const { Geocoder } = await google.maps.importLibrary('geocoding');
                        geocoder = new Geocoder();
                    }
                    if (done || !scope.ids.includes(id)) return finish('SKIPPED');
                    attempts[kind(id)]++;
                    // The SDK payload contains only the reviewed public Place ID.
                    geocoder.geocode({ placeId: candidates[id].placeId }, (results, status) => finish(status, results))
                        ?.catch(() => finish('ERROR'));
                }
                send().catch(() => finish('ERROR'));
            });
        }

        async function next() {
            if (running || block) return;
            const id = scope.ids.find(id => !settled.has(id) && canRequest(id));
            if (!id) return;
            running = true;
            const candidate = candidates[id];
            const { status, results } = await request(id);
            if (status === 'OK' || status === 'ZERO_RESULTS') {
                for (const relatedId of byPlace.get(candidate.placeId)) {
                    const related = candidates[relatedId];
                    const point = validateGeocoderResults(results, related, areas[related.region]);
                    settled.set(relatedId, Boolean(point));
                    if (point) {
                        onPoint(relatedId, point);
                        setTimeout(() => {
                            settled.delete(relatedId);
                            onPoint(relatedId, null);
                        }, coordinateLifetime);
                    }
                }
            } else if (status === 'OVER_QUERY_LIMIT') {
                block = { status: 'throttled', retryAt: Date.now() + retryDelay };
            } else if (['REQUEST_DENIED', 'INVALID_REQUEST'].includes(status)) {
                block = { status: 'auth' };
            } else if (status !== 'SKIPPED') {
                block = { status: 'unavailable', retryAt: status === 'TIMEOUT' ? Date.now() + retryDelay : null };
            }
            running = false;
            publish();
            schedule();
        }

        function schedule() {
            if (!running && !block && scope.ids.some(id => !settled.has(id) && canRequest(id))) timer = setTimeout(next, 180);
        }

        return (region, ids, retry = false) => {
            const eligible = ids.filter(id => Object.hasOwn(candidates, id) && candidates[id].region === region)
                .sort((a, b) => Number(Boolean(candidates[a].office)) - Number(Boolean(candidates[b].office)));
            if (!retry && region === scope.region && eligible.join('|') === scope.ids.join('|')) return;
            scope = { region, ids: eligible };
            if (retry && ['throttled', 'unavailable'].includes(block?.status) && !(block.retryAt > Date.now())) block = null;
            clearTimeout(timer);
            publish();
            schedule();
        };
    }

    if (typeof module === 'object' && module.exports) module.exports = { validateGeocoderResults, createBrowserMapGeocoder };
    else window.createBrowserMapGeocoder = createBrowserMapGeocoder;
})();
