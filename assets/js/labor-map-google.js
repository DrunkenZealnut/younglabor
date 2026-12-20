(() => {
    'use strict';

    const building = document.getElementById('google-building');
    const report = message => window.parent.postMessage(message, window.location.origin);
    window.gm_authFailure = () => report('younglabor-google-error');
    window.younglaborGoogleInit = async () => {
        try {
            const { Map } = await google.maps.importLibrary('maps');
            const position = { lat: Number(building.dataset.lat), lng: Number(building.dataset.lon) };
            const map = new Map(building, {
                center: position, zoom: 17, streetViewControl: false, mapTypeControl: false,
                fullscreenControl: false, clickableIcons: false,
            });
            google.maps.event.addListenerOnce(map, 'idle', () => report('younglabor-google-ready'));
        } catch {
            report('younglabor-google-error');
        }
    };
    const script = document.createElement('script');
    script.async = true;
    script.src = building.dataset.mapSource;
    script.referrerPolicy = 'strict-origin-when-cross-origin';
    script.onerror = window.gm_authFailure;
    document.head.append(script);
})();
