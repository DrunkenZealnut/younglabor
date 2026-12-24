from collections import Counter
import importlib.util
from pathlib import Path
import re
import sqlite3
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch

path = Path(__file__).resolve().parent.parent / "scripts/export-labor-map.py"
spec = importlib.util.spec_from_file_location("labor_map_export", path)
exporter = importlib.util.module_from_spec(spec)
spec.loader.exec_module(exporter)


class PublicCoordinatesTest(unittest.TestCase):
    def setUp(self):
        self.entry = {"id": "sample", "visit": "confirmed", "regions": ["11"], "address": "검증용로 3"}
        self.coords = {
            "organization_id": "sample", "address": "검증용로 3", "latitude": "37.55", "longitude": "126.98",
            "source_url": "https://www.openstreetmap.org/way/1", "license": "ODbL",
            "verified_on": "2026-12-20", "match_basis": "일치 근거",
        }
        self.recorded = {
            "visit_address": self.coords["address"], "latitude": self.coords["latitude"],
            "longitude": self.coords["longitude"], "coordinate_source_url": self.coords["source_url"],
        }
        self.stats = Counter()

    def apply(self, *rows):
        exporter.apply_locations({"sample": self.entry}, {"sample": self.recorded}, rows, self.stats)

    def test_rejects_wrong_id_address_visit_and_unlicensed_points(self):
        self.apply({**self.coords, "organization_id": "unknown"})
        self.apply({**self.coords, "address": "다른로 5"})
        self.apply({**self.coords, "license": "사용 조건 미확인"})
        self.assertNotIn("point", self.entry)
        self.assertEqual(self.stats["coordinates_without_matching_visit"], 1)
        self.assertEqual(self.stats["coordinates_address_mismatch"], 1)
        self.assertEqual(self.stats["coordinates_license_unverified"], 1)
        self.entry["visit"] = "check"
        self.apply(self.coords)
        self.assertNotIn("point", self.entry)

    def test_preserves_attribution_and_rejects_duplicate_ids(self):
        self.apply(self.coords)
        self.assertEqual(self.entry["point"]["source"], self.coords["source_url"])
        self.assertIn("OpenStreetMap", self.entry["point"]["license"])
        self.assertNotIn("match_basis", self.entry["point"])
        self.entry.pop("point")
        self.apply({**self.coords, "latitude": "37.66"}, self.coords)
        self.assertNotIn("point", self.entry)
        self.assertEqual(self.stats["coordinates_duplicate_csv_ids"], 1)

    def test_address_normalization_preserves_road_number_hyphen(self):
        self.assertNotEqual(exporter.address_key("검증로 12-3"), exporter.address_key("검증로 123"))

    def test_rejects_unconfirmed_source_or_missing_sqlite_point(self):
        exporter.apply_locations({"sample": self.entry}, {}, [self.coords], self.stats)
        self.assertNotIn("point", self.entry)
        self.assertEqual(self.stats["coordinates_without_sqlite"], 1)
        self.apply({**self.coords, "source_url": "https://www.openstreetmap.org/way/2"})
        self.assertNotIn("point", self.entry)
        self.assertEqual(self.stats["coordinates_source_mismatch"], 1)

    def test_phone_keeps_an_institutional_line_only(self):
        self.assertEqual(exporter.phone("010-0000-0000"), "")
        self.assertEqual(exporter.phone("010-0000-0000", "02-2345-6789"), "02-2345-6789")
        self.assertEqual(exporter.phone("132"), "132")
        self.assertEqual(exporter.phone("1331"), "1331")
        self.assertEqual(exporter.phone("0505-930-2710"), "0505-930-2710")
        self.assertEqual(exporter.phone("112"), "")

    def test_migrant_topic_keywords_include_ijumin(self):
        self.assertIn("이주민", exporter.TOPICS["migrant"])

    def test_export_compares_the_actual_sqlite_point_with_the_csv(self):
        with TemporaryDirectory() as folder, patch.object(exporter, "REGIONS", {"서울특별시": "11"}):
            path = Path(folder) / "survey.sqlite3"
            with sqlite3.connect(path) as database:
                database.executescript("""
                    CREATE TABLE organizations (
                        id, name, branch, category, region, district, status, in_person, visit_address,
                        main_phone, counsel_phone, audience, topics, hours, cost, reservation, official_web,
                        application_url, checked_at, latitude REAL, longitude REAL, coordinate_source_url
                    );
                    CREATE TABLE evidence (organization_id, ordinal, url);
                    CREATE VIEW verified_points AS SELECT * FROM organizations
                        WHERE status = '방문 확인' AND latitude IS NOT NULL AND longitude IS NOT NULL;
                    INSERT INTO organizations (id, name, category, region, status, in_person, visit_address,
                        checked_at, latitude, longitude, coordinate_source_url)
                    VALUES ('sample', '검증용 상담처', '공공기관', '서울특별시', '방문 확인', '가능', '검증용로 3',
                        '2026-12-20', 37.60, 126.98, 'https://www.openstreetmap.org/way/1');
                    INSERT INTO evidence VALUES ('sample', 1, 'https://example.org/public');
                """)
            rows, stats = exporter.export(path, [], [self.coords])
            self.assertFalse(rows[0].get("point"))
            self.assertEqual(stats["coordinates_conflict"], 1)
            with sqlite3.connect(path) as database:
                database.execute("UPDATE organizations SET latitude = 37.5501")
            rows, stats = exporter.export(path, [], [self.coords])
            self.assertFalse(rows[0].get("point"), "가까운 거리만으로 같은 건물을 가정하지 않습니다")
            with sqlite3.connect(path) as database:
                database.execute("UPDATE organizations SET latitude = 37.55")
            rows, stats = exporter.export(path, [], [self.coords])
            self.assertEqual(rows[0]["point"]["lat"], 37.55)
            self.assertEqual(stats["coordinates_matching_sqlite"], 1)
            rows, stats = exporter.export(path, [{"id": "sample", "address": "검증용로 4"}],
                                          [{**self.coords, "address": "검증용로 4"}])
            self.assertFalse(rows[0].get("point"))
            self.assertEqual(stats["coordinates_address_mismatch"], 1)


