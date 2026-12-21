from collections import Counter
import importlib.util
from pathlib import Path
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
                           "placeId": "SyntheticOfficePlace", "accuracy": "building"},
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


if __name__ == "__main__":
    unittest.main()
