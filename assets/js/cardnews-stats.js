(() => {
    const { endpoint, ticket, maxSeconds, maxReports, ticketMinutes } = document.currentScript.dataset;
    const button = document.querySelector('[data-cardnews-store]');
    if (!button || !ticket || !window.fetch) return;

    const dwellLimit = Number(maxSeconds);
    const reportLimit = Number(maxReports);
    const expiresAt = Number(ticketMinutes) * 60000;
    const checkpointSeconds = 300;
    const checkpoints = Math.ceil(dwellLimit / checkpointSeconds);
    // 초기 표시나 탭 전환이 많아도 5분 단위 체류 및 만료 직전 전송 몫을 남긴다.
    let expiryPending = true;
    let checkpoint = 0;
    let reports = 0;
    let checkpointTimer;
    let visibleSince = null;
    let visibleMs = 0;
    let clicks = 0;
    let opened = false;
    let lastReport = '';
    let stopped = false;

    function totalVisibleMs() {
        const currentMs = visibleSince === null ? 0 : performance.now() - visibleSince;
        return visibleMs + currentMs;
    }

    function report(beforeExpiry = false) {
        const seconds = Math.min(dwellLimit, Math.floor(totalVisibleMs() / 1000));
        const body = JSON.stringify({ ticket, clicks, seconds });
        if (!opened || stopped || body === lastReport || reports >= reportLimit || performance.now() >= expiresAt) return;
        const reached = seconds === dwellLimit ? checkpoints : Math.floor(seconds / checkpointSeconds);
        const reserved = checkpoints - checkpoint + Number(expiryPending);
        if (!beforeExpiry && reached === checkpoint && reports >= reportLimit - reserved) return;

        checkpoint = reached;
        reports++;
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
            if (status === 403 || status === 429) {
                stopped = true;
                window.clearTimeout(checkpointTimer);
                window.clearTimeout(expiryTimer);
            }
        }).catch(() => {});
    }

    function scheduleCheckpoint() {
        window.clearTimeout(checkpointTimer);
        if (visibleSince === null || stopped || checkpoint >= checkpoints || reports >= reportLimit || performance.now() >= expiresAt) return;
        const next = Math.min((checkpoint + 1) * checkpointSeconds, dwellLimit) * 1000;
        checkpointTimer = window.setTimeout(() => {
            report();
            scheduleCheckpoint();
        }, Math.max(1, Math.ceil(next - totalVisibleMs())));
    }

    function startVisible() {
        if (document.visibilityState !== 'visible' || visibleSince !== null) return;
        visibleSince = performance.now();
        opened = true;
        report();
        scheduleCheckpoint();
    }

    function stopVisible() {
        if (visibleSince === null) return;
        visibleMs += performance.now() - visibleSince;
        visibleSince = null;
        window.clearTimeout(checkpointTimer);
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
    const expiryTimer = window.setTimeout(() => {
        expiryPending = false;
        report(true);
    }, Math.max(0, expiresAt - 60000 - performance.now()));
    startVisible();
})();
