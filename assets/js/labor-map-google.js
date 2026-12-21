(() => {
    'use strict';

    const container = document.getElementById('google-region');
    const { areas, pins, candidates = {} } = JSON.parse(document.getElementById('google-regional-points').textContent);
    const locations = { ...pins, ...candidates };
    const pinCount = Object.keys(locations).length;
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
    let cameraChosen = false;

    const browserLookup = window.createBrowserMapGeocoder?.({ candidates, areas, report, onPoint: (id, point) => {
        const { name, region } = candidates[id];
        if (point) pins[id] = { name, region, ...point };
        else delete pins[id];
        if (api && state.region === region) {
            try { updateMap(true); } catch { fail(); }
        }
        report('accuracy', { id, accuracy: point?.accuracy ?? null });
    } });

    const keepCamera = () => {
        cameraChosen = true;
        if (state.camera === 'pin' && !pins[state.selected]) state.camera = null;
    };
    container.addEventListener('pointerdown', keepCamera, true);
    container.addEventListener('wheel', keepCamera, { capture: true, passive: true });
    container.addEventListener('keydown', event => {
        if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', '+', '-', '=', 'Enter', ' '].includes(event.key)) keepCamera();
    }, true);

    function fail() {
        failed = true;
        browserLookup?.('', []);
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
        if (failed || event.source !== window.parent || event.origin !== origin) return;
        const message = event.data;
        if (message?.channel !== channel) return;
        if (message.type === 'points') {
            if (!browserLookup) applyGoogleCoordinates(message);
            return;
        }
        const camera = message?.camera ?? null;
        if (message.type !== 'update'
            || (message.region !== '' && !Object.hasOwn(areas, message.region))
            || !Array.isArray(message.ids) || message.ids.length > pinCount
            || !message.ids.every(id => typeof id === 'string' && locations[id]?.region === message.region)
            || ![null, 'region', 'pin'].includes(camera)
            || (message.selected !== null && !message.ids.includes(message.selected))) return;
        state = { region: message.region, ids: [...new Set(message.ids)], selected: message.selected,
            camera: camera ?? (message.region === state.region && message.selected === state.selected ? state.camera : null) };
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
        if (!failed && browserLookup) {
            browserLookup(message.geocode === true && map ? state.region : '', state.ids, message.retry === true);
        }
    });
    report('init');

    function applyGoogleCoordinates({ region, points, remove = [] }) {
        const area = areas[region];
        if (!area || !points || typeof points !== 'object' || !Array.isArray(remove)) return;
        for (const id of remove) {
            if (candidates[id]?.region === region) delete pins[id];
        }
        for (const [id, value] of Object.entries(points)) {
            if (!Object.hasOwn(candidates, id) || candidates[id].region !== region || !value) continue;
            const { lat, lng, accuracy } = value;
            if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < area.south || lat > area.north
                || lng < area.west || lng > area.east || !['building', 'complex'].includes(accuracy)) continue;
            pins[id] = { ...candidates[id], lat, lng, accuracy };
        }
        if (api && state.region === region) {
            try { updateMap(true); } catch { fail(); }
        }
    }

    function updateMap(pointsChanged = false) {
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
        const pointIds = state.ids.filter(id => Object.hasOwn(pins, id));
        const selectedPin = pins[state.selected];
        const view = [state.region, ...pointIds].join('|');
        if (state.camera === 'pin' && selectedPin) {
            if (state.region !== lastRegion) map.setZoom(14);
            map.setCenter(selectedPin);
            cameraChosen = true;
        } else if (state.region && (view !== lastView || state.camera === 'region') && (!pointsChanged || !cameraChosen)) {
            cameraChosen = false;
            if (pointIds.length === 1) {
                map.setCenter(pins[pointIds[0]]);
                map.setZoom(14);
            } else {
                const bounds = pointIds.length ? new google.maps.LatLngBounds() : areas[state.region];
                for (const id of pointIds) bounds.extend(pins[id]);
                map.fitBounds(bounds, 42);
            }
        } else if (!pointsChanged && selectedPin && state.selected !== overlay.selected) {
            map.panTo(selectedPin);
            cameraChosen = true;
        }
        lastView = view;
        lastRegion = state.region;
        if (!(state.camera === 'pin' && state.selected && !selectedPin)) state.camera = null;
        overlay.selected = selectedPin ? state.selected : null;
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
                if (!pin) continue;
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
                    const accuracy = pins[anchor.id].accuracy;
                    button.setAttribute('aria-label', group.length === 1
                        ? pins[anchor.id].name + ' 방문 장소'
                            + (accuracy === 'complex' ? ' · Google 주소 단지 위치' : accuracy ? ' · Google 주소 건물 위치' : '')
                        : '가까운 방문 장소 ' + group.length + '곳');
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
