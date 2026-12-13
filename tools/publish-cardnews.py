#!/usr/bin/env python3
"""카드뉴스를 younglabor.kr에 '초안'으로 보낸다 (api/publish.php). 공개는 관리자 화면에서 사람이 한다.

사용법
  PUBLISH_SECRET=... python3 tools/publish-cardnews.py --cards ./카드폴더 --post ./게시글.md
  (로컬 시험) PUBLISH_URL=http://localhost:8080/younglabor/api/publish.php PUBLISH_SECRET=... python3 tools/publish-cardnews.py ...
  --dry-run 이면 보내지 않고 읽은 내용만 보여 준다.

환경변수
  PUBLISH_SECRET  서버 .env의 PUBLISH_SECRET과 같은 값 (32자 이상). 파일이나 명령 인자에 적지 말 것
  PUBLISH_URL     기본값 https://younglabor.kr/api/publish.php

카드 폴더: PNG·JPEG·WebP를 파일 이름의 자연 순서(1, 2, …, 10)로 보낸다. 장당 5 MiB, 최대 10장,
요청 전체(카드 합계 + 글) 40 MiB 이하. 넘으면 보내기 전에 멈춘다.

게시글.md 형식 (앞머리 블록은 선택)
  ---
  title: 제목 (160자 이하)
  summary: 목록에 보일 요약 (500자 이하)
  date: 2026-12-13          # 선택, 기본은 서버의 오늘
  slug: card-news-example   # 선택, 영문 소문자·숫자·하이픈. 없으면 서버가 만든다
  alts:                     # 선택, 카드별 대체 텍스트 (없으면 '제목 카드뉴스 n/전체')
    - 1번 카드에 적힌 내용
    - 2번 카드에 적힌 내용
  ---
  본문 (평문, 빈 줄로 문단 구분)
앞머리가 없으면 첫 '# 제목' 줄을 제목, 그다음 첫 문단을 요약, 나머지를 본문으로 쓴다.
"""
import argparse
import hashlib
import hmac
import json
import os
import re
import secrets
import sys
import time
import urllib.error
import urllib.request
import uuid
from pathlib import Path

IMAGE_TYPES = {'.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp'}
MAX_CARDS = 10
MAX_CARD_BYTES = 5 * 1024 * 1024
MAX_REQUEST_BYTES = 40 * 1024 * 1024  # includes/PublishApi.php PUBLISH_MAX_REQUEST_BYTES와 같게


def unquote(value: str) -> str:
    """양끝이 같은 따옴표일 때만 한 쌍을 벗긴다 (값 안의 'quote'는 그대로)."""
    if len(value) >= 2 and value[0] == value[-1] and value[0] in ('"', "'"):
        return value[1:-1]
    return value


def natural_key(path: Path):
    return [int(part) if part.isdigit() else part.lower() for part in re.split(r'(\d+)', path.name)]


def parse_post(text: str) -> dict:
    text = text.replace('\r\n', '\n').lstrip('﻿')
    meta = {}
    alts = []
    if text.startswith('---\n'):
        end = text.find('\n---', 4)
        if end == -1:
            raise SystemExit('게시글.md: 앞머리 블록(---)이 닫히지 않았습니다.')
        head, body = text[4:end], text[end + 4:].lstrip('\n')
        key = None
        for line in head.split('\n'):
            if not line.strip() or line.lstrip().startswith('#'):
                continue
            item = re.match(r'^\s+-\s*(.*)$', line)
            if item and key == 'alts':
                alts.append(unquote(item.group(1).strip()))
                continue
            pair = re.match(r'^([A-Za-z_]+):\s*(.*)$', line)
            if not pair:
                raise SystemExit(f'게시글.md: 앞머리 줄을 읽지 못했습니다: {line}')
            key, value = pair.group(1), pair.group(2).strip()
            if key in ('date', 'slug'):  # 제목·요약의 '#해시태그'는 그대로 둔다
                value = re.sub(r'\s+#.*$', '', value)
            value = unquote(value.strip())
            if key != 'alts':
                meta[key] = value
    else:
        lines = text.split('\n')
        heading = next((i for i, line in enumerate(lines) if line.startswith('# ')), None)
        if heading is None:
            raise SystemExit('게시글.md: 앞머리(title·summary) 또는 첫 줄의 "# 제목"이 필요합니다.')
        meta['title'] = lines[heading][2:].strip()
        rest = '\n'.join(lines[heading + 1:]).strip()
        paragraphs = re.split(r'\n\s*\n', rest, maxsplit=1)
        meta['summary'] = paragraphs[0].strip()
        body = paragraphs[1] if len(paragraphs) > 1 else paragraphs[0]
    payload = {'title': meta.get('title', ''), 'summary': meta.get('summary', ''), 'body': body.strip()}
    if meta.get('date'):
        payload['content_date'] = meta['date']
    if meta.get('slug'):
        payload['slug'] = meta['slug']
    if alts:
        payload['alts'] = alts
    for field in ('title', 'summary', 'body'):
        if not payload[field]:
            raise SystemExit(f'게시글.md: {field}이(가) 비어 있습니다.')
    return payload


