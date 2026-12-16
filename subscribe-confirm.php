<?php
// 소식 받기 확인 링크(/subscribe-confirm?token=…). 메일 보안 검사기가 링크를 미리 열어도 확정되지 않도록 GET은 확인 단추만 보이고, POST에서 확정한다
require_once __DIR__.'/includes/PublicContent.php';require_once __DIR__.'/includes/NewsletterService.php';
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex');
$token=isset($_POST['token'])&&is_string($_POST['token'])?$_POST['token']:requestText('token');
$result=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{$service=new NewsletterService(Database::getInstance()->getConnection(),static fn()=>false,static fn()=>'');$result=$service->confirm($token);}
 catch(Throwable $e){error_log('Subscribe confirm unavailable');http_response_code(503);$result=['ok'=>false,'message'=>'지금은 확인할 수 없습니다. 잠시 후 다시 시도해 주세요.'];}
 if(!$result['ok'] && http_response_code()===200)http_response_code(400);
}
startPublicPage('join','소식 받기 확인','청쎈 소식 받기 신청을 확인합니다.','subscribe-confirm');
renderPageIntro('소식 받기','소식 받기 확인',$result?$result['message']:'아래 단추를 눌러야 신청이 끝납니다.');
?>
<section class="section"><div class="container content-reading">
<?php if($result===null): ?><form method="post" action="<?php echo publicEscape(url('subscribe-confirm')); ?>"><input type="hidden" name="token" value="<?php echo publicEscape($token); ?>"><button class="btn-cta" type="submit">소식 받기 확인하기</button></form><p class="partners-note">직접 신청하지 않았다면 이 페이지를 닫아 주세요. 확인하지 않으면 명부에 넣지 않습니다.</p>
<?php elseif($result['ok']): ?><a class="btn-cta" href="<?php echo publicEscape(url('')); ?>">첫 화면으로 ↗</a>
<?php else: ?><a class="btn-cta" href="<?php echo publicEscape(url('join').'#subscribe'); ?>">소식 받기 다시 신청 ↗</a><?php endif; ?>
</div></section>
<?php endPublicPage(); ?>
