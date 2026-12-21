function sourceLabel(url) {
    let address;
    try { address = new URL(url); } catch { return 'unknown'; }
    const { hostname, pathname } = address;
    if (hostname === '127.0.0.1') {
        const app = pathname.match(/^\/younglabor\/assets\/js\/(labor-map(?:-google|-pins|-embed)?\.js)$/);
        return app ? app[1] : 'local-document';
    }
    if (hostname === 'maps.googleapis.com') {
        const module = pathname.match(/^\/maps-api-v3\/.*\/(main|map|overlay|common|util|onion|log|controls|marker|geometry)\.js$/);
        return module ? 'google-maps/' + module[1] + '.js' : 'google-maps';
    }
    return 'unknown';
}

function frameLabel(url) {
    let address;
    try { address = new URL(url); } catch { return 'unknown'; }
    if (address.hostname !== '127.0.0.1') return 'other-frame';
    if (/\/map\/google\/?$/.test(address.pathname)) return 'google-map-frame';
    if (/\/map\/embed\/?$/.test(address.pathname)) return 'embed-frame';
    if (/\/map\/?$/.test(address.pathname)) return 'map-page';
    return 'other-frame';
}

function exceptionRecord(details, frame) {
    const description = details.exception?.description ?? details.text ?? '';
    const reason = [
        [/\blocalStorage\b/i, 'local-storage'],
        [/\bsessionStorage\b/i, 'session-storage'],
        [/\bindexedDB\b/i, 'indexed-db'],
        [/\bcookie\b/i, 'cookie'],
        [/blocked a frame|frame with origin|cross-origin frame/i, 'cross-origin-frame'],
        [/sandbox|opaque origin/i, 'sandbox'],
    ].find(([pattern]) => pattern.test(description))?.[1] ?? 'unclassified';
    const name = ['SecurityError', 'DOMException', 'TypeError', 'ReferenceError', 'RangeError', 'SyntaxError']
        .find(code => description.includes(code) || details.exception?.className === code) ?? 'other';
    const candidates = [{ url: details.url, lineNumber: details.lineNumber, columnNumber: details.columnNumber },
        ...(details.stackTrace?.callFrames ?? [])];
    const stack = candidates.map(site => ({
        source: sourceLabel(site.url),
        line: Number.isInteger(site.lineNumber) ? site.lineNumber + 1 : null,
        column: Number.isInteger(site.columnNumber) ? site.columnNumber + 1 : null,
    })).filter(site => site.source !== 'unknown').slice(0, 5);
    return { frame: frameLabel(frame), name, reason, stack };
}

async function observe(context, target, targetFrame) {
    let session;
    try { session = await context.newCDPSession(target); }
    catch { return; } // Same-process frames are covered by the page session.
    const contexts = new Map();
    const frames = new Map();
    session.on('Runtime.executionContextCreated', ({ context }) => contexts.set(context.id, context.auxData?.frameId));
    session.on('Page.frameNavigated', ({ frame }) => frames.set(frame.id, frame.url));
    session.on('Runtime.exceptionThrown', ({ exceptionDetails }) => {
        const url = frames.get(contexts.get(exceptionDetails.executionContextId)) ?? targetFrame.url();
        process.stdout.write(JSON.stringify(exceptionRecord(exceptionDetails, url)) + '\n');
    });
    await session.send('Page.enable');
    const { frameTree } = await session.send('Page.getFrameTree');
    function remember(tree) {
        frames.set(tree.frame.id, tree.frame.url);
        for (const child of tree.childFrames ?? []) remember(child);
    }
    remember(frameTree);
    await session.send('Runtime.enable');
}

async function run() {
    const { chromium } = require('playwright-core');
    const live = process.argv.includes('--live');
    const origin = live ? 'http://127.0.0.1:18765' : 'http://127.0.0.1:18764';
    const browser = await chromium.launch({
        executablePath: process.env.CHROME_BIN || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        args: ['--disable-background-networking'],
    });
    try {
        const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 1200, height: 900 } });
        if (!live) await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const page = await context.newPage();
        await observe(context, page, page.mainFrame());
        const observedFrames = new WeakSet();
        page.on('framenavigated', frame => {
            if (frameLabel(frame.url()) !== 'google-map-frame' || observedFrames.has(frame)) return;
            observedFrames.add(frame);
            observe(context, frame, frame).catch(() => process.stdout.write('{"frame":"google-map-frame","attach":"unavailable"}\n'));
        });
        await page.goto(origin + '/younglabor/map', { waitUntil: 'domcontentloaded' });
        const region = page.locator('[data-map-region]');
        await page.locator('[data-map-explorer][data-enhanced]').waitFor();
        await region.selectOption('41');
        if (live) {
            await page.locator('.map-google-layer.is-active iframe').waitFor({ timeout: 12000 });
            const map = page.frameLocator('.map-google-layer.is-active iframe');
            await map.locator('.visit-pin').first().click();
            const cluster = page.locator('[data-map-pin-options] button').first();
            if (await cluster.isVisible()) await cluster.click();
        }
        await region.selectOption('49');
        if (live) await page.frameLocator('.map-google-layer.is-active iframe').getByRole('button', { name: /제주.*방문 장소/ }).waitFor();
        await page.locator('[data-map-reset]').click();
        process.stdout.write('{"diagnostic":"completed"}\n');
    } finally {
        await browser.close();
    }
}

if (require.main === module) run().catch(() => {
    process.stderr.write('{"diagnostic":"incomplete"}\n');
    process.exitCode = 1;
});
module.exports = { exceptionRecord, observe };