class ReviewedOfficeTest(unittest.TestCase):
    def test_expired_ulsan_occupancy_overrides_earlier_office_and_visit_review(self):
        with TemporaryDirectory() as folder:
            db = Path(folder) / "survey.sqlite3"
            organization_id = exporter.ULSAN_EXPIRED_OFFICE_ID
            with sqlite3.connect(db) as connection:
                connection.execute("CREATE TABLE organizations (id, name, branch, region, status, office_address)")
                connection.execute("INSERT INTO organizations VALUES (?, ?, '', '울산광역시', '상담·연락 확인', '')",
                                   (organization_id, "울산 노동인권센터"))
            address = "울산광역시 남구 삼산중로 144 노동자종합복지회관 4층"
            record = {"id": organization_id, "name": "울산 노동인권센터", "office_address": address,
                      "source_url": "https://www.uic.or.kr/welfare/info/info02.do",
                      "visit_status": "방문상담 가능", "visit_address": address}
            catalog = [{"id": organization_id, "visit": "check", "regions": ["31"], "phone": "052-283-7971"}]
            stats = Counter()
            self.assertEqual(exporter.export_offices(db, catalog, [], stats, addresses=[record]), {})
            self.assertEqual(stats["office_expired_occupancy"], 1)
            self.assertEqual(catalog[0]["phone"], "052-283-7971")

    def test_only_matching_verified_offices_are_exported(self):
        with TemporaryDirectory() as folder:
            path = Path(folder) / "survey.sqlite3"
            with sqlite3.connect(path) as database:
                database.executescript("""
                    CREATE TABLE organizations (id, name, branch, status, office_address, region DEFAULT '서울특별시');
                    INSERT INTO organizations (id, name, branch, status, office_address) VALUES
                        ('office', '사무실', '본부', '상담·연락 확인', '서울특별시 종로구 예시로 12-3'),
                        ('list-only', '사무실', NULL, '상담·연락 확인', '서울특별시 종로구 예시로 6'),
                        ('pending', '사무실', NULL, '상담·연락 확인', '서울특별시 종로구 예시로 7'),
                        ('excluded', '사무실', NULL, '상담·연락 확인', '서울특별시 종로구 예시로 8'),
                        ('visit', '사무실', NULL, '방문 확인', '서울특별시 종로구 예시로 9'),
                        ('blank', '사무실', NULL, '상담·연락 확인', ''),
                        ('private', '사무실', NULL, '상담·연락 확인', '자택 예시로 10'),
                        ('duplicate', '사무실', NULL, '상담·연락 확인', '서울특별시 종로구 예시로 11'),
                        ('candidate', '사무실', NULL, '추가 확인 후보', '서울특별시 종로구 예시로 12'),
                        ('changed', '사무실', NULL, '상담·연락 확인', '서울특별시 종로구 예시로 12-4');
                """)
            rows = [{"id": key, "name": "사무실", "office_address": address, "status": status,
                     "source_url": "https://example.org/office", "place_id": "SyntheticOfficePlace",
                     "precision": "building", "reason": "비공개 검토 메모"}
                    for key, address, status in [
                        ("office", "서울특별시 종로구 예시로 12-3", "verified"),
                        ("list-only", "서울특별시 종로구 예시로 6", "verified"),
                        ("pending", "서울특별시 종로구 예시로 7", "pending"),
                        ("excluded", "서울특별시 종로구 예시로 8", "excluded"),
                        ("visit", "서울특별시 종로구 예시로 9", "verified"),
                        ("blank", "서울특별시 종로구 예시로 10", "verified"),
                        ("duplicate", "서울특별시 종로구 예시로 11", "verified"),
                        ("private", "자택 예시로 10", "verified"),
                        ("candidate", "서울특별시 종로구 예시로 12", "verified"),
                        ("changed", "서울특별시 종로구 예시로 124", "verified"),
                    ]]
            rows[1].update(place_id="", precision="")
            stats = Counter()
            catalog = [{"id": row["id"], "visit": "check", "regions": ["11"]} for row in rows]
            catalog[1]["regions"] = []
            offices = exporter.export_offices(path, catalog, [*rows, rows[6]], stats)
            self.assertEqual(offices, {
                "office": {"region": "11", "address": rows[0]["office_address"], "source": rows[0]["source_url"],
                           "placeId": "SyntheticOfficePlace",
                           "addressHash": exporter.address_hash(rows[0]["office_address"]),
                           "accuracy": "building"},
                "list-only": {"region": "11", "address": rows[1]["office_address"], "source": rows[1]["source_url"]},
            })
            self.assertEqual(stats["office_duplicate_ids"], 1)
            self.assertEqual(stats["office_scope"], 7)

            public = {"id": "office", "office_address": rows[0]["office_address"], "latitude": "37.57", "longitude": "126.98",
                      "coordinate_source_url": "https://www.data.go.kr/data/15083033/fileData.do",
                      "coordinate_license": "이용허락범위 제한 없음", "precision": "building"}
            office = exporter.export_offices(path, catalog, rows[:1], Counter(), coordinates=[public])["office"]
            self.assertEqual(office["point"]["lat"], 37.57)
            self.assertEqual(office["point"]["accuracy"], "building")
            for invalid in [
                {"coordinate_source_url": "https://maps.googleapis.com/synthetic"},
                {"office_address": "서울특별시 종로구 예시로 12"},
                {"latitude": "23.17", "longitude": "129.06"}, {"precision": "complex"},
            ]:
                stats = Counter()
                office = exporter.export_offices(path, catalog, rows[:1], stats, coordinates=[{**public, **invalid}])["office"]
                self.assertNotIn("point", office)
                self.assertEqual(stats["office_invalid_coordinates"], 1)
            office = exporter.export_offices(path, catalog, rows[:1], Counter(), coordinates=[public, public])["office"]
            self.assertNotIn("point", office)

            supplemental = {"id": "blank", "name": "사무실", "office_address": "서울특별시 종로구 예시로 18",
                            "source_url": "https://example.org/office", "visit_status": "방문상담 가능",
                            "visit_address": "서울특별시 종로구 다른로 19", "note": "비공개 검토 메모"}
            supplemental_point = {**public, "id": "blank", "office_address": supplemental["office_address"]}
            added = exporter.export_offices(path, catalog, [], Counter(), coordinates=[supplemental_point],
                addresses=[supplemental, {**supplemental, "id": "office"}, {**supplemental, "id": "candidate"}])
            self.assertEqual(list(added), ["blank"])
            self.assertEqual(set(added["blank"]), {"region", "address", "source", "point"})
            self.assertEqual(added["blank"]["address"], supplemental["office_address"])
            self.assertEqual(catalog[5]["visit"], "check")
            confirmed = {**supplemental, "visit_address": supplemental["office_address"]}
            checked = exporter.export_offices(path, catalog, [], Counter(), addresses=[confirmed])["blank"]
            self.assertEqual(checked["visit"], "consult")
            self.assertEqual(checked["visitSource"], supplemental["source_url"])
            event = "https://www.seosan.go.kr/www/selectBbsNttView.do?key=4774&nttNo=341621&bbsNo=3046"
            ended = {**confirmed, "source_url": event}
            stats = Counter()
            checked = exporter.export_offices(path, catalog, [], stats, addresses=[ended],
                                               coordinates=[supplemental_point])["blank"]
            self.assertNotIn("visit", checked)
            self.assertNotIn("visitSource", checked)
            self.assertEqual(checked["source"], event)
            self.assertEqual(checked["point"]["lat"], 37.57)
            self.assertEqual(stats["office_expired_visit_sources"], 1)
            ulsan = "https://www.bukgu.ulsan.kr/lay1/bbs/S1T62C83/A/1/view.do?mode=view&article_seq=315249"
            self.assertTrue(exporter.ended_visit_source(ulsan))
            self.assertFalse(exporter.ended_visit_source(ulsan.replace("315249", "313340")))
            pending = {**rows[5], "office_address": supplemental["office_address"], "status": "pending",
                       "place_id": "", "precision": ""}
            checked = exporter.export_offices(path, catalog, [pending], Counter(), addresses=[confirmed],
                                               coordinates=[supplemental_point])["blank"]
            self.assertEqual(checked["visit"], "consult")
            self.assertNotIn("point", checked)
            self.assertEqual(exporter.export_offices(path, catalog, [{**rows[5], "status": "excluded"}], Counter(),
                addresses=[supplemental]), {})

    def test_known_conflicting_point_is_held_without_blocking_a_corrected_point(self):
        address = "강원특별자치도 강릉시 옥가로19번길 26"
        point = {"id": "YL-C26209A3BE1D5C", "office_address": address, "precision": "building",
                 "latitude": "37.752316174006", "longitude": "128.87638627419",
                 "coordinate_source_url": "https://www.data.go.kr/data/15083033/fileData.do",
                 "coordinate_license": "이용허락범위 제한 없음"}
        self.assertIsNone(exporter.office_coordinate(point, address, "building"))
        self.assertIsNotNone(exporter.office_coordinate({**point, "latitude": "37.75952", "longitude": "128.89696"}, address, "building"))
        self.assertIsNotNone(exporter.office_coordinate({**point, "id": "other"}, address, "building"))

    def test_seosan_coordinate_requires_the_corrected_office_address_in_the_source_row(self):
        address = "충청남도 서산시 호수공원1로 22 서산고용복지+센터 6층"
        point = {"id": "YL-11E746D7E4565F", "office_address": address + " 문화센터", "precision": "building",
                 "latitude": "36.7718611720382", "longitude": "126.452380311922",
                 "coordinate_source_url": "https://www.data.go.kr/data/15083033/fileData.do",
                 "coordinate_license": "이용허락범위 제한 없음"}
        self.assertIsNone(exporter.office_coordinate(point, address, "building"))
        self.assertIsNotNone(exporter.office_coordinate({**point, "office_address": address}, address, "building"))

    def test_accepts_reviewed_overture_meta_places_and_foursquare_notice_licenses(self):
        address = "전남 나주시 남고문로 65 1층"
        foursquare = {
            "id": "YL-656135F2991B5E", "office_address": address, "precision": "building",
            "latitude": "35.028946", "longitude": "126.718025",
            "coordinate_source_url": "https://stac.overturemaps.org/2026-12-16.0/collections.parquet",
            "coordinate_license": "Apache-2.0 (Foursquare, https://opensource.foursquare.com/places-notice-txt/), CDLA-Permissive-2.0 (Overture Maps Foundation, https://docs.overturemaps.org/attribution/#places)",
        }
        point = exporter.office_coordinate(foursquare, address, "building")
        self.assertIsNotNone(point)
        self.assertIn("Apache-2.0", point["license"])
        self.assertIn("Foursquare", point["license"])
        meta = {
            **foursquare, "id": "YL-55AD28167C355A", "office_address": "경북 영주시 영봉로 83",
            "coordinate_license": "CDLA-Permissive-2.0 (Overture Maps Foundation, Meta Places, https://docs.overturemaps.org/attribution/#places, https://cdla.dev/permissive-2-0/)",
        }
        meta_point = exporter.office_coordinate(meta, meta["office_address"], "building")
        self.assertIsNotNone(meta_point)
        self.assertEqual(meta_point["license"], "CDLA-Permissive-2.0 · Overture Maps Foundation, Meta Places")


