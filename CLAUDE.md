# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**청년노동자인권센터** (Young Labor Workers' Rights Center) - 반도체산업 청년노동자 권리 옹호를 위한 PHP 웹 애플리케이션. 단체 홍보 멀티페이지, 청소년노동안전동아리 신청, 관리자 패널을 포함.

- **Stack**: Vanilla PHP 8+, MySQL (MariaDB), HTML5, CSS3, vanilla JavaScript, Apache (XAMPP)
- **No framework, no package manager, no build tools**
- **Database**: MySQL — admin 패널, 동아리 신청, 문의 관리, 방문자 통계에 사용
- **Production URL**: https://younglabor.kr (카페24 서버)
- **Local URL**: http://localhost:8080/younglabor

## Design Context

> 전체 내용: `.impeccable.md`. 스타일/컴포넌트/카피 톤 작업 시 항상 참고할 것.

**Users**: 주요 대상은 일반 대중·언론(단체를 처음 접하는 방문자). 후원자/재단, 학교, 반도체고 학생(동아리 지원자)도 사용하지만 1순위 독자는 아님. 첫 화면에서 "누구를, 왜"가 즉시 읽혀야 하고, 공감→다음 행동(신청/문의/공유)으로 이어져야 함.

**Brand Personality**: 활력(vitality) · 주도성(agency) · 신뢰. 무거운 소재(청소년 노동자 안전, 산업재해)를 다루지만 "피해자를 대변하는 무거운 기관"이 아니라 "청소년 당사자가 만드는 변화"로 포지셔닝. 관공서식 딱딱함도, 과도한 피해자 서사 톤도 지양.

**Aesthetic Direction**: 에디토리얼/디자인 스튜디오 톤(Figma 'Frame & Form' 참조) — 헤어라인 그리드, 초대형 타이포(Pretendard), 라운딩·그림자 없음, 컬러 블록(라임그린 `#CEE84F`/딥퍼플 `#430086`/블랙·화이트). **산업안전 시각 모티프(경고색·안전선·PPE 이미지)는 명시적으로 배제** — 안전이라는 주제를 색으로 직역하지 않고 추상 팔레트로 에너지를 전달.

**Design Principles**:
1. 활력이 먼저, 경고는 나중 — 안전을 경고색·안전선으로 직역하지 않는다
2. 자신감 있는 스케일 — 초대형 타이포·헤어라인 구획·넉넉한 여백을 우선한다
3. 색은 블록에, 글자는 블랙/화이트에 — 대비를 위해 텍스트 색은 항상 `#111111` 또는 화이트만 사용 (그린 블록 위 화이트 금지). 예외: 헤더 로고의 정식 명칭(`청년노동자인권센터`)은 흰 헤더 위 브랜드 보라 `#430086` 글자
4. 처음 만나는 사람의 눈높이 — 전문용어를 풀어쓰고 첫 스크린에서 존재 이유가 읽히게 한다
5. 표준을 지키되 과시하지 않는다 — WCAG AA를 기본값으로, 접근성 기능을 과잉 설계하지 않는다

## Running Locally

```bash
# Start Apache + MySQL via XAMPP
sudo /Applications/XAMPP/xamppfiles/bin/apachectl start
sudo /Applications/XAMPP/xamppfiles/bin/mysql.server start

# Main site
open http://localhost:8080/younglabor/

# Admin panel
open http://localhost:8080/younglabor/admin/

# Committee application
open http://localhost:8080/younglabor/committee/
```

## Testing

No automated test suite exists. Testing is manual via browser:

- `/test-config.php` — Main config loading test
- `/admin/setup.php` — 최초 관리자 계정 생성 (admin_user 테이블이 비어있을 때만 접근 가능)
- `/admin/` — Admin login and dashboard
- `/committee/` — Committee application form

**Apache logs**: `/Applications/XAMPP/xamppfiles/logs/`

## Architecture

