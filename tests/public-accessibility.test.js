const assert = require('node:assert/strict');
const base = (process.env.SITE_BASE_URL || 'http://localhost:8080/younglabor').replace(/\/$/, '');
const headers = { 'user-agent': 'younglabor-a11y-bot' };
const expectedClubState = process.env.CLUB_EXPECT_STATE || '';
if (expectedClubState && !['open', 'closed'].includes(expectedClubState)) {
    console.error('CLUB_EXPECT_STATE must be "open" or "closed"');
    process.exit(1);
}

(async () => {
    for (const path of ['/', '/about', '/work', '/work/programs/2026-youth-labor', '/youth-labor', '/board', '/resources/', '/work/content', '/work/school', '/work/voice', '/join', '/club', '/services', '/services/laborgame', '/services/youtube']) {
        const response = await fetch(base + path, { headers });
        assert.equal(response.status, 200, `${path} must return 200`);
        assert.equal(response.redirected, false, `${path} must not redirect`);
        const html = await response.text();
        assert.equal((html.match(/<main\b/g) || []).length, 1, `${path} must have one main`);
        assert.equal((html.match(/<h1\b/g) || []).length, 1, `${path} must have one h1`);
        assert.match(html, /href="#main-content"/, `${path} must have a skip link`);
        assert.match(html, /<link rel="canonical" href="https?:\/\//, `${path} must have canonical metadata`);
        assert.doesNotMatch(html, /pretendard|fonts\.googleapis\.com/i, `${path} must not load a remote font`);
        if (path === '/') {
            const services = html.match(/<h2>배우고, 쓰는 곳<\/h2>([\s\S]*?)<\/section>/)?.[1] ?? '';
            assert.match(services, /href="https:\/\/www\.youtube\.com\/@younglabor-kr"[^>]*>공식 유튜브 채널 보기/, 'home services must link directly to the official channel');
            assert.ok(services.includes(`href="${base}/services/youtube"`), 'home services must link to the channel introduction');
        }
        if (path === '/join') {
            for (const id of ['subscribe', 'member', 'school', 'support']) assert.ok(html.includes(`id="${id}"`), `join page must have #${id}`);
            assert.match(html, /name="consent"[^>]*required/, 'subscribe form must require consent');
        }
        if (path === '/club') {
            assert.doesNotMatch(html, /<iframe\b/i, 'club page must not embed the application form');
            assert.match(html, /class="sponsor-box">[\s\S]*?alt="아름다운재단"[\s\S]*?지원으로 진행됩니다\./, 'club page must credit the foundation with its logo');
            assert.equal(html.match(/class="club-status">([^<]+)</)?.[1], '2027년 모집', 'club must show the 2027 recruitment');
            const open = html.includes('href="https://zealot-survey.vercel.app/RJXag60aMfMT"');
            if (open) {
                assert.ok(html.includes('href="https://zealot-survey.vercel.app/RJXag60aMfMT"'), 'open club page must link the exact application form');
                assert.match(html, />\s*zealot-survey\.vercel\.app\s*</, 'open club page must show the form domain as visible text');
                assert.ok(html.includes('외부 서비스로 이동'), 'open club page must announce the external link');
            } else {
                assert.ok(!html.includes('zealot-survey.vercel.app'), 'closed club page must not link the application form');
                assert.ok(html.includes('소식 받기를 신청하면 모집이 열릴 때 먼저 알려 드립니다.'), 'closed club page must point to subscribe');
            }
            if (expectedClubState) {
                assert.equal(open ? 'open' : 'closed', expectedClubState, 'club recruitment state differs from CLUB_EXPECT_STATE');
            }
        }
    }
})().catch((error) => { console.error(error); process.exit(1); });
