<?php
// 소식 받기(이메일 + 수신 동의). 문의 폼과 같은 문의함(inquiries)에 유형 'newsletter'로 저장하고 관리자 문의 화면에서 본다
header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']==='OPTIONS'){header('Allow: POST, OPTIONS');http_response_code(204);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['success'=>false,'message'=>'POST 요청만 허용됩니다.'],JSON_UNESCAPED_UNICODE);exit;}
require_once __DIR__.'/../config.php';require_once __DIR__.'/../includes/Database.php';require_once __DIR__.'/../includes/Privacy.php';require_once __DIR__.'/../includes/ContactValidation.php';
$contentType=$_SERVER['CONTENT_TYPE']??'';$input=str_contains($contentType,'application/json')?json_decode(file_get_contents('php://input'),true):$_POST;
if(!is_array($input)){http_response_code(400);echo json_encode(['success'=>false,'message'=>'입력 형식을 확인해 주세요.'],JSON_UNESCAPED_UNICODE);exit;}
$v=validateSubscribeInput($input);
if($v['errors']){http_response_code(400);echo json_encode(['success'=>false,'message'=>'입력 내용을 확인해 주세요.','errors'=>$v['errors']],JSON_UNESCAPED_UNICODE);exit;}
try{
 $pdo=Database::getInstance()->getConnection();$values=$v['values'];
 // 같은 이메일이 이미 신청했으면 다시 넣지 않는다(성공으로 안내)
 $q=$pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE inquiry_type='newsletter' AND email=?");$q->execute([$values['email']]);
 if((int)$q->fetchColumn()===0){
  $q=$pdo->prepare("INSERT INTO inquiries(inquiry_type,name,email,message,status,ip_address,user_agent,created_at) VALUES ('newsletter','',:email,:message,'new',:ip,:ua,NOW())");
  $q->execute([':email'=>$values['email'],':message'=>$values['message'],':ip'=>maskIpAddress($_SERVER['REMOTE_ADDR']??''),':ua'=>substr($_SERVER['HTTP_USER_AGENT']??'',0,512)]);
 }
}catch(Throwable $e){error_log('Subscribe storage unavailable');http_response_code(503);echo json_encode(['success'=>false,'message'=>'신청이 저장되지 않았습니다. 잠시 후 다시 시도하거나 admin@younglabor.kr로 알려 주세요.'],JSON_UNESCAPED_UNICODE);exit;}
echo json_encode(['success'=>true,'message'=>'소식 받기 신청이 접수되었습니다. 청쎈 소식을 이메일로 보내 드립니다.'],JSON_UNESCAPED_UNICODE);
