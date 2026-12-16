<?php
// 2026년에 한 일 소식 원고·사진·SQL 점검(사실은 2027 신청서 1214본과 기존 사이트 문구만)
require __DIR__.'/../tools/seed-history-posts.php';
require __DIR__.'/../includes/ContentPresenter.php';
function failHistory(string $m): void {fwrite(STDERR,$m."\n");exit(1);}
$root=__DIR__.'/..';
if(file_get_contents($root.'/database/migrations/20261217_seed_history_posts.sql')!==historyPostsSql()) failHistory('SQL 파일이 원고와 다릅니다. php tools/seed-history-posts.php --sql로 다시 만드세요.');
$c=historySeedPost('2026-campaign');$r=historySeedPost('textbook-research-report-2026');$y=historySeedPost('youth-labor-course-1-2026');
foreach(['여섯 번','인천 3회(9월 17일 인천반도체고 포함)','충남 2회','대구 1회'] as $fact) if(!str_contains($c['body'],$fact)) failHistory("캠페인 글에 '$fact'가 없습니다.");
// 날짜를 아는 회차는 9월 17일뿐: 다른 'N월 N일'을 쓰지 않는다
preg_match_all('/\d+월 \d+일/u',$c['body'],$days); if($days[0]!==['9월 17일']) failHistory('캠페인 글에 확인되지 않은 날짜가 있습니다: '.implode(',',$days[0]));
foreach(['9권','2,055쪽','1,207건','9.5%','86종','15장 목차(안)','https://younglabor.kr/research/semiconductor-textbook'] as $fact) if(!str_contains($r['body'],$fact)) failHistory("보고서 글에 '$fact'가 없습니다.");
foreach(['10월 14일부터 11월 4일까지','네 번','30여 명','2027년 하반기','https://younglabor.kr/work/programs/2026-youth-labor'] as $fact) if(!str_contains($y['body'].$y['summary'],$fact)) failHistory("강좌 글에 '$fact'가 없습니다.");
foreach([$c,$r,$y] as $p) { if(mb_strlen($p['title'])>160 || mb_strlen($p['summary'])>500 || !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/',$p['slug'])) failHistory('제목·요약·주소 형식: '.$p['slug']); if(str_contains($p['body'].$p['summary'],'준비 중')) failHistory("'준비 중' 표현: ".$p['slug']); }
// 사진: 4장, 대체 텍스트 4개, 장당 5MiB 이하, 촬영 정보(EXIF·GPS) 없음
$photos=glob($root.'/tools/seed-posts/2026-campaign/*.jpg');
if(count($photos)!==4 || count($c['alts'])!==4) failHistory('캠페인 사진·대체 텍스트는 4개여야 합니다.');
foreach($photos as $f){$d=file_get_contents($f); if(strlen($d)>5*1024*1024 || str_contains(substr($d,0,4096),'Exif') || str_contains($d,'GPS')) failHistory('사진 메타데이터·크기: '.basename($f));}
// 본문의 이 사이트 주소만 링크로
$html=renderPlainText("a https://younglabor.kr/research/x. b https://younglabor.kr.evil.com/p c https://evil.example/");
if(substr_count($html,'<a ')!==1 || !str_contains($html,'>https://younglabor.kr/research/x</a>.')) failHistory('본문 링크 변환이 다릅니다: '.$html);
echo "PASS history posts\n";
