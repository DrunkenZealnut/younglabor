#!/usr/bin/env bash
# http → https 규칙을 실제 Apache로 확인한다. 임시 폴더·임시 설정·별도 포트만 쓰고 기존 XAMPP 설정은 건드리지 않는다.
# 저장소의 .htaccess와, 내용이 자기 경로인 빈 껍데기 파일만 서빙하므로 PHP·DB·.env가 필요 없다.
# 사용: bash tests/https-redirect.test.sh   (HTTPD_BIN·HTTPD_MODULES·HTTPS_REDIRECT_TEST_PORT로 바꿀 수 있음)
# XAMPP(2.4.56)와 2.4.60 이후는 ?가 든 치환을 다르게 다루므로 macOS 기본 Apache로도 돌린다:
#   HTTPD_BIN=/usr/sbin/httpd HTTPD_MODULES=/usr/libexec/apache2 HTTPS_REDIRECT_TEST_PORT=18974 bash tests/https-redirect.test.sh
set -euo pipefail

repo_root="$(cd "$(dirname "$0")/.." && pwd -P)"
httpd="${HTTPD_BIN:-/Applications/XAMPP/xamppfiles/bin/httpd}"
modules="${HTTPD_MODULES:-/Applications/XAMPP/xamppfiles/modules}"
port="${HTTPS_REDIRECT_TEST_PORT:-18973}"
[ -x "$httpd" ] || { echo "Apache가 없습니다: $httpd (HTTPD_BIN으로 지정)" >&2; exit 1; }

work="$(mktemp -d "${TMPDIR:-/tmp}/https-redirect.XXXXXX")"
work="$(cd "$work" && pwd -P)"
server_pid=''
cleanup() {
    if [ -n "$server_pid" ]; then kill "$server_pid" 2>/dev/null || true; wait "$server_pid" 2>/dev/null || true; fi
    rm -rf "$work"
}
trap cleanup EXIT

root="$work/root"
mkdir -p "$root"
while IFS= read -r path; do
    mkdir -p "$root/$(dirname "$path")"
    printf '%s' "$path" > "$root/$path"
done < <(git -C "$repo_root" -c core.quotepath=off ls-files -- '*.php' '*.css' '*.md' '*.sql' 'tools/*' 'scripts/*')
mkdir -p "$root/.well-known/acme-challenge" "$root/자료"
printf 'token' > "$root/.well-known/acme-challenge/token"
printf 'korean' > "$root/자료/안내 문서.txt"
printf 'error' > "$root/error.html"
cp "$repo_root/.htaccess" "$root/.htaccess"
cp "$repo_root/admin/.htaccess" "$root/admin/.htaccess"

{
    echo "ServerRoot \"$work\""
    echo "ServerName localhost"
    echo "Listen 127.0.0.1:$port"
    echo "PidFile \"$work/httpd.pid\""
    echo "ErrorLog \"$work/error.log\""
    echo "Mutex file:$work"
    for name in mpm_prefork unixd authz_core dir mime alias rewrite headers expires filter deflate; do
        [ ! -f "$modules/mod_$name.so" ] || echo "LoadModule ${name}_module \"$modules/mod_$name.so\""
    done
    echo "TypesConfig /dev/null"
    echo "AddType text/css .css"
    echo "DocumentRoot \"$root\""
    echo "DirectoryIndex index.php"
    echo "ErrorDocument 403 /error.html"
    echo "ErrorDocument 404 /error.html"
    echo "<Directory \"$root\">"
    echo "    AllowOverride All"
    echo "    Require all granted"
    echo "</Directory>"
} > "$work/httpd.conf"

# Apache는 종료할 때 자기 프로세스 그룹 전체에 신호를 보내므로 별도 그룹(set -m)으로 띄운다
set -m
"$httpd" -f "$work/httpd.conf" -DFOREGROUND 2> "$work/stderr.log" &
server_pid=$!
set +m
for _ in $(seq 1 50); do
    if ! kill -0 "$server_pid" 2>/dev/null; then cat "$work/stderr.log" "$work/error.log" >&2; exit 1; fi
    curl -s -o /dev/null "http://127.0.0.1:$port/" && break
    sleep 0.1
done

visitor_http='CF-Visitor: {"scheme":"http"}'
visitor_https='CF-Visitor: {"scheme":"https"}'
failures=0
checks=0

# request <호스트> <주소> [curl 옵션...] → "상태 Location"
request() {
    local host="$1" target="$2"
    shift 2
    curl -s -g --path-as-is -o /dev/null -D "$work/headers" -H "Host: $host" "$@" "http://127.0.0.1:$port$target"
    awk 'NR==1 {status=$2} tolower($1)=="location:" {sub(/\r$/, ""); location=substr($0, 11)} END {print status " " location}' "$work/headers"
}
expect() {
    local label="$1" expected="$2" actual="$3"
    checks=$((checks + 1))
    if [ "$expected" != "$actual" ]; then
        failures=$((failures + 1))
        printf 'FAIL %s\n  기대: %s\n  실제: %s\n' "$label" "$expected" "$actual" >&2
    fi
}

