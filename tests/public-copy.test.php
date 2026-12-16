<?php
$home=file_get_contents(__DIR__.'/../index.php');
$last=-1;
// 첫 화면 순서: 첫 장면 → 만든다·만난다·바꾼다 → 지금 참여 → 서비스 → 새 소식 → 소식 받기·문의 (올해 일정 도식과 지원사업 소개는 12-17에 뺐다)
foreach(['renewal-hero','renderDirectionGrid()','siteParticipation()','siteServices()','<h2>새 소식','renderSubscribeForm(','contact-form'] as $copy){$at=strpos($home,$copy);if($at===false || $at<=$last){fwrite(STDERR,"홈 순서가 다릅니다: $copy\n");exit(1);}$last=$at;}
foreach(['renderTimeline2027','올해의 흐름','partners-home','인큐베이팅'] as $gone)if(str_contains($home,$gone)){fwrite(STDERR,"홈에서 뺀 구역이 남아 있습니다: $gone\n");exit(1);}
if(str_contains($home,'준비 중')){fwrite(STDERR,"홈에 '준비 중' 표시가 남아 있습니다.\n");exit(1);}

// 첫 장면: h1 하나, 반도체고·직업계고가 앞에, 9.5%, 버튼 두 개(소식 받기 → /join#subscribe, 청쎈이 하는 일 → /work)
require_once __DIR__.'/../config.php';require_once __DIR__.'/../includes/Plan2027.php';
if(!preg_match('/<section class="renewal-hero">.*?<\/section>/s',$home,$heroSource)){fwrite(STDERR,"홈 히어로 섹션을 찾지 못했습니다.\n");exit(1);}
$mission=siteMission();$stat=$mission['stat'];ob_start();eval('?>'.$heroSource[0]);$hero=ob_get_clean();
if(substr_count($hero,'<h1')!==1){fwrite(STDERR,"히어로 h1은 하나여야 합니다.\n");exit(1);}
if(!str_contains($hero,'반도체고·직업계고') || !str_contains($hero,'9.5%')){fwrite(STDERR,"히어로에 대상·9.5%가 없습니다.\n");exit(1);}
foreach([[url('join').'#subscribe','소식 받기'],[url('work'),'청쎈이 하는 일']] as [$href,$label]){
    preg_match_all('/<a\b[^>]*\bhref="([^"]*)"[^>]*>(.*?)<\/a>/s',$hero,$links,PREG_SET_ORDER);
    $found=false;foreach($links as $link){if(html_entity_decode($link[1],ENT_QUOTES,'UTF-8')===$href && str_contains(strip_tags($link[2]),$label))$found=true;}
    if(!$found){fwrite(STDERR,"히어로 버튼이 없습니다: {$label} → {$href}\n");exit(1);}
}
