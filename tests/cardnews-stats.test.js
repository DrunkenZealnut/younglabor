// 실제 앱 버튼 클릭·페이지 이탈은 HTTP 통합 검사에서도 확인한다. 여기서는 시계를 움직여 백그라운드·복귀를 재현한다.
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');
const minute = 60000;

function campaignPage(initialState = 'hidden') {
    let time = 0;
    const snapshots = [];
    const timers = new Map();
    let timerId = 0;
    const button = new EventTarget();
    const document = new EventTarget();
    const window = new EventTarget();
    document.currentScript = { dataset: {
        endpoint: '/api/cardnews-event.php', ticket: 'a'.repeat(64),
        maxSeconds: '1800', maxReports: '32', ticketMinutes: '35',
    } };
    document.querySelector = (selector) => selector === '[data-cardnews-store]' ? button : null;
    document.visibilityState = initialState;
    window.setTimeout = (callback, delay) => {
        timers.set(++timerId, { callback, at: time + delay });
        return timerId;
    };
    window.clearTimeout = (id) => timers.delete(id);
    window.fetch = (endpoint, options) => {
        assert.equal(endpoint, '/api/cardnews-event.php');
        assert.equal(options.keepalive, true);
        assert.equal(options.credentials, 'omit');
        snapshots.push(JSON.parse(options.body));
        return Promise.resolve({ status: 204 });
    };

    vm.runInNewContext(readFileSync(path.join(__dirname, '../assets/js/cardnews-stats.js'), 'utf8'), {
        document, window, fetch: window.fetch, performance: { now: () => time },
    });

    function advanceTo(now) {
        for (;;) {
            const [next] = Array.from(timers).sort(([, a], [, b]) => a.at - b.at);
            if (!next || next[1].at > now) break;
            const [id, { callback, at }] = next;
            timers.delete(id);
            time = at;
            callback();
        }
        time = now;
    }

    function visibility(state, now) {
        advanceTo(now);
        document.visibilityState = state;
        document.dispatchEvent(new Event('visibilitychange'));
    }

    function click(now) {
        advanceTo(now);
        const event = new Event('click', { cancelable: true });
        Object.defineProperty(event, 'isTrusted', { value: true });
        assert.equal(button.dispatchEvent(event), true);
    }

    return { snapshots, advanceTo, visibility, click, window };
}

test('카드뉴스 앱 체류시간은 보이는 동안만 누적하고 클릭은 이동을 기다리지 않는다', () => {
    const { snapshots, advanceTo, visibility, click, window } = campaignPage();
    assert.equal(snapshots.length, 0);
    visibility('visible', 1000);
    visibility('hidden', 3800);
    window.dispatchEvent(new Event('pagehide'));
    visibility('visible', 65000);
    window.dispatchEvent(new Event('pageshow'));
    click(66300);
    advanceTo(69000);
    window.dispatchEvent(new Event('pagehide'));

    assert.deepEqual(snapshots.map(({ clicks, seconds }) => [clicks, seconds]), [[0, 0], [0, 2], [1, 4], [1, 6]]);
    assert.deepEqual(snapshots.map(({ ticket }) => ticket), Array(4).fill('a'.repeat(64)));
});

test('오래 열린 탭에서 만료 전 30분 상한을 보존하고 같은 값은 다시 보내지 않는다', () => {
    const { snapshots, advanceTo, visibility, window } = campaignPage('visible');
    advanceTo(30 * minute);
    assert.deepEqual(snapshots.map(({ seconds }) => seconds), [0, 300, 600, 900, 1200, 1500, 1800]);
    visibility('hidden', 36 * minute);
    window.dispatchEvent(new Event('pagehide'));
    assert.equal(snapshots.length, 7);
});

test('일반 전송 몫을 다 써도 App Store 클릭과 최종 체류를 모두 보존한다', () => {
    for (const pagehideFirst of [false, true]) {
        const { snapshots, visibility, advanceTo, click, window } = campaignPage('visible');
        for (let i = 1; i <= 24; i++) {
            visibility('hidden', i * 10000 - 5000);
            visibility('visible', i * 10000);
        }
        const beforeClick = snapshots.length;
        assert.ok(beforeClick < 32);
        click(259000);
        advanceTo(260000);
        if (pagehideFirst) window.dispatchEvent(new Event('pagehide'));
        visibility('hidden', 260000);
        window.dispatchEvent(new Event('pagehide'));
        visibility('hidden', 260000);

        assert.deepEqual(snapshots.slice(beforeClick).map(({ clicks, seconds }) => [clicks, seconds]), [[1, 139], [1, 140]]);
        assert.ok(snapshots.length <= 32);
    }
});