class HanbinetTest(unittest.TestCase):
    def setUp(self):
        self.address = "서울특별시 종로구 검증로 12-3"
        self.review = {"row": "2", "id": "", "name": "검증용 노동단체", "office_address": self.address,
                       "region": "서울특별시", "source_url": "https://example.org/office", "status": "new",
                       "reason": "내부 검토 메모", "visit_status": "방문상담 가능", "public_phone": "02-2345-6789"}
        self.coordinate = {"row": "2", "name": self.review["name"], "office_address": self.address,
                           "latitude": "37.55", "longitude": "126.98", "precision": "building",
                           "coordinate_source_url": "https://www.openstreetmap.org/way/1",
                           "coordinate_license": "ODbL", "status": "verified", "reason": "내부 좌표 메모"}
        self.catalog = []
        self.offices = {}
        self.stats = Counter()
        self.snapshot = {}

    def apply(self, reviews, coordinates=()):
        exporter.apply_hanbinet(self.catalog, self.offices, self.snapshot, reviews, coordinates, "2026-12-21", self.stats)

    def test_new_office_has_no_consultation_or_private_fields(self):
        self.apply([self.review], [self.coordinate])
        entry, = self.catalog
        office = self.offices[entry["id"]]
        self.assertEqual((entry["channel"], entry["visit"], entry["address"], entry["topics"]), ("office", "check", "", []))
        self.assertEqual(entry["phone"], "02-2345-6789")
        self.assertEqual(office["address"], self.address)
        self.assertEqual(office["point"]["accuracy"], "building")
        self.assertNotIn("visit", office)
        self.assertNotIn("reason", entry)
        self.assertNotIn("reason", office)
        self.apply([self.review], [self.coordinate])
        self.assertEqual(len(self.catalog), 1)

    def test_pins_require_a_unique_verified_row_with_the_same_name_and_street_number(self):
        for coordinates in (
            [{**self.coordinate, "office_address": self.address.replace("12-3", "123")}],
            [{**self.coordinate, "name": "다른 노동단체"}],
            [{**self.coordinate, "status": "pending"}],
            [{**self.coordinate, "coordinate_license": "미확인"}],
            [self.coordinate, self.coordinate],
        ):
            with self.subTest(coordinates=coordinates):
                self.catalog.clear()
                self.offices.clear()
                self.apply([self.review], coordinates)
                self.assertNotIn("point", self.offices[self.catalog[0]["id"]])

    def test_duplicate_hold_and_private_rows_never_publish(self):
        self.apply([self.review, self.review, {**self.review, "row": "3", "status": "hold"},
                    {**self.review, "row": "4", "office_address": "서울특별시 종로구 자택"},
                    {**self.review, "row": "5", "region": "경기도"}])
        self.assertEqual(self.catalog, [])
        self.apply([{**self.review, "public_phone": "010-2345-6789"}])
        self.assertEqual(self.catalog[0]["phone"], "")

    def test_update_preserves_current_records_and_uses_id_branch_and_current_address(self):
        target = {"id": "YL-current", "name": self.review["name"] + " · 서울지부", "visit": "check",
                  "channel": "consult", "regions": ["11"], "address": "", "reservation": "기존 예약 안내"}
        updated = {**self.review, "status": "update", "id": target["id"], "name": target["name"]}
        point = {**self.coordinate, "name": target["name"]}
        self.catalog.append(target.copy())
        self.offices[target["id"]] = {"address": self.address + " 2층", "region": "11", "source": "https://example.org/latest"}
        self.apply([updated], [point])
        self.assertTrue(self.offices[target["id"]]["address"].endswith("2층"))
        self.offices[target["id"]]["address"] = self.address
        self.apply([{**updated, "name": self.review["name"]}], [point])
        self.assertNotIn("point", self.offices[target["id"]])
        self.offices[target["id"]]["visit"] = "appointment"
        self.apply([updated], [point])
        self.assertNotIn("point", self.offices[target["id"]])
        del self.offices[target["id"]]["visit"]
        self.offices[target["id"]]["address"] = self.address.replace("종로구 ", "종로구, ")
        self.apply([updated], [point])
        self.assertEqual(self.catalog, [target])
        self.assertEqual(self.offices[target["id"]]["source"], "https://example.org/latest")
        self.assertIn("point", self.offices[target["id"]])

    def test_dangjin_successor_requires_the_city_source_and_keeps_the_original_id(self):
        organization_id, name, source = exporter.DANGJIN_SUCCESSOR
        self.catalog.append({"id": organization_id, "name": "당진 비정규직지원센터", "visit": "check",
                             "channel": "consult", "regions": ["44"], "address": ""})
        review = {**self.review, "status": "update", "id": organization_id, "name": name,
                  "region": "충청남도", "office_address": "충청남도 당진시 검증로 3"}
        point = {**self.coordinate, "name": exporter.DANGJIN_PREVIOUS_NAME, "office_address": review["office_address"]}
        self.apply([review])
        self.assertEqual(self.offices, {})
        self.apply([{**review, "source_url": source}], [point])
        entry, = self.catalog
        self.assertEqual((entry["id"], entry["name"], entry["visit"]), (organization_id, name, "check"))
        self.assertEqual(entry["infoUrl"], source)
        self.assertNotIn("visit", self.offices[organization_id])
        self.assertIn("point", self.offices[organization_id])

    def test_verified_address_can_replace_an_unpublished_snapshot_address(self):
        organization_id = "YL-unpublished-office"
        self.catalog.append({"id": organization_id, "name": self.review["name"], "visit": "check",
                             "regions": ["11"], "address": ""})
        self.snapshot[organization_id] = {"name": self.review["name"], "branch": "",
                                          "office_address": self.address + " 2층", "visit_address": ""}
        self.apply([{**self.review, "status": "update", "id": organization_id}])
        self.assertEqual(self.offices[organization_id]["address"], self.address)

    def test_existing_organization_with_a_missing_office_gets_only_the_verified_point(self):
        organization_id = "YL-730E4743CEAE5C"
        target = {"id": organization_id, "name": "용산구 노동자종합지원센터", "visit": "check",
                  "channel": "consult", "regions": ["11"], "address": "", "phone": "02-2199-7226"}
        review = {**self.review, "row": "97", "id": organization_id, "status": "existing",
                  "name": target["name"] + "(직영)", "public_phone": "02-2199-7220",
                  "source_url": "https://www.seoullabor.or.kr/portal/cnts/selectContents.do?cntnts_id=A1000053"}
        point = {**self.coordinate, "row": "97", "name": review["name"]}
        self.catalog.append(target.copy())
        self.apply([review], [{**point, "office_address": "서울특별시 종로구 검증로 12"}])
        self.assertEqual(self.offices, {})
        self.apply([review], [point])
        self.assertEqual(len(self.catalog), 1)
        self.assertEqual(self.offices[organization_id]["address"], self.address)
        self.assertIn("point", self.offices[organization_id])
        self.assertNotIn("visit", self.offices[organization_id])
        self.assertEqual(self.catalog[0]["phone"], target["phone"])
        self.assertEqual(self.catalog[0]["phoneLabel"], "심리상담")
        self.assertEqual(self.catalog[0]["representativePhone"], review["public_phone"])
        self.assertEqual(self.catalog[0]["laborConsultPhone"], "02-2199-7227")

    def test_yongsan_phone_breakdown_is_preserved_when_office98_already_supplies_the_pin(self):
        organization_id = "YL-730E4743CEAE5C"
        target = {"id": organization_id, "name": "용산구 노동자종합지원센터", "visit": "check",
                  "channel": "consult", "regions": ["11"], "address": "", "phone": "02-2199-7226"}
        review = {**self.review, "row": "97", "id": organization_id, "status": "existing",
                  "name": target["name"] + "(직영)", "public_phone": "02-2199-7220",
                  "source_url": "https://www.seoullabor.or.kr/portal/cnts/selectContents.do?cntnts_id=A1000053"}
        point = {**self.coordinate, "row": "97", "name": review["name"]}
        self.catalog.append(target.copy())
        self.offices[organization_id] = {"region": "11", "address": self.address, "source": review["source_url"],
                                         "point": {"lat": 37.5421297, "lon": 126.96900501,
                                                   "source": "https://www.openstreetmap.org/way/815793677",
                                                   "license": "ODbL 1.0 · © OpenStreetMap contributors", "accuracy": "building"}}
        self.apply([review], [point])
        self.assertEqual(self.catalog[0]["phoneLabel"], "심리상담")
        self.assertEqual(self.catalog[0]["representativePhone"], "02-2199-7220")
        self.assertEqual(self.catalog[0]["laborConsultPhone"], "02-2199-7227")

    def test_younglabor_links_to_its_home_page_without_a_phone(self):
        review = {**self.review, "row": "64", "id": "HB-260000-64", "name": "청년노동자인권센터",
                  "source_url": "https://younglabor.kr/about", "public_phone": ""}
        self.apply([review], [])
        entry, = self.catalog
        self.assertEqual((entry["phone"], entry["infoUrl"], entry["sources"], entry["visit"]),
                         ("", "https://younglabor.kr/", ["https://younglabor.kr/about"], "check"))

    def test_eumseong_reuses_the_unpublished_candidate_id_for_an_address_only(self):
        organization_id = "YL-A1558B5A508C52"
        name = "음성노동인권센터"
        address = "충북 음성군 금왕읍 무극로292번길 22, 1층"
        self.snapshot[organization_id] = {"name": name, "branch": "", "office_address": address, "visit_address": ""}
        review = {**self.review, "row": "47", "id": organization_id, "status": "update", "name": name,
                  "office_address": address, "region": "충청북도"}
        point = {**self.coordinate, "row": "47", "name": name, "office_address": address}
        self.apply([review], [point])
        self.assertEqual(self.catalog, [])
        self.apply([{**review, "source_url": "https://xn--9m1by6x7ve.kr/article/3507"}], [point])
        entry, = self.catalog
        self.assertEqual((entry["id"], entry["channel"], entry["visit"], entry["phone"]),
                         (organization_id, "office", "check", ""))
        self.assertNotIn("infoUrl", entry)
        self.assertEqual(self.offices[organization_id]["address"], address)
        self.assertNotIn("point", self.offices[organization_id])
        self.assertNotIn("visit", self.offices[organization_id])
        self.assertNotIn("placeId", self.offices[organization_id])

    def test_hanbinet_google_place_ids_export_for_eumseong_and_yeongdeungpo_without_public_points(self):
        eumseong_id = "YL-A1558B5A508C52"
        eumseong_addr = "충북 음성군 금왕읍 무극로292번길 22, 1층"
        self.snapshot[eumseong_id] = {"name": "음성노동인권센터", "branch": "", "office_address": eumseong_addr, "visit_address": ""}
        eumseong_review = {
            **self.review, "row": "47", "id": eumseong_id, "status": "update", "name": "음성노동인권센터",
            "office_address": eumseong_addr, "region": "충청북도",
            "source_url": "https://xn--9m1by6x7ve.kr/article/3507", "public_phone": "",
        }
        eumseong_coord = {
            "row": "47", "name": "음성노동인권센터", "office_address": eumseong_addr,
            "latitude": "", "longitude": "", "coordinate_source_url": "", "coordinate_license": "",
            "precision": "building", "status": "pending",
            "reason": "2026-12-22 Google Geocoding v4 주소 검증 통과(place_id=ChIJbclErYe-ZDURIpQ_FhWeJ2A, precision=building, /map Google 지역 지도 전용).",
        }
        ydp_addr = "서울특별시 영등포구 국회대로44길 10, 서울시노동자복지관 4층"
        ydp_review = {
            **self.review, "row": "98", "id": "HB-260000-98", "status": "new",
            "name": "서울노동권익센터 영등포 사무소", "office_address": ydp_addr, "region": "서울특별시",
            "source_url": "https://www.labors.or.kr/content/02center/05_01.php", "public_phone": "02-6925-4349",
        }
        ydp_coord = {
            "row": "98", "name": "서울노동권익센터 영등포 사무소", "office_address": ydp_addr,
            "latitude": "", "longitude": "", "coordinate_source_url": "", "coordinate_license": "",
            "precision": "building", "status": "pending",
            "reason": "2026-12-22 Google Geocoding v4 주소 검증 통과(place_id=ChIJOSAGiOaefDUR8f8Ba-S8-5I, precision=building, /map Google 지역 지도 전용).",
        }
        siheung_addr = "경기도 시흥시 마유로 360, 시흥정왕어울림센터 8층"
        siheung_review = {
            **self.review, "row": "13", "id": "HB-260000-13", "status": "new",
            "name": "시흥시노동자지원센터", "office_address": siheung_addr, "region": "경기도",
            "source_url": "https://www.siheung.go.kr/economy/contents.do?mId=0215000000", "public_phone": "",
        }
        siheung_coord = {
            "row": "13", "name": "시흥시노동자지원센터", "office_address": siheung_addr,
            "latitude": "", "longitude": "", "coordinate_source_url": "", "coordinate_license": "",
            "precision": "", "status": "pending",
            "reason": "2026-12-22 Google Geocoding v4 주소 불일치(status: address, APPROXIMATE)로 보류 유지.",
        }
        self.apply([eumseong_review, ydp_review, siheung_review], [eumseong_coord, ydp_coord, siheung_coord])
        by_id = {entry["id"]: entry for entry in self.catalog}
        self.assertEqual((by_id[eumseong_id]["channel"], by_id[eumseong_id]["visit"], by_id[eumseong_id]["phone"]),
                         ("office", "check", ""))
        self.assertNotIn("infoUrl", by_id[eumseong_id])
        self.assertEqual(self.offices[eumseong_id]["placeId"], "ChIJbclErYe-ZDURIpQ_FhWeJ2A")
        self.assertEqual(self.offices[eumseong_id]["addressHash"], exporter.address_hash(eumseong_addr))
        self.assertEqual(self.offices[eumseong_id]["accuracy"], "building")
        self.assertNotIn("point", self.offices[eumseong_id])
        self.assertNotIn("visit", self.offices[eumseong_id])
        self.assertEqual(self.offices["HB-260000-98"]["placeId"], "ChIJOSAGiOaefDUR8f8Ba-S8-5I")
        self.assertEqual(self.offices["HB-260000-98"]["addressHash"], exporter.address_hash(ydp_addr))
        self.assertEqual(self.offices["HB-260000-98"]["accuracy"], "building")
        self.assertNotIn("point", self.offices["HB-260000-98"])
        self.assertNotIn("placeId", self.offices["HB-260000-13"])
        self.assertEqual(self.stats["hanbinet_place_ids"], 2)
        self.assertIsNone(exporter.hanbinet_place({**ydp_coord, "latitude": "37.52"}, ydp_addr))
        self.assertIsNone(exporter.hanbinet_place({**ydp_coord, "precision": "complex"}, ydp_addr))

    def test_2026_precedence_and_separate_row_numbers_for_reverified_2024_entries(self):
        current = [{**self.review, "row": "120"}, {**self.review, "row": "129", "name": "범위 밖 메모"},
                   {**self.review, "row": "71", "name": "2026 기관", "office_address": "서울특별시 종로구 검증로 9"}]
        prior = [{**self.review, "row": "17", "office_address": "서울특별시 종로구 검증로 7"},
                 {**self.review, "row": "71", "name": "2024 기관", "office_address": "서울특별시 종로구 검증로 8"}]
        self.apply(current, [{**self.coordinate, "row": "120"}])
        legacy = exporter.hanbinet_2024_only(prior, current)
        self.assertEqual(legacy, prior[1:])
        exporter.apply_hanbinet(self.catalog, self.offices, self.snapshot, legacy, [], "2026-12-21", self.stats, year=2024)
        self.assertEqual(set(self.offices), {"HB-260000-120", "HB-260000-71", "HB-240306-71"})
        self.assertIn("point", self.offices["HB-260000-120"])
        self.assertNotIn("point", self.offices["HB-240306-71"])

    def test_legacy_yeoju_id_is_superseded_even_when_the_reviewed_name_changes(self):
        current = {**self.review, "row": "17", "id": "HB-260000-17", "name": "여주시노동권익센터",
                   "office_address": "경기도 여주시 여흥로 164, 1층", "region": "경기도"}
        old = {**current, "row": "44", "id": "HB-240306-44", "name": "여주노동권익센터"}
        self.assertEqual(exporter.hanbinet_2024_only([old], [current]), [])
        self.assertEqual(exporter.hanbinet_2024_only([old], []), [old])


