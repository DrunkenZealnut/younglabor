#!/usr/bin/env python3
"""Export the reviewed public fields from the research SQLite snapshot."""

import argparse
from collections import Counter, defaultdict
import csv
from datetime import date
import json
import os
from pathlib import Path
import re
import sqlite3
import sys
import tempfile
from unicodedata import normalize
from urllib.parse import unquote, urlsplit


ROOT = Path(__file__).resolve().parent.parent
DATA = ROOT / "includes/labor-map"
REGIONS = {region["name"]: key for key, region in json.loads((DATA / "regions.json").read_text()).items()}
PHONE = re.compile(r"(?:1\d{3}|1\d{3}-\d{4}|0(?:2|[3-6]\d|70)-\d{3,4}-\d{4})")
PRIVATE = re.compile(r"(?<!\d)01[016789][\s.-]*\d{3,4}[\s.-]*\d{4}(?!\d)|[\w.+-]+@[\w.-]+\.[a-z]{2,}", re.I)
PRIVATE_ADDRESS = re.compile(r"비공개|자택|개인\s*주소")
PUBLIC_OVERRIDES = {
    "name", "regions", "district", "category", "channel", "visit", "address", "phone",
    "audience", "topics", "topicText", "hours", "cost", "reservation", "infoUrl",
    "visitUrl", "sources", "checked",
}
TOPICS = {
    "wages": ("임금", "최저임금", "퇴직금"),
    "injury": ("산재", "산업재해", "직업건강", "노동안전"),
    "dismissal": ("해고",),
    "harassment": ("괴롭힘",),
    "youth": ("아르바이트", "청소년", "청년"),
    "equality": ("성희롱", "성차별"),
    "migrant": ("이주노동", "외국인"),
}
LICENSES = {
    "odbl": "ODbL 1.0 · © OpenStreetMap contributors",
    "odbl 1.0": "ODbL 1.0 · © OpenStreetMap contributors",
    "odbl 1.0 · © openstreetmap contributors": "ODbL 1.0 · © OpenStreetMap contributors",
    "odbl 1.0 (© openstreetmap contributors, https://www.openstreetmap.org/copyright)":
        "ODbL 1.0 · © OpenStreetMap contributors",
    "cc by 4.0": "CC BY 4.0",
    "cc0": "CC0",
    "cc0 1.0": "CC0 1.0",
    "public domain": "Public Domain",
    "공공누리 제1유형": "공공누리 제1유형",
    "이용허락범위 제한 없음 (소상공인시장진흥공단 상가(상권)정보, 2026-09-30)":
        "이용허락범위 제한 없음 (소상공인시장진흥공단 상가(상권)정보, 2026-09-30)",
    "이용허락범위 제한 없음 (공공데이터포털)": "이용허락범위 제한 없음 (공공데이터포털)",
    "이용허락범위 제한 없음 (국가철도공단 철도역 정보, 2026-11-25)":
        "이용허락범위 제한 없음 (국가철도공단 철도역 정보, 2026-11-25)",
    "이용허락범위 제한 없음 (서울특별시 금천구 지식산업센터 정보, 2026-03-03)":
        "이용허락범위 제한 없음 (서울특별시 금천구 지식산업센터 정보, 2026-03-03)",
    "이용허락범위 제한 없음 (전국무료와이파이표준데이터)": "이용허락범위 제한 없음 (전국무료와이파이표준데이터)",
    "cdla-permissive-2.0 (overture maps foundation, meta places 공개 데이터, https://docs.overturemaps.org/attribution/, https://cdla.dev/permissive-2-0/)":
        "CDLA-Permissive-2.0 · Overture Maps Foundation, Meta Places",
    "apache-2.0 및 cdla-permissive-2.0 (overture maps foundation, copyright 2024 foursquare labs, inc., https://docs.overturemaps.org/attribution/, https://www.apache.org/licenses/license-2.0, https://cdla.dev/permissive-2-0/)":
        "Apache-2.0 및 CDLA-Permissive-2.0 · Overture Maps Foundation, Copyright 2024 Foursquare Labs, Inc.",
}


def clean(value):
    return " ".join((value or "").split())


def url(value):
    value = clean(value)
    if not value or PRIVATE.search(unquote(value)):
        return ""
    parts = urlsplit(value)
    if parts.scheme == "https" and parts.hostname and parts.hostname.count(".") and not parts.username and not parts.password:
        return value
    return ""


def phone(*values):
    for value in values:
        if PRIVATE.search(value or ""):
            continue
        for candidate in re.split(r"\s*/\s*", clean(value)):
            if PHONE.fullmatch(candidate) and (len(candidate) > 4 or candidate == "1350"):
                return candidate
    return ""


