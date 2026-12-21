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

    if (typeof module === 'object' && module.exports) module.exports = { groupMapPins };
    else window.groupMapPins = groupMapPins;
})();
