<?php
require_once __DIR__.'/includes/PublicCards.php';require_once __DIR__.'/includes/PageTracker.php';require_once __DIR__.'/includes/Plan2027.php';require_once __DIR__.'/includes/Services.php';PageTracker::track('홈');
// 첫 화면 순서: 첫 장면 → 만든다·만난다·바꾼다 → 지금 참여 → 서비스 → 새 소식 → 소식 받기·문의 (올해 일정 도식과 지원사업 소개는 12-17에 뺐다)
$news=loadPublicSection('publicRepository','board',['home_featured'=>1],1,3);
$mission=siteMission();$stat=$mission['stat'];
$youtube = siteService('youtube');
startPublicPage('home','청쎈 · 청년노동자인권센터',$mission['lead'],'');
?>
<section class="renewal-hero"><div class="container hero-layout"><div class="hero-copy"><h1><?php echo nl2br(publicEscape($mission['title']),false); ?></h1><p class="hero-lead"><?php echo publicEscape($mission['lead']); ?></p><p class="hero-scope"><?php echo publicEscape($mission['scope']); ?></p><div class="hero-actions"><a class="btn-cta" href="<?php echo publicEscape(url('join').'#subscribe'); ?>">소식 받기 <span aria-hidden="true">↗</span></a><a class="btn-cta btn-secondary" href="<?php echo publicEscape(url('work')); ?>">청쎈이 하는 일</a></div></div>
<div class="hero-stat" data-stat-carousel role="region" aria-roledescription="carousel" aria-label="2026 기초연구 핵심 수치"><div class="hero-stat-slides" aria-live="off"><?php foreach(array_merge([$stat],$mission['stats']) as $i=>$s): ?><div class="hero-stat-slide" role="group" aria-roledescription="slide" aria-label="<?php echo ($i+1).' / '.(count($mission['stats'])+1); ?>"<?php echo $i?' hidden':''; ?>><span class="hero-stat-value"><?php echo publicEscape($s['value']); ?></span><span class="hero-stat-label"><?php echo publicEscape($s['label']); ?></span></div><?php endforeach; ?></div><div class="hero-stat-dots" hidden><?php foreach(array_merge([$stat],$mission['stats']) as $i=>$s): ?><button type="button" aria-label="<?php echo ($i+1); ?>번째 수치 보기: <?php echo publicEscape($s['value']); ?>"<?php echo $i?'':' aria-current="true"'; ?>></button><?php endforeach; ?></div><a class="hero-stat-source" href="<?php echo publicEscape(url($stat['href'])); ?>"><?php echo publicEscape($stat['source']); ?> · 보고서 보기 <span aria-hidden="true">↗</span></a></div></div></div></section>
<section class="section"><div class="container"><div class="section-heading"><div><h2>만든다 · 만난다 · 바꾼다</h2></div><a class="arrow-link" href="<?php echo publicEscape(url('work')); ?>">하는 일 전체 보기 ↗</a></div><?php renderDirectionGrid(); ?></div></section>
<section class="section"><div class="container"><div class="section-heading"><div><h2>함께할 자리</h2></div><a class="arrow-link" href="<?php echo publicEscape(url('join')); ?>">함께하기 ↗</a></div><ul class="join-grid"><?php foreach(siteParticipation() as $item): ?><li><p class="when-label"><?php if(!empty($item['whenUpcoming'])) renderUpcomingIcon(); ?><?php echo publicEscape($item['when']); ?></p><h3><?php echo publicEscape($item['title']); ?></h3><p><?php echo publicEscape($item['who']); ?></p><a class="arrow-link" href="<?php echo publicEscape(planHref($item['href'])); ?>"><?php echo publicEscape($item['label']); ?> <span aria-hidden="true">→</span></a></li><?php endforeach; ?></ul></div></section>
<section class="section section-alt">
    <div class="container">
        <div class="section-heading">
            <div>
                <h2>배우고, 쓰는 곳</h2>
                <?php if (!empty($youtube['primary'])): ?>
                <a class="arrow-link" href="<?php echo serviceEscape($youtube['primary']['url']); ?>"><?php echo serviceEscape($youtube['primary']['label']); ?><?php echo serviceExternalMark(); ?></a>
                <?php endif; ?>
            </div>
            <a class="arrow-link" href="<?php echo publicEscape(url('services')); ?>">서비스 전체 보기 ↗</a>
        </div>
        <ul class="service-strip">
            <?php foreach (siteServices() as $service): ?>
            <li><a href="<?php echo serviceEscape(serviceUrl($service)); ?>">
                <?php renderServiceIcon($service, 48); ?>
                <strong><?php echo serviceEscape($service['name']); ?></strong>
                <span><?php echo serviceEscape(serviceIsUpcoming($service) ? serviceOpensLabel($service) : siteServiceTypes()[$service['type']]['label']); ?></span>
            </a></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<section class="section"><div class="container"><div class="section-heading"><div><h2>새 소식</h2></div><a class="arrow-link" href="<?php echo publicEscape(url('board')); ?>">소식 모두 보기 ↗</a></div><?php if($news['rows']): ?><div class="content-grid"><?php foreach($news['rows'] as $p)renderPublicCard($p); ?></div><?php else: ?><p class="news-empty"><?php echo $news['unavailable']?'소식을 불러오지 못했습니다. 잠시 후 다시 확인해 주세요.':'공개된 소식을 준비하고 있습니다. 청쎈이 하는 일은 하는 일에서 확인하세요.'; ?></p><?php endif; ?></div></section>