def date_only(value):
    return date.fromisoformat(clean(value)[:10]).isoformat()


def public_record(row, sources):
    official = url(row["application_url"]) or url(row["official_web"]) or sources[0]
    address = clean(row["visit_address"]) if row["status"] == "방문 확인" and row["in_person"] == "가능" else ""
    if PRIVATE_ADDRESS.search(address):
        address = ""
    name = " · ".join(filter(None, [clean(row["name"]), clean(row["branch"])]))
    scope = clean(row["district"])
    topic_text = clean(row["topics"])
    practice_report = topic_text.startswith("현장실습 부당대우·안전 문제 신고")
    report = (row["category"] == "공공기관" and "진정" in topic_text) or practice_report
    entry = {
        "public": True, "id": row["id"], "name": name,
        "regions": [REGIONS[row["region"]]], "district": scope,
        "category": clean(row["category"]), "channel": "report" if report else "consult",
        "visit": "confirmed" if address else "check",
        "address": address, "phone": phone(row["counsel_phone"], row["main_phone"]),
        "audience": clean(row["audience"]), "topicText": topic_text, "hours": clean(row["hours"]),
        "cost": clean(row["cost"]), "reservation": clean(row["reservation"]),
        "infoUrl": official, "sources": sources, "checked": date_only(row["checked_at"]),
    }
    for value in entry.values():
        if isinstance(value, str) and PRIVATE.search(value):
            return None
    entry["topics"] = [
        tag for tag, keywords in TOPICS.items()
        if (practice_report and tag in ("injury", "youth"))
        or any(word in f"{name} {topic_text} {entry['audience']}" for word in keywords)
    ]
    return entry


def place_key(value):
    return re.sub(r"[\W_]", "", value).casefold()


def address_key(value):
    return re.sub(r"[\s,]", "", normalize("NFKC", value or ""))


def apply_locations(catalog, sqlite_points, locations, stats):
    csv_counts = Counter(row["organization_id"] for row in locations)
    stats["coordinates_without_csv"] = len(sqlite_points.keys() - csv_counts.keys())
    stats["coordinates_duplicate_csv_ids"] = sum(count > 1 for count in csv_counts.values())
    for row in locations:
        organization_id = row["organization_id"]
        if csv_counts[organization_id] != 1:
            continue
        entry = catalog.get(organization_id)
        if not entry or entry["visit"] != "confirmed" or len(entry["regions"]) != 1:
            stats["coordinates_without_matching_visit"] += 1
            continue
        recorded = sqlite_points.get(organization_id)
        if not recorded:
            stats["coordinates_without_sqlite"] += 1
            continue
        address = address_key(row["address"])
        if not address or address != address_key(entry["address"]) or address != address_key(recorded["visit_address"]):
            stats["coordinates_address_mismatch"] += 1
            continue
        try:
            lat, lon = float(row["latitude"]), float(row["longitude"])
            recorded_lat, recorded_lon = float(recorded["latitude"]), float(recorded["longitude"])
            checked = date_only(row["verified_on"])
        except (ValueError, TypeError):
            stats["coordinates_invalid"] += 1
            continue
        if not (33 <= lat <= 39 and 124.4 <= lon <= 132):
            stats["coordinates_invalid"] += 1
            continue
        if (lat, lon) != (recorded_lat, recorded_lon):
            stats["coordinates_conflict"] += 1
            continue
        source = url(row["source_url"])
        if not source or not clean(row["match_basis"]):
            stats["coordinates_missing_provenance"] += 1
            continue
        if source != url(recorded["coordinate_source_url"]):
            stats["coordinates_source_mismatch"] += 1
            continue
        stats["coordinates_matching_sqlite"] += 1
        license_name = LICENSES.get(clean(row["license"]).casefold())
        if license_name and license_name.startswith("이용허락범위 제한 없음") and urlsplit(source).hostname != "www.data.go.kr":
            license_name = None
        if license_name and license_name.startswith("ODbL") and urlsplit(source).hostname != "www.openstreetmap.org":
            license_name = None
        if license_name and "Overture Maps Foundation" in license_name and urlsplit(source).hostname != "stac.overturemaps.org":
            license_name = None
        if not license_name:
            stats["coordinates_license_unverified"] += 1
            continue
        entry["point"] = {"lat": lat, "lon": lon, "source": source, "license": license_name, "checked": checked}


