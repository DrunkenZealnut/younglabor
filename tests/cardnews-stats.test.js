// 실제 앱 버튼 클릭·페이지 이탈은 HTTP 통합 검사에서도 확인한다. 여기서는 시계를 움직여 백그라운드·복귀를 재현한다.
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

test('카드뉴스 앱 체류시간은 보이는 동안만 누적하고 클릭은 이동을 기다리지 않는다', () => {
    let time = 0;
    const snapshots = [];
    const button = new EventTarget();
    const document = new EventTarget();
    const window = new EventTarget();
    document.currentScript = { dataset: {
        endpoint: '/api/cardnews-event.php', app: 'safecam', medium: 'qr', campaign: 'youth_labor_daily_20261218',
    } };
    document.querySelector = (selector) => selector === '[data-cardnews-store]' ? button : null;
    document.visibilityState = 'hidden';
    window.crypto = require('node:crypto').webcrypto;
    window.fetch = (endpoint, options) => {
        assert.equal(endpoint, '/api/cardnews-event.php');
        assert.equal(options.keepalive, true);
        assert.equal(options.credentials, 'omit');
        snapshots.push(JSON.parse(options.body));
        return Promise.resolve();
    };

    vm.runInNewContext(readFileSync(path.join(__dirname, '../assets/js/cardnews-stats.js'), 'utf8'), {
        document, window, crypto: window.crypto, fetch: window.fetch, performance: { now: () => time },
    });

    function visibility(state, now) {
        time = now;
        document.visibilityState = state;
        document.dispatchEvent(new Event('visibilitychange'));
    }

    assert.equal(snapshots.length, 0);
    visibility('visible', 1000);
    visibility('hidden', 3800);
    window.dispatchEvent(new Event('pagehide'));
    visibility('visible', 65000);
    window.dispatchEvent(new Event('pageshow'));
    time = 66300;
    const click = new Event('click', { cancelable: true });
    Object.defineProperty(click, 'isTrusted', { value: true });
    assert.equal(button.dispatchEvent(click), true);
    time = 69000;
    window.dispatchEvent(new Event('pagehide'));

    assert.deepEqual(snapshots.map(({ clicks, seconds }) => [clicks, seconds]), [[0, 0], [0, 2], [1, 4], [1, 6]]);
    assert.match(snapshots[0].visit, /^[0-9a-f]{32}$/);
    assert.equal(new Set(snapshots.map(({ visit }) => visit)).size, 1);
});