<section class="section contact-renewal" id="contact"><div class="container contact-layout"><div><p class="eyebrow">소식 받기 · 문의</p><h2>청쎈 소식을<br>먼저 받아 보세요.</h2><p>새 교과서, 체험단 모집, 강좌 소식을 이메일로 보내 드립니다.</p><?php renderSubscribeForm('home-subscribe'); ?><p class="contact-aside">질문·제안은 문의 폼이나 <a class="contact-email" href="mailto:admin@younglabor.kr">admin@younglabor.kr</a>로 보내 주세요.</p></div><form id="contact-form" action="<?php echo publicEscape(url('api/contact.php')); ?>" method="post"><div class="form-group"><label for="inquiry_type">문의 유형 <span>(필수)</span></label><select id="inquiry_type" name="inquiry_type" required><option value="general">일반 문의</option><option value="education">교육·자료</option><option value="cooperation">학교·지역 협력</option><option value="participation">프로그램 참여</option></select></div><div class="contact-form-row"><div class="form-group"><label for="name">이름 <span>(선택)</span></label><input id="name" name="name" maxlength="100" autocomplete="name"></div><div class="form-group"><label for="email">답변받을 이메일 <span>(필수)</span></label><input id="email" name="email" type="email" maxlength="254" autocomplete="email" required></div></div><div class="form-group"><label for="message">문의 내용 <span>(필수)</span></label><textarea id="message" name="message" maxlength="3000" rows="5" required></textarea></div><p class="contact-privacy">문의는 공개되지 않습니다. 답변을 위해 이메일과 내용을 사용합니다. <a href="<?php echo publicEscape(url('privacy')); ?>">개인정보 안내</a></p><div id="contact-result" role="status" aria-live="polite" tabindex="-1"></div><button class="btn-cta" type="submit">문의 보내기 ↗</button></form></div></section>
<script src="<?php echo publicEscape(assetUrl('assets/js/contact.js')); ?>" defer></script>
<script src="<?php echo publicEscape(assetUrl('assets/js/subscribe.js')); ?>" defer></script>
<script src="<?php echo publicEscape(assetUrl('assets/js/stat-carousel.js')); ?>" defer></script>
<?php endPublicPage(); ?>
