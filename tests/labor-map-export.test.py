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


if __name__ == "__main__":
    unittest.main()
