<?php
// 노동인권 지도 붙이기 매뉴얼(/map/guide). 화면은 반응형, 인쇄하면 A4 두 쪽(assets/css/labor-map-guide.css).
require_once __DIR__ . '/../config.php';

$currentPage = 'map';
$pageUrl = url('map/guide');
$pageTitle = '노동인권 지도 붙이기 매뉴얼 - ' . $site['name'];
$pageDescription = '우리 홈페이지에 노동인권 지도를 붙이는 순서와 삽입 방식, 바로 쓰는 코드, 잘 안 될 때 해결 방법을 안내합니다.';
$pageStylesheet = 'assets/css/labor-map-guide.css';
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: frame-ancestors 'self'");
require __DIR__ . '/../includes/header.php';
?>
<div class="map-guide">
<div class="guide-sheet"><div class="guide-top">
<p class="guide-back"><a href="<?php echo publicEscape(url('map')); ?>"><span aria-hidden="true">←</span> 지도로 돌아가기</a></p>
<h1>우리 홈페이지에<br>노동인권 지도 붙이기</h1>
<p>코드를 복사해 붙이면 됩니다. 기관 정보는 청쎈이 고치면 자동으로 바뀝니다.</p>
</div>
<h2>붙이는 순서</h2>
<ol>
<li><a href="<?php echo publicEscape(url('map') . '#map-embed-builder'); ?>">younglabor.kr/map</a> 아래쪽 <b>다른 홈페이지에 지도 넣기</b>로 갑니다.</li>
<li>지역, 상담 분야, 첫 화면, 삽입 방식을 고릅니다.</li>
<li><b>코드 복사</b>를 누릅니다.</li>
<li>우리 홈페이지 편집 화면에서 <b>HTML을 넣는 칸</b>에 붙이고 저장합니다.</li>
<li>PC와 휴대폰에서 지도가 보이는지 확인합니다.</li>
</ol>
<div class="guide-shots"><div><h3>여기서 고르고 복사하면</h3>
<img src="<?php echo publicEscape(assetUrl('assets/images/labor-map-guide/builder.webp')); ?>" width="1296" height="1130" alt="다른 홈페이지에 지도 넣기 화면"></div>
<div><h3>이렇게 붙습니다</h3>
<img src="<?php echo publicEscape(assetUrl('assets/images/labor-map-guide/embedded.webp')); ?>" width="1200" height="900" alt="홈페이지에 붙인 예시"></div>
</div>
<h2>어떤 방식을 고를까요?</h2>
<table>
<tr><th scope="col">삽입 방식</th><th scope="col">이럴 때</th></tr>
<tr><td><b>높이 자동 조절 위젯</b></td><td>스크립트를 넣을 수 있는 홈페이지. 지도 높이가 내용에 맞춰집니다.</td></tr>
<tr><td><b>반응형 iframe</b></td><td>스크립트는 막히고 iframe은 되는 홈페이지. 높이는 720으로 고정됩니다.</td></tr>
<tr><td><b>전체 지도 링크 버튼</b></td><td>둘 다 안 되는 블로그나 카페. 누르면 지도가 새 창으로 열립니다.</td></tr>
</table>
<div class="guide-foot">청년노동자인권센터(청쎈) · younglabor.kr · 2026-12-22 기준<span class="guide-page-number"> · 1/2</span></div>
</div>
<div class="guide-sheet"><h2>바로 쓰는 코드 (서울 예시)</h2>
<h3>반응형 iframe</h3>
<pre>&lt;iframe src=&quot;https://younglabor.kr/map/embed?region=11&amp;amp;view=map&quot; title=&quot;내 곁의 노동인권 지도&quot; width=&quot;100%&quot; height=&quot;720&quot; loading=&quot;lazy&quot; style=&quot;display:block;width:100%;border:0&quot;&gt;&lt;/iframe&gt;</pre>
<h3>전체 지도 링크 버튼 (서울 · 임금체불)</h3>
<pre>&lt;a href=&quot;https://younglabor.kr/map?region=11&amp;amp;topic=wages&amp;amp;view=map&quot; target=&quot;_blank&quot; rel=&quot;noopener noreferrer&quot; style=&quot;display:inline-block;padding:12px 16px;border:1px solid #111;background:#cee84f;color:#111;font-weight:700;text-decoration:none&quot;&gt;내 곁의 노동인권 지도 · 청쎈 ↗&lt;/a&gt;</pre>
<p><b>높이 자동 조절 위젯</b> 코드는 지도 페이지에서 복사하세요. iframe과 script 두 줄을 <b>함께, 이어서</b> 넣어야 합니다.</p>
<h2>조금 바꿔 쓰기</h2>
<table>
<tr><th scope="col">바꾸고 싶은 것</th><th scope="col">방법</th></tr>
<tr><td>지도 높이(iframe)</td><td><code>height="720"</code>의 숫자를 바꿉니다.</td></tr>
<tr><td>목록부터 보이기</td><td><code>view=map</code>을 <code>view=list</code>로 바꿉니다.</td></tr>
<tr><td>구·시·군부터 보이기</td><td>지역 번호 뒤에 <code>&amp;amp;sigungu=종로구</code>를 붙입니다.<br>예: <code>?region=11&amp;amp;sigungu=종로구&amp;amp;view=map</code></td></tr>
<tr><td>기관 성격부터 고르기</td><td>삽입 코드 만들기에서 기관 성격을 고르거나 주소에 <code>&amp;amp;org=union</code>을 붙입니다.<br><code>government</code> 정부·교육청, <code>union</code> 노동조합, <code>center</code> 지역 노동센터, <code>health</code> 노동건강, <code>target</code> 이주·여성·청소년, <code>civic</code> 민간 노동단체</td></tr>
</table>
<h2>잘 안 될 때</h2>
<table>
<tr><th scope="col">증상</th><th scope="col">해결</th></tr>
<tr><td>코드가 글자로 보임</td><td>일반 글쓰기 칸이 아니라 HTML 칸에 붙였는지 봅니다. 워드프레스는 ‘사용자 정의 HTML’ 블록입니다.</td></tr>
<tr><td>저장하면 코드가 사라짐</td><td>홈페이지가 iframe이나 스크립트를 막은 것입니다. 관리자에게 허용을 요청하거나 링크 버튼을 씁니다.</td></tr>
<tr><td>높이가 자동으로 안 바뀜</td><td>iframe과 script 사이에 <code>&lt;br&gt;</code> 같은 다른 태그가 끼었는지 봅니다. 목록이 아주 길면 지도 안에서 스크롤됩니다.</td></tr>
</table>
<p class="guide-contact"><b>정보를 고치거나 기관을 추가하려면</b> <a href="<?php echo publicEscape(url() . '#contact'); ?>">younglabor.kr 문의</a>로 기관 이름과 공식 안내 링크를 보내 주세요.</p>
<div class="guide-foot">청년노동자인권센터(청쎈) · younglabor.kr · 2026-12-22 기준<span class="guide-page-number"> · 2/2</span></div>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
