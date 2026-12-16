<?php
require __DIR__.'/support/renewal.php';
$base=getenv('SITE_BASE_URL')?:'http://127.0.0.1:18763/younglabor';$html=file_get_contents($base.'/club');
check(str_contains($html,'2027년 2월 모집') && str_contains($html,'AI 바이브코딩체험단'),'club shows 2027 recruitment under the new name');
foreach(['10월 15일','9월 23일','Lovable','러버블','Claude','GPT'] as $old)check(!str_contains($html,$old),'outdated condition removed: '.$old);
check(str_contains($html,'https://zealot-survey.vercel.app/RJXag60aMfMT'),'correct club form');
echo "PASS 체험단 2027 recruitment, application\n";
