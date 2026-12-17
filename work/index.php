<?php
require_once __DIR__.'/../includes/PublicContent.php';require_once __DIR__.'/../includes/Plan2027.php';
startPublicPage('work','하는 일','노동안전보건 콘텐츠를 만들고, 학교와 청소년을 만나고, 사회에 알립니다.','work');
renderPageIntro('청쎈이 하는 일','만든다 · 만난다 · 바꾼다','노동안전보건 콘텐츠를 만들고, 학교와 청소년을 만나고, 사회에 알립니다.');
?>
<section class="section work-section"><div class="container"><?php renderDirectionGrid(); ?></div></section>
<?php endPublicPage(); ?>