```text
younglabor/
├── config.php              # Root config: multi-env .env loader, helpers, theme, site globals
├── .htaccess               # URL rewrite: extensionless URLs (about → about.php)
├── index.php               # Main landing page (문의 폼 포함)
├── about.php               # 단체소개
├── activities.php          # 사업소개
├── news.php                # 소식
├── .env / .env.local / .env.production   # Secrets/theme/site — NEVER commit
├── api/
│   ├── contact.php         # Contact form POST endpoint
│   ├── committee.php       # Committee application API
│   └── deploy.php          # GitHub webhook auto-deploy (HMAC verified)
├── includes/
│   ├── header.php          # Shared page header + nav (set $currentPage before include)
│   ├── footer.php          # Shared page footer
│   ├── Database.php        # MySQL singleton connection
│   ├── Mailer.php          # Pure PHP SMTP mailer (no PHPMailer dependency)
│   └── PageTracker.php     # Page visit tracker
├── committee/
│   └── index.php           # 청소년노동안전동아리 application form
├── admin/                  # Admin panel (session auth)
│   ├── config.php          # Admin config: session settings, constants
│   ├── auth.php            # Auth middleware (session check, timeout, CSRF)
│   ├── login.php / logout.php
│   ├── setup.php           # 최초 관리자 계정 생성
│   ├── dashboard.php       # Overview dashboard
│   ├── committee.php       # Committee application management
│   ├── contacts.php        # Contact inquiry management
│   ├── statistics.php      # Visitor statistics
│   ├── helpers.php         # Admin utility functions
│   └── api/                # committee-action.php, contact-action.php, stats-data.php
├── data/file/notices/      # Uploaded notice attachments
├── assets/                 # css/, images/, js/, files/ (공개 내려받기 PDF)
├── research/               # 정적 연구 소개 페이지 (예: semiconductor-textbook.php → /research/semiconductor-textbook)
├── admin-panel-migration.sql   # Admin panel DB migration
└── DEPLOYMENT.md           # Webhook deployment guide
```

### Shared Layout Pattern (멀티페이지)

Top-level content pages (`index.php`, `about.php`, `activities.php`, `news.php`) all follow the same skeleton:

```php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/PageTracker.php';
$currentPage = 'about';                            // drives nav active state
require_once __DIR__ . '/includes/header.php';
// ... page content ...
require_once __DIR__ . '/includes/footer.php';
```

Nav (in `includes/header.php`): 청쎈 소개(`about`) · 하는 일(`work`) · 서비스(`services`, 하위 메뉴) · 소식·자료(`board`, 하위: 소식·청년과노동·연구·자료) · [함께하기](`join`, 버튼).

### Configuration Chain

Root `config.php` loads env in override order: `.env` (공통) → then `.env.local` **or** `.env.production` (환경별, hostname으로 자동 감지). 환경별 파일이 공통 값을 오버라이드.

Provides global helpers: `env()`, `url()`, `isLocal()`, `isProduction()`, `detectEnvironment()`, `getThemeCSSVariables()`. Globals `$theme`, `$site`, `$environment`, `$baseUrl` are used throughout. `url()` builds paths relative to the detected base URL — always use it for internal links/assets.

### URL Rewriting (`.htaccess`)

- Extensionless URLs: `/about` → `about.php` (existing-file fallback)
- http → https: Cloudflare의 `CF-Visitor`가 `http`인 GET·HEAD만 301(헤더 없으면 그대로). `admin/.htaccess`는 루트 규칙을 물려받지 않아 같은 규칙을 따로 둔다 — 두 곳을 함께 고친다. `%{HTTPS}`·포트로 판단하거나 `no-store`를 빼면 무한 반복이 생길 수 있다. Test: `tests/https-redirect.test.sh`(실제 Apache), `tests/deploy-safety.test.php`

### API Response Convention

```json
{"success": true|false, "message": "...", "data": {...}}
```

## Key Conventions

- **Language**: Code comments and documentation are in Korean; class/function names are in English
- **Naming**: Classes=PascalCase, functions=camelCase, constants=UPPER_SNAKE_CASE, CSS classes=kebab-case
- **Shared layout**: New content pages must set `$currentPage` and include `header.php`/`footer.php` rather than emitting their own `<html>` shell
- **Environment detection**: Auto-detects local vs production by hostname; override via `APP_ENV` in `.env`
- **Theme**: Colors come from `.env` variables, injected as CSS custom properties (`--color-primary`, etc.)
- **No external PHP dependencies**: Everything is implemented with native PHP (cURL for HTTP, raw sockets for SMTP)

## Deployment

GitHub Actions (`.github/workflows/deploy.yml`) → `main` push → HMAC-signed webhook → `api/deploy.php` on the 카페24 server downloads the repo ZIP and overwrites files. See `DEPLOYMENT.md` for the full flow, excluded files, and troubleshooting.

