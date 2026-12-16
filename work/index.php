<?php
require_once __DIR__.'/../includes/PublicContent.php';require_once __DIR__.'/../includes/Plan2027.php';
startPublicPage('work','하는 일','노동안전 콘텐츠를 만들고, 학교와 청소년을 만나고, 사회에 알립니다.','work');
renderPageIntro('청쎈이 하는 일','만든다 · 만난다 · 바꾼다','노동안전 콘텐츠를 만들고, 학교와 청소년을 만나고, 사회에 알립니다.');
?>
<section class="section work-section"><div class="container"><?php renderWorkTabs('all'); ?><?php renderDirectionGrid(); ?></div></section>
<section class="section section-alt"><div class="container"><div class="section-heading"><div><p class="eyebrow">2027 사업계획</p><h2>2027 한눈에</h2></div><a class="arrow-link" href="<?php echo publicEscape(url('join')); ?>">함께하기 ↗</a></div><?php renderTimeline2027(); ?></div></section>
<?php endPublicPage(); ?>
