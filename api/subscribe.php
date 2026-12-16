<?php
// 소식 받기 신청: 확인 메일만 보낸다(이중 동의). 명부(문의함 inquiries, 유형 newsletter)에는 /subscribe-confirm에서 확인한 뒤 들어간다
header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']==='OPTIONS'){header('Allow: POST, OPTIONS');http_response_code(204);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['success'=>false,'message'=>'POST 요청만 허용됩니다.'],JSON_UNESCAPED_UNICODE);exit;}
require_once __DIR__.'/../config.php';require_once __DIR__.'/../includes/Database.php';require_once __DIR__.'/../includes/Mailer.php';require_once __DIR__.'/../includes/NewsletterService.php';
$contentType=$_SERVER['CONTENT_TYPE']??'';$input=str_contains($contentType,'application/json')?json_decode(file_get_contents('php://input'),true):$_POST;
if(!is_array($input)){http_response_code(400);echo json_encode(['success'=>false,'message'=>'입력 형식을 확인해 주세요.'],JSON_UNESCAPED_UNICODE);exit;}
try{
 $service=new NewsletterService(
  Database::getInstance()->getConnection(),
  static function(string $to,string $confirmUrl): bool {
   // 로컬 미리보기 전용: MAIL_LOG_ONLY=true이면 메일을 보내지 않고 확인 링크를 PHP 오류 로그에 남긴다(운영에서는 무시)
   if(isLocal() && filter_var(env('MAIL_LOG_ONLY','false'),FILTER_VALIDATE_BOOLEAN)){error_log('[newsletter-confirm-link] '.$confirmUrl);return true;}
   $mailer=new Mailer();return $mailer->isConfigured() && $mailer->send($to,'[청쎈] 소식 받기 확인',NewsletterService::confirmationMailPayload($confirmUrl));},
  static fn(string $token): string => url('subscribe-confirm').'?token='.$token
 );
 $result=$service->request($input,$_SERVER['REMOTE_ADDR']??'');
}catch(Throwable $e){error_log('Subscribe storage unavailable');$result=['status'=>503,'body'=>['success'=>false,'message'=>'신청을 처리하지 못했습니다. 잠시 후 다시 시도하거나 admin@younglabor.kr로 알려 주세요.']];}
http_response_code($result['status']);
if($result['status']===429)header('Retry-After: 3600');
echo json_encode($result['body'],JSON_UNESCAPED_UNICODE);
