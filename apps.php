<?php
// 청쎈이 만든 앱 소개 (SafeCam, 기초 노동상담 — 둘 다 App Store 출시 2026.11)
// 문구는 각 앱의 스토어 설명(SafeCam docs/store/listing.ko.json, 기초 노동상담 App Store 설명)에서 확인한 내용만 쓴다.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/PageTracker.php';
PageTracker::track('앱 소개');

$apps = [
    [
        'id' => 'safecam',
        'name' => 'SafeCam',
        'icon' => 'assets/images/apps/safecam-icon.png',
        'tagline' => '작업장의 위험을 찍으면, AI가 위험 유형·등급·권고를 정리합니다.',
        'intro' => 'SafeCam은 일하는 사람이 작업 환경의 위험을 직접 기록하도록 돕는 앱입니다. 난간이 없는 곳, 바닥의 전선, 열린 개구부처럼 위험해 보이는 곳을 찍으면 AI가 분석해 리포트로 정리합니다.',
        'audience' => '작업 현장에서 위험을 발견하고 기록해 두고 싶은 노동자',
        'appStore' => 'https://apps.apple.com/kr/app/safecam/id6834228414',
        'features' => [
            ['title' => '찍고, 가리고, 보냅니다', 'body' => '사진에 사람이 찍히면 기기가 얼굴을 찾아 모자이크하고, 명찰이나 차량 번호판은 직접 가릴 수 있습니다. 가린 사진만 분석을 위해 보내집니다.'],
            ['title' => 'AI 분석 리포트', 'body' => '위험 유형, 위험 등급, 권고 사항, 참고할 산업안전보건 법령 조문을 정리하고 PDF로 만들어 공유할 수 있습니다.'],
            ['title' => '사진 없이 기록', 'body' => '촬영이 어려운 곳에서는 작업 주제별 점검표로 기억을 기록합니다. 이 기록은 서버로 보내지 않고 기기에만 남습니다.'],
            ['title' => '안전 정보 찾기', 'body' => '장비나 작업 상황으로 안전 자료를 찾고, 화학물질 이름이나 CAS 번호로 한국산업안전보건공단이 공개하는 물질안전보건자료(MSDS)의 요점을 볼 수 있습니다.'],
            ['title' => '익명으로', 'body' => '이름·연락처·위치를 받지 않습니다. 서버의 사진과 분석 결과는 7일 뒤 자동으로 지워지고, 언제든 앱에서 직접 지울 수 있습니다.'],
        ],
        'screens' => [
            ['src' => 'assets/images/apps/safecam-home.jpg', 'caption' => '홈 — 촬영, 사진 없이 기록, 장비·상황 검색'],
            ['src' => 'assets/images/apps/safecam-result.jpg', 'caption' => '분석 결과 — 위험 분류·등급·근거·권고'],
        ],
        'facts' => [
            '출시' => '2026년 11월 · App Store',
            '가격' => '무료',
            '지원 기기' => 'iPhone · iOS 16.4 이상',
            '계정' => '필요 없음 (익명 이용)',
        ],
        'notes' => [
            'AI 분석은 참고 정보이며 법적 효력이 없습니다. 작업의 안전 여부는 안전관리자의 확인이 필요합니다.',
            '자동 얼굴 인식은 작거나 옆을 본 얼굴을 놓칠 수 있으니 보내기 전에 확대해서 확인해 주세요.',
        ],
        'links' => [
            ['label' => '개인정보 처리방침', 'url' => 'https://safecam-privacy.vercel.app/'],
            ['label' => '이용약관', 'url' => 'https://safecam-privacy.vercel.app/terms'],
            ['label' => '문의·데이터 삭제 안내', 'url' => 'https://safecam-privacy.vercel.app/support'],
        ],
    ],
    [
        'id' => 'laborconsult',
        'name' => '기초 노동상담',
        'icon' => 'assets/images/apps/laborconsult-icon.png',
        'tagline' => '일하다 생긴 질문에, 법령·판례·행정해석을 근거로 답을 정리합니다.',
        'intro' => '기초 노동상담은 청년노동자인권센터가 운영하는 무료 노동법 정보 앱입니다. 임금·퇴직금·해고·연차·주휴수당·직장 내 괴롭힘처럼 일하면서 부딪히는 질문을 입력하면, AI가 근거와 함께 답변을 정리합니다.',
        'audience' => '기초 노동 문제를 확인하려는 청년노동자와 시민',
        'appStore' => 'https://apps.apple.com/kr/app/%EA%B8%B0%EC%B4%88-%EB%85%B8%EB%8F%99%EC%83%81%EB%8B%B4/id6835334701',
        'features' => [
            ['title' => 'AI 노동상담', 'body' => '질문의 쟁점을 분석해 관련 법 조문과 판례를 함께 보여 줍니다. 계산이 필요한 질문에는 계산 결과 카드가 붙습니다.'],
            ['title' => '임금 계산기 흐름도', 'body' => '통상임금, 최저임금, 연장·야간·휴일수당, 주휴수당, 연차수당, 퇴직금, 실업급여, 육아휴직급여 등 24종의 계산 과정을 단계별로 보여 줍니다. 인터넷 연결 없이도 볼 수 있습니다.'],
            ['title' => '내 기록', 'body' => '받은 답변을 이 기기에만 저장해 언제든 다시 볼 수 있습니다.'],
            ['title' => '공유와 신고', 'body' => '답변을 공유하거나, 사실과 다른 답변을 바로 신고할 수 있습니다.'],
            ['title' => '기관 안내', 'body' => '상황에 맞는 노동청·노동위원회·근로복지공단 연락처를 알려 줍니다.'],
            ['title' => '자주 묻는 질문', 'body' => '많이 묻는 노동 문제를 주제별로 모았습니다.'],
        ],
        'screens' => [
            ['src' => 'assets/images/apps/laborconsult-home.jpg', 'caption' => '상담 — 궁금한 점을 그대로 입력'],
            ['src' => 'assets/images/apps/laborconsult-answer.jpg', 'caption' => '답변 — 요건과 근거를 정리'],
            ['src' => 'assets/images/apps/laborconsult-calculators.jpg', 'caption' => '임금계산기 흐름도'],
        ],
        'facts' => [
            '출시' => '2026년 11월 · App Store',
            '가격' => '무료',
            '지원 기기' => 'iOS 15.0 이상',
            '계정' => '필요 없음',
        ],
        'notes' => [
            '답변은 AI가 생성한 일반 정보이며 법률 자문이 아닙니다. 중요한 사안은 노무사·변호사 등 전문가와 상담하세요.',
            '상담 답변을 만들기 위해 질문은 해외 AI 서비스로 전송됩니다. 처음 실행할 때 동의를 받으며, 동의하지 않아도 계산기 흐름도와 자주 묻는 질문은 이용할 수 있습니다.',
        ],
        'links' => [
            ['label' => '개인정보 처리방침', 'url' => 'https://laborconsult.vercel.app/privacy.html'],
            ['label' => '웹에서 이용하기', 'url' => 'https://laborconsult.vercel.app/'],
        ],
    ],
];

