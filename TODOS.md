# TODOS

## Deferred Work

### news.php: DB 기반 CMS 확장
- **What:** news.php를 하드코딩 PHP 배열에서 DB 기반 콘텐츠 관리로 전환
- **Why:** 3년 운영 중 캠페인 후기, 배경 설명, 공지사항이 쌓이면 PHP 파일 직접 편집으로는 한계
- **Pros:** 관리자 패널에서 글 작성/수정/삭제 가능. 비개발자도 콘텐츠 관리 가능
- **Cons:** DB 스키마 추가, admin 패널 확장 개발 필요
- **Context:** 디자인 문서 Approach C에서 보류. 캠페인(3월 시작) 이후 콘텐츠 양을 보고 필요성 판단. admin 패널 프레임워크가 이미 있으므로 확장은 비교적 간단
- **Depends on:** 사이트 재편 (Phase 1-5) 완료 후. 실제 콘텐츠 운영 경험 후 판단

## 공개 화면 (헤더·레이아웃)

### JS가 꺼지면 모바일 메뉴가 늘 열린 채 화면을 덮음
- **Priority:** P3
- **What:** 799px 이하에서 JS가 꺼지면 `.nav`(`position:absolute`)가 늘 보이고, sticky 헤더 안에 있어 스크롤해도 헤더 아래 약 290px(375px 폭)를 계속 덮는다.
- **Fix:** JS가 없을 때는 메뉴를 흐름 안에 두거나 헤더를 sticky에서 풀지 정한다(디자인 결정).
- **Context:** fix/mobile-menu-focusout에서 Tab 이탈을 고치면서 남은 부분이다. JS가 켜진 경우만 고쳤다.

## DB 이관 (RenewalMigration / RenewalSeed)

Migrate Cafe24 DB workflow로 apply를 쉽게 재실행할 수 있게 되면서 드러난 기존 이관 코드의 약점. 첫 apply 한 번에는 영향 없음 (런북에 "apply는 한 번만" 명시).

### seed 재실행 시 지운 초기 콘텐츠가 되살아남
- **Priority:** P2
- **What:** `RenewalSeed.php`는 slug만 보고 넣으므로, 관리자가 지우거나 slug를 바꾼 초기 글·사업이 apply 재실행 때 `published`로 다시 생긴다. funding slug를 바꾸면 `year UNIQUE` 충돌로 seed가 매번 실패한다.
- **Fix:** seed 완료 마커(`20261011-renewal-seed`)를 seed 트랜잭션 안에서 `renewal_migrations`에 남기고, 있으면 seed를 건너뛴다. 이 마커를 `deployMigrationStatus()`의 pending 조건에도 넣는다. 지금은 이관 마커가 seed보다 먼저 기록되어, seed가 실패하거나 그 사이에 요청이 끊기면 status가 "up to date"로 나온다 (counts로만 알 수 있음).

### 중간에 실패한 기본 스키마가 재실행으로 복구되지 않음
- **Priority:** P2
- **What:** `migrateRenewal()`은 `content_posts` 존재만 보고 `20260921_create_managed_content.sql`을 건너뛴다. 이 SQL의 CREATE TABLE에는 `IF NOT EXISTS`가 없어, `content_posts`만 생기고 `content_files`가 실패하면 이후 apply가 계속 건너뛰고 status는 영원히 pending이다.
- **Fix:** SQL에 `IF NOT EXISTS`를 넣거나 테이블별로 판단한다.

### 매 apply마다 content_posts.type ENUM을 덮어씀
- **Priority:** P3
- **What:** `ALTER TABLE content_posts MODIFY type ENUM(...)`이 조건 없이 실행된다. 나중에 ENUM 값을 추가하면 재실행 시 strict 모드에선 오류, non-strict에선 값이 `''`로 사라진다.
- **Fix:** 현재 컬럼 정의를 조회해 다를 때만 실행한다.

### prune 시 서버의 database/ 파일 삭제 가능
- **Priority:** P3
- **What:** `database`가 배포 제외 목록에서 빠져, `DEPLOY_PRUNE_REMOVED=true`이면 서버에만 있는 database/ 파일(수동 덤프 등)이 삭제 대상이 된다. 기본값은 false.
- **Fix:** `DeploySafety.php`의 보호 경로에 `database`를 추가한다 (복사에는 영향 없음).

### 이관 workflow를 main 외 브랜치에서 실행 가능
- **Priority:** P3
- **What:** `if: github.ref == 'refs/heads/main'`은 보안 경계가 아니다. 쓰기 권한이 있으면 다른 브랜치에서 workflow를 고쳐 같은 secret으로 실행할 수 있다.
- **Fix:** GitHub Environment(main 브랜치 제한, 승인자 지정)를 만들고 `DEPLOY_SECRET`을 그 Environment로 옮긴다.

### deploy.yml 서명 payload가 고정되어 재사용 가능
- **Priority:** P3
- **What:** `deploy.yml`의 push payload가 고정 문자열이라 한 번 노출된 서명을 영구히 재사용할 수 있다. secret을 `${{ }}`로 스크립트 본문에 직접 넣어 `'`가 들어가면 깨지고, `permissions:`도 없다.
- **Fix:** migrate.yml처럼 secret을 env로 넘기고 `requested_at`을 넣어 push 경로에도 신선도 검사를 적용한다. `permissions: {}`를 추가한다.

