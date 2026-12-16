<?php
require __DIR__.'/../support/renewal.php';require __DIR__.'/../../includes/WorkManager.php';
$p=renewalTestPdo();$r=new WorkRepository($p);$base=getenv('SITE_BASE_URL')?:'http://127.0.0.1:18764/younglabor';$mode=$argv[1]??'all';$club=$r->findProgram('vibecoding-club');$id=(int)$club['id'];
if(in_array($mode,['identity','all'],true)){
 $input=$r->findAdmin('program',$id);$input['slug']='other-club';$caught=false;
 try{(new WorkManager($p,$r))->save('program',$input,(int)$input['revision']);}catch(ContentValidationException $e){$caught=isset($e->errors()['slug']);}
 finally{$q=$p->prepare('UPDATE work_programs SET slug=? WHERE id=?');$q->execute(['vibecoding-club',$id]);}
 check($caught,'canonical club identity must not silently break');
}
if(in_array($mode,['home','all'],true)){
 // 2027 첫 화면은 DB의 home_featured 프로그램 카드 대신 '지금 참여할 수 있는 것'(includes/Plan2027.php)에서 체험단으로 잇는다
 check(str_contains(file_get_contents($base.'/'),'href="'.$base.'/club"'),'home links the 체험단');check(str_contains(file_get_contents($base.'/club'),'2027년 2월 모집'),'detail stays public');
}
if(in_array($mode,['funding','all'],true)){
 // 지원사업 소개 화면은 12-17에 뺐다: 옛 주소는 하는 일로 301
 $c=curl_init($base.'/work/incubating/2026');curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false]);curl_exec($c);check(curl_getinfo($c,CURLINFO_RESPONSE_CODE)===301 && curl_getinfo($c,CURLINFO_REDIRECT_URL)===$base.'/work','funding page redirects to work');curl_close($c);
 $q=$p->prepare('UPDATE work_programs SET recruitment_status=? WHERE id=?');$q->execute(['closed',$id]);
 try{check(!str_contains(file_get_contents($base.'/club'),'href="'.$club['application_url'].'"'),'closed detail removes application');}
 finally{$q->execute([$club['recruitment_status'],$id]);}
}
if($mode==='all'){
 $area=$r->findArea('education');$q=$p->prepare('UPDATE work_areas SET home_featured=0 WHERE id=?');$q->execute([$area['id']]);
 try{check(!str_contains(file_get_contents($base.'/'),'href="'.$base.'/work/areas/education"'),'home area selection respected');}
 finally{$q=$p->prepare('UPDATE work_areas SET home_featured=? WHERE id=?');$q->execute([$area['home_featured'],$area['id']]);}
 $other=$r->findAdmin('program',$id);unset($other['id']);$other['slug']='review-other-club';$other['title']='별도 동아리 검수';$other['application_url']='https://zealot-survey.vercel.app/srcqw8uVJpFR';
 $otherId=(new WorkManager($p,$r))->save('program',$other,null);
 try{$html=file_get_contents($base.'/work/programs/review-other-club');check(str_contains($html,'별도 동아리 검수') && str_contains($html,'href="'.$other['application_url'].'"'),'distinct club detail and application');}
 finally{$q=$p->prepare('DELETE FROM work_programs WHERE id=?');$q->execute([$otherId]);}
}
echo "PASS review regression: $mode\n";
