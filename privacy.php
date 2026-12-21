<?php
require_once __DIR__.'/includes/PublicContent.php';startPublicPage('','개인정보 안내','사이트 문의·소식 받기 접수와 외부 신청 경로에 관한 안내입니다.','privacy');renderPageIntro('청쎈의 안내','개인정보 안내','사이트 문의·소식 받기 접수와 외부 신청 경로에 관한 안내입니다.');
?>
<section class="section"><div class="container content-reading plain-content"><h2>사이트 문의</h2><p>문의 유형, 답변받을 이메일과 문의 내용은 필수이며 이름은 선택입니다. 문의 접수와 답변 안내에 사용하고 공개 게시글로 노출하지 않습니다. 센터 내부 문의 담당자가 비공개 관리자 문의함에서 확인합니다.</p><p>문의 유형에 맞는 내용을 남겨 주세요. 회사명·상세 사건 자료·민감한 첨부파일은 이 폼에서 요구하지 않습니다.</p><h2 id="subscribe">소식 받기</h2><p>소식 받기는 이메일 주소와 수신 동의만 받습니다. 신청하면 확인 메일을 보내고, 메일의 링크로 확인한 뒤에만 명부에 넣습니다. 확인하지 않은 신청 기록은 3일 뒤 지웁니다. 같은 곳에서 요청이 몰리지 않도록 IP 주소는 해시로 바꿔 3일만 둡니다. 명부의 이메일은 청쎈의 활동 소식과 소식지를 보내는 데만 쓰고 공개하지 않습니다. 센터 내부 담당자가 비공개 관리자 문의함에서 확인합니다. 그만 받고 싶으면 <a href="mailto:admin@younglabor.kr">admin@younglabor.kr</a>로 알려 주세요. 바로 지웁니다.</p><h2>프로그램 신청</h2><p>프로그램 신청은 별도 신청 페이지에서 받습니다. 신청 페이지의 수집 항목과 개인정보 안내를 확인한 후 작성해 주세요. 링크를 누르는 것만으로 신청이 완료되지 않습니다.</p><h2>개인정보 관련 연락</h2><p>문의 내용의 정정·삭제 요청이나 처리에 관한 질문은 <a href="mailto:admin@younglabor.kr">admin@younglabor.kr</a>로 보내 주세요. 보관 기간과 세부 운영 기준은 담당자 확인 후 이 안내에 반영합니다.</p><h2>방문 기록</h2><p>사이트 운영을 위한 방문 통계를 수집할 수 있습니다. 방문 기록에 사용하는 IP 주소는 일부를 가려 저장합니다.</p>
<h2 id="ad-measurement">Google Ads 광고 측정</h2>
<p>광고 측정에 동의하면 Google Ads 태그를 불러옵니다. 이 사이트에서 청쎈 공식 유튜브 채널로 바로 가는 링크를 누르면 클릭 여부를 Google Ads에 전송해 광고 성과를 측정합니다. Google은 태그를 요청한 기기의 IP 주소와 브라우저 정보, 측정에 사용하는 페이지 주소와 광고 클릭 식별자 및 관련 쿠키를 광고 성과 측정에 사용할 수 있습니다. 문의·소식 받기 입력값은 광고 측정으로 보내지 않습니다. 맞춤 광고와 리마케팅은 사용하지 않습니다. <a href="https://policies.google.com/technologies/partner-sites?hl=ko">Google의 데이터 사용 안내</a>를 확인할 수 있습니다.</p>
<p>허용 여부는 이 브라우저에 저장됩니다. 공개 페이지 상단의 <a href="<?php echo publicEscape(url('privacy') . '#ads-measurement'); ?>" rel="noreferrer">광고 측정 설정</a>에서 언제든 변경할 수 있습니다. 허용하지 않아도 사이트를 이용할 수 있습니다.</p>
<h2 id="labor-map-google">노동인권 지도</h2>
<p>Google 지도를 켠 페이지에서 지역을 열면 브라우저가 Google에 지도 표시를 요청합니다. 위치 조회를 켠 경우 확인된 상담·신고 기관의 공개 장소 ID로 건물이나 단지 위치를 조회합니다. 브라우저 조회는 선택한 지역과 필터에 표시되는 기관으로 범위를 정합니다. 청쎈은 이 요청에 현재 위치, 검색어, 상담 입력값을 포함하지 않습니다. 가까운 순서의 거리 계산에는 기기에서만 위치를 사용합니다. <a href="https://policies.google.com/privacy?hl=ko">Google 개인정보처리방침</a>을 확인할 수 있습니다.</p>
<h3 id="labor-map-terms">노동인권 지도 이용 안내</h3>
<p>지도는 공개된 상담·신고 기관의 방문 장소와 사무실 위치를 안내합니다. 사무실 주소가 표시된 곳은 찾아가기 전에 전화로 방문 가능 여부를 확인해 주세요. 건물 또는 단지의 층과 출입구, 방문 예약은 기관 안내에서 확인할 수 있습니다. Google 지도 기능 이용에는 <a href="https://www.google.com/intl/ko/help/terms_maps/">Google 지도 이용약관</a>이 적용됩니다.</p>
</div></section>
<?php endPublicPage(); ?>