class OrgTypeTest(unittest.TestCase):
    def setUp(self):
        self.entries = [{"id": "a", "name": "기관 가", "category": "여성", "channel": "consult"},
                        {"id": "b", "name": "기관 나", "category": "이주", "channel": "consult"}]

    def test_published_and_reviewed_types_are_attached_by_id(self):
        exporter.apply_org_types(self.entries, [{"id": "a", "orgType": "union"}, {"id": "b", "orgType": "union"}],
                                 [{"id": "b", "org_type": "target"}])
        self.assertEqual([entry["orgType"] for entry in self.entries], ["union", "target"])
        self.assertEqual(list(self.entries[0]), ["id", "name", "category", "orgType", "channel"])

    def test_missing_unknown_or_duplicate_types_stop_the_export(self):
        published = [{"id": "a", "orgType": "union"}]
        for reviewed in ([], [{"id": "b", "org_type": ""}], [{"id": "b", "org_type": "노동조합"}],
                         [{"id": "b", "org_type": "civic"}] * 2):
            with self.subTest(reviewed=reviewed), self.assertRaises(ValueError):
                exporter.apply_org_types([dict(entry) for entry in self.entries], published, reviewed)

    def test_allowed_types_match_the_site(self):
        source = (path.parent.parent / "includes/LaborMap.php").read_text(encoding="utf-8")
        keys = re.findall(r"^        '(\w+)' => \['label' => .*'color' =>", source, re.M)
        self.assertEqual(set(keys), exporter.ORG_TYPES)


