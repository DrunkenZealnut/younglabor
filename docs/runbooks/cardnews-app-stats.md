# 일일 카드뉴스 앱 통계

관리자 메뉴 **방문 통계 → 일일 카드뉴스 앱 통계**에서 회차를 선택한다. 집계가 있는 가장 최근 회차가 기본으로 열린다. 같은 회차의 기초 노동상담과 SafeCam은 QR·홈페이지 본문 유입별로 표시된다.

## 링크와 측정 규칙

- 기존 `/services/laborconsult`와 `/services/safecam` 주소를 사용한다. QR에는 `utm_source=cardnews&utm_medium=qr&utm_campaign=youth_labor_daily_20261218`을 붙이고, 홈페이지 원고에는 같은 주소의 `utm_medium`을 `article`로 쓴다. 다음 회차부터는 캠페인의 마지막 여덟 자리를 회차 날짜 `YYYYMMDD`로 바꾼다. 앱은 주소 경로로 구분한다.
- 소개 페이지 열기는 통계 요청이 하나라도 도착한 페이지 열기 횟수다. 새로고침도 한 번으로 센다. 버튼 클릭은 **App Store에서 받기**를 실제로 누른 횟수를 페이지 열기당 최대 100회까지 센다. 링크는 기존 스토어 주소로 바로 이동한다. 실제 앱 설치 여부는 알 수 없다.
- 스크립트가 실행된 뒤 브라우저에서 탭이 보이는 시간을 누적한다. 창을 전환하거나 앱으로 이동해 탭이 숨겨진 동안은 시계를 멈춘다. 평균은 1초 이상의 누적 체류시간이 도착한 페이지 열기 건수로 나눈다. 페이지당 최대 30분을 세며, 측정 건수가 0이면 평균을 `—`로 표시한다. 탭이 보여도 실제로 글을 읽었다는 뜻은 아니다. 앱 전환·강제 종료·스크립트 또는 네트워크 차단 시 페이지 열기, 클릭 또는 마지막 체류시간이 빠질 수 있다.
- `services/view.php`가 올바른 캠페인에만 스크립트를 붙인다. `assets/js/cardnews-stats.js`는 최초 표시, 버튼 클릭, 탭 숨김 또는 이탈 때 `api/cardnews-event.php`에 누적값을 비동기로 보낸다. `includes/CardnewsStats.php`는 회차·앱·유입과 페이지 열기마다 무작위로 만든 키를 사용해 누적값의 최댓값을 저장한다. 재전송 순서가 바뀌어도 중복 합산하지 않는다. 키는 쿠키나 브라우저 저장소에 보관하지 않는다. 새 테이블에 이름·연락처·IP·브라우저 정보·원본 URL을 저장하지 않는다.
- 수집 요청은 같은 출처의 JSON POST로 제한한다. 브라우저가 보고하는 운영 참고용 관찰치이므로 자동화 요청이 들어오면 수치에 반영될 수 있다.

## 적용

1. 전용 `_test` DB에서 아래 검사를 실행한다. 코드가 올라와도 테이블이 없는 동안 공개 안내와 App Store 링크는 작동하며, 기존 관리자 통계도 계속 열린다.
2. 운영 반영이 승인되면 [DB 이관 안내](../../DEPLOYMENT.md)의 절차로 코드 배포 후 `status`, DB 백업, `apply` 순서로 진행한다. `apply`는 `database/migrations/20261218_create_cardnews_app_visits.sql`을 실행한다. 이후 `status`에서 `cardnews_app_visits`, `20261218-cardnews-app-stats` 기록과 `pending: false`를 확인한다. `apply`의 기존 개편 이관·seed 동작도 같은 안내에 따른다.
3. 관리자가 방문 통계의 카드뉴스 영역을 확인한다. 수집은 테이블 생성 뒤 브라우저에서 새로 들어오는 이벤트부터 시작한다. 적용 전 방문 기록은 소급 집계하지 않는다.

```sh
php tests/cardnews-stats.test.php
node --test tests/cardnews-stats.test.js
TEST_DB_PORT=33317 php tests/integration/cardnews-stats.test.php
TEST_DB_PORT=33317 php tests/integration/deploy-migration.test.php
```