test('App Store에서 돌아오면 닫을 때까지의 체류를 추가로 보존한다', () => {
    for (const storeEvents of [
        ['visibilitychange'],
        ['visibilitychange', 'pagehide'],
        ['pagehide', 'visibilitychange'],
    ]) {
        for (const finalPagehideFirst of [false, true]) {
            const { snapshots, visibility, advanceTo, click, window } = campaignPage('visible');
            for (let i = 1; i <= 24; i++) {
                visibility('hidden', i * 10000 - 5000);
                visibility('visible', i * 10000);
            }
            const beforeClick = snapshots.length;
            click(259000);
            advanceTo(260000);
            for (const type of storeEvents) {
                if (type === 'pagehide') window.dispatchEvent(Object.assign(new Event('pagehide'), { persisted: true }));
                else visibility('hidden', 260000);
            }
            assert.deepEqual(snapshots.slice(beforeClick).map(({ clicks, seconds }) => [clicks, seconds]), [[1, 139], [1, 140]]);

            visibility('visible', 280000);
            window.dispatchEvent(new Event('pageshow'));
            advanceTo(310000);
            if (finalPagehideFirst) window.dispatchEvent(new Event('pagehide'));
            visibility('hidden', 310000);
            window.dispatchEvent(new Event('pagehide'));
            visibility('hidden', 310000);

            assert.deepEqual(snapshots.slice(beforeClick).map(({ clicks, seconds }) => [clicks, seconds]), [[1, 139], [1, 140], [1, 170]]);
            assert.ok(snapshots.length <= 32);
        }
    }
});

for (const store of [false, true]) {
    test(`캐시로 돌아온 페이지가 재이동할 때 누적 체류시간을 보존한다 (스토어 클릭 ${Number(store)}회)`, () => {
        for (const pagehideFirst of [false, true]) {
            const { snapshots, visibility, advanceTo, click, window } = campaignPage('visible');
            const pagehide = () => window.dispatchEvent(Object.assign(new Event('pagehide'), { persisted: true }));
            const pageshow = () => window.dispatchEvent(Object.assign(new Event('pageshow'), { persisted: true }));
            for (let i = 1; i <= 24; i++) {
                visibility('hidden', i * 10000 - 5000);
                visibility('visible', i * 10000);
            }
            if (store) click(259000);
            advanceTo(260000);
            if (pagehideFirst) pagehide();
            visibility('hidden', 260000);
            pagehide();
            visibility('hidden', 260000);
            const firstDeparture = snapshots.length;
            assert.deepEqual([snapshots.at(-1).clicks, snapshots.at(-1).seconds], [Number(store), 140]);

            visibility('visible', 280000);
            pageshow();
            advanceTo(310000);
            if (!pagehideFirst) pagehide();
            visibility('hidden', 310000);
            pagehide();
            visibility('hidden', 310000);
            visibility('visible', 330000);
            pageshow();

            assert.deepEqual(snapshots.slice(firstDeparture).map(({ clicks, seconds }) => [clicks, seconds]), [[Number(store), 170]]);
            assert.ok(snapshots.length <= 32);
        }
    });
}

test('탭 전환과 클릭이 잦아도 32회 한도 안에서 체류 보존 몫을 남긴다', () => {
    const { snapshots, visibility, advanceTo, click } = campaignPage('visible');
    for (let i = 1; i <= 30; i++) click(i * 1000);
    assert.equal(snapshots.length, 22);
    visibility('hidden', 4 * minute);
    assert.deepEqual([snapshots.at(-1).clicks, snapshots.at(-1).seconds], [30, 240]);
    visibility('visible', 17 * minute);
    advanceTo(34 * minute);
    assert.equal(snapshots.at(-1).clicks, 30);
    assert.deepEqual(snapshots.slice(23).map(({ seconds }) => seconds), [300, 600, 900, 1200, 1260]);
    visibility('hidden', 36 * minute);
    assert.equal(snapshots.length, 28);
    assert.equal(snapshots.at(-1).seconds, 1260);
});

test('예약한 모든 몫을 써도 페이지당 32회까지만 전송한다', () => {
    const { snapshots, visibility, advanceTo, click, window } = campaignPage('visible');
    for (let i = 1; i <= 30; i++) click(i * 1000);
    visibility('hidden', 40000);
    visibility('visible', 50000);
    click(33 * minute);
    advanceTo(34 * minute);
    assert.equal(snapshots.length, 30);

    click(34 * minute + 1000);
    window.dispatchEvent(Object.assign(new Event('pagehide'), { persisted: true }));
    window.dispatchEvent(Object.assign(new Event('pagehide'), { persisted: true }));
    visibility('hidden', 34 * minute + 1000);
    assert.equal(snapshots.length, 31);

    visibility('visible', 34 * minute + 2000);
    window.dispatchEvent(Object.assign(new Event('pageshow'), { persisted: true }));
    click(34 * minute + 3000);
    window.dispatchEvent(new Event('pagehide'));
    window.dispatchEvent(new Event('pagehide'));

    assert.equal(snapshots.length, 32);
    assert.deepEqual([snapshots.at(-1).clicks, snapshots.at(-1).seconds], [33, 1800]);
});