def collect_cards(folder: Path) -> list:
    if not folder.is_dir():
        raise SystemExit(f'카드 폴더가 없습니다: {folder}')
    cards = sorted((p for p in folder.iterdir() if p.is_file() and p.suffix.lower() in IMAGE_TYPES), key=natural_key)
    if not cards or len(cards) > MAX_CARDS:
        raise SystemExit(f'카드 이미지는 1~{MAX_CARDS}장이어야 합니다 (지금 {len(cards)}장).')
    for card in cards:
        if card.stat().st_size > MAX_CARD_BYTES:
            raise SystemExit(f'{card.name}: 5 MiB를 넘습니다.')
    return cards


def build_request(url: str, secret: str, meta_json: str, cards: list):
    timestamp = str(int(time.time()))
    nonce = secrets.token_hex(32)
    contents = [card.read_bytes() for card in cards]
    canonical = '\n'.join(['YL-PUBLISH-V1', timestamp, nonce, hashlib.sha256(meta_json.encode('utf-8')).hexdigest()]
                          + [hashlib.sha256(data).hexdigest() for data in contents])
    signature = 'sha256=' + hmac.new(secret.encode('utf-8'), canonical.encode('utf-8'), hashlib.sha256).hexdigest()

    boundary = '----yl' + uuid.uuid4().hex
    parts = [f'--{boundary}\r\nContent-Disposition: form-data; name="meta"\r\nContent-Type: application/json; charset=utf-8\r\n\r\n'.encode('utf-8')
             + meta_json.encode('utf-8') + b'\r\n']
    for index, (card, data) in enumerate(zip(cards, contents), start=1):
        filename = f'card-{index:02d}{card.suffix.lower()}'
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="cards[]"; filename="{filename}"\r\n'
                     f'Content-Type: {IMAGE_TYPES[card.suffix.lower()]}\r\n\r\n'.encode('utf-8') + data + b'\r\n')
    parts.append(f'--{boundary}--\r\n'.encode('utf-8'))
    body = b''.join(parts)
    if len(body) > MAX_REQUEST_BYTES:
        raise SystemExit(f'요청 전체가 {len(body) / 1048576:.1f} MiB로 40 MiB 한도를 넘습니다. 카드 용량을 줄여 주세요.')
    return urllib.request.Request(url, data=body, method='POST', headers={
        'Content-Type': f'multipart/form-data; boundary={boundary}',
        'X-Publish-Timestamp': timestamp,
        'X-Publish-Nonce': nonce,
        'X-Publish-Signature': signature,
        'User-Agent': 'younglabor-cardnews-publisher/1',
    })


def main() -> int:
    parser = argparse.ArgumentParser(description='카드뉴스를 younglabor.kr 활동 소식 초안으로 보낸다.')
    parser.add_argument('--cards', required=True, type=Path, help='카드 이미지 폴더 (PNG·JPEG·WebP)')
    parser.add_argument('--post', required=True, type=Path, help='게시글.md')
    parser.add_argument('--dry-run', action='store_true', help='보내지 않고 읽은 내용만 출력')
    args = parser.parse_args()

    payload = parse_post(args.post.read_text(encoding='utf-8'))
    cards = collect_cards(args.cards)
    if payload.get('alts') and len(payload['alts']) != len(cards):
        raise SystemExit(f'alts가 {len(payload["alts"])}개인데 카드는 {len(cards)}장입니다.')
    print(f'제목: {payload["title"]}\n요약: {payload["summary"]}\n카드 {len(cards)}장: ' + ', '.join(c.name for c in cards))
    if args.dry_run:
        return 0

    secret = os.environ.get('PUBLISH_SECRET', '')
    if len(secret) < 32:
        raise SystemExit('PUBLISH_SECRET 환경변수(32자 이상)가 필요합니다.')
    url = os.environ.get('PUBLISH_URL', 'https://younglabor.kr/api/publish.php')
    meta_json = json.dumps(payload, ensure_ascii=False, separators=(',', ':'))
    request = build_request(url, secret, meta_json, cards)
    try:
        with urllib.request.urlopen(request, timeout=120) as response:
            status, raw = response.status, response.read()
    except urllib.error.HTTPError as error:
        status, raw = error.code, error.read()
    except urllib.error.URLError as error:
        print(f'서버에 연결하지 못했습니다: {error.reason}', file=sys.stderr)
        return 2
    try:
        result = json.loads(raw.decode('utf-8'))
    except ValueError:
        print(f'HTTP {status}: 응답을 읽지 못했습니다.', file=sys.stderr)
        return 2
    print(f'HTTP {status}: {result.get("message", "")}')
    data = result.get('data') or {}
    if data.get('edit_url'):
        print(f'초안 #{data.get("id")} ({data.get("cards")}장) — 관리자 화면에서 확인 후 공개: {data["edit_url"]}')
    for field in data.get('fields', []):
        print(f'  - {field}', file=sys.stderr)
    return 0 if result.get('success') else 1


if __name__ == '__main__':
    sys.exit(main())