$currentPage = 'apps';
$pageTitle = '청쎈이 만든 앱 - ' . $site['name'];
$pageDescription = '작업장의 위험을 기록하는 SafeCam, 노동법 질문에 근거와 함께 답하는 기초 노동상담. 청년노동자인권센터가 만든 무료 앱을 소개합니다.';
$pageUrl = url('apps');
require_once __DIR__ . '/includes/header.php';

function appEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<section class="page-header app-page-header">
    <div class="container">
        <p class="eyebrow">청쎈이 만든 앱 · 2026.11 App Store 출시</p>
        <h1>위험은 기록하고,<br>권리는 확인하세요.</h1>
        <p class="report-lead">일터에서 생긴 질문을 혼자 끌어안지 않도록, 청년노동자인권센터가 두 개의 무료 앱을 만들었습니다. 작업장의 위험을 찍어 기록하는 <strong>SafeCam</strong>, 노동법 질문에 근거와 함께 답하는 <strong>기초 노동상담</strong>입니다.</p>
        <nav class="app-jump" aria-label="앱 바로가기">
            <?php foreach ($apps as $app): ?>
            <a href="#<?php echo appEscape($app['id']); ?>"><img src="<?php echo appEscape(assetUrl($app['icon'])); ?>" width="48" height="48" alt=""><span><?php echo appEscape($app['name']); ?></span><span aria-hidden="true">↓</span></a>
            <?php endforeach; ?>
        </nav>
    </div>
