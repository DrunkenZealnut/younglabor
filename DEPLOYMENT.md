# 배포 가이드 (Webhook 자동 배포)

## 개요

`main` 브랜치에 커밋이 들어가면(PR 병합 포함) GitHub Actions가 카페24 서버의 webhook(`api/deploy.php`)을 호출하고, 서버가 GitHub에서 `main` 최신 코드를 내려받아 파일을 덮어씁니다.

```
PR 병합 → main push → GitHub Actions(Deploy to Cafe24) → 서명된 webhook 호출 → 카페24 서버 자동 배포
```

- 코드 배포는 **DB를 건드리지 않습니다.** 운영 DB 이관은 별도 수동 워크플로(아래 [운영 DB 이관](#운영-db-이관))로 실행합니다.
- 저장소가 공개되어 있어 Actions 로그도 공개됩니다. 서버 응답 본문에는 경로·DB 정보 같은 상세 오류를 싣지 않고, 상세 내용은 서버의 `deploy.log`에만 남깁니다.

## 배포 흐름

### 1단계: GitHub Actions 트리거 (`.github/workflows/deploy.yml`)
- `main` 브랜치에 push 발생
- `{"ref":"refs/heads/main",...}` 페이로드를 `DEPLOY_SECRET`으로 HMAC-SHA256 서명
- `X-GitHub-Event: push`, `X-Hub-Signature-256` 헤더와 함께 `https://younglabor.kr/api/deploy.php`에 POST (최대 120초)
- 응답이 2xx가 아니면 워크플로 실패

### 2단계: 서버 수신 (`api/deploy.php`)
1. POST만 허용, HMAC 서명 검증 (서버 `.env`에 `DEPLOY_SECRET`이 없으면 거부)
2. `deploy.log`에 배타적 잠금(`flock`) — 다른 배포나 DB 이관이 실행 중이면 409로 거부. 단 `deploy.log`를 열 수 없거나 서버가 `flock`을 지원하지 않으면 **잠금 없이 진행**하므로, 이때는 동시 실행이 409로 막힌다는 보장이 없습니다 ([동시 실행 잠금](#동시-실행-잠금) 참고)
3. `push` 이벤트이고 `ref`가 `refs/heads/main`인지 확인 (아니면 무시하고 200)
4. GitHub API에서 `main` ZIP(zipball) 다운로드 후 해제
5. 제외 목록을 뺀 모든 파일을 서버에 덮어쓰기
6. (옵트인) git에서 삭제된 파일을 서버에서도 정리 — 아래 [삭제 동기화](#삭제-동기화-옵트인)
7. `deploy.log`에 결과 기록, JSON 응답 반환 (복사·삭제 오류가 하나라도 있으면 500)

### 배포 제외 경로
`api/deploy.php`의 `$CONFIG['exclude']`가 기준입니다. 이 경로는 복사하지도, 삭제하지도 않습니다.

| 파일/디렉토리 | 사유 |
|---|---|
| `.env*` | API 키, 비밀번호 등 민감정보 (서버에서 직접 관리) |
| `.git`, `.github`, `.gitignore` | 버전 관리·CI 메타데이터 |
| `CLAUDE.md`, `.claude` | 개발 도구 설정 |
| `deploy.log` | 서버 배포 로그 겸 잠금 파일 |
| `tests`, `scripts` | 로컬 테스트·CLI 스크립트 (운영 서버에는 PHP CLI가 없음) |

`database/migrations`는 DB 이관 요청이 읽기 때문에 **배포됩니다.** 웹 직접 접근은 `.htaccess`가 막습니다 (`docs`, `includes`, `tests`, `scripts`, `database` 경로와 `.md`·`.sql`·`.log` 파일, 점(.)으로 시작하는 경로는 403).

### 공개 내려받기 PDF
`.gitignore`가 `*.pdf`를 무시하고 `assets/files/*.pdf`만 예외로 둡니다. 배포는 GitHub ZIP을 복사하므로, 내려받기용 PDF는 `assets/files/`에 두고 커밋해야 운영에 올라갑니다. 링크는 `assetUrl()`로 만듭니다.

### 삭제 동기화 (옵트인)
서버 `.env`에 `DEPLOY_PRUNE_REMOVED=true`를 두면 git에서 삭제된 파일을 운영에서도 지웁니다. 기본값은 `false`입니다. 켜기 전에 `api/deploy.php`의 prune 블록을 검토하세요. 켜도 다음은 항상 보존합니다.

- 위 제외 목록
- 이번 배포본의 `.gitignore`에 매치되는 경로 (예: 사용자 업로드 `data/file/notices/*`)
- 운영 데이터 경로: `backup`, `dbeditor`, `data/file`, `uploads`, `wp-content/uploads`

## 사용 방법

### 일반 배포
작업 브랜치에서 PR을 열고 `main`에 병합하면 자동으로 배포됩니다.

### 배포 상태 확인
```bash
# 배포 워크플로 최근 실행 목록
gh run list --workflow deploy.yml --limit 5

# 특정 실행 상세 로그 / 실패 로그
gh run view <run-id> --log
gh run view <run-id> --log-failed
```

### 수동 재배포
```bash
gh run rerun <run-id>
```

## 운영 DB 이관

운영 서버에는 PHP CLI가 없어 `scripts/migrate-renewal.php`를 직접 실행할 수 없습니다. 대신 수동 워크플로 **Migrate Cafe24 DB**(`.github/workflows/migrate.yml`)가 같은 webhook에 `X-GitHub-Event: migrate` 요청을 보냅니다.

| mode | 동작 |
|---|---|
| `status` | 읽기 전용. 이관 대상 테이블·컬럼 존재 여부, 적용된 이관 이름, 일부 행 수를 확인 |
| `apply` | `migrateRenewal()` + `seedRenewal()` 실행. 재실행해도 기존 글·문의·관리자 편집값은 보존 (slug 기준이라 관리자가 지운 초기 콘텐츠는 다시 생김) |

```bash
# 상태 확인 (먼저 실행)
gh workflow run migrate.yml -f mode=status

# 적용 — 반드시 카페24 DB를 먼저 백업
gh workflow run migrate.yml -f mode=apply
```

- `main` ref에서만 실행됩니다.
- 요청에 `requested_at`(Unix 시각)이 들어가고, 서버 시각과 300초 넘게 차이 나면 재사용 요청으로 보고 거부합니다.
- 배포와 이관은 서버의 같은 `flock` 잠금을 쓰므로 동시에 오면 나중 요청이 409를 받습니다(잠금이 동작할 때만 — 아래 [동시 실행 잠금](#동시-실행-잠금)). 워크플로는 이관 전용 concurrency 그룹(`cafe24-db-migration`)을 써서 대기 중인 배포를 취소하지 않습니다.
- 응답에 `Ignored event: migrate`가 오면 서버의 `deploy.php`가 옛 버전입니다. Deploy to Cafe24를 다시 실행한 뒤 이관을 재시도하세요.

### 동시 실행 잠금
서버는 `deploy.log`를 잠금 파일로 씁니다. 파일을 열 수 없거나(권한·디스크 문제) 파일 시스템이 `flock`을 지원하지 않으면 요청을 거부하지 않고 **잠금 없이** 처리합니다. 이 경우 배포와 이관이 겹쳐도 409가 나지 않으므로:

- 사이트 루트에 `deploy.log`가 만들어지고 웹 서버 사용자가 쓸 수 있는지 확인합니다. 로그가 쌓이지 않으면 파일을 열 수 없는 상태라 잠금도 동작하지 않습니다. 로그가 쌓여도 호스팅 파일 시스템이 `flock`을 지원하지 않을 수 있습니다.
- 잠금이 동작한다고 확인하기 전까지는 순서를 직접 지킵니다: 직전 Deploy to Cafe24 실행이 서버의 정상 응답(2xx)을 받고 끝난 것을 `gh run list --workflow deploy.yml`로 확인한 뒤 이관을 실행하고, 이관 중에는 `main`에 병합하지 않습니다.
- 워크플로가 타임아웃(120초)이나 연결 오류로 응답을 받지 못하고 끝났다면, 서버 작업은 `ignore_user_abort(true)` 때문에 **계속 실행 중일 수 있습니다.** 그 뒤에 다른 실행이 2xx로 끝났더라도 앞선 작업이 끝났다는 보장은 없습니다.
- 이때 `deploy.log`에는 요청 식별자가 없어, 결과 줄이 어느 요청의 것인지 알 수 없습니다. 참고용으로 **진행 중인 요청이 하나도 없던 시점**(그때까지의 모든 시작 줄에 결과 줄이 있던 시점)부터 로그 끝까지 시작 줄과 결과 줄의 수를 맞춰 볼 수 있습니다.
  - 배포: `Deploy started` 줄 수 = `Migration`이 들어가지 않은 `SUCCESS:`·`FAILED:` 줄 수
  - 이관: `Migration started` 줄 수 = `SUCCESS: Migration`·`FAILED: Migration (` 줄 수
  - 이 대조는 로그가 빠짐없이 기록됐다는 전제에서만 의미가 있습니다. 로그 쓰기가 실패하면 시작·결과 줄이 함께 빠져도 수가 맞아 보일 수 있습니다.
- 다음 중 하나라도 해당하면 **이관과 다음 배포를 보류**하고, 카페24에서 남아 있는 PHP 프로세스가 없는지 확인한 뒤 진행합니다: 수가 맞지 않음, 진행 중인 요청이 없던 시점을 특정할 수 없음, 그 뒤로 로그가 빠짐없이 기록됐는지 확인할 수 없음 (PHP 시간 초과 등으로 결과 줄 없이 끝난 요청도 여기에 걸립니다).

## 설정

### GitHub Secrets (필수)
| Secret | 설명 |
|---|---|
| `DEPLOY_SECRET` | webhook 서명용 비밀키 (배포·이관 공용) |

### 서버 환경변수 (서버 `.env`, 배포되지 않음)
```
DEPLOY_SECRET=<GitHub Secret과 같은 값>
# 선택: git에서 삭제된 파일을 운영에서도 정리 (기본 false)
DEPLOY_PRUNE_REMOVED=false
```

- GitHub Secrets의 `DEPLOY_SECRET`과 서버 `.env`의 `DEPLOY_SECRET`이 같아야 합니다.
- 서버 `.env`는 배포로 바뀌지 않습니다. 테마 색(`THEME_*`) 등 서버 설정은 서버에서 직접 수정합니다.

## 트러블슈팅

| 증상 | 원인 | 해결 |
|---|---|---|
| HTTP 403 `Invalid signature` | 서명 불일치 | `DEPLOY_SECRET` 값이 GitHub과 서버에서 같은지 확인 |
| HTTP 403 `Deploy secret not configured` | 서버 `.env`에 `DEPLOY_SECRET` 없음 | 서버 `.env`에 추가 |
| HTTP 403 `Stale migration request` | 이관 요청 시각이 서버 시각과 300초 넘게 차이 | 워크플로 재실행. 계속되면 `deploy.log`의 clock skew 값으로 서버 시계 확인 |
| HTTP 405 | POST가 아닌 요청 | webhook URL·메서드 확인 |
| HTTP 409 | 다른 배포나 이관이 실행 중 | 끝난 뒤 재실행 |
| HTTP 400 `Unknown migration mode` | 이관 mode가 `status`/`apply`가 아님 | 워크플로 입력 확인 |
| HTTP 500 | 다운로드·압축 해제·복사·삭제·이관 실패 | 서버 `deploy.log` 확인 |
| `Ignored event: migrate` | 서버 `deploy.php`가 옛 버전 | Deploy to Cafe24 재실행 후 이관 재시도 |

### 로그 확인
```bash
# GitHub Actions 실패 로그
gh run view <run-id> --log-failed
```

서버 배포 로그는 사이트 루트의 `deploy.log`에 쌓입니다 (서버에만 존재, 웹 접근은 `.htaccess`가 차단). 카페24 SSH나 FTP로 확인하세요.

## 관련 파일

| 파일 | 역할 |
|---|---|
| `.github/workflows/deploy.yml` | 배포 워크플로 (main push) |
| `.github/workflows/migrate.yml` | 운영 DB 이관 워크플로 (수동 실행) |
| `api/deploy.php` | 서버 측 webhook 엔드포인트 (배포·이관) |
| `includes/DeploySafety.php` | 제외 경로·운영 데이터 보호 판정 |
| `includes/DeployMigration.php` | 이관 상태 확인·적용, 요청 신선도 검사 |
| `includes/RenewalMigration.php`, `includes/RenewalSeed.php` | 스키마 이관과 초기 콘텐츠 |
| `database/migrations/` | 이관이 읽는 SQL |
| `deploy.log` | 배포 이력 로그 겸 잠금 파일 (서버에만 존재) |
