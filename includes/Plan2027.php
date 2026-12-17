<?php
/**
 * 2027 사업 구조 — 첫 화면·청쎈 소개·하는 일·함께하기가 함께 쓰는 문구와 데이터.
 *
 * 근거: 「2027 공익단체인큐베이팅 연속지원 신청서」(2026-12-14)와 younglabor.kr 재구성 계획(2026-12-16).
 * 신청서에 없는 숫자·기관명·일정은 쓰지 않는다. 일정이 바뀌면 여기만 고치면 모든 화면에 반영된다.
 * 'when'은 화면의 시점 표시다('준비 중' 대신 언제인지 적는다).
 */

/** 첫 장면 문구. 대상은 반도체고·직업계고를 앞에, 제조현장 청년 전체는 그 아래에 둔다 */
function siteMission(): array
{
    return [
        'title' => "일터에 가기 전에,\n안전을 배울 권리.",
        'lead' => '청쎈은 반도체고·직업계고 학생이 안전하게 일할 권리를 가진 주체로 설 수 있도록, 노동안전보건교육을 만들고 학교와 사회에 넓힙니다.',
        // 첫 화면 히어로 문장(12-17 주인 문구). 메타 설명·청쎈 소개는 'lead'를 그대로 쓴다
        'homeLead' => '청쎈은 중소·영세 제조업 청년노동자가 안전하게 일할 수 있는 일터를 만들고자 노동안전보건교육의 제도화에 힘씁니다.',
        'scope' => '반도체고에서 시작해, 제조현장으로 가는 모든 청년에게.',
        'stat' => [
            'value' => '9.5%',
            'label' => '반도체고 전공교과서 2,055쪽 속 안전보건 표현 중 구체적 예방조치 비율',
            'source' => '2026 기초연구',
            'href' => 'research/semiconductor-textbook',
        ],
        // 첫 화면 수치 캐러셀. 첫 장은 위 'stat'. 근거는 보고서 PDF(assets/files/semiconductor-textbook-basic-research-2026.pdf)
        'stats' => [
            // PDF 25쪽: 교과서 9권 전체에서 실제 사고 사례 0건
            ['value' => '0건', 'label' => '반도체고 전공교과서 9권에 실린 실제 사고 사례'],
            // PDF 59~60쪽: 응답자 48명 중 19명(39.6%) '전혀 없었다'
            ['value' => '39.6%', 'label' => '고등학교 때 안전보건교육을 전혀 받지 못했다고 답한 반도체 공장 직업계고 출신 노동자 비율(48명 중 19명)'],
            // PDF 61쪽: 반도체·전자산업 유해요인 교육을 받았다는 응답 5명(10.4%)
            ['value' => '10.4%', 'label' => '같은 응답자 가운데 반도체·전자산업의 유해요인을 배운 적이 있다고 답한 비율(48명 중 5명)'],
        ],
    ];
}

