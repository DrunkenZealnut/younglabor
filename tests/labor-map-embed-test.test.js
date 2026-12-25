const assert = require('node:assert/strict');
const { test } = require('node:test');
const {
    normalizeHeight,
    validateAllowedUrl,
    buildEmbedUrl,
    buildEmbedSnippet,
    validateParsedNodes,
} = require('../assets/js/labor-map-embed-test.js');

const config = {
    localEmbedUrl: 'http://127.0.0.1:18764/younglabor/map/embed',
    prodEmbedUrl: 'https://younglabor.kr/map/embed',
    currentOrigin: 'http://127.0.0.1:18764',
    currentBasePath: '/younglabor',
};

test('허용된 노동인권 지도 URL만 통과시키고 알 수 없는 매개변수는 제거한다', () => {
    const prod = validateAllowedUrl('https://younglabor.kr/map/embed?region=11&topic=wages&org=center&visit=confirmed&view=map&evil=1', 'embed', config);
    assert.equal(prod.href, 'https://younglabor.kr/map/embed?region=11&topic=wages&org=center&visit=confirmed&view=map');
    assert.deepEqual(prod.droppedParams, ['evil']);

    const local = validateAllowedUrl('http://127.0.0.1:18764/younglabor/assets/js/labor-map-widget.js?v=12345&foo=bar', 'widget', config);
    assert.equal(local.href, 'http://127.0.0.1:18764/younglabor/assets/js/labor-map-widget.js?v=12345');

    const credUrl = new URL('https://younglabor.kr/map/embed');
    credUrl.username = 'u';
    for (const bad of [
        'http://younglabor.kr/map/embed',
        'https://evil.example/map/embed',
        'javascript:alert(1)',
        credUrl.href,
        'https://younglabor.kr/map/embed/extra',
        'https://younglabor.kr/assets/js/other.js',
        'data:text/html,<script>alert(1)</script>',
    ]) {
        assert.equal(validateAllowedUrl(bad, 'embed', config), null, `차단되어야 합니다: ${bad}`);
        assert.equal(validateAllowedUrl(bad, 'widget', config), null, `위젯 차단되어야 합니다: ${bad}`);
    }
});

test('위젯·iframe·링크 스니펫을 안전하게 판별하고 XSS 페이로드를 차단한다', () => {
    const widget = validateParsedNodes([
        {
            tag: 'iframe',
            attrs: {
                src: 'https://younglabor.kr/map/embed?region=41&view=map',
                title: '경기 노동인권 지도',
                height: '800',
                onload: 'alert(1)',
            },
            text: '',
        },
        {
            tag: 'script',
            attrs: { src: 'https://younglabor.kr/assets/js/labor-map-widget.js', async: '' },
            text: '',
        },
    ], config);
    assert.equal(widget.ok, true);
    assert.equal(widget.mode, 'widget');
    assert.equal(widget.iframe.height, 800);
    assert.equal(widget.iframe.title, '경기 노동인권 지도');
    assert.equal(widget.widget.src, 'https://younglabor.kr/assets/js/labor-map-widget.js');
    assert.ok(widget.warnings.some(msg => msg.includes('이벤트 속성')));

    const withBreak = validateParsedNodes([
        { tag: 'iframe', attrs: { src: 'https://younglabor.kr/map/embed?region=11' }, text: '' },
        { tag: 'br', attrs: {}, text: '' },
        { tag: 'script', attrs: { src: 'https://younglabor.kr/assets/js/labor-map-widget.js' }, text: '' },
    ], config);
    assert.equal(withBreak.ok, true);
    assert.equal(withBreak.mode, 'widget');
    assert.ok(withBreak.warnings.some(msg => msg.includes('다른 태그가 끼어')));

    const mismatchedOrigin = validateParsedNodes([
        { tag: 'iframe', attrs: { src: 'http://127.0.0.1:18764/younglabor/map/embed' }, text: '' },
        { tag: 'script', attrs: { src: 'https://younglabor.kr/assets/js/labor-map-widget.js' }, text: '' },
    ], config);
    assert.equal(mismatchedOrigin.ok, true);
    assert.equal(mismatchedOrigin.mode, 'iframe');
    assert.equal(mismatchedOrigin.widget, null);

    const link = validateParsedNodes([
        { tag: 'a', attrs: { href: 'https://younglabor.kr/map?region=11&topic=wages', onclick: 'alert(1)' }, text: '서울 임금체불 지도 ↗' },
    ], config);
    assert.equal(link.ok, true);
    assert.equal(link.mode, 'link');
    assert.equal(link.link.href, 'https://younglabor.kr/map?region=11&topic=wages');
    assert.equal(link.link.text, '서울 임금체불 지도 ↗');

    const xssOnly = validateParsedNodes([
        { tag: 'script', attrs: {}, text: 'window.__xss = 1' },
        { tag: 'script', attrs: { src: 'https://evil.example/assets/js/labor-map-widget.js' }, text: '' },
        { tag: 'img', attrs: { src: 'x', onerror: 'window.__xss = 2' }, text: '' },
        { tag: 'iframe', attrs: { src: 'javascript:alert(1)' }, text: '' },
    ], config);
    assert.equal(xssOnly.ok, false);
    assert.ok(xssOnly.warnings.some(msg => msg.includes('차단')));
});

test('높이 범위와 삽입 URL·스니펫 생성을 일관되게 처리한다', () => {
    assert.equal(normalizeHeight('50'), 120);
    assert.equal(normalizeHeight('9999'), 2400);
    assert.equal(normalizeHeight('bad'), 720);

    const url = buildEmbedUrl('https://younglabor.kr/map/embed', {
        region: '11',
        topic: 'wages',
        org: 'union',
        visit: 'confirmed',
        view: 'list',
    });
    assert.equal(url, 'https://younglabor.kr/map/embed?region=11&topic=wages&org=union&visit=confirmed&view=list');

    const snippet = buildEmbedSnippet(
        { region: '11', topic: 'wages', visit: '', view: 'map', format: 'widget' },
        { embedUrl: 'https://younglabor.kr/map/embed', widgetUrl: 'https://younglabor.kr/assets/js/labor-map-widget.js' },
    );
    assert.match(snippet, /^<iframe src="https:\/\/younglabor\.kr\/map\/embed\?region=11&amp;topic=wages&amp;view=map"/);
    assert.match(snippet, /\n<script src="https:\/\/younglabor\.kr\/assets\/js\/labor-map-widget\.js" async><\/script>$/);
});
