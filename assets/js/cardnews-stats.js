(() => {
    const { endpoint, ticket, maxSeconds, maxReports, ticketMinutes } = document.currentScript.dataset;
    const button = document.querySelector('[data-cardnews-store]');
    if (!button || !ticket || !window.fetch) return;

    const dwellLimit = Number(maxSeconds);
    const reportLimit = Number(maxReports);
    const expiresAt = Number(ticketMinutes) * 60000;
    const checkpointSeconds = 300;
    const checkpoints = Math.ceil(dwellLimit / checkpointSeconds);
    // 일반 전송이 많아도 중간값, 만료 직전, 스토어 클릭·전환과 캐시 복귀를 포함한 이탈 몫을 남긴다.
    let expiryPending = true;
    let clickPending = true;
    let storeHidePending = true;
    let pageHideReportsRemaining = 2;
    let checkpoint = 0;
    let reports = 0;
    let checkpointTimer;
    let visibleSince = null;
    let visibleMs = 0;
    let clicks = 0;
    let storeActivated = false;
    let opened = false;
    let lastReport = '';
    let stopped = false;

    function totalVisibleMs() {
        const currentMs = visibleSince === null ? 0 : performance.now() - visibleSince;
        return visibleMs + currentMs;
    }

    function report(reason) {
        const seconds = Math.min(dwellLimit, Math.floor(totalVisibleMs() / 1000));
        const body = JSON.stringify({ ticket, clicks, seconds });
        if (!opened || stopped || body === lastReport || reports >= reportLimit || performance.now() >= expiresAt) return;
        const reached = seconds === dwellLimit ? checkpoints : Math.floor(seconds / checkpointSeconds);
        const reserved = checkpoints - checkpoint + Number(expiryPending) + Number(clickPending)
            + Number(storeHidePending) + pageHideReportsRemaining;
        if (reached === checkpoint && reports >= reportLimit - reserved) {
            if (reason === 'click' && clickPending) clickPending = false;
            else if (reason === 'store-hide' && storeHidePending) storeHidePending = false;
            else if (reason === 'pagehide' && pageHideReportsRemaining > 0) pageHideReportsRemaining--;
            else return;
        }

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
        storeActivated = false;
        opened = true;
        report();
        scheduleCheckpoint();
    }

    function stopVisible(leavingPage = false) {
        if (visibleSince !== null) {
            visibleMs += performance.now() - visibleSince;
            visibleSince = null;
            window.clearTimeout(checkpointTimer);
        }
        // 스토어 전환에는 이벤트 순서와 관계없이 전환용 몫을 먼저 써, 돌아온 뒤의 종료 몫을 보존한다.
        if (storeActivated && storeHidePending) report('store-hide');
        else report(leavingPage ? 'pagehide' : undefined);
    }

    function storeClick(event) {
        if (!event.isTrusted || (event.type === 'auxclick' && event.button !== 1) || clicks >= 100) return;
        clicks++;
        storeActivated = true;
        report('click');
    }

    button.addEventListener('click', storeClick);
    button.addEventListener('auxclick', storeClick);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') startVisible();
        else stopVisible();
    });
    // 캐시로 돌아올 수 있는 pagehide도 현재의 가시 구간을 끝낸다.
    window.addEventListener('pagehide', () => stopVisible(true));
    window.addEventListener('pageshow', startVisible);
    const expiryTimer = window.setTimeout(() => {
        expiryPending = false;
        report();
    }, Math.max(0, expiresAt - 60000 - performance.now()));
    startVisible();
})();
