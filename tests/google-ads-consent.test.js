const assert = require('node:assert/strict');
const fs = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(require('node:path').join(__dirname, '../assets/js/google-ads.js'), 'utf8');
const preferenceKey = 'younglabor.ads-measurement.v1';
const channel = 'https://www.youtube.com/@younglabor-kr';

function page({ choice, origin = 'https://younglabor.kr', hash = '', unavailableStorage = false } = {}) {
    const storage = new Map([[preferenceKey, choice]]);
    const listeners = {};
    const scripts = [];
    const details = {};
    const status = {};
    let reloads = 0;
    const makeButton = adsChoice => ({
        dataset: { adsChoice },
        addEventListener(name, callback) { this[name] = callback; },
        setAttribute(name, value) { this[name] = value; }
    });
    const buttons = [makeButton('denied'), makeButton('granted')];
    const consent = {
        hidden: true,
        querySelector: selector => selector === 'details' ? details : status,
        querySelectorAll: () => buttons
    };
    const window = { addEventListener: (name, callback) => { listeners[name] = callback; } };
    const location = { origin, hash, pathname: '/', search: '', reload: () => { reloads++; } };
    vm.runInNewContext(source, {
        window,
        document: {
            currentScript: { dataset: { adsPage: '/' } },
            addEventListener: (name, callback) => { listeners[name] = callback; },
            querySelector: () => consent,
            getElementById: id => id === 'contact' ? {} : null,
            createElement: () => new EventTarget(),
            head: { appendChild(script) {
                scripts.push(script);
                script.dispatchEvent(new Event('load'));
            } }
        },
        location,
        localStorage: {
            getItem: key => storage.get(key),
            setItem(key, value) {
                if (unavailableStorage) throw new Error('저장소를 사용할 수 없음');
                storage.set(key, value);
            }
        }
    });
    return {
        storage, listeners, scripts, details, status, consent, window, location,
        deny: buttons[0].click,
        grant: buttons[1].click,
        reloads: () => reloads,
        commands: () => JSON.parse(JSON.stringify((window.dataLayer || []).map(args => Array.from(args)))),
        activate(href = channel, { type = 'click', button = 0, download = false, ...overrides } = {}) {
            listeners[type]?.({
                type, button, isTrusted: true, defaultPrevented: false,
                target: { closest: () => ({ href, hasAttribute: name => name === 'download' && download }) },
                ...overrides
            });
        }
    };
}

test('선택 전과 거부 후에는 Google 요청도 데이터 레이어도 없다', () => {
    const view = page();
    assert.equal(view.details.open, true);
    assert.equal(view.consent.hidden, false);
    view.deny();
    assert.equal(view.storage.get(preferenceKey), 'denied');
    assert.equal(view.scripts.length, 0);
    assert.equal(view.window.dataLayer, undefined);
    assert.equal(page({ choice: 'denied' }).scripts.length, 0);
});

test('허용 후 정확한 Ads 태그 한 개를 측정 전용 설정으로 초기화한다', () => {
    const view = page({ hash: '#contact' });
    view.grant();
    view.grant();
    assert.equal(view.scripts.length, 1);
    assert.equal(view.scripts[0].src, 'https://www.googletagmanager.com/gtag/js?id=AW-18642785136');
    assert.equal(view.scripts[0].referrerPolicy, 'no-referrer');
    const commands = view.commands();
    assert.deepEqual(commands.slice(0, 2), [
        ['consent', 'default', {
            ad_storage: 'denied', analytics_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied'
        }],
        ['consent', 'update', {
            ad_storage: 'granted', analytics_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied'
        }]
    ]);
    assert.equal(commands[2][1].allow_ad_personalization_signals, false);
    assert.equal(commands[2][1].restricted_data_processing, true);
    assert.equal(commands[2][1].page_location, 'https://younglabor.kr/');
    assert.deepEqual(commands.at(-1), ['config', 'AW-18642785136', { send_page_view: false }]);
    assert.equal(commands.filter(command => command[0] === 'event').length, 0);
});

test('철회하면 거부 상태를 저장하고 초기화 없이 다시 열며 다른 탭에도 적용한다', () => {
    const view = page({ choice: 'granted' });
    const previous = view.commands();
    view.deny();
    assert.equal(view.storage.get(preferenceKey), 'denied');
    assert.equal(view.reloads(), 1);
    assert.deepEqual(view.commands(), previous);

    const otherTab = page({ choice: 'granted' });
    otherTab.storage.set(preferenceKey, 'denied');
    otherTab.listeners.storage({ key: preferenceKey });
    assert.equal(otherTab.reloads(), 1);
});

test('민감할 수 있는 프래그먼트, 미리보기, 저장 실패는 이미 열린 동의 UI로도 태그를 로드하지 않는다', () => {
    assert.equal(page({ choice: 'granted', hash: '#token=placeholder' }).scripts.length, 0);
    assert.equal(page({ choice: 'granted', origin: 'https://preview.younglabor.kr' }).scripts.length, 0);
    const view = page({ unavailableStorage: true });
    view.grant();
    assert.equal(view.scripts.length, 0);
    assert.match(view.status.textContent, /저장할 수 없습니다/);
});

test('공식 채널의 실제 활성화당 전환 한 건에 값과 통화만 함께 보낸다', () => {
    const view = page({ choice: 'granted' });
    const conversion = ['event', 'conversion', {
        send_to: 'AW-18642785136/GOxeCIvNtNAdEPCmyblF', value: 1, currency: 'USD'
    }];
    const previous = view.commands().length;
    view.activate();
    assert.deepEqual(view.commands().slice(previous), [conversion]);
    view.activate(channel, { type: 'auxclick', button: 1 });
    assert.deepEqual(view.commands().slice(previous), [conversion, conversion]);
});

test('다른 링크, 취소된 클릭, 다운로드, 합성 클릭과 오른쪽 클릭은 전환을 보내지 않는다', () => {
    const view = page({ choice: 'granted' });
    const previous = view.commands();
    for (const href of ['https://www.youtube.com/@another-channel', `${channel}/videos`,
        'https://www.youtube.com/watch?v=example', 'https://www.youtube.com/shorts/example',
        'https://younglabor.kr/services/youtube']) {
        view.activate(href);
    }
    view.activate(channel, { defaultPrevented: true });
    view.activate(channel, { isTrusted: false });
    view.activate(channel, { altKey: true });
    view.activate(channel, { download: true });
    view.activate(channel, { type: 'auxclick', button: 2 });
    assert.deepEqual(view.commands(), previous);
});

test('클릭 시점에 유효한 공개 주소와 허용 상태를 다시 확인한다', () => {
    for (const options of [{}, { choice: 'denied' }, { choice: 'granted', origin: 'https://preview.younglabor.kr' }]) {
        const view = page(options);
        view.activate();
        assert.deepEqual(view.commands(), []);
    }
    const view = page({ choice: 'granted' });
    const previous = view.commands();
    view.location.search = '?token=placeholder';
    view.activate();
    view.location.search = '';
    view.location.hash = '#token=placeholder';
    view.activate();
    view.location.hash = '';
    view.storage.set(preferenceKey, 'denied');
    view.activate();
    assert.deepEqual(view.commands(), previous);
});
