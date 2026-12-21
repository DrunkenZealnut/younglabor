(() => {
    'use strict';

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

    function describeMapPinGroup(pins) {
        const officeCount = pins.filter(pin => pin.office).length;
        const visitCount = pins.length - officeCount;
        const kind = officeCount ? (visitCount ? 'mixed' : 'office') : 'visit';
        if (pins.length === 1) {
            const [{ name, office, accuracy, google }] = pins;
            const place = office ? ' 사무실 주소 · 방문 전 전화 확인' : ' 방문 장소';
            const precision = accuracy === 'complex' ? '단지 위치' : accuracy ? '건물 위치' : '';
            return { kind, label: name + place + (precision ? ' · ' + (google ? 'Google 주소 ' : '') + precision : '') };
        }
        const counts = [visitCount ? '방문 장소 ' + visitCount + '곳' : '', officeCount ? '사무실 주소 ' + officeCount + '곳' : ''];
        return { kind, label: '가까운 ' + counts.filter(Boolean).join(' · ') };
    }

    if (typeof module === 'object' && module.exports) module.exports = { groupMapPins, describeMapPinGroup };
    else Object.assign(window, { groupMapPins, describeMapPinGroup });
})();