class LogoExportTest(unittest.TestCase):
    def setUp(self):
        self.entries = [
            {"id": "a", "name": "기관 가", "category": "단체", "orgType": "civic", "channel": "consult"},
            {"id": "b", "name": "기관 나", "category": "단체", "orgType": "union", "channel": "consult"},
        ]

    def test_published_and_reviewed_logos_are_attached_and_cleared_by_id(self):
        with TemporaryDirectory() as folder:
            logo_dir = Path(folder)
            (logo_dir / "alpha.webp").write_bytes(b"RIFF....WEBP")
            (logo_dir / "beta.webp").write_bytes(b"RIFF....WEBP")
            published = [{"id": "a", "logo": "alpha.webp"}, {"id": "b", "logo": "beta.webp"}]
            entries = [dict(e) for e in self.entries]
            exporter.apply_logos(entries, published, [{"id": "b", "logo": ""}], logo_dir=logo_dir)
            self.assertEqual(entries[0]["logo"], "alpha.webp")
            self.assertEqual(list(entries[0]), ["id", "name", "category", "orgType", "logo", "channel"])
            self.assertNotIn("logo", entries[1])

    def test_invalid_missing_or_duplicate_logos_stop_the_export(self):
        with TemporaryDirectory() as folder:
            logo_dir = Path(folder)
            (logo_dir / "alpha.webp").write_bytes(b"RIFF....WEBP")
            for reviewed in (
                [{"id": "a", "logo": "missing.webp"}],
                [{"id": "a", "logo": "../alpha.webp"}],
                [{"id": "a", "logo": "https://example.org/a.webp"}],
                [{"id": "a", "logo": "alpha.jpg"}],
                [{"id": "a", "logo": "alpha.webp"}, {"id": "a", "logo": "alpha.webp"}],
            ):
                with self.subTest(reviewed=reviewed), self.assertRaises(ValueError):
                    exporter.apply_logos([dict(e) for e in self.entries], [], reviewed, logo_dir=logo_dir)


