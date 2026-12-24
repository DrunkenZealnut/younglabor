# 내 곁의 노동인권 지도

## 로컬 미리보기

```sh
BASE_URL_LOCAL=http://127.0.0.1:18764/younglabor \
  php -S 127.0.0.1:18764 tests/support/dev-router.php
```

브라우저에서 `http://127.0.0.1:18764/younglabor/map`을 연다. 청쎈 사이트의 서비스 메뉴에서도 열 수 있다. 별도 웹 서버 설정이나 키 없이 시·도 경계, 검색, 목록, 연락 링크가 동작한다. 위치 접근은 전체 화면에서 사용자가 요청한 뒤에만 권한을 묻는다. 앱은 확인된 건물까지의 직선거리만 페이지 메모리에 남기며, 거리 계산과 자유 검색은 브라우저 안에서 수행한다.

## 다른 홈페이지에 삽입

지도 아래 **다른 홈페이지에 지도 넣기**에서 지역, 상담 분야, 첫 화면, 삽입 방식을 고르고 HTML을 복사한다. 다음은 경기도 임금체불 상담 목록을 여는 로컬 예시다.

```html
<iframe src="http://127.0.0.1:18764/younglabor/map/embed?region=41&amp;topic=wages&amp;view=list"
        title="내 곁의 노동인권 지도" width="100%" height="720" loading="lazy"
        style="display:block;width:100%;border:0"></iframe>
```

높이 자동 조절 방식은 iframe 바로 뒤에 위젯 스크립트를 붙인다. 생성기에서 복사한 주소 그대로 사용한다. 코드 복사 단추 옆의 **붙이는 방법 매뉴얼 보기**는 `/map/guide`(`map/guide.php`, 인쇄하면 A4 두 쪽)를 새 탭으로 연다. 외부 삽입판에는 이 링크를 넣지 않는다. 위젯은 각 iframe을 독립적으로 조절하며, 프레임과 부모는 서로의 창과 출처를 검증해 높이 메시지만 주고받는다. 호스트가 스크립트를 허용하지 않으면 고정 높이 iframe이나 링크 버튼을 쓸 수 있다. **전체 지도 열기**와 **위치로 찾기**는 현재 선택한 시·도, 시·군·구, 주제, 보기만 전체 지도로 전달한다. 전체 지도에서도 위치 권한은 사용자가 따로 요청한다.

교차 출처 프레임 삽입 허용 범위는 `/map/embed` 응답이다. 삽입 URL은 등록된 시·도 코드(`region`), 주제 ID, `map`·`list` 값만 받는다. `region=41&sigungu=수원시`처럼 `sigungu`를 더할 수 있고, 그 시·도 목록에 기관이 있는 시·군·구 이름이 아니면 무시하고 시·도 전체를 연다. 생성기는 시·도까지만 고른다. 실제 사이트에서 생성하는 코드에는 사이트의 주소가 들어간다.

## 시·도와 시·군·구 선택

지도 머리글의 시·도, 시·군·구 선택은 검색 영역의 지역 선택, 지도에서 시·도 누르기, 지역 단추와 같은 상태(`labor-map.js`의 `region`·`sigungu`)를 쓴다. 시·도를 바꾸거나 다시 누르면 시·군·구가 풀리고, **전국 보기**는 둘 다 푼다. **지역 맞추기**는 현재 선택에 맞춘다. 지역이 바뀌면 숫자 핀 묶음 선택도 풀린다.

- 판정: `laborMapSigungu()`가 공개 방문 주소나 검수된 사무실 주소의 첫 두 마디로 정한다. 특별시·광역시는 구·군, 도는 시·군이다(`수원시 영통구`는 `수원시`). 값은 `11:중구`처럼 시·도 코드를 붙여 같은 이름을 구분한다. 세종은 하위 구분이 없어 두 번째 선택을 끈다.
- 미확인: 주소가 없거나 주소에 시·군·구가 없으면 비워 둔다. `district` 값이나 기관 이름으로 추측하지 않는다. 이런 기관은 시·도 전체에만 나오고, 시·군·구를 고르면 그 수를 안내한다. 기관을 넣으려면 검수된 주소를 자료에 더한다.
- 건수: 선택지의 수는 현재 검색어, 상담 분야, 방문 필터를 적용한 지역 목록 건수다. 필터 때문에 0곳이 된 시·군·구는 선택지에서 빠지고, 이미 고른 곳만 `0곳`으로 남는다. 전국 상담 창구는 별도 구역이라 건수에 넣지 않는다.
- 지도: 고른 시·군·구의 핀이 모두 보이게 맞춘다. 시·군·구 경계 자료는 쓰지 않는다. 핀이 없으면 시·도 화면을 유지하고 안내한다.
- 행정구역이 바뀌면 주소에 적힌 이름을 그대로 쓴다. 예를 들어 인천의 `서구`와 `서해구`는 자료의 주소를 고치기 전까지 따로 나온다.

