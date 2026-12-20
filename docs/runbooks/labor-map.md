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

높이 자동 조절 방식은 iframe 바로 뒤에 위젯 스크립트를 붙인다. 생성기에서 복사한 주소 그대로 사용한다. 위젯은 각 iframe을 독립적으로 조절하며, 프레임과 부모는 서로의 창과 출처를 검증해 높이 메시지만 주고받는다. 호스트가 스크립트를 허용하지 않으면 고정 높이 iframe이나 링크 버튼을 쓸 수 있다. 프레임 안에서는 검색과 지역 선택을 사용할 수 있고, 위치 검색은 **위치로 찾기**에서 전체 지도를 열어 사용할 수 있다.

교차 출처 프레임 삽입 허용 범위는 `/map/embed` 응답이다. 삽입 URL은 등록된 시·도 코드, 주제 ID, `map`·`list` 값만 받는다. 실제 사이트에서 생성하는 코드에는 사이트의 주소가 들어간다.

## 자료 갱신

조사 폴더의 `전국노동인권단체지도_1차_2026-12-20.sqlite3`과 같은 폴더의 `verified_locations.csv`를 읽기 전용 원본으로 사용한다. 다음 명령으로 공개 목록만 다시 만든다. 다른 위치의 좌표 파일을 사용하면 `--locations`로 경로를 지정한다.

```sh
python3 scripts/export-labor-map.py '/경로/전국노동인권단체지도_1차_2026-12-20.sqlite3' \
  --output includes/labor-map/organizations.json
php tests/labor-map.test.php
node --test tests/labor-map.test.js
PYTHONDONTWRITEBYTECODE=1 python3 tests/labor-map-export.test.py
```

공개 목록은 방문을 확인했거나 상담·신고 연락을 확인한 항목에서 생성한다. 변환 명령이 제외 상태, 중복, 주소 불일치, 좌표 충돌, 시·도 누락을 확인한다. 방문 주소는 공개 방문 확인 자료에서 가져오며 개인번호, 사무실 전용 주소, 원문 메모와 후보 기록은 발행 자료에서 제외한다. 신고 접수 창구는 방문상담과 별도 안내를 사용한다.

좌표 CSV의 기관 ID와 방문 주소가 일치하고 재사용 조건이 확인된 행에 건물 지점을 표시한다. 여러 출처에서 확인된 동일 건물 중 50m 안의 위치는 출처와 이용 조건이 붙은 CSV 값을 택한다. 범위를 넘는 위치 충돌은 해소될 때까지 좌표를 발행하지 않는다. CSV가 없으면 동기화 도구는 재사용과 주소 일치가 별도로 검토된 수원역 지점만 유지한다. 파일의 숫자는 층이나 출입구까지의 도보 경로를 뜻하지 않는다.

`reviewed-overrides.json`은 동일 기관의 조사 ID에 주제·상담 안내 등을 보완한다. 부산노동권익센터는 최종 원본에서 연락 확인이지만, 공식 안내에서 예약 후 방문상담을 확인해 방문 정보를 보완했다. 조사 DB를 다음번에 갱신할 때 이 변경을 반영하면 된다. 프로그램은 운영 DB를 조회하거나 갱신하지 않는다. [부산노동권익센터 노동법률 상담 안내](https://www.bslabors.or.kr/sub/business/legalCounsel.php) · [부산광역시 노동상담소](https://www.busan.go.kr/depart/work05)

### 경계·좌표 출처

- 시·도 경계는 geoBoundaries가 배포한 Natural Earth 기반의 2021년 대한민국 ADM1 공개 도메인 자료다. 시·도 명칭을 현재 표기로 맞추고 브라우저에서 표시할 경로로 투영했다. [geoBoundaries 메타데이터](https://www.geoboundaries.org/api/current/gbOpen/KOR/ADM1/) · [Natural Earth 이용 조건](https://www.naturalearthdata.com/about/terms-of-use/)
- 건물 좌표는 공개 자료의 해당 주소를 대조했으며 각 지점에 자료 링크와 이용 조건을 표시한다. Overture의 Meta Places와 Foursquare에서 받은 좌표에는 해당 제공자와 라이선스 원문을 표시한다. [소상공인시장진흥공단 상가(상권)정보](https://www.data.go.kr/data/15083033/fileData.do) · [국가철도공단 철도역 정보](https://www.data.go.kr/data/15067652/fileData.do) · [OpenStreetMap 저작권과 라이선스](https://www.openstreetmap.org/copyright) · [Overture 출처와 라이선스](https://docs.overturemaps.org/attribution/#places)

```sh
curl -fsSL 'https://www.geoboundaries.org/data/snapshots/1c423398df24ddf6e730b116567d2181c9782778d0459c3f3b76ca2f9f12b6bc/gbOpen/KOR/ADM1/geoBoundaries-KOR-ADM1.geojson' \
  -o /tmp/younglabor-kor-adm1.geojson
python3 scripts/build-labor-map-regions.py /tmp/younglabor-kor-adm1.geojson includes/labor-map/regions.json
```

원본 GeoJSON SHA-256은 `1054a8cbec7ec0827e73ad4f05591a54d08f8b68354785f71574c73fae0aff2b`이다.

## 선택형 Google 지도

대면 상담처로 이어지는 경로에만 선택형 주변 지도를 연결했다. 사용자가 **Google 지도에서 주변 보기**를 눌러야 Google 스크립트가 격리된 프레임 안에서 로드된다. 프레임은 공개 방문 좌표만 사용한다. API 실패 시 전국 지도와 길찾기 링크는 계속 동작한다.

기본값은 비활성화다. 운영에서 켜기 전에 담당자가 비영리 계정 자격, 프로젝트와 결제 계정, Maps JavaScript API의 요금 조건, 허용 도메인, 약관과 사이트 개인정보 안내를 확인한다. 프로그램 크레딧에는 별도의 Google 승인과 결제 계정이 필요하다. [Google 비영리 지원 자격](https://support.google.com/nonprofits/answer/3215869?co=GENIE.CountryCode%3DKR&hl=ko) · [지도 크레딧 활성화](https://support.google.com/nonprofits/answer/3367237?hl=ko-KR) · [Maps JavaScript API 사용량과 결제](https://developers.google.com/maps/documentation/javascript/usage-and-billing) · [지도 정책](https://developers.google.com/maps/documentation/javascript/policies)

기존 XAMPP 설정인 `/Applications/XAMPP/xamppfiles/etc/httpd.conf` 또는 포함된 `extra/httpd-vhosts.conf`에서 대상 가상 호스트의 웹 서버 환경에 `LABOR_MAP_GOOGLE_ENABLED=1`과 `LABOR_MAP_GOOGLE_BROWSER_KEY`를 설정할 수 있다. PHP 내장 서버는 프로세스 환경을 사용한다. 브라우저 키의 웹사이트 제한은 실제 사용하는 로컬 출처인 `http://127.0.0.1:18764/*` 또는 `http://localhost:8080/*`만 적용하고 API 제한은 Maps JavaScript API로 둔다. 페이지 경로에 의존하지 않는 출처 제한을 사용한다. 실제 설정 파일이나 운영 키는 변경하지 않았다. [Google Maps 키 제한 지침](https://developers.google.com/maps/api-security-best-practices) · [Maps JavaScript API 로더](https://developers.google.com/maps/documentation/javascript/load-maps-js-api)