# 1. http 방문자: 같은 호스트·경로·쿼리의 https로 301. 경로·쿼리는 글자 그대로 유지(이중 인코딩 없음)
targets=(
    '/' '/map' '/map/' '/about' '/tools' '/work/content' '/nope'
    '/map?q=%EC%84%9C%EC%9A%B8%20%26&sort=near&next=https%3A%2F%2Fexample.com%2F%3Fa%3D1'
    '/%EC%9E%90%EB%A3%8C/%EC%95%88%EB%82%B4%20%EB%AC%B8%EC%84%9C.txt?a=1&a=2+3'
    '/board/a%2520b?x=%2520' '//example.com/%2e%2e' '/x?u=//example.com?b=1'
    '/a%3Fb' '/a%3Fb?c=%3F' '/assets/css/style.css?v=1'
    '/admin' '/admin/' '/admin/login?next=%2Fadmin%2F' '/admin/login.php' '/admin/api/stats-data.php?d=7'
)
for host in younglabor.kr www.younglabor.kr; do
    for target in "${targets[@]}"; do
        expect "http $host$target" "301 https://$host$target" "$(request "$host" "$target" -H "$visitor_http")"
        # Cloudflare가 301을 저장하면 https 방문자가 반복에 빠질 수 있다
        expect "no-store $host$target" 'no-store' "$(awk 'tolower($1)=="cache-control:" {sub(/\r$/, ""); print substr($0, 16)}' "$work/headers")"
    done
done
expect 'HEAD' '301 https://younglabor.kr/map' "$(request younglabor.kr /map -I -H "$visitor_http")"
expect 'Host 포트 80' '301 https://younglabor.kr/map' "$(request younglabor.kr:80 /map -H "$visitor_http")"

# 2. 따라간 뒤(원본에는 계속 http로 접속, CF-Visitor만 https) 반복 없음
for target in "${targets[@]}"; do
    followed="$(request younglabor.kr "$target" -H "$visitor_https")"
    expect "https 방문자 $target" "$(request younglabor.kr "$target")" "$followed"
    case "$followed" in 3*) expect "반복 없음 $target" '넘기지 않음' "$followed" ;; esac
done
expect 'https 방문자 /map' '200 ' "$(request younglabor.kr /map -H "$visitor_https")"
expect 'https 방문자 /admin/login' '200 ' "$(request younglabor.kr /admin/login -H "$visitor_https")"

# 3. 넘기지 않는 요청
expect '헤더 없음' '200 ' "$(request younglabor.kr /map)"
expect '헤더 없음 admin' '200 ' "$(request younglabor.kr /admin/login)"
expect '원본 직접 접속 X-Forwarded-Proto' '200 ' "$(request younglabor.kr /map -H 'X-Forwarded-Proto: http')"
for value in '{"scheme":"https"}, {"scheme":"http"}' '{"scheme":"httpx"}' 'http' ''; do
    expect "알 수 없는 CF-Visitor [$value]" '200 ' "$(request younglabor.kr /map -H "CF-Visitor: $value" )"
done
for method in POST PUT DELETE OPTIONS; do
    for target in /map /admin/login; do
        expect "$method $target" "$(request younglabor.kr "$target" -X "$method")" "$(request younglabor.kr "$target" -X "$method" -H "$visitor_http")"
    done
done
expect 'POST는 넘기지 않음' '200 ' "$(request younglabor.kr /map -X POST -d a=1 -H "$visitor_http")"
expect '.well-known' '200 ' "$(request younglabor.kr /.well-known/acme-challenge/token -H "$visitor_http")"
expect '.well-known 없는 파일' '404 ' "$(request younglabor.kr /.well-known/acme-challenge/none -H "$visitor_http")"
for host in localhost example.com younglabor.kr.example.com evilyounglabor.kr youngXlabor.kr preview.younglabor.kr younglabor.kr:8080 'younglabor.kr@example.com'; do
    for target in /map /admin/login; do
        actual="$(request "$host" "$target" -H "$visitor_http")"
        case "$actual" in 3*) expect "다른 호스트 $host$target" '넘기지 않음' "$actual" ;; *) checks=$((checks + 1)) ;; esac
    done
done

# 4. 기존 차단은 http 방문자에게도 그대로 403
for target in /.env /.git/config /config.php /docs/x /includes/Database.php /tests/x /scripts/x /database/x \
    /tools/publish-cardnews.py /backup/x /dbeditor /CLAUDE.md /x.sql /x.zip /admin/config.php /admin/auth.php /admin/helpers.php; do
    for header in 'X-None: 1' "$visitor_http" "$visitor_https"; do
        expect "403 $target ($header)" '403 ' "$(request younglabor.kr "$target" -H "$header")"
    done
done

if [ "$failures" -gt 0 ]; then echo "https 리디렉션: ${checks}건 중 ${failures}건 실패" >&2; exit 1; fi
echo "https 리디렉션: ${checks}건 통과"
