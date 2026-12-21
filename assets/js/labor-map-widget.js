(() => {
    'use strict';

    const script = document.currentScript;
    const frame = script?.previousElementSibling;
    if (!(frame instanceof HTMLIFrameElement)) return;
    const scriptUrl = new URL(script.src);
    const frameUrl = new URL(frame.src);
    if (frameUrl.origin !== scriptUrl.origin || !frameUrl.pathname.endsWith('/map/embed')) return;

    const requestHeight = () => frame.contentWindow?.postMessage('younglabor:map-height-request', frameUrl.origin);
    window.addEventListener('message', event => {
        if (event.origin !== frameUrl.origin || event.source !== frame.contentWindow) return;
        const data = event.data;
        if (!data || data.type !== 'younglabor:map-height' || Object.keys(data).length !== 2
            || !Number.isInteger(data.height) || data.height < 120 || data.height > 2400) return;
        frame.style.height = data.height + 'px';
    });
    frame.addEventListener('load', requestHeight);
    requestHeight();
})();