- Secret: `DEPLOY_SECRET` must match between GitHub Secrets and server `.env`
- Deploy excludes `.env*`, `.git`, `.github`, `.gitignore`, `CLAUDE.md`, `.claude`, `deploy.log`, `tests`, `scripts`, `tools` (source of truth: `$CONFIG['exclude']` in `api/deploy.php`)
- Status: `gh run list --limit 5`; re-run: `gh run rerun <run-id>`
- **Prune sync (opt-in)**: set `DEPLOY_PRUNE_REMOVED=true` in server `.env` to also delete files on production that were removed from git. Always protects the exclude list above plus anything matching the deployed `.gitignore` (e.g. `data/file/notices/*` user uploads). Defaults to `false` — review `api/deploy.php`'s prune block before enabling on a live server.
- **DB migration**: production has no PHP CLI and code deploy never touches the DB. Run the manual **Migrate Cafe24 DB** workflow (`.github/workflows/migrate.yml`): `status` is read-only, `apply` runs `migrateRenewal()` + `seedRenewal()` (idempotent; back up the DB first). `gh workflow run migrate.yml -f mode=status`. Deploy and migrate share a server-side `flock` on `deploy.log`; a request that arrives while another runs gets 409.
- **Public PDFs**: `.gitignore` ignores `*.pdf` except `assets/files/*.pdf`. Deploy copies the GitHub ZIP, so a PDF meant for download must live in `assets/files/` (and be committed) or it never reaches production. Link it with `assetUrl()`.
- **Server `.env`** is never deployed — theme colors (`THEME_*`) and other config must be edited on the server directly.

## Static Research Pages

Some content is hard-coded instead of DB-managed (`content_posts`):

- `research/semiconductor-textbook.php` — 『반도체고등학교 노동안전교과서 제작을 위한 기초연구보고서』(2026.11) 소개. Copy (stats, findings, 15장 목차) lives in PHP arrays at the top of the file; PDF is `assets/files/semiconductor-textbook-basic-research-2026.pdf` (1104판). Linked from the home page (`report-feature` block after '네 가지 방식') and the top of `resources/index.php`. Styles: `.report-*` at the end of `assets/css/style.css`. Test: `tests/research-report-page.test.php`.
- 청쎈이 만든 서비스(앱·웹·영상 채널) — 데이터는 `includes/Services.php`의 `siteServices()` 한 곳. 항목 하나(`slug`·`type`(`app`|`web`|`channel`)·문구·`screens` 등)를 더하면 `/services` 목록(`services/index.php`), `/services/{slug}` 소개(`services/view.php`), 헤더 '서비스' 하위 메뉴에 자동 반영된다. 종류를 늘리려면 `siteServiceTypes()`에 추가. 아직 열지 않은 서비스는 `status => 'upcoming'`: 바로가기·링크 없이 '준비 중' 표시와 개설 예정 블록, 문의(`/#contact`) 링크만 나온다. 열면 `status`를 빼고 `primary`를 채우고, `notes`·`tagline`·`intro`·`facts`의 미개설 문구('아직 열리지 않았습니다', '개설 예정' 등)도 고친다. 미리보기가 AI 생성 이미지면 `screensAiGenerated => true`. 문구는 각 스토어 설명·사이트·저장소에서 확인한 것만 쓴다. 이미지: 앱 `assets/images/apps/`(세로 폰 화면), 웹 `assets/images/services/`(1280×800 사이트 캡처, `screenOrientation => 'landscape'`). Google Play는 미공개라 링크 없음. 예전 `/apps`(`apps.php`)는 `/services`로 301. 진입: 첫 화면 서비스 영역, 헤더·푸터 '서비스', `tools.php`·`resources/index.php` 배너. Styles: `.app-*`·`.service-*`·`.nav-group`/`.nav-submenu`. Test: `tests/services-page.test.php`.
- To replace the report, overwrite the PDF at the same path (`assetUrl()` cache-busts by mtime) and update the copy if numbers change.

## 2027 구조 (재구성 1단계, 2026-12)