## 기관 성격과 핀 색

핀의 색은 기관 성격, 모양은 방문 확인 여부다(원 = 방문 확인, 네모 = 사무실 주소·방문 전 확인). `organizations.json`의 `orgType`에 한 곳당 하나를 적고, 이름으로 추측하지 않는다. 이름·색·숫자색은 `includes/LaborMap.php`의 `laborMapOrgTypes()` 한 곳에 있으며 자체 지도, 삽입판, Google 프레임이 함께 쓴다.

| `orgType` | 이름 | 넣는 곳 | 색 |
|---|---|---|---|
| `government` | 정부·교육청 | 고용노동부 지방관서, 노동위원회, 대한법률구조공단, 국가인권위원회, 근로복지공단, 교육청 창구 | `#5bb8f5` |
| `union` | 노동조합 | 총연맹·산별노조·청년유니온, 노조 부설 상담소 | `#7d1628` |
| `center` | 지역 노동센터 | 지자체가 세우거나 맡긴 노동권익·비정규직·노동자종합지원센터 | `#0b7f3a` |
| `health` | 노동건강 | 근로자건강센터, 직업트라우마센터, 직업환경의학센터 | `#f59a2c` |
| `target` | 이주·여성·청소년 | 대상별 전문 지원기관 | `#c94fa6` |
| `civic` | 민간 노동단체 | 위에 들지 않는 비영리·시민단체 | `#430086` |

- 겹칠 때: 노조 부설이면 `union`, 대상 전문과 지역 노동센터가 겹치면 `target`. 운영 주체는 공식 누리집으로 확인한다.
- 기관을 추가할 때: `orgType`이 없거나 허용값이 아니면 공개 페이지와 내보내기, 테스트가 모두 실패한다. 내보내기는 공개 중인 `organizations.json`의 분류를 ID로 이어받는다. 새 기관이나 분류를 바꿀 기관은 `id,org_type` 열의 CSV를 `--org-types`로 준다. `tests/labor-map.test.js`의 성격별 기관 수도 고친다.
- 숫자 핀: 모두 같은 성격이면 그 색, 섞이면 흰 바탕에 성격별 비율 고리를 두른다. 한 곳뿐인 성격도 보이도록 고리 조각은 최소 6%로 그린다. 글자로는 범례, 목록의 성격 표시, 이름 툴팁, `aria-label`이 같은 이름을 알린다.
- 색을 바꿀 때: 모든 두 색의 조합이 적색각·녹색각 모의에서 OKLab ΔE 8 이상, 보통 시각에서 15 이상이고 `ink` 대비가 4.5:1 이상이어야 한다. 현재 최솟값은 각각 12.7, 21.8, 4.63:1이다. 검증 도구의 명도 권장 범위(0.43~0.78)는 노조·민간 두 색이 벗어나는데, 여섯 색을 명도로도 벌리려고 일부러 어둡게 했다. 선택 지역의 라임(`#cee84f`)과도 떨어뜨린다.
- 기관 로고 핀: 공식 CI·로고가 확인된 기관만 `organizations.json`의 `logo`에 `assets/images/labor-map/logos/` 아래 로컬 파일명(`*.webp`)을 적는다. 개별 핀에서는 흰 바탕과 `orgType` 색 테두리(방문 확인 원형 · 사무실 주소 사각형) 안에 로고를 표시하고, 로고가 없거나 이미지 로드에 실패하면 기존 색·모양 핀으로 폴백한다. 묶음 숫자 핀은 로고를 쓰지 않고 기존 숫자·비율 고리를 유지한다. 내보내기는 공개 중인 `logo` 매핑을 ID로 이어받으며 `--logos` CSV(`id,logo`)로 추가·해제할 수 있다.

## 자료 갱신

조사 폴더의 `전국노동인권단체지도_1차_2026-12-20.sqlite3`과 같은 폴더의 `verified_locations.csv`를 읽기 전용 원본으로 사용한다. 다음 명령으로 공개 목록만 다시 만든다. 다른 위치의 좌표 파일을 사용하면 `--locations`로 경로를 지정한다.

```sh
python3 scripts/export-labor-map.py '/경로/전국노동인권단체지도_1차_2026-12-20.sqlite3' \
  --output includes/labor-map/organizations.json
php tests/labor-map.test.php
php tests/labor-map-guide.test.php
node --test tests/labor-map.test.js
PYTHONDONTWRITEBYTECODE=1 python3 tests/labor-map-export.test.py
```

