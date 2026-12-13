<?php
// Value: protects=게시 API는 서명·시각·nonce를 모두 통과한 요청만 받고, 받은 카드뉴스를 순서대로 draft로만 저장하며, 실패 응답에 내부 정보를 싣지 않음.
//        관리자가 공개로 바꾸면 상세 페이지에 갤러리가 순서대로 나오고, 초안의 카드 이미지는 공개 주소로 새지 않음
// fails_when=서명 검사·재전송 방지가 빠지거나, status가 published로 저장되거나, 카드 순서가 바뀌거나, 오류 메시지·경로가 응답에 실리거나,
//        tools/publish-cardnews.py와 서버의 서명 규칙이 어긋나는 경우
// no_claim=카페24 Apache·PHP 업로드 한도(post_max_size 등), Cloudflare 캐시, 실제 운영 비밀 값은 검증하지 않음
require __DIR__.'/../support/renewal.php';
$root=dirname(__DIR__,2);
$name='younglabor_publish_endpoint_test';
$dbPort=getenv('TEST_DB_PORT') ?: '33317';
$secret=str_repeat('s3cret-',6);
$server=new PDO("mysql:host=127.0.0.1;port=$dbPort;charset=utf8mb4",'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS $name");$server->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$tmp=sys_get_temp_dir().'/publish-endpoint-'.getmypid();@mkdir("$tmp/storage",0700,true);@mkdir("$tmp/cards",0700,true);
$probe=stream_socket_server('tcp://127.0.0.1:0');$port=(int)substr(strrchr(stream_socket_get_name($probe,false),':'),1);fclose($probe);
file_put_contents("$tmp/router.php",'<?php function loadEnv($path){return false;}'
 .'$_ENV["PUBLISH_SECRET"]=isset($_GET["nosecret"])?"":'.var_export($secret,true).';$_ENV["DB_HOST"]="127.0.0.1";$_ENV["DB_PORT"]='.var_export($dbPort,true).';'
 .'$_ENV["DB_NAME"]='.var_export($name,true).';$_ENV["DB_USERNAME"]="root";$_ENV["DB_PASSWORD"]="";$_ENV["DB_SOCKET"]="";'
 .'$_ENV["CONTENT_STORAGE_PATH"]='.var_export("$tmp/storage",true).';$_ENV["BASE_URL_LOCAL"]="http://127.0.0.1:'.$port.'/younglabor";'
 .'if(parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH)==="/younglabor/api/publish.php"){require '.var_export("$root/api/publish.php",true).';return;}'
 .'require '.var_export("$root/tests/support/dev-router.php",true).';');
$proc=proc_open([PHP_BINARY,'-S',"127.0.0.1:$port","$tmp/router.php"],[1=>['file','/dev/null','w'],2=>['file',"$tmp/server.log",'w']],$pipes);
$endpoint="http://127.0.0.1:$port/younglabor/api/publish.php";

function cardPng(string $path,int $n): void {
 $im=imagecreatetruecolor(1080,1350);imagefill($im,0,0,imagecolorallocate($im,20*$n,200,80));imagestring($im,5,40,40,"card $n",imagecolorallocate($im,0,0,0));imagepng($im,$path);imagedestroy($im);
}
/** 서버와 같은 규칙으로 서명한 multipart 요청. $override로 헤더를 바꿔 실패 경로를 만든다 */
function publishRequest(string $url,string $secret,string $meta,array $files,array $override=[]): array {
 $ts=(string)($override['timestamp'] ?? time());$nonce=$override['nonce'] ?? bin2hex(random_bytes(32));
 $canonical=implode("\n",array_merge(['YL-PUBLISH-V1',$ts,$nonce,hash('sha256',$meta)],array_map(fn($f)=>hash_file('sha256',$f),$files)));
 $sig=$override['signature'] ?? 'sha256='.hash_hmac('sha256',$canonical,$secret);
 $b='----t'.bin2hex(random_bytes(8));$body="--$b\r\nContent-Disposition: form-data; name=\"meta\"\r\n\r\n$meta\r\n";
 foreach($files as $i=>$f)$body.="--$b\r\nContent-Disposition: form-data; name=\"cards[]\"; filename=\"c$i.png\"\r\nContent-Type: image/png\r\n\r\n".file_get_contents($f)."\r\n";
 $body.="--$b--\r\n";
 $headers=["Content-Type: multipart/form-data; boundary=$b","X-Publish-Timestamp: $ts","X-Publish-Nonce: $nonce","X-Publish-Signature: $sig"];
 return array_merge(httpCall($url,'POST',$headers,$body),['nonce'=>$nonce,'timestamp'=>$ts,'signature'=>$sig,'raw_body'=>$body,'headers'=>$headers]);
}
function httpCall(string $url,string $method,array $headers=[],string $body=''): array {
 $response=@file_get_contents($url,false,stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body,'ignore_errors'=>true,'timeout'=>60]]));
 preg_match('/\s(\d{3})\s/',$http_response_header[0] ?? '',$m);$type='';
 foreach($http_response_header ?? [] as $h) if(stripos($h,'Content-Type:')===0) $type=trim(substr($h,13));
 return ['code'=>(int)($m[1] ?? 0),'raw'=>(string)$response,'json'=>json_decode((string)$response,true),'type'=>$type];
}
function leaksInternals(string $raw): bool { return preg_match('~/(?:Users|tmp|var|home|private)/|SQLSTATE|Exception|Stack trace|\.php~i',$raw)===1; }

