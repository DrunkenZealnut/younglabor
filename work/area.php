<?php
// 옛 사업 4분류 주소(/work/areas/*)는 2027 3분류 주소로 넘긴다
require_once __DIR__.'/../includes/PublicContent.php';require_once __DIR__.'/../includes/Plan2027.php';
$slug=requestText('slug');$target=legacyWorkAreaTarget($slug);
if($target!==null){header('Location: '.url($target),true,301);exit;}
http_response_code(404);startPublicPage('work','페이지를 찾을 수 없습니다','주소를 확인해 주세요.','work');renderPageIntro('안내','페이지를 찾을 수 없습니다.','주소를 확인하거나 메뉴에서 필요한 내용을 찾아 주세요.');
?><section class="section"><div class="container"><a class="btn-cta" href="<?php echo publicEscape(url('work')); ?>">하는 일 보기</a></div></section><?php endPublicPage(); ?>
