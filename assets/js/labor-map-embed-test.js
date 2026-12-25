(() => {
    'use strict';

    const PROD_ORIGIN = 'https://younglabor.kr';
    const ALLOWED_QUERY_KEYS = new Set(['region', 'sigungu', 'topic', 'org', 'view', 'visit']);
    const DEFAULT_TITLE = '내 곁의 노동인권 지도';
    const DEFAULT_LINK_TEXT = '내 곁의 노동인권 지도 · 청쎈 ↗';
    const MIN_HEIGHT = 120;
    const MAX_HEIGHT = 2400;
    const DEFAULT_HEIGHT = 720;

    function normalizePath(pathname) {
        return pathname.replace(/\/+$/, '') || '/';
    }

    function normalizeHeight(value) {
        const parsed = Number.parseInt(String(value ?? ''), 10);
        if (!Number.isInteger(parsed)) return DEFAULT_HEIGHT;
        return Math.max(MIN_HEIGHT, Math.min(MAX_HEIGHT, parsed));
    }

    function sanitizeText(value, fallback) {
        const clean = String(value ?? '').replace(/[\u0000-\u001f\u007f]+/g, ' ').trim();
        return clean ? clean.slice(0, 120) : fallback;
    }

    function quoteAttr(value) {
        return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    }

    function buildAllowedOrigins(config) {
        const entries = [];
        const add = (urlString, expectedSuffix) => {
            if (!urlString) return;
            try {
                const parsed = new URL(urlString);
                if (!['http:', 'https:'].includes(parsed.protocol) || parsed.username || parsed.password) return;
                const cleanPath = normalizePath(parsed.pathname);
                if (!cleanPath.endsWith(expectedSuffix)) return;
                const basePath = cleanPath.slice(0, -expectedSuffix.length);
                if (!entries.some(item => item.origin === parsed.origin && item.basePath === basePath)) {
                    entries.push({ origin: parsed.origin, basePath, protocol: parsed.protocol });
                }
            } catch {
                // Ignore invalid configured URL.
            }
        };
        add(config.localEmbedUrl, '/map/embed');
        add(config.currentOrigin ? config.currentOrigin + (config.currentBasePath || '') + '/map/embed' : '', '/map/embed');
        add(config.prodEmbedUrl || (PROD_ORIGIN + '/map/embed'), '/map/embed');
        return entries;
    }

    function validateAllowedUrl(rawUrl, kind, config) {
        if (typeof rawUrl !== 'string' || !rawUrl.trim()) return null;
        let parsed;
        try {
            parsed = new URL(rawUrl.trim());
        } catch {
            return null;
        }
        if (parsed.username || parsed.password) return null;
        const suffix = kind === 'embed'
            ? '/map/embed'
            : kind === 'widget'
                ? '/assets/js/labor-map-widget.js'
                : '/map';
        const cleanPath = normalizePath(parsed.pathname);
        const allowed = buildAllowedOrigins(config).find(item => {
            if (parsed.origin !== item.origin) return false;
            if (parsed.origin === PROD_ORIGIN && parsed.protocol !== 'https:') return false;
            return cleanPath === item.basePath + suffix;
        });
        if (!allowed) return null;

        const safeUrl = new URL(parsed.origin + cleanPath);
        const droppedParams = [];
        if (kind === 'widget') {
            const version = parsed.searchParams.get('v');
            if (version && /^[A-Za-z0-9._-]{1,32}$/.test(version)) {
                safeUrl.searchParams.set('v', version);
            }
        } else {
            for (const [key, value] of parsed.searchParams.entries()) {
                if (ALLOWED_QUERY_KEYS.has(key) && value !== '') {
                    safeUrl.searchParams.set(key, value);
                } else if (key !== '') {
                    droppedParams.push(key);
                }
            }
        }
        return { href: safeUrl.href, origin: safeUrl.origin, pathname: cleanPath, droppedParams };
    }

    function buildEmbedUrl(baseUrl, options) {
        const url = new URL(baseUrl);
        url.search = '';
        url.hash = '';
        if (options.region) url.searchParams.set('region', options.region);
        if (options.sigungu) url.searchParams.set('sigungu', options.sigungu);
        if (options.topic) url.searchParams.set('topic', options.topic);
        if (options.org) url.searchParams.set('org', options.org);
        if (options.visit === 'confirmed') url.searchParams.set('visit', 'confirmed');
        url.searchParams.set('view', options.view === 'list' ? 'list' : 'map');
        return url.href;
    }

    function buildEmbedSnippet(options, urls) {
        const src = buildEmbedUrl(urls.embedUrl, options);
        const style = 'display:block;width:100%;border:0';
        const iframe = '<iframe src="' + quoteAttr(src) + '" title="' + DEFAULT_TITLE + '" width="100%" height="720" loading="lazy" style="' + style + '"></iframe>';
        if (options.format === 'widget') {
            return iframe + '\n<script src="' + quoteAttr(urls.widgetUrl) + '" async></script>';
        }
        return iframe;
    }

    function validateParsedNodes(nodes, config) {
        const warnings = [];
        const list = Array.isArray(nodes) ? nodes : [];
        let iframeEntry = null;
        let iframeIndex = -1;
        let scriptEntry = null;
        let scriptIndex = -1;
        let linkEntry = null;
        let ignoredCount = 0;
        let blockedScripts = 0;
        let blockedEvents = 0;

        for (let index = 0; index < list.length; index++) {
            const node = list[index];
            const tag = String(node.tag || '').toLowerCase();
            const attrs = node.attrs || {};
            for (const attrName of Object.keys(attrs)) {
                if (/^on/i.test(attrName)) blockedEvents++;
            }

            if (tag === 'iframe') {
                const checked = validateAllowedUrl(attrs.src, 'embed', config);
                if (!checked) {
                    ignoredCount++;
                    continue;
                }
                if (iframeEntry) {
                    ignoredCount++;
                    continue;
                }
                if (checked.droppedParams.length > 0) {
                    warnings.push('허용되지 않은 쿼리 매개변수(' + checked.droppedParams.join(', ') + ')를 제외했어요.');
                }
                iframeEntry = {
                    src: checked.href,
                    origin: checked.origin,
                    title: sanitizeText(attrs.title, DEFAULT_TITLE),
                    height: normalizeHeight(attrs.height),
                    loading: attrs.loading === 'eager' ? 'eager' : 'lazy',
                };
                iframeIndex = index;
                continue;
            }

            if (tag === 'script') {
                const inlineBody = String(node.text || '').trim();
                const checked = !inlineBody ? validateAllowedUrl(attrs.src, 'widget', config) : null;
                if (!checked) {
                    blockedScripts++;
                    continue;
                }
                if (!scriptEntry) {
                    scriptEntry = { src: checked.href, origin: checked.origin };
                    scriptIndex = index;
                } else {
                    ignoredCount++;
                }
                continue;
            }

            if (tag === 'a') {
                const checked = validateAllowedUrl(attrs.href, 'map', config);
                if (!checked) {
                    ignoredCount++;
                    continue;
                }
                if (!linkEntry) {
                    if (checked.droppedParams.length > 0) {
                        warnings.push('허용되지 않은 링크 매개변수(' + checked.droppedParams.join(', ') + ')를 제외했어요.');
                    }
                    linkEntry = {
                        href: checked.href,
                        origin: checked.origin,
                        text: sanitizeText(node.text, DEFAULT_LINK_TEXT),
                    };
                } else {
                    ignoredCount++;
                }
                continue;
            }

            ignoredCount++;
        }

        if (blockedScripts > 0) {
            warnings.push('허용되지 않은 인라인·외부 스크립트를 차단했어요.');
        }
        if (blockedEvents > 0) {
            warnings.push('요소의 이벤트 속성(on*)을 제거했어요.');
        }

        if (iframeEntry) {
            let mode = 'iframe';
            let widget = null;
            if (scriptEntry) {
                if (scriptEntry.origin !== iframeEntry.origin) {
                    warnings.push('iframe과 widget 스크립트의 출처(도메인)가 달라 자동 높이 조절을 건너뛰고 iframe만 적용했어요.');
                } else {
                    if (scriptIndex !== iframeIndex + 1) {
                        warnings.push('iframe과 script 사이에 다른 태그가 끼어 있어 자동 높이 조절이 실제 사이트에서 동작하지 않을 수 있어요. 두 줄을 이어서 붙여 넣으세요.');
                    }
                    mode = 'widget';
                    widget = scriptEntry;
                }
            }
            if (ignoredCount > 0) {
                warnings.push('노동인권 지도 외의 태그 ' + ignoredCount + '개는 무시했어요.');
            }
            return { ok: true, mode, iframe: iframeEntry, widget, warnings };
        }

        if (linkEntry) {
            if (ignoredCount > 0) {
                warnings.push('노동인권 지도 외의 태그 ' + ignoredCount + '개는 무시했어요.');
            }
            return { ok: true, mode: 'link', link: linkEntry, warnings };
        }

        return {
            ok: false,
            error: '허용된 노동인권 지도 삽입 코드가 아닙니다. 현재 서버 또는 https://younglabor.kr의 /map/embed, labor-map-widget.js, /map 링크 코드만 시험할 수 있어요.',
            warnings,
        };
    }

    function parseSnippetWithDomParser(snippet, config, DomParserCtor) {
        const raw = String(snippet ?? '').trim();
        if (!raw) {
            return { ok: false, error: '붙여넣을 HTML 코드를 먼저 입력하세요.', warnings: [] };
        }
        const parser = new DomParserCtor();
        const doc = parser.parseFromString(raw, 'text/html');
        const nodes = [];
        const collect = root => {
            if (!root) return;
            for (const el of Array.from(root.children)) {
                const attrs = {};
                for (const attr of Array.from(el.attributes)) {
                    attrs[attr.name.toLowerCase()] = attr.value;
                }
                nodes.push({
                    tag: el.tagName.toLowerCase(),
                    attrs,
                    text: el.textContent || '',
                });
                if (el.children.length > 0) collect(el);
            }
        };
        collect(doc.head);
        collect(doc.body);
        return validateParsedNodes(nodes, config);
    }

    if (typeof module === 'object' && module.exports) {
        module.exports = {
            normalizeHeight,
            validateAllowedUrl,
            buildEmbedUrl,
            buildEmbedSnippet,
            validateParsedNodes,
            parseSnippetWithDomParser,
        };
        return;
    }

    const root = document.querySelector('[data-embed-test]');
    if (!root) return;

    const find = selector => root.querySelector(selector);
    const all = selector => Array.from(root.querySelectorAll(selector));

    const regionSelect = find('[data-test-region]');
    const topicSelect = find('[data-test-topic]');
    const orgSelect = find('[data-test-org]');
    const viewSelect = find('[data-test-view]');
    const visitCheckbox = find('[data-test-visit]');
    const presetButtons = all('[data-test-preset]');
    const formatButtons = all('[data-test-format]');
    const originButtons = all('[data-test-origin]');
    const widthButtons = all('[data-test-width]');

    const telemetryMode = find('[data-telemetry-mode]');
    const telemetryWidth = find('[data-telemetry-width]');
    const telemetryHeight = find('[data-telemetry-height]');
    const telemetryUrl = find('[data-telemetry-url]');
    const stageBadge = find('[data-stage-badge]');

    const snippetInput = find('[data-snippet-input]');
    const snippetStatus = find('[data-snippet-status]');
    const mockContainer = find('[data-mock-container]');
    const mount = find('[data-embed-mount]');

    const currentLocalEmbed = new URL(root.dataset.localEmbedUrl, window.location.href).href;
    const config = {
        localEmbedUrl: currentLocalEmbed,
        localMapUrl: new URL(root.dataset.localMapUrl, window.location.href).href,
        localWidgetUrl: new URL(root.dataset.localWidgetUrl, window.location.href).href,
        prodEmbedUrl: root.dataset.prodEmbedUrl,
        prodMapUrl: root.dataset.prodMapUrl,
        prodWidgetUrl: root.dataset.prodWidgetUrl,
        currentOrigin: window.location.origin,
        currentBasePath: window.location.pathname.replace(/\/map\/embed-test\/?$/, ''),
    };

    const PRESETS = {
        default: { region: '', topic: '', org: '', view: 'map', visit: '' },
        seoul: { region: '11', topic: '', org: '', view: 'map', visit: '' },
        gyeonggi: { region: '41', topic: '', org: '', view: 'map', visit: '' },
        wages: { region: '', topic: 'wages', org: '', view: 'map', visit: '' },
        injury: { region: '', topic: 'injury', org: '', view: 'map', visit: '' },
        visit: { region: '', topic: '', org: '', view: 'map', visit: 'confirmed' },
        'seoul-list': { region: '11', topic: 'wages', org: '', view: 'list', visit: '' },
    };

    const WIDTH_LABELS = {
        '360px': '모바일 360px',
        '390px': '모바일 390px',
        '768px': '태블릿 768px',
        '960px': '데스크톱 본문 960px',
        '100%': '전체 폭',
    };

    const state = {
        region: '',
        topic: '',
        org: '',
        view: 'map',
        visit: '',
        format: 'widget',
        origin: 'local',
        width: '960px',
        custom: false,
    };

    let activeFrame = mount.querySelector('iframe');
    let activeFrameOrigin = activeFrame ? new URL(activeFrame.src, window.location.href).origin : new URL(config.localEmbedUrl).origin;
    let activeMode = 'widget';
    let lastAutoHeight = null;

    function currentOriginUrls() {
        if (state.origin === 'prod') {
            return {
                embedUrl: config.prodEmbedUrl,
                mapUrl: config.prodMapUrl,
                widgetUrl: config.prodWidgetUrl,
            };
        }
        return {
            embedUrl: config.localEmbedUrl,
            mapUrl: config.localMapUrl,
            widgetUrl: config.localWidgetUrl,
        };
    }

    function setStatus(text, tone = '') {
        snippetStatus.textContent = text;
        if (tone) snippetStatus.dataset.tone = tone;
        else delete snippetStatus.dataset.tone;
    }

    function formatPx(value) {
        return new Intl.NumberFormat('ko-KR').format(value) + 'px';
    }

    function updateWidthTelemetry() {
        const label = WIDTH_LABELS[state.width] || state.width;
        const measured = Math.round(mockContainer.getBoundingClientRect().width);
        const detail = measured > 0 ? label + ' (실측 ' + formatPx(measured) + ')' : label;
        telemetryWidth.textContent = detail;
        stageBadge.textContent = '가상 외부 사이트 · ' + detail;
    }

    function updateHeightTelemetry(mode, heightPx, isAuto) {
        if (mode === 'link') {
            telemetryHeight.textContent = '링크 버튼 모드 (iframe 없음)';
            telemetryHeight.dataset.heightState = 'link';
            delete telemetryHeight.dataset.heightPx;
            return;
        }
        if (mode === 'iframe') {
            telemetryHeight.textContent = formatPx(heightPx) + ' · 고정 높이 (iframe)';
            telemetryHeight.dataset.heightState = 'fixed';
            telemetryHeight.dataset.heightPx = String(heightPx);
            return;
        }
        if (isAuto && Number.isInteger(heightPx)) {
            telemetryHeight.textContent = formatPx(heightPx) + ' · postMessage 자동 조절';
            telemetryHeight.dataset.heightState = 'auto';
            telemetryHeight.dataset.heightPx = String(heightPx);
            return;
        }
        telemetryHeight.textContent = '자동 조절 대기 중 (기본 ' + formatPx(heightPx) + ')';
        telemetryHeight.dataset.heightState = 'waiting';
        telemetryHeight.dataset.heightPx = String(heightPx);
    }

    function syncControlButtons() {
        for (const button of formatButtons) {
            button.setAttribute('aria-pressed', String(!state.custom && button.dataset.testFormat === state.format));
        }
        for (const button of originButtons) {
            button.setAttribute('aria-pressed', String(!state.custom && button.dataset.testOrigin === state.origin));
        }
        for (const button of widthButtons) {
            button.setAttribute('aria-pressed', String(button.dataset.testWidth === state.width));
        }
        for (const button of presetButtons) {
            const preset = PRESETS[button.dataset.testPreset];
            const matchesPreset = !state.custom && Boolean(preset)
                && preset.region === state.region
                && preset.topic === state.topic
                && preset.org === state.org
                && preset.view === state.view
                && preset.visit === state.visit;
            button.setAttribute('aria-pressed', String(matchesPreset));
        }
        regionSelect.value = state.region;
        topicSelect.value = state.topic;
        if (orgSelect) orgSelect.value = state.org;
        viewSelect.value = state.view;
        visitCheckbox.checked = state.visit === 'confirmed';
    }

    function mountParsed(result) {
        lastAutoHeight = null;
        activeFrame = null;
        activeFrameOrigin = '';
        activeMode = result.mode;

        if (result.mode === 'link') {
            const wrap = document.createElement('div');
            wrap.className = 'mock-embed-link-wrap';
            const anchor = document.createElement('a');
            anchor.href = result.link.href;
            anchor.target = '_blank';
            anchor.rel = 'noopener noreferrer';
            anchor.className = 'mock-embed-link-button';
            anchor.textContent = result.link.text;
            wrap.append(anchor);
            mount.replaceChildren(wrap);
            telemetryMode.textContent = '전체 지도 링크 버튼';
            telemetryUrl.textContent = result.link.href;
            updateHeightTelemetry('link', 0, false);
            return;
        }

        const frame = document.createElement('iframe');
        frame.src = result.iframe.src;
        frame.title = result.iframe.title;
        frame.width = '100%';
        frame.height = String(result.iframe.height);
        frame.loading = result.iframe.loading;
        frame.style.display = 'block';
        frame.style.width = '100%';
        frame.style.border = '0';

        activeFrame = frame;
        activeFrameOrigin = result.iframe.origin;

        if (result.mode === 'widget' && result.widget) {
            const script = document.createElement('script');
            script.src = result.widget.src;
            script.async = true;
            mount.replaceChildren(frame, script);
            telemetryMode.textContent = '높이 자동 조절 위젯 (<script>)';
            telemetryUrl.textContent = result.iframe.src;
            updateHeightTelemetry('widget', result.iframe.height, false);
        } else {
            mount.replaceChildren(frame);
            telemetryMode.textContent = '반응형 iframe (고정 높이)';
            telemetryUrl.textContent = result.iframe.src;
            updateHeightTelemetry('iframe', result.iframe.height, false);
        }
    }

    function applyStateMount() {
        state.custom = false;
        const urls = currentOriginUrls();
        const src = buildEmbedUrl(urls.embedUrl, state);
        const frameOrigin = new URL(src).origin;
        mountParsed({
            mode: state.format,
            iframe: {
                src,
                origin: frameOrigin,
                title: DEFAULT_TITLE,
                height: DEFAULT_HEIGHT,
                loading: 'lazy',
            },
            widget: state.format === 'widget'
                ? { src: urls.widgetUrl, origin: new URL(urls.widgetUrl).origin }
                : null,
        });
        syncControlButtons();
        setStatus('');
    }

    function setMockWidth(width) {
        state.width = width;
        mockContainer.style.setProperty('--mock-width', width);
        syncControlButtons();
        updateWidthTelemetry();
        if (activeMode === 'widget' && activeFrame && activeFrameOrigin) {
            activeFrame.contentWindow?.postMessage('younglabor:map-height-request', activeFrameOrigin);
        }
    }

    window.addEventListener('message', event => {
        if (activeMode !== 'widget' || !activeFrame || event.source !== activeFrame.contentWindow) return;
        if (event.origin !== activeFrameOrigin) return;
        const data = event.data;
        if (!data || typeof data !== 'object' || data.type !== 'younglabor:map-height'
            || Object.keys(data).length !== 2 || !Number.isInteger(data.height)
            || data.height < MIN_HEIGHT || data.height > MAX_HEIGHT) return;
        lastAutoHeight = data.height;
        updateHeightTelemetry('widget', data.height, true);
    });

    for (const button of presetButtons) {
        button.addEventListener('click', () => {
            const preset = PRESETS[button.dataset.testPreset];
            if (!preset) return;
            state.region = preset.region;
            state.topic = preset.topic;
            state.org = preset.org || '';
            state.view = preset.view;
            state.visit = preset.visit;
            applyStateMount();
        });
    }

    regionSelect.addEventListener('change', () => {
        state.region = regionSelect.value;
        applyStateMount();
    });
    topicSelect.addEventListener('change', () => {
        state.topic = topicSelect.value;
        applyStateMount();
    });
    orgSelect?.addEventListener('change', () => {
        state.org = orgSelect.value;
        applyStateMount();
    });
    viewSelect.addEventListener('change', () => {
        state.view = viewSelect.value;
        applyStateMount();
    });
    visitCheckbox.addEventListener('change', () => {
        state.visit = visitCheckbox.checked ? 'confirmed' : '';
        applyStateMount();
    });

    for (const button of formatButtons) {
        button.addEventListener('click', () => {
            state.format = button.dataset.testFormat === 'iframe' ? 'iframe' : 'widget';
            applyStateMount();
        });
    }

    for (const button of originButtons) {
        button.addEventListener('click', () => {
            state.origin = button.dataset.testOrigin === 'prod' ? 'prod' : 'local';
            applyStateMount();
        });
    }

    for (const button of widthButtons) {
        button.addEventListener('click', () => {
            setMockWidth(button.dataset.testWidth || '960px');
        });
    }

    find('[data-snippet-load-current]').addEventListener('click', () => {
        snippetInput.value = buildEmbedSnippet(state, currentOriginUrls());
        snippetInput.focus();
        setStatus('현재 설정에 맞는 삽입 코드를 입력 칸에 채웠어요.', 'ok');
    });

    find('[data-snippet-apply]').addEventListener('click', () => {
        const parsed = parseSnippetWithDomParser(snippetInput.value, config, DOMParser);
        if (!parsed.ok) {
            setStatus(parsed.error, 'error');
            return;
        }
        state.custom = true;
        mountParsed(parsed);
        syncControlButtons();
        const modeLabel = parsed.mode === 'widget'
            ? '높이 자동 조절 위젯'
            : parsed.mode === 'iframe'
                ? '반응형 iframe'
                : '전체 지도 링크 버튼';
        if (parsed.warnings.length > 0) {
            setStatus('붙여넣은 ' + modeLabel + ' 코드를 적용했어요. 참고: ' + parsed.warnings.join(' '), 'warn');
        } else {
            setStatus('붙여넣은 ' + modeLabel + ' 코드를 안전하게 적용했어요.', 'ok');
        }
    });

    find('[data-snippet-reset]').addEventListener('click', () => {
        snippetInput.value = '';
        state.region = '';
        state.topic = '';
        state.org = '';
        state.view = 'map';
        state.visit = '';
        state.format = 'widget';
        state.origin = 'local';
        applyStateMount();
        setStatus('기본 전국 높이 자동 조절 위젯으로 되돌렸어요.', 'ok');
    });

    if ('ResizeObserver' in window) {
        new ResizeObserver(updateWidthTelemetry).observe(mockContainer);
    } else {
        window.addEventListener('resize', updateWidthTelemetry);
    }

    // 초기 서버 렌더된 위젯이 이미 높이를 바꿨을 수 있으므로 상태를 동기화하고 한 번 더 높이를 확인한다.
    if (activeFrame) {
        const initialInlineHeight = Number.parseInt(activeFrame.style.height, 10);
        if (Number.isInteger(initialInlineHeight) && initialInlineHeight >= MIN_HEIGHT && initialInlineHeight <= MAX_HEIGHT) {
            lastAutoHeight = initialInlineHeight;
            updateHeightTelemetry('widget', initialInlineHeight, true);
        } else {
            const requestInitialHeight = () => {
                if (activeMode === 'widget' && activeFrame && lastAutoHeight === null) {
                    activeFrame.contentWindow?.postMessage('younglabor:map-height-request', activeFrameOrigin);
                }
            };
            activeFrame.addEventListener('load', requestInitialHeight, { once: true });
            requestInitialHeight();
        }
    }

    syncControlButtons();
    updateWidthTelemetry();
    root.setAttribute('data-enhanced', '');
})();
