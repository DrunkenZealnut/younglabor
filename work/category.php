<?php
// 하는 일 3분류 상세(/work/content, /work/school, /work/voice). 내용은 includes/Plan2027.php
require_once __DIR__.'/../includes/PublicContent.php';require_once __DIR__.'/../includes/Plan2027.php';
$slug=requestText('slug');$categories=siteWorkCategories();$c=$categories[$slug]??null;
if(!$c){http_response_code(404);startPublicPage('work','페이지를 찾을 수 없습니다','주소를 확인해 주세요.','work');renderPageIntro('안내','페이지를 찾을 수 없습니다.','주소를 확인하거나 메뉴에서 필요한 내용을 찾아 주세요.');endPublicPage();exit;}
// 첫 화면 카드 제목(cardTitle)이 따로 있으면 분류 설명 앞에 붙인다
$intro=isset($c['cardTitle'])?$c['cardTitle'].' '.$c['summary']:$c['summary'];
startPublicPage('work',$c['title'],$intro,'work/'.$slug);
renderPageIntro($c['number'].' · '.$c['verb'],$c['title'],$intro);
?>
<section class="section"><div class="container">
<nav class="work-tabs" aria-label="하는 일 분류"><a href="<?php echo publicEscape(url('work')); ?>">전체</a><?php foreach($categories as $key=>$item): ?><a href="<?php echo publicEscape(url('work/'.$key)); ?>"<?php echo $key===$slug?' aria-current="page"':''; ?>><?php echo publicEscape($item['number'].' '.$item['title']); ?></a><?php endforeach; ?></nav>
<ol class="unit-flow unit-flow-<?php echo publicEscape($slug); ?>">
<?php foreach($c['units'] as $i=>$u): ?>
 <li class="unit-step"><span class="unit-index"><?php echo sprintf('%02d',$i+1); ?></span><div><p class="when-label"><?php if(str_contains($u['when'],'2027')) renderUpcomingIcon(); ?><?php echo publicEscape($u['when']); ?></p><h2><?php echo publicEscape($u['title']); ?></h2><p><?php echo publicEscape($u['body']); ?></p><?php if($u['links']): ?><p class="unit-links"><?php foreach($u['links'] as $link): $external=str_starts_with($link['href'],'https://'); ?><a class="arrow-link" href="<?php echo publicEscape(planHref($link['href'])); ?>"><?php echo publicEscape($link['label']); ?> <span aria-hidden="true"><?php echo $external?'↗':'→'; ?></span><?php if($external): ?><span class="sr-only">(외부 사이트)</span><?php endif; ?></a><?php endforeach; ?></p><?php endif; ?></div></li>
<?php endforeach; ?>
</ol>
</div></section>
<section class="section section-alt"><div class="container split-intro"><h2 class="section-title section-title-lg">함께하고 싶다면</h2><div><p>일정이 열리면 소식 받기로 먼저 알려 드립니다. 학교·기관 협력은 바로 제안해 주세요.</p><div class="hero-actions"><a class="btn-cta" href="<?php echo publicEscape(url('join').'#subscribe'); ?>">소식 받기 ↗</a><a class="btn-cta btn-secondary" href="<?php echo publicEscape(url('join').'#school'); ?>">협력 제안</a></div></div></div></section>
<?php endPublicPage(); ?>