</section>

<?php foreach ($apps as $index => $app): ?>
<section class="section app-section<?php echo $index % 2 === 1 ? ' section-alt' : ''; ?>" id="<?php echo appEscape($app['id']); ?>" aria-labelledby="<?php echo appEscape($app['id']); ?>-title">
    <div class="container">
        <div class="app-intro">
            <div>
                <div class="app-title">
                    <img src="<?php echo appEscape(assetUrl($app['icon'])); ?>" width="88" height="88" alt="<?php echo appEscape($app['name']); ?> 앱 아이콘">
                    <div>
                        <p class="eyebrow">앱 <?php echo str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT); ?></p>
                        <h2 id="<?php echo appEscape($app['id']); ?>-title"><?php echo appEscape($app['name']); ?></h2>
                    </div>
                </div>
                <p class="app-tagline"><?php echo appEscape($app['tagline']); ?></p>
                <p class="app-lead"><?php echo appEscape($app['intro']); ?></p>
                <a class="btn-cta" href="<?php echo appEscape($app['appStore']); ?>">App Store에서 받기 <span aria-hidden="true">↗</span><span class="sr-only">(외부 사이트)</span></a>
            </div>
            <dl class="program-facts app-facts">
                <div><dt>누가 쓰나요</dt><dd><?php echo appEscape($app['audience']); ?></dd></div>
                <?php foreach ($app['facts'] as $label => $value): ?>
                <div><dt><?php echo appEscape($label); ?></dt><dd><?php echo appEscape($value); ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </div>

        <h3 class="app-subtitle">주요 기능</h3>
        <ol class="report-findings app-features">
            <?php foreach ($app['features'] as $featureIndex => $feature): ?>
            <li>
                <span class="report-number"><?php echo str_pad((string)($featureIndex + 1), 2, '0', STR_PAD_LEFT); ?></span>
                <h4><?php echo appEscape($feature['title']); ?></h4>
                <p><?php echo appEscape($feature['body']); ?></p>
            </li>
            <?php endforeach; ?>
        </ol>

        <h3 class="app-subtitle">화면</h3>
        <div class="app-screens">
            <?php foreach ($app['screens'] as $screen): ?>
            <figure>
                <img src="<?php echo appEscape(assetUrl($screen['src'])); ?>" width="600" height="1300" loading="lazy" decoding="async" alt="<?php echo appEscape($app['name'] . ' 화면: ' . $screen['caption']); ?>">
                <figcaption><?php echo appEscape($screen['caption']); ?></figcaption>
            </figure>
            <?php endforeach; ?>
        </div>

        <div class="app-notes">
            <div class="notice-panel">
                <?php foreach ($app['notes'] as $noteIndex => $note): ?>
                <p><?php echo $noteIndex === 0 ? '<strong>' . appEscape($note) . '</strong>' : appEscape($note); ?></p>
                <?php endforeach; ?>
            </div>
            <ul class="app-links">
                <?php foreach ($app['links'] as $link): ?>
                <li><a href="<?php echo appEscape($link['url']); ?>"><?php echo appEscape($link['label']); ?> <span aria-hidden="true">↗</span><span class="sr-only">(외부 사이트)</span></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</section>
<?php endforeach; ?>

<section class="section report-download">
    <div class="container report-download-layout">
        <div>
            <p class="eyebrow">함께 써 주세요</p>
            <h2>두 앱 모두 무료이고,<br class="desktop-break"> 계정 없이 쓸 수 있습니다.</h2>
            <p>지금은 iPhone(App Store)에서 받을 수 있습니다. Android(Google Play) 버전은 아직 공개되지 않았습니다.</p>
            <p class="report-contact">앱을 쓰다 불편한 점이나 제안은 <a href="mailto:admin@younglabor.kr">admin@younglabor.kr</a>로 보내 주세요. 다른 온라인 도구는 <a href="<?php echo appEscape(url('tools')); ?>">온라인 도구</a>에서 볼 수 있습니다.</p>
        </div>
        <div class="app-download-list">
            <?php foreach ($apps as $app): ?>
            <a class="btn-cta" href="<?php echo appEscape($app['appStore']); ?>"><?php echo appEscape($app['name']); ?> 받기 <span aria-hidden="true">↗</span><span class="sr-only">(App Store)</span></a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