- 첫 화면·청쎈 소개·하는 일·함께하기의 문구와 일정은 `includes/Plan2027.php` 한 곳(`siteMission()`·`siteWorkCategories()`·`siteParticipation()`·`siteHistory()`·`siteOperatingRoles()`). '2027 한눈에(올해의 흐름)' 일정 도식은 12-17 주인 결정으로 뺐다. 근거는 2027 인큐베이팅 신청서 — 없는 숫자·기관명·일정은 넣지 않는다. 시점은 `when`에 적고 '준비 중'은 쓰지 않는다.
- 첫 화면 보라 블록은 기초연구 수치 캐러셀: 첫 장 `siteMission()['stat']`(9.5%), 나머지 `['stats']`(보고서 PDF 쪽수를 주석에 적음). `assets/js/stat-carousel.js`가 6초마다 넘기고 마우스·포커스 때 멈추며, `prefers-reduced-motion`이면 점 단추로만 넘긴다. 스크립트가 없으면 첫 장만 보인다. 방향 카드 제목은 `cardTitle`이 있으면 그것을, 없으면 분류 이름 `title`을 쓴다.
- 하는 일 3분류: `/work/content`·`/work/school`·`/work/voice` → `work/category.php`. 옛 `/work/areas/*`는 `work/area.php`가 301(`legacyWorkAreaTarget()`), `/tools`는 `tools.php`가 `/services`로 301. DB의 `work_areas`는 공개 화면에서 더 쓰지 않는다.
- 운영위원은 실명 없이 역할만 공개한다(대표 이름은 `$site['representative']`).
- 소식 받기(이중 동의): `renderSubscribeForm()` → `api/subscribe.php`가 `includes/NewsletterService.php`로 확인 메일만 보낸다(기존 `Mailer`, `MAIL_SMTP_*`). 토큰은 해시로 `newsletter_pending`에 두고, `/subscribe-confirm`(GET은 단추만, POST에서 확정)에서 확인해야 문의함 `inquiries`에 `inquiry_type='newsletter'`로 들어간다. 횟수 제한: 같은 IP 1시간 5회 넘으면 429, 같은 받는 사람 하루 3통까지만 메일(`+꼬리표`·대소문자·Gmail 점 별칭은 `recipientKey()`로 한 사람으로 센다). 횟수 확인·기록과 확인 처리는 MySQL 이름 잠금(`younglabor_newsletter`) 안에서 하고, 메일은 잠금을 푼 뒤 보낸다. 3일 지난 기록은 `NewsletterService::purgeExpired()`가 지우며 신청·확인 때뿐 아니라 공개 방문(`PageTracker::track`)과 관리 화면(대시보드·문의)에서도 돈다. 로컬 미리보기에서 메일 대신 확인 링크를 로그(`[newsletter-confirm-link]`)로 남기려면 `.env.local`에 `MAIL_LOG_ONLY=true`(로컬 환경에서만 적용). 표는 `migrateNewsletter()`(마커 `20261217-newsletter`, SQL `database/migrations/20261217_create_newsletter_pending.sql`). 관리 화면 `admin/contacts.php`에서 유형 '소식 받기'로 거른다. Test: `tests/integration/newsletter.test.php`(전용 _test DB).
- 아름다운재단 인큐베이팅을 소개하는 구역은 두지 않는다(첫 화면 함께하는 곳, 청쎈 소개 재정·지원, 하는 일 지원사업 탭은 12-17에 뺐고 `/work/incubating/{연도}`는 `/work`로 301). 남긴 표기: 바닥글 지원 로고, `/club`·프로그램 상세의 '지원으로 진행' 크레딧, 연구 페이지의 '지원' 항목. 협약·협력 기관 이름은 공개하지 않는다.
- 2026년에 한 일 소식 3건(기초연구 보고서·캠페인 6회·「보이지 않는…」 2026 강좌): 원고 `tools/seed-posts/*/post.md`(캠페인 사진 4장은 얼굴 없는 장면, 메타데이터 제거). 운영: 보고서·강좌는 `database/migrations/20261217_seed_history_posts.sql`(`php tools/seed-history-posts.php --sql`로 생성), 캠페인은 `tools/publish-cardnews.py`로 초안 → 관리 화면에서 공개·홈 노출. 로컬: `TEST_DB_NAME=… php tools/seed-history-posts.php --apply <저장소 경로>`. 본문의 `https://younglabor.kr/…` 주소는 `linkSiteAddresses()`가 링크로 바꾼다. Test: `tests/history-posts.test.php`, `tests/integration/history-posts.test.php`.
- 2026 프로그램·단위사업 공개 제목은 'AI 바이브코딩체험단'. 운영 DB는 `database/migrations/20261217_rename_vibecoding_club.sql`로 바꾼다(시드는 이미 반영).
- `/club` = AI 바이브코딩체험단(2027년 모집, 3~12월, 10명). 이름·일정은 `club.php`에 두고, 신청서 주소·접수 여부만 DB 프로그램(`vibecoding-club`)에서 읽는다.
- Test: `tests/site-2027.test.php`.
- 단체 등록 정보(단체명·영문명·대표·고유번호·주소·공식 도메인)는 `includes/SiteContent.php`의 `siteOrganization()` 한 곳. 바닥글(`.footer-org`, 모든 공개 페이지)과 청쎈 소개 `#organization`(`.org-facts`)이 함께 읽는다. 근거는 고유번호증(2026-01-14)과 국세청 영문 증명서 — 증명서에 없는 값은 넣지 않는다. younglabor.kr이 단체의 공식 웹사이트임을 한글·영문으로 밝혀 외부 비영리 프로그램 심사에서 단체와 도메인의 관계를 확인할 수 있게 한다. Test: `tests/organization-info.test.php`.