try {
 for($i=0;$i<50 && !@fsockopen('127.0.0.1',$port);$i++) usleep(100000);
 putenv("TEST_DB_NAME=$name");$p=renewalTestPdo();
 require_once "$root/includes/RenewalMigration.php";migrateRenewal($p);
 $p->exec("CREATE TABLE admin_user (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50))");$p->exec("INSERT INTO admin_user(username) VALUES ('owner')");
 $cards=[];for($n=1;$n<=6;$n++){cardPng($cards[]="$tmp/cards/$n.png",$n);}
 // 자연 순서 확인용: 10.png가 2.png 앞에 오면 안 된다 → 파일 이름은 1..6이면 충분, 순서는 DB의 original_name으로 확인
 $meta=json_encode(['title'=>'반도체 공장 첫 출근 전에 알아둘 것','summary'=>'카드 6장 요약','body'=>"첫 문단\n\n둘째 문단",'content_date'=>'2026-12-13','slug'=>'first-day-cards','alts'=>['1번 카드','2번 카드','3번 카드','4번 카드','5번 카드','6번 카드']],JSON_UNESCAPED_UNICODE);
 $posts=fn()=>(int)$p->query('SELECT COUNT(*) FROM content_posts')->fetchColumn();

 check(httpCall($endpoint,'GET')['code']===405,'GET rejected');
 $r=publishRequest("$endpoint?nosecret=1",$secret,$meta,$cards);check($r['code']===503 && !leaksInternals($r['raw']),'missing secret disables the API');
 $r=publishRequest($endpoint,$secret,$meta,$cards,['signature'=>'sha256='.str_repeat('0',64)]);check($r['code']===401 && !leaksInternals($r['raw']),'bad signature rejected');
 $r=publishRequest($endpoint,'wrong-secret-wrong-secret-wrong-secret',$meta,$cards);check($r['code']===401,'other secret rejected');
 $r=publishRequest($endpoint,$secret,$meta,$cards,['timestamp'=>time()-301]);check($r['code']===401,'stale timestamp rejected');
 $r=publishRequest($endpoint,$secret,$meta,$cards,['nonce'=>'short']);check($r['code']===401,'malformed nonce rejected');
 // 서명은 카드 순서까지 묶는다: 서명 뒤 순서를 바꾸면 거부
 $ts=(string)time();$nonce=bin2hex(random_bytes(32));
 $reversedSig='sha256='.hash_hmac('sha256',implode("\n",array_merge(['YL-PUBLISH-V1',$ts,$nonce,hash('sha256',$meta)],array_map(fn($f)=>hash_file('sha256',$f),array_reverse($cards)))),$secret);
 $swapped=publishRequest($endpoint,$secret,$meta,$cards,['timestamp'=>$ts,'nonce'=>$nonce,'signature'=>$reversedSig]);check($swapped['code']===401,'reordered cards rejected');
 check($posts()===0,'rejected requests create nothing');

 $fake="$tmp/fake.png";file_put_contents($fake,'<?php echo "not an image";');
 $r=publishRequest($endpoint,$secret,$meta,[$cards[0],$fake]);check($r['code']===400 && !leaksInternals($r['raw']),'non-image card rejected without internals: '.$r['raw']);
 $r=publishRequest($endpoint,$secret,json_encode(['title'=>'제목만']),[$cards[0]]);check($r['code']===400,'meta without summary/body rejected');
 $r=publishRequest($endpoint,$secret,$meta,array_fill(0,11,$cards[0]));check($r['code']===400,'more than 10 cards rejected');
 check($posts()===0,'invalid uploads create nothing');
 $leftover=array_values(array_filter(scandir("$tmp/storage"),fn($f)=>$f[0]!=='.'));check($leftover===[],'no promoted files left after failures');

 $ok=publishRequest($endpoint,$secret,$meta,$cards);
 check($ok['code']===201 && $ok['json']['success']===true && $ok['json']['data']['status']==='draft' && $ok['json']['data']['cards']===6,'signed request creates a draft: '.$ok['raw']);
 $replay=httpCall($endpoint,'POST',$ok['headers'],$ok['raw_body']);check($replay['code']===401,'replayed request rejected');
 check($posts()===1,'exactly one post created');
 $post=$p->query("SELECT * FROM content_posts")->fetch();
 check($post['type']==='activity' && $post['status']==='draft' && $post['published_at']===null && $post['slug']==='first-day-cards' && (int)$post['author_id']===1,'stored as unpublished activity draft');
 $files=$p->query("SELECT purpose,sort_order,alt_text,width,height FROM content_files WHERE post_id={$post['id']} ORDER BY purpose,sort_order")->fetchAll();
 check(count($files)===7 && $files[0]['purpose']==='cover' && $files[0]['alt_text']==='1번 카드','first card doubles as list cover');
 $gallery=array_slice($files,1);
 check(array_column($gallery,'sort_order')===['1','2','3','4','5','6'] || array_map('intval',array_column($gallery,'sort_order'))===[1,2,3,4,5,6],'gallery keeps order');
 check(array_column($gallery,'alt_text')===['1번 카드','2번 카드','3번 카드','4번 카드','5번 카드','6번 카드'],'alt texts follow cards');
 check((int)$gallery[0]['width']===1080 && (int)$gallery[0]['height']===1350,'1080x1350 kept (not upscaled or cropped)');
 $dup=publishRequest($endpoint,$secret,$meta,$cards);check($dup['code']===409 && $posts()===1,'duplicate slug rejected');

 // 초안의 카드는 공개 주소로 나가지 않는다
 $firstGallery=(int)$p->query("SELECT id FROM content_files WHERE post_id={$post['id']} AND purpose='gallery' AND sort_order=1")->fetchColumn();
 check(httpCall("http://127.0.0.1:$port/younglabor/media/$firstGallery",'GET')['code']===404,'draft gallery image not public');
 check(httpCall("http://127.0.0.1:$port/younglabor/board/first-day-cards",'GET')['code']===404,'draft post not public');

 // 관리자가 공개로 저장하는 것과 같은 경로(ContentManager::save)
 require_once "$root/includes/ContentRepository.php";require_once "$root/includes/ContentValidation.php";require_once "$root/includes/ContentStorage.php";require_once "$root/includes/ContentManager.php";
 $repo=new ContentRepository($p);$manager=new ContentManager($p,$repo,new ContentStorage("$tmp/storage"));
 $manager->save(['id'=>(int)$post['id'],'type'=>'activity','title'=>$post['title'],'slug'=>$post['slug'],'summary'=>$post['summary'],'body'=>$post['body'],'content_date'=>$post['content_date'],'status'=>'published','alt_text'=>'1번 카드','author_id'=>1],null,(int)$post['revision']);
 check((int)$p->query("SELECT COUNT(*) FROM content_files WHERE post_id={$post['id']} AND purpose='gallery'")->fetchColumn()===6,'admin save keeps gallery');

 $page=httpCall("http://127.0.0.1:$port/younglabor/board/first-day-cards",'GET');
 check($page['code']===200,'published post is public');
 preg_match_all('~<li class="card-gallery-slide"[^>]*><img src="[^"]*/media/(\d+)"[^>]*alt="([^"]*)"~',$page['raw'],$m);
 check($m[2]===['1번 카드','2번 카드','3번 카드','4번 카드','5번 카드','6번 카드'],'detail page shows 6 cards in order');
 check(strpos($page['raw'],'class="detail-cover"')===false,'cover not repeated above the gallery');
 check(strpos($page['raw'],'card-gallery.js')!==false && strpos($page['raw'],'1</span> / 6')!==false,'swipe counter rendered');
 $image=httpCall("http://127.0.0.1:$port/younglabor/media/{$m[1][0]}",'GET');
 check($image['code']===200 && $image['type']==='image/webp','published gallery image served');
 check(httpCall("http://127.0.0.1:$port/younglabor/media/{$m[1][0]}?w=480",'GET')['code']===200,'480 variant served');
 $list=httpCall("http://127.0.0.1:$port/younglabor/board",'GET');
 check(strpos($list['raw'],'first-day-cards')!==false && preg_match('~class="content-cover"~',$list['raw'])===1,'list shows the card cover');

 // 프로세스 밖 호출: tools/publish-cardnews.py가 같은 규칙으로 서명한다
 $md="$tmp/게시글.md";file_put_contents($md,"---\ntitle: 스크립트로 보낸 카드뉴스\nsummary: 스크립트 요약 #청소년노동\ndate: 2026-12-14\nslug: script-cards\n---\n본문 첫 줄\n\n둘째 문단\n");
 $cmd=sprintf('PUBLISH_SECRET=%s PUBLISH_URL=%s python3 %s --cards %s --post %s 2>&1',escapeshellarg($secret),escapeshellarg($endpoint),escapeshellarg("$root/tools/publish-cardnews.py"),escapeshellarg("$tmp/cards"),escapeshellarg($md));
 exec($cmd,$out,$status);
 check($status===0 && strpos(implode("\n",$out),'HTTP 201')!==false,'python client publishes a draft: '.implode(' | ',$out));
 $script=$p->query("SELECT id,status,body,summary FROM content_posts WHERE slug='script-cards'")->fetch();
 check($script && $script['status']==='draft' && $script['body']==="본문 첫 줄\n\n둘째 문단",'script draft stored with body');
 check($script['summary']==='스크립트 요약 #청소년노동','hashtags in summary kept by the client');
 check($p->query("SELECT GROUP_CONCAT(alt_text ORDER BY sort_order SEPARATOR '|') FROM content_files WHERE post_id={$script['id']} AND purpose='gallery'")->fetchColumn()==='스크립트로 보낸 카드뉴스 카드뉴스 1/6|스크립트로 보낸 카드뉴스 카드뉴스 2/6|스크립트로 보낸 카드뉴스 카드뉴스 3/6|스크립트로 보낸 카드뉴스 카드뉴스 4/6|스크립트로 보낸 카드뉴스 카드뉴스 5/6|스크립트로 보낸 카드뉴스 카드뉴스 6/6','default alt texts numbered in order');
 exec(str_replace('PUBLISH_SECRET='.escapeshellarg($secret),'PUBLISH_SECRET='.escapeshellarg(str_repeat('x',40)),$cmd),$out2,$status2);
 check($status2===1 && strpos(implode("\n",$out2),'HTTP 401')!==false,'python client with wrong secret is refused');
 echo "PASS publish API stores signed card news as draft; gallery shows after admin publishes\n";
} finally {
 proc_terminate($proc);proc_close($proc);
 $server->exec("DROP DATABASE IF EXISTS $name");
 exec('rm -rf '.escapeshellarg($tmp));
}