/** 하는 일 3분류(신청서의 3개 사업활동). slug는 /work/{slug} 주소다 */
function siteWorkCategories(): array
{
    return [
        'content' => [
            'number' => '01',
            'verb' => '만든다',
            'title' => '노동안전보건 콘텐츠 만들기',
            'summary' => '교과서, 앱, 영상 등 노동안전보건 콘텐츠를 만듭니다.',
            'highlight' => '2027 상반기 온라인 교과서 공개', 'highlightUpcoming' => true,
            'highlightLink' => ['label' => '기초연구 보고서 보기', 'href' => 'research/semiconductor-textbook'],
            'units' => [
                ['title' => '온라인 노동안전보건교과서', 'when' => '2027 상반기 공개', 'body' => 'safefactory.kr을 넓혀 반도체고 학생과 교사, 노동인권교육 강사, 시민 누구나 보는 온라인 교과서로 만듭니다.', 'links' => [['label' => 'SafeFactory', 'href' => 'https://safefactory.kr/'], ['label' => '기초연구 보고서', 'href' => 'research/semiconductor-textbook']]],
                ['title' => '노동안전보건 강사 양성과정', 'when' => '2027 상반기 · 3회', 'body' => '노동인권교육 강사·활동가 10명과 기초과정을 열고, 교안팀과 함께 교안을 만듭니다.', 'links' => [['label' => '소식 받기', 'href' => 'join#subscribe']]],
                ['title' => '노동안전보건 앱', 'when' => '연중', 'body' => 'SafeCam과 기초 노동상담 앱을 현장노동자 테스터 10명과 함께 다듬습니다.', 'links' => [['label' => '앱 소개', 'href' => 'services'], ['label' => '테스터 참여', 'href' => 'join#member']]],
                ['title' => '유튜브 학습 영상', 'when' => '2027 상반기 채널 개설', 'body' => '반도체 공정과 그 안에서 일하는 사람의 안전을 잇는 학습 영상을 만듭니다.', 'links' => [['label' => '채널 안내', 'href' => 'services/youtube']]],
            ],
        ],
        'school' => [
            'number' => '02',
            'verb' => '만난다',
            'title' => '학교와 청소년 만나기',
            'cardTitle' => '교육 현장 당사자들의 이야기가 안전한 일터로 이어질 수 있도록!',
            'summary' => '교사와 학생을 학교 안팎에서 꾸준히 만납니다.',
            'highlight' => '2027년 AI 바이브코딩체험단 모집', 'highlightUpcoming' => true,
            'units' => [
                ['title' => '교사와의 협력', 'when' => '연중', 'body' => '만든 결과물을 소개하고, 학교 안 활동을 제안하며, 수업자료 제작을 돕습니다.', 'links' => [['label' => '수업자료 요청', 'href' => 'join#school']]],
                ['title' => 'AI 바이브코딩체험단', 'when' => '2027년 모집 · 3~12월', 'body' => '학생 10명이 바이브코딩으로 필요한 것을 직접 만들며 노동안전보건을 다룹니다.', 'links' => [['label' => '체험단 안내', 'href' => 'club']]],
                ['title' => '캠페인', 'when' => '연중 10회', 'body' => '학내 커피차 5회를 포함해, 교과서·앱·체험단을 들고 학교 안에서 학생을 만납니다.', 'links' => []],
                ['title' => '노동안전보건 시범교육', 'when' => '2027 하반기 · 10학급', 'body' => '학교 교과과정에 맞춘 교안으로 시범수업을 열고, 그 결과로 교안을 고칩니다.', 'links' => [['label' => '학교 협력 제안', 'href' => 'join#school']]],
            ],
        ],
        'voice' => [
            'number' => '03',
            'verb' => '바꾼다',
            'title' => '인식 개선과 제도화 모색',
            'summary' => '노동안전보건교육이 학교장의 선의가 아니라 교육과정 안에 자리 잡도록 알립니다.',
            'highlight' => '2027 하반기 「보이지 않는 청년의 노동을 보다」 1기', 'highlightUpcoming' => true,
            'units' => [
                ['title' => '「보이지 않는 청년의 노동을 보다」', 'when' => '1기 · 2027 하반기 4회', 'body' => '2026 강좌(2026.10~11, 4회)에 이어 2027 하반기에 1기를 엽니다. 온라인을 기본으로 1~2회는 직접 만납니다.', 'links' => [['label' => '2026 강좌 기록', 'href' => 'work/programs/2026-youth-labor']]],
                ['title' => '언론 기고·토론회', 'when' => '2027 하반기', 'body' => '기초연구와 교과서를 근거로 기고하고, 토론회에서 노동안전보건교육 제도화를 제안합니다.', 'links' => []],
                ['title' => '연구', 'when' => '2026.11 기초연구 보고서', 'body' => '반도체고 전공교과서의 안전보건 내용을 살핀 기초연구를 공개했습니다.', 'links' => [['label' => '보고서 보기', 'href' => 'research/semiconductor-textbook']]],
            ],
        ],
    ];
}

/** 지금 참여할 수 있는 것 */
function siteParticipation(): array
{
    return [
        ['title' => 'AI 바이브코딩체험단', 'when' => '2027년', 'whenUpcoming' => true, 'who' => '바이브코딩으로 일상의 문제부터 전공교과서 학습까지', 'href' => 'club', 'label' => '체험단 안내'],
        ['title' => '노동안전보건 강사 양성과정', 'when' => '2027 상반기', 'whenUpcoming' => true, 'who' => '직업계고 전공 특성에 맞는 안전보건교육 내용 제작을 함께합니다', 'href' => 'join#member', 'label' => '참여 안내'],
        ['title' => '앱 테스터', 'when' => '연중', 'who' => '현장에서 일하는 사람', 'href' => 'join#member', 'label' => '참여 안내'],
        ['title' => '수업자료 요청', 'when' => '연중', 'who' => '직업계고 교사', 'href' => 'join#school', 'label' => '요청하기'],
    ];
}

