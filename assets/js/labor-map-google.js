(() => {
    'use strict';

    const container = document.getElementById('google-region');
    let tooltip = document.getElementById('google-pin-tooltip');
    if (!tooltip && document.body) {
        tooltip = document.createElement('div');
        tooltip.id = 'google-pin-tooltip';
        tooltip.className = 'map-pin-tooltip';
        tooltip.setAttribute('aria-hidden', 'true');
        tooltip.hidden = true;
        document.body.append(tooltip);
    }
    const { areas, pins, candidates = {}, orgTypes = {}, orgLabels = {}, logos = {} } = JSON.parse(document.getElementById('google-regional-points').textContent);
    const loadedLogos = new Set();
    const failedLogos = new Set();
    const locations = { ...pins, ...candidates };
    const pinCount = Object.keys(locations).length;
    const orgLabel = id => orgLabels[orgTypes[id]];
    const origin = window.location.origin;
    const channel = 'younglabor-regional-map';
    const MAX_GOOGLE_ZOOM = 17;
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
    let cancelPendingZoom = null;
    let focusAfterZoomId = null;
    let tooltipKey = null;
    let escapedKey = null;
    let suppressFocusTooltip = false;
    let lastMousePoint = null;
    let isPointerDown = false;
    let isMapDragging = false;
    const buttonMeta = new WeakMap();

    function rememberMouse(event) {
        if (event?.pointerType !== 'mouse') return;
        if (event.type !== 'pointerdown' && (event.buttons ?? 0) === 0) {
            isPointerDown = false;
            isMapDragging = false;
        }
        if (Number.isFinite(event.clientX) && Number.isFinite(event.clientY)) {
            lastMousePoint = { x: event.clientX, y: event.clientY };
        }
    }

    function hideTooltip() {
        tooltipKey = null;
        if (!tooltip) return;
        tooltip.hidden = true;
        tooltip.removeAttribute('data-placement');
    }

    function dismissByEscape(notifyParent = false) {
        const hadTooltip = Boolean(tooltipKey);
        if (tooltipKey) escapedKey = tooltipKey;
        hideTooltip();
        if (notifyParent && !hadTooltip && overlay?.selected) {
            report('escape');
        }
    }

    function syncTooltipAfterDraw(buttons) {
        if (!tooltip || isPointerDown || isMapDragging) {
            hideTooltip();
            return;
        }
        const active = document.activeElement;
        const activeMeta = active?.classList?.contains('map-place-pin') ? buttonMeta.get(active) : null;
        if (lastMousePoint && typeof document.elementFromPoint === 'function') {
            const hitBtn = document.elementFromPoint(lastMousePoint.x, lastMousePoint.y)?.closest?.('.map-place-pin');
            const meta = hitBtn ? buttonMeta.get(hitBtn) : null;
            if (meta && buttons.get(meta.key) === hitBtn) {
                if (escapedKey === meta.key) hideTooltip();
                else showTooltip(meta.key, meta.ids, hitBtn);
                return;
            }
            if (escapedKey && escapedKey !== activeMeta?.key) escapedKey = null;
        } else if (tooltipKey && typeof document.elementFromPoint !== 'function') {
            const existing = buttons.get(tooltipKey);
            const meta = existing ? buttonMeta.get(existing) : null;
            if (meta && escapedKey !== tooltipKey) {
                showTooltip(meta.key, meta.ids, existing);
                return;
            }
        }
        if (!suppressFocusTooltip && activeMeta && active.matches?.(':focus-visible')
            && buttons.get(activeMeta.key) === active && escapedKey !== activeMeta.key) {
            showTooltip(activeMeta.key, activeMeta.ids, active);
            return;
        }
        hideTooltip();
    }

    function showTooltip(key, ids, button) {
        if (!tooltip || !button) return;
        const names = ids.map(id => window.mapPinOrgName(pins[id]?.name, orgLabel(id))).filter(Boolean);
        const rendered = window.fillMapPinTooltip(tooltip, names);
        if (!rendered.total) {
            hideTooltip();
            return;
        }
        tooltipKey = key;
        tooltip.style.left = '0px';
        tooltip.style.top = '0px';
        tooltip.hidden = false;
        const hostRect = container.getBoundingClientRect?.();
        const btnRect = button.getBoundingClientRect?.();
        if (hostRect && btnRect && hostRect.width > 0 && hostRect.height > 0) {
            const anchor = {
                x: (btnRect.left + btnRect.right) / 2 - hostRect.left,
                y: (btnRect.top + btnRect.bottom) / 2 - hostRect.top,
                offset: ids.length > 1 ? 22 : (button.classList.contains('has-logo') ? 20 : 16),
            };
            const pos = window.positionMapPinTooltip(
                anchor,
                { width: tooltip.offsetWidth || 0, height: tooltip.offsetHeight || 0 },
                { width: hostRect.width, height: hostRect.height }
            );
            tooltip.style.left = pos.left + 'px';
            tooltip.style.top = pos.top + 'px';
            tooltip.dataset.placement = pos.placement;
        }
    }

    const browserLookup = window.createBrowserMapGeocoder?.({ candidates, areas, report, onPoint: (id, point) => {
        const { name, region, office, officeOnly } = candidates[id];
        if (point) pins[id] = { name, region, office, ...(officeOnly ? { officeOnly } : {}), ...point };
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
    container.addEventListener('pointerdown', event => {
        if (event.pointerType === 'mouse') {
            rememberMouse(event);
            isPointerDown = true;
        } else {
            lastMousePoint = null;
        }
        hideTooltip();
        keepCamera();
    }, true);
    container.addEventListener('pointermove', rememberMouse, { capture: true, passive: true });
    container.addEventListener('touchstart', () => {
        lastMousePoint = null;
        hideTooltip();
    }, { capture: true, passive: true });
    const clearPointer = () => {
        isPointerDown = false;
        isMapDragging = false;
        lastMousePoint = null;
        escapedKey = null;
        hideTooltip();
    };
    container.addEventListener('pointerleave', clearPointer);
    document.documentElement?.addEventListener?.('pointerleave', clearPointer);
    window.addEventListener?.('mouseout', event => {
        if (!event.relatedTarget) clearPointer();
    });
    container.addEventListener('wheel', () => {
        hideTooltip();
        cancelPendingZoom?.();
        cancelPendingZoom = null;
        keepCamera();
    }, { capture: true, passive: true });
    container.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            dismissByEscape(true);
            return;
        }
        if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', '+', '-', '=', 'Enter', ' '].includes(event.key)) {
            hideTooltip();
            keepCamera();
        }
    }, true);
    window.addEventListener?.('pointerup', event => {
        if (event?.pointerType === 'mouse') {
            isPointerDown = false;
            isMapDragging = false;
        }
    }, true);
    window.addEventListener?.('pointercancel', () => {
        isPointerDown = false;
        isMapDragging = false;
    }, true);
    document.addEventListener?.('keydown', event => {
        if (event.key === 'Escape') dismissByEscape(true);
    });
    window.addEventListener?.('blur', clearPointer);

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
        if (message.type === 'hide-tooltip') {
            dismissByEscape();
            return;
        }
        if (message.type === 'leave-map') {
            clearPointer();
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
                maxZoom: MAX_GOOGLE_ZOOM, gestureHandling: 'cooperative', streetViewControl: false,
                mapTypeControl: false, fullscreenControl: false, clickableIcons: false,
            });
            overlay = createPins();
            overlay.setMap(map);
            google.maps.event.addListenerOnce(map, 'tilesloaded', () => report('ready'));
            google.maps.event.addListener?.(map, 'idle', () => {
                isMapDragging = false;
                overlay?.draw();
            });
            google.maps.event.addListener?.(map, 'dragstart', () => {
                isMapDragging = true;
                hideTooltip();
            });
            google.maps.event.addListener?.(map, 'zoom_changed', () => hideTooltip());
            google.maps.event.addListener?.(map, 'center_changed', () => hideTooltip());
        }
        const pointIds = state.ids.filter(id => Object.hasOwn(pins, id));
        const selectedPin = pins[state.selected];
        const view = [state.region, ...pointIds].join('|');
        if (state.camera === 'pin' && selectedPin) {
            cancelPendingZoom?.();
            cancelPendingZoom = null;
            focusAfterZoomId = null;
            if (state.region !== lastRegion) map.setZoom(14);
            map.setCenter(selectedPin);
            cameraChosen = true;
        } else if (state.region && (view !== lastView || state.camera === 'region') && (!pointsChanged || !cameraChosen)) {
            cancelPendingZoom?.();
            cancelPendingZoom = null;
            focusAfterZoomId = null;
            cameraChosen = false;
            const sameSpot = pointIds.length && pointIds.every(id => pins[id].lat === pins[pointIds[0]].lat && pins[id].lng === pins[pointIds[0]].lng);
            if (sameSpot) {
                map.setCenter(pins[pointIds[0]]);
                map.setZoom(14);
            } else {
                const bounds = pointIds.length ? new google.maps.LatLngBounds() : areas[state.region];
                for (const id of pointIds) bounds.extend(pins[id]);
                map.fitBounds(bounds, 42);
            }
        } else if (!pointsChanged && selectedPin && state.selected !== overlay.selected) {
            cancelPendingZoom?.();
            cancelPendingZoom = null;
            map.panTo(selectedPin);
            cameraChosen = true;
        }
        lastView = view;
        lastRegion = state.region;
        if (!(state.camera === 'pin' && state.selected && !selectedPin)) state.camera = null;
        overlay.selected = selectedPin ? state.selected : null;
        overlay.draw();
    }

    function activateGroup(ids, sourceButton) {
        hideTooltip();
        if (!ids.length) return;
        if (ids.length === 1) {
            report('pick', { ids });
            return;
        }
        const groupPins = ids.map(id => pins[id]).filter(Boolean);
        const currentZoom = map?.getZoom?.();
        const plan = window.planGoogleClusterZoom(groupPins, currentZoom, MAX_GOOGLE_ZOOM);
        if (plan.action !== 'zoom') {
            report('pick', { ids });
            return;
        }
        cancelPendingZoom?.();
        cancelPendingZoom = null;
        cameraChosen = true;
        focusAfterZoomId = document.activeElement === sourceButton ? ids[0] : null;
        report('zoom', { ids });
        const bounds = new google.maps.LatLngBounds();
        for (const pin of groupPins) bounds.extend(pin);
        let settled = false;
        let timer;
        let idleListener;
        const cleanup = () => {
            settled = true;
            clearTimeout(timer);
            if (idleListener) google.maps.event?.removeListener?.(idleListener);
            idleListener = null;
        };
        const enforceMinZoom = () => {
            if (settled) return;
            cleanup();
            cancelPendingZoom = null;
            const nextZoom = map.getZoom?.();
            if (plan.minZoom !== null && Number.isFinite(nextZoom) && nextZoom < plan.minZoom) {
                map.setCenter(plan.center);
                map.setZoom(plan.minZoom);
            }
            overlay?.draw();
        };
        cancelPendingZoom = cleanup;
        idleListener = google.maps.event?.addListenerOnce?.(map, 'idle', enforceMinZoom);
        map.fitBounds(bounds, 56);
        const immediateZoom = map.getZoom?.();
        if (plan.minZoom !== null && Number.isFinite(immediateZoom) && immediateZoom >= plan.minZoom) {
            cleanup();
            cancelPendingZoom = null;
            overlay?.draw();
        } else if (!idleListener) {
            enforceMinZoom();
        } else {
            timer = setTimeout(enforceMinZoom, 300);
        }
    }

    function ringGradient(types) {
        return 'conic-gradient(' + window.planMapPinOrgRing(types).map(({ type, start, length }) =>
            'var(--org-' + type + ') ' + start + '% ' + (start + length - 2) + '%, #fff ' + (start + length - 2) + '% ' + (start + length) + '%'
        ).join(', ') + ')';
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
            const currentZoom = map?.getZoom?.();
            const visible = new Set();
            for (const group of window.groupMapPins(points)) {
                const [anchor] = group;
                const ids = group.map(point => point.id);
                const key = ids.join('|');
                visible.add(key);
                const zoomPlan = group.length > 1
                    ? window.planGoogleClusterZoom(ids.map(id => pins[id]).filter(Boolean), currentZoom, MAX_GOOGLE_ZOOM)
                    : null;
                const { kind, label } = window.describeMapPinGroup(
                    ids.map(id => ({ ...pins[id], google: Object.hasOwn(candidates, id), orgLabel: orgLabel(id) })),
                    zoomPlan ? { canZoom: zoomPlan.action === 'zoom', sameLocation: !zoomPlan.distinct } : undefined
                );
                let button = buttons.get(key);
                if (!button) {
                    button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'map-place-pin ' + kind + '-pin';
                    const badge = document.createElement('span');
                    badge.setAttribute('aria-hidden', 'true');
                    badge.textContent = group.length > 1 ? group.length : '•';
                    button.append(badge);
                    const types = ids.map(id => orgTypes[id]);
                    button.dataset.orgType = window.mapPinOrgType(types);
                    if (button.dataset.orgType === 'mixed') badge.style.setProperty('--org-mix', ringGradient(types));
                    button.toggleAttribute('data-group', group.length > 1);
                    if (group.length === 1) {
                        const logoUrl = logos[ids[0]];
                        if (logoUrl && !failedLogos.has(logoUrl)) {
                            const img = document.createElement('img');
                            img.alt = '';
                            img.decoding = 'async';
                            img.setAttribute('aria-hidden', 'true');
                            const applyLogo = () => {
                                if (failedLogos.has(logoUrl)) return;
                                loadedLogos.add(logoUrl);
                                button.classList.add('has-logo');
                                if (badge.children[0] !== img) badge.replaceChildren(img);
                            };
                            img.addEventListener('load', applyLogo);
                            img.addEventListener('error', () => {
                                failedLogos.add(logoUrl);
                                loadedLogos.delete(logoUrl);
                                button.classList.remove('has-logo');
                                badge.textContent = '•';
                            });
                            img.src = logoUrl;
                            if (loadedLogos.has(logoUrl) || (img.complete && img.naturalWidth > 0)) applyLogo();
                        }
                    }
                    api.OverlayView.preventMapHitsFrom(button);
                    button.addEventListener('click', event => {
                        event.stopPropagation();
                        activateGroup(ids, button);
                    });
                    button.addEventListener('pointerenter', event => {
                        rememberMouse(event);
                        if (event.pointerType !== 'mouse' || (event.buttons ?? 0) !== 0 || isPointerDown || isMapDragging) return;
                        if (escapedKey && escapedKey !== key) escapedKey = null;
                        if (escapedKey === key) return;
                        showTooltip(key, ids, button);
                    });
                    button.addEventListener('pointermove', event => {
                        rememberMouse(event);
                        if (event.pointerType !== 'mouse' || (event.buttons ?? 0) !== 0 || isPointerDown || isMapDragging) return;
                        if (escapedKey === key) return;
                        if (tooltipKey !== key) showTooltip(key, ids, button);
                    });
                    button.addEventListener('pointerleave', () => {
                        if (escapedKey === key) escapedKey = null;
                        if (tooltipKey === key) hideTooltip();
                    });
                    button.addEventListener('pointerdown', event => {
                        if (event.pointerType === 'mouse') {
                            rememberMouse(event);
                            isPointerDown = true;
                        } else {
                            lastMousePoint = null;
                        }
                        hideTooltip();
                    });
                    button.addEventListener('focus', () => {
                        if (suppressFocusTooltip || !button.matches?.(':focus-visible')) return;
                        if (escapedKey && escapedKey !== key) escapedKey = null;
                        if (escapedKey === key) return;
                        showTooltip(key, ids, button);
                    });
                    button.addEventListener('blur', () => {
                        if (escapedKey === key) escapedKey = null;
                        if (tooltipKey === key) hideTooltip();
                    });
                    buttonMeta.set(button, { key, ids });
                    buttons.set(key, button);
                    layer.element.append(button);
                }
                button.setAttribute('aria-label', label);
                button.style.left = anchor.x + 'px';
                button.style.top = anchor.y + 'px';
                const isSelected = ids.includes(layer.selected);
                button.setAttribute('aria-pressed', String(isSelected));
                button.classList.toggle('is-selected', isSelected);
                if (isSelected && layer.element.children?.[layer.element.children.length - 1] !== button) {
                    const hadFocus = document.activeElement === button;
                    if (hadFocus) suppressFocusTooltip = true;
                    try {
                        layer.element.append(button);
                        if (hadFocus) button.focus({ preventScroll: true });
                    } finally {
                        if (hadFocus) suppressFocusTooltip = false;
                    }
                }
            }
            let removedFocused = false;
            for (const [key, button] of buttons) {
                if (!visible.has(key)) {
                    if (document.activeElement === button) removedFocused = true;
                    button.remove();
                    buttons.delete(key);
                }
            }
            let restoredFocus = false;
            if (focusAfterZoomId && (removedFocused || document.activeElement === document.body)) {
                const target = buttons.get(focusAfterZoomId)
                    ?? Array.from(buttons.entries()).find(([key]) => key.split('|').includes(focusAfterZoomId))?.[1];
                restoredFocus = Boolean(target);
                suppressFocusTooltip = true;
                try { target?.focus({ preventScroll: true }); }
                finally { focusAfterZoomId = null; }
            }
            try {
                syncTooltipAfterDraw(buttons);
            } finally {
                if (restoredFocus) suppressFocusTooltip = false;
            }
        };
        return layer;
    }
})();
