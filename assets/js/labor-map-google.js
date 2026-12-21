(() => {
    'use strict';

    const container = document.getElementById('google-region');
    const { areas, pins } = JSON.parse(document.getElementById('google-regional-points').textContent);
    const pinCount = Object.keys(pins).length;
    const origin = window.location.origin;
    const channel = 'younglabor-regional-map';
    const report = (type, fields = {}) => window.parent.postMessage({ channel, type, ...fields }, origin);
    let state = { region: '', ids: [], selected: null, camera: null };
    let scriptStarted = false;
    let api;
    let map;
    let overlay;
    let lastView;
    let lastRegion;
    let failed = false;

    function fail() {
        failed = true;
        report('error');
    }

    window.gm_authFailure = fail;
    window.younglaborGoogleInit = async () => {
        try {
            api = await google.maps.importLibrary('maps');
            updateMap();
        } catch {
            fail();
        }
    };

    window.addEventListener('message', event => {
        if (event.source !== window.parent || event.origin !== origin) return;
        const message = event.data;
        const camera = message?.camera ?? null;
        if (message?.channel !== channel || message.type !== 'update'
            || (message.region !== '' && !Object.hasOwn(areas, message.region))
            || !Array.isArray(message.ids) || message.ids.length > pinCount
            || !message.ids.every(id => typeof id === 'string' && pins[id]?.region === message.region)
            || ![null, 'region', 'pin'].includes(camera)
            || (message.selected !== null && !message.ids.includes(message.selected))) return;
        state = { region: message.region, ids: [...new Set(message.ids)], selected: message.selected,
            camera: camera ?? (message.region === state.region ? state.camera : null) };
        if (state.region && !scriptStarted) {
            scriptStarted = true;
            const script = document.createElement('script');
            script.async = true;
            script.src = container.dataset.mapSource;
            script.referrerPolicy = 'strict-origin-when-cross-origin';
            script.onerror = fail;
            document.head.append(script);
        }
        if (api) {
            try { updateMap(); } catch { fail(); }
        }
    });
    report('init');

    function updateMap() {
        if (failed || (!map && !state.region)) return;
        if (!map) {
            const { north, south, east, west } = areas[state.region];
            map = new api.Map(container, {
                center: { lat: (north + south) / 2, lng: (east + west) / 2 }, zoom: 8,
                maxZoom: 17, gestureHandling: 'cooperative', streetViewControl: false,
                mapTypeControl: false, fullscreenControl: false, clickableIcons: false,
            });
            overlay = createPins();
            overlay.setMap(map);
            google.maps.event.addListenerOnce(map, 'tilesloaded', () => report('ready'));
        }
        const view = [state.region, ...state.ids].join('|');
        if (state.camera === 'pin' && state.selected) {
            if (state.region !== lastRegion) map.setZoom(14);
            map.setCenter(pins[state.selected]);
        } else if (state.region && (view !== lastView || state.camera === 'region')) {
            if (state.ids.length === 1) {
                map.setCenter(pins[state.ids[0]]);
                map.setZoom(14);
            } else {
                const bounds = state.ids.length ? new google.maps.LatLngBounds() : areas[state.region];
                for (const id of state.ids) bounds.extend(pins[id]);
                map.fitBounds(bounds, 42);
            }
        } else if (state.selected && state.selected !== overlay.selected) {
            map.panTo(pins[state.selected]);
        }
        lastView = view;
        lastRegion = state.region;
        state.camera = null;
        overlay.selected = state.selected;
        overlay.draw();
    }

    function createPins() {
        const layer = new api.OverlayView();
        const buttons = new Map();
        layer.onAdd = () => {
            layer.element = document.createElement('div');
            layer.getPanes().overlayMouseTarget.append(layer.element);
        };
        layer.onRemove = () => layer.element?.remove();
        layer.draw = () => {
            const projection = layer.getProjection();
            if (!projection || !layer.element) return;
            const points = [];
            for (const id of state.ids) {
                const pin = pins[id];
                const point = projection.fromLatLngToDivPixel(new google.maps.LatLng(pin.lat, pin.lng));
                if (point) points.push({ id, x: point.x, y: point.y });
            }
            const visible = new Set();
            for (const group of window.groupMapPins(points)) {
                const [anchor] = group;
                const ids = group.map(point => point.id);
                const key = ids.join('|');
                visible.add(key);
                let button = buttons.get(key);
                if (!button) {
                    button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'visit-pin';
                    const badge = document.createElement('span');
                    badge.setAttribute('aria-hidden', 'true');
                    badge.textContent = group.length > 1 ? group.length : '•';
                    button.append(badge);
                    button.toggleAttribute('data-group', group.length > 1);
                    button.setAttribute('aria-label', group.length === 1
                        ? pins[anchor.id].name + ' 방문 장소' : '가까운 방문 장소 ' + group.length + '곳');
                    api.OverlayView.preventMapHitsFrom(button);
                    button.addEventListener('click', event => {
                        event.stopPropagation();
                        report('pick', { ids });
                    });
                    buttons.set(key, button);
                    layer.element.append(button);
                }
                button.style.left = anchor.x + 'px';
                button.style.top = anchor.y + 'px';
                button.setAttribute('aria-pressed', String(ids.includes(layer.selected)));
            }
            for (const [key, button] of buttons) {
                if (!visible.has(key)) {
                    button.remove();
                    buttons.delete(key);
                }
            }
        };
        return layer;
    }
})();
