(() => {
    'use strict';

    const DISTINCT_EPSILON = 1e-6;

    // Anchor the group on a real pin and keep every member available for selection.
    function groupMapPins(points) {
        const groups = [];
        for (const point of points) {
            const group = groups.find(([anchor]) => Math.hypot(anchor.x - point.x, anchor.y - point.y) < 32);
            if (group) group.push(point);
            else groups.push([point]);
        }
        return groups;
    }

    function planNativeClusterZoom(points, currentZoom, options = {}) {
        if (!Array.isArray(points) || points.length < 2) return { action: 'pick', distinct: false };
        const { width = 720, height = 645, maxZoom = 200, paddingRatio = 0.55, minZoomFactor = 1.5 } = options;
        let minX = Infinity;
        let maxX = -Infinity;
        let minY = Infinity;
        let maxY = -Infinity;
        for (const point of points) {
            if (point.x < minX) minX = point.x;
            if (point.x > maxX) maxX = point.x;
            if (point.y < minY) minY = point.y;
            if (point.y > maxY) maxY = point.y;
        }
        const spanX = maxX - minX;
        const spanY = maxY - minY;
        const center = [(minX + maxX) / 2, (minY + maxY) / 2];
        const distinct = spanX > DISTINCT_EPSILON || spanY > DISTINCT_EPSILON;
        if (!distinct || currentZoom >= maxZoom - DISTINCT_EPSILON) {
            return { action: 'choices', distinct, center };
        }
        const fitX = spanX > DISTINCT_EPSILON ? (width * paddingRatio) / spanX : maxZoom;
        const fitY = spanY > DISTINCT_EPSILON ? (height * paddingRatio) / spanY : maxZoom;
        const targetZoom = Math.min(maxZoom, Math.max(Math.min(fitX, fitY), currentZoom * minZoomFactor));
        if (targetZoom <= currentZoom + DISTINCT_EPSILON) {
            return { action: 'choices', distinct, center };
        }
        return { action: 'zoom', zoom: targetZoom, center, distinct };
    }

    function planGoogleClusterZoom(points, currentZoom, maxZoom = 17) {
        if (!Array.isArray(points) || points.length < 2) return { action: 'pick', distinct: false };
        let south = Infinity;
        let north = -Infinity;
        let west = Infinity;
        let east = -Infinity;
        for (const point of points) {
            if (point.lat < south) south = point.lat;
            if (point.lat > north) north = point.lat;
            if (point.lng < west) west = point.lng;
            if (point.lng > east) east = point.lng;
        }
        const distinct = (north - south) > DISTINCT_EPSILON || (east - west) > DISTINCT_EPSILON;
        const center = { lat: (south + north) / 2, lng: (west + east) / 2 };
        if (!distinct || (Number.isFinite(currentZoom) && currentZoom >= maxZoom)) {
            return { action: 'choices', distinct, center };
        }
        return {
            action: 'zoom',
            distinct,
            bounds: { south, north, west, east },
            center,
            minZoom: Number.isFinite(currentZoom) ? Math.min(maxZoom, currentZoom + 1) : null,
        };
    }

    // 묶음에 든 기관 성격별 수를 많은 순으로 셉니다. 하나라도 성격을 모르면 빈 배열입니다.
    function countMapPinOrgTypes(types) {
        if (!types.length || types.some(type => !type)) return [];
        const counts = new Map();
        for (const type of types) counts.set(type, (counts.get(type) ?? 0) + 1);
        return Array.from(counts, ([type, count]) => ({ type, count })).sort((a, b) => b.count - a.count);
    }

    // 고리 한 바퀴를 100으로 나눈 조각입니다. 한 곳뿐인 성격도 보이도록 최소 6을 줍니다.
    function planMapPinOrgRing(types) {
        const counts = countMapPinOrgTypes(types);
        const sizes = counts.map(({ count }) => Math.max(6, count / types.length * 100));
        const total = sizes.reduce((sum, size) => sum + size, 0);
        let start = 0;
        return counts.map(({ type, count }, index) => {
            const length = sizes[index] / total * 100;
            const segment = { type, count, start, length };
            start += length;
            return segment;
        });
    }

    function mapPinOrgType(types) {
        const counts = countMapPinOrgTypes(types);
        return counts.length > 1 ? 'mixed' : counts[0]?.type ?? '';
    }

    function mapPinOrgName(name, orgLabel) {
        return name && orgLabel ? name + ' (' + orgLabel + ')' : name;
    }

    function describeMapPinGroup(pins, options = {}) {
        const officeCount = pins.filter(pin => pin.office).length;
        const visitCount = pins.length - officeCount;
        const kind = officeCount ? (visitCount ? 'mixed' : 'office') : 'visit';
        if (pins.length === 1) {
            const [{ name, office, officeOnly, accuracy, google, orgLabel }] = pins;
            const place = office ? (officeOnly ? ' 사무실 주소 · 방문 전 확인' : ' 사무실 주소 · 방문 전 전화 확인') : ' 방문 장소';
            const precision = accuracy === 'complex' ? '단지 위치' : accuracy ? '건물 위치' : '';
            return { kind, label: mapPinOrgName(name, orgLabel) + place + (precision ? ' · ' + (google ? 'Google 주소 ' : '') + precision : '') };
        }
        const orgCounts = countMapPinOrgTypes(pins.map(pin => pin.orgLabel));
        const orgText = orgCounts.length > 1 ? orgCounts.map(({ type, count }) => type + ' ' + count + '곳').join(', ')
            : orgCounts.length ? '모두 ' + orgCounts[0].type : '';
        const counts = [visitCount ? '방문 장소 ' + visitCount + '곳' : '', officeCount ? '사무실 주소 ' + officeCount + '곳' : '']
            .filter(Boolean).join(' · ') + (orgText ? ' (' + orgText + ')' : '');
        if (options.canZoom === true) {
            return { kind, label: '가까운 ' + counts + ' · 확대해서 보기' };
        }
        if (options.canZoom === false) {
            return { kind, label: (options.sameLocation ? '같은 위치 ' : '가까운 ') + counts + ' · 기관 선택' };
        }
        return { kind, label: '가까운 ' + counts };
    }

    function formatMapPinTooltip(names, maxItems = 5) {
        const valid = (Array.isArray(names) ? names : [])
            .map(name => String(name ?? '').trim())
            .filter(Boolean);
        const total = valid.length;
        if (!total) return { items: [], remaining: 0, moreText: '', total: 0 };
        const limit = Math.max(1, Number.isInteger(maxItems) ? maxItems : 5);
        const items = valid.slice(0, limit);
        const remaining = Math.max(0, total - items.length);
        return {
            items,
            remaining,
            moreText: remaining > 0 ? '외 ' + remaining + '곳' : '',
            total,
        };
    }

    function fillMapPinTooltip(tooltip, names, maxItems = 5) {
        const data = formatMapPinTooltip(names, maxItems);
        if (!tooltip || !data.total) return data;
        const doc = tooltip.ownerDocument || document;
        const nodes = data.items.map(name => {
            const line = doc.createElement('div');
            line.className = 'map-pin-tooltip-line';
            line.textContent = name;
            return line;
        });
        if (data.moreText) {
            const more = doc.createElement('div');
            more.className = 'map-pin-tooltip-more';
            more.textContent = data.moreText;
            nodes.push(more);
        }
        tooltip.replaceChildren(...nodes);
        return data;
    }

    function positionMapPinTooltip(anchor, tooltipSize, containerSize, options = {}) {
        const margin = options.margin ?? 8;
        const offset = anchor.offset ?? 16;
        const width = Math.max(0, tooltipSize.width || 0);
        const height = Math.max(0, tooltipSize.height || 0);
        const maxW = Math.max(0, containerSize.width || 0);
        const maxH = Math.max(0, containerSize.height || 0);
        const maxLeft = Math.max(margin, maxW - width - margin);
        const left = Math.round(Math.max(margin, Math.min(maxLeft, anchor.x - width / 2)));
        const spaceAbove = anchor.y - offset - margin;
        const spaceBelow = maxH - (anchor.y + offset) - margin;
        let placement = 'top';
        let rawTop;
        if (height <= spaceAbove) {
            placement = 'top';
            rawTop = anchor.y - offset - height;
        } else if (height <= spaceBelow) {
            placement = 'bottom';
            rawTop = anchor.y + offset;
        } else if (spaceBelow > spaceAbove) {
            placement = 'bottom';
            rawTop = maxH - height - margin;
        } else {
            placement = 'top';
            rawTop = margin;
        }
        const maxTop = Math.max(margin, maxH - height - margin);
        const top = Math.round(Math.max(margin, Math.min(maxTop, rawTop)));
        return { left, top, placement };
    }

    const exports = {
        groupMapPins,
        describeMapPinGroup,
        planMapPinOrgRing,
        mapPinOrgType,
        mapPinOrgName,
        planNativeClusterZoom,
        planGoogleClusterZoom,
        formatMapPinTooltip,
        fillMapPinTooltip,
        positionMapPinTooltip,
    };
    if (typeof module === 'object' && module.exports) module.exports = exports;
    else Object.assign(window, exports);
})();
