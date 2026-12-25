<?php
// 노동인권 지도 외부 홈페이지 붙이기 테스트(/map/embed-test). 검색엔진 노출을 막고 외부 사이트 본문 맥락을 재현한다.
require_once __DIR__ . '/../includes/LaborMap.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/WorkPresenter.php';

$regions = laborMapRegions();
$topics = laborMapTopics();
$orgTypes = laborMapOrgTypes();
$escape = 'publicEscape';

$localEmbedUrl = url('map/embed');
$localMapUrl = url('map');
$localWidgetUrl = assetUrl('assets/js/labor-map-widget.js');
$prodEmbedUrl = 'https://younglabor.kr/map/embed';
$prodMapUrl = 'https://younglabor.kr/map';
$prodWidgetUrl = 'https://younglabor.kr/assets/js/labor-map-widget.js';

$currentPage = 'map';
$pageUrl = url('map/embed-test');
$pageTitle = '노동인권 지도 외부 붙이기 테스트 - ' . $site['name'];
$pageDescription = '다른 단체·기관 홈페이지 본문에 내 곁의 노동인권 지도 위젯과 iframe 코드를 붙여 넣었을 때 화면 폭·필터·자동 높이 조절을 시험하는 페이지입니다.';
$pageStylesheet = 'assets/css/labor-map-embed-test.css';
$pageRobots = 'noindex, nofollow';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: frame-ancestors 'self'");
require __DIR__ . '/../includes/header.php';
?>
<div class="embed-test" data-embed-test
    data-local-embed-url="<?php echo $escape($localEmbedUrl); ?>"
    data-local-map-url="<?php echo $escape($localMapUrl); ?>"
    data-local-widget-url="<?php echo $escape($localWidgetUrl); ?>"
    data-prod-embed-url="<?php echo $escape($prodEmbedUrl); ?>"
    data-prod-map-url="<?php echo $escape($prodMapUrl); ?>"
    data-prod-widget-url="<?php echo $escape($prodWidgetUrl); ?>">
    <section class="embed-test-hero" aria-labelledby="embed-test-title">
        <div class="container embed-test-hero-inner">
            <nav class="embed-test-nav" aria-label="노동인권 지도 이동">
                <a href="<?php echo $escape(url('map')); ?>"><span aria-hidden="true">←</span> 지도로 돌아가기</a>
                <a href="<?php echo $escape(url('map') . '#map-embed-builder'); ?>">삽입 코드 만들기 <span aria-hidden="true">↗</span></a>
                <a href="<?php echo $escape(url('map/guide')); ?>">붙이는 방법 매뉴얼 <span aria-hidden="true">↗</span></a>
            </nav>
            <h1 id="embed-test-title">외부 홈페이지<br>지도 붙이기 테스트</h1>
            <p class="embed-test-lead">다른 단체·기관 홈페이지 안내 글 본문에 노동인권 지도를 넣었을 때 어떻게 보이고 높이가 조절되는지 바로 시험합니다. 이 페이지는 검색엔진에 노출되지 않습니다.</p>
        </div>
    </section>

    <section class="embed-test-workbench" aria-labelledby="embed-controls-title">
        <div class="container">
            <h2 id="embed-controls-title" class="sr-only">삽입 테스트 설정</h2>

            <div class="embed-control-block">
                <div class="embed-control-head">
                    <h3>빠른 옵션 프리셋</h3>
                    <p>자주 쓰는 지역·상담 분야·방문 확인 조건을 한 번에 적용해 봅니다.</p>
                </div>
                <div class="embed-preset-row" role="group" aria-label="옵션 프리셋">
                    <button type="button" class="embed-chip" data-test-preset="default" aria-pressed="true">기본 (전국)</button>
                    <button type="button" class="embed-chip" data-test-preset="seoul" aria-pressed="false">서울</button>
                    <button type="button" class="embed-chip" data-test-preset="gyeonggi" aria-pressed="false">경기</button>
                    <button type="button" class="embed-chip" data-test-preset="wages" aria-pressed="false">임금체불</button>
                    <button type="button" class="embed-chip" data-test-preset="injury" aria-pressed="false">산재·안전</button>
                    <button type="button" class="embed-chip" data-test-preset="visit" aria-pressed="false">방문 확인만 보기</button>
                    <button type="button" class="embed-chip" data-test-preset="seoul-list" aria-pressed="false">서울 · 임금체불 · 목록</button>
                </div>
                <div class="embed-filter-grid">
                    <div>
                        <label for="test-region">시·도</label>
                        <select id="test-region" data-test-region>
                            <option value="">전국</option>
                            <?php foreach ($regions as $code => $region): ?>
                            <option value="<?php echo $escape((string) $code); ?>"><?php echo $escape($region['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="test-topic">상담 분야</label>
                        <select id="test-topic" data-test-topic>
                            <option value="">모든 상황</option>
                            <?php foreach ($topics as $code => $topic): ?>
                            <option value="<?php echo $escape($code); ?>"><?php echo $escape($topic); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="test-org">기관 성격</label>
                        <select id="test-org" data-test-org>
                            <option value="">전체 성격</option>
                            <?php foreach ($orgTypes as $code => $type): ?>
                            <option value="<?php echo $escape($code); ?>"><?php echo $escape($type['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="test-view">첫 화면</label>
                        <select id="test-view" data-test-view>
                            <option value="map">지도와 기관</option>
                            <option value="list">기관 목록</option>
                        </select>
                    </div>
                    <div class="embed-checkbox-cell">
                        <label class="embed-checkbox-label"><input type="checkbox" data-test-visit> 방문 확인만 보기</label>
                    </div>
                </div>
            </div>

            <div class="embed-control-grid">
                <div class="embed-control-block">
                    <h3>삽입 방식</h3>
                    <div class="embed-toggle-row" role="group" aria-label="삽입 방식 선택">
                        <button type="button" class="embed-chip" data-test-format="widget" aria-pressed="true">높이 자동 조절 위젯 (&lt;script&gt;)</button>
                        <button type="button" class="embed-chip" data-test-format="iframe" aria-pressed="false">반응형 iframe (고정 720px)</button>
                    </div>
                </div>

                <div class="embed-control-block">
                    <h3>삽입 원본 주소</h3>
                    <div class="embed-toggle-row" role="group" aria-label="삽입 원본 주소 선택">
                        <button type="button" class="embed-chip" data-test-origin="local" aria-pressed="true">현재 서버</button>
                        <button type="button" class="embed-chip" data-test-origin="prod" aria-pressed="false">운영 (https://younglabor.kr)</button>
                    </div>
                </div>
            </div>

            <div class="embed-control-block">
                <div class="embed-control-head">
                    <h3>외부 페이지 본문 폭 전환</h3>
                    <p>좁은 모바일 화면부터 데스크톱 본문 폭까지 줄여 보며 가로 넘침과 자동 높이를 확인합니다.</p>
                </div>
                <div class="embed-toggle-row" role="group" aria-label="컨테이너 폭 전환">
                    <button type="button" class="embed-chip" data-test-width="360px" aria-pressed="false">모바일 360px</button>
                    <button type="button" class="embed-chip" data-test-width="390px" aria-pressed="false">모바일 390px</button>
                    <button type="button" class="embed-chip" data-test-width="768px" aria-pressed="false">태블릿 768px</button>
                    <button type="button" class="embed-chip" data-test-width="960px" aria-pressed="true">데스크톱 본문 960px</button>
                    <button type="button" class="embed-chip" data-test-width="100%" aria-pressed="false">전체 폭</button>
                </div>
            </div>

            <dl class="embed-telemetry" aria-label="현재 삽입 상태">
                <div>
                    <dt>삽입 방식</dt>
                    <dd data-telemetry-mode>높이 자동 조절 위젯</dd>
                </div>
                <div>
                    <dt>컨테이너 폭</dt>
                    <dd data-telemetry-width>데스크톱 본문 960px</dd>
                </div>
                <div>
                    <dt>프레임 높이</dt>
                    <dd data-telemetry-height data-height-state="waiting">자동 조절 대기 중 (기본 720px)</dd>
                </div>
                <div class="embed-telemetry-url">
                    <dt>삽입 원본 주소</dt>
                    <dd><code data-telemetry-url><?php echo $escape($localEmbedUrl . '?view=map'); ?></code></dd>
                </div>
            </dl>

            <section class="embed-paste-panel" aria-labelledby="embed-paste-title">
                <div class="embed-control-head">
                    <h3 id="embed-paste-title">복사한 코드 직접 붙여넣기 시험</h3>
                    <p><a href="<?php echo $escape(url('map') . '#map-embed-builder'); ?>">지도 하단 코드 생성기</a>에서 복사한 HTML 스니펫을 그대로 붙여 넣어 동작을 확인합니다.</p>
                </div>
                <label for="embed-snippet-input" class="sr-only">복사한 HTML 삽입 코드</label>
                <textarea id="embed-snippet-input" data-snippet-input rows="4" spellcheck="false" placeholder='<iframe src="https://younglabor.kr/map/embed?region=11&amp;view=map" title="내 곁의 노동인권 지도" width="100%" height="720" loading="lazy" style="display:block;width:100%;border:0"></iframe>&#10;<script src="https://younglabor.kr/assets/js/labor-map-widget.js" async></script>'></textarea>
                <div class="embed-paste-actions">
                    <button type="button" class="embed-btn embed-btn-primary" data-snippet-apply>붙여넣은 코드 적용</button>
                    <button type="button" class="embed-btn" data-snippet-load-current>현재 설정 코드 채우기</button>
                    <button type="button" class="embed-btn" data-snippet-reset>기본 위젯으로 되돌리기</button>
                </div>
                <p class="embed-paste-note">보안을 위해 현재 서버 또는 <code>https://younglabor.kr</code>의 노동인권 지도 <code>&lt;iframe&gt;</code>, <code>labor-map-widget.js</code>, 전체 지도 링크 버튼 속성만 안전하게 해석하며 임의 스크립트와 이벤트 속성은 실행하지 않습니다.</p>
                <p class="embed-snippet-status" role="status" data-snippet-status></p>
            </section>
        </div>
    </section>

    <section class="embed-stage" aria-labelledby="mock-site-heading">
        <div class="container embed-stage-bar">
            <h2 id="mock-site-heading">외부 홈페이지 본문 미리보기</h2>
            <span class="embed-stage-badge" data-stage-badge>가상 외부 사이트 · 본문 폭 960px</span>
        </div>

        <div class="embed-stage-viewport">
            <article class="mock-site" data-mock-container style="--mock-width: 960px;">
                <div class="mock-chrome" aria-hidden="true">
                    <span class="mock-chrome-label">외부 홈페이지 예시</span>
                    <span class="mock-chrome-url">partner-center.example/guides/labor-help</span>
                </div>
                <header class="mock-site-header">
                    <div class="mock-site-brand">OO지역 청년지원센터</div>
                    <ul class="mock-site-menu" aria-hidden="true">
                        <li>센터 소개</li>
                        <li class="is-current">생활·노동 안내</li>
                        <li>청년 프로그램</li>
                        <li>공지사항</li>
                    </ul>
                </header>
                <div class="mock-article">
                    <p class="mock-article-category">생활·노동 안내 · 외부 페이지 삽입 예시</p>
                    <h3 class="mock-article-title">임금체불·산재·부당해고, 우리 지역 무료 노동상담처 한눈에 찾기</h3>
                    <p class="mock-article-meta">작성일 2026.12.24 · 담당 청년권익지원팀</p>
                    <p class="mock-article-body">아르바이트나 첫 직장에서 임금이 밀렸거나 일하다 다쳤을 때 어디에 먼저 연락해야 할지 막막한 경우가 많습니다. 아래 지도에서 사는 지역이나 겪고 있는 상황을 고르면 무료로 상담받을 수 있는 공공기관·지역 노동센터·노동단체를 바로 확인할 수 있습니다.</p>

                    <div class="mock-embed-mount" data-embed-mount>
                        <iframe src="<?php echo $escape($localEmbedUrl . '?view=map'); ?>" title="내 곁의 노동인권 지도" width="100%" height="720" loading="lazy" style="display:block;width:100%;border:0"></iframe><script src="<?php echo $escape($localWidgetUrl); ?>" async></script>
                    </div>

                    <p class="mock-article-body mock-article-after">상담을 받기 전에는 근로계약서, 급여명세서, 출퇴근 기록이나 업무 지시 문자처럼 사실관계를 보여 줄 자료를 미리 모아 두면 도움이 됩니다. 위 지도는 청년노동자인권센터(청쎈)가 관리하는 전국 노동상담처 정보를 실시간으로 불러옵니다.</p>
                </div>
                <footer class="mock-site-footer">
                    <span>© OO지역 청년지원센터</span>
                    <span>외부 페이지 삽입 동작 확인용 예시 본문</span>
                </footer>
            </article>
        </div>
    </section>
</div>
<script src="<?php echo $escape(assetUrl('assets/js/labor-map-embed-test.js')); ?>" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