공개 목록은 방문을 확인했거나 상담·신고 연락을 확인한 항목에서 생성한다. 변환 명령이 제외 상태, 중복, 주소 불일치, 좌표 충돌, 시·도 누락을 확인한다. 방문 주소는 공개 방문 확인 자료에서 가져오며 개인번호, 원문 메모와 후보 기록은 발행 자료에서 제외한다. 검수한 사무실 주소는 아래 절차로 별도 자료를 만든다. 신고 접수 창구는 방문상담과 별도 안내를 사용한다.

좌표는 SQLite `verified_points`와 CSV의 기관 ID·방문 주소·위경도·좌표 출처가 일치하고 CSV에 일치 근거와 재사용 조건이 있을 때 표시한다. 차이가 있으면 같은 건물과 좌표의 공식 출처를 대조하고 근거를 남긴 뒤 두 조사 자료를 함께 정정한다. 가까운 거리만으로 일치를 추정하지 않는다. 수원 남부센터는 경기도의 수원역 2층 안내와 국가철도공단의 수원역 좌표를 일치 기준으로 삼았고, 이 좌표가 최신 SQLite와 CSV에 모두 들어 있다. [경기도 노동권익센터](https://labor.gg.go.kr/contents/contents.do?ciIdx=46&menuId=72) · [국가철도공단 철도역 정보](https://www.data.go.kr/data/15067652/fileData.do)

`reviewed-overrides.json`은 동일 기관의 조사 ID에 주제·상담 안내·로고 등을 보완한다. 저장소에 버전 관리되는 `includes/labor-map/curated-additions.json`은 1차 스냅샷 밖의 검수 추가 기관(노동위원회·국가인권위원회·공단·추가 지자체 센터 등)과 오픈 라이선스 좌표(`ODbL 1.0`, 공공데이터포털, Overture)를 담으며, `export-labor-map.py` 실행 시 자동으로 검증·통합된다. 복수 시·도 관할 기관은 `regions`에 관할 시·도를 모두 적되 `pinRegion`에 실제 소재지 시·도를 지정해 지도 핀은 소재지 1곳에만 표시하고 관할 시·도 목록·검색에서 함께 조회한다. 최신 조사 원본에는 부산노동권익센터의 사전 예약 방문상담과 좌표 90건이 반영됐다. 좌표 재사용 조건을 확인한 89곳을 지도에 표시하고, 조건을 확인하지 못한 울산 동구 비정규직노동자지원센터는 지역으로 안내한다. 지도는 변환한 공개 목록을 읽는다. [부산노동권익센터 노동법률 상담 안내](https://www.bslabors.or.kr/sub/business/legalCounsel.php) · [울산 동구청 방문 상담 안내](https://www.donggu.ulsan.kr/cop/bbs/selectBoardArticle.do?bbsId=BBSMSTR_000000000323&nttId=210616)

전국 축척에서는 시·도별 창구 수를 지도의 색 농도로 보여 준다. 좁은 화면에서는 지도 아래 버튼에서 시·도 이름과 건수를 읽을 수 있다. 지역을 누르면 해당 권역으로 확대되며, 확대 상태에서는 건물 지점을 표시한다. 전국 상담 창구는 지역 목록과 별도 건수로 안내한다.

### 경계·좌표 출처

- 시·도 경계는 geoBoundaries가 배포한 Natural Earth 기반의 2021년 대한민국 ADM1 공개 도메인 자료다. 시·도 명칭을 현재 표기로 맞추고 브라우저에서 표시할 경로로 투영했다. [geoBoundaries 메타데이터](https://www.geoboundaries.org/api/current/gbOpen/KOR/ADM1/) · [Natural Earth 이용 조건](https://www.naturalearthdata.com/about/terms-of-use/)
- 건물 좌표는 공개 자료의 해당 주소를 대조했으며 각 지점에 자료 링크와 이용 조건을 표시한다. Overture의 Meta Places와 Foursquare에서 받은 좌표에는 해당 제공자와 라이선스 원문(CDLA-Permissive-2.0, Apache-2.0 및 Foursquare NOTICE)을 표시한다. [소상공인시장진흥공단 상가(상권)정보](https://www.data.go.kr/data/15083033/fileData.do) · [국가철도공단 철도역 정보](https://www.data.go.kr/data/15067652/fileData.do) · [OpenStreetMap 저작권과 라이선스](https://www.openstreetmap.org/copyright) · [Overture 출처와 라이선스](https://docs.overturemaps.org/attribution/#places) · [Foursquare NOTICE](https://opensource.foursquare.com/places-notice-txt/)

```sh
curl -fsSL 'https://www.geoboundaries.org/data/snapshots/1c423398df24ddf6e730b116567d2181c9782778d0459c3f3b76ca2f9f12b6bc/gbOpen/KOR/ADM1/geoBoundaries-KOR-ADM1.geojson' \
  -o /tmp/younglabor-kor-adm1.geojson
python3 scripts/build-labor-map-regions.py /tmp/younglabor-kor-adm1.geojson includes/labor-map/regions.json
```

원본 GeoJSON SHA-256은 `1054a8cbec7ec0827e73ad4f05591a54d08f8b68354785f71574c73fae0aff2b`이다.

## 지역별 Google 지도

전국에서는 자체 지도에 지역별 창구 수를 표시한다. Google을 켠 전체 페이지에서 지역을 선택하면 해당 지역의 방문 장소를 격리된 Google 프레임에 표시한다. 전체 페이지의 지역 링크는 기본값으로 지도를 펼치며, `view=list`가 명시된 경우(링크 버튼·임베드의 목록 보기 연결 포함)와 외부 임베드의 초기 목록 지정은 유지한다. 검색과 상담 분야를 바꾸면 확인된 방문 장소의 핀이 갱신되고, 가까운 핀을 묶은 숫자를 누르면 해당 위치로 확대하면서 지도 밖 기관 목록에 그 숫자와 같은 수의 기관을 우선 표시한다(더 확대할 수 없는 같은 건물·최대 확대 묶음도 목록에 우선 표시한다). 자체 지도(`/map`, `/map/embed`)와 Google 지역 지도의 핀에 마우스를 올리거나 키보드로 포커스하면 기관 이름을 화면 툴팁으로 바로 표시한다(숫자 핀은 최대 5곳과 `외 N곳`, 터치에서는 표시하지 않음). 건물 좌표가 없는 창구는 목록에 표시한다.

Google 화면은 해당 페이지에서 한 번에 한 지도 인스턴스를 사용한다. 전국 보기, 지역 이동, 검색과 필터 변경 시 같은 인스턴스를 유지한다. 프레임에는 공개 지역 코드, 공개 기관 ID와 검증 좌표를 사용한다. 현재 위치와 자유 검색어는 전달하지 않는다. 키가 없거나 Google 로드에 실패하면 자체 지도에서 지역 확대 및 방문 장소 선택을 지원한다. 외부 임베드에는 자체 지도를 사용한다.

지도를 이동한 뒤 같은 지역 버튼이나 **지역 맞추기**를 누르면 현재 필터의 지역 지도 범위로 돌아간다. 기관 상세의 **지도에서 보기**는 상세가 이미 열린 상태에서도 해당 핀을 화면 안으로 이동시킨다.

기본값은 비활성화다. 운영에서 켜기 전에 담당자가 비영리 계정 자격, 프로젝트와 결제 계정, Maps JavaScript API의 요금 조건, 허용 도메인, 약관과 사이트 개인정보 안내를 확인한다. 프로그램 크레딧에는 별도의 Google 승인과 결제 계정이 필요하다. [Google 비영리 지원 자격](https://support.google.com/nonprofits/answer/3215869?co=GENIE.CountryCode%3DKR&hl=ko) · [지도 크레딧 활성화](https://support.google.com/nonprofits/answer/3367237?hl=ko-KR) · [Maps JavaScript API 사용량과 결제](https://developers.google.com/maps/documentation/javascript/usage-and-billing) · [지도 정책](https://developers.google.com/maps/documentation/javascript/policies)

기존 XAMPP 설정인 `/Applications/XAMPP/xamppfiles/etc/httpd.conf` 또는 포함된 `extra/httpd-vhosts.conf`에서 대상 가상 호스트의 웹 서버 환경에 `LABOR_MAP_GOOGLE_ENABLED=1`과 `LABOR_MAP_GOOGLE_BROWSER_KEY`를 설정할 수 있다. PHP 내장 서버는 프로세스 환경을 사용한다. 로컬 검증용 키의 웹사이트 제한은 사용 중인 출처인 `http://127.0.0.1:18765/*`에 맞추고, API 제한은 Maps JavaScript API로 둔다. 키가 들어 있는 응답은 같은 출처의 iframe 요청에만 제공한다. [Google Maps 키 제한 지침](https://developers.google.com/maps/api-security-best-practices) · [Maps JavaScript API 로더](https://developers.google.com/maps/documentation/javascript/load-maps-js-api)

### 로컬 지도 예외 확인

로컬 지도 서버를 열고 설치된 `playwright-core`를 다음처럼 사용한다. `CHROME_BIN`으로 Chromium 실행 파일을 지정할 수 있다.

```sh
env -u DEBUG -u PWDEBUG NODE_PATH=/path/to/node_modules node tests/support/labor-map-diagnostics.cjs
```

기본 실행은 자체 지도 서버에서만 검사한다. 승인된 Google 시험 한도가 남아 있을 때 명령 끝에 `--live`를 붙이면 전용 로컬 서버에서 같은 지도를 한 번 열어 경기 핀 선택, 제주 이동과 전국 복귀를 재현한다. 진단에는 프레임 분류, 예외 유형, 원인 분류 및 허용된 스크립트 이름과 줄·열만 출력한다. 브라우저 네트워크 로그, 추적 파일, 예외 원문, 전체 URL을 저장하지 않는다. 원인 분류가 `unclassified`이거나 소스 위치가 비어 있으면 해당 실행만으로 원인을 특정할 수 없다.

### Google 지도 전용 주소 확인

공개 방문이 확인됐고 독립 자료의 좌표가 없는 기관만 대상이다. 주소 검수 명령에는 시·도 코드를 하나씩 전달한다. 공식 방문 안내에 나온 도로명과 건물 번호를 사용하고, Google 응답의 국가·지역·주소·정밀도가 일치하는 경우만 검수 결과에 남긴다. 평택지청은 공식 안내의 동일 건물 지번을, 부천 근로자건강센터는 공식 안내의 동일 단지 주소를 보완 근거로 둔다. 단지 내 동이 여럿인 경우에는 단지 위치로 표시한다.

```sh
LABOR_MAP_GOOGLE_GEOCODING_DIR=/path/outside/site php scripts/review-labor-map-geocoding.php 26
```

주소 검수와 앱은 저장소와 웹 루트 밖의 같은 0700 디렉터리를 사용한다. 여기에 서버 출구 IP 및 Geocoding API로 제한한 키를 `server-key` 파일(0600)로 두고 PHP cURL을 활성화한다. 검수 명령이 만든 `review.json`에는 공개 기관 ID, 원문 주소의 체크섬, 일치 여부, 정밀도, 확인일과 허용되는 Google 장소 ID만 남는다. 원문 주소가 바뀐 행에는 새 검수가 필요하다. 좌표나 Google 주소 응답은 파일에 쓰지 않는다.

승인된 키와 검수 파일이 있을 때 Google 지도의 지역 선택으로 위치를 다시 조회한다. 이후 검색·분야 필터를 조작할 때 같은 페이지의 Google 프레임 메모리에 있는 좌표를 사용한다. 프레임을 닫거나 24시간이 지나면 주소 조회 좌표가 사라진다. **자체 지도 보기**로 전환할 수 있으며 자체 SVG, 거리순 계산, 외부 임베드, 공개 데이터와 DB에는 Google 좌표가 전달되지 않는다. 서버의 Geocoding 요청 상한은 한국 시간 하루 50회이며 Maps JavaScript 로드와 별도로 계산한다. Geocoding 응답과 전용 프레임에서는 저장 금지 응답 헤더를 사용한다. [Google 서비스별 약관 제6조](https://cloud.google.com/maps-platform/terms/maps-service-terms) · [Geocoding 사용 및 표시 정책](https://developers.google.com/maps/documentation/geocoding/policies)

한도나 일시적인 오류로 조회가 중단되면 성공한 핀과 방문 주소를 유지한다. 목록에서 확인할 기관 수를 안내하며, 지역 재선택 또는 **누락된 위치 다시 조회**로 같은 탭에서 남은 기관만 조회한다. 일일 한도가 끝나거나 Google 응답이 재시도 대기를 안내한 경우 그 시간까지 조회를 보낸 적 없는 지역에도 같은 대기를 적용한다. 서버는 Google 429에 `Retry-After`가 없으면 30초간 추가 요청을 받지 않는다. 대기 시간이 지나도 조회는 사용자 조작으로 시작한다. 늦게 확인된 핀은 사용자가 선택한 방문처나 직접 이동·확대한 지도 중심을 바꾸지 않는다.

### 브라우저에서 Google 장소 ID 조회

카페24의 고정 발신 IP 없이 조회할 때는 `LABOR_MAP_GOOGLE_ENABLED=1` 및 기존 `LABOR_MAP_GOOGLE_BROWSER_KEY`를 유지하고, `LABOR_MAP_GOOGLE_BROWSER_GEOCODING_ENABLED=1`, `LABOR_MAP_GOOGLE_BROWSER_GEOCODING_KEY`를 대상 가상 호스트의 비공개 설정에 추가한다. 전용 키로 프레임의 Maps JavaScript API와 Geocoding Service를 함께 불러온다. 기존 지도 키는 Maps JavaScript API 제한을 유지한다. 브라우저 조회를 켜면 `/map/geocode`는 404를 반환한다. 전용 키 설정이 없거나 기존 지도 키와 같으면 공개 좌표만 지도에 표시한다. 이전 설정으로 복구하려면 브라우저 조회 스위치를 제거하거나 전환 직전의 비공개 설정을 복원한다. 서버 조회는 기존의 보호된 서버 설정이 있는 환경에서만 동작한다.

운영에서 켜기 전에 담당자가 전용 프로젝트 또는 승인된 분리 구성에 **Maps JavaScript API와 Geocoding API를 함께 허용한 별도 웹사이트 키**를 발급하고, 허용 출처를 `https://younglabor.kr/*`로 제한한다. 같은 프로젝트의 **Geocoding v3 requests per day** 상한을 먼저 300 이하로 적용한다. 승인된 시험에서 브라우저 요청이 v3 항목에 집계되는지 확인한 뒤 공개한다. 일일 한도는 프로젝트 단위이며 브라우저 탭의 자체 제한과 예산 알림과는 별개다. [키와 API 제한](https://developers.google.com/maps/api-security-best-practices) · [브라우저 Geocoder의 v3 백엔드](https://developers.google.com/maps/documentation/geocoding/quick-reference) · [Geocoding 할당량](https://developers.google.com/maps/documentation/geocoding/usage-and-billing)

`includes/labor-map/browser-geocoding.json`에는 방문 확인을 마친 36곳의 공개 기관 ID, 장소 ID, 공개 방문 주소 체크섬, 건물 24곳과 단지 12곳의 표시 기준을 담는다. 공개 좌표가 없는 검수 사무실 중 Google Geocoding v4 주소 검증을 통과한 6곳(98곳 범위 4곳·한비넷 2곳, 모두 `building` 정밀도)은 `includes/labor-map/offices.json`에 장소 ID, 공개 사무실 주소 체크섬(`addressHash`), 정밀도만 담아 `/map`의 Google 지역 지도 프레임에서만 브라우저로 조회한다. 이 데이터는 코드와 함께 배포된다. 주소가 바뀐 곳은 다시 검수한 뒤 갱신한다. Google의 주소·좌표 응답과 검수 원본은 공개 자료에 포함하지 않는다. 프레임은 현재 지역과 필터의 기관을 한 곳씩 요청하고, 응답의 장소 ID, 국가·시도·시군구, 공개 도로명·번호, 지역 범위와 정밀도를 검증한다. 평택의 동일 건물 지번 및 부천의 행정구 생략은 공개 공식 안내로 검수한 예외다. 단지로 검수한 곳의 응답이 건물 정밀도여도 단지로 표시한다. 장소 ID와 좌표는 Google 프레임 안에서만 사용하고, 상위 페이지에는 표시 여부와 정밀도만 전달한다. [JavaScript Geocoding Service](https://developers.google.com/maps/documentation/javascript/geocoding) · [Geocoding 정책과 장소 ID 보존](https://developers.google.com/maps/documentation/geocoding/policies)

같은 프레임에서는 조회가 진행 중인 기관과 이미 확인한 기관을 중복 요청하지 않는다. 필터를 바꾸거나 자체 지도·목록으로 이동하면 대기열을 갱신한다. 먼저 시작된 조회는 끝나더라도 새 필터 밖에서는 핀을 그리지 않는다. 조회가 8초를 넘기거나 `OVER_QUERY_LIMIT`를 받으면 30초가 지난 뒤 **누락된 위치 다시 조회**로 이어갈 수 있다. 일시 오류에서도 버튼으로 남은 곳을 조회한다. 프레임당 시도 상한은 검수 건수의 두 배이며, 확인한 좌표는 프레임 메모리에서 최대 24시간 보관한다. 자체 지도와 외부 임베드에서는 공개 라이선스가 확인된 독립 좌표(방문 확인 122곳·사무실 주소 138곳, 총 260곳)만 사용하며 Google 조회 좌표(방문 36곳·사무실 6곳, 총 42곳)는 포함하지 않는다. `/map`의 Google 지역 지도에서는 공개 좌표 260곳과 Google 전용 조회 42곳을 합쳐 총 302곳을 표시할 수 있다.

### 사무실 주소 검수 자료 적용

1차 SQLite의 `상담·연락 확인` 157곳을 나눠 검수한다. 원본에 주소가 있는 98곳은 `office98-review.csv`와 `office98-public-coordinates.csv`로 검수한다. 주소가 비어 있던 59곳은 `office59-addresses.csv`에 공식 근거를 갖춘 주소부터 보완한다.

검토 CSV 열은 `id,name,office_address,status,source_url,place_id,precision,reason`이다. `verified`는 원본과 기관명·주소가 일치하고 근거인 공개 HTTPS 링크가 있을 때 발행한다. `pending`, `excluded`, 중복 ID와 원본 불일치는 보류한다. `reason`은 조사 기록에만 남긴다. 원본 주소가 달라졌다면 원본 정정과 근거 확인을 먼저 한다.

보완 주소 CSV의 열은 `id,name,office_address,source_url,visit_status,visit_address,note`이다. 원본의 주소 공란 59개 ID 중 공개 주소와 근거가 검증된 항목을 목록에 표시한다. 방문 상담, 사전 신청 대면 상담, 직접 방문 신고가 공개 근거로 확인되고 방문 주소가 사무실 주소와 일치할 때 전체 지도에서 방문 유형과 근거를 함께 표시한다. 일정이 끝난 행사 공지는 별도로 명시된 사무실 주소 확인에 쓸 수 있으며, 상시 방문 여부는 현행 안내를 대조한다. 이 자료의 후속 검수와 좌표를 받으면 `--additional-office-review` 및 `--additional-office-coordinates`로 추가한다. 좌표 검수 `pending`은 주소 확인 자료를 갖춘 항목에 한해 주소를 표시한다.

공개 좌표 CSV 열은 `id,office_address,latitude,longitude,coordinate_source_url,coordinate_license,precision`이다. 검수한 ID 및 주소와 정밀도가 맞고 출처에 재사용 조건이 확인된 좌표를 쓴다. 공개 좌표가 없는 곳은 검수한 Google 장소 ID와 `building` 또는 `complex` 정밀도가 있을 때 브라우저 조회 후보가 된다. 검수된 주소는 좌표를 준비하는 동안에도 목록에 표시한다. CSV는 UTF-8로 저장한다.

창원외국인근로자지원센터를 비롯해 Overture Buildings의 건물 윤곽에서 내부 대표점을 추출한 좌표에는 ODbL 1.0과 Qian Shi 외 원자료의 CC BY 4.0을 지도와 상세 목록에 표시한다. [Overture Buildings 출처·라이선스](https://docs.overturemaps.org/attribution/#buildings) · [Qian Shi 외 원자료](https://doi.org/10.5281/zenodo.8174931)

```sh
python3 scripts/export-labor-map.py '/경로/전국노동인권단체지도_1차_2026-12-20.sqlite3' \
  --output includes/labor-map/organizations.json \
  --office-review '/경로/office98-review.csv' \
  --office-coordinates '/경로/office98-public-coordinates.csv' \
  --office-addresses '/경로/office59-addresses.csv' \
  --additional-office-review '/경로/office59-review.csv' \
  --additional-office-coordinates '/경로/office59-public-coordinates.csv' \
  --office-output includes/labor-map/offices.json
```

출력 통계의 `office_scope`, `office_published`, `office_public_coordinates`, `office_place_ids`와 보류 건수를 확인한다. 추가 자료 통계에는 `additional_` 접두사가 붙는다. 검수 자료가 아직 없는 묶음은 해당 입력 옵션을 생략한다. 기본 변환은 사무실 자료를 건드리지 않으며 공개 기관 282곳과 방문 확인 125곳을 기존 방식으로 생성한다.

전체 지도의 목록에서 **사무실 주소 · 방문 전 전화 확인**(한비넷 사무실은 **사무실 주소 · 방문 전 확인**)을 표시한다. 전국 전화 창구는 전국 목록에 남고 검수된 사무실 핀은 해당 주소의 시·도에서 볼 수 있다. 방문 확인 필터에서는 해당 창구가 제외된다. 가까운 순에서는 사무실 핀과 거리를 표시하지 않으며 공개 상담 목록에서 주소를 볼 수 있다. 독립 공개 좌표는 자체 지도와 Google 지역 지도에서, Google 조회 좌표는 Google 지역 지도에서 사각형으로 표시한다. 같은 위치에 모인 핀은 한 버튼에서 각 기관과 장소 유형을 선택한다. 외부 삽입도 동일한 공개 기관 357곳·사무실 주소 149곳·공개 좌표 260곳(방문 122곳·사무실 138곳)을 자체 지도로 표시하며 Google 지도와 Google 전용 좌표는 포함하지 않는다. 외부 삽입의 전국 상담 창구(11곳)는 초기 높이(2400px 상한)를 지키기 위해 첫 창구와 펼치기 버튼으로 보여 준다.

전국에서는 주소를 조회하지 않는다. 브라우저 조회는 현재 지역과 필터의 검수된 장소를 한 곳씩 처리하며 동일한 장소 ID의 응답을 해당하는 주소별로 대조한다. 프레임에서 사무실 요청을 최대 30회까지 시도하며 방문 요청 한도를 별도로 유지한다. Google의 대기 안내나 일시 오류에는 기존 재조회 동작을 따른다. Google에서 조회한 사무실 좌표는 Google 프레임 메모리에서만 사용한다.

### 한비넷 사무실 자료

한비네 2026 주소록의 소속과 주소는 검수 후보를 찾는 데 사용한다. 공개 내보내기는 공식 근거를 대조한 별도 검토표를 읽는다. 위 사무실 내보내기 명령에 다음 세 옵션을 함께 추가하고, 공개 JSON 두 파일을 조사 폴더에서 먼저 확인한다.

```sh
--hanbinet-review '/경로/hanbinet2026-review.csv' \
--hanbinet-coordinates '/경로/hanbinet2026-coordinates.csv' \
--hanbinet-checked 2026-12-21
```

검토표는 `row,id,name,office_address,region,source_url,status,reason,visit_status,public_phone` 열을 쓴다. `row`는 자료를 확인한 2026 시트의 원본 행 번호다. 129~130행의 개인 메모는 검수 대상에서 제외한다. `new`는 공식 공개 주소와 근거를 갖춘 신규 기관이다. 확정 ID를 재사용하거나 `HB-260000-행번호`를 새로 부여하고, 사무실 유형과 검수된 기관 대표전화를 표시한다. `update`는 표시 중인 기관의 ID와 지부명, 지역을 대조해 사무실 정보만 보완한다. 이미 공개 중인 주소와 충돌하거나 기존 방문·예약 정보가 있는 항목은 추가 검수를 위해 보류한다. `existing`은 기존 공개 정보를 유지한다. 공개 기관의 사무실 자료가 비어 있고 주소와 재사용 가능한 좌표를 함께 확인했을 때 해당 ID의 사무실을 보완할 수 있다. `hold`는 보류한다. 내보내기 통계의 `hanbinet_` 항목에서 발행·보류 건수를 확인한다.

2024년 자료는 `--hanbinet-2024-review`와 `--hanbinet-2024-coordinates`로 함께 지정한다. 2024년 검토표와 좌표표는 원본 행 2~71의 별도 번호를 사용한다. 2026년 검토와 ID 또는 같은 지역의 기관명이 겹치는 2024년 행을 제외하고, 현재 공식 근거를 갖춘 행을 반영한다. 2026년 주소 공란이나 목록 누락만으로 공개 자료를 삭제하지 않는다.

2024년 여주노동권익센터 44행과 2026년 여주시노동권익센터 17행은 같은 기관이므로 두 연도 검토표가 있으면 2026년 ID를 사용한다. 울산 노동인권센터의 상담 연락은 유지하며, 사용허가 갱신이 확인될 때까지 남구 복지회관 사무실 표시는 보류한다. [울산시설공단 사용허가 시설](https://www.uic.or.kr/welfare/info/info03.do) · [민주노총 울산 상담소 안내](https://nodong.org/index.php?category=7816983&mid=consult_info)

당진시 노동권익센터는 시 공식 안내가 확인되면 통합 전 당진 비정규직지원센터 ID를 이어받고 공식 기관명과 연락처를 표시한다. 방문 상담 여부는 사무실 주소와 별도로 확인한다. [당진시 노동권익센터 안내](https://www.dangjin.go.kr/welfare/sub04_01.do)

음성노동인권센터는 센터가 제공한 이전 안내와 개소 후속 보도로 확인한 사무실 주소를 기존 조사 ID에 연결한다. 전화번호와 방문 확인은 비어 있는 상태를 유지하며, 검수된 Google 장소 ID(`building`)는 `/map`의 Google 지역 지도 프레임에서만 사각형 사무실 핀으로 표시한다. [센터 제공 이전 안내](https://xn--9m1by6x7ve.kr/article/3486) · [개소 후속 보도](https://xn--9m1by6x7ve.kr/article/3507)

우리동네노동권찾기(2026년 60행)는 공식 홈페이지의 주소·대표전화와 2026-12-22 소재지 확인을 근거로 사무실만 표시한다. 방문상담 여부는 미확인이다. 2024년 47행과 같은 기관이고 서울 남부지역 노동자 권리찾기 사업단과는 별개다. [단체 공식 홈페이지](https://udong.org/)

청년노동자인권센터(2026년 64행)는 [단체소개](https://younglabor.kr/about)의 공개 주소를 근거로 사무실만 표시한다. 사단법인 희망씨(63행)와 같은 건물이라 같은 좌표를 쓰며 별개 기관이다. 공개 대표전화가 없어 전화번호를 비우고 안내 링크는 공식 홈페이지 첫 화면으로 둔다(`HANBINET_INFO_URLS`). 방문상담 여부는 미확인이다.

좌표표는 `row,name,office_address,latitude,longitude,coordinate_source_url,coordinate_license,precision,status,reason` 열을 쓴다. 검수표와 같은 행 번호·기관명·주소이면서 재사용 조건과 정밀도를 통과한 `verified` 좌표만 사무실 핀에 쓴다. 공개 좌표가 `pending`(위경도 공란)이더라도 `Google Geocoding v4 주소 검증 통과(place_id=..., precision=building|complex)` 기록과 행별 `precision`이 일치하면 `/map` Google 지역 지도 전용 `placeId`·`addressHash`·`accuracy`로 연동하며 공개 좌표 CSV나 자체 지도·외부 임베드에는 포함하지 않는다. 주소 근거가 확인되고 좌표가 `pending`인 기관은 목록에서 확인할 수 있다. 한비넷 사무실은 전체 지도와 외부 임베드에서 **사무실 주소 · 방문 전 확인**으로 표시하며 상황 필터 및 방문 확인 필터의 대상에서 제외된다. 원본 주소록, 검토표, 좌표 검토표 및 검토 메모는 조사 폴더에 보관한다.
