<?php
// AI 바이브코딩체험단(옛 바이브코딩동아리). 이름·일정·인원은 2027 신청서 기준으로 코드에 두고,
// 신청서 주소·접수 여부·참가비·문의는 관리자 화면의 프로그램(vibecoding-club)에서 읽는다.
require_once __DIR__.'/includes/PublicCards.php';
$r=loadPublicWork(static fn($repo)=>$repo->findProgram('vibecoding-club'));$club=$r['data']??[];
$name='AI 바이브코딩체험단';$summary='청소년이 바이브코딩으로 일상의 문제부터 전공교과서 학습까지, 필요한 것을 직접 만듭니다.';
startPublicPage('work',$name,$summary,'club');
$clubOpen=$club && programAcceptsApplications($club);renderPageIntro('② 학교와 청소년 만나기',$name,$summary);
?>
<section class="section"><div class="container club-intro"><div><span class="club-status"><?php echo publicEscape(CLUB_RECRUITMENT_LABEL); ?></span><h2>나에게 필요한 것,<br>내가 직접 만듭니다.</h2><div class="plain-content"><p>AI에게 말로 설명하며 앱과 도구를 만드는 바이브코딩을 체험합니다. 스스로 풀어 보는 경험으로 자신감을 키우고, 안전을 주제로 만든 결과물을 학교 안에서 나눕니다.</p></div></div><div class="club-art" aria-hidden="true"><span>&lt; idea /&gt;</span><strong>말하고.<br>만들고.<br>바꾸고.</strong><span>&lt; your app /&gt;</span></div></div></section>
<section class="section section-alt"><div class="container"><ol class="year-flow year-flow-club"><li><strong>모집</strong><ul><li>학생 10명 모집</li><li>자율동아리 신청</li></ul></li><li><strong>3~12월</strong><ul><li>체험단 활동</li><li>필요한 것 직접 만들기</li></ul></li><li><strong>학교 안</strong><ul><li>안전을 주제로 만든 결과물 나누기</li></ul></li></ol></div></section>
<section class="section"><div class="container split-intro"><h2 class="section-title">누가, 어떻게<br>참여하나요</h2><dl class="club-facts"><div><dt>대상</dt><dd>청소년</dd></div><div><dt>인원</dt><dd>학생 10명</dd></div><div><dt>모집</dt><dd>2027년 (자율동아리 신청 포함)</dd></div><div><dt>활동</dt><dd>2027년 3~12월</dd></div><?php if(!empty($club['fee'])): ?><div><dt>참가비</dt><dd><?php echo publicEscape($club['fee']); ?></dd></div><?php endif; ?><div><dt>문의</dt><dd><a href="mailto:<?php echo publicEscape($club['contact_email']??'admin@younglabor.kr'); ?>"><?php echo publicEscape($club['contact_email']??'admin@younglabor.kr'); ?></a></dd></div></dl></div></section>
<section class="section club-apply" id="apply"><div class="container split-intro"><h2>함께 만들 준비,<br>여기서 시작해요.</h2><div>
<?php if($clubOpen): ?><p>2027년 체험단을 모집합니다. 지금 신청서를 남기면 모집이 열릴 때 먼저 연락드립니다.</p><a class="tool-link" href="<?php echo publicEscape($club['application_url']); ?>">신청서 작성하기 <span aria-hidden="true">↗</span><span class="tool-domain"><?php echo publicEscape(externalLinkHost($club['application_url'])); ?></span><span class="sr-only">외부 서비스로 이동</span></a><p>신청은 센터가 따로 만든 신청 페이지에서 받습니다. 개인정보 안내는 해당 페이지에서 확인해 주세요.</p>
<?php else: ?><p>2027년 체험단을 모집합니다. 소식 받기를 신청하면 모집이 열릴 때 먼저 알려 드립니다.</p><a class="btn-cta" href="<?php echo publicEscape(url('join').'#subscribe'); ?>">소식 받기 ↗</a><?php endif; ?>
</div></div></section>
<section class="section"><div class="container split-intro"><h2>학교에서 함께</h2><div><p>체험단을 학교 안 자율동아리로 함께 열 선생님의 협력 문의를 기다립니다.</p><a class="btn-cta btn-secondary" href="<?php echo publicEscape(url('join').'#school'); ?>">학교 협력 문의하기</a></div></div><div class="container"><div class="sponsor-box"><span>이 사업은</span><img src="<?php echo publicEscape(assetUrl('assets/images/beautiful-foundation-ci.png')); ?>" width="524" height="126" alt="아름다운재단" loading="lazy"><span>지원으로 진행됩니다.</span></div></div></section>
<?php endPublicPage(); ?>
