(() => {
    'use strict';

    const shell = document.querySelector('[data-map-embed-shell]');
    if (window.parent === window || !shell) return;
    let verifiedParent = null;
    let previous = null;

    function announceHeight() {
        if (!verifiedParent) return;
        const height = Math.max(120, Math.min(2400, Math.ceil(shell.getBoundingClientRect().height)));
        if (height === previous) return;
        previous = height;
        window.parent.postMessage({ type: 'younglabor:map-height', height }, verifiedParent);
    }

    window.addEventListener('message', event => {
        if (event.source !== window.parent || !/^https?:\/\//.test(event.origin)
            || event.data !== 'younglabor:map-height-request' || (verifiedParent && verifiedParent !== event.origin)) return;
        verifiedParent = event.origin;
        previous = null;
        announceHeight();
    });
    if ('ResizeObserver' in window) new ResizeObserver(announceHeight).observe(shell);
})();
