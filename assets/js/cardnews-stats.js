(() => {
    const { endpoint, ticket } = document.currentScript.dataset;
    const button = document.querySelector('[data-cardnews-store]');
    if (!button || !ticket || !window.fetch) return;

    let visibleSince = null;
    let visibleMs = 0;
    let clicks = 0;
    let opened = false;
    let lastReport = '';
    let stopped = false;

    function report() {
        const currentMs = visibleSince === null ? 0 : performance.now() - visibleSince;
        const seconds = Math.min(1800, Math.floor((visibleMs + currentMs) / 1000));
        const body = JSON.stringify({ ticket, clicks, seconds });
        if (stopped || body === lastReport) return;
        lastReport = body;
        fetch(endpoint, {
            method: 'POST',
            mode: 'same-origin',
            credentials: 'omit',
            referrerPolicy: 'origin',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body,
        }).then(({ status }) => {
            if (status === 403 || status === 429) stopped = true;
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
