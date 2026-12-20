(function () {
    'use strict';

    const pageAddress = document.currentScript.dataset.adsPage;
    const consent = document.querySelector('[data-ads-consent]');
    if (!consent) return;

    const tagId = 'AW-18642785136';
    const officialChannel = 'https://www.youtube.com/@younglabor-kr';
    const preferenceKey = 'younglabor.ads-measurement.v1';
    const details = consent.querySelector('details');
    const status = consent.querySelector('[role="status"]');
    const buttons = consent.querySelectorAll('[data-ads-choice]');
    let started = false;
    let loadingTag = null;

    function gtag() { window.dataLayer.push(arguments); }

    function eligibleAddress() {
        const fragment = location.hash.slice(1);
        return location.origin === 'https://younglabor.kr'
            && location.pathname + location.search === pageAddress
            && (!fragment || (/^[a-z][a-z0-9-]*$/.test(fragment) && document.getElementById(fragment)));
    }

    function readPreference() {
        try {
            const choice = localStorage.getItem(preferenceKey);
            return choice === 'granted' || choice === 'denied' ? choice : null;
        } catch {
            return null;
        }
    }

    function startTag() {
        if (started) return;
        started = true;

        window.dataLayer = window.dataLayer || [];
        const defaults = {
            ad_storage: 'denied',
            analytics_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied'
        };
        gtag('consent', 'default', defaults);
        gtag('consent', 'update', { ...defaults, ad_storage: 'granted' });
        gtag('set', {
            allow_ad_personalization_signals: false,
            restricted_data_processing: true,
            url_passthrough: false,
            page_location: location.origin + pageAddress,
            page_referrer: ''
        });
        gtag('js', new Date());
        gtag('config', tagId, { send_page_view: false });

        const script = document.createElement('script');
        script.async = true;
        script.referrerPolicy = 'no-referrer';
        script.src = 'https://www.googletagmanager.com/gtag/js?id=' + tagId;
        loadingTag = script;
        function finishLoading() { loadingTag = null; }
        script.addEventListener('load', finishLoading, { once: true });
        script.addEventListener('error', finishLoading, { once: true });
        document.head.appendChild(script);
    }

    function sendChannelConversion() {
        if (!eligibleAddress() || readPreference() !== 'granted') return;
        try {
            gtag('event', 'conversion', {
                send_to: tagId + '/GOxeCIvNtNAdEPCmyblF',
                value: 1.0,
                currency: 'USD'
            });
        } catch { /* 광고 태그 오류가 링크 동작에 영향을 주지 않도록 한다. */ }
    }

    function trackChannelClick(event) {
        if (!event.isTrusted || event.defaultPrevented || event.altKey
            || event.button !== (event.type === 'click' ? 0 : 1)) return;

        const link = event.target.closest?.('a[href]');
        if (link?.href !== officialChannel || link.hasAttribute('download')) return;
        if (!started || !eligibleAddress() || readPreference() !== 'granted') return;

        const script = loadingTag;
        if (!script) {
            sendChannelConversion();
            return;
        }

        const target = (link.target || document.querySelector('base[target]')?.target || '_self').toLowerCase();
        if (event.type !== 'click' || event.metaKey || event.ctrlKey || event.shiftKey || target !== '_self'
            || link.hasAttribute('referrerpolicy') || link.relList.contains('noreferrer')) {
            script.addEventListener('load', () => sendChannelConversion(), { once: true });
            return;
        }

        // 처음 허용한 직후 같은 탭을 떠날 때 태그가 준비될 시간을 짧게 준다.
        event.preventDefault();
        function navigate() {
            window.clearTimeout(timeout);
            script.removeEventListener('load', reportThenNavigate);
            script.removeEventListener('error', navigate);
            location.assign(officialChannel);
        }
        function reportThenNavigate() {
            sendChannelConversion();
            navigate();
        }
        const timeout = window.setTimeout(navigate, 1000);
        script.addEventListener('load', reportThenNavigate, { once: true });
        script.addEventListener('error', navigate, { once: true });
    }

    function syncPreference() {
        const choice = readPreference();
        const eligible = eligibleAddress();
        if (started && (choice !== 'granted' || !eligible)) {
            // 실행된 외부 스크립트는 요소를 지워도 멈추지 않는다. 거부 신호를 보내지 않고 문서를 다시 연다.
            location.reload();
            return;
        }
        consent.hidden = !eligible;
        buttons.forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.adsChoice === choice));
        });
        status.textContent = {
            granted: '광고 측정을 허용했습니다.',
            denied: '광고 측정을 허용하지 않습니다.'
        }[choice] || '아직 선택하지 않았습니다.';
        if (eligible && choice === 'granted') startTag();
    }

    buttons.forEach(button => {
        button.addEventListener('click', () => {
            const choice = button.dataset.adsChoice;
            try {
                localStorage.setItem(preferenceKey, choice);
            } catch {
                if (choice === 'denied') {
                    try { localStorage.removeItem(preferenceKey); } catch { /* 저장소 접근 불가 */ }
                }
            }
            syncPreference();
            if (readPreference() !== choice) {
                status.textContent = '선택을 저장할 수 없습니다. 브라우저의 사이트 데이터 설정을 확인해 주세요.';
            }
        });
    });
    window.addEventListener('storage', event => {
        if (event.key === preferenceKey || event.key === null) syncPreference();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) syncPreference();
    });
    window.addEventListener('hashchange', syncPreference);
    document.addEventListener('click', trackChannelClick);
    document.addEventListener('auxclick', trackChannelClick);

    details.open = readPreference() === null;
    syncPreference();
})();
