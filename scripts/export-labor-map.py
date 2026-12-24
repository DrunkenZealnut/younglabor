#!/usr/bin/env python3
"""Export the reviewed public fields from the research SQLite snapshot."""

import argparse
from collections import Counter, defaultdict
import csv
from datetime import date
import hashlib
import json
import os
from pathlib import Path
import re
import sqlite3
import sys
import tempfile
from unicodedata import normalize
from urllib.parse import parse_qs, unquote, urlsplit


ROOT = Path(__file__).resolve().parent.parent
DATA = ROOT / "includes/labor-map"
LOGO_DIR = ROOT / "assets/images/labor-map/logos"
LOGO_FILE = re.compile(r"[a-z0-9-]{2,64}\.(?:webp|png|svg)")
LOGO_FIELDS = {"id", "logo"}
REGION_DATA = json.loads((DATA / "regions.json").read_text())
REGIONS = {region["name"]: key for key, region in REGION_DATA.items()}
REGION_NAMES = {**REGIONS, **{region["label"]: key for key, region in REGION_DATA.items()},
                **{region["label"] + "시": key for key, region in REGION_DATA.items() if region["name"].endswith("시")},
                "강원도": "42", "전라북도": "45", "제주도": "49"}
PHONE = re.compile(r"(?:132|1\d{3}|1\d{3}-\d{4}|0(?:2|[3-6]\d|70|50\d)-\d{3,4}-\d{4})")
PRIVATE = re.compile(r"(?<!\d)01[016789][\s.-]*\d{3,4}[\s.-]*\d{4}(?!\d)|[\w.+-]+@[\w.-]+\.[a-z]{2,}", re.I)
PRIVATE_ADDRESS = re.compile(r"비공개|자택|개인\s*주소")
CONTROL = re.compile(r"[\x00-\x1f\x7f]")
OFFICE_FIELDS = {"id", "name", "office_address", "status", "source_url", "place_id", "precision", "reason"}
OFFICE_ADDRESS_FIELDS = {"id", "name", "office_address", "source_url", "visit_status", "visit_address", "note"}
OFFICE_COORDINATE_FIELDS = {"id", "office_address", "latitude", "longitude", "coordinate_source_url",
                            "coordinate_license", "precision"}
HANBINET_REVIEW_FIELDS = {"row", "id", "name", "office_address", "region", "source_url", "status",
                          "reason", "visit_status", "public_phone"}
HANBINET_COORDINATE_FIELDS = (OFFICE_COORDINATE_FIELDS - {"id"}) | {"row", "name", "status", "reason"}
HANBINET_LAST_ROW = {2024: 71, 2026: 128}
HANBINET_2026_IDS = {"HB-240306-44": "HB-260000-17"}
DANGJIN_SUCCESSOR = ("YL-AFBE6693B01358", "당진시 노동권익센터",
                     "https://www.dangjin.go.kr/welfare/sub04_01.do")
DANGJIN_PREVIOUS_NAME = "당진시비정규직지원센터"
EUMSEONG_OFFICE = ("YL-A1558B5A508C52", "음성노동인권센터", "충북 음성군 금왕읍 무극로292번길 22, 1층",
                   "https://xn--9m1by6x7ve.kr/article/3507")