### 카페24 OPcache 설정 미확인
- **Priority:** P3
- **What:** `opcache.validate_timestamps=0`이거나 `revalidate_freq`가 길면, 배포 직후에도 옛 deploy.php가 migrate를 "Ignored event"로 응답할 수 있다. 이 경우 "Deploy를 다시 실행" 안내로 해결되지 않는다.
- **Fix:** 카페24 phpinfo에서 opcache 설정을 확인하고, 필요하면 배포 끝에 복사한 .php 파일마다 `opcache_invalidate()`를 호출한다.

## Completed

### 모바일 메뉴를 연 채 Tab으로 나가면 메뉴가 닫히지 않음
- **Priority:** P2
- **What:** 799px 이하에서 모바일 메뉴를 연 채 Tab으로 본문에 가도 메뉴가 열려 있었다. 드롭다운은 `--header-h`에 들어가지 않아 그 아래 본문 포커스를 가렸다(WCAG 2.4.11). 재현: 375x800에서 다음 본문 링크가 화면 y 200에 있으면 가려졌고, 667x375(가로 모드)에서는 Tab으로 가는 본문 요소 4개가 모두 가려졌다.
- **Context:** fix/sticky-header-scroll-padding의 /ship 적대적 리뷰(Claude)에서 발견.
- **Completed:** 2026-10-22 (fix/mobile-menu-focusout). `footer.php`가 헤더 `focusout`에서 `relatedTarget`이 헤더 밖이고 메뉴가 열려 있으면 `toggleMenu()`로 닫는다. 창 전환처럼 `relatedTarget`이 없을 때는 닫지 않는다. `tests/public-anchor-offset.test.js`에 Tab 이탈 경우를 넣었고, 수정 전 footer에서 실패한다. JS가 꺼진 경우는 위 P3로 남겼다.

### 브라우저 테스트가 Chrome이 종료되지 않으면 멈출 수 있음
- **Priority:** P3
- **What:** `cleanup()`이 Chrome `exit`를 제한 없이 기다려, SIGTERM을 무시하는 Chrome(래퍼로 재현)에서 테스트가 통과한 뒤 100초 넘게 멈췄다. 프로필 삭제가 실패하면 통과한 실행이 exit 1이 됐다. 같은 테스트의 Node `fetch` 사전 확인은 keep-alive 연결을 남겨, 연결을 하나씩만 받는 미리보기 서버(`httpd -X`)에서 실행이 26~47초 걸리거나 60초 감시 타이머에 걸렸다.
- **Context:** fix/sticky-header-scroll-padding의 /ship 적대적 리뷰(Codex, Low)와 테스트 스페셜리스트.
- **Completed:** 2026-10-22 (fix/mobile-menu-focusout). SIGTERM 뒤 5초 안에 끝나지 않으면 SIGKILL로 올리고, stderr 파이프를 닫고, 프로필 삭제 실패는 경고만 남긴다. cleanup이 끝을 보장하므로 감시 타이머를 따로 두지 않았다. 사전 확인은 Node `fetch` 대신 Chrome 탐색 응답 상태(`performance` navigation `responseStatus`)로 바꿨다. 미리보기 서버에서도 약 10초에 끝난다.

### 고정 헤더가 앵커 이동 대상 제목을 가림 (좁은 폭·큰 글자)
- **Priority:** P2
- **What:** 앵커 이동 대상에 sticky 헤더만큼의 여백이 없어서 홈 주 버튼의 `work#programs`나 `#contact`로 이동하면 섹션 제목이 sticky 헤더 뒤에 가려진다. 처음에는 큰 글자에서만 생긴다고 봤다. 글자를 150% 이상 키우면 새 로고(`청년노동자인권센터 청쎈`)가 2~3줄로 접혀 헤더가 높아진다(800px·200%에서 155px → 248px). 그러나 측정해 보니 평소 크기(100%)에서도 375·800px 폭이면 77~89px가 가려졌다.
- **Fix:** (처음 계획) 헤더 높이에 맞춘 `html{scroll-padding-top:...}`을 넣는다. 이 방식은 헤더 메뉴로 포커스가 갈 때 페이지가 튀어서 쓰지 않았다. 실제 수정은 아래 Completed 줄에 적었다.
- **Context:** design/logo-hero-cleanup 브랜치의 /ship 최종 리뷰(Claude adversarial)에서 발견. 같은 PR에서 큰 글자일 때의 로고·메뉴 겹침과 넘침은 이미 고쳤다.
- **Completed:** 2026-10-15 (fix/sticky-header-scroll-padding). `footer.php`의 `ResizeObserver`가 실제 헤더 높이를 `--header-h`에 넣고, `style.css`가 앵커 대상(`main`과 그 안의 `[id]`)에는 헤더 높이보다 1px 작게(섹션 윗선이 헤더 아랫선과 겹치도록), 헤더 밖 포커스 요소에는 헤더 높이 + .5rem(포커스 링이 보이도록) `scroll-margin-top`을 준다. `html`에 `scroll-padding-top`을 쓰지 않는 이유는 헤더 메뉴로 포커스가 갈 때 페이지가 튀기 때문이다. `tests/public-anchor-offset.test.js`가 Chrome에서 확인한다.
