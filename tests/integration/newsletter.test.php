<?php
// 소식 받기 이중 동의·횟수 제한. 전용 _test DB를 만들고 지운다(미리보기 DB를 건드리지 않음)
require __DIR__.'/../support/renewal.php';
require __DIR__.'/../../includes/RenewalMigration.php';
require __DIR__.'/../../includes/NewsletterService.php';
$name='younglabor_newsletter_test';
$server=new PDO('mysql:host=127.0.0.1;port='.(getenv('TEST_DB_PORT') ?: '33317').';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS $name");$server->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
putenv("TEST_DB_NAME=$name");
try {
 $p=renewalTestPdo();
 $p->exec("CREATE TABLE inquiries(id INT AUTO_INCREMENT PRIMARY KEY,inquiry_type VARCHAR(30) NOT NULL DEFAULT 'general',name VARCHAR(100) NOT NULL,email VARCHAR(255) NOT NULL,message TEXT NOT NULL,status VARCHAR(20) DEFAULT 'new',ip_address VARCHAR(45) NULL,user_agent VARCHAR(512) NULL,created_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $p->exec("CREATE TABLE IF NOT EXISTS renewal_migrations (name VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
 migrateNewsletter($p);migrateNewsletter($p);
 check(renewalTableExists($p,'newsletter_pending'),'pending table created idempotently');
 $mails=[];$mailOk=true;
 $svc=new NewsletterService($p,function($to,$link)use(&$mails,&$mailOk){$mails[]=[$to,$link];return $mailOk;},static fn($t)=>'https://example.org/subscribe-confirm?token='.$t);
 $listed=static fn($e)=>(int)$p->query("SELECT COUNT(*) FROM inquiries WHERE inquiry_type='newsletter' AND email=".$p->quote($e))->fetchColumn();

 // 1) 신청 → 확인 메일만, 명부에는 없음
 $r=$svc->request(['email'=>'a@example.org','consent'=>'yes'],'203.0.113.1');
 check($r['status']===200 && count($mails)===1 && $mails[0][0]==='a@example.org','confirmation mail sent');
 check($listed('a@example.org')===0,'not listed before confirmation');
 check($p->query("SELECT COUNT(*) FROM newsletter_pending WHERE token_hash IS NOT NULL")->fetchColumn()==1,'token stored as hash');
 preg_match('/token=([a-f0-9]{64})/',$mails[0][1],$m);$token=$m[1];
 check(!$p->query("SELECT COUNT(*) FROM newsletter_pending WHERE token_hash=".$p->quote($token))->fetchColumn(),'raw token not stored');

 // 2) 확인 → 명부에 한 번, 토큰 재사용 불가
 check($svc->confirm($token)['ok'] && $listed('a@example.org')===1,'listed after confirmation');
 check(!$svc->confirm($token)['ok'] && $listed('a@example.org')===1,'token single use');
 check(!$svc->confirm('nope')['ok'],'malformed token rejected');

 // 3) 이미 명부에 있으면 같은 안내, 메일은 안 보냄
 $before=count($mails);$r=$svc->request(['email'=>'a@example.org','consent'=>'yes'],'203.0.113.2');
 check($r['status']===200 && $r['body']['message']===NewsletterService::SENT_MESSAGE && count($mails)===$before,'subscribed email gets same answer without mail');

 // 4) 같은 이메일 하루 3통까지만
 $before=count($mails);for($i=0;$i<5;$i++)$svc->request(['email'=>'victim@example.org','consent'=>'yes'],'198.51.100.'.$i);
 check(count($mails)-$before===NewsletterService::EMAIL_LIMIT_PER_DAY,'per-email mail cap');
 // 4-1) 한 받은편지함으로 가는 별칭(+꼬리표·대소문자·Gmail 점)은 같은 한도를 나눠 쓴다
 $before=count($mails);foreach(['al+1@example.org','AL+2@example.org','al@example.org','al+3@example.org'] as $i=>$e)$svc->request(['email'=>$e,'consent'=>'yes'],'198.51.101.'.$i);
 check(count($mails)-$before===NewsletterService::EMAIL_LIMIT_PER_DAY,'alias spellings share the per-recipient cap');
 $before=count($mails);foreach(['g.u.y@gmail.com','guy+x@googlemail.com','GUY@gmail.com','gu.y+z@gmail.com'] as $i=>$e)$svc->request(['email'=>$e,'consent'=>'yes'],'198.51.102.'.$i);
 check(count($mails)-$before===NewsletterService::EMAIL_LIMIT_PER_DAY,'gmail dot/googlemail aliases share the cap');
 check(NewsletterService::recipientKey('A.B+tag@Example.org')==='a.b@example.org' && NewsletterService::recipientKey('a.b+t@googlemail.com')==='ab@gmail.com','recipient key');

 // 5) 같은 IP 1시간 5회 넘으면 429
 $codes=[];for($i=0;$i<7;$i++)$codes[]=$svc->request(['email'=>"ip$i@example.org",'consent'=>'yes'],'192.0.2.9')['status'];
 check(array_slice($codes,0,5)===[200,200,200,200,200] && $codes[5]===429 && $codes[6]===429,'per-IP rate limit: '.implode(',',$codes));

 // 6) 동의 없거나 메일 실패
 check($svc->request(['email'=>'b@example.org'],'192.0.2.50')['status']===400,'consent required');
 $mailOk=false;$r=$svc->request(['email'=>'c@example.org','consent'=>'yes'],'192.0.2.51');
 check($r['status']===503 && !$p->query("SELECT COUNT(*) FROM newsletter_pending WHERE email='c@example.org' AND token_hash IS NOT NULL")->fetchColumn(),'failed mail leaves no usable token');

 // 7) 만료된 토큰
 $mailOk=true;$svc->request(['email'=>'old@example.org','consent'=>'yes'],'192.0.2.60');preg_match('/token=([a-f0-9]{64})/',end($mails)[1],$m);
 $p->exec("UPDATE newsletter_pending SET created_at=NOW()-INTERVAL 49 HOUR WHERE email='old@example.org'");
 check(!$svc->confirm($m[1])['ok'] && $listed('old@example.org')===0,'expired token rejected');
 // 8) 한도 자리는 메일을 보내기 전에 잠금 안에서 잡고, 메일을 보내는 동안에는 잠금을 놓는다
 $other=renewalTestPdo();$seen=null;
 $svc2=new NewsletterService($p,function($to,$link)use($p,$other,&$seen){$seen=[(int)$p->query("SELECT COUNT(*) FROM newsletter_pending WHERE email='race@example.org' AND token_hash IS NOT NULL")->fetchColumn(),(int)$other->query("SELECT GET_LOCK('younglabor_newsletter',0)")->fetchColumn()];$other->query("SELECT RELEASE_LOCK('younglabor_newsletter')")->fetchAll();return true;},static fn($t)=>'https://example.org/c?token='.$t);
 $svc2->request(['email'=>'race@example.org','consent'=>'yes'],'192.0.2.70');
 check($seen===[1,1],'slot reserved before mail, lock released during send');
 // 다른 요청이 잠금을 쥐고 있으면 기다렸다가(최대 5초) 못 얻으면 메일 없이 503
 $other->query("SELECT GET_LOCK('younglabor_newsletter',0)")->fetchAll();$before=count($mails);
 $r=$svc->request(['email'=>'locked@example.org','consent'=>'yes'],'192.0.2.71');
 $c=$svc->confirm(str_repeat('a',64));
 $other->query("SELECT RELEASE_LOCK('younglabor_newsletter')")->fetchAll();
 check($r['status']===503 && count($mails)===$before && !$c['ok'],'serialized: no mail without lock');

 // 9) 같은 이메일의 링크 두 개를 차례로 눌러도 명부에는 한 번, 두 번째 링크는 무효
 $mails=[];$svc->request(['email'=>'twice@example.org','consent'=>'yes'],'192.0.2.80');$svc->request(['email'=>'twice@example.org','consent'=>'yes'],'192.0.2.81');
 preg_match('/token=([a-f0-9]{64})/',$mails[0][1],$t1);preg_match('/token=([a-f0-9]{64})/',$mails[1][1],$t2);
 check($svc->confirm($t1[1])['ok'] && !$svc->confirm($t2[1])['ok'] && $listed('twice@example.org')===1,'one listing per email');

 // 10) 만료 기록 정리는 새 신청 없이도 돈다(공개 방문·관리 화면에서 부르는 함수)
 $p->exec("INSERT INTO newsletter_pending(email,token_hash,ip_hash,created_at) VALUES ('stale@example.org',NULL,'".str_repeat('b',64)."',NOW()-INTERVAL 4 DAY)");
 NewsletterService::purgeExpired($p);
 check(!(int)$p->query("SELECT COUNT(*) FROM newsletter_pending WHERE email='stale@example.org'")->fetchColumn() && (int)$p->query("SELECT COUNT(*) FROM newsletter_pending WHERE email='race@example.org'")->fetchColumn()===1,'purge removes only records older than 3 days');
 $p->exec('RENAME TABLE newsletter_pending TO newsletter_pending_off');NewsletterService::purgeExpired($p);$p->exec('RENAME TABLE newsletter_pending_off TO newsletter_pending');
 check(true,'purge tolerates missing table');
 echo "PASS newsletter double opt-in and rate limits\n";
} finally { $server->exec("DROP DATABASE IF EXISTS $name"); }