# 주소 근거는 단체소개 페이지이고, 안내 링크는 공식 홈페이지 첫 화면이다.
HANBINET_INFO_URLS = {"HB-260000-64": "https://younglabor.kr/"}
YONGSAN_CONTACT = ("YL-730E4743CEAE5C", "02-2199-7226", "02-2199-7220")
YONGSAN_LABOR_CONSULT_PHONE = "02-2199-7227"
ULSAN_EXPIRED_OFFICE_ID = "YL-905CCBB0722454"
# 기관 성격. includes/LaborMap.php의 laborMapOrgTypes()와 같은 값을 쓴다.
ORG_TYPES = {"government", "union", "center", "health", "target", "civic"}
ORG_TYPE_FIELDS = {"id", "org_type"}
OFFICE_PRECISIONS = {"building", "complex"}
OFFICE_VISITS = {"방문상담 가능": "consult", "사전 신청 대면상담": "appointment", "직접 방문 신고 가능": "report"}
# The Overture point was almost 2 km from the documented building.
GANGNEUNG_OFFICE_ID = "YL-C26209A3BE1D5C"
GANGNEUNG_REJECTED_POINT = (37.752316, 128.876386)
PLACE_ID = re.compile(r"[A-Za-z0-9_-]{5,300}")
HANBINET_PLACE_ID = re.compile(
    r"Google\s+Geocoding\s+v4\s+주소\s+검증\s+통과\([^)]*place_id=([A-Za-z0-9_-]{5,300})[^)]*precision=(building|complex)[^)]*\)"
)
PUBLIC_OVERRIDES = {
    "name", "regions", "pinRegion", "district", "category", "orgType", "logo", "channel", "visit",
    "address", "phone", "audience", "topics", "topicText", "hours", "cost", "reservation", "infoUrl",
    "visitUrl", "sources", "checked",
}
TOPICS = {
    "wages": ("임금", "최저임금", "퇴직금"),
    "injury": ("산재", "산업재해", "직업건강", "노동안전"),
    "dismissal": ("해고",),
    "harassment": ("괴롭힘",),
    "youth": ("아르바이트", "청소년", "청년"),
    "equality": ("성희롱", "성차별"),
    "migrant": ("이주노동", "이주민", "외국인"),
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
    "이용허락범위 제한 없음": "이용허락범위 제한 없음",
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
    "cdla-permissive-2.0 (overture maps foundation, meta places, https://docs.overturemaps.org/attribution/, https://cdla.dev/permissive-2-0/)":
        "CDLA-Permissive-2.0 · Overture Maps Foundation, Meta Places",
    "apache-2.0 및 cdla-permissive-2.0 (overture maps foundation, copyright 2024 foursquare labs, inc., https://docs.overturemaps.org/attribution/, https://www.apache.org/licenses/license-2.0, https://cdla.dev/permissive-2-0/)":
        "Apache-2.0 및 CDLA-Permissive-2.0 · Overture Maps Foundation, Copyright 2024 Foursquare Labs, Inc.",
    "apache-2.0 (foursquare, https://opensource.foursquare.com/places-notice-txt/), cdla-permissive-2.0 (overture maps foundation, https://docs.overturemaps.org/attribution/)":
        "Apache-2.0 및 CDLA-Permissive-2.0 · Overture Maps Foundation, © 2026 Foursquare Labs, Inc.",
    "odbl 1.0 (overture maps foundation buildings, https://docs.overturemaps.org/attribution/#buildings), cc by 4.0 (qian shi et al., https://doi.org/10.5281/zenodo.8174931, https://creativecommons.org/licenses/by/4.0/)":
        "Overture Maps Foundation Buildings · ODbL 1.0 · Qian Shi et al. · CC BY 4.0",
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
            if PHONE.fullmatch(candidate) and (len(candidate) > 4 or candidate in ("132", "1331", "1350")):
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


def address_hash(value):
    return hashlib.sha256(value.encode("utf-8")).hexdigest()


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
        # Office addresses and private notes are outside the counseling catalog.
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


def export_offices(db, catalog, reviews, stats, *, coordinates=(), addresses=None):
    eligible = {row["id"]: row["regions"] for row in catalog if row["visit"] == "check"}
    with sqlite3.connect(f"{db.resolve().as_uri()}?mode=ro", uri=True) as connection:
        connection.row_factory = sqlite3.Row
        offices = {row["id"]: dict(row) for row in connection.execute("""
            SELECT id, name, branch, region, office_address
              FROM organizations
             WHERE status = '상담·연락 확인'
        """) if bool(clean(row["office_address"])) == (addresses is None)}
    stats["office_scope"] = len(offices)
    supplemental = {}
    if addresses is not None:
        counts = Counter(clean(row["id"]) for row in addresses)
        stats["office_duplicate_addresses"] = sum(count > 1 for count in counts.values())
        for row in addresses:
            organization_id = clean(row["id"])
            if counts[organization_id] == 1 and organization_id in offices:
                supplemental[organization_id] = row
            elif organization_id not in offices:
                stats["office_addresses_out_of_scope"] += 1
        reviewed_ids = {clean(row["id"]) for row in reviews}
        reviews = [*reviews, *({**row, "status": "verified", "place_id": "", "precision": ""}
                               for organization_id, row in supplemental.items() if organization_id not in reviewed_ids)]
    counts = Counter(clean(row["id"]) for row in reviews)
    stats["office_duplicate_ids"] = sum(count > 1 for count in counts.values())
    coordinate_counts = Counter(clean(row["id"]) for row in coordinates)
    stats["office_duplicate_coordinates"] = sum(count > 1 for count in coordinate_counts.values())
    coordinate_rows = {clean(row["id"]): row for row in coordinates if coordinate_counts[clean(row["id"])] == 1}
    published = {}
    for review in reviews:
        organization_id = clean(review["id"])
        if counts[organization_id] != 1:
            continue
        # 남구 복지회관의 2026-10-06 사용허가 만료 이후 입주와 내방 근거가 미확인이다.
        if organization_id == ULSAN_EXPIRED_OFFICE_ID:
            stats["office_expired_occupancy"] += 1
            continue
        record = offices.get(organization_id)
        if not record or organization_id not in eligible:
            stats["office_out_of_scope"] += 1
            continue
        region = REGIONS.get(record["region"])
        if region is None or (eligible[organization_id] and region not in eligible[organization_id]):
            stats["office_region_mismatch"] += 1
            continue
        status = clean(review["status"])
        if status in ("pending", "excluded"):
            stats[f"office_{status}"] += 1
        # Gangneung's official address is confirmed. Its public coordinates remain pending.
        if status == "excluded" or (status == "pending" and addresses is None and organization_id != GANGNEUNG_OFFICE_ID):
            continue
        baseline = record if addresses is None else supplemental.get(organization_id, {})
        address = normalize("NFC", clean(baseline.get("office_address")))
        names = [clean(record["name"]), " · ".join(filter(None, [clean(record["name"]), clean(record["branch"])]))]
        names = {normalize("NFC", name) for name in names}
        source = url(review["source_url"])
        address_source = url(baseline.get("source_url")) if addresses is not None else source
        if (status not in ("verified", "pending") or not address or normalize("NFC", clean(review["office_address"])) != address
                or normalize("NFC", clean(review["name"])) not in names
                or (addresses is not None and normalize("NFC", clean(baseline.get("name"))) not in names)
                or len(address) > 240 or PRIVATE.search(address) or PRIVATE_ADDRESS.search(address) or not source or not address_source):
            stats["office_invalid_review"] += 1
            continue
        office_source = address_source if ended_visit_source(source) else source
        office = {"region": region, "address": address, "source": office_source}
        if addresses is not None:
            visit = OFFICE_VISITS.get(clean(baseline.get("visit_status")))
            if visit and normalize("NFC", clean(baseline.get("visit_address"))) == address:
                if ended_visit_source(address_source):
                    stats["office_expired_visit_sources"] += 1
                else:
                    office.update(visit=visit, visitSource=address_source)
                    stats[f"office_visit_{visit}"] += 1
        place_id, accuracy = clean(review["place_id"]), clean(review["precision"])
        if status == "verified" and PLACE_ID.fullmatch(place_id) and accuracy in OFFICE_PRECISIONS:
            office.update(placeId=place_id, addressHash=address_hash(address), accuracy=accuracy)
            stats["office_place_ids"] += 1
        elif place_id or (accuracy and accuracy not in OFFICE_PRECISIONS):
            stats["office_invalid_place"] += 1
        if status == "verified" and organization_id in coordinate_rows:
            point = office_coordinate(coordinate_rows[organization_id], address, accuracy)
            if point:
                office["point"] = point
                stats["office_public_coordinates"] += 1
            else:
                stats["office_invalid_coordinates"] += 1
        published[organization_id] = office
    stats["office_published"] = len(published)
    stats["office_coordinates_without_verified_address"] = len(coordinate_rows.keys() - published.keys())
    return dict(sorted(published.items()))


def ended_visit_source(value):
    parts = urlsplit(value)
    query = parse_qs(parts.query)
    # Seosan's last session was on December 10, and Ulsan's reservations closed on November 13.
    seosan = (parts.hostname in {"www.seosan.go.kr", "seosan.go.kr"}
              and parts.path == "/www/selectBbsNttView.do"
              and "341621" in query.get("nttNo", ()))
    ulsan = (parts.hostname in {"www.bukgu.ulsan.kr", "bukgu.ulsan.kr"}
             and parts.path == "/lay1/bbs/S1T62C83/A/1/view.do"
             and "315249" in query.get("article_seq", ()))
    return seosan or ulsan


def office_coordinate(row, address, accuracy):
    precision = clean(row["precision"])
    if (precision not in OFFICE_PRECISIONS or (accuracy and precision != accuracy)
            or normalize("NFC", clean(row["office_address"])) != address):
        return None
    source = url(row["coordinate_source_url"])
    host = urlsplit(source).hostname
    license_key = clean(row["coordinate_license"]).casefold().replace("/attribution/#places", "/attribution/")
    license_name = LICENSES.get(license_key, "")
    if (not license_name
            or not ((host == "www.data.go.kr" and (license_name.startswith("이용허락범위 제한 없음") or license_name == "공공누리 제1유형"))
                    or (host == "stac.overturemaps.org" and "Overture Maps Foundation" in license_name)
                    or (host == "www.openstreetmap.org" and license_name.startswith("ODbL")))):
        return None
    try:
        lat, lon = float(row["latitude"]), float(row["longitude"])
    except (ValueError, TypeError):
        return None
    if not (33 <= lat <= 39 and 124.4 <= lon <= 132):
        return None
    if clean(row["id"]) == GANGNEUNG_OFFICE_ID and (round(lat, 6), round(lon, 6)) == GANGNEUNG_REJECTED_POINT:
        return None
    return {"lat": lat, "lon": lon, "source": source, "license": license_name, "accuracy": precision}


def hanbinet_snapshot(db):
    with sqlite3.connect(f"{db.resolve().as_uri()}?mode=ro", uri=True) as connection:
        connection.row_factory = sqlite3.Row
        return {row["id"]: row for row in connection.execute(
            "SELECT id, name, branch, office_address, visit_address FROM organizations"
        )}


def hanbinet_identity(name, address):
    return place_key(normalize("NFKC", name)), address_key(address)


def hanbinet_region(value):
    value = clean(value)
    return value if value in REGION_DATA else REGION_NAMES.get(value)


def hanbinet_place(row, address):
    if clean(row["status"]) != "pending" or clean(row["latitude"]) or clean(row["longitude"]):
        return None
    if normalize("NFC", clean(row["office_address"])) != address:
        return None
    accuracy = clean(row["precision"])
    if accuracy not in OFFICE_PRECISIONS:
        return None
    match = HANBINET_PLACE_ID.search(clean(row["reason"]))
    if not match or match.group(2) != accuracy or not PLACE_ID.fullmatch(match.group(1)):
        return None
    return {"placeId": match.group(1), "addressHash": address_hash(address), "accuracy": accuracy}


def apply_hanbinet(catalog, offices, snapshot, reviews, coordinates, checked, stats, *, year=2026):
    by_id = {entry["id"]: entry for entry in catalog}
    identities = {hanbinet_identity(entry["name"], address)
                  for entry in catalog for address in (entry["address"], offices.get(entry["id"], {}).get("address")) if address}
    for record in snapshot.values():
        name = " · ".join(filter(None, [clean(record["name"]), clean(record["branch"])]))
        identities.update(hanbinet_identity(name, address)
                          for address in (record["office_address"], record["visit_address"]) if address)
    review_counts = Counter(clean(row["row"]) for row in reviews)
    candidates = [row for row in reviews if clean(row["status"]) in {"new", "update", "existing"}]
    id_counts = Counter(clean(row["id"]) for row in candidates if clean(row["id"]))
    new_identities = Counter(hanbinet_identity(row["name"], row["office_address"])
                             for row in candidates if clean(row["status"]) == "new")
    coordinate_counts = Counter(clean(row["row"]) for row in coordinates)
    points = {clean(row["row"]): row for row in coordinates if coordinate_counts[clean(row["row"])] == 1}
    stats["hanbinet_review_rows"] = len(reviews)
    stats["hanbinet_coordinate_rows"] = len(coordinates)
    for row in reviews:
        number, status = clean(row["row"]), clean(row["status"])
        if (not re.fullmatch(r"[1-9][0-9]{0,2}", number) or not 2 <= int(number) <= HANBINET_LAST_ROW[year]
                or review_counts[number] != 1):
            stats["hanbinet_invalid_review_row"] += 1
            continue
        if status not in {"new", "update", "existing"}:
            stats["hanbinet_hold" if status == "hold" else "hanbinet_invalid_status"] += 1
            continue
        organization_id, name = clean(row["id"]), normalize("NFC", clean(row["name"]))
        entry = by_id.get(organization_id)
        prior = offices.get(organization_id)
        coordinate = points.get(number)
        source = url(row["source_url"])
        if status == "existing" and (not entry or entry["visit"] != "check" or prior
                                     or not coordinate or clean(coordinate["status"]) != "verified"):
            if (entry and prior and (organization_id, entry.get("phone"), phone(row["public_phone"])) == YONGSAN_CONTACT
                    and source == "https://www.seoullabor.or.kr/portal/cnts/selectContents.do?cntnts_id=A1000053"):
                entry.update(phoneLabel="심리상담", representativePhone=YONGSAN_CONTACT[2],
                             laborConsultPhone=YONGSAN_LABOR_CONSULT_PHONE)
            stats["hanbinet_existing"] += 1
            continue
        address = normalize("NFC", clean(row["office_address"]))
        region = hanbinet_region(row["region"])
        if (not name or not address or len(address) > 240
                or any(PRIVATE.search(value) or PRIVATE_ADDRESS.search(value) or CONTROL.search(value)
                       for value in (name, address)) or not source or ended_visit_source(source)
                or not region or REGION_NAMES.get(address.split()[0]) != region):
            stats["hanbinet_invalid_evidence"] += 1
            continue
        if id_counts[organization_id] > 1:
            stats["hanbinet_duplicate_id"] += 1
            continue
        identity = hanbinet_identity(name, address)
        office = {"region": region, "address": address, "source": source}
        successor = status == "update" and (organization_id, name, source) == DANGJIN_SUCCESSOR
        # 이전 완료 근거를 확인한 음성 사무실은 조사 후보의 ID를 이어받는다.
        candidate_office = (status == "update" and not entry and organization_id in snapshot
                            and (organization_id, name, address, source) == EUMSEONG_OFFICE)
        if status == "new":
            if not organization_id:
                batch = "260000" if year == 2026 else "240306"
                organization_id = f"HB-{batch}-{number}"
            if (not re.fullmatch(r"[A-Za-z0-9-]{2,64}", organization_id) or organization_id in by_id
                    or organization_id in snapshot or identity in identities or new_identities[identity] > 1):
                stats["hanbinet_duplicate_or_invalid_new"] += 1
                continue
        elif not candidate_office:
            # 당진시가 공지한 통합 센터는 이전 창구의 ID를 이어받는다.
            catalog_name = re.sub(r"\s*\(직영\)$", "", name) if status == "existing" else name
            if (not entry or entry["visit"] != "check" or (not successor and place_key(entry["name"]) != place_key(catalog_name))
                    or (entry["regions"] and region not in entry["regions"]) or (prior and "visit" in prior)):
                stats["hanbinet_protected_update"] += 1
                continue
            if prior and address_key(prior["address"]) != identity[1]:
                stats["hanbinet_conflicting_address"] += 1
                continue
            if prior:
                office = prior.copy()
        if not candidate_office and "point" not in office and coordinate and clean(coordinate["status"]) == "verified":
            point = None
            coordinate_identity = hanbinet_identity(coordinate["name"], coordinate["office_address"])
            previous_identity = hanbinet_identity(DANGJIN_PREVIOUS_NAME, address) if successor else None
            if coordinate_identity in (identity, previous_identity):
                point = office_coordinate({**coordinate, "id": organization_id, "office_address": office["address"]},
                                          office["address"], office.get("accuracy"))
            if point:
                office["point"] = point
                stats["hanbinet_public_coordinates"] += 1
            else:
                stats["hanbinet_invalid_coordinate"] += 1
        elif "point" not in office and "placeId" not in office and coordinate and clean(coordinate["status"]) == "pending":
            coordinate_identity = hanbinet_identity(coordinate["name"], coordinate["office_address"])
            previous_identity = hanbinet_identity(DANGJIN_PREVIOUS_NAME, address) if successor else None
            if coordinate_identity in (identity, previous_identity):
                place = hanbinet_place(coordinate, office["address"])
                if place:
                    office.update(place)
                    stats["hanbinet_place_ids"] += 1
        if status == "existing" and "point" not in office:
            continue
        if status == "new" or candidate_office:
            entry = {"public": True, "id": organization_id, "name": name, "regions": [region], "category": "노동인권단체",
                     "channel": "office", "visit": "check", "address": "",
                     "phone": "" if candidate_office else phone(row["public_phone"])}
            if not candidate_office:
                entry["infoUrl"] = HANBINET_INFO_URLS.get(organization_id, source)
            entry.update(sources=[source], checked=checked, topics=[])
            if candidate_office:
                entry["sources"].append("https://xn--9m1by6x7ve.kr/article/3486")
            by_id[organization_id] = entry
            catalog.append(entry)
            identities.add(identity)
        else:
            if successor:
                entry.update(name=name, phone=phone(row["public_phone"]), infoUrl=source, sources=[source], checked=checked)
            elif offices.get(organization_id) == office:
                stats["hanbinet_current_office_preserved"] += 1
                continue
            elif (status == "existing" and (organization_id, entry.get("phone"), phone(row["public_phone"])) == YONGSAN_CONTACT
                  and source == "https://www.seoullabor.or.kr/portal/cnts/selectContents.do?cntnts_id=A1000053"):
                entry.update(phoneLabel="심리상담", representativePhone=YONGSAN_CONTACT[2],
                             laborConsultPhone=YONGSAN_LABOR_CONSULT_PHONE)
        offices[organization_id] = office
        stats[f"hanbinet_published_{status}"] += 1


def hanbinet_2024_only(reviews_2024, reviews_2026):
    current_ids = {clean(row["id"]) for row in reviews_2026 if clean(row["id"])}
    current_names = {(place_key(normalize("NFKC", row["name"])), hanbinet_region(row["region"])) for row in reviews_2026}
    return [row for row in reviews_2024
            if clean(row["id"]) not in current_ids and HANBINET_2026_IDS.get(clean(row["id"])) not in current_ids
            and (place_key(normalize("NFKC", row["name"])), hanbinet_region(row["region"])) not in current_names]


def curated_point(point):
    if not isinstance(point, dict):
        return None
    source = url(point.get("source"))
    host = urlsplit(source).hostname
    raw_license = clean(point.get("license")).casefold()
    license_name = LICENSES.get(raw_license) or next(
        (value for value in LICENSES.values() if value.casefold() == raw_license), ""
    )
    if (not license_name
            or not ((host == "www.data.go.kr" and (license_name.startswith("이용허락범위 제한 없음") or license_name == "공공누리 제1유형"))
                    or (host == "stac.overturemaps.org" and "Overture Maps Foundation" in license_name)
                    or (host == "www.openstreetmap.org" and license_name.startswith("ODbL")))):
        return None
    try:
        lat, lon = float(point["lat"]), float(point["lon"])
        checked = date_only(point["checked"])
    except (KeyError, ValueError, TypeError):
        return None
    if not (33 <= lat <= 39 and 124.4 <= lon <= 132):
        return None
    return {"lat": lat, "lon": lon, "source": source, "license": license_name, "checked": checked}


def apply_curated_additions(entries, offices, additions, stats):
    """저장소에 버전 관리되는 검수 추가 기관(curated-additions.json)을 검증해 반영한다."""
    by_id = {entry["id"]: entry for entry in entries}
    for raw in additions:
        organization_id = clean(raw.get("id"))
        if not re.fullmatch(r"[A-Za-z0-9-]{2,64}", organization_id) or organization_id in by_id:
            raise ValueError(f"추가 기관 ID가 올바르지 않거나 중복됐습니다: {organization_id}")
        regions = list(dict.fromkeys(clean(code) for code in raw.get("regions", []) if clean(code)))
        if any(code not in REGION_DATA for code in regions):
            raise ValueError(f"추가 기관 시·도 코드가 올바르지 않습니다: {organization_id}")
        pin_region = clean(raw.get("pinRegion"))
        if pin_region and pin_region not in regions:
            raise ValueError(f"추가 기관 핀 소재 시·도가 관할 시·도에 포함되지 않습니다: {organization_id}")
        effective_pin_region = pin_region or (regions[0] if len(regions) == 1 else "")
        org_type = clean(raw.get("orgType"))
        if org_type not in ORG_TYPES:
            raise ValueError(f"추가 기관 성격이 올바르지 않습니다: {organization_id}")
        channel = clean(raw.get("channel"))
        visit = clean(raw.get("visit"))
        address = normalize("NFC", clean(raw.get("address")))
        if (channel not in ("consult", "report", "office") or visit not in ("confirmed", "check")
                or (visit == "confirmed") != bool(address)):
            raise ValueError(f"추가 기관 채널 또는 방문 형식이 올바르지 않습니다: {organization_id}")
        raw_phone = clean(raw.get("phone"))
        validated_phone = phone(raw_phone) if raw_phone else ""
        if raw_phone and not validated_phone:
            raise ValueError(f"추가 기관 전화번호 형식이 올바르지 않습니다: {organization_id} ({raw_phone})")
        sources = list(dict.fromkeys(link for link in (url(src) for src in raw.get("sources", [])) if link))
        if not sources:
            raise ValueError(f"추가 기관에 유효한 HTTPS 출처가 필요합니다: {organization_id}")
        info_url = clean(raw.get("infoUrl"))
        if info_url and not url(info_url):
            raise ValueError(f"추가 기관 안내 URL이 유효한 HTTPS가 아닙니다: {organization_id}")
        visit_url = clean(raw.get("visitUrl"))
        if visit_url and not url(visit_url):
            raise ValueError(f"추가 기관 방문 안내 URL이 유효한 HTTPS가 아닙니다: {organization_id}")
        topics = [tag for tag in raw.get("topics", []) if tag in TOPICS]
        entry = {
            "public": True,
            "id": organization_id,
            "name": normalize("NFC", clean(raw.get("name"))),
            "regions": regions,
        }
        if pin_region:
            entry["pinRegion"] = pin_region
        entry.update({
            "district": clean(raw.get("district")),
            "category": clean(raw.get("category")),
            "orgType": org_type,
        })
        if clean(raw.get("logo")):
            entry["logo"] = clean(raw.get("logo"))
        entry.update({
            "channel": channel,
            "visit": visit,
            "address": address,
            "phone": validated_phone,
            "audience": clean(raw.get("audience")),
            "topicText": clean(raw.get("topicText")),
            "hours": clean(raw.get("hours")),
            "cost": clean(raw.get("cost")),
            "reservation": clean(raw.get("reservation")),
            "infoUrl": info_url,
            "sources": sources,
            "checked": date_only(raw.get("checked")),
            "topics": topics,
        })
        if visit_url:
            entry["visitUrl"] = visit_url
        if any(PRIVATE.search(val) or PRIVATE_ADDRESS.search(val) or CONTROL.search(val)
               for val in entry.values() if isinstance(val, str)):
            raise ValueError(f"추가 기관에 비공개 정보 또는 제어 문자가 포함됐습니다: {organization_id}")
        if raw.get("point") is not None:
            point = curated_point(raw["point"])
            if not point or visit != "confirmed" or not effective_pin_region:
                raise ValueError(f"추가 기관 공개 좌표가 라이선스 또는 위치 요건을 충족하지 않습니다: {organization_id}")
            entry["point"] = point
            stats["curated_points"] += 1
        office_raw = raw.get("office")
        if office_raw is not None and offices is not None:
            if organization_id in offices or visit != "check" or entry.get("point"):
                raise ValueError(f"추가 기관 사무실 자료가 충돌합니다: {organization_id}")
            o_region = clean(office_raw.get("region"))
            o_address = normalize("NFC", clean(office_raw.get("address")))
            o_source = url(office_raw.get("source"))
            if (o_region not in REGION_DATA or (regions and o_region not in regions)
                    or not o_address or len(o_address) > 240 or not o_source
                    or PRIVATE.search(o_address) or PRIVATE_ADDRESS.search(o_address) or CONTROL.search(o_address)):
                raise ValueError(f"추가 기관 사무실 주소 또는 출처가 올바르지 않습니다: {organization_id}")
            office = {"region": o_region, "address": o_address, "source": o_source}
            o_visit = clean(office_raw.get("visit"))
            o_visit_source = url(office_raw.get("visitSource"))
            if o_visit:
                if o_visit not in ("consult", "appointment", "report") or not o_visit_source:
                    raise ValueError(f"추가 기관 사무실 방문 근거가 올바르지 않습니다: {organization_id}")
                office["visit"] = o_visit
                office["visitSource"] = o_visit_source
            if office_raw.get("point") is not None:
                o_point = curated_point(office_raw["point"])
                o_accuracy = clean(office_raw["point"].get("accuracy"))
                if not o_point or o_accuracy not in OFFICE_PRECISIONS:
                    raise ValueError(f"추가 기관 사무실 공개 좌표가 라이선스 또는 정밀도 요건을 충족하지 않습니다: {organization_id}")
                office["point"] = {
                    "lat": o_point["lat"], "lon": o_point["lon"],
                    "source": o_point["source"], "license": o_point["license"], "accuracy": o_accuracy,
                }
                stats["curated_office_points"] += 1
            offices[organization_id] = office
            stats["curated_offices"] += 1
        entries.append(entry)
        by_id[organization_id] = entry
        stats["curated_additions"] += 1


def apply_org_types(entries, published, reviewed=()):
    """이름으로 추측하지 않고, 공개 중인 분류와 검수 CSV의 분류만 ID로 붙인다."""
    org_types = {entry["id"]: entry.get("orgType") for entry in published if entry.get("orgType")}
    org_types.update((entry["id"], entry["orgType"]) for entry in entries if entry.get("orgType"))
    counts = Counter(clean(row["id"]) for row in reviewed)
    if any(count > 1 for count in counts.values()):
        raise ValueError("기관 성격 CSV에 같은 ID가 두 번 있습니다")
    org_types.update((clean(row["id"]), clean(row["org_type"])) for row in reviewed)
    missing = [f"{entry['id']} {entry['name']}" for entry in entries if org_types.get(entry["id"]) not in ORG_TYPES]
    if missing:
        raise ValueError("기관 성격이 없거나 허용값이 아닙니다. --org-types CSV에 추가하세요: " + ", ".join(missing))
    for index, entry in enumerate(entries):
        fields = [(key, value) for key, value in entry.items() if key != "orgType"]
        position = [key for key, _ in fields].index("category") + 1
        fields.insert(position, ("orgType", org_types[entry["id"]]))
        entries[index] = dict(fields)


def apply_logos(entries, published, reviewed=(), logo_dir=LOGO_DIR):
    """공개 중인 로고 매핑과 검수 CSV(id,logo)를 ID로 붙이고 실제 파일 존재를 확인한다."""
    logos = {entry["id"]: clean(entry.get("logo", "")) for entry in published if entry.get("logo")}
    for entry in entries:
        if entry.get("logo"):
            logos[entry["id"]] = clean(entry["logo"])
    counts = Counter(clean(row["id"]) for row in reviewed)
    if any(count > 1 for count in counts.values()):
        raise ValueError("기관 로고 CSV에 같은 ID가 두 번 있습니다")
    for row in reviewed:
        organization_id = clean(row["id"])
        logo = clean(row["logo"])
        if logo:
            logos[organization_id] = logo
        else:
            logos.pop(organization_id, None)
    invalid = []
    for entry in entries:
        logo = logos.get(entry["id"], "")
        if logo and (not LOGO_FILE.fullmatch(logo) or not (logo_dir / logo).is_file()):
            invalid.append(f"{entry['id']} ({logo})")
    if invalid:
        raise ValueError("기관 로고 파일이 없거나 형식이 올바르지 않습니다: " + ", ".join(invalid))
    for index, entry in enumerate(entries):
        fields = [(key, value) for key, value in entry.items() if key != "logo"]
        logo = logos.get(entry["id"], "")
        if logo:
            position = [key for key, _ in fields].index("orgType") + 1
            fields.insert(position, ("logo", logo))
        entries[index] = dict(fields)


def read_office_csv(path, fields):
    with path.open(encoding="utf-8-sig", newline="") as source:
        reader = csv.DictReader(source)
        if len(reader.fieldnames or []) != len(fields) or set(reader.fieldnames) != fields:
            raise ValueError(f"사무실 검토 CSV 열이 올바르지 않습니다: {path.name}")
        rows = list(reader)
        if any(None in row or None in row.values() for row in rows):
            raise ValueError(f"사무실 검토 CSV 행의 열 개수가 올바르지 않습니다: {path.name}")
        return rows


def write_json(path, value):
    with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=path.parent, delete=False) as output:
        json.dump(value, output, ensure_ascii=False, indent=2)
        output.write("\n")
        os.fchmod(output.fileno(), 0o644)
    os.replace(output.name, path)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("sqlite", type=Path)
    parser.add_argument("--locations", type=Path, help="defaults to adjacent verified_locations.csv if present")
    parser.add_argument("--output", required=True, type=Path)
    parser.add_argument("--org-types", type=Path, help="reviewed organization types (id,org_type) for new or reclassified entries")
    parser.add_argument("--logos", type=Path, help="reviewed organization logos (id,logo) stored under assets/images/labor-map/logos/")
    parser.add_argument("--additions", type=Path, help="curated additional organizations JSON (defaults to includes/labor-map/curated-additions.json if present)")
    parser.add_argument("--office-review", type=Path, help="explicitly opt in to the reviewed office CSV")
    parser.add_argument("--office-coordinates", type=Path, help="licensed coordinates for offices already in the snapshot")
    parser.add_argument("--office-addresses", type=Path, help="verified addresses for offices with no address in the snapshot")
    parser.add_argument("--additional-office-review", type=Path, help="optional review of the supplemental addresses")
    parser.add_argument("--additional-office-coordinates", type=Path, help="licensed coordinates for the supplemental addresses")
    parser.add_argument("--hanbinet-review", type=Path, help="verified 2026 Hanbinet office addresses")
    parser.add_argument("--hanbinet-coordinates", type=Path, help="licensed coordinates keyed by 2026 Hanbinet sheet row")
    parser.add_argument("--hanbinet-checked", type=date.fromisoformat, help="date of the Hanbinet public evidence review")
    parser.add_argument("--hanbinet-2024-review", type=Path, help="2024 review with current public evidence, filtered against 2026")
    parser.add_argument("--hanbinet-2024-coordinates", type=Path, help="licensed coordinates keyed by 2024 Hanbinet sheet row")
    parser.add_argument("--office-output", type=Path, help="write a separate office JSON file")
    args = parser.parse_args()
    location_path = args.locations or args.sqlite.with_name("verified_locations.csv")
    if bool(args.office_review or args.office_addresses or args.hanbinet_review) != bool(args.office_output):
        parser.error("사무실 입력 CSV와 --office-output을 함께 사용해야 합니다")
    if (args.office_coordinates and not args.office_review
            or (args.additional_office_review or args.additional_office_coordinates) and not args.office_addresses):
        parser.error("좌표나 보완 검토 CSV와 해당 주소 자료를 함께 사용해야 합니다")
    inputs = (args.office_review, args.office_coordinates, args.office_addresses,
              args.additional_office_review, args.additional_office_coordinates)
    if len([value for value in (args.hanbinet_review, args.hanbinet_coordinates, args.hanbinet_checked) if value]) not in (0, 3):
        parser.error("한비넷 검토 CSV, 좌표 CSV와 확인일을 함께 지정해야 합니다")
    if (bool(args.hanbinet_2024_review) != bool(args.hanbinet_2024_coordinates)
            or args.hanbinet_2024_review and not args.hanbinet_review):
        parser.error("2024년 단독 확인분의 검토 및 좌표 CSV는 2026년 자료와 함께 지정해야 합니다")
    paths = [path.resolve() for path in (args.sqlite, location_path, args.output, args.office_output, args.org_types, args.logos, args.additions, *inputs,
                                        args.hanbinet_review, args.hanbinet_coordinates,
                                        args.hanbinet_2024_review, args.hanbinet_2024_coordinates) if path]
    if len(paths) != len(set(paths)):
        parser.error("원본과 출력 경로는 서로 달라야 합니다")
    published = json.loads((DATA / "organizations.json").read_text(encoding="utf-8"))
    reviewed_types = read_office_csv(args.org_types, ORG_TYPE_FIELDS) if args.org_types else []
    reviewed_logos = read_office_csv(args.logos, LOGO_FIELDS) if args.logos else []
    extra = json.loads((DATA / "reviewed-overrides.json").read_text(encoding="utf-8"))
    additions_path = args.additions or (DATA / "curated-additions.json")
    additions = json.loads(additions_path.read_text(encoding="utf-8")) if additions_path.is_file() else []
    locations = []
    if args.locations or location_path.is_file():
        with location_path.open(encoding="utf-8-sig", newline="") as source:
            locations = list(csv.DictReader(source))
    entries, stats = export(args.sqlite, extra, locations)
    offices = None
    if args.office_output:
        reviews, coordinates, addresses, added_reviews, added_coordinates = (
            read_office_csv(path, fields) if path else []
            for path, fields in zip(inputs, (OFFICE_FIELDS, OFFICE_COORDINATE_FIELDS, OFFICE_ADDRESS_FIELDS,
                                             OFFICE_FIELDS, OFFICE_COORDINATE_FIELDS))
        )
        offices = export_offices(args.sqlite, entries, reviews, stats, coordinates=coordinates) if args.office_review else {}
        if args.office_addresses:
            added_stats = Counter()
            offices.update(export_offices(args.sqlite, entries, added_reviews, added_stats,
                                          coordinates=added_coordinates, addresses=addresses))
            stats.update({f"additional_{key}": value for key, value in added_stats.items()})
        if args.hanbinet_review:
            snapshot = hanbinet_snapshot(args.sqlite)
            checked = args.hanbinet_checked.isoformat()
            hanbinet_reviews = read_office_csv(args.hanbinet_review, HANBINET_REVIEW_FIELDS)
            hanbinet_coordinates = read_office_csv(args.hanbinet_coordinates, HANBINET_COORDINATE_FIELDS)
            apply_hanbinet(entries, offices, snapshot, hanbinet_reviews, hanbinet_coordinates, checked, stats)
            if args.hanbinet_2024_review:
                legacy_reviews = read_office_csv(args.hanbinet_2024_review, HANBINET_REVIEW_FIELDS)
                legacy_coordinates = read_office_csv(args.hanbinet_2024_coordinates, HANBINET_COORDINATE_FIELDS)
                legacy_only = hanbinet_2024_only(legacy_reviews, hanbinet_reviews)
                stats["hanbinet_2024_overlapping"] = len(legacy_reviews) - len(legacy_only)
                legacy_stats = Counter()
                apply_hanbinet(entries, offices, snapshot, legacy_only, legacy_coordinates, checked, legacy_stats, year=2024)
                stats.update({key.replace("hanbinet_", "hanbinet_2024_", 1): value for key, value in legacy_stats.items()})
    if additions:
        apply_curated_additions(entries, offices, additions, stats)
    entries.sort(key=lambda row: (
        not bool(row["topics"]), not bool(row.get("point")), row["visit"] != "confirmed", row["name"]
    ))
    stats["published"] = len(entries)
    apply_org_types(entries, published, reviewed_types)
    apply_logos(entries, published, reviewed_logos)
    if args.office_output:
        write_json(args.office_output, dict(sorted(offices.items())))
    write_json(args.output, entries)
    print(json.dumps(dict(stats), ensure_ascii=False, sort_keys=True), file=sys.stderr)


if __name__ == "__main__":
    main()
