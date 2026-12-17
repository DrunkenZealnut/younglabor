(() => {
    const { endpoint, app, medium, campaign } = document.currentScript.dataset;
    const button = document.querySelector('[data-cardnews-store]');
    if (!button || !window.fetch || !window.crypto?.getRandomValues) return;

    // 페이지를 닫으면 폐기한다. 새로 열거나 새로고침하면 새 키를 만든다.
    const visit = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
    let visibleSince = null;
    let visibleMs = 0;
    let clicks = 0;
    let opened = false;

    function report() {
        const currentMs = visibleSince === null ? 0 : performance.now() - visibleSince;
        const seconds = Math.min(1800, Math.floor((visibleMs + currentMs) / 1000));
        fetch(endpoint, {
            method: 'POST',
            mode: 'same-origin',
            credentials: 'omit',
            referrerPolicy: 'origin',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ app, medium, campaign, visit, clicks, seconds }),
        }).catch(() => {});
    }

    function startVisible() {
        if (document.visibilityState !== 'visible' || visibleSince !== null) return;
        visibleSince = performance.now();
        if (!opened) {
            opened = true;
            report();
        }
    }

    function stopVisible() {
        if (visibleSince === null) return;
        visibleMs += performance.now() - visibleSince;
        visibleSince = null;
        report();
    }

    function storeClick(event) {
        if (!event.isTrusted || (event.type === 'auxclick' && event.button !== 1) || clicks >= 100) return;
        clicks++;
        report();
    }

    button.addEventListener('click', storeClick);
    button.addEventListener('auxclick', storeClick);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') startVisible();
        else stopVisible();
    });
    window.addEventListener('pagehide', stopVisible);
    window.addEventListener('pageshow', startVisible);
    startVisible();
})();
