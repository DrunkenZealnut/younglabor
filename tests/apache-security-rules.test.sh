#!/usr/bin/env bash
set -euo pipefail

repo_root="$(cd "$(dirname "$0")/.." && pwd -P)"
rules="$repo_root/.htaccess"

rg -q '^Options -Indexes$' "$rules"
rg -q '^[[:space:]]*RedirectMatch 403 \^/\(\?:backup\|dbeditor\)\(\?:/\|\$\)$' "$rules"
rg -q '^RewriteRule \(\^\|/\)\\\.\(\?!well-known' "$rules"
rg -q '^RewriteRule \^\(\?:backup\|dbeditor\)\(\?:/\|\$\) - \[F,L,NC\]$' "$rules"
rg -q '^RewriteRule \^\(\?:docs\|includes\|tests\|scripts\|database\)\(\?:/\|\$\) - \[F,L,NC\]$' "$rules"
# tools/(로컬 게시 스크립트)는 막고, /tools 페이지는 폴더가 있어도 tools.php로 연다
rg -q '^RewriteRule \^tools/\. - \[F,L,NC\]$' "$rules"
rg -q '^RewriteRule \^tools/\?\$ tools\.php \[L,QSA\]$' "$rules"
rg -q '^RewriteRule \\\.\(\?:bak\|backup\|sql\(\?:\\\.gz\)\?\|zip\|tar\|tgz\|gz\|7z\)\$ - \[F,L,NC\]$' "$rules"