## Card News Publish API (draft only)

- `api/publish.php` — 카드뉴스(활동 소식)를 **항상 draft로** 만든다. 공개는 관리자 편집 화면에서 상태를 '공개'로 바꿔 저장. 서명·재전송 방지 규칙은 `includes/PublishApi.php`(HMAC-SHA256, `X-Publish-Timestamp`·`X-Publish-Nonce`·`X-Publish-Signature`, 5분 시차, nonce는 `publish_nonces` 표). `PUBLISH_SECRET`(32자 이상)이 서버 `.env`에 없으면 503으로 꺼진다. 작성자는 `PUBLISH_AUTHOR_ID`(선택) 또는 가장 작은 `admin_user.id`.
- 갤러리: `content_files.purpose='gallery'` + `sort_order`(1부터, 최대 10장). 유일 키 `uq_content_file_slot(post_id,purpose,sort_order)` — cover·attachment는 sort_order 0이라 글당 1장 그대로. 첫 카드는 목록 표지(cover)로도 복제된다. 상세 페이지는 갤러리가 있으면 표지 대신 `includes/CardGallery.php`(가로 스크롤 스냅 + `assets/js/card-gallery.js`)를 보여 준다. 초안 이미지 미리보기는 `admin/media.php`(로그인 필요, `no-store`).
- 이관: `migrateCardGallery()`(`includes/RenewalMigration.php`, 마커 `20261213-card-gallery`) — migrate 워크플로 `apply`가 `migrateRenewal()` 안에서 실행한다.
- 호출 예시: `python3 tools/publish-cardnews.py --cards <PNG 폴더> --post <게시글.md>` (비밀은 `PUBLISH_SECRET` 환경변수, 주소는 `PUBLISH_URL`). `tools/`는 배포 제외이고 웹에서 403, `/tools` 페이지는 `.htaccess`가 `tools.php`로 직접 연결한다.
- 로컬 주의: XAMPP 번들 PHP 8.2는 GD WebP가 없어 표지·카드 업로드가 실패한다. 로컬 시험은 Homebrew PHP 8.4로. Test: `tests/publish-api.test.php`, `tests/integration/publish-endpoint.test.php`.

## External APIs

| API | Client Class | Purpose |
|-----|-------------|---------|
| Gmail SMTP | `includes/Mailer.php` | Contact form email delivery |

## Important Notes

- `.env`, `.env.local`, `.env.production` contain all secrets and are in `.gitignore` — never commit them
- `.gitignore` also excludes `test-*.php` and `*-test.php` files
- PHP requires `curl` and `openssl` extensions enabled
- Admin panel uses session-based auth with brute-force protection and CSRF tokens

## Skill routing

When the user's request matches an available skill, ALWAYS invoke it using the Skill
tool as your FIRST action. Do NOT answer directly, do NOT use other tools first.
The skill has specialized workflows that produce better results than ad-hoc answers.

Key routing rules:
- Product ideas, "is this worth building", brainstorming → invoke office-hours
- Bugs, errors, "why is this broken", 500 errors → invoke investigate
- Ship, deploy, push, create PR → invoke ship
- QA, test the site, find bugs → invoke qa
- Code review, check my diff → invoke review
- Update docs after shipping → invoke document-release
- Weekly retro → invoke retro
- Design system, brand → invoke design-consultation
- Visual audit, design polish → invoke design-review
- Architecture review → invoke plan-eng-review
- Save progress, checkpoint, resume → invoke checkpoint
- Code quality, health check → invoke health