def export(db, extra, locations):
    stats = Counter()
    evidence = defaultdict(list)
    catalog = {}
    with sqlite3.connect(f"{db.resolve().as_uri()}?mode=ro", uri=True) as connection:
        connection.row_factory = sqlite3.Row
        sqlite_points = {
            row["id"]: row for row in connection.execute("""
                SELECT id, visit_address, latitude, longitude, coordinate_source_url FROM verified_points
            """)
        }
        for row in connection.execute("SELECT organization_id, url FROM evidence ORDER BY organization_id, ordinal"):
            organization_id = row["organization_id"]
            recorded = sqlite_points.get(organization_id)
            link = url(row["url"])
            # Coordinate sources are displayed with their reuse terms, outside the counseling sources.
            if link and (not recorded or link != url(recorded["coordinate_source_url"])):
                evidence[organization_id].append(link)
        # office_address, notes, evidence descriptions and contact names are never queried.
        rows = connection.execute("""
            SELECT id, name, branch, category, region, district, status, in_person,
                   visit_address, main_phone, counsel_phone, audience, topics, hours,
                   cost, reservation, official_web, application_url, checked_at
              FROM organizations
             WHERE status IN ('방문 확인', '상담·연락 확인')
             ORDER BY id
        """)
        for row in rows:
            stats["reviewed_input"] += 1
            sources = list(dict.fromkeys(evidence[row["id"]]))
            entry = public_record(row, sources) if sources and row["region"] in REGIONS else None
            if not entry or not (entry["phone"] or entry["infoUrl"]):
                stats["withheld"] += 1
                continue
            catalog[entry["id"]] = entry
        stats["excluded_status"] = connection.execute(
            "SELECT COUNT(*) FROM organizations WHERE status NOT IN ('방문 확인', '상담·연락 확인')"
        ).fetchone()[0]
        for entry in extra:
            if entry["id"] not in catalog:
                raise ValueError(f"보완 공개 항목의 조사 ID를 찾을 수 없습니다: {entry['id']}")
            overrides = {key: value for key, value in entry.items() if key in PUBLIC_OVERRIDES}
            if any(PRIVATE.search(value) for value in overrides.values() if isinstance(value, str)):
                raise ValueError(f"보완 공개 항목에 비공개 정보가 포함됐습니다: {entry['id']}")
            catalog[entry["id"]].update(overrides)
        # Prefer confirmed sites when a source describes the same branch more than once.
        deduplicated = {}
        for entry in sorted(catalog.values(), key=lambda row: row["visit"] != "confirmed"):
            key = (place_key(entry["name"]), tuple(entry["regions"]), place_key(entry.get("district", "")))
            if key in deduplicated:
                stats["duplicates"] += 1
            else:
                deduplicated[key] = entry
        catalog = {entry["id"]: entry for entry in deduplicated.values()}
    stats["sqlite_points"] = len(sqlite_points)
    apply_locations(catalog, sqlite_points, locations, stats)
    entries = sorted(catalog.values(), key=lambda row: (
        not bool(row["topics"]), not bool(row.get("point")), row["visit"] != "confirmed", row["name"]
    ))
    stats["published"] = len(entries)
    stats["visit_confirmed"] = sum(entry["visit"] == "confirmed" for entry in entries)
    stats["report_channels"] = sum(entry["channel"] == "report" for entry in entries)
    stats["verified_points"] = sum(bool(entry.get("point")) for entry in entries)
    missing = sorted(set(REGIONS.values()) - {region for entry in entries for region in entry["regions"]})
    if missing:
        raise ValueError(f"시·도 누락: {', '.join(missing)}")
    return entries, stats


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("sqlite", type=Path)
    parser.add_argument("--locations", type=Path, help="defaults to adjacent verified_locations.csv if present")
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    location_path = args.locations or args.sqlite.with_name("verified_locations.csv")
    if args.output.resolve() in (args.sqlite.resolve(), location_path.resolve()):
        parser.error("출력 경로는 조사 SQLite 및 좌표 CSV와 달라야 합니다")
    extra = json.loads((DATA / "reviewed-overrides.json").read_text(encoding="utf-8"))
    locations = []
    if args.locations or location_path.is_file():
        with location_path.open(encoding="utf-8-sig", newline="") as source:
            locations = list(csv.DictReader(source))
    entries, stats = export(args.sqlite, extra, locations)
    with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=args.output.parent, delete=False) as output:
        json.dump(entries, output, ensure_ascii=False, indent=2)
        output.write("\n")
        os.fchmod(output.fileno(), 0o644)
    os.replace(output.name, args.output)
    print(json.dumps(dict(stats), ensure_ascii=False, sort_keys=True), file=sys.stderr)


if __name__ == "__main__":
    main()