/** 걸어온 길 */
function siteHistory(): array
{
    return [
        ['when' => '2026.01', 'title' => '고유번호증 발급'],
        ['when' => '2026.10~11', 'title' => '「보이지 않는 청년의 노동을 보다」 2026 강좌 4회', 'href' => 'work/programs/2026-youth-labor'],
        ['when' => '2026.11', 'title' => '반도체고 노동안전교과서 기초연구 보고서', 'href' => 'research/semiconductor-textbook'],
        ['when' => '2026.11', 'title' => 'SafeCam·기초 노동상담 앱 출시', 'href' => 'services'],
    ];
}

/** 운영위원 역할(실명 없이 역할만 공개) */
function siteOperatingRoles(): array
{
    return [
        '재정·홍보',
        '노동인권교육 협력·교안·교육',
        '캠페인·단체 실무',
        '청소년 교육프로그램 기획·성장 지원',
    ];
}

/** 'join#member', 'club', 'https://…' → 화면 주소 */
function planHref(string $href): string
{
    return str_starts_with($href, 'https://') ? $href : url($href);
}

/** 옛 사업 4분류 주소 → 새 3분류 주소 */
function legacyWorkAreaTarget(string $slug): ?string
{
    return ['education' => 'work/content', 'tools' => 'work/content', 'community' => 'work/school', 'voice' => 'work/voice'][$slug] ?? null;
}

require_once __DIR__ . '/WorkPresenter.php';

/** 만든다·만난다·바꾼다 세 칸 */
function renderDirectionGrid(): void { ?>
<div class="direction-grid">
<?php foreach (siteWorkCategories() as $slug => $c): ?>
 <article class="direction-card direction-<?php echo publicEscape($slug); ?>">
  <p class="direction-verb"><span><?php echo publicEscape($c['number']); ?></span><?php echo publicEscape($c['verb']); ?></p>
  <h3><a href="<?php echo publicEscape(url('work/' . $slug)); ?>"><?php echo publicEscape($c['cardTitle'] ?? $c['title']); ?></a></h3>
  <p><?php echo publicEscape($c['summary']); ?></p>
  <div class="direction-when"><p class="when-label"><?php if (!empty($c['highlightUpcoming'])) renderUpcomingIcon(); ?><?php echo publicEscape($c['highlight']); ?></p><?php if (!empty($c['highlightLink'])): ?><a class="direction-when-link" href="<?php echo publicEscape(url($c['highlightLink']['href'])); ?>"><?php echo publicEscape($c['highlightLink']['label']); ?> <span aria-hidden="true">→</span></a><?php endif; ?></div>
  <a class="arrow-link" href="<?php echo publicEscape(url('work/' . $slug)); ?>">자세히 <span aria-hidden="true">↗</span></a>
 </article>
<?php endforeach; ?>
</div>
<?php }

/** 아직 오지 않은 일정 표시(달력 아이콘). 화면낭독기에는 '예정'으로 읽힌다. 일정이 진행 중이거나 지나면 그 항목의 highlightUpcoming을 뺀다 */
function renderUpcomingIcon(): void { ?><svg class="upcoming-icon" role="img" aria-label="예정" viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" focusable="false"><title>예정</title><rect x="2" y="3" width="12" height="11" rx="0"/><path d="M2 6.5h12M5.5 1.5v3M10.5 1.5v3"/><circle cx="10.5" cy="10.5" r=".9" fill="currentColor" stroke="none"/></svg><?php }

/** 소식 받기 폼(이메일 + 수신 동의). api/subscribe.php가 확인 메일을 보내고, /subscribe-confirm에서 확인해야 문의함(inquiries, 유형 '소식 받기') 명부에 들어간다 */
function renderSubscribeForm(string $id = 'subscribe-form'): void { ?>
<form class="subscribe-form" id="<?php echo publicEscape($id); ?>" action="<?php echo publicEscape(url('api/subscribe.php')); ?>" method="post" data-subscribe-form>
 <div class="form-group"><label for="<?php echo publicEscape($id); ?>-email">이메일 <span>(필수)</span></label><input id="<?php echo publicEscape($id); ?>-email" name="email" type="email" maxlength="254" autocomplete="email" required></div>
 <label class="consent-check"><input type="checkbox" name="consent" value="yes" required> <span>청쎈 활동 소식을 이메일로 받는 데 동의합니다. <a href="<?php echo publicEscape(url('privacy') . '#subscribe'); ?>">개인정보 안내</a></span></label>
 <p class="subscribe-note">신청하면 확인 메일을 보냅니다. 메일의 링크를 눌러야 신청이 끝납니다.</p>
 <div class="subscribe-result" role="status" aria-live="polite" tabindex="-1"></div>
 <button class="btn-cta" type="submit">소식 받기 <span aria-hidden="true">↗</span></button>
</form>
<?php }