class CuratedAdditionsTest(unittest.TestCase):
    def setUp(self):
        self.base = {
            "public": True, "id": "LM-TEST-01", "name": "검증용 공공기관",
            "regions": ["30", "50", "44"], "pinRegion": "30", "district": "서구",
            "category": "공공기관", "orgType": "government", "logo": "moel.webp",
            "channel": "report", "visit": "confirmed",
            "address": "대전광역시 서구 청사로 189", "phone": "132",
            "audience": "대전·세종·충남 노동자", "topicText": "부당해고 구제신청",
            "hours": "평일 09:00~18:00", "cost": "무료", "reservation": "",
            "infoUrl": "https://www.nlrc.go.kr/", "sources": ["https://www.nlrc.go.kr/"],
            "checked": "2026-12-24", "topics": ["dismissal"],
            "point": {
                "lat": 36.3608866, "lon": 127.385364,
                "source": "https://www.openstreetmap.org/way/180240574",
                "license": "ODbL 1.0 · © OpenStreetMap contributors",
                "checked": "2026-12-24",
            },
        }

    def test_accepts_open_license_multi_region_curated_entry(self):
        entries, offices, stats = [], {}, Counter()
        exporter.apply_curated_additions(entries, offices, [self.base], stats)
        self.assertEqual(len(entries), 1)
        self.assertEqual(entries[0]["pinRegion"], "30")
        self.assertEqual(entries[0]["phone"], "132")
        self.assertEqual(stats["curated_additions"], 1)
        self.assertEqual(stats["curated_points"], 1)

    def test_accepts_open_license_office_point_for_national_and_regional_curated_entries(self):
        office_entry = {
            **{k: v for k, v in self.base.items() if k not in ("point", "pinRegion")},
            "id": "LM-TEST-OFFICE", "regions": [], "district": "", "visit": "check", "address": "",
            "office": {
                "region": "11", "address": "서울특별시 종로구 성균관로 12, 5층",
                "source": "https://laborhealth.or.kr/",
                "point": {
                    "lat": 37.5839810553336, "lon": 126.998154570384,
                    "source": "https://www.data.go.kr/data/15083033/fileData.do",
                    "license": "이용허락범위 제한 없음",
                    "accuracy": "building",
                    "checked": "2026-12-24",
                },
            },
        }
        entries, offices, stats = [], {}, Counter()
        exporter.apply_curated_additions(entries, offices, [office_entry], stats)
        self.assertEqual(offices["LM-TEST-OFFICE"]["point"]["accuracy"], "building")
        self.assertEqual(stats["curated_office_points"], 1)
        bad_office = {**office_entry, "office": {**office_entry["office"], "point": {**office_entry["office"]["point"], "accuracy": "approximate"}}}
        with self.assertRaises(ValueError):
            exporter.apply_curated_additions([], {}, [bad_office], Counter())

    def test_rejects_non_open_coordinate_invalid_pin_region_and_private_phone(self):
        bad_cases = [
            {**self.base, "point": {**self.base["point"], "source": "https://maps.googleapis.com/place"}},
            {**self.base, "pinRegion": "11"},
            {**self.base, "phone": "010-1234-5678"},
            {**self.base, "infoUrl": "http://example.org/"},
        ]
        for bad in bad_cases:
            with self.subTest(bad=bad), self.assertRaises(ValueError):
                exporter.apply_curated_additions([], {}, [bad], Counter())


if __name__ == "__main__":
    unittest.main()
